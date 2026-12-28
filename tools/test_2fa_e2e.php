<?php

// Test de bout en bout de la 2FA sur gestionvillesci4.local.
// Crée un webuser de test, suit le flux HTTP complet, puis nettoie.
// Usage : php tools/test_2fa_e2e.php   (Apache + MySQL requis)

const BASE      = 'http://gestionvillesci4.local/';
const TEST_MAIL = 'test2fa@example.invalid';
const TEST_PASS = 'Test1234!ab'; // conforme : ≥10 car., chiffre + spécial
const PEPPER    = 'nikajhdgsjgdsdssd';
const TEST_ID   = 999;

require dirname(__DIR__) . '/app/Libraries/Totp.php';
use App\Libraries\Totp;

$fail = 0;
function ok(bool $cond, string $label): void
{
    global $fail;
    echo ($cond ? 'PASS' : 'FAIL') . '  ' . $label . PHP_EOL;
    if (! $cond) {
        $fail++;
    }
}

function isRedir(int $code): bool
{
    return $code === 302 || $code === 303;
}

$db = new mysqli('localhost', 'root', '', 'gestionvilles');
if ($db->connect_error) {
    die('MySQL: ' . $db->connect_error . PHP_EOL);
}

// ─── Préparation : webuser de test ───
$db->query('DELETE FROM webuser WHERE id_user = ' . TEST_ID);
$db->query('DELETE FROM webuser_2fa WHERE id_user = ' . TEST_ID);
$hash  = password_hash(hash_hmac('sha256', TEST_PASS, PEPPER), PASSWORD_DEFAULT);
$id    = TEST_ID;
$login = 'test2fa';
$mail  = TEST_MAIL;
$stmt  = $db->prepare(
    'INSERT INTO webuser (id_user, login, pass, nom, prenom, privilege, email, statut, forcechange)
     VALUES (?, ?, ?, "Test", "DeuxFact", 5, ?, 1, 0)'
);
$stmt->bind_param('isss', $id, $login, $hash, $mail);
ok($stmt->execute(), 'webuser de test créé');

$jar = tempnam(sys_get_temp_dir(), '2fa');

/** Requête HTTP avec jar à cookies partagé ; retourne [code, Location, corps]. */
function http(string $method, string $url, ?array $post = null, ?string $jar = null): array
{
    $c = curl_init(BASE . ltrim($url, '/'));
    curl_setopt_array($c, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER         => true,
    ]);
    if ($jar !== null) {
        curl_setopt($c, CURLOPT_COOKIEJAR, $jar);
        curl_setopt($c, CURLOPT_COOKIEFILE, $jar);
    }
    if ($post !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw  = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $hsz  = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $head = substr($raw, 0, $hsz);
    $body = substr($raw, $hsz);
    $loc  = preg_match('/^Location:\s*(.+)$/mi', $head, $m) ? trim($m[1]) : '';
    curl_close($c);
    return [$code, $loc, $body];
}

/** Secret provisoire affiché sur la page de gestion (section « clé manuelle »). */
function secretEnCours(string $jar): string
{
    [, , $body] = http('GET', '/admin/securite', null, $jar);
    preg_match('/<code class="d-block[^>]*>([A-Z2-7]+)<\/code>/', $body, $m);
    return $m[1] ?? '';
}

/** Codes de secours présents dans un corps de page déjà reçu
 *  (le flash ne survit qu'à une seule requête — extraire du même GET). */
function codesSecoursAffiches(string $body): array
{
    preg_match_all('/<code class="d-block[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})<\/code>/', $body, $mm);
    return $mm[1] ?? [];
}

/** Attend le début de la prochaine fenêtre TOTP (30 s). */
function attendreFenetre(): void
{
    $attente = 31 - (time() % 30);
    echo '… attente ' . $attente . " s (nouvelle fenêtre TOTP)\n";
    sleep($attente);
}

