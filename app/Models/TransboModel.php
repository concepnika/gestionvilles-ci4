<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class TransboModel
{
    private BaseConnection $db;      // rdfroutes_daoust (transbo, boites, commandes)
    private BaseConnection $dbLocal; // gestionvilles locale (camions, suiviscamion)
    private ?bool $weightColumnAvailable = null;

    private const WASTE_TYPES = [
        'beton_Beton' => 'Béton',
        'betonarme_BetonArme' => 'Béton armé',
        'fumier_Fumier' => 'Fumier',
        'branches_Branches' => 'Branches',
        'asphalte_Asphalte' => 'Asphalte',
        '_Terre' => 'Terre',
        'dechets_Dechets' => 'Déchets',
        'bois_Bois' => 'Bois',
        'materiauxsec_Materiaux' => 'Matériaux',
        'bardeau_Bardeau' => 'Bardeau',
        'amiante_Amiante' => 'Amiante',
        'demolition_Demolition' => 'Démolition',
        'metal_Metal' => 'Métal',
        'compost_Compost' => 'Compost',
        'sapins_Sapins' => 'Sapins',
        'org_Organique' => 'Organique',
        'bois_RecBois' => 'Rec. Bois',
        'carton_Carton' => 'Carton',
        'recy_Verre' => 'Verre',
    ];

    public function __construct(?BaseConnection $db = null)
    {
        $connection = [
            'DSN' => '',
            'hostname' => env('database.remote.hostname', ''),
            'username' => env('database.remote.username', ''),
            'password' => env('database.remote.password', ''),
            'database' => env('database.remote.database', ''),
            'DBDriver' => 'MySQLi',
            'DBPrefix' => '',
            'pConnect' => false,
            'DBDebug' => true,
            'charset' => 'utf8mb4',
            'DBCollat' => 'utf8mb4_general_ci',
            'swapPre' => '',
            'encrypt' => false,
            'compress' => false,
            'strictOn' => false,
            'failover' => [],
            'port' => 3306,
            'numberNative' => false,
            'foundRows' => false,
        ];
        if ($connection['hostname'] === '' || $connection['database'] === '') {
            throw new \RuntimeException('Transbordements : variables database.remote.* manquantes dans .env');
        }
        $this->db = $db ?? Database::connect($connection);
        $this->dbLocal = Database::connect();
    }

    public function getWasteTypes(): array
    {
        return self::WASTE_TYPES;
    }

    public function supportsWeight(): bool
    {
        if ($this->weightColumnAvailable === null) {
            $this->weightColumnAvailable = $this->db
                ->query("SHOW COLUMNS FROM transbo_lignes LIKE 'poids'")
                ->getNumRows() > 0;
        }

        return $this->weightColumnAvailable;
    }

    public function getDashboardData(string $date): array
    {
        $hasWeight = $this->supportsWeight();
        $weightTotal = $hasWeight ? 'IFNULL(SUM(l.poids), 0)' : '0';
        $transfers = $this->db->query(
            'SELECT t.id, t.boite, t.typedechet, t.colorhex, t.icone, COUNT(l.id) AS nb_lignes, '
            . $weightTotal . ' AS tonnage, IFNULL(SUM(l.montant), 0) AS montant '
            . 'FROM transbo t LEFT JOIN transbo_lignes l ON l.idtransfert = t.id AND l.IsClose = 0 '
            . 'WHERE t.IsClose = 0 GROUP BY t.id ORDER BY t.typedechet'
        )->getResultArray();

        // Camions avec matériel : suiviscamion/camions sont dans la BD
        // locale gestionvilles ; transbo_lignes est dans la BD distante,
        // donc l'exclusion des camions déjà traités se fait en deux temps.
        $busyCams = array_map(
            static fn (array $r): string => substr((string) $r['boite'], 4),
            $this->db->table('transbo_lignes')->select('boite')
                ->where('IsClose', 0)->like('boite', 'CAM-', 'after')
                ->get()->getResultArray()
        );

        $sql = "SELECT s.nocamion, s.TypeDechet, s.QteDechet, s.datestart, IFNULL(t.Nom, '') AS type_nom "
            . "FROM suiviscamion s "
            . "INNER JOIN (SELECT nocamion, MAX(id) AS id FROM suiviscamion "
            . "WHERE idstatut = 2 AND dateend IS NULL GROUP BY nocamion) dernier ON dernier.id = s.id "
            . "INNER JOIN camions c ON c.NoCamion = s.nocamion AND c.isdeleted = 0 AND c.TypeCamion IN (1, 7) "
            . "LEFT JOIN typecamion t ON t.id = c.TypeCamion "
            . "WHERE s.idstatut = 2 AND s.dateend IS NULL";
        $binds = [];
        if ($busyCams !== []) {
            $sql .= ' AND s.nocamion NOT IN (' . implode(',', array_fill(0, count($busyCams), '?')) . ')';
            $binds = $busyCams;
        }
        $matTrucks = $this->dbLocal->query($sql . ' ORDER BY s.nocamion', $binds)->getResultArray();

        // IsTransBO peut rester à 1 après la fermeture d'un transfert;
        // un transfert ouvert est la source de vérité pour la réservation.
        $availableBoxes = $this->db->query(
            "SELECT b.NoBoite, b.TypeBoite FROM boites b WHERE b.isdeleted = 0 "
            . "AND b.Place = 'COUR (2117 HARWOOD)' AND b.TypeBoite NOT LIKE '%Com%' "
            . "AND NOT EXISTS (SELECT 1 FROM transbo t WHERE t.boite = b.NoBoite AND t.IsClose = 0) "
            . "ORDER BY b.TypeBoite, LPAD(TRIM(b.NoBoite), 3, '0')"
        )->getResultArray();

        $trucks = $this->dbLocal->query(
            "SELECT c.NoCamion, IFNULL(t.Nom, '') AS type_nom FROM camions c "
            . "LEFT JOIN typecamion t ON t.id = c.TypeCamion "
            . "WHERE c.isdeleted = 0 AND c.TypeCamion IN (1, 7) "
            . "ORDER BY c.TypeCamion, LPAD(TRIM(c.NoCamion), 5, '0')"
        )->getResultArray();

        $pendingTrucks = $this->db->query(
            "SELECT l.id, l.boite, l.materiau FROM transbo_lignes l "
            . "WHERE l.IsClose = 0 AND l.idtransfert = 0 AND l.boite LIKE 'CAM-%' ORDER BY l.id"
        )->getResultArray();
        $pendingCams = array_map(static fn (array $r): string => substr((string) $r['boite'], 4), $pendingTrucks);
        $pendingTypes = [];
        if ($pendingCams !== []) {
            foreach ($this->dbLocal->table('camions c')
                ->select('c.NoCamion, t.Nom')
                ->join('typecamion t', 't.id = c.TypeCamion', 'left')
                ->whereIn('c.NoCamion', $pendingCams)->get()->getResultArray() as $r) {
                $pendingTypes[$r['NoCamion']] = $r['Nom'];
            }
        }
        foreach ($pendingTrucks as &$pendingTruck) {
            $pendingTruck['type_nom'] = $pendingTypes[substr((string) $pendingTruck['boite'], 4)] ?? '';
        }
        unset($pendingTruck);

        return [
            'ActiveDate' => $date,
            'wasteTypes' => self::WASTE_TYPES,
            'transfers' => $transfers,
            'matTrucks' => $matTrucks,
            'availableBoxes' => $availableBoxes,
            'trucks' => $trucks,
            'pendingTrucks' => $pendingTrucks,
            'hasWeight' => $hasWeight,
        ];
    }

    public function getTransfer(int $id): ?array
    {
        return $this->db->table('transbo')->where('id', $id)->where('IsClose', 0)->get()->getRowArray();
    }

    public function getTransferLines(int $id): array
    {
        $hasWeight = $this->supportsWeight();
        $weightColumn = $hasWeight ? 'poids' : '0 AS poids';
        $weightTotal = $hasWeight ? 'IFNULL(SUM(poids), 0)' : '0';
        $lines = $this->db->query(
            'SELECT id, idcommande, boite, materiau, montant, ' . $weightColumn . ', datetransfert '
            . 'FROM transbo_lignes WHERE IsClose = 0 AND idtransfert = ? ORDER BY id',
            [$id]
        )->getResultArray();

        // Infos locales (tonnage/villes/date ramassage) — BD gestionvilles
        $infos = [];
        if ($lines !== []) {
            $ids = array_column($lines, 'id');
            foreach ($this->dbLocal->table('transbo_lignes_info')
                ->whereIn('idligne', $ids)->get()->getResultArray() as $info) {
                $infos[(int) $info['idligne']] = $info;
            }
        }
        $villesPoids = [];
        if ($infos !== []) {
            foreach ($this->dbLocal->table('transbo_lignes_villes')
                ->whereIn('idligne', $ids)->orderBy('id')->get()->getResultArray() as $vp) {
                $villesPoids[(int) $vp['idligne']][] = $vp;
            }
        }
        $hasLocal = $infos !== [];
        foreach ($lines as &$line) {
            $info = $infos[(int) $line['id']] ?? null;
            if ($info !== null) {
                if ((float) $line['poids'] === 0.0 && $info['tonnage'] !== null) {
                    $line['poids'] = $info['tonnage'];
                }
                $line['villes'] = $info['villes'];
                $line['dteramassage'] = $info['dteramassage'];
                $line['nocamion'] = $info['nocamion'];
                $line['villes_poids'] = $villesPoids[(int) $line['id']] ?? [];
            }
        }
        unset($line);

        $totals = $this->db->query(
            'SELECT COUNT(id) AS nb_lignes, IFNULL(SUM(montant), 0) AS montant, '
            . $weightTotal . ' AS tonnage FROM transbo_lignes '
            . 'WHERE IsClose = 0 AND idtransfert = ?',
            [$id]
        )->getRowArray();
        if (! $hasWeight && $hasLocal) {
            $totals['tonnage'] = array_sum(array_map(
                static fn (array $l): float => (float) $l['poids'],
                $lines
            ));
        }

        return ['lines' => $lines, 'totals' => $totals, 'hasWeight' => $hasWeight || $hasLocal];
    }

    public function createTransfer(string $typeKey): bool
    {
        if (! isset(self::WASTE_TYPES[$typeKey])) {
            return false;
        }
        [, $label] = array_pad(explode('_', $typeKey, 2), 2, '');
        if ($label === '') {
            return false;
        }

        [$iconKey] = array_pad(explode('_', $typeKey, 2), 2, '');
        $icon = $iconKey !== '' ? $iconKey . '.png' : '';
        $this->db->table('transbo')->insert([
            'idcommande' => 0,
            'boite' => null,
            'typedechet' => $label,
            'icone' => $icon,
        ]);

        return true;
    }

    public function setDedicatedBox(int $id, string $boxNo): bool
    {
        $transfer = $this->getTransfer($id);
        if ($transfer === null) {
            return false;
        }

        if ($boxNo !== '') {
            $box = $this->db->table('boites')->select('NoBoite, HaveMat, idcommande')
                ->where('NoBoite', $boxNo)->where('isdeleted', 0)
                ->where('Place', 'COUR (2117 HARWOOD)')
                ->where('NOT EXISTS (SELECT 1 FROM transbo t WHERE t.boite = boites.NoBoite AND t.IsClose = 0)', null, false)
                ->get()->getRowArray();
            if ($box === null) {
                return false;
            }
        } else {
            $box = null;
        }

        $this->db->transBegin();
        if (trim((string) $transfer['boite']) !== '') {
            $this->db->table('boites')->where('NoBoite', $transfer['boite'])->update(['IsTransBO' => 0]);
        }
        if ($box !== null) {
            $this->db->table('boites')->where('NoBoite', $boxNo)->update(['IsTransBO' => 1]);
        }
        $this->db->table('transbo')->where('id', $id)->update([
            'boite' => $boxNo !== '' ? $boxNo : null,
            'idcommande' => ($box !== null && (int) $box['HaveMat'] === 1) ? (int) $box['idcommande'] : 0,
        ]);
        if (! $this->db->transStatus()) {
            $this->db->transRollback();
            return false;
        }
        $this->db->transCommit();

        return true;
    }

    public function updateWasteType(int $id, string $typeKey): bool
    {
        if (! isset(self::WASTE_TYPES[$typeKey]) || $this->getTransfer($id) === null) {
            return false;
        }
        [, $label] = array_pad(explode('_', $typeKey, 2), 2, '');
        if ($label === '') {
            return false;
        }
        [$iconKey] = array_pad(explode('_', $typeKey, 2), 2, '');
        $this->db->table('transbo')->where('id', $id)->update([
            'typedechet' => $label,
            'icone' => $iconKey !== '' ? $iconKey . '.png' : '',
        ]);

        return true;
    }

    public function addTruck(string $truckNo): bool
    {
        $truck = $this->dbLocal->table('camions')->select('NoCamion')
            ->where('NoCamion', $truckNo)->where('isdeleted', 0)
            ->whereIn('TypeCamion', [1, 7])->get()->getRowArray();
        if ($truck === null) {
            return false;
        }

        $box = 'CAM-' . $truckNo;
        $existing = $this->db->table('transbo_lignes')->select('id')
            ->where('IsClose', 0)->where('idtransfert', 0)->where('boite', $box)->get()->getRowArray();
        if ($existing === null) {
            $line = [
                'idcommande' => 0,
                'boite' => $box,
                'idtransfert' => 0,
                'materiau' => '',
                'montant' => 0,
            ];
            if ($this->supportsWeight()) {
                $line['poids'] = 0;
            }
            $this->db->table('transbo_lignes')->insert($line);
        }

        return true;
    }

    public function deletePendingTruck(int $lineId): bool
    {
        $this->db->table('transbo_lignes')->where('id', $lineId)
            ->where('IsClose', 0)->where('idtransfert', 0)->where('boite LIKE', 'CAM-%')->delete();
        return $this->db->affectedRows() > 0;
    }

    /**
     * Villes et journée de ramassage d'un camion : suivi MAT ouvert
     * (idstatut 2) sinon — camion accidenté, suivi jamais confirmé —
     * la dernière journée où le camion a réellement ramassé.
     */
    public function getCamRamassage(string $camion): array
    {
        $suivi = $this->dbLocal->table('suiviscamion')->select('datestart')
            ->where('nocamion', $camion)->where('idstatut', 2)
            ->where('dateend IS NULL')->orderBy('id', 'desc')->limit(1)
            ->get()->getRowArray();
        $dte = $suivi !== null ? substr((string) $suivi['datestart'], 0, 10) : null;
        if ($dte === null) {
            $row = $this->dbLocal->query(
                'SELECT MAX(c.DateJour) AS dte FROM cedules c
                  WHERE (c.NOCAMION = ? OR c.remplace_cam = ?)
                    AND EXISTS (SELECT 1 FROM info_villes iv WHERE iv.idcedule = c.ID)',
                [$camion, $camion]
            )->getRowArray();
            $dte = $row !== null && $row['dte'] !== null ? substr((string) $row['dte'], 0, 10) : null;
        }

        return ['dteramassage' => $dte, 'villes' => $dte !== null ? $this->getVillesRamassage($camion, $dte) : []];
    }

    private function getVillesRamassage(string $camion, string $dte): array
    {
        return array_column($this->dbLocal->query(
            "SELECT DISTINCT v.Nom FROM cedules c
               INNER JOIN ville v ON v.id = c.idvilles
              WHERE c.DateJour = ? AND (c.NOCAMION = ? OR c.remplace_cam = ?)
              ORDER BY v.Nom",
            [$dte, $camion, $camion]
        )->getResultArray(), 'Nom');
    }

    public function addLine(int $transferId, string $boxNo, int $commandId, float $weight, float $amount, array $villesPoids = []): bool
    {
        $transfer = $this->getTransfer($transferId);
        if ($transfer === null || $weight < 0 || $amount < 0) {
            return false;
        }

        if (preg_match('/^CAM-(.+)$/i', $boxNo, $matches) === 1) {
            $camion = $matches[1];
            $suivi = $this->dbLocal->table('suiviscamion')->select('id, TypeDechet, datestart')
                ->where('nocamion', $camion)->where('idstatut', 2)
                ->where('dateend IS NULL')->orderBy('id', 'desc')->limit(1)->get()->getRowArray();
            $pending = $this->db->table('transbo_lignes')->select('id')
                ->where('IsClose', 0)->where('idtransfert', 0)->where('boite', $boxNo)->get()->getRowArray();
            if ($pending === null && $suivi === null) {
                return false;
            }
            $changes = [
                'idtransfert' => $transferId,
                'idcommande' => $commandId,
                'montant' => $amount,
            ];
            if ($this->supportsWeight()) {
                $changes['poids'] = $weight;
            }
            if ($suivi !== null) {
                $changes['materiau'] = $suivi['TypeDechet'];
            }

            $this->db->transBegin();
            if ($pending !== null) {
                $this->db->table('transbo_lignes')->where('id', $pending['id'])->update($changes);
                $idLigne = (int) $pending['id'];
            } else {
                $line = $changes + ['idcommande' => $commandId, 'boite' => $boxNo, 'materiau' => ''];
                $this->db->table('transbo_lignes')->insert($line);
                $idLigne = (int) $this->db->insertID();
            }
            if (! $this->db->transStatus()) {
                $this->db->transRollback();
                return false;
            }
            $this->db->transCommit();

            // Ferme le suivi MAT (BD locale — hors transaction distante ;
            // si ça échoue, le camion ne réapparaît pas grâce à l'exclusion
            // des CAM- déjà dans transbo_lignes).
            if ($suivi !== null) {
                $this->dbLocal->table('suiviscamion')->where('id', $suivi['id'])
                    ->update(['dateend' => date('Y-m-d H:i:s')]);
            }

            $this->saveLineInfo($idLigne, $camion, $suivi['datestart'] ?? null, $weight, $villesPoids);

            return true;
        }

        $box = $this->db->table('boites')->select('NoBoite, HaveMat, idcommande')
            ->where('NoBoite', $boxNo)->where('isdeleted', 0)->where('HaveMat', 1)
            ->where('NOT EXISTS (SELECT 1 FROM transbo t WHERE t.boite = boites.NoBoite AND t.IsClose = 0)', null, false)
            ->get()->getRowArray();
        if ($box === null) {
            return false;
        }

        $this->db->transBegin();
        $this->db->table('boites')->where('NoBoite', $boxNo)->update(['HaveMat' => 0, 'IsDispo' => 1]);
        $weightColumn = $this->supportsWeight() ? ', poids' : '';
        $weightValue = $this->supportsWeight() ? ', ?' : '';
        $bindings = [$commandId, $boxNo, $transferId, $commandId, $amount];
        if ($this->supportsWeight()) {
            $bindings[] = $weight;
        }
        $this->db->query(
            "INSERT INTO transbo_lignes (idcommande, boite, idtransfert, materiau, montant{$weightColumn}) "
            . "SELECT ?, ?, ?, IFNULL((SELECT CASE WHEN IsBois = 1 THEN Recyclage "
            . "WHEN IsMateriaux = 1 THEN 'Matériaux' WHEN IsDemolition = 1 THEN 'Démolition' "
            . "WHEN IsBardeau = 1 THEN 'Bardeaux' WHEN IsAmiante = 1 THEN 'Amiante' "
            . "WHEN IsAsphalte = 1 THEN 'Asphalte' WHEN IsDechets = 1 THEN 'Déchets' "
            . "WHEN IsFumier = 1 THEN 'Fumier' WHEN IsBranches = 1 THEN 'Branches' "
            . "WHEN IsTerre = 1 THEN 'Terre' WHEN IsOrganique = 1 THEN 'Organique' "
            . "WHEN IsCompost = 1 THEN 'Compost' WHEN IsMetal = 1 THEN 'Métal' "
            . "WHEN IsSapins = 1 THEN 'Sapins' WHEN IsBeton = 1 OR IsBetonArme = 1 THEN 'Béton' END "
            . "FROM commandes WHERE id = ?), ''), ?{$weightValue}",
            $bindings
        );
        if (! $this->db->transStatus()) {
            $this->db->transRollback();
            return false;
        }
        $this->db->transCommit();

        $this->saveLineInfo((int) $this->db->insertID(), '', null, $weight, $villesPoids);

        return true;
    }

    /**
     * Infos locales d'une ligne transbo (BD gestionvilles — jamais sur
     * rdfroutes) : tonnage saisi + villes/date du ramassage du camion.
     * $villesPoids = lignes ['ville' => nom, 'poids' => ?float] saisies
     * par le superviseur (un poids par ville ramassée).
     */
    private function saveLineInfo(int $idLigne, string $camion, ?string $dteRamassage, float $weight, array $villesPoids = []): void
    {
        if ($idLigne <= 0) {
            return;
        }
        if ($camion !== '' && $dteRamassage === null) {
            $dteRamassage = $this->getCamRamassage($camion)['dteramassage'];
        }
        $dte = $dteRamassage !== null ? substr($dteRamassage, 0, 10) : null;
        if ($villesPoids !== []) {
            $villes = implode(', ', array_map(
                static fn (array $vp): string => (string) $vp['ville'],
                $villesPoids
            ));
        } else {
            $villes = $camion !== '' && $dte !== null ? implode(', ', $this->getVillesRamassage($camion, $dte)) : '';
        }
        $this->dbLocal->table('transbo_lignes_info')->upsert([
            'idligne'      => $idLigne,
            'nocamion'     => $camion,
            'dteramassage' => $dte,
            'villes'       => $villes,
            'tonnage'      => $weight,
        ]);
        $this->dbLocal->table('transbo_lignes_villes')->where('idligne', $idLigne)->delete();
        foreach ($villesPoids as $vp) {
            $this->dbLocal->table('transbo_lignes_villes')->insert([
                'idligne'  => $idLigne,
                'nomville' => mb_substr((string) $vp['ville'], 0, 80),
                'tonnage'  => $vp['poids'],
            ]);
        }
    }

    public function updateAmount(int $lineId, float $amount): bool
    {
        if ($amount < 0 || $this->getEditableLine($lineId) === null) {
            return false;
        }
        $this->db->table('transbo_lignes')->where('id', $lineId)->where('IsClose', 0)->update(['montant' => $amount]);
        return true;
    }

    public function updateWeight(int $lineId, float $weight): bool
    {
        if ($weight < 0 || $this->getEditableLine($lineId) === null) {
            return false;
        }
        if ($this->supportsWeight()) {
            $this->db->table('transbo_lignes')->where('id', $lineId)->where('IsClose', 0)->update(['poids' => $weight]);
        }
        $this->dbLocal->table('transbo_lignes_info')->upsert([
            'idligne' => $lineId,
            'tonnage' => $weight,
        ]);
        return true;
    }

    private function getEditableLine(int $lineId): ?array
    {
        return $this->db->table('transbo_lignes')->select('id')
            ->where('id', $lineId)->where('IsClose', 0)->get()->getRowArray();
    }

    public function deleteLine(int $lineId): bool
    {
        $line = $this->db->table('transbo_lignes')->select('boite')
            ->where('id', $lineId)->where('IsClose', 0)->get()->getRowArray();
        if ($line === null) {
            return false;
        }

        $boite = (string) $line['boite'];
        $this->db->transBegin();
        if (! str_starts_with($boite, 'CAM-') && $boite !== 'remorque') {
            $this->db->table('boites')->where('NoBoite', $boite)->update(['IsDispo' => 0, 'HaveMat' => 1]);
        }
        $this->db->table('transbo_lignes')->where('id', $lineId)->delete();
        if (! $this->db->transStatus()) {
            $this->db->transRollback();
            return false;
        }
        $this->db->transCommit();

        if (str_starts_with($boite, 'CAM-')) {
            // Ré-ouvre le suivi MAT fermé au drop (BD locale, borné au
            // jour même) — le camion réapparaît dans le panneau.
            $this->dbLocal->query(
                'UPDATE suiviscamion SET dateend = NULL WHERE nocamion = ? AND idstatut = 2 '
                . 'AND DATE(dateend) = CURDATE() ORDER BY id DESC LIMIT 1',
                [substr($boite, 4)]
            );
        }
        $this->dbLocal->table('transbo_lignes_info')->where('idligne', $lineId)->delete();
        $this->dbLocal->table('transbo_lignes_villes')->where('idligne', $lineId)->delete();

        return true;
    }

    public function deleteTransfer(int $id): bool
    {
        $transfer = $this->getTransfer($id);
        if ($transfer === null) {
            return false;
        }
        $lineCount = $this->db->table('transbo_lignes')->where('IsClose', 0)->where('idtransfert', $id)->countAllResults();
        if ($lineCount > 0) {
            return false;
        }

        $this->db->transBegin();
        if (trim((string) $transfer['boite']) !== '') {
            $this->db->table('boites')->where('NoBoite', $transfer['boite'])->update(['IsTransBO' => 0]);
        }
        $this->db->table('transbo')->where('id', $id)->delete();
        if (! $this->db->transStatus()) {
            $this->db->transRollback();
            return false;
        }
        $this->db->transCommit();

        return true;
    }
}
