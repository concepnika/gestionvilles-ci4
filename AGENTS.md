# AGENTS.md — État du projet GestionVilles CI4

> Point de départ pour une nouvelle session de travail.
> Voir aussi `MIGRATION.md` (historique phases 1–2, analyse du code Legacy).
> Attention : la section « Déploiement local » de MIGRATION.md décrit
> l'ANCIEN montage (même hôte + Alias /ci4). Le montage actuel est
> décrit ici.

## Contexte

Migration strangler Legacy → CI4 de l'app GestionVilles.

- **Repo** : `https://github.com/concepnika/gestionvilles-ci4` (branche `main`)
- **App Legacy (source de référence)** : `E:/Serveur Cloud/GestionVilles`
  (non versionnée avec CI4 — c'est l'app legacy en prod)
- **Prod cible** : CI4 servi sous `https://robert-daoust.ca/ci4/`
- **PHP local** : 8.2.29 (fcgid), WampServer Apache 2.4.65

## Décision d'architecture (2026-10-20) : vhosts séparés

Abandon du montage « même hôte » (`gestionvilles.local/ci4`) au profit de
deux vhosts distincts :

```
gestionvilles.local      → Legacy  (DocumentRoot e:/Serveur Cloud/GestionVilles)
gestionvillesci4.local   → CI4  (DocumentRoot e:/devin_projet/gestionvilles-ci4/public)
```

Conséquence : le cookie `ci_session` ne traverse PAS les hôtes. CI4 a
donc sa **propre authentification** (voir plus bas). Les méthodes non
portées sont **relayées à Legacy par un proxy interne** (voir plus bas) :
toute l'application fonctionne sur `gestionvillesci4.local` pendant
la migration, avec session partagée.

### Config Apache à recréer sur une nouvelle machine

`C:\wamp64\bin\apache\apache2.4.65\conf\extra\httpd-vhosts.conf` :

```apache
<VirtualHost *:80>
    ServerName gestionvillesci4.local
    DocumentRoot "D:\Programmations\php appl\gestionvilles-ci4\public"

    # Routage front-controller AU NIVEAU VHOST (le .htaccess de
    # public/ garde RewriteBase /ci4/ pour la prod).
    RewriteEngine On
    RewriteCond %{DOCUMENT_ROOT}%{REQUEST_URI} !-f
    RewriteCond %{DOCUMENT_ROOT}%{REQUEST_URI} !-d
    RewriteRule ^/(?!index\.php)(.+)$ /index.php/$1 [L]

    <Directory "D:\Programmations\php appl\gestionvilles-ci4\public">
        Options +Indexes +Includes +FollowSymLinks +MultiViews
        AllowOverride All
        AcceptPathInfo On
        <RequireAll>
          Require local
          Require expr "%{HTTP_HOST} =~ m#^(gestionvillesci4\.local|localhost|[0-9.]+|\[[0-9a-f:.]+\])(:[0-9]+)?$#i"
        </RequireAll>
    </Directory>

    <IfModule fcgid_module>
        Define FCGIPHPVERSION "8.2.29"
        FcgidInitialEnv PHPRC ${PHPROOT}${FCGIPHPVERSION}
        <Files ~ "\.php$">
            Options +Indexes +Includes +FollowSymLinks +MultiViews +ExecCGI
            AddHandler fcgid-script .php
            FcgidWrapper "${PHPROOT}${FCGIPHPVERSION}/php-cgi.exe" .php
        </Files>
    </IfModule>
</VirtualHost>
```

