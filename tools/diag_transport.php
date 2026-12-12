<?php
// Rejoue le NOUVEL algo setTransportCam sur 2026-12-10 et affiche
// TRANSPORT / COLLECTE + anomalies attendues par camion.
$db = new mysqli('localhost', 'root', '', 'gestionvilles');
$db->set_charset('utf8mb4');
$date = '2026-12-10';
$dteactive = "'" . $db->real_escape_string($date) . "'";

function hreToTs($v) {
    $v = trim((string) $v);
    if ($v === '' || substr($v, 0, 5) === '00:00') return null;
    $ts = strtotime($v);
    return $ts === false ? null : $ts;
}

$cams = $db->query("SELECT distinct NOCAMION FROM camionjour WHERE DateJour = $dteactive
    AND camionjour.NOCAMION IN (SELECT distinct cedules.NOCAMION FROM cedules WHERE cedules.DateJour = $dteactive)
    AND (SELECT camions.TypeCamion FROM camions WHERE camions.NoCamion = camionjour.NOCAMION) IN (1,7)
    ORDER BY NOCAMION")->fetch_all(MYSQLI_ASSOC);

foreach ($cams as $rowcam) {
    $cam = "'" . $db->real_escape_string($rowcam['NOCAMION']) . "'";
    $res = $db->query("SELECT camionjour.NOCAMION, camionjour.HreDeb, camionjour.HreFin,
        info_villes.id AS idinfoville, info_villes.HreDeb AS HreVilleDeb, info_villes.HreFin AS HreVilleFin,
        (SELECT ville.Nom FROM ville WHERE ville.id = info_villes.idville) AS NomVille,
        info_depotoire.id AS iddep, info_depotoire.debut AS DepDeb, info_depotoire.fin AS DepFin,
        info_depotoire.Depotoire AS NomDepotoire, cedules.ID AS idcedule
        FROM cedules LEFT JOIN info_villes ON cedules.ID = info_villes.idcedule
        LEFT JOIN camionjour ON cedules.NOCAMION = camionjour.NOCAMION
        LEFT JOIN info_depotoire ON info_villes.id = info_depotoire.idinfoville
        WHERE cedules.DateJour = $dteactive AND camionjour.DateJour = $dteactive
          AND (cedules.NOCAMION = $cam OR cedules.remplace_cam = $cam)
        ORDER BY info_villes.HreDeb, info_villes.id, info_depotoire.debut");
    $rows = $res->fetch_all(MYSQLI_ASSOC);

    $villes = array();
    $HreDebCam = $HreFinCam = '';
    foreach ($rows as $row) {
        $HreDebCam = $row['HreDeb']; $HreFinCam = $row['HreFin'];
        if ($row['idinfoville'] === null) continue;
        if (!isset($villes[$row['idinfoville']])) {
            $villes[$row['idinfoville']] = array('deb'=>$row['HreVilleDeb'],'fin'=>$row['HreVilleFin'],'nom'=>$row['NomVille'],'deps'=>array());
        }
        if ($row['iddep'] !== null && !isset($villes[$row['idinfoville']]['deps'][$row['iddep']])) {
            $villes[$row['idinfoville']]['deps'][$row['iddep']] = array('debut'=>$row['DepDeb'],'fin'=>$row['DepFin'],'nom'=>$row['NomDepotoire']);
        }
    }
    $anomalies = array();
    $transportMin = 0.0; $collecteMin = 0.0;
    $prevFin = hreToTs($HreDebCam);
    if ($prevFin === null) $anomalies[] = "Depart camion non enregistre ($HreDebCam)";
    echo "=== CAMION {$rowcam['NOCAMION']}  camionjour $HreDebCam-$HreFinCam ===\n";
    foreach ($villes as $iv => $v) {
        $vDeb = hreToTs($v['deb']); $vFin = hreToTs($v['fin']);
        if ($vDeb === null || $vFin === null) { $anomalies[] = "Ville {$v['nom']}: heures incompletes"; continue; }
        if ($prevFin !== null) { $leg = ($vDeb - $prevFin)/60; if ($leg < 0) { $anomalies[] = "{$v['nom']}: arrivee {$v['deb']} < fin precedente"; $leg = 0; } $transportMin += $leg; }
        $collecteMin += max(0, ($vFin - $vDeb)/60);
        $prevFin = $vFin;
        echo sprintf("  ville %-22s %s-%s | leg_in ok, collecte=%.0fmin\n", $v['nom'], $v['deb'], $v['fin'], ($vFin-$vDeb)/60);
        foreach ($v['deps'] as $dep) {
            $dFin = hreToTs($dep['fin']);
            if ($dFin === null) { $anomalies[] = "Depotoir {$dep['nom']} ({$v['nom']}): fin non enregistree"; continue; }
            $depLeg = ($dFin - $prevFin)/60;
            if ($depLeg < 0) { $anomalies[] = "Depotoir {$dep['nom']}: fin < etape prec"; $depLeg = 0; }
            $transportMin += $depLeg; $prevFin = $dFin;
            echo sprintf("    dep %-22s fin=%s | +%.0fmin\n", trim($dep['nom']), $dep['fin'], $depLeg);
        }
    }
    $camFin = hreToTs($HreFinCam);
    if ($camFin === null) $anomalies[] = "Retour camion non enregistre ($HreFinCam)";
    elseif ($prevFin !== null) { $leg = ($camFin - $prevFin)/60; if ($leg < 0) $anomalies[] = 'Retour < fin derniere etape'; else $transportMin += $leg; }
    printf("=> TRANSPORT=%.2f h | COLLECTE=%.2f h\n", $transportMin/60, $collecteMin/60);
    foreach ($anomalies as $a) echo "   ! $a\n";
    echo "\n";
}
