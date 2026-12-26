-- ============================================================
-- Double authentification (2FA) des usagers bureau.
-- Un usager est protégé dès qu'une ligne existe pour son
-- webuser.id_user ; la désactivation supprime la ligne.
-- La table webuser (Legacy) n'est PAS modifiée.
-- A exécuter sur la base gestionvilles (locale et serveur),
-- avant le premier déploiement du code 2FA.
-- ============================================================

CREATE TABLE IF NOT EXISTS webuser_2fa (
  id_user INT NOT NULL,                -- webuser.id_user
  secret TEXT NOT NULL,                -- secret TOTP, chiffré (encryption.key du .env)
  codes_secours TEXT NULL,             -- JSON : empreintes des codes de secours restants
  dernier_code VARCHAR(20) NULL,       -- anti-rejeu : dernier code TOTP accepté
  dernier_le DATETIME NULL,
  echecs INT NOT NULL DEFAULT 0,       -- codes erronés consécutifs
  verrou_jusqu DATETIME NULL,          -- saisie du code bloquée jusqu'à cette date
  active_le DATETIME NOT NULL,
  modifie_le DATETIME NULL,
  PRIMARY KEY (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
