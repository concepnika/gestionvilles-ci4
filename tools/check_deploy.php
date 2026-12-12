<?php
// Diagnostic de deploiement WHC.
// A deposer dans public/ (a cote de index.php) puis visiter
//   https://dev.robert-daoust.ca/check_deploy.php
// SUPPRIMER le fichier apres usage.
header('Content-Type: text/plain; charset=utf-8');

$root = dirname(__DIR__); // racine CI4 = parent de public/
echo "== Racine detectee : $root ==\n\n";

// 1. La vue samsara contient-elle le nouvel onglet ?
$view = $root . '/app/Views/samsara/ontario_km.php';
echo "[vue] $view\n";
if (is_file($view)) {
    $src = file_get_contents($view);
    echo "  taille=" . filesize($view) . " o, mtime=" . date('Y-m-d H:i:s', filemtime($view)) . "\n";
    echo "  'tab-heures' present : " . (strpos($src, 'tab-heures') !== false ? 'OUI (nouvelle version)' : 'NON (ANCIENNE VERSION)') . "\n";
} else {
    echo "  FICHIER ABSENT\n";
}

// 2. Le controleur a-t-il getHeures ?
$ctl = $root . '/app/Controllers/SamsaraIfta.php';
echo "\n[controleur] $ctl\n";
if (is_file($ctl)) {
    $src = file_get_contents($ctl);
    echo "  'function getHeures' : " . (strpos($src, 'function getHeures') !== false ? 'OUI' : 'NON (ancienne version)') . "\n";
    echo "  mtime=" . date('Y-m-d H:i:s', filemtime($ctl)) . "\n";
} else {
    echo "  FICHIER ABSENT\n";
}

// 3. Routes declarees ?
$routes = $root . '/app/Config/Routes.php';
echo "\n[routes] getHeures present : " . (is_file($routes) && strpos(file_get_contents($routes), 'getHeures') !== false ? 'OUI' : 'NON') . "\n";

// 4. PhpSpreadsheet present ?
echo "\n[vendor] phpoffice/phpspreadsheet : " . (is_dir($root . '/vendor/phpoffice/phpspreadsheet') ? 'OUI' : 'ABSENT -> export Excel en 500') . "\n";
echo "[vendor] fpdf : " . (is_file($root . '/app/Libraries/Pdf/fpdf.php') ? 'OUI' : 'ABSENT -> export PDF en 500') . "\n";

// 5. Assets vue
echo "\n[assets] jquery : " . (is_file($root . '/public/assets/bower_components/jquery/dist/jquery.min.js') ? 'OUI' : 'ABSENT') . "\n";
echo "[assets] bootstrap5 css : " . (is_file($root . '/public/assets/vendor5/bootstrap.min.css') ? 'OUI' : 'ABSENT') . "\n";

// 6. OPcache = cause classique de « vieille page »
echo "\n[opcache] enabled : " . (function_exists('opcache_get_status') && ($s = @opcache_get_status(false)) ? var_export($s['opcache_enabled'], true) : 'non detecte') . "\n";
if (function_exists('opcache_get_configuration')) {
    $c = @opcache_get_configuration();
    if ($c) {
        echo "[opcache] validate_timestamps=" . var_export($c['directives']['opcache.validate_timestamps'], true)
            . " revalidate_freq=" . var_export($c['directives']['opcache.revalidate_freq'], true) . "\n";
        echo "  -> validate_timestamps=0 : le PHP en cache NE SE MET PAS A JOUR tout seul (redemarrage PHP requis)\n";
    }
}
echo "\nPHP " . PHP_VERSION . " | serveur : " . ($_SERVER['SERVER_SOFTWARE'] ?? '?') . "\n";