- **HTTPS local (2026-12-31)** : le même bloc existe en
  `<VirtualHost *:443>`, avec après `DocumentRoot` les directives
  `SSLEngine on`, `SSLCertificateFile` et `SSLCertificateKeyFile`
  vers `conf\ssl\wamp-local.pem` et `wamp-local-key.pem` — un seul
  certificat **mkcert** (autorité `%LOCALAPPDATA%\mkcert`, installée
  pour l'usager Windows) couvre `localhost`, `127.0.0.1`, `::1` et
  tous les `*.local` du poste ; il expire en **mars 2029** (le
  regénérer : `mkcert -cert-file … -key-file … <noms>`). Redémarrer
  Apache après toute modification du fichier.
- ⚠️ WampServer **réécrit** `httpd-vhosts.conf` (la mise à jour
  3.4.5 y a ajouté les `<RequireAll>`/`Require expr` et écrasé la
  version précédente sans sauvegarde). Copies de référence dans
  `conf\extra\` : `httpd-vhosts.conf.bak-20261231-apres-update-3.4.5`
  (HTTP seul) et `…-3.4.5.https` (avec les blocs `*:443`).

Fichier `C:\Windows\System32\drivers\etc\hosts` (déjà présent sur la
machine d'origine) :

```
127.0.0.1	gestionvillesci4.local
::1	gestionvillesci4.local
```

Puis redémarrer Apache (`wampapache64`).

**Pièges déjà rencontrés** :
- `RewriteBase /ci4/` dans `public/.htaccess` doit rester (prod) → ne
  PAS utiliser le .htaccess pour le routage local, d'où le routage
  vhost ci-dessus. Sinon : boucle de redirections internes → 500
  « Request exceeded the limit of 10 internal redirects ».
- En contexte vhost, `%{REQUEST_FILENAME}` n'est pas encore mappé →
  tester `%{DOCUMENT_ROOT}%{REQUEST_URI}`.
- `AcceptPathInfo On` requis avec mod_fcgid + PATH_INFO.

### `.env` (non commité — à recréer)

```ini
app.baseURL = 'https://gestionvillesci4.local/'   # HTTPS local depuis le 2026-12-31
database.default.hostname = localhost
database.default.database = gestionvilles
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
legacy.webroot = 'E:/Serveur Cloud/GestionVilles'
mapbox.accessToken = '<jeton pk.…>'
# Transbordements — base MySQL distante rdfroutes.com (TransboModel)
database.remote.hostname = 'www.rdfroutes.com'
database.remote.username = '<usager>'
database.remote.password = '<mot de passe>'
database.remote.database = 'rdfroutes_daoust'
# + samsara.apiKey, samsara.baseUrl, osrm.base, sanivan.uploadDir
# + email.* (optionnel, local seulement, pour que les codes de connexion
#   2FA partent vraiment — voir le .env local ; WHC garde protocol
#   'mail', sans ce bloc). Local (2026-12-31) : Papercut SMTP, qui écoute
#   sur 127.0.0.1:25 — email.SMTPHost = 127.0.0.1, email.SMTPPort = 25,
#   email.SMTPCrypto = "" (le défaut de Config\Email est 'tls' : sans
#   cette ligne vide, l'envoi échoue contre Papercut). L'ancien bloc
#   Mailtrap est conservé en commentaire dans le .env.
#   (voir MIGRATION.md § ".env")
# Double authentification (2FA) — requis pour chiffrer les secrets TOTP
encryption.key = 'base64:<32 octets aléatoires en base64>'
```

### Checklist « nouvelle machine »

1. `git clone https://github.com/concepnika/gestionvilles-ci4`
2. `composer install`
3. Recréer `.env` ci-dessus (adapter `legacy.webroot` au chemin local
   de l'app Legacy — **pas en version CI4 dans ce repo**)
4. Copier l'app Legacy `E:/Serveur Cloud/GestionVilles` (non versionnée)
   + importer la BD `gestionvilles` dans MySQL
5. Vhost `gestionvillesci4.local` + hosts (bloc Apache ci-dessus)
6. Schéma local : s'assurer que `camionjour` a les colonnes
   `debut1..4`, `fin1..4`, `Depotoire1..4`, `Ticket1..4`, `Tonnage1..4`
   (ajoutées sur la machine d'origine — voir note plus bas) et exécuter
   `tools/webuser_2fa.sql` (table 2FA — voir section dédiée),
   `tools/villes_mdp_hash.sql` (colonne `villesrecipiendaire.password`
   élargie — voir « Divergences voulues ») et `tools/camions_poids.sql`
   (colonne `camions.Poids`, poids du camion)
7. Test : `php tools/mksess.php` → cookie `ci_session`, puis
   `./sweep.sh` (balayage Legacy vs CI4)

## Authentification CI4 (consolidée 2026-10-25)

CI4 authentifie lui-même contre la table partagée `webuser` et crée une
session **au format Legacy** (même mécanisme que Legacy, même table).

- `app/Libraries/CompatSession.php` : lit cookie `ci_session` → ligne
  `ci_sessions` (timestamp > now-7200) ; `create()` **réutilise l'id du
  cookie reçu** (INSERT … ON DUPLICATE KEY UPDATE — sinon un vieux
  `ci_session` du navigateur gagnait et la session de login n'était
  jamais vue : boucle POST→/admin→/login) ; `set()`/`remove()`/
  `destroy()` ; `CompatSessionAdapter` expose
  l'API Legacy (`userdata`/`set_userdata`/`flashdata` — auto-créée si
  absente).
- `app/Libraries/WebuserAuth.php` (2026-10-25) : auth unique des
  usagers bureau — `verify()` (recherche webuser + hachage Legacy),
  `createSession()` (ligne ci_sessions + cookie, clés conformes à
  `co_gestion/login`), `mustChangePassword()` (forcechange). Remplace
  les doublons `Login::attempt` / `Gestion::login` /
  `LoginModel::validate_user` / `UsagersModel::validate_user`.
- `app/Controllers/Login.php` : `index`/`loginForm` (rend la VRAIE vue
  `partials/login2` portée), `attempt` (POST `/admin/tableau_de_bord`,
  gère `forcechange` → `login/change` et `from=1` → routecam, comme
  `co_gestion/login`), `logout`, `safeNext` (anti open-redirect).
  Toutes les URLs de connexion passent ici : `/login`,
  `/admin/connexion`, POST `/admin/tableau_de_bord`, `session/relog`.
- `Gestion` n'étend plus `Login` : `GotoHome` rend le dashboard
  natif, les orphelins `index`/`logout` redirigent vers
  `/admin/connexion`.
- `app/Controllers/Gestion.php` : `UpdCedule` réécrit en Query Builder
  (échappement des colonnes secteur/NOCAMION/idchauffeurs/HELPERS_*),
  `ValidOldPassW` corrige le bug Legacy `isset(FALSE)` (echo 1/0 au lieu
  de toujours 1).
- `app/Filters/CompatAuthFilter.php` : non connecté → `/login?next=<uri>`.
  Skip-list : `admin/connexion`, `admin/tableau_de_bord` (endpoints
  publics de login) + `sanivan/post/depot|camions` (API tablette).
- **Filtre `compatauth` (Config/Filters)** : activé sur `admin`,
  `admin/*` (ceinture+bretelles — Legacy protège déjà in-method) et sur
  les **écritures calendrier** `sanivan/post*`, `sanivan/add_upd/*`
  — Legacy laissait ces POST ouverts à tous (trou legacy) : divergence
  sécurité VOLUE. ⚠️ Ne PAS y ajouter les routes Legacy publiques
  (`requete/*`, `envoi`, `excel/*`, `modal/hres/*`,
  `sanivan/calendrier*`, `session/*`, `sanivan/aujourdhui/*`, ...) :
  vérifié contre Legacy anonyme — elles doivent rester ouvertes (parité).
- **Hachage identique à Legacy** :
  `password_verify(hash_hmac('sha256', $mdp, 'nikajhdgsjgdsdssd'), webuser.pass)`
  (pepper = `Login_model::$keysha` = `WebuserAuth::DEFAULT_PEPPER`,
  surchargeable via `auth.webuserPepper`).
- Données écrites en session : `email`, `nom` (= `prenom . ' ' . nom`
  comme Legacy), `privilege`, `user_id`, `login_in`, `code` — clés
  conformes à `co_gestion/login` Legacy (vérifié en base après login
  réel). `app/Views/auth/login.php` est orphelin (ancien formulaire
  simplifié, remplacé par partials/login2).

## Double authentification (2FA, 2026-12-26 — automatique)

Portage du mécanisme d'`activites_centre50`. **Obligatoire pour tous les
comptes** : après le mot de passe, un second facteur est toujours exigé.

- Compte **avec** appli d'authentification inscrite (ligne
  `webuser_2fa`) → code TOTP à `/login/2fa`.
- Compte **sans** appli → code à 6 chiffres **envoyé par courriel**
  (`webuser.email`) à `/login/code` — vue `partials/login_code`.
- Menu « Double authentification » → `/admin/securite` : sert à
  **remplacer le courriel par l'appli** (QR `otpauth://`, codes de
  secours) ou à revenir au courriel — comme `/securite` de centre50.

Détails techniques :

- `app/Libraries/Totp.php` : TOTP RFC 6238 (secret Base32, code à 6
  chiffres / 30 s, fenêtre ±1, codes de secours 8× XXXX-XXXX). Tests :
  `vendor/bin/phpunit tests/unit/TotpTest.php` (vecteurs RFC) et
  `php tools/test_2fa_e2e.php` (bout en bout HTTP : crée un webuser de
  test, suit activation/login/verrou/désactivation, puis nettoie —
  Apache + MySQL requis).
- Table `webuser_2fa` (`tools/webuser_2fa.sql`, à exécuter sur la BD) :
  secret chiffré (`encryption.key`), codes de secours en empreintes
  (usage unique), anti-rejeu 150 s (`dernier_code`/`dernier_le`),
  verrou 15 min après 5 échecs.
- `app/Models/UserTwoFactorModel.php` : `pour/estActif/activer/
  desactiver/remplacerCodesSecours/verifierCode/utiliserCodeSecours/
  echec/verrouRestant` + `chiffrer/dechiffrer` (service Encryption CI4).
- `Login::attempt` : mot de passe OK + `estActif` → état d'attente en
  **session CI4 native** (`ATTENTE_2FA`, 5 min) → `GET/POST /login/2fa`
  (vue `partials/login_2fa`) → `openSession` sinon erreur flash + échec
  comptabilisé.
