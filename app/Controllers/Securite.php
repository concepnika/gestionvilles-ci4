<?php

namespace App\Controllers;

use App\Libraries\Totp;
use App\Libraries\WebuserAuth;
use App\Models\UserTwoFactorModel;
use RuntimeException;

/**
 * Sécurité du compte : double authentification (2FA TOTP) de l'usager
 * connecté — activation (code QR + validation d'un premier code),
 * désactivation et régénération des codes de secours.
 *
 * Portage de Securite::deuxFacteurs d'activites_centre50. La page est
 * réservée à l'usager connecté (filtre compatauth sur admin/*).
 */
class Securite extends BaseController
{
    /** Clé de session du secret en cours d'activation (non encore validé). */
    private const SECRET_EN_COURS = 'secret_2fa_en_cours';
    private const FLASH_ERREUR    = '2fa_erreur';
    private const FLASH_SUCCES    = '2fa_succes';
    private const FLASH_CODES    = '2fa_codes';

    /** Libellé affiché dans l'application d'authentification. */
    private const EMETTEUR = 'Gestion des villes';

    public function deuxFacteurs()
    {
        $model = new UserTwoFactorModel();
        $user  = $this->usagerCourant();
        if ($user === null) {
            return redirect()->to('/login');
        }
        $idUser = (int) $user->id_user;

        if ($this->request->is('post')) {
            $this->traiter($model, $idUser);

            return redirect()->to(gv_url() . 'admin/securite');
        }

        try {
            $actif = $model->estActif($idUser);
        } catch (\Throwable $e) {
            // Table non déployée ou illisible : page explicite, pas de 500.
            log_message('error', '[2FA] ' . $e->getMessage());

            return $this->response->setBody(view('admin/securite_2fa', [
                'privilege'    => $this->session->userdata('privilege'),
                'actif'        => false,
                'secret'       => '',
                'uriQr'        => null,
                'nom'          => trim(($user->prenom ?? '') . ' ' . ($user->nom ?? '')),
                'erreur'       => 'Double authentification non configurée sur ce serveur (table webuser_2fa absente). Contactez l\'administrateur.',
                'succes'       => '',
                'codesSecours' => [],
            ]));
        }

        $secret       = null;
        $uriQr        = null;
        if (! $actif) {
            // Le secret provisoire vit en session jusqu'à la validation
            // d'un premier code : rien n'est écrit en base avant.
            $secret = (string) $this->session->userdata(self::SECRET_EN_COURS);
            if ($secret === '') {
                $secret = Totp::genererSecret();
                $this->session->set_userdata(self::SECRET_EN_COURS, $secret);
            }
            $uriQr = Totp::uri($secret, (string) $user->email, self::EMETTEUR);
        }

        return $this->response->setBody(view('admin/securite_2fa', [
            'privilege'   => $this->session->userdata('privilege'),
            'actif'       => $actif,
            'secret'      => $secret,
            'uriQr'       => $uriQr,
            'nom'         => trim(($user->prenom ?? '') . ' ' . ($user->nom ?? '')),
            'erreur'      => (string) $this->session->flashdata(self::FLASH_ERREUR),
            'succes'      => (string) $this->session->flashdata(self::FLASH_SUCCES),
            'codesSecours' => $this->session->flashdata(self::FLASH_CODES) ?? [],
        ]));
    }

    /** Applique l'action demandée et prépare les messages flash. */
    private function traiter(UserTwoFactorModel $model, int $idUser): void
    {
        $action = (string) $this->request->getPost('action');
        $code   = $this->normaliserCode((string) $this->request->getPost('code'));

        try {
            $ligne = $model->pour($idUser);
            if ($action === 'activer' && $ligne === null) {
                $this->activer($model, $idUser, $code);

                return;
            }
            if ($ligne === null) {
                return;
            }
            $verrou = $model->verrouRestant($ligne);
            if ($verrou > 0) {
                $this->session->set_flashdata(self::FLASH_ERREUR, 'Trop de tentatives échouées. Réessayez dans ' . (int) ceil($verrou / 60) . ' minute(s).');

                return;
            }
            if (! $this->codeValide($model, $ligne, $code)) {
                $model->echec($idUser);
                $this->session->set_flashdata(self::FLASH_ERREUR, 'Code incorrect.');

                return;
            }
            if ($action === 'desactiver') {
                $model->desactiver($idUser);
                $this->session->set_flashdata(self::FLASH_SUCCES, 'Double authentification désactivée.');
            } elseif ($action === 'codes') {
                $codes = $model->remplacerCodesSecours($idUser);
                $this->session->set_flashdata(self::FLASH_SUCCES, 'Nouveaux codes de secours générés.');
                $this->session->set_flashdata(self::FLASH_CODES, $codes);
            }
        } catch (RuntimeException $e) {
            log_message('error', '[2FA] usager ' . $idUser . ' : ' . $e->getMessage());
            $this->session->set_flashdata(self::FLASH_ERREUR, $e->getMessage());
        } catch (\Throwable $e) {
            // Table non déployée ou erreur BD : refus explicite, pas de 500.
            log_message('error', '[2FA] usager ' . $idUser . ' : ' . $e->getMessage());
            $this->session->set_flashdata(self::FLASH_ERREUR, 'Double authentification non configurée sur ce serveur (table webuser_2fa absente). Contactez l\'administrateur.');
        }
    }

    /** Active la protection avec le secret provisoire de la session. */
    private function activer(UserTwoFactorModel $model, int $idUser, string $code): void
    {
        $secret = (string) $this->session->userdata(self::SECRET_EN_COURS);
        if ($secret === '' || ! Totp::verifier($secret, $code)) {
            $this->session->set_flashdata(
                self::FLASH_ERREUR,
                'Code incorrect — vérifiez que l\'application affiche le même secret et que l\'heure de votre téléphone est exacte.'
            );

            return;
        }

        $codes = Totp::genererCodesSecours();
        $model->activer($idUser, $model->chiffrer($secret), $codes, $code);
        $this->session->unset_userdata(self::SECRET_EN_COURS);
        $this->session->set_flashdata(self::FLASH_SUCCES, 'Double authentification activée.');
        $this->session->set_flashdata(self::FLASH_CODES, $codes);
    }

    /**
     * Vérifie un code (TOTP avec anti-rejeu, ou code de secours
     * consommé) pour une action sur la protection active.
     */
    private function codeValide(UserTwoFactorModel $model, array $ligne, string $code): bool
    {
        return $model->verifierCode($ligne, $code)
            || $model->utiliserCodeSecours((int) $ligne['id_user'], $code);
    }

    /** Codes TOTP et de secours : ni espaces ni tiret, en majuscules. */
    private function normaliserCode(string $code): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');
    }

    /** Usager connecté : identifiant de session, sinon recherche par courriel. */
    private function usagerCourant(): ?object
    {
        $auth    = new WebuserAuth();
        $idUser  = (int) $this->session->userdata('user_id');
        $email   = trim((string) $this->session->userdata('email'));

        return ($idUser > 0 ? $auth->find($idUser) : null)
            ?? ($email !== '' ? $auth->findByEmail($email) : null);
    }
}
