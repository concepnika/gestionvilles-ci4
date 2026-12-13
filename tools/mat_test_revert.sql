-- ============================================================
-- MAT TEST — REVERT : remet le camion SER sans materiel
-- Ne touche QUE les donnees creees par mat_test_set.sql
-- (marqueur note = 'TEST MAT').
-- ============================================================

-- 1) Supprimer le suivi de test
DELETE FROM suiviscamion
WHERE nocamion = 'SER' AND note = 'TEST MAT';

-- 2) Decocher "A domper" sur le dernier depotoir du camion
UPDATE info_depotoire
SET IsAvecMat = b'0'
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

-- Verification : doit retourner 0 ligne
SELECT id, nocamion, datestart, TypeDechet, idstatut, dateend, note
FROM suiviscamion
WHERE nocamion = 'SER' AND idstatut = 2 AND dateend IS NULL;