- Sans TOTP → `demarrerCodeCourriel` : code 6 chiffres (`random_int`),
  `password_hash` en session (`ATTENTE_CODE`, 10 min, 5 tentatives),
  envoi `Services::email()` depuis `nepasrepondre@robert-daoust.ca` →
  `GET/POST /login/code` + `POST /login/code/renvoyer` (1/min). En
  `development` le code est consigné `[2FA-DEV]` dans le log (pas de
  serveur mail sous WAMP) ; en `production` un échec d'envoi bloque la
  connexion avec un message explicite.
- **Session native CI4 pour l'état 2FA** : `attente_2fa`,
  `secret_2fa_en_cours` et les flash passent par `session()` (cookie
  `ci4_session` — renommé dans `Config/Session.php` car le nom par
  défaut `ci_session` entre en collision avec le cookie Legacy),
  comme dans `activites_centre50`. La session Legacy `ci_sessions`
  ne sert qu'à l'ouverture de session finale. ⚠️ Ne JAMAIS remettre
  `cookieName = 'ci_session'` : deux cookies du même nom → la lecture
  `$_COOKIE` est imprévisible.
- `app/Controllers/Securite.php` + vue `admin/securite_2fa.php` : page
  de gestion. QR `otpauth://` rendu en local par
  `public/assets/vendor/qrcodejs/qrcode.min.js` (davidshimjs, MIT —
  aucun appel réseau). Activation = secret provisoire en session jusqu'à
  validation d'un 1er code ; désactivation et régénération des codes de
  secours exigent un code valide.
- **Déploiement** : exécuter `tools/webuser_2fa.sql` sur la BD de prod
  et mettre `encryption.key = 'base64:…'` dans le `.env` WHC. ⚠️ Le
  courriel doit fonctionner en prod (protocol `mail`, WHC OK) — sinon
  personne ne peut se connecter. Si la table manque, le TOTP est
  ignoré et **le repli est le code courriel** (log `[2FA]`), pas une
  500 ni une connexion sans 2FA.
- ⚠️ Sans `encryption.key`, tout usager qui active la 2FA obtient une
  erreur. Si la clé change ensuite, les secrets existants deviennent
  indéchiffrables → réinitialiser chaque usager.
- **Réinitialiser la 2FA d'un usager** (téléphone perdu, clé changée) :
  `DELETE FROM webuser_2fa WHERE id_user = <id>;` — l'usager reçoit
  ses codes par courriel en attendant de réinscrire l'appli.

## Routes : table Legacy complète répliquée

`app/Config/Routes.php` reproduit **toutes** les routes de
`application/config/routes.php` Legacy (~350), groupées par contrôleur avec
la correspondance Legacy → classe CI4 :

| Legacy | CI4 | État |
|---|---|---|
| `co_gestion` | `Gestion` (extends `Login`) | **entièrement porté** (146 méthodes via `port_controller.php`, parité balayage `sweep.sh`) |
| `co_tablette_sani` | `TabletteSani` | **porté (phase 2)** + `getSaniReport`/`exportSaniExcel` (2026-10-24) |
| `Co_Rest_Sani` | `Api\SaniRest` | **porté (phase 1)** |
| `Co_ville` | `Ville` | **porté (phase 2)** |
| `Co_web_chauffeur` | `WebChauffeur` | **porté (phase 2)** |
| `co_polyline`, `polyline`, `Polyline` | `Polyline` | **porté (2026-10-24)** — fusion des deux fichiers Legacy |
| `co_sessions` | `Sessions` | **porté (2026-10-24)** |
| `Co_admin_tags` | `AdminTags` | **porté (2026-10-24)** |
| `Co_villes_admin` | `VillesAdmin` | **porté (2026-10-24)** |
| `co_tvshow` | `Tvshow` | **porté (2026-10-24)** |
| `co_osrm` | `Osrm` | **porté (2026-10-24)** |
| `co_rapport` | `Rapport` | **porté (2026-10-24)** — seule `ShowTDBFinancier` est routée en Legacy, seule méthode portée |
| `co_sanivan` | `Sanivan` | **porté (2026-10-24)** — seul `upload_pdf_ticket` est routé en Legacy, seule méthode portée |
| `Sse` | `Sse` | **porté (2026-10-24)** — voir divergences SSE |
| `Upload` | `Upload` | **porté (2026-10-24)** |
| `Upload_ticket` | `UploadTicket` | **porté (2026-10-24)** |
| `Co_samsara_ifta` | `SamsaraIfta` | **porté (2026-10-24)** — 3 méthodes, exportExcel sur PhpSpreadsheet |
| `co_admin`, `co_tablette`, `ssecaminfo`, `upload_collecte` | `Admin`, `Tablette`, `Ssecaminfo`, `UploadCollecte` | **routes mortes en Legacy** — stubs qui relaient le même 404/500 (voir « Routes mortes Legacy ») |

### Routes mortes Legacy (vérifiées 2026-10-24 — rien à porter)

Ces routes sont référencées par routes.php Legacy mais les
contrôleurs/méthodes n'existent pas ou plantent : Legacy rend 404/500,
les stubs CI4 relaient exactement la même réponse via le proxy.

- `tablettes`, `tablettes/acces`, `tablettes/savelocation` :
  contrôleur `co_tablette` **inexistant** (404).
- `sanivan/ssecam` : contrôleur `ssecaminfo` **inexistant** (404).
- `api/upload-collecte` : fichier renommé `Upload_collecte_none.php`
  (fonction désactivée, 404).
- `admin/tableau_de_bord/commandes/(:any)` : `Clientscharts_model`
  **inexistant** (500).
- `admin/page_de_site`, `sanivan/setcamion`, `sanivan/excopie`,
  `sanivan/getallcamion`, `sanivan/getrh`, `sanivan/getcam`,
  `envoiville` : méthodes `getPage`/`updCamion`/`excCedule`/
  `getAllCamion`/`getRHCal`/`getCamCal`/`sendConfirmVille` définies
  **nulle part** dans l'app Legacy (404) — stubs correspondants dans
  `Gestion`.
- co_rapport/co_sanivan : toutes les AUTRES méthodes de ces
  contrôleurs ne sont routées nulle part (module roll-off/bureau
  jamais branché) — non portées.

**Mécanisme de stub — proxy interne** : `BaseController::toCompat()`
exécute la même requête sur `http://gestionvilles.local` via
`Services::curlrequest()` (méthode, corps et en-têtes Cookie/
Content-Type/Accept/X-Requested-With/Referer/User-Agent relayés) puis
renvoie statut + en-têtes + corps de la réponse Legacy :

- `Location` et les URLs `gestionvilles.local` dans les corps
  HTML/JSON/texte sont réécrites en `gestionvillesci4.local` → la
  navigation reste sur l'hôte CI4.
- `Set-Cookie` est relayé sans `domain` → `ci_session` s'applique à
  l'hôte CI4 → **session partagée Legacy↔CI4** (une ligne `ci_sessions`
  lue par les deux apps).
- Route catch-all `(:any)` → `Proxy::pass` en fin de `Routes.php` :
  relaie aussi les assets du docroot Legacy (`upload/*`, images, JS) et
  toute URL non déclarée.
