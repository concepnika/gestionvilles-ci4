<?php

namespace App\Controllers;

use App\Libraries\CompatSession;
use App\Libraries\TabletteHtml;
use App\Libraries\TabletteService;

/**
 * Section « punch simple » des chauffeurs — version allégée de
 * TabletteSani. Enregistre les heures camionjour (depart/retour) et
 * les depotoirs (debut/fin/tonnage) sans la machinerie tablette.
 *
 * Routes (publiques comme les endpoints tablette) :
 *   GET  sanidepo                -> page login
 *   POST sanidepo/login          -> auth + page du jour
 *   POST sanidepo/saveCamion     -> UPDATE/INSERT camionjour HreDeb/HreFin
 *   POST sanidepo/saveDep        -> UPDATE info_depotoire debut/fin/Tonnage/Depotoire
 *   GET  sanidepo/getCam/<cam>   -> JSON : heures camionjour + deps du jour
 */
class SaniDepo extends BaseController
{
    private CompatSession $compatSession;
    private TabletteService $svc;
    private TabletteHtml $html;
    private array $data = [];

    public function __construct()
    {
        $this->compatSession = new CompatSession();
        $this->svc = new TabletteService();
        $this->html = new TabletteHtml();
        if (! $this->compatSession->has('site_lang')) {
            $this->compatSession->set('site_lang', 'fr');
        }
    }

    // ---------------------------------------------------------------
    private function out(string $body, int $code = 200)
    {
        return $this->response->setStatusCode($code)->setBody($body);
    }

