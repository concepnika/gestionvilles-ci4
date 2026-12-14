<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Accès à la table `suivis` de la base rdfroutes (connexion distante
 * database.remote.*, même mécanisme que TransboModel).
 *
 * Heures travaillées des chauffeurs roll-off : calculées par les
 * fonctions stockées GetHresWork/FormatDateEnd présentes dans la base
 * (fin - début - dîner - souper), comme Sanivan_model::getChauffeursDay
 * de l'app rdfroutes.
 */
class SuivisModel
{
    private BaseConnection $db;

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
            throw new \RuntimeException('Heures RollOff : variables database.remote.* manquantes dans .env');
        }
        $this->db = $db ?? Database::connect($connection);
    }

    /**
     * Lignes suivis de la plage : une ligne par chauffeur/jour, filtrées
     * sur les camions roll-off (TypeCamion = 4) et idrh NOT IN (24,25)
     * — même périmètre que le rapport roll-off (getChauffeursDay).
     */
    public function getHeuresRows(string $dateDeb, string $dateFin): array
    {
        $rows = $this->db->query(
            "SELECT s.id, s.idrh, s.datejour AS DateJour,
                    s.StartTime, s.EndTime,
                    s.dinerdeb, s.dinerfin, s.souperdeb, s.souperfin,
                    COALESCE(s.NOCAMION, '') AS NOCAMION,
                    COALESCE(CONCAT(r.Prenom, ' ', r.Nom), '') AS nom,
                    COALESCE(r.Nom, '') AS nomFamille,
                    LEFT(GetHresWork(
                        CONCAT(s.datejour, ' ', FormatDateEnd(s.StartTime)),
                        CONCAT(s.datejour, ' ', FormatDateEnd(s.EndTime)),
                        CONCAT(s.datejour, ' ', s.dinerdeb),
                        CONCAT(s.datejour, ' ', s.dinerfin),
                        CONCAT(s.datejour, ' ', s.souperdeb),
                        CONCAT(s.datejour, ' ', s.souperfin)), 5) AS hres
               FROM suivis s
               LEFT JOIN reshumaine r ON r.id = s.idrh
              WHERE s.datejour BETWEEN ? AND ?
                AND s.idrh NOT IN (24, 25)
                AND s.NOCAMION IN (SELECT NoCamion FROM camions WHERE TypeCamion = 4)
              ORDER BY (r.Nom IS NULL OR r.Nom = ''), r.Nom, r.Prenom,
                       s.datejour, s.id",
            [$dateDeb, $dateFin]
        )->getResult();

        foreach ($rows as $r) {
            $r->nbHres = $this->hresToFloat($r->hres);
        }

        return $rows;
    }

    /**
     * Mise à jour des heures début/fin d'une ligne suivis.
     */
    public function saveHeure(int $id, string $hreDeb, string $hreFin): void
    {
        $this->db->query(
            'UPDATE suivis SET StartTime = ?, EndTime = ? WHERE id = ?',
            [$hreDeb, $hreFin, $id]
        );
    }

    /**
     * Recalcule les heures d'une ligne suivis (après sauvegarde).
     */
    public function getNbHres(int $id): float
    {
        $row = $this->db->query(
            "SELECT LEFT(GetHresWork(
                        CONCAT(datejour, ' ', FormatDateEnd(StartTime)),
                        CONCAT(datejour, ' ', FormatDateEnd(EndTime)),
                        CONCAT(datejour, ' ', dinerdeb),
                        CONCAT(datejour, ' ', dinerfin),
                        CONCAT(datejour, ' ', souperdeb),
                        CONCAT(datejour, ' ', souperfin)), 5) AS hres
               FROM suivis WHERE id = ?",
            [$id]
        )->getRow();

        return $row !== null ? $this->hresToFloat($row->hres) : 0.0;
    }

    /**
     * "HH:MM" -> heures décimales.
     */
    private function hresToFloat(?string $hres): float
    {
        $hres = trim((string) $hres);
        if ($hres === '' || ! str_contains($hres, ':')) {
            return 0.0;
        }
        [$h, $m] = array_pad(explode(':', $hres), 2, '0');
        return round(((int) $h) + ((int) $m) / 60, 2);
    }
}