- **Piège sess_match_ip** : Legacy a `sess_match_ip = true` et le hosts
  local mappe `gestionvilles.local` sur `::1` ET `127.0.0.1`. Le proxy
  appelle donc `http://127.0.0.1` + `Host: gestionvilles.local` pour
  garantir une IP source constante — sinon Legacy invalide la session à
  chaque bascule IPv4/IPv6 (redirection vers `/`).
- **Format id session** : les ids `ci_sessions` Legacy font 32 chars
  `[0-9a-v]` (sid_bits=5). `CompatSession::create()` reproduit ce format
  et enregistre `ip_address = '127.0.0.1'` (l'IP que Legacy voit via le
  proxy), sinon Legacy rejetterait la session lors des appels proxies.
  Une session créée avant ce correctif (ip `::1`) est invalide →
  se reconnecter.

**Pour porter une méthode** : remplacer `return $this->toCompat();` par
l'implémentation réelle dans le contrôleur CI4 — les routes sont déjà
en place, aucune modif de Routes.php nécessaire.

### Chaîne de port (outillage en place)

- **`port_view.php`** (racine) : `php port_view.php partials/home ...`
  copie une vue Legacy vers `app/Views/` avec transformation mécanique
  (`$this->load->view` → `echo view()`, `userdata` → `gv_sess`,
  `base_url`/`site_url` → `gv_url`, `lang->line` → `gv_lang`,
  `input->post_get` → `gv_in`, garde BASEPATH retirée).
- **`app/Helpers/gv_helper.php`** : `gv_sess()`/`gv_set()`/
  `gv_lang()`/`gv_url()`/`gv_in()` — penser à `helper('gv')`
  dans le contrôleur avant `view()`.
- **`App\Models\CompatModel`** : base des modèles portés — fournit
  `$this->db` (connexion CI4, API quasi identique Legacy), `$this->input`
  (post_get/get/post), `$this->session` (adaptateur userdata/set_userdata/
  has_userdata + magic `->email`), `$this->data`/`objData`,
  `JourDeSemaine`, `$this->sess()`.
- **Session auto-créée (2026-10-24)** : `CompatSessionAdapter::set_userdata`
  matérialise la ligne `ci_sessions` + cookie si absente. Legacy auto-créait
  la session à chaque visite (le cookie existe toujours) ; sur le vhost
  CI4, sans ceci `set()` est un no-op silencieux — le login rendait le
  dashboard sans session persistante, puis chaque clic sur le menu
  ramenait à la page de connexion. `BaseController::initController`
  écrit `site_lang` → la session existe avant tout code de contrôleur.
- ⚠️ Ne pas redéclarer `$db` (ni `$input`/`$session`/`$load`/`$output`)
  dans les contrôleurs : `BaseController` les fournit (`CompatDb`, etc.)
  — une redéclaration `private` est un fatal PHP (visibilité réduite).
- ⚠️ `Gestion::login` : Legacy testait `isset($result)` alors que
  `validate_user` retourne `FALSE` sur échec (`isset(FALSE)` vaut TRUE
  → Legacy rendait le dashboard avec identité nulle ; en CI4 le warning
  « property on bool » devient une exception 500). Corrigé en
  `!empty($result)` (pattern du `loginChauffeur` Legacy) — **divergence
  voulue** : mauvais identifiants → « Courriel ou mot de passe
  invalide » au lieu d'un faux login.
- **`port_model.php`** (racine) : `php port_model.php Cedules_model`
  copie un modèle Legacy ENTIER vers `app/Models/XModel.php` avec
  transformation mécanique (classe, loaders, `load->model` →
  `new XModel()`, session, `result()/row()/num_rows()` → API CI4,
  `private $` → `protected $`, `new stdClass` → `new \stdClass`,
  Query Builder `db->insert/update/set/get_where` → `table()`).
  `CedulesModel`/`CreationcdModel`/`RequetesModel` sont des ports
  complets ainsi générés — **NE PAS éditer à la main**, relancer le
  script (les modifs manuelles sont perdues).
- **`App\Libraries\CompatUpload`** : adaptateur de `$this->upload` Legacy
  (`do_upload`/`display_errors`/`file_name` + `allowed_types`,
  `max_size`, `file_name` imposé, `data()` → file_name/file_type/
  file_size Ko comme Legacy). Les chemins `./upload/…` sont résolus
  contre `legacy.webroot` (.env) pour que Legacy et CI4 voient les mêmes
  fichiers. `port_model.php` convertit
  `load->library('upload', $config)` en `new CompatUpload($config)`.
- ⚠️ **Codes HTTP en CI4** : `http_response_code()`/`set_status_header()`
  bruts sont **écrasés** par la Response CI4 au rendu (statut 200).
  Passer par `$this->output->set_status_header($n)` (l'adaptateur
  `CompatOutput` pose le statut sur la Response partagée) ou
  `return $this->response->setStatusCode($n)->setBody(...)`.
