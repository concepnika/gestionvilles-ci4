<?php

namespace App\Libraries;

use RuntimeException;

/**
 * TOTP — mots de passe à usage unique selon la RFC 6238 (compatible
 * Google Authenticator, Microsoft Authenticator, Aegis, FreeOTP…).
 * Implémentation autonome : aucune dépendance externe.
 *
 * Portée de activites_centre50 (App\Libraries\Totp) pour la double
 * authentification des usagers bureau.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PAS      = 30;   // secondes de validité d'un code
    private const CHIFFRES = 6;    // longueur du code

    /** Génère un secret aléatoire encodé en Base32 (160 bits). */
    public static function genererSecret(): string
    {
        return self::base32Encoder(random_bytes(20));
    }

    /** URI otpauth:// à scanner par l'application d'authentification. */
    public static function uri(string $secret, string $compte, string $emetteur): string
    {
        return 'otpauth://totp/' . rawurlencode($emetteur) . ':' . rawurlencode($compte)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($emetteur)
            . '&algorithm=SHA1&digits=' . self::CHIFFRES . '&period=' . self::PAS;
    }

    /** Code TOTP courant (ou à un instant donné). */
    public static function code(string $secret, ?int $temps = null): string
    {
        $cle = self::base32Decoder($secret);
        if ($cle === '') {
            throw new RuntimeException('Secret TOTP invalide.');
        }
        $compteur = intdiv($temps ?? time(), self::PAS);

        // Compteur sur 8 octets en big-endian, HMAC-SHA1, troncature dynamique
        $hmac = hash_hmac('sha1', pack('N2', 0, $compteur), $cle, true);
        $decalage = ord($hmac[19]) & 0x0F;
        $extrait = unpack('N', substr($hmac, $decalage, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($extrait % (10 ** self::CHIFFRES)), self::CHIFFRES, '0', STR_PAD_LEFT);
    }

    /** Vérifie un code avec fenêtre de tolérance (± 1 pas = ± 30 s). */
    public static function verifier(string $secret, string $code, int $fenetre = 1): bool
    {
        $code = trim($code);
        if (! preg_match('/^\d{' . self::CHIFFRES . '}$/', $code)) {
            return false;
        }
        try {
            $temps = time();
            for ($i = -$fenetre; $i <= $fenetre; $i++) {
                if (hash_equals(self::code($secret, $temps + $i * self::PAS), $code)) {
                    return true;
                }
            }
        } catch (RuntimeException $e) {
            return false;
        }

        return false;
    }

    /**
     * Génère des codes de secours à usage unique (format XXXX-XXXX,
     * alphabet sans caractères ambigus). Chaque code comporte 8
     * caractères, le tiret n'est qu'une aide de lecture.
     */
    public static function genererCodesSecours(int $nombre = 8): array
    {
        $sansAmbigus = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $codes = [];
        for ($i = 0; $i < $nombre; $i++) {
            $groupe = '';
            for ($j = 0; $j < 8; $j++) {
                $groupe .= $sansAmbigus[random_int(0, strlen($sansAmbigus) - 1)];
            }
            $codes[] = substr($groupe, 0, 4) . '-' . substr($groupe, 4);
        }

        return $codes;
    }

    /** Encode des octets bruts en Base32 (sans remplissage « = »). */
    private static function base32Encoder(string $octets): string
    {
        $binaire = '';
        foreach (str_split($octets) as $octet) {
            $binaire .= str_pad(decbin(ord($octet)), 8, '0', STR_PAD_LEFT);
        }
        $sortie = '';
        foreach (str_split($binaire, 5) as $groupe) {
            $sortie .= self::ALPHABET[(int) bindec(str_pad($groupe, 5, '0', STR_PAD_LEFT))];
        }

        return $sortie;
    }

    /** Décode une chaîne Base32 en octets bruts. */
    private static function base32Decoder(string $base32): string
    {
        $base32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
        $binaire = '';
        foreach (str_split($base32) as $caractere) {
            $position = strpos(self::ALPHABET, $caractere);
            if ($position !== false) {
                $binaire .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
            }
        }
        $octets = '';
        foreach (str_split($binaire, 8) as $groupe) {
            if (strlen($groupe) < 8) {
                break;
            }
            $octets .= chr((int) bindec($groupe));
        }

        return $octets;
    }
}