/** Dernier code courriel consigné dans le log dev ([2FA-DEV] … : 123456). */
function codeCourriel(): string
{
    $logs  = glob(dirname(__DIR__) . '/writable/logs/log-*.log') ?: [];
    usort($logs, static fn (string $a, string $b) => filemtime($a) <=> filemtime($b));
    $dernier = end($logs);
    if ($dernier === false) {
        return '';
    }
    preg_match_all('/\[2FA-DEV\] code de connexion pour \S+ : (\d{6})/', file_get_contents($dernier), $m);
    return end($m[1]) ?: '';
}

/** Saisit le code courriel de l'étape /login/code. Retourne [code, Location, corps]. */
function saisirCodeCourriel(string $jar, string $code): array
{
    return http('POST', '/login/code', ['code' => $code], $jar);
}

// ─── 1. Login sans TOTP → code courriel → session ───
[$c, $loc] = http('POST', '/admin/tableau_de_bord', [
    'email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0',
], $jar);
ok(isRedir($c) && str_contains($loc, '/login/code'), 'login sans TOTP → redirect /login/code (got ' . $c . ' → ' . $loc . ')');

// La session n'est PAS encore ouverte : /admin doit refuser l'accès.
[$c, $loc] = http('GET', '/admin', null, $jar);
ok(isRedir($c) && str_contains($loc, '/login'), 'session non ouverte avant le code courriel (got ' . $c . ' → ' . $loc . ')');

// Page de saisie : courriel masqué affiché.
[$c, , $body] = http('GET', '/login/code', null, $jar);
ok($c === 200 && str_contains($body, '••••@'), 'page /login/code affiche le courriel masqué');

// Mauvais code courriel.
http('POST', '/login/code', ['code' => '000000'], $jar);
[, , $body] = http('GET', '/login/code', null, $jar);
ok(str_contains($body, 'Code incorrect'), 'mauvais code courriel rejeté');

// Renvoi immédiat → refus (1/min).
http('POST', '/login/code/renvoyer', [], $jar);
[, , $body] = http('GET', '/login/code', null, $jar);
ok(str_contains($body, 'patienter une minute'), 'renvoi de code bridé à 1/minute');

// Bon code courriel → session ouverte.
$codeMail = codeCourriel();
ok($codeMail !== '', 'code courriel lu dans le log dev (' . ($codeMail ?: 'absent') . ')');
[$c, $loc] = saisirCodeCourriel($jar, $codeMail);
ok(isRedir($c) && str_contains($loc, '/admin'), 'code courriel accepté → /admin (got ' . $c . ' → ' . $loc . ')');
[$c] = http('GET', '/admin', null, $jar);
ok($c === 200, 'session ouverte après le code courriel (got ' . $c . ')');

// ─── 1b. Cookie périmé/valide-mais-sans-ligne : l'id est RÉUTILISÉ
// (sinon le vieux cookie du navigateur gagne et la session n'est pas vue).
// L'attente du code courriel vit dans ci4_session — il faut relayer
// les DEUX cookies à l'étape du code, comme le ferait un navigateur. ───
$stale = 'stale0000000000000000000000000aa';
$c = curl_init(BASE . 'admin/tableau_de_bord');
curl_setopt_array($c, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query(['email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0']),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_COOKIE         => 'ci_session=' . $stale,
]);
$raw  = curl_exec($c);
$head = substr($raw, 0, curl_getinfo($c, CURLINFO_HEADER_SIZE));
curl_close($c);
preg_match_all('/^Set-Cookie: ci_session=([0-9a-z]+)/mi', $head, $scm);
$ids = array_unique($scm[1] ?? []);
ok(count($ids) === 1 && $ids[0] === $stale, 'cookie périmé → id réutilisé (got ' . implode(',', $ids ?: ['aucun']) . ')');
preg_match('/^Set-Cookie: ci4_session=([0-9a-z]+)/mi', $head, $sc4);
$ci4 = $sc4[1] ?? '';
ok($ci4 !== '', 'cookie ci4_session posé pour l\'attente du code');
// Étape du code : les deux cookies ensemble → session ouverte.
$c = curl_init(BASE . 'login/code');
curl_setopt_array($c, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query(['code' => codeCourriel()]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_COOKIE         => 'ci_session=' . $stale . '; ci4_session=' . $ci4,
]);
$raw = curl_exec($c);
$loc = (preg_match('/^Location:\s*(.+)$/mi', substr($raw, 0, curl_getinfo($c, CURLINFO_HEADER_SIZE)), $m)) ? trim($m[1]) : '';
ok(str_contains($loc, '/admin'), 'code courriel avec cookie réutilisé → /admin (got ' . $loc . ')');
curl_close($c);
$c = curl_init(BASE . 'admin');
curl_setopt_array($c, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
    CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIE => 'ci_session=' . $stale,
]);
curl_exec($c);
ok(curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200, 'GET /admin avec l\'id réutilisé → 200');
curl_close($c);
// Quitte cette session avant la suite.
$c = curl_init(BASE . 'admin/quitter');
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => 'ci_session=' . $stale]);
curl_exec($c);
curl_close($c);