- `CompatSessionAdapter` supporte `flashdata`/`keep_flashdata` (marqueur
  `__flash` en fin de payload, expiré comme Legacy à l'itération suivante).
- `port_controller.php` : la regex d'extraction des méthodes accepte
  les **types de retour** (`: array`, `: ?string` — sinon les helpers
  privés typés étaient perdus). Ne porte pas les propriétés de classe
  ni les constructeurs Legacy → les transposer dans `initController`
  (ex. filtres Kalman de `Polyline`, `$JourDeSemaine` de `Tvshow`).
- Modèles renommés PSR-4 (2026-10-24) : `MapTagsModel.php` contenait
  `class Map_tagsModel` (mismatch autoload fatal) — renommés en
  `MapTagsModel`/`PdfTicketModel`/`TblDepotModel`/`TblUserModel`/
  `RolloffParamsModel` + `SanivanModel.php` contenait une classe
  utilitaire `Collection` en tête (le modèle réel est plus bas).
- ⚠️ `catch (Exception $e)` dans un namespace : attrape
  `App\Controllers\Exception` (inexistante) → jamais attrapée.
  Toujours `catch (\Exception $e)` (fix appliqué dans `Gestion`,
  `UploadTicket`).
- `CompatDb::get()` : n'appelle `BaseBuilder::get($limit, $offset)` qu'avec
  des entiers — passer `null` lève un `TypeError` (param non-nullable).
- **SSE (`Sse::index`)** : flux `while(true)+sleep(10)` — le port vide
  tous les niveaux de buffer (`ob_flush`+`flush` itératif) et lève
  `set_time_limit(0)` car CI4 bufferise contrairement à Legacy. Test
  local : 0 octet des deux côtés sous 16 s (scan `gps_sani` lent) —
  parité, à re-tester avec un vrai client longue durée.
- **`SamsaraClient`** : `getIftaVehicleReport()` (POST API Samsara
  `/beta/ifta/vehicle-report`) + `getKmByCamion()` (agrégation BD
  par camion) — port de `Samsaralib` Legacy pour `SamsaraIfta::getData`.
- `UploadTicket::_generateTicketPdf` : upload + PDF écrivent sous
  `env('legacy.webroot')` (pas `FCPATH`, qui pointe sur `public/` CI4)
  pour que Legacy serve les mêmes fichiers.
- ⚠️ `strpos($x, ',', 2)` : PHP 8 lève `ValueError` si offset >
  longueur (Legacy/PHP7 retournait false) — garder avec `strlen() > 2`
  lors du port.
- ⚠️ Variables de vues non fournies : Legacy tolérait les `undefined`,
  CI4 lève `ErrorException` — initialiser les clés lues par la vue.
- ⚠️ `explode('-', $d)[1]` : `+ [1 => null]` pour reproduire
  l'index manquant toléré par Legacy.
- **`App\Libraries\LibCalendrier`** : port de la librairie Legacy
  (`getCalendrierVille` génère le HTML des calendriers par ville).
- ⚠️ `FrequenceDeploie` case 5 : Legacy utilisait `DateInterval('1 third')`
  (false → crash) ; le port utilise `'1 month'` + `third X of this
  month` — intention réelle, déviation assumée.
- ⚠️ Schéma local : `camionjour` manquait `debut1..4`, `fin1..4`,
  `Depotoire1..4`, `Ticket1..4`, `Tonnage1..4` (prod les a) —
  ajoutées localement le 2026-10-23 pour tester la validation.
- `port_model.php` a une section `$patches` (par modèle) pour les
  corrections non génériques — ex. init de `$backColor1..3` avant les
  boucles de `getRapportJour`/`getRapportJourRes`/`getValidChauffeurJour`
  (Legacy réutilisait la valeur de l'itération précédente).
- **Vues portées** : ~180 vues via `port_view.php` (toutes sauf
  `errors/` et `sanivan/index.php` — ce dernier dépend de classes
  legacy inexistantes `ClassCedule`/`ClassConnect`).
- Debugbar CI4 **désactivée** (`Filters::$required`) — elle injectait
  ~28 Ko dans chaque réponse, fragments AJAX inclus.
- ⚠️ `$this->session->userdata['x']` (forme tableau) en Legacy = accès
  tableau sur la méthode → **toujours null** (via `__get`). Les vues
  convertissent vers `gv_sess('userdata')['x'] ?? null` pour garder
  ce comportement (ex. switch de menu de `partials/calendrier*.php`,
  dont les vues `menu_supersuser`/`menu_superviseur`/… n'existent
  pas même en Legacy).
- ⚠️ `CompatDb` : `query()`/terminaux QB retournent `false` sur
  `DatabaseException` (contrat Legacy `db_debug=false`) ; erreurs dans
  `writable/logs`. `getResult()` sur `false` = fatal, comme Legacy.
- Libs PDF legacy (`application/controllers/pdf/*.php`) : incluses
  via `env('legacy.webroot')` + `chdir()` préalable pour résoudre les
  chemins relatifs `./assets/`/`./upload/` ; `new \PDF()` global.
- `APPPATH` Legacy → `env('legacy.webroot') . '/application/'`.
- **PhpSpreadsheet (2026-10-24)** remplace PHPExcel (incompatible
  PHP 8, 500 côté Legacy local) : `composer require
  phpoffice/phpspreadsheet` (^5.10). Les 5 exports Excel sont
  natifs et testés : `excel/cedule`, `excel/hres` (+`modal/hres`),
  `villes/requeteexcel`, `samsara_ifta/exportExcel`,
  `rapport/sani/excel` (port `TabletteSani::exportSaniExcel`).
  `port_model.php` mappe les classes PHPExcel → PhpSpreadsheet et
  réécrit `./upload|assets|formulaires/…` contre `legacy.webroot`
  (CWD CI4 = public/, pas le docroot Legacy). ⚠️ Divergences d'API :
  colonnes 0-based PHPExcel → 1-based (`setCellValue([$col+1, $row])`),
  clés de style `type/startcolor` → `fillType/startColor`,
  `setCellValueByColumnAndRow` supprimé en v5. Les noms de fichiers
  exotiques (`cedule_'.DATE.xlsx` avec apostrophe+point) sont
  fidèles à Legacy (vérifiés contre les fichiers produits par Legacy).
- **`app/Helpers/compat_helper.php`** : polyfills `force_download`
  (headers sur la Response CI4 partagée + corps via echo→ob) et
  `delete_files` (no-op sur un chemin de fichier, comme Legacy —
  les fichiers exports restent dans upload/, comportement Legacy).
  Chargé par `BaseController::initController` et `CompatModel`.
- **Requêtes fantômes supprimées (2026-10-25)** : les vues Legacy
  référençaient `style.css`, `../favicon.ico` et
  `dist/css/skins/_all-skins.min.css` en chemins RELATIFS — sous
  `/sanivan/aujourdhui/1/{date}`, le navigateur demandait
  `/sanivan/aujourdhui/1/style.css` etc., ROUTÉS vers
  `showToday(1, 'style.css')` : chaque chargement de page exécutait
  donc le pipeline cédule complet (~118 requêtes BD) 3-4 fois pour
  des fichiers inexistants. Mécanisme probable des TIMEOUTS prod
  (Legacy a le même défaut — jamais chargés, donc aucun delta visuel).
  Fix : liens morts supprimés dans 59 vues (aucun CSS n'a jamais
  été appliqué, zéro changement visuel) + garde dans
  `Gestion::showToday` : `$dateactive` non-date → 404 immédiat
  (0,08 s) au lieu du pipeline + fatal.
- **N+1 connu (piste perf)** : `showToday` ≈ 118 requêtes/rendu
  (23× typededechet via GetAllProduits par ligne, 21× noms
  polylines + 21× COUNT cedule_polylines par ligne, ...). Chaque
  sauvegarde (`UpdCedule`) re-rend la page complète. Rapide en
  local (0,2 s) — si la prod CI4 rame après la bascule :
  mémoïser GetAllProduits + batcher les requêtes polylines
  (patches `port_model.php`). Les index BD sont déjà en place
  (datejour, nocamion, etc. — audité 2026-10-25).
  (headers sur la Response CI4 partagée + corps via echo→ob) et
  `delete_files` (no-op sur un chemin de fichier, comme Legacy —
  les fichiers exports restent dans upload/, comportement Legacy).
  Chargé par `BaseController::initController` et `CompatModel`.
- Classes utilitaires legacy dans les modèles (ex. `CamDay` dans
  SanivanModel) : `$this->CI =& get_instance()` → `new \stdClass()`
  avec `->db = new CompatDb()` (règle `port_model.php`) — les appels
  `$this->CI->db->…` restent valides. ⚠️ Le `__get` magique Legacy
  des modèles transférait `$this->x` vers le super-objet global
  (propriétés chargées par le contrôleur) : en CI4 il faut
  instancier dans le modèle (patch Sanivan : `$this->cedules =
  new CedulesModel()` dans le constructeur).
- ⚠️ Table `requetes` vide en local → `villes/reponsepdf/*` échoue
  dans les deux apps (parité 500).
- `sweep.sh` : balayage comparatif Legacy vs CI4 (~60 routes,
  codes + tailles). `./sweep.sh [filtre]`.

### Limites connues du proxy

- Le proxy dépend de la config DNS locale : `gestionvilles.local` doit
  résoudre vers 127.0.0.1 (fichier hosts) et le vhost Legacy doit tourner.
- `Accept-Language` est relayé — `Co_ville::index` boucle en 307 sans
  cet en-tête (comportement Legacy normal, voir MIGRATION.md).
- Routes exclues volontairement : `admin/(:any)` (commentée en Legacy),
  `default_controller` (Legacy → `Co_ville`; CI4 garde `/` → `Home::index`,
  page statut).

## Déploiement dev WHC (`dev.robert-daoust.ca`, 2026-11-09)

L'app est servie à la **racine** du sous-domaine (pas de `/ci4/`) et
tourne en **mode autonome** — aucun lien HTTP ou applicatif vers Legacy :
le but est de prouver que CI4 est complet avant le retrait de Legacy.

### Déploiement prod Legacy par ZIP (2026-12-26)

**Checklist déploiement WHC (chaud apprise 2026-12-27)** :

1. `php tools/mkdeploy.php --full` (ou `--since <commit>`) → zip à la racine
2. Upload + extraction dans cPanel File Manager à la racine du projet
3. **Réajouter le handler PHP** dans `public/.htaccess` (MultiPHP l'y
   écrivait — le zip l'écrase ; sans lui TOUS les `.php` → 500,
   statiques OK) : `<IfModule mime_module> AddHandler
   application/x-httpd-ea-php82 .php </IfModule>` ou réassigner la
   version via MultiPHP Manager
4. **Corriger les permissions** : `tools/fixperms_whc.php` → upload
   dans `public/` → `https://<hote>/fixperms_whc.php` → supprimer.
   Ne PAS se fier au chmod de File Manager (n'a pas pris ici).
5. Tester : `curl -sI https://<hote>/` → 200/302 (pas 500)

⚠️ **Extraction ZIP (dev.robert-daoust.ca)** : les fichiers arrivent en
**666** → Apache refuse les scripts exécutés (500, statiques OK). Pièges
vécus 2026-12-27 : le chmod du File Manager ne tient pas toujours ;
`fileperms()` après `chmod()` lit le cache stat → `clearstatcache()` ;
**seul `public/index.php` doit être en 644 pour débloquer le site**
(tout le reste est *inclus*, pas exécuté). Outil :
`tools/fixperms_whc.php` → upload dans `public/` (né 644), appeler
`/fixperms.php` une fois (BFS qui chmod chaque dossier AVANT de le
lister + `find/chmod` si shell dispo), supprimer. MultiPHP écrit le
`AddHandler ea-php82` dans `public/.htaccess` → le zip l'écrase → tous
les `.php` 500 : le remettre (MultiPHP Manager ou le bloc à la main).
L'autre cas historique (docroot Legacy, PHP 7.4) :
gestionnaire de fichiers cPanel arrivent en `666` (docroot Legacy :
`/home/sanivan/public_html`, PHP 7.4.34). Un script PHP racine en `666`
n'est pas servi : le serveur le traite comme absent et renvoie la page
404 de CodeIgniter (même réponse qu'un fichier inexistant). Passer les
fichiers en `644` dans le gestionnaire de fichiers corrige le problème
(vérifié sur `upload.php`, qui n'acceptait plus les billets des tablettes
du 16 au 26 décembre 2026). Les contrôleurs inclus par `index.php`
ne sont pas touchés.

Vérification après correction — un GET doit renvoyer le JSON du script :
`curl https://www.robert-daoust.ca/upload.php` →
`{"success":false,"message":"Méthode HTTP invalide"}`.

### Assets : copie épurée + migration Bootstrap 5 (2026-11-09)

`public/assets/` contient **uniquement les ~390 fichiers réellement
référencés** (~138 Mo) au lieu des 5 Go de Legacy (`bower_components`
1,7 Go et `pronto` 1,4 Go éliminés — seuls les fichiers utilisés sont
copiés, incl. dépendances `url()` des CSS : fonts, images).
`assets/img/boites/` (189 Mo, icônes dynamiques) n'est PAS committé —
à copier dans `appfiles/assets/img/boites/` sur le serveur.
`icon_boites/` (203 Mo) : non référencé, abandonné.

**Migration BS3 → BS5** des 63+ vues AdminLTE (pronto/vendor était
déjà BS 5.2.3 — ses 19 vues sont inchangées) :

- `public/assets/vendor5/bootstrap.min.css` = bootstrap 5.2.3 +
  `glyphicons.css` (font + 262 icônes extraites de BS3) +
  `bs5-compat.css` (shim de styles : panel, well, close, form-group,
  pagination BS3, nav>li.active, label/badge nus, icon-bar…).
  `vendor5/bootstrap.bundle.min.js` = bundle + `bs5-jquery-bridge.js`
  (réexpose `$.fn.modal/popover/dropdown/…` via les classes BS5 —
  les scripts legacy incl. AdminLTE `app.js` fonctionnent).
- Refs `/assets/{bower_components/bootstrap,bootstrap}/...` →
  `vendor5` ; `dataTables.bootstrap.js` → `dataTables.bootstrap5.min.js`.
- `tools/bs5_transform.php` : renommage mécanique des 118 vues
  (~2814 subs) — `data-toggle|dismiss|target|placement|trigger|
  content|backdrop` → `data-bs-*` (valeurs Bootstrap seulement ;
  `push-menu`/`control-sidebar` AdminLTE conservés), `col-xs-*` →
  `col-*`, `btn-default` → `btn-outline-secondary`, `label label-*`
  → `badge bg-*`, `hidden-*` → `d-*`, etc. Mêmes règles appliquées
  aux JS copiés + fixes `theme.js`/`theme.init.js` (sélecteurs
  `[data-bs-toggle=…]`, `data-bs-target` avec fallback).
- Refs CDN bootstrap 3.3.x des vues vivantes (confirme, map_nav_*)
  → vendor5 ; refs mortes connues laissées mortes (parité Legacy).

**Vhost local** : l'`Alias /assets` → docroot Legacy est **retiré**
(il masquait `public/assets` ; le fichier statique est désormais servi
depuis public/ puis `serveWebrootFile` → legacy.webroot en fallback).
Idem `Alias /uploads` et le bypass `RewriteRule` associé.

Adaptations déploiement :

- **`public/.htaccess`** : bloc `RewriteCond %{HTTP_HOST}
  ^dev\.robert-daoust\.ca$` réécrit vers `/index.php/$1` en absolu
  (ignore `RewriteBase /ci4/`, conservé pour la prod). La règle
  « trailing slash » est désactivée sur ce vhost pour la même raison.
- **`appfiles/`** (racine projet, ~9 Mo commités) : arborescence
  « webroot Legacy » embarquée — `application/controllers/pdf/` (fpdf,
  librequete, libreceptions, requetespdf, calendrier **et**
  `libcalendrier.php` = copie de calendrier : le fichier requis par
  `makeCamPDF`/`makeRhPDF` n'existe plus dans Legacy → routes mortes en
  prod, **ranimées** en CI4), `application/libraries/Sanivan/`,
  `assets/img/logo.jpg`, `formulaires/*.xlsx`, et les dossiers
  runtime `upload/`, `uploads/`, `userfiles/` (contenu ignoré par
  git, structure via `.gitkeep`). `env('legacy.webroot')` a partout le
  défaut `ROOTPATH . 'appfiles'` → sans la variable, tout résout dans
  `appfiles/`.
- **`BaseController::toCompat()`** : ordre de résolution = 1) fichier
  statique sous `legacy.webroot` → servi depuis le **disque**
  (`serveWebrootFile` : extensions en liste blanche — un `.php` n'est
  jamais servi/executé — containment realpath) ; 2) `legacy.proxyBase`
  = `off` → **404** (parité routes mortes) ; 3) URL → proxy distant ;
  4) absent → proxy local historique (127.0.0.1 + Host
  `gestionvilles.local`). En mode `off`/`URL`, les URLs de l'hôte Legacy
  dans corps/`Location` sont réécrites vers l'hôte courant.

