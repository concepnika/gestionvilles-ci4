<?php

namespace App\Controllers;

use App\Models\TransboModel;
use CodeIgniter\HTTP\ResponseInterface;

class Transbo extends BaseController
{
    public function index(?string $date = null): ResponseInterface|string
    {
        $date ??= date('Y-m-d');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response->setBody(view('rolloff/transbo', (new TransboModel())->getDashboardData($date) + [
            'privilege' => $this->session->userdata('privilege'),
        ]));
    }

    public function create(): ResponseInterface
    {
        $typeKey = (string) $this->request->getPost('type');
        if (! (new TransboModel())->createTransfer($typeKey)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Type de déchet invalide.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function getLines(int $id): ResponseInterface
    {
        $model = new TransboModel();
        if ($model->getTransfer($id) === null) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Transbordement introuvable.']);
        }

        return $this->response->setJSON([
            'ok' => true,
            'transfer' => $model->getTransfer($id),
        ] + $model->getTransferLines($id));
    }

    public function setBox(int $id): ResponseInterface
    {
        $box = trim((string) $this->request->getPost('box'));
        if (! (new TransboModel())->setDedicatedBox($id, $box)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Transbordement ou contenant invalide.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function setType(int $id): ResponseInterface
    {
        $type = (string) $this->request->getPost('type');
        if (! (new TransboModel())->updateWasteType($id, $type)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Type de déchet invalide.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function addTruck(): ResponseInterface
    {
        $truckNo = trim((string) $this->request->getPost('truck'));
        if ($truckNo === '' || ! (new TransboModel())->addTruck($truckNo)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Camion invalide.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function camVilles(string $camion): ResponseInterface
    {
        return $this->response->setJSON(['ok' => true] + (new TransboModel())->getCamRamassage($camion));
    }

    public function deletePendingTruck(int $lineId): ResponseInterface
    {
        if (! (new TransboModel())->deletePendingTruck($lineId)) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Camion en attente introuvable.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function addLine(): ResponseInterface
    {
        $transferId = (int) $this->request->getPost('transfer');
        $box = trim((string) $this->request->getPost('box'));
        $commandId = (int) $this->request->getPost('command');
        $model = new TransboModel();
        $weight = $this->parseNumber($this->request->getPost('weight'));
        $amount = $this->parseNumber($this->request->getPost('amount'));
        if ($transferId <= 0 || $box === '' || $weight === null || $amount === null) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Vérifiez le contenant, le poids et le montant.']);
        }
        $villesPoids = [];
        $villesJson = json_decode((string) $this->request->getPost('villes'), true);
        if (is_array($villesJson)) {
            foreach ($villesJson as $vp) {
                $ville = trim((string) ($vp['ville'] ?? ''));
                $poids = $this->parseNumber($vp['poids'] ?? '');
                if ($ville !== '' && ($vp['poids'] === null || $poids === null || $poids >= 0)) {
                    $villesPoids[] = ['ville' => $ville, 'poids' => $poids];
                }
            }
        }
        if (! $model->addLine($transferId, $box, $commandId, $weight, $amount, $villesPoids)) {
            return $this->response->setStatusCode(409)->setJSON(['ok' => false, 'error' => 'Le transfert ou le contenant n’est plus disponible.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function updateAmount(int $lineId): ResponseInterface
    {
        $amount = $this->parseNumber($this->request->getPost('amount'));
        if ($amount === null || ! (new TransboModel())->updateAmount($lineId, $amount)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Montant invalide ou ligne introuvable.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function updateWeight(int $lineId): ResponseInterface
    {
        $weight = $this->parseNumber($this->request->getPost('weight'));
        if ($weight === null || ! (new TransboModel())->updateWeight($lineId, $weight)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Poids invalide ou ligne introuvable.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function deleteLine(int $lineId): ResponseInterface
    {
        if (! (new TransboModel())->deleteLine($lineId)) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Ligne de transfert introuvable.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function deleteTransfer(int $id): ResponseInterface
    {
        if (! (new TransboModel())->deleteTransfer($id)) {
            return $this->response->setStatusCode(409)->setJSON(['ok' => false, 'error' => 'Retirez d’abord les lignes du transfert.']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    private function parseNumber(mixed $value): ?float
    {
        $number = str_replace([' ', ','], ['', '.'], trim((string) $value));
        return $number !== '' && is_numeric($number) ? (float) $number : null;
    }
}
