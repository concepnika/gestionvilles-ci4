<?php

namespace App\Libraries;

use Config\Database;

/**
 * Authentification unique des usagers bureau (table webuser).
 *
 * Remplace les deux chemins paralleles Login::attempt et
 * Gestion::login / LoginModel::validate_user. Le hachage est celui
 * de Legacy : password_verify(hash_hmac('sha256', mdp, pepper), pass).
 */
class WebuserAuth
{
    public const DEFAULT_PEPPER = 'nikajhdgsjgdsdssd';

    public function pepper(): string
    {
        return (string) env('auth.webuserPepper', self::DEFAULT_PEPPER);
    }

    /**
     * @return object|null Ligne webuser, ou null si identifiants invalides.
     */
    public function verify(string $email, string $password): ?object
    {
        $email = trim($email);
        if ($email === '' || $password === '') {
            return null;
        }

        $user = Database::connect()->table('webuser')
            ->where('email', $email)
            ->get()
            ->getRow();

        if (! $user) {
            return null;
        }

        $peppered = hash_hmac('sha256', $password, $this->pepper());
        if (! password_verify($peppered, (string) $user->pass)) {
            return null;
        }

        return $user;
    }

    /**
     * Relit la ligne webuser d'un usager déjà identifié (identifiant
     * de session), ou null si le compte n'existe plus.
     */
    public function find(int $idUser): ?object
    {
        return Database::connect()->table('webuser')
            ->where('id_user', $idUser)
            ->get()
            ->getRow() ?: null;
    }

    /** Ligne webuser du compte de ce courriel, ou null. */
    public function findByEmail(string $email): ?object
    {
        $email = trim($email);

        return $email === '' ? null : (Database::connect()->table('webuser')
            ->where('email', $email)
            ->get()
            ->getRow() ?: null);
    }

    /**
     * Ouvre une session Legacy (ligne ci_sessions + cookie) comme
     * co_gestion/login : email, nom, privilege, user_id, login_in, code.
     */
    public function createSession(object $user): void
    {
        $email = (string) ($user->email ?? '');
        (new CompatSession())->create([
            'email'      => $email,
            'nom'        => trim(($user->prenom ?? '') . ' ' . ($user->nom ?? '')),
            'privilege'  => $user->privilege ?? null,
            'user_id'    => $user->id_user ?? null,
            'login_in'   => true,
            'code'       => $email,
        ]);
    }

    public function mustChangePassword(object $user): bool
    {
        $raw = $user->forcechange ?? 0;
        if (is_string($raw) && strlen($raw) === 1 && ! ctype_digit($raw)) {
            $raw = ord($raw);
        }

        return (int) $raw === 1;
    }

    /**
     * Politique de mot de passe : au moins 10 caractères, dont un
     * chiffre et un caractère spécial (non alphanumérique).
     */
    public static function mdpRespectePolitique(string $password): bool
    {
        return mb_strlen($password, 'UTF-8') >= 10
            && preg_match('/[0-9]/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;
    }

    /**
     * Marque le compte « forcechange » : la prochaine ouverture de
     * session redirigera vers la page de changement de mot de passe
     * (même mécanisme que Legacy).
     */
    public function forcerChangementMdp(object $user): void
    {
        Database::connect()->table('webuser')
            ->where('id_user', (int) $user->id_user)
            ->update(['forcechange' => 1]);
        // L'objet en mémoire doit refléter la ligne : openSession lit
        // mustChangePassword($user) juste après.
        $user->forcechange = 1;
    }
}
