<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Km IFTA - Samsara</title>
    <link href="<?php echo gv_url(); ?>assets/vendor5/bootstrap.min.css" rel="stylesheet">
    <link href="<?php echo gv_url(); ?>assets/vendor5/glyphicons.css" rel="stylesheet">
    <link href="<?php echo gv_url(); ?>assets/font-awesome/css/font-awesome.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; padding-top: 64px; }
        .card { border: none; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .table th { background: #0B3B70; color: #fff; font-size: .85rem; }
        .subtle { color: #6c757d; }
        .nav-tabs .nav-link { color: #6c757d; }
        .nav-tabs .nav-link.active { color: #0B3B70; font-weight: 600; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark fixed-top">
    <button type="button" class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#myNavbar">
        <span class="navbar-toggler-icon"></span>
    </button>
    <?php
    switch ($privilege ?? 0)
    {
        case 1:
        case 6:
            echo view('sections/menu_bureau');
            break;
        default:
            echo view('sections/menu');
    }
    ?>
</nav>
<div class="container-fluid py-4" style="max-width: 1400px;">
    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h1 class="h3 mb-1"><i class="bi bi-truck me-2"></i>Kilomètres IFTA (Samsara)</h1>
                    <div class="opacity-75">Rapport de kilométrage par camion par juridiction</div>
                    <a class="btn btn-outline-secondary btn-sm mt-2" href="<?php echo gv_url('admin'); ?>"><i class="bi bi-arrow-left me-1"></i>Retour</a>
                </div>
                <div style="display:flex;align-items:center;gap:0.5rem;" id="iftaCtrls">
                    <label class="small subtle mb-0">Année</label>
                    <select class="form-control form-control-sm" id="iftaYear" style="width:100px;">
                        <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                            <option value="<?php echo ($y ?? ''); ?>" <?php echo ($y == $iftaYear) ? 'selected' : ''; ?>><?php echo ($y ?? ''); ?></option>
                        <?php endfor; ?>
                    </select>
                    <label class="small subtle mb-0">Mois</label>
                    <select class="form-control form-control-sm" id="iftaMonth" style="width:130px;">
                        <?php
                        $months = array(
                            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
                            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
                            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
                        );
                        foreach (($months ?? []) as $num => $label): ?>
                            <option value="<?php echo ($num ?? ''); ?>" <?php echo ($num == $iftaMonth) ? 'selected' : ''; ?>><?php echo ($label ?? ''); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-sm" type="button" onclick="loadData()"><i class="bi bi-calculator me-1"></i>Calculer</button>
                    <button class="btn btn-outline-success btn-sm" type="button" onclick="exportExcel()"><i class="bi bi-file-earmark-excel me-1"></i>Exporter Excel</button>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-0" id="mainTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-km" data-bs-toggle="tab" data-bs-target="#pane-km" type="button" role="tab"><i class="bi bi-truck me-1"></i>Kilométrage</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-heures" data-bs-toggle="tab" data-bs-target="#pane-heures" type="button" role="tab"><i class="bi bi-clock-history me-1"></i>Heures de travail Sanivan</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-heures-ro" data-bs-toggle="tab" data-bs-target="#pane-heures-ro" type="button" role="tab"><i class="bi bi-clock-history me-1"></i>Heures de travail RollOff</button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="pane-km" role="tabpanel">

            <?php if (empty($isConfigured)): ?>
            <div class="alert alert-warning mt-3">
                <i class="bi bi-exclamation-triangle me-2"></i>
                <strong>Token API Samsara non configuré.</strong>
                Ajoutez votre token dans <code>application/config/samsara.php</code>.
            </div>
            <?php endif; ?>

            <ul class="nav nav-tabs mb-0 mt-3" id="jurisTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-on" data-jurisdiction="ON" data-bs-toggle="tab" data-bs-target="#pane-on" type="button" role="tab">Ontario</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-qc" data-jurisdiction="QC" data-bs-toggle="tab" data-bs-target="#pane-qc" type="button" role="tab">Québec</button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="pane-on" role="tabpanel">
            <div class="card">
                <div class="card-header bg-white py-3">
                    <strong><i class="bi bi-table me-2 text-primary"></i>Résultats Ontario</strong>
                    <span class="small subtle ms-2" id="resultCount-on"></span>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-sm table-bordered align-middle">
                        <thead>
                            <tr>
                                <th>Camion</th>
                                <th>Nom véhicule Samsara</th>
                                <th>VIN</th>
                                <th class="text-end">Km total Ontario</th>
                                <th class="text-end">Km taxable Ontario</th>
                                <th>Juridiction</th>
                            </tr>
                        </thead>
                        <tbody id="tbResults-on">
                            <tr><td colspan="6" class="text-center subtle py-4">Cliquez sur "Calculer" pour charger les données.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="pane-qc" role="tabpanel">
            <div class="card">
                <div class="card-header bg-white py-3">
                    <strong><i class="bi bi-table me-2 text-primary"></i>Résultats Québec</strong>
                    <span class="small subtle ms-2" id="resultCount-qc"></span>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-sm table-bordered align-middle">
                        <thead>
                            <tr>
                                <th>Camion</th>
                                <th>Nom véhicule Samsara</th>
                                <th>VIN</th>
                                <th class="text-end">Km total Québec</th>
                                <th class="text-end">Km taxable Québec</th>
                                <th>Juridiction</th>
                            </tr>
                        </thead>
                        <tbody id="tbResults-qc">
                            <tr><td colspan="6" class="text-center subtle py-4">Cliquez sur "Calculer" pour charger les données.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="pane-heures" role="tabpanel">
            <div class="card">
                <div class="card-header bg-white py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <strong><i class="bi bi-clock-history me-2 text-primary"></i>Heures de travail des chauffeurs et aides</strong>
                            <span class="small subtle ms-2" id="resultCount-heures"></span>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <select class="form-control form-control-sm" id="hresMode" style="width:150px;" onchange="toggleHresMode()">
                                <option value="plage">Plage de dates</option>
                                <option value="mois">Mois complet</option>
                            </select>
                            <span id="hresPlageCtrls" style="display:flex;align-items:center;gap:0.5rem;">
                                <input type="date" class="form-control form-control-sm" id="hresDateDeb" style="width:140px;">
                                <span class="small subtle">au</span>
                                <input type="date" class="form-control form-control-sm" id="hresDateFin" style="width:140px;">
                            </span>
                            <span id="hresMoisCtrls" style="display:none;align-items:center;gap:0.5rem;">
                                <select class="form-control form-control-sm" id="hresYear" style="width:100px;">
                                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                                        <option value="<?php echo $y; ?>" <?php echo ($y == date('Y')) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select class="form-control form-control-sm" id="hresMonth" style="width:130px;">
                                    <?php
                                    foreach (($months ?? []) as $num => $label): ?>
                                        <option value="<?php echo $num; ?>" <?php echo ($num == (int) date('n')) ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </span>
                            <button class="btn btn-primary btn-sm" type="button" onclick="loadHeures()"><i class="bi bi-search me-1"></i>Charger</button>
                            <button class="btn btn-outline-success btn-sm" type="button" onclick="exportHeures('excel')"><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
                            <button class="btn btn-outline-danger btn-sm" type="button" onclick="exportHeures('pdf')"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
                        </div>
                    </div>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-sm table-bordered align-middle">
                        <thead>
                            <tr>
                                <th style="width:130px;">Date</th>
                                <th>Nom</th>
                                <th class="text-center" style="width:120px;">Hre début</th>
                                <th class="text-center" style="width:120px;">Hre fin</th>
                                <th class="text-end" style="width:130px;">Nb hres travaillées</th>
                                <th style="width:60px;"></th>
                            </tr>
                        </thead>
                        <tbody id="tbHeures">
                            <tr><td colspan="6" class="text-center subtle py-4">Choisissez une période puis cliquez sur « Charger ».</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="pane-heures-ro" role="tabpanel">
            <div class="card">
                <div class="card-header bg-white py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <strong><i class="bi bi-clock-history me-2 text-primary"></i>Heures de travail des chauffeurs roll-off</strong>
                            <span class="small subtle ms-2" id="resultCount-heures-ro"></span>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <select class="form-control form-control-sm" id="hresRoMode" style="width:150px;" onchange="toggleHresRoMode()">
                                <option value="plage">Plage de dates</option>
                                <option value="mois">Mois complet</option>
                            </select>
                            <span id="hresRoPlageCtrls" style="display:flex;align-items:center;gap:0.5rem;">
                                <input type="date" class="form-control form-control-sm" id="hresRoDateDeb" style="width:140px;">
                                <span class="small subtle">au</span>
                                <input type="date" class="form-control form-control-sm" id="hresRoDateFin" style="width:140px;">
                            </span>
                            <span id="hresRoMoisCtrls" style="display:none;align-items:center;gap:0.5rem;">
                                <select class="form-control form-control-sm" id="hresRoYear" style="width:100px;">
                                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                                        <option value="<?php echo $y; ?>" <?php echo ($y == date('Y')) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <select class="form-control form-control-sm" id="hresRoMonth" style="width:130px;">
                                    <?php
                                    foreach (($months ?? []) as $num => $label): ?>
                                        <option value="<?php echo $num; ?>" <?php echo ($num == (int) date('n')) ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </span>
                            <button class="btn btn-primary btn-sm" type="button" onclick="loadHeuresRo()"><i class="bi bi-search me-1"></i>Charger</button>
                            <button class="btn btn-outline-success btn-sm" type="button" onclick="exportHeuresRo('excel')"><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
                            <button class="btn btn-outline-danger btn-sm" type="button" onclick="exportHeuresRo('pdf')"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
                        </div>
                    </div>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-sm table-bordered align-middle">
                        <thead>
                            <tr>
                                <th style="width:130px;">Date</th>
                                <th>Nom</th>
                                <th class="text-center" style="width:80px;">Camion</th>
                                <th class="text-center" style="width:110px;">Hre début</th>
                                <th class="text-center" style="width:110px;">Hre fin</th>
                                <th class="text-center" style="width:120px;">Dîner</th>
                                <th class="text-center" style="width:120px;">Souper</th>
                                <th class="text-end" style="width:120px;">Nb hres travaillées</th>
                                <th style="width:60px;"></th>
                            </tr>
                        </thead>
                        <tbody id="tbHeuresRo">
                            <tr><td colspan="9" class="text-center subtle py-4">Choisissez une période puis cliquez sur « Charger ».</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo gv_url(); ?>assets/bower_components/jquery/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
var currentJurisdiction = 'ON';

function getActiveJurisdiction() {
    var activeTab = document.querySelector('#jurisTabs .nav-link.active');
    return activeTab ? activeTab.getAttribute('data-jurisdiction') : 'ON';
}

function loadData() {
    var year = document.getElementById('iftaYear').value;
    var month = document.getElementById('iftaMonth').value;
    if (!year || !month) { alert('Veuillez sélectionner l\'année et le mois.'); return; }

    // Vérifier si le mois sélectionné est terminé
    var now = new Date();
    var currentYear = now.getFullYear();
    var currentMonth = now.getMonth() + 1;
    if (parseInt(year) > currentYear || (parseInt(year) === currentYear && parseInt(month) >= currentMonth)) {
        var msg = 'Le mois sélectionné n\'est pas encore terminé. Samsara ne peut retourner les données IFTA que pour les mois complétés. Veuillez choisir un mois antérieur.';
        ['on', 'qc'].forEach(function(j) {
            var tbody = document.getElementById('tbResults-' + j);
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-warning py-4"><i class="bi bi-exclamation-triangle me-2"></i>' + msg + '</td></tr>';
            document.getElementById('resultCount-' + j).textContent = '';
        });
        return;
    }

    var jurisdictions = ['ON', 'QC'];
    jurisdictions.forEach(function(juris) {
        var tbody = document.getElementById('tbResults-' + juris.toLowerCase());
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Chargement...</td></tr>';

        $.ajax({
            url: '<?php echo gv_url("samsara_ifta/getData"); ?>',
            type: 'POST',
            dataType: 'json',
            data: { year: year, month: month, jurisdiction: juris }
        })
        .done(function(data) {
            if (data.error) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4"><i class="bi bi-exclamation-triangle me-2"></i>' + data.error + '</td></tr>';
                document.getElementById('resultCount-' + juris.toLowerCase()).textContent = '';
                return;
            }
            var rows = data.rows || [];
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center subtle py-4">Aucune donnée pour cette période.</td></tr>';
                document.getElementById('resultCount-' + juris.toLowerCase()).textContent = '';
                return;
            }
            var html = '';
            rows.forEach(function(r) {
                html += '<tr>' +
                    '<td><span class="badge text-bg-primary">' + (r.noCamion || '(non lié)') + '</span></td>' +
                    '<td>' + (r.vehicleName || '') + '</td>' +
                    '<td class="small">' + (r.vin || '') + '</td>' +
                    '<td class="text-end fw-bold">' + Number(r.totalKm).toFixed(2) + ' km</td>' +
                    '<td class="text-end">' + Number(r.taxableKm).toFixed(2) + ' km</td>' +
                    '<td>' + r.jurisdiction + '</td>' +
                    '</tr>';
            });
            if (data.summary) {
                html += '<tr class="table-danger fw-bold">' +
                    '<td colspan="3">TOTAL (' + data.summary.vehicleCount + ' véhicules)</td>' +
                    '<td class="text-end">' + Number(data.summary.totalKm).toFixed(2) + ' km</td>' +
                    '<td class="text-end">' + Number(data.summary.taxableKm).toFixed(2) + ' km</td>' +
                    '<td></td></tr>';
            }
            tbody.innerHTML = html;
            document.getElementById('resultCount-' + juris.toLowerCase()).textContent = rows.length + ' camion(s)';
        })
        .fail(function(xhr) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">Erreur: ' + (xhr.responseText || xhr.statusText) + '</td></tr>';
        });
    });
}

function exportExcel() {
    var year = document.getElementById('iftaYear').value;
    var month = document.getElementById('iftaMonth').value;
    if (!year || !month) { alert('Veuillez sélectionner l\'année et le mois.'); return; }

    // Vérifier si le mois sélectionné est terminé
    var now = new Date();
    var currentYear = now.getFullYear();
    var currentMonth = now.getMonth() + 1;
    if (parseInt(year) > currentYear || (parseInt(year) === currentYear && parseInt(month) >= currentMonth)) {
        alert('Le mois sélectionné n\'est pas encore terminé. Samsara ne peut retourner les données IFTA que pour les mois complétés. Veuillez choisir un mois antérieur.');
        return;
    }

    window.location.href = '<?php echo gv_url("samsara_ifta/exportExcel"); ?>?year=' + year + '&month=' + month;
}

// ─── Heures de travail (sanivanday) ───

var HRES_MOIS = ['janv.','févr.','mars','avr.','mai','juin','juill.','août','sept.','oct.','nov.','déc.'];
var HRES_JOURS = ['dim.','lun.','mar.','mer.','jeu.','ven.','sam.'];

function toggleHresMode() {
    var mois = document.getElementById('hresMode').value === 'mois';
    document.getElementById('hresPlageCtrls').style.display = mois ? 'none' : 'flex';
    document.getElementById('hresMoisCtrls').style.display = mois ? 'flex' : 'none';
}

function hresWeekLabel(weekStart) {
    var d = new Date(weekStart + 'T00:00:00');
    var e = new Date(d);
    e.setDate(e.getDate() + 6);
    return 'Semaine du ' + d.getDate() + ' ' + HRES_MOIS[d.getMonth()] +
        ' au ' + e.getDate() + ' ' + HRES_MOIS[e.getMonth()] + ' ' + e.getFullYear();
}

function hresRange() {
    var dateDeb, dateFin;
    if (document.getElementById('hresMode').value === 'mois') {
        var y = parseInt(document.getElementById('hresYear').value, 10);
        var m = parseInt(document.getElementById('hresMonth').value, 10);
        var mm = (m < 10 ? '0' : '') + m;
        dateDeb = y + '-' + mm + '-01';
        dateFin = y + '-' + mm + '-' + new Date(y, m, 0).getDate();
    } else {
        dateDeb = document.getElementById('hresDateDeb').value;
        dateFin = document.getElementById('hresDateFin').value;
        if (!dateDeb || !dateFin) { alert('Sélectionnez les deux dates.'); return null; }
        if (dateFin < dateDeb) { alert('La date de fin doit être après la date de début.'); return null; }
    }
    return { dateDeb: dateDeb, dateFin: dateFin };
}

function hresMinutes(t) {
    if (!t) { return 0; }
    var p = String(t).split(':');
    return (parseInt(p[0], 10) || 0) * 60 + (parseInt(p[1], 10) || 0);
}

function hresCalc(r) {
    var min = Math.abs(hresMinutes(r.HreFin) - hresMinutes(r.HreDeb));
    if (parseInt(r.TypeRh, 10) === 0) {
        min += Math.abs(hresMinutes(r.HreFin_extra) - hresMinutes(r.HreDeb_extra));
    }
    return Math.round((min / 60) * 4) / 4;
}

function loadHeures() {
    var range = hresRange();
    if (!range) { return; }

    var tbody = document.getElementById('tbHeures');
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Chargement...</td></tr>';
    document.getElementById('resultCount-heures').textContent = '';

    $.ajax({
        url: '<?php echo gv_url("samsara_ifta/getHeures"); ?>',
        type: 'POST',
        dataType: 'json',
        data: { dateDeb: range.dateDeb, dateFin: range.dateFin }
    })
    .done(function(data) {
        if (data.error) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">' + data.error + '</td></tr>';
            return;
        }
        renderHeures(data.rows || []);
    })
    .fail(function(xhr) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">Erreur: ' + (xhr.responseText || xhr.statusText) + '</td></tr>';
    });
}

