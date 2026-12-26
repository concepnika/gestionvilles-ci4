-- ============================================================
-- Table LOCALE gestionvilles : infos transbo conservees en local
-- (tonnage saisi par le superviseur, villes + date du ramassage)
-- La ligne de transfert reste sur rdfroutes ; idligne fait le lien.
-- A executer dans HeidiSQL sur WHC (base gestionvilles locale WHC).
-- ============================================================

CREATE TABLE IF NOT EXISTS transbo_lignes_info (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  idligne INT NOT NULL,                    -- transbo_lignes.id (BD distante rdfroutes)
  nocamion VARCHAR(10) NOT NULL DEFAULT '',-- ex. '074' (extrait de boite 'CAM-074')
  dteramassage DATE NULL,                  -- journee ou le camion a ramasse
  villes VARCHAR(400) NOT NULL DEFAULT '', -- 'ORMSTOWN, HUNTINGDON' (1 a n villes)
  tonnage DECIMAL(10,2) NULL,              -- poids saisi par le superviseur
  datecreate DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_idligne (idligne)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Poids par ville de chaque ligne (enfant de transbo_lignes_info)
CREATE TABLE IF NOT EXISTS transbo_lignes_villes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  idligne INT NOT NULL,                    -- transbo_lignes.id (BD distante)
  nomville VARCHAR(80) NOT NULL,
  tonnage DECIMAL(10,2) NULL,
  KEY idx_idligne (idligne)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