// ─── 2. Page de gestion → secret provisoire dans la page ───
[$c, $loc, $body] = http('GET', '/admin/securite', null, $jar);
ok($c === 200 && str_contains($body, 'Enregistrer'), 'GET /admin/securite affiche le QR/secret');
$secret = secretEnCours($jar);
ok($secret !== '', 'secret provisoire lu dans la page (' . ($secret !== '' ? substr($secret, 0, 6) . '…' : 'absent') . ')');

// ─── 3. Activation avec un mauvais puis le bon code ───
http('POST', '/admin/securite', ['action' => 'activer', 'code' => '000000'], $jar);
[, , $body] = http('GET', '/admin/securite', null, $jar);
ok(str_contains($body, 'Code incorrect'), 'mauvais code rejeté à l\'activation');

$code = Totp::code($secret);
http('POST', '/admin/securite', ['action' => 'activer', 'code' => $code], $jar);
[, , $body] = http('GET', '/admin/securite', null, $jar);
ok(str_contains($body, 'Application enregistrée'), 'activation confirmée');
$secours = codesSecoursAffiches($body);
ok(count($secours) === 8, '8 codes de secours affichés (got ' . count($secours) . ')');

$r   = $db->query('SELECT secret FROM webuser_2fa WHERE id_user = ' . TEST_ID);
$row = $r->fetch_assoc();
ok($row !== null && $row['secret'] !== $secret, 'secret chiffré en base (≠ clair)');

// ─── 4. Logout → login → étape 2 ───
http('GET', '/admin/quitter', null, $jar);
[$c, $loc] = http('POST', '/admin/tableau_de_bord', [
    'email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0',
], $jar);
ok(isRedir($c) && str_contains($loc, '/login/2fa'), 'login avec 2FA → redirect /login/2fa (got ' . $c . ' → ' . $loc . ')');

// La session n'est PAS encore ouverte : /admin doit refuser l'accès.
[$c, $loc] = http('GET', '/admin', null, $jar);
ok(isRedir($c) && str_contains($loc, '/login'), 'session non ouverte avant le code (got ' . $c . ' → ' . $loc . ')');

// Mauvais code
$faux = '123456' === Totp::code($secret) ? '654321' : '123456';
http('POST', '/login/2fa', ['code' => $faux], $jar);
[, , $body] = http('GET', '/login/2fa', null, $jar);
ok(str_contains($body, 'Code incorrect'), 'mauvais code rejeté au login');

// Bon code TOTP — nouvelle fenêtre (l'anti-rejeu refuse le code
// d'activation, mémorisé comme dernier code utilisé).
attendreFenetre();
$codeNow = Totp::code($secret);
[$c, $loc] = http('POST', '/login/2fa', ['code' => $codeNow], $jar);
ok(isRedir($c) && str_contains($loc, '/admin'), 'code TOTP accepté → /admin (got ' . $c . ' → ' . $loc . ')');
[$c] = http('GET', '/admin', null, $jar);
ok($c === 200, 'session ouverte après le code (got ' . $c . ')');

// ─── 5. Anti-rejeu : le même code TOTP ne doit pas resservir ───
http('GET', '/admin/quitter', null, $jar);
http('POST', '/admin/tableau_de_bord', ['email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0'], $jar);
http('POST', '/login/2fa', ['code' => $codeNow], $jar);
[, , $body] = http('GET', '/login/2fa', null, $jar);
ok(str_contains($body, 'Code incorrect'), 'anti-rejeu : même code TOTP refusé');

