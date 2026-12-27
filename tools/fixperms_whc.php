<?php
// Fix des permissions après extraction d'un ZIP sur WHC (cPanel pose
// les fichiers en 666 → Apache/suexec les refuse → 500).
//
// Usage : copier ce fichier dans public/ sur le serveur, le passer en
// 644, ouvrir https://<hote>/fixperms.php une fois, puis LE SUPPRIMER.
// Il corrige tout sous la racine du projet (parent de public/) :
// fichiers → 644, dossiers → 755.

$root = dirname(__DIR__);
header('Content-Type: text/plain; charset=utf-8');

$dirs = 0;
$files = 0;
$errors = [];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $p) {
    $path = $p->getPathname();
    if ($p->isDir()) {
        if (chmod($path, 0755)) {
            $dirs++;
        } else {
            $errors[] = $path;
        }
    } else {
        if (chmod($path, 0644)) {
            $files++;
        } else {
            $errors[] = $path;
        }
    }
}

echo "Dossiers en 755 : {$dirs}\n";
echo "Fichiers en 644 : {$files}\n";
if ($errors !== []) {
    echo "ECHECS (" . count($errors) . ") :\n" . implode("\n", $errors) . "\n";
}
echo "\nTermine — SUPPRIMEZ ce fichier maintenant.\n";
