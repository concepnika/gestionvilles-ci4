<?php

// Convertit les mots de passe citoyens (villesrecipiendaire.password)
// du blob AES réversible Legacy en hachage bcrypt (HMAC-SHA256 pepperé
// + password_hash — même schéma que webuser, pepper = KEYSHA Ville).
//
// Idempotent : les lignes déjà hachées ($2y$…) sont sautées.
// Pré-requis : exécuter tools/villes_mdp_hash.sql (colonne → 255).
//
// Usage CLI : php tools/migrate_ville_passwords.php
// Usage web : copier dans public/ sur WHC, appeler une fois, SUPPRIMER
//             (même recette que fixperms_whc.php — lit le .env projet).

const KEYSHA = 'niKa64982c4edeb0brdf23vf'; // VilleService::KEYSHA

// Racine du projet : tools/ en CLI, public/ en mode web.
$root = is_dir(dirname(__DIR__) . '/app') ? dirname(__DIR__) : dirname((string) getcwd());

// Credentials depuis .env (parser maison — les clés ont des points).
$env = [];
foreach (file($root . '/.env') ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim(trim($v), "'\"");
}

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

$db = new mysqli(
    $env['database.default.hostname'] ?? 'localhost',
    $env['database.default.username'] ?? 'root',
    $env['database.default.password'] ?? '',
    $env['database.default.database'] ?? 'gestionvilles'
);
if ($db->connect_error) {
    exit('MySQL: ' . $db->connect_error . PHP_EOL);
}
echo 'Base : ' . ($env['database.default.database'] ?? 'gestionvilles') . PHP_EOL;

$k   = $db->real_escape_string(KEYSHA);
$res = $db->query(
    "SELECT id, AES_DECRYPT(password, UNHEX(SHA2('$k',512))) AS clair
     FROM villesrecipiendaire
     WHERE password NOT LIKE '\$2y\$%'"
);
if (! $res) {
    exit('SELECT: ' . $db->error . PHP_EOL);
}

$migres = $sautes = $erreurs = 0;
foreach ($res->fetch_all(MYSQLI_ASSOC) as $row) {
    $clair = (string) ($row['clair'] ?? '');
    if ($clair === '') {
        echo '  #' . $row['id'] . " : déchiffrement vide — SAUTÉ\n";
        $sautes++;
        continue;
    }
    $hash = $db->real_escape_string(
        password_hash(hash_hmac('sha256', $clair, KEYSHA), PASSWORD_DEFAULT)
    );
    if ($db->query('UPDATE villesrecipiendaire SET password = \'' . $hash . '\' WHERE id = ' . (int) $row['id'])) {
        $migres++;
    } else {
        echo '  #' . $row['id'] . ' : ' . $db->error . "\n";
        $erreurs++;
    }
}

echo PHP_EOL . "Migrés : $migres / Sautés : $sautes / Erreurs : $erreurs" . PHP_EOL;
if (PHP_SAPI !== 'cli') {
    echo PHP_EOL . 'Terminé — SUPPRIMEZ ce fichier maintenant.' . PHP_EOL;
}
exit($erreurs === 0 ? 0 : 1);