// ─── 6. Code de secours (usage unique) ───
$codeSecours = $secours[0];
[$c, $loc] = http('POST', '/login/2fa', ['code' => $codeSecours], $jar);
ok(isRedir($c) && str_contains($loc, '/admin'), 'code de secours accepté → /admin (got ' . $c . ' → ' . $loc . ')');

http('GET', '/admin/quitter', null, $jar);
http('POST', '/admin/tableau_de_bord', ['email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0'], $jar);
http('POST', '/login/2fa', ['code' => $codeSecours], $jar);
[, , $body] = http('GET', '/login/2fa', null, $jar);
ok(str_contains($body, 'Code incorrect'), 'code de secours consommé refusé');

// ─── 7. Désactivation avec un code de secours restant ───
[$c, $loc] = http('POST', '/login/2fa', ['code' => $secours[1]], $jar);
ok(isRedir($c) && str_contains($loc, '/admin'), 'reconnexion avec un autre code de secours');
// Désactivation avec un code de secours (le TOTP courant est le
// « dernier code » du login → anti-rejeu le refuserait dans la fenêtre).
http('POST', '/admin/securite', ['action' => 'desactiver', 'code' => $secours[2]], $jar);
[, , $body] = http('GET', '/admin/securite', null, $jar);
ok(str_contains($body, 'Application retirée'), 'désactivation confirmée');
$r = $db->query('SELECT COUNT(*) n FROM webuser_2fa WHERE id_user = ' . TEST_ID);
ok((int) $r->fetch_assoc()['n'] === 0, 'ligne webuser_2fa supprimée');

// ─── 8. Verrouillage après 5 échecs ───
// Réactivation via l'app (session encore ouverte) puis 5 codes erronés.
$secret2 = secretEnCours($jar);
http('POST', '/admin/securite', ['action' => 'activer', 'code' => Totp::code($secret2)], $jar);
[, , $body] = http('GET', '/admin/securite', null, $jar);
ok(str_contains($body, 'Application enregistrée'), 'réactivation pour le test de verrou');

http('GET', '/admin/quitter', null, $jar);
http('POST', '/admin/tableau_de_bord', ['email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0'], $jar);
for ($i = 0; $i < 5; $i++) {
    http('POST', '/login/2fa', ['code' => '000' . $i], $jar);
}
http('POST', '/login/2fa', ['code' => '000999'], $jar);
[, , $body] = http('GET', '/login/2fa', null, $jar);
ok(str_contains($body, 'tentatives'), 'verrou 15 min après 5 échecs');
$r = $db->query('SELECT verrou_jusqu FROM webuser_2fa WHERE id_user = ' . TEST_ID);
ok(strtotime($r->fetch_assoc()['verrou_jusqu']) > time(), 'verrou_jusqu enregistré en base');

// ─── 9. Table absente → repli sur le code courriel (déploiement incomplet) ───
$db->query('DROP TABLE webuser_2fa');
http('GET', '/admin/quitter', null, $jar);
[$c, $loc] = http('POST', '/admin/tableau_de_bord', [
    'email' => TEST_MAIL, 'password' => TEST_PASS, 'from' => '0',
], $jar);
ok(isRedir($c) && str_contains($loc, '/login/code'), 'table absente → repli code courriel (got ' . $c . ' → ' . $loc . ')');
[$c, $loc] = saisirCodeCourriel($jar, codeCourriel());
ok(isRedir($c) && str_contains($loc, '/admin'), 'table absente → session ouverte via le code (got ' . $c . ' → ' . $loc . ')');
// La page de gestion affiche un message explicite au lieu d'une 500.
[$c, , $body] = http('GET', '/admin/securite', null, $jar);
ok($c === 200 && str_contains($body, 'non configurée'), 'page /admin/securite sans la table → message explicite');
$sql = file_get_contents(__DIR__ . '/webuser_2fa.sql');
$db->multi_query($sql);
do { $db->store_result(); } while ($db->more_results() && $db->next_result());