    private function outJson($data)
    {
        return $this->response->setContentType('application/json')->setBody(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private function postGet(string $key, $default = null)
    {
        return $this->request->getPostGet($key) ?? $default;
    }

    private function esc($v)
    {
        return $this->db->escape($v);
    }

    private function isLogged(): bool
    {
        return (bool) $this->compatSession->get('sdp_login');
    }

    private function loginView(string $msgerror = '')
    {
        return $this->out(view('sanidepo/login', [
            'msgerror'   => $msgerror,
            'chauffeurs' => $this->html->getChauffeurs($this->data),
        ]));
    }

    // ---------------------------------------------------------------
    // Page 1 : login
    // ---------------------------------------------------------------
    public function index()
    {
        return $this->loginView();
    }

    public function logout()
    {
        $this->compatSession->remove('sdp_login');
        $this->compatSession->remove('sdp_idrh');
        $this->compatSession->remove('sdp_nom');
        return redirect()->to('/sanidepo');
    }

    public function login()
    {
        $code = (string) $this->postGet('code');
        $password = (string) $this->postGet('password');
        if ($code !== '' && $password !== '') {
            $result = $this->svc->validateChauffeur($code, $password);
            if (! empty($result)) {
                $this->compatSession->set('sdp_login', true);
                $this->compatSession->set('sdp_idrh', (int) $result->id);
                $this->compatSession->set('sdp_nom', $result->Prenom . ' ' . $result->Nom);
                return redirect()->to('/sanidepo/jour');
            }
        }
        return $this->loginView('Code usager ou mot de passe erronn&eacute;.');
    }

    // ---------------------------------------------------------------
    // Page 2 : camions + heures + depotoirs du jour
    // ---------------------------------------------------------------
    public function jour()
    {
        if (! $this->isLogged()) {
            return redirect()->to('/sanidepo');
        }
        $date = $this->postGet('dte', date('Y-m-d'));
        return $this->out(view('sanidepo/jour', [
            'nom'        => $this->compatSession->get('sdp_nom'),
            'ActiveDate' => $date,
            'camions'    => $this->html->getAllCamions('', $this->data),
        ]));
    }

    /**
     * JSON : camionjour (HreDeb/HreFin/id) + depotoirs du camion pour le jour.
     * Dep = info_depotoire jointe via info_villes -> cedules (meme camion,
     * incl. remplace_cam) avec la ville et le TypeDeProduit de la cedule.
     */
    public function getCam($camion = '')
    {
        if (! $this->isLogged()) {
            return $this->outJson(['error' => 'Session expiree']);
        }
        $cam = $this->esc($camion);
        $date = $this->esc($this->postGet('dte', date('Y-m-d')));

        $cj = $this->db->query(
            "SELECT id, HreDeb, HreFin FROM camionjour WHERE NOCAMION = $cam AND DateJour = $date LIMIT 1"
        )->getRow();

        $deps = $this->db->query(
            "SELECT d.id, d.debut, d.fin, d.Tonnage, d.Depotoire,
                    c.TypeDeProduit,
                    (SELECT ville.Nom FROM ville WHERE ville.id = iv.idville) AS NomVille
               FROM info_depotoire d
               INNER JOIN info_villes iv ON d.idinfoville = iv.id
               INNER JOIN cedules c ON iv.idcedule = c.ID
              WHERE c.DateJour = $date AND (c.NOCAMION = $cam OR c.remplace_cam = $cam)
              ORDER BY iv.HreDeb, d.id"
        )->getResult();

        // MAT en attente : dernier suivi idstatut=2 non ferme (dateend NULL).
        // TypeDechet = TypeDeProduit (varchar) copie a l'insertion setAvecMat.
        $mat = $this->db->query(
            "SELECT id, datestart, TypeDechet FROM suiviscamion
              WHERE nocamion = $cam AND idstatut = 2 AND dateend IS NULL
              ORDER BY datestart DESC LIMIT 1"
        )->getRow();

        return $this->outJson(['camionjour' => $cj, 'deps' => $deps, 'mat' => $mat]);
    }

    /** JSON : liste des noms de depotoire pour le dropdown. */
    public function depotoires()
    {
        if (! $this->isLogged()) {
            return $this->outJson([]);
        }
        $rows = $this->db->query('SELECT nom FROM depotoire ORDER BY nom')->getResult();
        return $this->outJson(array_map(static fn ($r) => $r->nom, $rows));
    }

    // ---------------------------------------------------------------
    // Sauvegarde : camionjour HreDeb/HreFin
    // ---------------------------------------------------------------
    public function saveCamion()
    {
        if (! $this->isLogged()) {
            return $this->outJson(['error' => 'Session expiree']);
        }
        $camion = $this->esc($this->postGet('camion'));
        $date   = $this->esc($this->postGet('dte', date('Y-m-d')));
        $hreDeb = $this->esc($this->postGet('HreDeb'));
        $hreFin = $this->esc($this->postGet('HreFin'));

        $row = $this->db->query(
            "SELECT id FROM camionjour WHERE NOCAMION = $camion AND DateJour = $date LIMIT 1"
        )->getRow();
        if ($row) {
            $this->db->query("UPDATE camionjour SET HreDeb = $hreDeb, HreFin = $hreFin WHERE id = {$row->id}");
            $id = $row->id;
        } else {
            $this->db->query("INSERT INTO camionjour (NOCAMION, DateJour, HreDeb, HreFin, idchauffeur)
                VALUES ($camion, $date, $hreDeb, $hreFin, " . (int) $this->compatSession->get('sdp_idrh') . ")");
            $id = $this->db->insertID();
        }
        return $this->outJson(['ok' => true, 'id' => $id]);
    }

    // ---------------------------------------------------------------
    // Sauvegarde : info_depotoire debut/fin/Tonnage/Depotoire
    // ---------------------------------------------------------------
    public function saveDep()
    {
        if (! $this->isLogged()) {
            return $this->outJson(['error' => 'Session expiree']);
        }
        $id       = (int) $this->postGet('id');
        $debut    = $this->esc($this->postGet('debut'));
        $fin      = $this->esc($this->postGet('fin'));
        $tonnage  = str_replace(',', '.', $this->esc($this->postGet('tonnage')));
        $depotoire = $this->esc($this->postGet('depotoire'));

        if ($id <= 0) {
            return $this->outJson(['error' => 'id invalide']);
        }
        $this->db->query("UPDATE info_depotoire
            SET debut = $debut, fin = $fin, Tonnage = $tonnage, Depotoire = $depotoire
            WHERE id = $id");
        return $this->outJson(['ok' => true]);
    }

    // ---------------------------------------------------------------
    // Domper le MAT : photo billet + PDF ticket + info_depotoire
    // + fermeture du suivi suiviscamion (dateend = aujourd'hui)
    // ---------------------------------------------------------------
    public function saveDump()
    {
        if (! $this->isLogged()) {
            return $this->outJson(['error' => 'Session expiree']);
        }
        $camion    = (string) $this->postGet('camion');
        $idsuivi   = (int) $this->postGet('idsuivi');
        $depotoire = $this->esc($this->postGet('depotoire'));
        $tonnage   = str_replace(',', '.', $this->esc($this->postGet('tonnage')));
        $dte       = date('Y-m-d');

        // Le MAT vient de la derniere journee de ramassage (datestart du suivi)
        $suivi = $this->db->query(
            "SELECT id, datestart, TypeDechet FROM suiviscamion
              WHERE id = $idsuivi AND idstatut = 2 AND dateend IS NULL LIMIT 1"
        )->getRow();
        if ($camion === '' || ! $suivi) {
            return $this->outJson(['error' => 'Suivi MAT introuvable']);
        }

        // --- Photo du billet -> dossier upload comme la tablette ---
        $base = rtrim((string) env('sanivan.uploadDir', ''), '/');
        if ($base === '') {
            $base = rtrim((string) env('legacy.webroot', ''), '/\\') . '/upload/sanivan';
        }
        $sub = $camion . '/' . $dte . '/mat';
        $dir = $base . '/' . $sub;
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $imgFile = $this->request->getFile('photo');
        $imgPath = null;
        if ($imgFile !== null && $imgFile->isValid() && ! $imgFile->hasMoved()) {
            $ext = strtolower($imgFile->getExtension() ?: 'jpg');
            $imgName = 'billet_' . date('YmdHis') . '.' . $ext;
            $imgFile->move($dir, $imgName);
            $imgPath = $dir . '/' . $imgName;
        }

        // --- PDF ticket (FPDF) : infos depot + photo ---
        // Nom : JJ-MOIS-AAAA - DEPOTOIRE - M - tonnage.pdf (meme nomenclature que les tickets de ramassage)
        $moisFr = ['01'=>'JANVIER','02'=>'FÉVRIER','03'=>'MARS','04'=>'AVRIL','05'=>'MAI','06'=>'JUIN','07'=>'JUILLET','08'=>'AOÛT','09'=>'SEPTEMBRE','10'=>'OCTOBRE','11'=>'NOVEMBRE','12'=>'DÉCEMBRE'];
        $depSafe = preg_replace('~[^a-zA-Z0-9\x{00C0}-\x{00D6}\x{00D8}-\x{00F6}\x{00F8}-\x{00FF} \-]~u', '', trim((string) $this->postGet('depotoire')));
        if ($depSafe === '') {
            $depSafe = $camion;
        }
        $tonnagePart = $tonnage;
        if (str_contains($tonnagePart, '.')) {
            $tonnagePart = rtrim(rtrim($tonnagePart, '0'), '.');
        }
        if ($tonnagePart === '') {
            $tonnagePart = '0';
        }
        $matiereCode = (string) $suivi->TypeDechet !== '' ? mb_strtoupper(mb_substr((string) $suivi->TypeDechet, 0, 1, 'UTF-8'), 'UTF-8') : '';
        $pdfName = date('d') . '-' . $moisFr[date('m')] . '-' . date('Y')
            . ' - ' . $depSafe
            . ($matiereCode !== '' ? ' - ' . $matiereCode : '')
            . ' - ' . $tonnagePart . '.pdf';
        $pdfName = preg_replace('~[\\/:*?"<>|]~', '_', (string) $pdfName);
        $pdfPath = $dir . '/' . $pdfName;
        require_once APPPATH . 'Libraries/Pdf/fpdf.php';
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'BILLET DEPOTOIRE', 0, 1, 'C');
        $pdf->SetFont('Arial', '', 12);
        $pdf->Ln(4);
        $pdf->Cell(60, 8, 'Camion :');  $pdf->Cell(0, 8, $camion, 0, 1);
        $pdf->Cell(60, 8, 'Date :');    $pdf->Cell(0, 8, $dte, 0, 1);
        $pdf->Cell(60, 8, 'Matiere :'); $pdf->Cell(0, 8, (string) $suivi->TypeDechet, 0, 1);
        $pdf->Cell(60, 8, 'Depotoir :'); $pdf->Cell(0, 8, (string) $this->postGet('depotoire'), 0, 1);
        $pdf->Cell(60, 8, 'Tonnage :'); $pdf->Cell(0, 8, (string) $this->postGet('tonnage'), 0, 1);
        if ($imgPath !== null && is_file($imgPath)) {
            $pdf->Ln(6);
            $type = in_array(pathinfo($imgPath, PATHINFO_EXTENSION), ['png']) ? 'PNG' : 'JPG';
            try {
                $pdf->Image($imgPath, 15, $pdf->GetY(), 180, 0, $type);
            } catch (\Throwable $e) {
                $pdf->Cell(0, 8, '(photo non inseree: ' . $e->getMessage() . ')', 0, 1);
            }
        }
        $pdf->Output('F', $pdfPath);
        $ticketUrl = '/upload/sanivan/' . $sub . '/' . $pdfName;

        // --- info_depotoire : rattache au dernier ramassage du camion ---
        // (derniere info_ville du camion au jour du debut du MAT, sinon la plus recente)
        $cam = $this->esc($camion);
        $dteStart = $this->esc(substr((string) $suivi->datestart, 0, 10));
        $iv = $this->db->query(
            "SELECT iv.id FROM info_villes iv
               INNER JOIN cedules c ON iv.idcedule = c.ID
              WHERE c.DateJour = $dteStart AND (c.NOCAMION = $cam OR c.remplace_cam = $cam)
              ORDER BY iv.HreDeb DESC, iv.id DESC LIMIT 1"
        )->getRow()
        ?? $this->db->query(
            "SELECT iv.id FROM info_villes iv
               INNER JOIN cedules c ON iv.idcedule = c.ID
              WHERE c.NOCAMION = $cam OR c.remplace_cam = $cam
              ORDER BY c.DateJour DESC, iv.id DESC LIMIT 1"
        )->getRow();
        $idinfoville = $iv->id ?? 0;

        $ticket = $this->esc($ticketUrl);
        $this->db->query(
            "INSERT INTO info_depotoire (idinfoville, Depotoire, Tonnage, Ticket, fin, IsAvecMat)
             VALUES ($idinfoville, $depotoire, $tonnage, $ticket, " . $this->esc(date('H:i')) . ", b'0')"
        );
        $iddep = $this->db->insertID();

        // --- pdf_tickets : meme trace que upload_pdf_ticket ---
        $this->db->query(
            "INSERT INTO pdf_tickets (nocamion, id_chauffeur, pdf_filename, pdf_path, file_size)
             VALUES ($cam, " . (int) $this->compatSession->get('sdp_idrh') . ",
                     " . $this->esc($pdfName) . ", " . $this->esc('upload/sanivan/' . $sub . '/' . $pdfName) . ",
                     " . (int) (is_file($pdfPath) ? filesize($pdfPath) : 0) . ")"
        );

        // --- Fermer le suivi MAT ---
        $this->db->query("UPDATE suiviscamion SET dateend = " . $this->esc($dte . ' ' . date('H:i:s')) . " WHERE id = {$suivi->id}");

        return $this->outJson(['ok' => true, 'iddep' => $iddep, 'ticket' => $ticketUrl]);
    }
}
