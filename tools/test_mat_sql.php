<?php
// Teste les statements des 2 scripts SQL sur la BD locale
$db = new mysqli('localhost', 'root', '', 'gestionvilles');
$db->set_charset('utf8mb4');

$q1 = <<<'SQL'
INSERT INTO suiviscamion (nocamion, datestart, TypeDechet, idstatut, note)
SELECT 'SER', c.DateJour, c.TypeDeProduit, 2, 'TEST MAT'
FROM cedules c
WHERE (c.NOCAMION = 'SER' OR c.remplace_cam = 'SER')
  AND c.DateJour <= CURDATE()
ORDER BY c.DateJour DESC, c.ID DESC
LIMIT 1
SQL;

$q2 = <<<'SQL'
UPDATE info_depotoire
SET IsAvecMat = b'1'
WHERE id = (
    SELECT d.id FROM info_depotoire d
    INNER JOIN info_villes iv ON d.idinfoville = iv.id
    INNER JOIN cedules c ON iv.idcedule = c.ID
    WHERE (c.NOCAMION = 'SER' OR c.remplace_cam = 'SER')
    ORDER BY c.DateJour DESC, iv.id DESC
    LIMIT 1
)
SQL;

$q3 = "DELETE FROM suiviscamion WHERE nocamion = 'SER' AND note = 'TEST MAT'";
$q4 = str_replace("b'1'", "b'0'", $q2);

echo "== SET ==\n";
echo "INSERT: " . ($db->query($q1) ? "OK id=" . $db->insert_id : "ERR " . $db->error) . "\n";
echo "UPDATE: " . ($db->query($q2) ? "OK aff=" . $db->affected_rows : "ERR " . $db->error) . "\n";
print_r($db->query("SELECT id, datestart, TypeDechet, dateend, note FROM suiviscamion WHERE nocamion='SER' AND idstatut=2 AND dateend IS NULL")->fetch_all(MYSQLI_ASSOC));

echo "== REVERT ==\n";
echo "DELETE: " . ($db->query($q3) ? "OK aff=" . $db->affected_rows : "ERR " . $db->error) . "\n";
echo "UPDATE: " . ($db->query($q4) ? "OK aff=" . $db->affected_rows : "ERR " . $db->error) . "\n";
print_r($db->query("SELECT id FROM suiviscamion WHERE nocamion='SER' AND idstatut=2 AND dateend IS NULL")->fetch_all(MYSQLI_ASSOC));
