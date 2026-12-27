<?php
// Fix des permissions après extraction d'un ZIP sur WHC (cPanel pose
// les fichiers en 666 → Apache/suexec les refuse → 500).
//
// Usage : copier ce fichier dans public/ sur le serveur, le passer en
// 644, ouvrir https://<hote>/fixperms.php une fois, puis LE SUPPRIMER.
// Il corrige tout sous la racine du projet (parent de public/) :
// fichiers → 644, dossiers → 755.
// Les dossiers de données (appfiles/upload*, userfiles, writable/*)
// sont SAUTÉS : ils existaient déjà avec les bonnes permissions et
// contiennent des Go — les parcourir ferait expirer le script.

set_time_limit(0);
$root = dirname(__DIR__);
header('Content-Type: text/plain; charset=utf-8');

// Préfixes relatifs exclus du parcours (données, pas le code livré).
$exclus = ['appfiles/upload', 'appfiles/uploads', 'appfiles/userfiles',
           'writable/cache', 'writable/logs', 'writable/session',
           'writable/uploads', 'vendor', '.git'];

$dirs = $files = 0;
$errors = [];

$it = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function ($cur) use ($root, $exclus): bool {
            if (! $cur->isDir()) {
                return true;
            }
            $rel = str_replace('\\', '/', substr($cur->getPathname(), strlen($root) + 1));
            foreach ($exclus as $ex) {
                if ($rel === $ex || str_starts_with($rel, $ex . '/')) {
                    return false;
                }
            }
            return true;
        }
    ),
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
    echo "ECHECS (" . count($errors) . ") :\n" . implode("\n", array_slice($errors, 0, 20)) . "\n";
}
echo "\nTermine — SUPPRIMEZ ce fichier maintenant.\n";