function renderHeures(rows) {
    var tbody = document.getElementById('tbHeures');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center subtle py-4">Aucune donnée pour cette période.</td></tr>';
        return;
    }

    var html = '';
    var curEmp = null;
    var empNom = '';
    var eTotal = 0;
    var gTotal = 0;

    function closeEmp() {
        html += '<tr class="table-warning fw-bold">' +
            '<td colspan="4">Total ' + empNom + '</td>' +
            '<td class="text-end" id="empT_' + curEmp + '">' + eTotal.toFixed(2) + '</td>' +
            '<td></td></tr>';
        eTotal = 0;
    }

    rows.forEach(function(r) {
        if (curEmp !== r.idrh) {
            if (curEmp !== null) { closeEmp(); }
            curEmp = r.idrh;
            empNom = r.nom || '(sans nom)';
            html += '<tr class="table-secondary"><td colspan="6" class="fw-bold"><i class="bi bi-person me-1"></i>' + empNom + '</td></tr>';
        }
        var d = new Date(r.DateJour + 'T00:00:00');
        var dateLabel = HRES_JOURS[d.getDay()] + ' ' + d.getDate() + ' ' + HRES_MOIS[d.getMonth()];
        var isAide = parseInt(r.TypeRh, 10) === 1;
        var xmin = isAide ? 0 : Math.abs(hresMinutes(r.HreFin_extra) - hresMinutes(r.HreDeb_extra));
        var nb = hresCalc(r);
        eTotal += nb;
        gTotal += nb;
        var cam = r.NOCAMION ? ' <span class="badge text-bg-primary">' + r.NOCAMION + '</span>' : '';
        var nom = isAide
            ? '<span class="fst-italic">' + (r.nom || '—') + ' <span class="text-muted small">(aide)</span></span>' + cam
            : '<strong>' + (r.nom || '—') + '</strong>' + cam;
        html += '<tr id="hrow_' + r.id + '">' +
            '<td>' + dateLabel + '</td>' +
            '<td>' + nom + '</td>' +
            '<td><input type="time" class="form-control form-control-sm hres-in" data-emp="' + curEmp + '" data-xmin="' + xmin + '" id="hDeb_' + r.id + '" value="' + (r.HreDeb || '').substring(0, 5) + '" onchange="hresRecalcRow(' + r.id + ')"></td>' +
            '<td><input type="time" class="form-control form-control-sm" id="hFin_' + r.id + '" value="' + (r.HreFin || '').substring(0, 5) + '" onchange="hresRecalcRow(' + r.id + ')"></td>' +
            '<td class="text-end hres-nb" data-emp="' + curEmp + '" id="nbH_' + r.id + '">' + nb.toFixed(2) + '</td>' +
            '<td class="text-center"><button type="button" class="btn btn-success btn-sm" title="Enregistrer" onclick="saveHeure(' + r.id + ')"><i class="bi bi-check"></i></button></td>' +
            '</tr>';
    });
    closeEmp();

    html += '<tr class="table-danger fw-bold">' +
        '<td colspan="4">TOTAL GÉNÉRAL (' + rows.length + ' lignes)</td>' +
        '<td class="text-end" id="hresTotalG">' + gTotal.toFixed(2) + '</td>' +
        '<td></td></tr>';

    tbody.innerHTML = html;
    document.getElementById('resultCount-heures').textContent = rows.length + ' ligne(s)';
}

