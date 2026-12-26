<?php
/**
 * Renomme les tickets PDF de ramassage vers le nouveau format,
 * en lisant les fichiers sur disque — AUCUN acces base de donnees.
 *
 *   AVANT : VALLEYFIELD_D_12_23_2026-04-06.pdf
 *   APRES : 06-AVRIL-2026 - VALLEYFIELD - D - 12.23.pdf
 *
 * Usage CLI (dry-run par defaut — rien n'est modifie) :
 *   php rename_pdf_tickets.php
 *   php rename_pdf_tickets.php --apply
 *   php rename_pdf_tickets.php --apply --root="/path/docroot"
 *
 * Usage navigateur (WHC sans SSH) :
 *   1) Renseigner HTTP_KEY ci-dessous.
 *   2) Uploader ce fichier dans le dossier web (ex. public/ ou tools/).
 *   3) Dry-run : https://dev.robert-daoust.ca/rename_pdf_tickets.php?key=VOTRE_CLE
 *      Apply   : https://dev.robert-daoust.ca/rename_pdf_tickets.php?key=VOTRE_CLE&apply=1
 *      Autre dossier : ...&root=/home/sanivan/robert-daoust.ca
 *   4) SUPPRIMER le fichier du serveur apres usage.
 */

// -- A RENSEIGNER ---------------------------------------------
const HTTP_KEY = 'eli2ccc34';   // OBLIGATOIRE en HTTP
// -------------------------------------------------------------

$IS_CLI = (PHP_SAPI === 'cli');
$ROOT   = null;
$APPLY  = false;

function out(string $msg): void
{
    echo $msg . "\n";
    if (ob_get_level() > 0) {
        ob_flush();
    }
    flush();
}

function fail(string $msg): void
{
    out('ERREUR : ' . $msg);
    exit(1);
}

if ($IS_CLI) {
    foreach (array_slice($argv ?? [], 1) as $arg) {
        if ($arg === '--apply') { $APPLY = true; }
        elseif (str_starts_with($arg, '--root=')) { $ROOT = substr($arg, 7); }
        else { fail("Argument inconnu : $arg"); }
    }
} else {
    header('Content-Type: text/plain; charset=utf-8');
    if (HTTP_KEY === '' || ! hash_equals(HTTP_KEY, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit("Interdit.\n");
    }
    $APPLY = ($_GET['apply'] ?? '') === '1';
    $ROOT  = $_GET['root'] ?? null;
}

// Auto-detect : dossier courant, parents du script, ou legacy local.
// On accepte soit un docroot contenant uploads/pdf_tickets, soit
// directement le dossier uploads/pdf_tickets.
if ($ROOT === null) {
    foreach ([getcwd(), __DIR__, dirname(__DIR__), 'E:/Serveur Cloud/GestionVilles'] as $cand) {
        if (is_dir($cand . '/uploads/pdf_tickets')) { $ROOT = $cand . '/uploads/pdf_tickets'; break; }
    }
} elseif (is_dir($ROOT . '/uploads/pdf_tickets')) {
    $ROOT .= '/uploads/pdf_tickets';
}
if ($ROOT === null || ! is_dir($ROOT)) {
    fail("uploads/pdf_tickets introuvable — passez --root=<docroot ou dossier pdf_tickets>");
}
$ROOT = rtrim(str_replace('\\', '/', (string) $ROOT), '/');
out(($APPLY ? '** APPLY **' : 'DRY-RUN') . " — dir: $ROOT\n");

const MOIS_FR = [
    '01' => 'JANVIER', '02' => 'FÉVRIER', '03' => 'MARS', '04' => 'AVRIL',
    '05' => 'MAI', '06' => 'JUIN', '07' => 'JUILLET', '08' => 'AOÛT',
    '09' => 'SEPTEMBRE', '10' => 'OCTOBRE', '11' => 'NOVEMBRE', '12' => 'DÉCEMBRE',
];

/** Ancien nom -> nouveau nom (null = deja nouveau format ou non reconnu). */
function nouveauNom(string $old): ?string
{
    // Deja au nouveau format (JJ-MOIS-AAAA - ...)
    if (preg_match('/^\d{2}-[A-ZÀ-Ý]+-\d{4} - /u', $old) === 1) {
        return null;
    }
    // VILLE_M_TONNAGE_YYYY-MM-DD[n].pdf — tonnage avec _ ou . ou ,
    // ex: ST-LAZARE_O_0_2026-04-271.pdf  (le 1 = dedup ajoute avant .pdf)
    if (preg_match('/^(.*)_([A-Za-zÀ-Ý])_([0-9]+(?:[.,_][0-9]+)?)_(\d{4})-(\d{2})-(\d{2})(\d*)\.pdf$/u', $old, $m) !== 1) {
        return null;
    }
    [, $ville, $matiere, $tonnage, $annee, $mois, $jour, $dedup] = $m;
    if (! isset(MOIS_FR[$mois])) {
        return null;
    }
    $ville = trim(str_replace('_', '-', $ville));
    $tonnage = (string) (float) str_replace(['_', ','], '.', $tonnage);
    if ($tonnage === '') {
        $tonnage = '0';
    }
    $parts = [$jour . '-' . MOIS_FR[$mois] . '-' . $annee];
    if ($ville !== '') {
        $parts[] = $ville;
    }
    if ($matiere !== '') {
        $parts[] = mb_strtoupper($matiere);
    }
    $parts[] = $tonnage;
    return implode(' - ', $parts) . ($dedup !== '' ? ' (' . ((int) $dedup + 1) . ')' : '') . '.pdf';
}

// Scan recursif des PDF sous uploads/pdf_tickets (YYYY/MM/...)
$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($ROOT, FilesystemIterator::SKIP_DOTS)
);
$renamed = $skipped = $errors = 0;

foreach ($iter as $file) {
    if (! $file->isFile() || strtolower($file->getExtension()) !== 'pdf') {
        continue;
    }
    $old = $file->getFilename();
    $new = nouveauNom($old);
    if ($new === null) {
        out("SKIP   {$old}");
        $skipped++;
        continue;
    }

    $fsOld = $file->getPathname();
    $fsNew = $file->getPath() . '/' . $new;

    // Collision : ajoute ' (n)' au besoin
    $n = 2;
    while ($new !== $old && file_exists($fsNew)) {
        $base = preg_replace('/ \(\d+\)\.pdf$/', '', $new);
        $base = substr($base, 0, -4); // retire .pdf
        $new = $base . ' (' . $n++ . ').pdf';
        $fsNew = $file->getPath() . '/' . $new;
    }
    if ($new === $old) {
        $skipped++;
        continue;
    }

    out(($APPLY ? 'RENAME ' : 'WOULD  ') . "{$old}  =>  {$new}");
    if ($APPLY && ! rename($fsOld, $fsNew)) {
        out('   ERREUR rename fichiersysteme');
        $errors++;
        continue;
    }
    $renamed++;
}

out("\n=== {$renamed} renomme(s), {$skipped} ignore(s), {$errors} erreur(s) ===");
if (! $APPLY) {
    out('Relancer avec --apply (CLI) ou &apply=1 (URL) pour appliquer.');
}