`.env` à créer sur le serveur (adapter identifiants) :

```ini
CI_ENVIRONMENT = production
app.baseURL = 'https://dev.robert-daoust.ca/'
database.default.hostname = localhost
database.default.database = '<cpanel>_gestionvilles_dev'   # COPIE, pas prod
database.default.username = '<cpanel>_user'
database.default.password = '***'
database.default.DBDriver = MySQLi
legacy.proxyBase = 'off'          # CI4 autonome : aucun appel a Legacy
# legacy.webroot absent → <projet>/appfiles (defaut code)
mapbox.accessToken = '<jeton pk.…>'
samsara.apiKey = '<clé>'
samsara.baseUrl = 'https://api.samsara.com'
```

**Données à copier dans `appfiles/` sur le serveur** (File Manager
cPanel : copie serveur→serveur depuis le docroot Legacy prod, instantané —
ou zip+extraction) :

- `assets/img/boites/` → `appfiles/assets/img/boites/` (189 Mo,
  icônes camion de `map_nav_ro` — le seul gros dossier dynamique non
  commité ; tout le reste de `assets/` est dans `public/assets/`)
- `upload/`, `uploads/`, `userfiles/` → mêmes noms sous `appfiles/`
  (fichiers utilisateurs : réponses, tickets, gpx, xlsx générés)

