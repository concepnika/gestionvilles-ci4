<?php
// Fix des permissions après extraction d'un ZIP sur WHC (cPanel pose
// les fichiers/dossiers en 666 → Apache refuse les scripts → 500, et
// un dossier sans +x rend tout include impossible).
//
// Usage : copier ce fichier dans public/ sur le serveur (un upload
// File Manager le crée en 644), ouvrir https://<hote>/fixperms.php
// une fois, puis LE SUPPRIMER. Corrige tout sous la racine du projet
// (parent de public/) : fichiers → 644, dossiers → 755.
//
// Ne parcourt PAS récursivement d'entrée : il corrige un dossier AVANT
// de le lister (BFS) — nécessaire quand des dossiers ont perdu +x.

set_time_limit(0);
$root = realpath(dirname(__DIR__));
header('Content-Type: text/plain; charset=utf-8');
echo "Racine : {$root}\n\n";

// Chemin rapide : find/chmod via le shell si dispo.
$shellOk = function_exists('shell_exec')
    && trim((string) @shell_exec('echo ok')) === 'ok';
if ($shellOk) {
    $r = escapeshellarg($root);
    echo shell_exec("find {$r} -type f -exec chmod 644 {} + 2>&1; "
        . "find {$r} -type d -exec chmod 755 {} + 2>&1; "
        . "echo FIND_OK\n");
    echo "Termine via shell — SUPPRIMEZ ce fichier maintenant.\n";
    exit(0);
}

// Repli : BFS — corriger le dossier AVANT de globber son contenu.
$skip  = ['appfiles/upload', 'appfiles/uploads', 'appfiles/userfiles'];
$dirs = $files = 0;
$errors = [];
$queue = [$root];

while ($queue !== []) {
    $dir = array_shift($queue);
    if (@chmod($dir, 0755)) {
        $dirs++;
    } else {
        $errors[] = "dir {$dir}";
    }
    $rel = str_replace('\\', '/', substr($dir, strlen($root) + 1));
    foreach ($skip as $ex) {
        if ($rel === $ex) {
            continue 2;   // ne pas descendre dans les Go de données
        }
    }
    foreach ((array) @glob($dir . '/*') as $p) {
        if (is_dir($p)) {
            $queue[] = $p;
        } elseif (@chmod($p, 0644)) {
            $files++;
        } else {
            $errors[] = "file {$p}";
        }
    }
}

echo "Dossiers en 755 : {$dirs}\n";
echo "Fichiers en 644 : {$files}\n";
if ($errors !== []) {
    echo "ECHECS (" . count($errors) . ") :\n" . implode("\n", array_slice($errors, 0, 20)) . "\n";
}
echo "\nTermine — SUPPRIMEZ ce fichier maintenant.\n";