// ─── 10. Politique de mot de passe : mdp faible → changement forcé ───
// On pose volontairement un mot de passe FAIBLE : la connexion pose
// forcechange=1 et la session aboutit sur /login/change, pas /admin.
$faible     = 'abc123';
$hashFaible = password_hash(hash_hmac('sha256', $faible, PEPPER), PASSWORD_DEFAULT);
$db->query('UPDATE webuser SET pass = \'' . $db->real_escape_string($hashFaible) . '\', forcechange = 0 WHERE id_user = ' . TEST_ID);

http('GET', '/admin/quitter', null, $jar);
[$c, $loc] = http('POST', '/admin/tableau_de_bord', [
    'email' => TEST_MAIL, 'password' => $faible, 'from' => '0',
], $jar);
ok(isRedir($c) && str_contains($loc, '/login/code'), 'mdp faible → étape code courriel quand même (got ' . $c . ' → ' . $loc . ')');
[$c, $loc] = saisirCodeCourriel($jar, codeCourriel());
ok(isRedir($c) && str_contains($loc, '/login/change'), 'mdp faible → changement forcé après le code (got ' . $c . ' → ' . $loc . ')');
$r = $db->query('SELECT forcechange FROM webuser WHERE id_user = ' . TEST_ID);
ok((string) $r->fetch_assoc()['forcechange'] === '1', 'forcechange = 1 écrit en base');

// Règle côté endpoint AJAX de validation.
[, , $body] = http('GET', '/login/validstrong?password=' . rawurlencode('Test1234!'), null, $jar);
ok($body === '0', 'validstrong : 9 caractères refusés (got ' . var_export(trim($body), true) . ')');
[, , $body] = http('GET', '/login/validstrong?password=' . rawurlencode('Test1234!ab'), null, $jar);
ok($body === '1', 'validstrong : ≥10 car. + chiffre + spécial accepté');
[, , $body] = http('GET', '/login/validstrong?password=' . rawurlencode('abcdefghijk'), null, $jar);
ok($body === '0', 'validstrong : sans chiffre ni spécial refusé');

// postchange anonyme (ni session ni timetoreset valide) → 403.
[$c] = http('GET', '/login/postchange?email=' . rawurlencode(TEST_MAIL) . '&passnew=' . rawurlencode(TEST_PASS), null, null);
ok($c === 403, 'postchange sans session ni lien valide → 403 (got ' . $c . ')');

// postchange avec un nouveau mdp faible → refus explicite, form réaffiché.
[, , $body] = http('GET', '/login/postchange?email=' . rawurlencode(TEST_MAIL)
    . '&passnew=' . rawurlencode('Test1234!') . '&passchange=' . rawurlencode($faible), null, $jar);
ok(str_contains($body, '10 caractères'), 'postchange : nouveau mdp faible refusé avec message');

// postchange conforme en session → accepté, forcechange remis à 0.
[$c, , $body] = http('GET', '/login/postchange?email=' . rawurlencode(TEST_MAIL)
    . '&passnew=' . rawurlencode(TEST_PASS) . '&passchange=' . rawurlencode($faible), null, $jar);
ok($c === 200 && ! str_contains($body, '10 caractères'), 'postchange : mdp conforme accepté (got ' . $c . ')');
$r = $db->query('SELECT forcechange FROM webuser WHERE id_user = ' . TEST_ID);
ok((string) $r->fetch_assoc()['forcechange'] === '0', 'forcechange remis à 0 après le changement');

// ─── 11. Politique de mot de passe — citoyen (villesrecipiendaire) ───
const VILLE_ID   = 999999;
const VILLE_MAIL = 'testville@example.invalid';
const VILLE_PASS = 'Ville1234!x'; // conforme : ≥10 car., chiffre + spécial
const VILLE_KEY  = 'niKa64982c4edeb0brdf23vf'; // VilleService::KEYSHA

$db->query('DELETE FROM villesrecipiendaire WHERE id = ' . VILLE_ID);
$k = "UNHEX(SHA2('" . VILLE_KEY . "',512))";
ok($db->query(
    "INSERT INTO villesrecipiendaire
        (id, idville, rang, email, password, nom, prenom, forcechange, place, uniqueid)
     VALUES (" . VILLE_ID . ", 58, 1,
             AES_ENCRYPT('" . VILLE_MAIL . "', $k),
             AES_ENCRYPT('abc123', $k),
             'Test', 'Ville', b'0', 1, 'TESTUNIQ123')"
), 'citoyen de test créé (mdp volontairement faible)');

