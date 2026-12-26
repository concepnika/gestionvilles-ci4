<?php

namespace App\Controllers;

use App\Libraries\CompatSession;
use App\Libraries\WebuserAuth;
use App\Models\UserTwoFactorModel;
use RuntimeException;

/**
 * Authentification unique des usagers bureau (vhost CI4).
 *
 * Toutes les URLs de connexion admin (/login, /admin/connexion,
 * POST /admin/tableau_de_bord) passent ici. Le hachage est delegue
 * a WebuserAuth (identique a Login_model Legacy).
 *
 * Les comptes protégés par la double authentification (2FA TOTP)
 * passent par une seconde étape (/login/2fa) : la session n'est
 * ouverte qu'après validation du code.
 */
class Login extends BaseController
{
    /** Clé de session de l'état « mot de passe validé, code 2FA attendu ». */
    private const ATTENTE_2FA       = 'attente_2fa';
    private const ATTENTE_2FA_DUREE = 300;
    private const FLASH_2FA_ERREUR  = '2fa_erreur';

    /**
     * Page de connexion — affiche toujours le formulaire, comme
     * co_gestion/index en Legacy (meme si une session est active).
     */
    public function index()
    {
        return $this->loginForm();
    }

    /**
     * Ancien relais Legacy de GotoHome. Le tableau de bord est natif.
     */
    public function admin()
    {
        if (! (new CompatSession())->isLoggedIn()) {
            return $this->index();
        }

        return redirect()->to('/admin');
    }

    public function attempt()
    {
        $email    = trim((string) $this->request->getPostGet('email'));
        $password = (string) $this->request->getPostGet('password');
        $next     = $this->safeNext((string) $this->request->getPostGet('next'));
        $from     = (string) $this->request->getPostGet('from');

        $auth = new WebuserAuth();
        $user = $auth->verify($email, $password);
        if ($user === null) {
            return $this->loginForm(
                'Courriel ou mot de passe invalide.',
                $email,
                401
            );
        }

        // Compte protégé par la double authentification : la session
        // n'est ouverte qu'après validation du code (étape 2).
        try {
            $protege = (new UserTwoFactorModel())->estActif((int) $user->id_user);
        } catch (\Throwable $e) {
            if ($this->tableAbsente($e)) {
                // Table non déployée : aucun usager ne peut être protégé,
                // bloquer la connexion serait injustifié. Avertissement.
                log_message('warning', '[2FA] table webuser_2fa absente — connexion sans 2FA');
                $protege = false;
            } else {
                // Table illisible (connexion, droits…) : on ne laisse pas
                // passer un code non vérifié — l'échec reste explicite.
                log_message('error', '[2FA] ' . $e->getMessage());

                return $this->loginForm($this->messageIndisponible(), $email, 500);
            }
        }
        if ($protege) {
            // État d'attente dans la session CI4 native (cookie ci4_session)
            // — pas la session Legacy partagée (pattern activites_centre50).
            session()->set(self::ATTENTE_2FA, [
                'user'   => (int) $user->id_user,
                'expire' => time() + self::ATTENTE_2FA_DUREE,
                'next'   => $next,
                'from'   => $from,
            ]);

            return redirect()->to(gv_url() . 'login/2fa');
        }

        return $this->openSession($user, $email, $next, $from);
    }

    /**
     * Étape 2 de la connexion : code à 6 chiffres de l'application
     * d'authentification ou code de secours. La session n'est pas
     * encore ouverte — seuls le mot de passe a été validé.
     */
    public function twoFactor()
    {
        $attente = $this->attenteTwoFactor();
        $user    = $attente === null ? null : (new WebuserAuth())->find((int) $attente['user']);
        $model   = new UserTwoFactorModel();

        try {
            // Attente expirée ou compte devenu non protégé : on repart de la connexion.
            $protege = $user !== null && $model->estActif((int) $user->id_user);
        } catch (\Throwable $e) {
            if ($this->tableAbsente($e)) {
                log_message('warning', '[2FA] table webuser_2fa absente — connexion sans 2FA');
                $protege = false;
            } else {
                log_message('error', '[2FA] ' . $e->getMessage());

                return $this->loginForm($this->messageIndisponible(), '', 500);
            }
        }
        if (! $protege) {
            session()->remove(self::ATTENTE_2FA);

            return $this->loginForm('Vérification expirée — reconnectez-vous.');
        }

        if ($this->request->is('post')) {
            $erreur = $this->verifierCode($model, $user, (string) $this->request->getPost('code'));
            if ($erreur !== null) {
                session()->setFlashdata(self::FLASH_2FA_ERREUR, $erreur);

                return redirect()->to(gv_url() . 'login/2fa');
            }

            session()->remove(self::ATTENTE_2FA);

            return $this->openSession($user, (string) $user->email, (string) $attente['next'], (string) $attente['from']);
        }

        return $this->response->setBody(view('partials/login_2fa', [
            'error' => (string) session()->getFlashdata(self::FLASH_2FA_ERREUR),
        ]));
    }

