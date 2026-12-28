<?php

namespace App\Libraries;

use Config\Database;

/**
 * Port de Villes_model / Map_tags_model (Legacy) pour le portail citoyen
 * Co_ville. Le reste de Villes_model (insert_data/update_data/
 * getInfoConnect, gestion des comptes citoyens par l'admin) sera
 * porté avec co_gestion.
 *
 * L'authentification citoyenne utilise AES_ENCRYPT/AES_DECRYPT MySQL
 * avec la clé SHA2(keysha, 512) — différente du pepper admin
 * (Login::PEPPER). Reproduite telle quelle pour rester compatible
 * avec les comptes existants.
 */
class VilleService
{
    /** Villes_model::$keysha (Legacy). */
    public const KEYSHA = 'niKa64982c4edeb0brdf23vf';

    private $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /** Expression SQL de la clé AES (dans un escape, comme Legacy). */
    public function aesKey(): string
    {
        return 'UNHEX(SHA2(' . $this->db->escape(self::KEYSHA) . ',512))';
    }

    /** Expression SQL d'une valeur chiffrée AES. */
    public function aes(string $value): string
    {
        return 'AES_ENCRYPT(' . $this->db->escape($value) . ', ' . $this->aesKey() . ')';
    }

    /**
     * Co_ville::ValidePass — vérifie le login citoyen. Deux formats de
     * mot de passe : hachage bcrypt ($2y$, nouveau) ou blob AES
     * réversible (Legacy). Une ligne AES validée est réécrite en
     * hachage (migration paresseuse). Retourne la ligne ou null.
     */
    public function validePass(string $email, string $password)
    {
        $key      = $this->db->escape(self::KEYSHA);
        $emailSql = 'AES_ENCRYPT(' . $this->db->escape($email) . ', UNHEX(SHA2(' . $key . ',512)))';

        $row = $this->db->query(
            "SELECT id, idville, rang, password,
                    (SELECT Nom FROM ville WHERE ville.id = villesrecipiendaire.idville) as NomVille,
                    AES_DECRYPT(email, UNHEX(SHA2({$key},512))) as email,
                    AES_DECRYPT(password, UNHEX(SHA2({$key},512))) as clair,
                    nom, prenom, phone, cell, forcechange
             FROM villesrecipiendaire
             WHERE email = {$emailSql}"
        )->getRow();
        if ($row === null) {
            return null;
        }

        $stored = (string) $row->password;
        if (str_starts_with($stored, '$2y$')) {
            $ok = password_verify(hash_hmac('sha256', $password, self::KEYSHA), $stored);
        } else {
            // Ancien format : comparaison sur le clair déchiffré.
            $ok = hash_equals((string) $row->clair, $password);
        }
        if (! $ok) {
            return null;
        }
        if (! str_starts_with($stored, '$2y$')) {
            // Migration paresseuse vers le hachage.
            $this->db->table('villesrecipiendaire')
                ->where('id', (int) $row->id)
                ->update(['password' => self::hacherMdp($password)]);
        }
        unset($row->password, $row->clair);
        return $row;
    }

    /**
     * Hachage d'un mot de passe citoyen — même schéma que webuser :
     * HMAC-SHA256 (pepper KEYSHA) puis bcrypt.
     */
    public static function hacherMdp(string $password): string
    {
        return password_hash(hash_hmac('sha256', $password, self::KEYSHA), PASSWORD_DEFAULT);
    }

    // ──────────────────────────────────────────── Villes_model::zones

    /**
     * Toutes les zones actives pour une ville (ou globales si null).
     */
    public function getZonesByVille($idville = null): array
    {
        $builder = $this->db->table('villes_zones');
        if ($idville === null) {
            $builder->where('idville IS NULL', null, false);
        } else {
            $builder->where('idville', (int) $idville);
        }
        $builder->where('is_active', 1)
            ->orderBy('created_at', 'DESC');
        return $builder->get()->getResultArray();
    }

    /**
     * Villes_model::insert_zone — insère une zone (polygone GeoJSON).
     */
    public function insertZone($name, $geojson, $idville = null, $createdBy = null)
    {
        $now  = date('Y-m-d H:i:s');
        $data = [
            'name'       => $name,
            'geojson'    => $geojson,
            'idville'    => $idville,
            'is_active'  => 1,
            'created_by' => ($createdBy !== null ? $createdBy : null),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (! $this->db->table('villes_zones')->insert($data)) {
            $err = $this->db->error();
            return ['ok' => false, 'error' => $err['message'] ?? 'insert failed'];
        }
        return ['ok' => true, 'id' => (int) $this->db->insertID()];
    }

    // ───────────────────────────────────────── Map_tags_model::reasons

    /**
     * Raisons des tags (map_tag_reasons), actives seulement si demandé.
     */
    public function getReasons($activeOnly = true): array
    {
        $builder = $this->db->table('map_tag_reasons');
        if ($activeOnly) {
            $builder->where('is_active', 1);
        }
        return $builder->orderBy('sort_order', 'ASC')
            ->orderBy('label_fr', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Table existe ? (map_tag_responses est optionnelle).
     */
    public function tableExists(string $table): bool
    {
        return $this->db->tableExists($table);
    }
}