Ne PAS copier : `application/`, `system/`, `vendor/`, `cron/`, `sql/`,
`tools/`, `docs/`, `api_proxy/`, `ci_sessions/` (app Legacy — jamais
servis : extensions servies en liste blanche).

Limites acceptées en mode autonome : les routes Legacy mortes rendent
404 comme en prod ; OSRM absent → `snap=1` dégradé ; les sessions
`ci_sessions` de la copie de BD fonctionnent (IP non validée par CI4).

⚠️ Utiliser une **copie** de la BD prod pour dev (dump + import dans
une base `<cpanel>_gestionvilles_dev`) : les tests écrivent des
cédules/sessions dans les mêmes tables que la prod sinon.

## Export ZIP des fichiers (2026-11-21 — nouveau, sans équivalent Legacy)

`ExportFichiers` + `admin/export-fichiers` (protégé par `compatauth` via
`admin/*`) : formulaire « du / au » + cases à cocher des répertoires
sources (`uploads/tickets`, `uploads/pdf_tickets`, `upload/sanivan`,
`upload/reponse`), bouton **Aperçu** (nb fichiers + taille par source +
liste des fichiers groupée par répertoire, `<details>` repliables) puis
**Créer le ZIP** → `writable/zips/fichiers_<d>_au_<f>_<Ymd-His>.zip`,
téléchargeable depuis la page (archives purgées après 48 h ; `*.zip`
déjà gitignoré).

- ⚠️ **Supprimer efface AUSSI les fichiers originaux** (workflow
  archivage + purge) : un manifeste `fichiers_*.json` écrit à la création
  liste les chemins absolus ; `supprimer()` valide chaque chemin par
  realpath-containment sous une racine de source, `unlink`, puis purge
  les dossiers laissés vides jusqu'à la racine (jamais au-dessus). Le
  bouton affiche un `confirm` « assurez-vous que le transfert a réussi ».
- **Bouton Supprimer inactif tant que le ZIP n'est pas téléchargé** :
  `telecharger()` écrit `telecharge` dans le manifeste via
  `register_shutdown_function` (après l'envoi, pas si
  `connection_aborted()`) ; `supprimer()` refuse aussi côté serveur.
  Colonne « Téléchargée » (Oui/Non) dans la liste des archives.

- Date retenue par fichier : `AAAA-MM-JJ` du chemin relatif
  (dossiers sanivan, noms pdf_tickets) → timestamp Unix du nom
  (`uploads/tickets/*_<ts>.jpg`) → `filemtime` en dernier recours.
- Chaque source est scannée sous `public/` **et** `legacy.webroot`
  (défaut `appfiles/` — déploiement WHC), dédoublonnée par `realpath`
  puis par chemin relatif.
- `set_time_limit(0)` à la génération : plusieurs Go possibles
  (~11,5 Go de fichiers locaux au total).
- Lien ajouté dans `sections/menu` (navbar principale du dashboard,
  dropdown « Fichiers ») et dans `partials/navleft` (sidebar des pages
  AdminLTE).

## Support mobile cédule du jour (2026-11-23)

`sanivan/aujourdhui/1/<date>` (`Views/sanivan/today.php`) adaptée pour
cellulaire / tablette Android :

- **Glisser-déposer tactile** : polyfill `DragDropTouch` vendored
  (`public/assets/vendor/dragdroptouch/drag-drop-touch.esm.js`, MIT,
  chargé en `<script type="module">`) qui traduit les événements
  tactiles en `dragstart/dragover/drop` HTML5. **Mode presser-maintenir
  (~500 ms)** (`isPressHoldMode`) pour ne pas entrer en conflit avec le
  défilement de la grille — garder le doigt ½ s sur la cellule puis
  glisser. Un bandeau `.drag-hint` l'explique (`@media pointer:coarse`).
  Inactif sur desktop (`maxTouchPoints = 0`).
- **Sidebar** (`#divDropCedule`) : hamburger flottant déjà présent ;
  `ShowDivDrop()`/`ShowHresAides()` synchronisent la classe
  `.sidebar-open` via `gvMobileSidebar()` pour que les boutons
  « Création » / « Hres Aides » fonctionnent aussi en mobile.
- **« Hres Aides »** (`#divHresAides`) : n'était plus cachée par
  `display:none !important` (bouton mort) — en mobile c'est un overlay
  plein écran piloté par le display inline, avec bouton de fermeture
  `.btn-close-hres` (`CloseHresAides()`).
