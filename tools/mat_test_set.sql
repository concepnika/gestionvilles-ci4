-- ============================================================
-- MAT TEST — camion SER : simule "a fini sa journee avec du
-- materiel a bord" (identique a setAvecMat de la tablette)
-- A executer dans HeidiSQL sur WHC.
-- Revert : tools/mat_test_revert.sql
-- ============================================================

-- 1) Suivi MAT ouvert (idstatut=2 = "avec materiel", dateend NULL)
--    datestart = derniere journee de ramassage du camion SER
INSERT INTO suiviscamion (nocamion, datestart, TypeDechet, idstatut, note)
SELECT 'SER', c.DateJour, c.TypeDeProduit, 2, 'TEST MAT'
FROM cedules c
WHERE (c.NOCAMION = 'SER' OR c.remplace_cam = 'SER')
  AND c.DateJour <= CURDATE()
ORDER BY c.DateJour DESC, c.ID DESC
LIMIT 1;

-- 2) Flag "A domper" sur le dernier depotoir de cette journee
--    (optionnel — reproduit la case cochee dans la tablette)
UPDATE info_depotoire
SET IsAvecMat = b'1'
WHERE id = (
    SELECT id FROM (
        SELECT d.id FROM info_depotoire d
        INNER JOIN info_villes iv ON d.idinfoville = iv.id
        INNER JOIN cedules c ON iv.idcedule = c.ID
        WHERE (c.NOCAMION = 'SER' OR c.remplace_cam = 'SER')
        ORDER BY c.DateJour DESC, iv.id DESC
        LIMIT 1
    ) AS x
);

-- Verification : doit retourner 1 ligne
SELECT id, nocamion, datestart, TypeDechet, idstatut, dateend, note
FROM suiviscamion
WHERE nocamion = 'SER' AND idstatut = 2 AND dateend IS NULL;