function hresRecalcRow(id) {
    var deb = document.getElementById('hDeb_' + id).value;
    var fin = document.getElementById('hFin_' + id).value;
    var xmin = Number(document.getElementById('hDeb_' + id).getAttribute('data-xmin')) || 0;
    var nb = Math.round(((Math.abs(hresMinutes(fin) - hresMinutes(deb)) + xmin) / 60) * 4) / 4;
    document.getElementById('nbH_' + id).textContent = nb.toFixed(2);
    recomputeHeuresTotals();
}

function saveHeure(id) {
    var deb = document.getElementById('hDeb_' + id).value;
    var fin = document.getElementById('hFin_' + id).value;
    $.ajax({
        url: '<?php echo gv_url("samsara_ifta/saveHeure"); ?>',
        type: 'POST',
        dataType: 'json',
        data: { id: id, HreDeb: deb, HreFin: fin }
    })
    .done(function(data) {
        if (data.error) { alert(data.error); return; }
        document.getElementById('nbH_' + id).textContent = Number(data.nbHres).toFixed(2);
        var row = document.getElementById('hrow_' + id);
        row.classList.add('table-success');
        setTimeout(function() { row.classList.remove('table-success'); }, 1200);
        recomputeHeuresTotals();
    })
    .fail(function(xhr) {
        alert('Erreur: ' + (xhr.responseText || xhr.statusText));
    });
}