- **Sidebar mobile** : `height` explicite requise (les panneaux
  internes sont `position:absolute` et ne contribuent pas à la hauteur
  — `height:auto` l'écrasait au seul header).

## Divergences voulues vs Legacy (bugs corrigés)

- `Gestion::UpdCedule` (popup ligne cédule) : les aides sélectionnés
  n'étaient jamais sauvegardés quand `idaide` n'avait pas de virgule
  à la position ≥ 2 (quirk `strpos($idaide, ',', 2)` — aide seul ou
  premier id à 1 chiffre ignorés, et le retrait d'aides laissait les
  anciennes valeurs). CI4 répartit la liste CSV dans `HELPERS_1..4`
  et remet les cases inutilisées à 0.
- `Gestion::login` : `isset(FALSE)` → `!empty($result)` (voir section
  « Chaîne de port »).
- **Politique de mot de passe** (2026-12-27) : à chaque connexion
  (`Login::attempt` pour `webuser`, `Ville::login` pour
  `villesrecipiendaire`), le mot de passe est vérifié via
  `WebuserAuth::mdpRespectePolitique` (≥10 caractères, ≥1 chiffre,
  ≥1 caractère non alphanumérique). Non conforme → `forcechange=1`
  (`forcerChangementMdp`, met aussi à jour l'objet en mémoire) → le
  mécanisme existant redirige vers `login/change` (bureau, après la
  2FA) ou `villes/login/change` (citoyen). `ValidStrongPassW`
  (Gestion + Ville) applique la même règle (remplace l'ancienne :
  maj+min+chiffre+spécial ≥8) ; `Ville::postProfil` refuse aussi un
  mot de passe non conforme. Les `PostresetPassW` valident la règle
  côté serveur et exigent désormais une **session ouverte sur ce
  courriel** OU un `timetoreset` < 15 min (lien `excRestPassw`) —
  Legacy n'exigeait rien, n'importe qui pouvait écraser un mot de
  passe par courriel. Le refus réaffiche le formulaire avec `from`
  déduit de `passchange` (vide → 2, flux lien courriel). Chez les
  citoyens, `timetoreset` est une **date d'expiration** (envoi + 2 h)
  — le contrôle d'accès vérifie `timetoreset > now`, pas « < 15 min ».
- **Mots de passe citoyens hachés** (2026-12-28) : fin du blob
  `AES_ENCRYPT` réversible dans `villesrecipiendaire.password` —
  même schéma que `webuser` (`password_hash(hash_hmac(sha256, mdp,
  KEYSHA))`). `VilleService::validePass` vérifie bcrypt OU déchiffre
  AES en repli, puis réécrit la ligne en hachage (**migration
  paresseuse au login**) ; `hacherMdp()` centralise l'écriture
  (`PostresetPassW`, `postProfil`, `VillesModel`/`RequetesModel`).
  ⚠️ `tools/villes_mdp_hash.sql` (colonne → varbinary(255)) doit être
  exécuté AVANT le code haché ; `tools/migrate_ville_passwords.php`
  convertit les lignes restantes d'un coup (idempotent, lit `.env`,
  aussi appelable via `public/` comme fixperms_whc.php). La grille
  admin `sanivan/villes` n'affiche plus les mots de passe — champ
  vide = « inchangé » (le bureau ne peut que réinitialiser, plus
  lire). `sendPassword` envoie déjà un lien de réinitialisation (le
  `specco` contient la valeur stockée — fonctionne avec le hachage).
  Les **courriels** restent AES réversibles (requis : recherche par
  `AES_ENCRYPT` déterministe).
- **Modals** : `margin/max-width` sur `.modal-dialog`, `.modal-body`
  scrollable, carte `#polylineMapCedule` à 60 vh, tables larges en
  `overflow-x:auto`, bouton × de `modalRequete` réparé
  (`data-bs-dismiss` manquant sous BS5).

## Vérifications utiles

```bash
# ZIP de deploiement WHC (a la racine, *.zip gitignore) :
php tools/mkdeploy.php          # patch : fichiers modifies vs HEAD + nouveaux sous app/
php tools/mkdeploy.php --full   # transfert global : tout le code, SANS .env
                                # ni app/Config/Database.php (credentials serveur)
# syntaxe
/c/wamp64/bin/php/php8.2.29/php.exe -l app/Controllers/X.php
# liste des routes
/c/wamp64/bin/php/php8.2.29/php.exe spark routes
# test réel
curl -s -o /dev/null -w "%{http_code} %{redirect_url}\n" \
  http://gestionvillesci4.local/sanivan/calendrier   # → 307 vers Legacy
curl http://gestionvillesci4.local/admin/connexion  # → formulaire login
```

## Reste à faire

- **Ports terminés (2026-10-24)** : **toutes les routes vivantes Legacy
  sont portées nativement** — `getSaniReport` (rapport Sanivan du
  jour, parité 558 Ko à 26 o près) était la dernière. Le proxy ne
  reste que pour les routes mortes Legacy (voir « Routes mortes Legacy »)
  et le catch-all de sécurité (assets du docroot Legacy, chemins non
  déclarés). Divergences du balayage final, toutes voulues :
  - `sanivan/calrh`, `sanivan/calcam` : Legacy 500 flaky → CI4 200 ✓
  - `villes/send-reponse` en GET : Legacy 500 → CI4 302 propre ✓
  - `villes/charger/*` : CI4 renvoie une 302 explicite au lieu du
    rendu `upload_form` de Legacy (fonctionnellement équivalent).
  - **Les 5 exports Excel** (`excel/cedule`, `excel/hres`,
    `villes/requeteexcel`, `samsara_ifta/exportExcel`,
    `rapport/sani/excel`) : Legacy 500 (PHPExcel mort sous PHP 8) →
    CI4 200 avec fichiers valides (PhpSpreadsheet) ✓ — données
    réelles vérifiées (cedules, hres aides, rapport sani 13 camions,
    liste requetes template+logo). Note locale : l'API Samsara
    échoue en SSL sur WAMP (pas de bundle CA) — même erreur côté
    Legacy, parité ; la prod a un CA correct.
- Éprouver les POST réels côté UI (formulaires complets avec données
  valides) — les tests automatisés couvrent surtout les GET et
  quelques POST représentatifs (login, upload-ticket, polyline).
- SSE : re-tester `sanivan/sse` avec un client longue durée (parité
  0 octet constatée localement, scan BD lent des deux côtés).
- CSRF : les POST Legacy n'ont pas de token — exempter en `Filters` si le
  filtre csrf est activé un jour (actuellement non global).
- Dettes techniques Legacy héritées : SQL concaténé dans les modèles,
  HTML généré dans les modèles, `ci_sessions` MyISAM → InnoDB.
- `.env` prod : `app.baseURL = 'https://robert-daoust.ca/ci4/'` et
  `.htaccess` `RewriteBase /ci4/` déjà corrects pour ce déploiement.

### Bascule finale en production (fin de la migration)

1. Vérifier PHP ≥ 8.2 sur le cPanel de prod (les exports Excel sont
   maintenant sur PhpSpreadsheet, compatibles PHP 8).
2. Router **tout** le trafic vers CI4 : aujourd'hui tablettes,
   chauffeurs et citoyens atteignent Legacy à la racine du domaine —
   CI4 ne vit que sous `/ci4/`.
3. Rapatrier les **assets** (`/assets` servi par le docroot Legacy) et
   les **uploads** (CI4 écrit déjà dans le docroot Legacy via
   `legacy.webroot` — basculer cette config vers le docroot CI4).
4. Retirer le proxy `toCompat()` + le catch-all `Proxy::pass`.
5. Éteindre Legacy.
