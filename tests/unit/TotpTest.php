<?php

namespace Tests\Unit;

use App\Libraries\Totp;
use PHPUnit\Framework\TestCase;

/**
 * Vérifie la bibliothèque TOTP contre les vecteurs de la RFC 6238
 * (annexe B, SHA-1) : le code à 6 chiffres est composé des 6 derniers
 * chiffres du code à 8 chiffres du RFC.
 */
final class TotpTest extends TestCase
{
    /** Secret « 12345678901234567890 » (ASCII) en Base32. */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public static function vecteursRfc(): array
    {
        return [
            'T=59'          => [59,          '287082'],
            'T=1111111109'  => [1111111109,  '081804'],
            'T=1111111111'  => [1111111111,  '050471'],
            'T=1234567890'  => [1234567890,  '005924'],
            'T=2000000000'  => [2000000000,  '279037'],
            'T=20000000000' => [20000000000, '353130'],
        ];
    }

    /** @dataProvider vecteursRfc */
    public function testVecteursRfc6238(int $temps, string $attendu): void
    {
        $this->assertSame($attendu, Totp::code(self::SECRET, $temps));
    }

    public function testVerifierAccepteLeCodeCourantEtRefuseLesAutres(): void
    {
        $secret = Totp::genererSecret();
        $code   = Totp::code($secret);
        $faux   = str_pad((string) (((int) $code + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);

        $this->assertTrue(Totp::verifier($secret, $code));
        $this->assertTrue(Totp::verifier($secret, ' ' . $code . ' '));
        $this->assertFalse(Totp::verifier($secret, $faux));
        $this->assertFalse(Totp::verifier($secret, 'abcdef'));
        $this->assertFalse(Totp::verifier($secret, '12345'));
        $this->assertFalse(Totp::verifier('secret-invalide!', $code));
    }

    public function testVerifierAccepteLeCodeDuPasPrecedent(): void
    {
        $secret = Totp::genererSecret();

        $this->assertTrue(Totp::verifier($secret, Totp::code($secret, time() - 30)));
    }

    public function testSecretGenereEstDuBase32Valide(): void
    {
        $secret = Totp::genererSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, Totp::genererSecret());
        $this->assertMatchesRegularExpression('/^\d{6}$/', Totp::code($secret));
    }

    public function testUriOtpauth(): void
    {
        $this->assertSame(
            'otpauth://totp/Robert%20Daoust:jean%40exemple.ca?secret=ABC234&issuer=Robert%20Daoust&algorithm=SHA1&digits=6&period=30',
            Totp::uri('ABC234', 'jean@exemple.ca', 'Robert Daoust')
        );
    }

    public function testCodesDeSecours(): void
    {
        $codes = Totp::genererCodesSecours();

        $this->assertCount(8, $codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{4}-[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{4}$/', $code);
        }
    }

    public function testCodeInvalideLeveUneException(): void
    {
        $this->expectException(\RuntimeException::class);

        Totp::code('');
    }
}