function recomputeHeuresTotals() {
    var emps = {};
    var g = 0;
    document.querySelectorAll('#tbHeures td.hres-nb').forEach(function(td) {
        var e = td.getAttribute('data-emp');
        var v = Number(td.textContent) || 0;
        emps[e] = (emps[e] || 0) + v;
        g += v;
    });
    Object.keys(emps).forEach(function(k) {
        var e = document.getElementById('empT_' + k);
        if (e) { e.textContent = emps[k].toFixed(2); }
    });
    var tg = document.getElementById('hresTotalG');
    if (tg) { tg.textContent = g.toFixed(2); }
}

function exportHeures(fmt) {
    var range = hresRange();
    if (!range) { return; }
    var url = (fmt === 'pdf')
        ? '<?php echo gv_url("samsara_ifta/exportHeuresPdf"); ?>'
        : '<?php echo gv_url("samsara_ifta/exportHeuresExcel"); ?>';
    window.location.href = url + '?dateDeb=' + range.dateDeb + '&dateFin=' + range.dateFin;
}

// ─── Heures de travail RollOff (suivis — base rdfroutes distante) ───

function toggleHresRoMode() {
    var mois = document.getElementById('hresRoMode').value === 'mois';
    document.getElementById('hresRoPlageCtrls').style.display = mois ? 'none' : 'flex';
    document.getElementById('hresRoMoisCtrls').style.display = mois ? 'flex' : 'none';
}