    public function logout()
    {
        (new CompatSession())->destroy();

        return redirect()->to('/admin/connexion');
    }

    /**
     * N'accepte que des cibles locales (chemin absolu commencant par
     * un seul '/') pour eviter les redirections ouvertes.
     */
    private function safeNext(string $next): string
    {
        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//')) {
            return '';
        }

        return $next;
    }

    /**
     * Valide le code saisi contre la protection de l'usager.
     * Retourne le message d'erreur, ou null si le code est accepté.
     */
    private function verifierCode(UserTwoFactorModel $model, object $user, string $code): ?string
    {
        $idUser = (int) $user->id_user;
        try {
            $ligne = $model->pour($idUser);
            if ($ligne === null) {
                return 'Double authentification introuvable pour ce compte — reconnectez-vous.';
            }
            $verrou = $model->verrouRestant($ligne);
            if ($verrou > 0) {
                return 'Trop de tentatives échouées. Réessayez dans ' . (int) ceil($verrou / 60) . ' minute(s).';
            }

            // 1) Code TOTP (6 chiffres), 2) code de secours (usage unique)
            $code = $this->normaliserCode($code);
            if (! $model->verifierCode($ligne, $code) && ! $model->utiliserCodeSecours($idUser, $code)) {
                $model->echec($idUser);

                return 'Code incorrect. Réessayez.';
            }

            return null;
        } catch (RuntimeException $e) {
            log_message('error', '[2FA] usager ' . $idUser . ' : ' . $e->getMessage());

            return 'Double authentification indisponible pour le moment. Réessayez plus tard ou contactez l\'administrateur.';
        }
    }

    private function messageIndisponible(): string
    {
        return 'Double authentification indisponible (table webuser_2fa). Contactez l\'administrateur.';
    }

    /**
     * Vrai si l'erreur signifie seulement que la table webuser_2fa n'est
     * pas déployée (MySQL 1146, SQLite « no such table ») — cas où la
     * 2FA ne peut protéger personne, donc sans risque de contournement.
     */
    private function tableAbsente(\Throwable $e): bool
    {
        $msg = $e->getMessage();

        return $e->getCode() === 1146
            || str_contains($msg, "doesn't exist")
            || str_contains($msg, "n'existe pas")
            || str_contains($msg, 'no such table');
    }

    /** Codes TOTP et de secours : ni espaces ni tiret, en majuscules. */
    private function normaliserCode(string $code): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');
    }

    /** État d'attente 2FA de la session, s'il existe et n'a pas expiré. */
    private function attenteTwoFactor(): ?array
    {
        $attente = session()->get(self::ATTENTE_2FA);

        return is_array($attente) && (int) ($attente['expire'] ?? 0) >= time() ? $attente : null;
    }

    /**
     * Ouvre la session de l'usager dont le mot de passe (et le code 2FA
     * le cas échéant) est validé, puis retourne la redirection finale.
     */
    private function openSession(object $user, string $email, string $next, string $from)
    {
        $auth = new WebuserAuth();
        $auth->createSession($user);

        if ($auth->mustChangePassword($user)) {
            return redirect()->to(gv_url() . 'login/change?email=' . rawurlencode($email));
        }

        if ($from === '1') {
            $date = date('Y-m-d');

            return redirect()->to(gv_url("sanivan/routecam/{$date}?idchauffeur=0"));
        }

        return redirect()->to($next === '' ? '/admin' : $next);
    }

    private function loginForm(string $error = '', string $email = '', int $status = 200)
    {
        helper('gv');

        return $this->response->setStatusCode($status)->setBody(view('partials/login2', [
            'msgerror'    => $error,
            'msgreset'    => '',
            'error'       => $error,
            'reset'       => '',
            'email'       => $email,
            'activeDate'  => date('Y-m-d'),
            'next'        => $this->safeNext((string) $this->request->getGet('next')),
        ]));
    }
}
