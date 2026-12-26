<?php

namespace App\Models;

use App\Libraries\Totp;
use CodeIgniter\Model;
use Config\Services;
use RuntimeException;
use Throwable;

/**
 * Double authentification (2FA TOTP) des usagers bureau : table webuser_2fa.
 *
 * Un usager est protégé tant qu'une ligne existe pour son id_user ; la
 * désactivation la supprime. Le secret TOTP est chiffré en base avec la
 * clé encryption.key du .env ; les codes de secours ne sont conservés
 * qu'en empreintes (usage unique).
 *
 * Portage de la logistique 2FA d'activites_centre50 (Auth/Securite).
 */
class UserTwoFactorModel extends Model
{
    private const MAX_ECHECS     = 5;    // codes erronés avant verrouillage
    private const VERROU_MINUTES = 15;
    /** Secondes : un même code TOTP ne peut pas resservir dans ce délai. */
    private const ANTI_REJEU = 150;

    protected $table            = 'webuser_2fa';
    protected $primaryKey       = 'id_user';
    protected $returnType       = 'array';
    protected $useAutoIncrement = false;
    protected $allowedFields     = [
        'id_user', 'secret', 'codes_secours', 'dernier_code', 'dernier_le',
        'echecs', 'verrou_jusqu', 'active_le', 'modifie_le',
    ];
    protected $useTimestamps = false;

    /** Ligne 2FA de l'usager, ou null s'il n'est pas protégé. */
    public function pour(int $idUser): ?array
    {
        return $this->find($idUser);
    }

    public function estActif(int $idUser): bool
    {
        return $this->find($idUser) !== null;
    }

    /**
     * Enregistre la protection : le code fourni est le premier code validé
     * (il est marqué utilisé). $codesEnClair n'est affiché qu'une fois.
     */
    public function activer(int $idUser, string $secretChiffre, array $codesEnClair, string $code): void
    {
        $now  = date('Y-m-d H:i:s');
        $data = [
            'id_user'       => $idUser,
            'secret'        => $secretChiffre,
            'codes_secours' => $this->empreintes($codesEnClair),
            'dernier_code'  => $code,
            'dernier_le'    => $now,
            'echecs'        => 0,
            'verrou_jusqu'  => null,
            'active_le'     => $now,
            'modifie_le'    => $now,
        ];
        $this->enregistrer($data);
    }

    public function desactiver(int $idUser): void
    {
        if (! $this->delete($idUser)) {
            throw new RuntimeException('Désactivation de la double authentification impossible.');
        }
    }

    /** Remplace les codes de secours ; retourne les nouveaux codes en clair. */
    public function remplacerCodesSecours(int $idUser): array
    {
        $codes = Totp::genererCodesSecours();
        $this->enregistrer([
            'id_user'       => $idUser,
            'codes_secours' => $this->empreintes($codes),
            'echecs'        => 0,
            'modifie_le'    => date('Y-m-d H:i:s'),
        ]);

        return $codes;
    }

    /** Secondes de verrouillage restantes (0 si aucun). */
    public function verrouRestant(array $ligne): int
    {
        $jusqu = strtotime((string) ($ligne['verrou_jusqu'] ?? ''));

        return $jusqu === false ? 0 : max(0, $jusqu - time());
    }

    /**
     * Vérifie un code TOTP : anti-rejeu puis fenêtre de tolérance.
     * Le code accepté est mémorisé et le compteur d'échecs remis à zéro.
     */
    public function verifierCode(array $ligne, string $code): bool
    {
        $dernierLe = strtotime((string) ($ligne['dernier_le'] ?? ''));
        $dejaUtilise = ($ligne['dernier_code'] ?? null) === $code
            && $dernierLe !== false && $dernierLe > time() - self::ANTI_REJEU;
        if ($dejaUtilise || ! Totp::verifier($this->dechiffrer((string) $ligne['secret']), $code)) {
            return false;
        }
        $this->enregistrer([
            'id_user'      => (int) $ligne['id_user'],
            'dernier_code' => $code,
            'dernier_le'   => date('Y-m-d H:i:s'),
            'echecs'       => 0,
        ]);

        return true;
    }

    /** Consomme un code de secours (usage unique). */
    public function utiliserCodeSecours(int $idUser, string $code): bool
    {
        $ligne      = $this->pour($idUser);
        $empreintes = json_decode((string) ($ligne['codes_secours'] ?? ''), true);
        foreach (is_array($empreintes) ? $empreintes : [] as $i => $empreinte) {
            if (is_string($empreinte) && password_verify($code, $empreinte)) {
                unset($empreintes[$i]);
                $this->enregistrer([
                    'id_user'       => $idUser,
                    'codes_secours' => json_encode(array_values($empreintes)),
                    'echecs'        => 0,
                    'modifie_le'     => date('Y-m-d H:i:s'),
                ]);

                return true;
            }
        }

        return false;
    }

    /** Comptabilise un code erroné et verrouille après MAX_ECHECS. */
    public function echec(int $idUser): void
    {
        $ligne = $this->pour($idUser);
        if ($ligne === null) {
            return;
        }
        $echecs = (int) ($ligne['echecs'] ?? 0) + 1;
        $this->enregistrer($echecs >= self::MAX_ECHECS
            ? ['id_user' => $idUser, 'echecs' => 0, 'verrou_jusqu' => date('Y-m-d H:i:s', time() + self::VERROU_MINUTES * 60)]
            : ['id_user' => $idUser, 'echecs' => $echecs]);
    }

    /** Chiffre le secret TOTP (résultat binaire, encodé base64 pour la colonne). */
    public function chiffrer(string $clair): string
    {
        return base64_encode($this->chiffreur()->encrypt($clair));
    }

    public function dechiffrer(string $chiffre): string
    {
        try {
            return $this->chiffreur()->decrypt(base64_decode($chiffre, true));
        } catch (Throwable $e) {
            throw new RuntimeException('Impossible de déchiffrer le secret de double authentification (clé encryption.key modifiée ?).', 0, $e);
        }
    }

    private function empreintes(array $codes): string
    {
        // Hache le code normalisé (sans tiret) : la saisie au login est
        // normalisée de la même façon avant password_verify.
        return json_encode(array_map(
            static fn (string $code): string => password_hash(
                strtoupper(preg_replace('/[\s-]+/', '', $code) ?? ''),
                PASSWORD_DEFAULT
            ),
            $codes
        ));
    }

    private function chiffreur(): \CodeIgniter\Encryption\EncrypterInterface
    {
        try {
            return Services::encrypter();
        } catch (Throwable $e) {
            throw new RuntimeException('Clé de chiffrement absente ou invalide : ajoutez « encryption.key = base64:… » dans le fichier .env.', 0, $e);
        }
    }

    /** save() ne lève pas d'exception en production : on force l'échec. */
    private function enregistrer(array $data): void
    {
        if (! $this->save($data)) {
            throw new RuntimeException('Enregistrement de la double authentification impossible.');
        }
    }
}