function hresRoRange() {
    var dateDeb, dateFin;
    if (document.getElementById('hresRoMode').value === 'mois') {
        var y = parseInt(document.getElementById('hresRoYear').value, 10);
        var m = parseInt(document.getElementById('hresRoMonth').value, 10);
        var mm = (m < 10 ? '0' : '') + m;
        dateDeb = y + '-' + mm + '-01';
        dateFin = y + '-' + mm + '-' + new Date(y, m, 0).getDate();
    } else {
        dateDeb = document.getElementById('hresRoDateDeb').value;
        dateFin = document.getElementById('hresRoDateFin').value;
        if (!dateDeb || !dateFin) { alert('Sélectionnez les deux dates.'); return null; }
        if (dateFin < dateDeb) { alert('La date de fin doit être après la date de début.'); return null; }
    }
    return { dateDeb: dateDeb, dateFin: dateFin };
}

function mealMinutes(deb, fin) {
    if (!deb || !fin || deb === '00:00' || fin === '00:00') { return 0; }
    return Math.abs(hresMinutes(fin) - hresMinutes(deb));
}

function mealLabel(deb, fin) {
    var d = (deb || '').substring(0, 5);
    var f = (fin || '').substring(0, 5);
    if (d === '00:00') { d = ''; }
    if (f === '00:00') { f = ''; }
    return (d === '' && f === '') ? '' : d + ' – ' + f;
}