$jar2 = tempnam(sys_get_temp_dir(), 'ville');

// Login citoyen avec mdp faible → forcechange posé → /villes/login/change.
[$c, $loc] = http('POST', '/villes/tdb/fr', [
    'email' => VILLE_MAIL, 'password' => 'abc123',
], $jar2);
ok(isRedir($c) && str_contains($loc, '/villes/login/change'), 'citoyen mdp faible → /villes/login/change (got ' . $c . ' → ' . $loc . ')');
$r = $db->query('SELECT forcechange+0 AS fc FROM villesrecipiendaire WHERE id = ' . VILLE_ID);
ok((string) $r->fetch_assoc()['fc'] === '1', 'forcechange = 1 en base (citoyen)');
// Le login AES a aussi déclenché la migration paresseuse vers bcrypt.
$r = $db->query('SELECT password FROM villesrecipiendaire WHERE id = ' . VILLE_ID);
ok(str_starts_with((string) $r->fetch_assoc()['password'], '$2y$'), 'blob AES migré en hachage bcrypt au login');

// Règle côté endpoint AJAX ville.
[, , $body] = http('GET', '/villes/login/validstrong?password=' . rawurlencode('Test1234!'), null, $jar2);
ok($body === '0', 'villes/validstrong : 9 caractères refusés');
[, , $body] = http('GET', '/villes/login/validstrong?password=' . rawurlencode(VILLE_PASS), null, $jar2);
ok($body === '1', 'villes/validstrong : conforme accepté');

// postchange anonyme → 403 ; en session + mdp faible → refus explicite.
[$c] = http('GET', '/villes/login/postchange?email=' . rawurlencode(VILLE_MAIL)
    . '&passnew=' . rawurlencode(VILLE_PASS), null, null);
ok($c === 403, 'villes/postchange sans session ni lien valide → 403 (got ' . $c . ')');
[, , $body] = http('GET', '/villes/login/postchange?email=' . rawurlencode(VILLE_MAIL)
    . '&passnew=' . rawurlencode('Test1234!') . '&passchange=' . rawurlencode('abc123'), null, $jar2);
ok(str_contains($body, '10 caract'), 'villes/postchange : nouveau mdp faible refusé avec message');

// postchange conforme en session → accepté, forcechange remis à 0.
[$c, $loc] = http('GET', '/villes/login/postchange?email=' . rawurlencode(VILLE_MAIL)
    . '&passnew=' . rawurlencode(VILLE_PASS) . '&passchange=' . rawurlencode('abc123'), null, $jar2);
ok(isRedir($c), 'villes/postchange : mdp conforme accepté (got ' . $c . ' → ' . $loc . ')');
$r = $db->query('SELECT forcechange+0 AS fc FROM villesrecipiendaire WHERE id = ' . VILLE_ID);
ok((string) $r->fetch_assoc()['fc'] === '0', 'forcechange citoyen remis à 0 après le changement');

// Le nouveau mot de passe conforme connecte sans redirection forcée.
[$c, $loc] = http('POST', '/villes/tdb/fr', [
    'email' => VILLE_MAIL, 'password' => VILLE_PASS,
], $jar2);
ok($c === 200 && ! str_contains($loc, 'login/change'), 'citoyen mdp conforme → accueil sans changement forcé (got ' . $c . ')');

// ─── Nettoyage ───
$db->query('DELETE FROM villesrecipiendaire WHERE id = ' . VILLE_ID);
$db->query('DELETE FROM webuser_2fa WHERE id_user = ' . TEST_ID);
$db->query('DELETE FROM webuser WHERE id_user = ' . TEST_ID);
unlink($jar);
if (isset($jar2)) { unlink($jar2); }

echo PHP_EOL . ($fail === 0 ? 'TOUT PASSE' : $fail . ' ÉCHEC(S)') . PHP_EOL;
exit($fail === 0 ? 0 : 1);