function loadHeuresRo() {
    var range = hresRoRange();
    if (!range) { return; }

    var tbody = document.getElementById('tbHeuresRo');
    tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Chargement...</td></tr>';
    document.getElementById('resultCount-heures-ro').textContent = '';

    $.ajax({
        url: '<?php echo gv_url("samsara_ifta/getHeuresRo"); ?>',
        type: 'POST',
        dataType: 'json',
        data: { dateDeb: range.dateDeb, dateFin: range.dateFin }
    })
    .done(function(data) {
        if (data.error) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">' + data.error + '</td></tr>';
            return;
        }
        renderHeuresRo(data.rows || []);
    })
    .fail(function(xhr) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">Erreur: ' + (xhr.responseText || xhr.statusText) + '</td></tr>';
    });
}

function renderHeuresRo(rows) {
    var tbody = document.getElementById('tbHeuresRo');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center subtle py-4">Aucune donnée pour cette période.</td></tr>';
        return;
    }

    var html = '';
    var curEmp = null;
    var empNom = '';
    var eTotal = 0;
    var gTotal = 0;

    function closeEmp() {
        html += '<tr class="table-warning fw-bold">' +
            '<td colspan="7">Total ' + empNom + '</td>' +
            '<td class="text-end" id="empRoT_' + curEmp + '">' + eTotal.toFixed(2) + '</td>' +
            '<td></td></tr>';
        eTotal = 0;
    }

    rows.forEach(function(r) {
        if (curEmp !== r.idrh) {
            if (curEmp !== null) { closeEmp(); }
            curEmp = r.idrh;
            empNom = r.nom || '(sans nom)';
            html += '<tr class="table-secondary"><td colspan="9" class="fw-bold"><i class="bi bi-person me-1"></i>' + empNom + '</td></tr>';
        }
        var d = new Date(r.DateJour + 'T00:00:00');
        var dateLabel = HRES_JOURS[d.getDay()] + ' ' + d.getDate() + ' ' + HRES_MOIS[d.getMonth()];
        var nb = Number(r.nbHres) || 0;
        eTotal += nb;
        gTotal += nb;
        var meal = mealMinutes(r.dinerdeb, r.dinerfin) + mealMinutes(r.souperdeb, r.souperfin);
        var cam = r.NOCAMION ? '<span class="badge text-bg-primary">' + r.NOCAMION + '</span>' : '';
        html += '<tr id="hrorow_' + r.id + '" data-meal="' + meal + '" data-emp="' + curEmp + '">' +
            '<td>' + dateLabel + '</td>' +
            '<td><strong>' + (r.nom || '—') + '</strong></td>' +
            '<td class="text-center">' + cam + '</td>' +
            '<td><input type="time" class="form-control form-control-sm" id="hroDeb_' + r.id + '" value="' + (r.StartTime || '').substring(0, 5) + '" onchange="hresRoRecalcRow(' + r.id + ')"></td>' +
            '<td><input type="time" class="form-control form-control-sm" id="hroFin_' + r.id + '" value="' + (r.EndTime || '').substring(0, 5) + '" onchange="hresRoRecalcRow(' + r.id + ')"></td>' +
            '<td class="text-center small">' + mealLabel(r.dinerdeb, r.dinerfin) + '</td>' +
            '<td class="text-center small">' + mealLabel(r.souperdeb, r.souperfin) + '</td>' +
            '<td class="text-end hres-ro-nb" data-emp="' + curEmp + '" id="nbRo_' + r.id + '">' + nb.toFixed(2) + '</td>' +
            '<td class="text-center"><button type="button" class="btn btn-success btn-sm" title="Enregistrer" onclick="saveHeureRo(' + r.id + ')"><i class="bi bi-check"></i></button></td>' +
            '</tr>';
    });
    closeEmp();

    html += '<tr class="table-danger fw-bold">' +
        '<td colspan="7">TOTAL GÉNÉRAL (' + rows.length + ' lignes)</td>' +
        '<td class="text-end" id="hresRoTotalG">' + gTotal.toFixed(2) + '</td>' +
        '<td></td></tr>';

    tbody.innerHTML = html;
    document.getElementById('resultCount-heures-ro').textContent = rows.length + ' ligne(s)';
}

function hresRoRecalcRow(id) {
    var deb = document.getElementById('hroDeb_' + id).value;
    var fin = document.getElementById('hroFin_' + id).value;
    var meal = Number(document.getElementById('hrorow_' + id).getAttribute('data-meal')) || 0;
    var nb = (deb && fin)
        ? Math.max(0, (Math.abs(hresMinutes(fin) - hresMinutes(deb)) - meal) / 60)
        : 0;
    document.getElementById('nbRo_' + id).textContent = nb.toFixed(2);
    recomputeHeuresRoTotals();
}

function saveHeureRo(id) {
    var deb = document.getElementById('hroDeb_' + id).value;
    var fin = document.getElementById('hroFin_' + id).value;
    $.ajax({
        url: '<?php echo gv_url("samsara_ifta/saveHeureRo"); ?>',
        type: 'POST',
        dataType: 'json',
        data: { id: id, HreDeb: deb, HreFin: fin }
    })
    .done(function(data) {
        if (data.error) { alert(data.error); return; }
        document.getElementById('nbRo_' + id).textContent = Number(data.nbHres).toFixed(2);
        var row = document.getElementById('hrorow_' + id);
        row.classList.add('table-success');
        setTimeout(function() { row.classList.remove('table-success'); }, 1200);
        recomputeHeuresRoTotals();
    })
    .fail(function(xhr) {
        alert('Erreur: ' + (xhr.responseText || xhr.statusText));
    });
}

function recomputeHeuresRoTotals() {
    var emps = {};
    var g = 0;
    document.querySelectorAll('#tbHeuresRo td.hres-ro-nb').forEach(function(td) {
        var e = td.getAttribute('data-emp');
        var v = Number(td.textContent) || 0;
        emps[e] = (emps[e] || 0) + v;
        g += v;
    });
    Object.keys(emps).forEach(function(k) {
        var e = document.getElementById('empRoT_' + k);
        if (e) { e.textContent = emps[k].toFixed(2); }
    });
    var tg = document.getElementById('hresRoTotalG');
    if (tg) { tg.textContent = g.toFixed(2); }
}

function exportHeuresRo(fmt) {
    var range = hresRoRange();
    if (!range) { return; }
    var url = (fmt === 'pdf')
        ? '<?php echo gv_url("samsara_ifta/exportHeuresRoPdf"); ?>'
        : '<?php echo gv_url("samsara_ifta/exportHeuresRoExcel"); ?>';
    window.location.href = url + '?dateDeb=' + range.dateDeb + '&dateFin=' + range.dateFin;
}

// Masquer les contrôles IFTA quand un onglet Heures est actif
['tab-heures', 'tab-heures-ro'].forEach(function (id) {
    document.getElementById(id).addEventListener('shown.bs.tab', function () {
        document.getElementById('iftaCtrls').style.display = 'none';
    });
});
['tab-km', 'tab-on', 'tab-qc'].forEach(function (id) {
    document.getElementById(id).addEventListener('shown.bs.tab', function () {
        document.getElementById('iftaCtrls').style.display = 'flex';
    });
});

// Période par défaut : semaine courante (lundi → dimanche)
(function() {
    var now = new Date();
    var day = (now.getDay() + 6) % 7;
    var deb = new Date(now);
    deb.setDate(now.getDate() - day);
    var fin = new Date(deb);
    fin.setDate(deb.getDate() + 6);
    function iso(d) {
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    document.getElementById('hresDateDeb').value = iso(deb);
    document.getElementById('hresDateFin').value = iso(fin);
    document.getElementById('hresRoDateDeb').value = iso(deb);
    document.getElementById('hresRoDateFin').value = iso(fin);
})();
</script>
</body>
</html>
