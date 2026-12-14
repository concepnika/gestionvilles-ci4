<?php

namespace App\Controllers;

use App\Libraries\SamsaraClient;
use App\Models\SuivisModel;

/**
 * Port Legacy -> CI4 de Co_samsara_ifta : rapport IFTA (kilométrage
 * Ontario/Québec par camion via l'API Samsara).
 *
 * index + getData portés nativement (SamsaraClient::getKmByCamion —
 * port de SamsaraLib). exportExcel porté nativement sur
 * PhpSpreadsheet (PHPExcel est incompatible PHP 8, la route
 * plantait en 500 côté Legacy sous PHP >= 8).
 */
class SamsaraIfta extends BaseController
{
    public function index()
    {
        $data = [];
        $data['iftaYear'] = date('Y');
        $data['iftaMonth'] = (int) date('n');
        $data['privilege'] = $this->session->userdata('privilege');
        // Legacy : $this->config->item('apiKey', 'samsara')
        $data['isConfigured'] = ! empty(env('samsara.apiKey'));
        echo view('samsara/ontario_km', $data);
    }

    public function getData()
    {
        $year  = (int) ($this->input->post_get('year') ?: date('Y'));
        $month = (int) ($this->input->post_get('month') ?: date('n'));
        $jurisdiction = $this->input->post_get('jurisdiction') ?: 'ON';

        $startDate = date('Y-m-01', mktime(0, 0, 0, $month, 1, $year));
        $endDate   = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));

        if (empty(env('samsara.apiKey'))) {
            echo json_encode(array('error' => 'Token API Samsara non configuré.'));
            return;
        }

        $samsaralib = new SamsaraClient();
        $rows = $samsaralib->getKmByCamion($startDate, $endDate, $jurisdiction);
        if (isset($rows['error'])) {
            echo json_encode(array('error' => $rows['error']));
            return;
        }

        $totalKm = 0;
        $taxableKm = 0;
        foreach ($rows as $r) {
            $totalKm += $r->totalKm;
            $taxableKm += $r->taxableKm;
        }

        $monthNames = array(
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
        );

        $summary = (object) array(
            'totalKm' => $totalKm,
            'taxableKm' => $taxableKm,
            'vehicleCount' => count($rows),
        );

        echo json_encode(array(
            'rows' => $rows,
            'summary' => $summary,
            'period' => $monthNames[$month] . ' ' . $year,
        ));
    }

    /**
     * Heures de travail des chauffeurs et aides (table sanivan_rh)
     * pour une plage de dates. Une ligne par employé : la ligne du
     * chauffeur (TypeRh=0) suivie de ses aides (TypeRh=1), groupées
     * par cédule. nbHres = |fin - début| (+ extras pour le chauffeur),
     * arrondi au quart d'heure comme SanivanCalculator.
     */
    public function getHeures()
    {
        $dateDeb = $this->input->post_get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->post_get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo json_encode(array('error' => 'Dates invalides.'));
            return;
        }

        echo json_encode(array('rows' => $this->getHeuresRows($dateDeb, $dateFin)));
    }

    /**
     * Mise à jour des heures début/fin d'une ligne sanivan_rh.
     * Retourne le nb d'heures travaillées recalculé.
     */
    public function saveHeure()
    {
        $id     = (int) $this->input->post_get('id');
        $hreDeb = trim((string) $this->input->post_get('HreDeb'));
        $hreFin = trim((string) $this->input->post_get('HreFin'));
        $re     = '/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

        if ($id <= 0 || ! preg_match($re, $hreDeb) || ! preg_match($re, $hreFin)) {
            echo json_encode(array('error' => 'Paramètres invalides.'));
            return;
        }

        $this->db->query(
            'UPDATE sanivan_rh SET HreDeb = ?, HreFin = ? WHERE id = ?',
            array($hreDeb, $hreFin, $id)
        );

        $row = $this->db->query(
            'SELECT TypeRh, HreDeb, HreFin, HreDeb_extra, HreFin_extra FROM sanivan_rh WHERE id = ?',
            array($id)
        )->getRow();

        echo json_encode(array(
            'ok'     => true,
            'nbHres' => $row !== null ? $this->calcHresTrav($row) : 0,
        ));
    }

    /**
     * Heures de travail des chauffeurs roll-off (table suivis de la base
     * rdfroutes distante) pour une plage de dates. Une ligne par
     * chauffeur/jour; nb hres = GetHresWork (fin - début - dîner -
     * souper), même calcul que le rapport roll-off (getChauffeursDay).
     */
    public function getHeuresRo()
    {
        $dateDeb = $this->input->post_get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->post_get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo json_encode(array('error' => 'Dates invalides.'));
            return;
        }

        try {
            $model = new SuivisModel();
            echo json_encode(array('rows' => $model->getHeuresRows($dateDeb, $dateFin)));
        } catch (\Throwable $e) {
            echo json_encode(array('error' => $e->getMessage()));
        }
    }

    /**
     * Mise à jour des heures début/fin d'une ligne suivis.
     * Retourne le nb d'heures travaillées recalculé.
     */
    public function saveHeureRo()
    {
        $id     = (int) $this->input->post_get('id');
        $hreDeb = trim((string) $this->input->post_get('HreDeb'));
        $hreFin = trim((string) $this->input->post_get('HreFin'));
        $re     = '/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

        if ($id <= 0 || ! preg_match($re, $hreDeb) || ! preg_match($re, $hreFin)) {
            echo json_encode(array('error' => 'Paramètres invalides.'));
            return;
        }

        try {
            $model = new SuivisModel();
            $model->saveHeure($id, $hreDeb, $hreFin);
            echo json_encode(array(
                'ok'     => true,
                'nbHres' => $model->getNbHres($id),
            ));
        } catch (\Throwable $e) {
            echo json_encode(array('error' => $e->getMessage()));
        }
    }

    /**
     * Export Excel du chiffrier des heures roll-off (plage dateDeb..dateFin).
     */
    public function exportHeuresRoExcel()
    {
        $dateDeb = $this->input->get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo 'Dates invalides.';
            return;
        }

        $rows = (new SuivisModel())->getHeuresRows($dateDeb, $dateFin);

        $xls = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $xls->getActiveSheet();
        $sheet->setTitle('Heures roll-off');

        // Titre
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', 'Heures de travail chauffeurs roll-off — du ' . $dateDeb . ' au ' . $dateFin);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0B3B70');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(28);

        // En-têtes
        $headers = array('Date', 'Nom', 'Camion', 'Hre début', 'Hre fin', 'Dîner', 'Souper', 'Nb hres travaillées');
        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col . '2', $h);
            $sheet->getStyle($col . '2')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle($col . '2')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0B3B70');
            $sheet->getStyle($col . '2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $col++;
        }

        $moisAb = array('janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');
        $joursAb = array('dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.');

        $numRow = 3;
        $curEmp = null;
        $empNom = '';
        $eTotal = 0.0;
        $gTotal = 0.0;

        $writeEmpTotal = function () use (&$numRow, &$eTotal, &$empNom, $sheet) {
            $sheet->mergeCells('A' . $numRow . ':G' . $numRow);
            $sheet->setCellValue('A' . $numRow, 'Total ' . $empNom);
            $sheet->setCellValue('H' . $numRow, $eTotal);
            $sheet->getStyle('A' . $numRow . ':H' . $numRow)->getFont()->setBold(true);
            $sheet->getStyle('A' . $numRow . ':H' . $numRow)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FFE39A');
            $sheet->getStyle('H' . $numRow)->getNumberFormat()->setFormatCode('0.00');
            $numRow++;
            $eTotal = 0.0;
        };

        foreach ($rows as $r) {
            if ($curEmp !== $r->idrh) {
                if ($curEmp !== null) {
                    $writeEmpTotal();
                }
                $curEmp = $r->idrh;
                $empNom = $r->nom !== '' ? $r->nom : '(sans nom)';
                $sheet->mergeCells('A' . $numRow . ':H' . $numRow);
                $sheet->setCellValue('A' . $numRow, $empNom);
                $sheet->getStyle('A' . $numRow)->getFont()->setBold(true);
                $sheet->getStyle('A' . $numRow)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
                $numRow++;
            }

            $dj = strtotime($r->DateJour);
            $dateLabel = $joursAb[(int) date('w', $dj)] . ' ' . date('j', $dj) . ' ' . $moisAb[(int) date('n', $dj) - 1];
            $diner = ($this->fmtHre($r->dinerdeb) !== '' || $this->fmtHre($r->dinerfin) !== '')
                ? $this->fmtHre($r->dinerdeb) . ' – ' . $this->fmtHre($r->dinerfin) : '';
            $souper = ($this->fmtHre($r->souperdeb) !== '' || $this->fmtHre($r->souperfin) !== '')
                ? $this->fmtHre($r->souperdeb) . ' – ' . $this->fmtHre($r->souperfin) : '';

            $sheet->setCellValue('A' . $numRow, $dateLabel);
            $sheet->setCellValue('B' . $numRow, $r->nom !== '' ? $r->nom : '—');
            $sheet->setCellValue('C' . $numRow, $r->NOCAMION);
            $sheet->setCellValue('D' . $numRow, $this->fmtHre($r->StartTime));
            $sheet->setCellValue('E' . $numRow, $this->fmtHre($r->EndTime));
            $sheet->setCellValue('F' . $numRow, $diner);
            $sheet->setCellValue('G' . $numRow, $souper);
            $sheet->setCellValue('H' . $numRow, $r->nbHres);
            $sheet->getStyle('C' . $numRow . ':G' . $numRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('H' . $numRow)->getNumberFormat()->setFormatCode('0.00');
            $eTotal += $r->nbHres;
            $gTotal += $r->nbHres;
            $numRow++;
        }
        if ($curEmp !== null) {
            $writeEmpTotal();
        }

        // Total général
        $sheet->mergeCells('A' . $numRow . ':G' . $numRow);
        $sheet->setCellValue('A' . $numRow, 'TOTAL GÉNÉRAL (' . count($rows) . ' lignes)');
        $sheet->setCellValue('H' . $numRow, $gTotal);
        $sheet->getStyle('A' . $numRow . ':H' . $numRow)->getFont()->setBold(true)->getColor()->setRGB('8B0000');
        $sheet->getStyle('A' . $numRow . ':H' . $numRow)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
        $sheet->getStyle('H' . $numRow)->getNumberFormat()->setFormatCode('0.00');

        foreach (range('A', 'H') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        $filename = 'heures_rolloff_' . $dateDeb . '_' . $dateFin . '.xlsx';

        $this->response
            ->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment;filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0');

        $objWriter = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($xls);
        $objWriter->save('php://output');
    }

    /**
     * Export PDF du chiffrier des heures roll-off (plage dateDeb..dateFin).
     */
    public function exportHeuresRoPdf()
    {
        $dateDeb = $this->input->get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo 'Dates invalides.';
            return;
        }

        $rows = (new SuivisModel())->getHeuresRows($dateDeb, $dateFin);

        require_once APPPATH . 'Libraries/Pdf/fpdf.php';

        $pdf = new \FPDF('P', 'mm', 'Letter');
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AddPage();

        $pdf->SetFont('Arial', 'B', 16);
        $pdf->SetXY(10, 10);
        $pdf->Cell(65, 8, utf8_decode('Heures de travail roll-off'), 0, 0, 'L');
        $logoPath = rtrim((string) env('legacy.webroot', ROOTPATH . 'appfiles'), '/\\') . '/assets/img/logo.jpg';
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 85, 7, 45);
        }
        $pdf->SetXY(140, 10);
        $pdf->Cell(66, 8, date('Y-m-d H:i'), 0, 1, 'R');
        $pdf->SetFont('Arial', '', 11);
        $pdf->SetXY(10, 20);
        $pdf->Cell(0, 6, utf8_decode('Du ' . $dateDeb . ' au ' . $dateFin), 0, 1, 'L');
        $pdf->SetDrawColor(0, 0, 139);
        $pdf->SetLineWidth(0.8);
        $pdf->Line(10, 28, 206, 28);
        $pdf->Ln(4);

        $moisAb = array('janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');
        $joursAb = array('dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.');
        $w = array(24, 52, 16, 17, 17, 25, 25, 20); // Date, Nom, Camion, Début, Fin, Dîner, Souper, Nb hres

        // En-tête du tableau
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(11, 59, 112);
        $pdf->SetTextColor(255);
        $header = array('Date', 'Nom', 'Camion', utf8_decode('Début'), 'Fin', utf8_decode('Dîner'), 'Souper', 'Nb hres');
        foreach ($header as $i => $h) {
            $pdf->Cell($w[$i], 7, $h, 1, 0, 'C', true);
        }
        $pdf->Ln();
        $pdf->SetTextColor(0);

        $curEmp = null;
        $empNom = '';
        $eTotal = 0.0;
        $gTotal = 0.0;

        $writeEmpTotal = function () use ($pdf, &$eTotal, &$empNom, $w) {
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->SetFillColor(255, 227, 154);
            $pdf->Cell(array_sum(array_slice($w, 0, 7)), 6, utf8_decode('Total ' . $empNom), 1, 0, 'R', true);
            $pdf->Cell($w[7], 6, number_format($eTotal, 2, '.', ''), 1, 0, 'C', true);
            $pdf->Ln();
            $eTotal = 0.0;
        };

        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        foreach ($rows as $r) {
            if ($curEmp !== $r->idrh) {
                if ($curEmp !== null) {
                    $writeEmpTotal();
                    $pdf->SetFont('Arial', '', 9);
                    $fill = false;
                }
                $curEmp = $r->idrh;
                $empNom = $r->nom !== '' ? $r->nom : '(sans nom)';
                $pdf->SetFont('Arial', 'B', 9);
                $pdf->SetFillColor(217, 217, 217);
                $pdf->Cell(array_sum($w), 6, utf8_decode($empNom), 1, 1, 'L', true);
                $pdf->SetFont('Arial', '', 9);
                $pdf->SetFillColor(235, 242, 250);
            }

            $dj = strtotime($r->DateJour);
            $dateLabel = $joursAb[(int) date('w', $dj)] . ' ' . date('j', $dj) . ' ' . $moisAb[(int) date('n', $dj) - 1];
            $diner = ($this->fmtHre($r->dinerdeb) !== '' || $this->fmtHre($r->dinerfin) !== '')
                ? $this->fmtHre($r->dinerdeb) . '-' . $this->fmtHre($r->dinerfin) : '';
            $souper = ($this->fmtHre($r->souperdeb) !== '' || $this->fmtHre($r->souperfin) !== '')
                ? $this->fmtHre($r->souperdeb) . '-' . $this->fmtHre($r->souperfin) : '';

            $pdf->Cell($w[0], 5.5, utf8_decode($dateLabel), 1, 0, 'C', $fill);
            $pdf->Cell($w[1], 5.5, utf8_decode($r->nom !== '' ? $r->nom : '—'), 1, 0, 'L', $fill);
            $pdf->Cell($w[2], 5.5, $r->NOCAMION, 1, 0, 'C', $fill);
            $pdf->Cell($w[3], 5.5, $this->fmtHre($r->StartTime), 1, 0, 'C', $fill);
            $pdf->Cell($w[4], 5.5, $this->fmtHre($r->EndTime), 1, 0, 'C', $fill);
            $pdf->Cell($w[5], 5.5, utf8_decode($diner), 1, 0, 'C', $fill);
            $pdf->Cell($w[6], 5.5, utf8_decode($souper), 1, 0, 'C', $fill);
            $pdf->Cell($w[7], 5.5, number_format($r->nbHres, 2, '.', ''), 1, 0, 'C', $fill);
            $pdf->Ln();
            $fill = !$fill;
            $eTotal += $r->nbHres;
            $gTotal += $r->nbHres;
        }
        if ($curEmp !== null) {
            $writeEmpTotal();
        }

        // Total général
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetFillColor(248, 215, 218);
        $pdf->SetTextColor(139, 0, 0);
        $pdf->Cell(array_sum(array_slice($w, 0, 7)), 7, utf8_decode('TOTAL GÉNÉRAL (' . count($rows) . ' lignes)'), 1, 0, 'R', true);
        $pdf->Cell($w[7], 7, number_format($gTotal, 2, '.', ''), 1, 0, 'C', true);
        $pdf->Ln();
        $pdf->SetTextColor(0);

        $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'inline;filename="heures_rolloff_' . $dateDeb . '_' . $dateFin . '.pdf"');

        $pdf->Output('I', 'heures_rolloff_' . $dateDeb . '_' . $dateFin . '.pdf');
    }

    /**
     * Export Excel du chiffrier des heures (plage dateDeb..dateFin).
     */
    public function exportHeuresExcel()
    {
        $dateDeb = $this->input->get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo 'Dates invalides.';
            return;
        }

        $rows = $this->getHeuresRows($dateDeb, $dateFin);

        $xls = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $xls->getActiveSheet();
        $sheet->setTitle('Heures de travail');

        // Titre
        $sheet->mergeCells('A1:E1');
        $sheet->setCellValue('A1', 'Heures de travail des chauffeurs et aides — du ' . $dateDeb . ' au ' . $dateFin);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0B3B70');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(28);

        // En-têtes
        $headers = array('Date', 'Nom', 'Hre début', 'Hre fin', 'Nb hres travaillées');
        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col . '2', $h);
            $sheet->getStyle($col . '2')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle($col . '2')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0B3B70');
            $sheet->getStyle($col . '2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $col++;
        }

        $moisAb = array('janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');
        $joursAb = array('dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.');

        $numRow = 3;
        $curEmp = null;
        $empNom = '';
        $eTotal = 0.0;
        $gTotal = 0.0;

        $writeEmpTotal = function () use (&$numRow, &$eTotal, &$empNom, $sheet) {
            $sheet->mergeCells('A' . $numRow . ':D' . $numRow);
            $sheet->setCellValue('A' . $numRow, 'Total ' . $empNom);
            $sheet->setCellValue('E' . $numRow, $eTotal);
            $sheet->getStyle('A' . $numRow . ':E' . $numRow)->getFont()->setBold(true);
            $sheet->getStyle('A' . $numRow . ':E' . $numRow)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FFE39A');
            $sheet->getStyle('E' . $numRow)->getNumberFormat()->setFormatCode('0.00');
            $numRow++;
            $eTotal = 0.0;
        };

        foreach ($rows as $r) {
            if ($curEmp !== $r->idrh) {
                if ($curEmp !== null) {
                    $writeEmpTotal();
                }
                $curEmp = $r->idrh;
                $empNom = $r->nom !== '' ? $r->nom : '(sans nom)';
                $sheet->mergeCells('A' . $numRow . ':E' . $numRow);
                $sheet->setCellValue('A' . $numRow, $empNom);
                $sheet->getStyle('A' . $numRow)->getFont()->setBold(true);
                $sheet->getStyle('A' . $numRow)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
                $numRow++;
            }

            $dj = strtotime($r->DateJour);
            $dateLabel = $joursAb[(int) date('w', $dj)] . ' ' . date('j', $dj) . ' ' . $moisAb[(int) date('n', $dj) - 1];
            $nom = $r->nom !== '' ? $r->nom : '—';
            if ((int) $r->TypeRh === 1) {
                $nom .= ' (aide)';
            }
            $nom .= $r->NOCAMION !== '' ? ' — camion ' . $r->NOCAMION : '';

            $sheet->setCellValue('A' . $numRow, $dateLabel);
            $sheet->setCellValue('B' . $numRow, $nom);
            $sheet->setCellValue('C' . $numRow, $this->fmtHre($r->HreDeb));
            $sheet->setCellValue('D' . $numRow, $this->fmtHre($r->HreFin));
            $sheet->setCellValue('E' . $numRow, $r->nbHres);
            $sheet->getStyle('C' . $numRow . ':D' . $numRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E' . $numRow)->getNumberFormat()->setFormatCode('0.00');
            $eTotal += $r->nbHres;
            $gTotal += $r->nbHres;
            $numRow++;
        }
        if ($curEmp !== null) {
            $writeEmpTotal();
        }

        // Total général
        $sheet->mergeCells('A' . $numRow . ':D' . $numRow);
        $sheet->setCellValue('A' . $numRow, 'TOTAL GÉNÉRAL (' . count($rows) . ' lignes)');
        $sheet->setCellValue('E' . $numRow, $gTotal);
        $sheet->getStyle('A' . $numRow . ':E' . $numRow)->getFont()->setBold(true)->getColor()->setRGB('8B0000');
        $sheet->getStyle('A' . $numRow . ':E' . $numRow)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
        $sheet->getStyle('E' . $numRow)->getNumberFormat()->setFormatCode('0.00');

        foreach (range('A', 'E') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        $filename = 'heures_travail_' . $dateDeb . '_' . $dateFin . '.xlsx';

        $this->response
            ->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment;filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0');

        $objWriter = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($xls);
        $objWriter->save('php://output');
    }

    /**
     * Export PDF du chiffrier des heures (plage dateDeb..dateFin),
     * via le FPDF copié de Legacy (app/Libraries/Pdf/fpdf.php).
     */
    public function exportHeuresPdf()
    {
        $dateDeb = $this->input->get('dateDeb') ?: date('Y-m-d');
        $dateFin = $this->input->get('dateFin') ?: $dateDeb;
        if (! $this->isDateValid($dateDeb) || ! $this->isDateValid($dateFin)) {
            echo 'Dates invalides.';
            return;
        }

        $rows = $this->getHeuresRows($dateDeb, $dateFin);

        require_once APPPATH . 'Libraries/Pdf/fpdf.php';

        $pdf = new \FPDF('P', 'mm', 'Letter');
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AddPage();

        $pdf->SetFont('Arial', 'B', 16);
        $pdf->SetXY(10, 10);
        $pdf->Cell(65, 8, utf8_decode('Heures de travail'), 0, 0, 'L');
        $logoPath = rtrim((string) env('legacy.webroot', ROOTPATH . 'appfiles'), '/\\') . '/assets/img/logo.jpg';
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 85, 7, 45);
        }
        $pdf->SetXY(140, 10);
        $pdf->Cell(66, 8, date('Y-m-d H:i'), 0, 1, 'R');
        $pdf->SetFont('Arial', '', 11);
        $pdf->SetXY(10, 20);
        $pdf->Cell(0, 6, utf8_decode('Du ' . $dateDeb . ' au ' . $dateFin), 0, 1, 'L');
        $pdf->SetDrawColor(0, 0, 139);
        $pdf->SetLineWidth(0.8);
        $pdf->Line(10, 28, 206, 28);
        $pdf->Ln(4);

        $moisAb = array('janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');
        $joursAb = array('dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.');
        $w = array(30, 85, 25, 25, 31); // Date, Nom, Début, Fin, Nb hres

        // En-tête du tableau
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetFillColor(11, 59, 112);
        $pdf->SetTextColor(255);
        $header = array('Date', 'Nom', utf8_decode('Hre début'), 'Hre fin', utf8_decode('Nb hres trav.'));
        foreach ($header as $i => $h) {
            $pdf->Cell($w[$i], 7, $h, 1, 0, 'C', true);
        }
        $pdf->Ln();
        $pdf->SetTextColor(0);

        $curEmp = null;
        $empNom = '';
        $eTotal = 0.0;
        $gTotal = 0.0;

        $writeEmpTotal = function () use ($pdf, &$eTotal, &$empNom, $w) {
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->SetFillColor(255, 227, 154);
            $pdf->Cell(array_sum(array_slice($w, 0, 4)), 6, utf8_decode('Total ' . $empNom), 1, 0, 'R', true);
            $pdf->Cell($w[4], 6, number_format($eTotal, 2, '.', ''), 1, 0, 'C', true);
            $pdf->Ln();
            $eTotal = 0.0;
        };

        $pdf->SetFont('Arial', '', 9);
        $fill = false;
        foreach ($rows as $r) {
            if ($curEmp !== $r->idrh) {
                if ($curEmp !== null) {
                    $writeEmpTotal();
                    $pdf->SetFont('Arial', '', 9);
                    $fill = false;
                }
                $curEmp = $r->idrh;
                $empNom = $r->nom !== '' ? $r->nom : '(sans nom)';
                $pdf->SetFont('Arial', 'B', 9);
                $pdf->SetFillColor(217, 217, 217);
                $pdf->Cell(array_sum($w), 6, utf8_decode($empNom), 1, 1, 'L', true);
                $pdf->SetFont('Arial', '', 9);
                $pdf->SetFillColor(235, 242, 250);
            }

            $dj = strtotime($r->DateJour);
            $dateLabel = $joursAb[(int) date('w', $dj)] . ' ' . date('j', $dj) . ' ' . $moisAb[(int) date('n', $dj) - 1];
            $nom = $r->nom !== '' ? $r->nom : '—';
            if ((int) $r->TypeRh === 1) {
                $nom .= ' (aide)';
            }
            $nom .= $r->NOCAMION !== '' ? ' - ' . $r->NOCAMION : '';

            $pdf->Cell($w[0], 5.5, utf8_decode($dateLabel), 1, 0, 'C', $fill);
            $pdf->Cell($w[1], 5.5, utf8_decode($nom), 1, 0, 'L', $fill);
            $pdf->Cell($w[2], 5.5, $this->fmtHre($r->HreDeb), 1, 0, 'C', $fill);
            $pdf->Cell($w[3], 5.5, $this->fmtHre($r->HreFin), 1, 0, 'C', $fill);
            $pdf->Cell($w[4], 5.5, number_format($r->nbHres, 2, '.', ''), 1, 0, 'C', $fill);
            $pdf->Ln();
            $fill = !$fill;
            $eTotal += $r->nbHres;
            $gTotal += $r->nbHres;
        }
        if ($curEmp !== null) {
            $writeEmpTotal();
        }

        // Total général
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetFillColor(248, 215, 218);
        $pdf->SetTextColor(139, 0, 0);
        $pdf->Cell(array_sum(array_slice($w, 0, 4)), 7, utf8_decode('TOTAL GÉNÉRAL (' . count($rows) . ' lignes)'), 1, 0, 'R', true);
        $pdf->Cell($w[4], 7, number_format($gTotal, 2, '.', ''), 1, 0, 'C', true);
        $pdf->Ln();
        $pdf->SetTextColor(0);

        $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'inline;filename="heures_travail_' . $dateDeb . '_' . $dateFin . '.pdf"');

        $pdf->Output('I', 'heures_travail_' . $dateDeb . '_' . $dateFin . '.pdf');
    }

    // ===================================================================
    //  Heures de travail — helpers privés
    // ===================================================================

    private function isDateValid($d): bool
    {
        return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
    }

    /**
     * Lignes sanivan_rh de la plage : une ligne par employé/jour,
     * chauffeur (TypeRh=0) avant ses aides (TypeRh=1) par cédule.
     */
    private function getHeuresRows($dateDeb, $dateFin): array
    {
        $rows = $this->db->query(
            "SELECT sr.id, sr.idcedule, sr.idrh, sr.TypeRh, sr.datejour AS DateJour,
                    sr.HreDeb, sr.HreFin, sr.HreDeb_extra, sr.HreFin_extra,
                    COALESCE(c.NOCAMION, '') AS NOCAMION,
                    COALESCE(CONCAT(r.Prenom, ' ', r.Nom), '') AS nom,
                    COALESCE(r.Nom, '') AS nomFamille,
                    COALESCE(r.Prenom, '') AS prenom
               FROM sanivan_rh sr
               LEFT JOIN cedules c ON c.ID = sr.idcedule
               LEFT JOIN reshumaine r ON r.id = sr.idrh
              WHERE sr.datejour BETWEEN ? AND ?
              ORDER BY (r.Nom IS NULL OR r.Nom = ''), r.Nom, r.Prenom,
                       sr.datejour, sr.id",
            array($dateDeb, $dateFin)
        )->getResult();

        foreach ($rows as $r) {
            $r->nbHres = $this->calcHresTrav($r);
        }

        return $rows;
    }

    /**
     * Nb d'heures travaillées d'une ligne sanivan_rh :
     * |fin - début| (+ extras pour le chauffeur, TypeRh=0), arrondi au
     * quart d'heure (même convention que SanivanCalculator::roundHours).
     */
    private function calcHresTrav($r): float
    {
        $min = abs(strtotime((string) $r->HreFin) - strtotime((string) $r->HreDeb)) / 60;
        if ((int) $r->TypeRh === 0) {
            $min += abs(strtotime((string) $r->HreFin_extra) - strtotime((string) $r->HreDeb_extra)) / 60;
        }
        return round(round($min / 60, 2) * 4) / 4;
    }

    private function fmtHre($h): string
    {
        $h = trim((string) $h);
        return ($h === '' || $h === '00:00' || $h === '00:00:00') ? '' : substr($h, 0, 5);
    }

    public function exportExcel()
    {
        $year  = (int) ($this->input->get('year') ?: date('Y'));
        $month = (int) ($this->input->get('month') ?: date('n'));

        $startDate = date('Y-m-01', mktime(0, 0, 0, $month, 1, $year));
        $endDate   = date('Y-m-t', mktime(0, 0, 0, $month, 1, $year));

        $jurisLabels = array('ON' => 'Ontario', 'QC' => 'Québec');

        $monthNames = array(
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
        );
        $periodLabel = $monthNames[$month] . ' ' . $year;

        if (empty(env('samsara.apiKey'))) {
            echo 'Token API Samsara non configuré.';
            return;
        }

        // Générer un fichier Excel avec PhpSpreadsheet
        $objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $samsaralib = new SamsaraClient();
        $jurisdictions = array('ON', 'QC');
        $sheetIndex = 0;

        foreach ($jurisdictions as $juris) {
            $jurisLabel = isset($jurisLabels[$juris]) ? $jurisLabels[$juris] : $juris;

            $rows = $samsaralib->getKmByCamion($startDate, $endDate, $juris);
            if (isset($rows['error'])) {
                continue;
            }

            if ($sheetIndex == 0) {
                $sheet = $objPHPExcel->getActiveSheet();
            } else {
                $sheet = $objPHPExcel->createSheet($sheetIndex);
            }
            $sheet->setTitle('Km ' . $jurisLabel);

            $totalKm = 0;
            $taxableKm = 0;
            foreach ($rows as $r) {
                $totalKm += $r->totalKm;
                $taxableKm += $r->taxableKm;
            }

            // Titre
            $sheet->mergeCells('A1:E1');
            $sheet->setCellValue('A1', 'Kilomètres parcourus au ' . $jurisLabel . ' - ' . $periodLabel);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0B3B70');
            $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension(1)->setRowHeight(28);

            // En-têtes
            $headers = array('Camion', 'Nom véhicule Samsara', 'Km total ' . $jurisLabel, 'Km taxable ' . $jurisLabel, 'Juridiction');
            $col = 'A';
            foreach ($headers as $h) {
                $sheet->setCellValue($col . '2', $h);
                $sheet->getStyle($col . '2')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle($col . '2')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('0B3B70');
                $sheet->getStyle($col . '2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle($col . '2')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
                $col++;
            }
            $sheet->getRowDimension(2)->setRowHeight(22);

            // Données
            $row = 3;
            foreach ($rows as $r) {
                $sheet->setCellValue('A' . $row, $r->noCamion ?: '(non lié)');
                $sheet->setCellValue('B' . $row, $r->vehicleName);
                $sheet->setCellValue('C' . $row, (float) $r->totalKm);
                $sheet->setCellValue('D' . $row, (float) $r->taxableKm);
                $sheet->setCellValue('E' . $row, $r->jurisdiction);

                // Centrer Camion et Nom véhicule
                $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

                // Format numérique avec séparateur de milliers et 2 décimales
                $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('D' . $row)->getNumberFormat()->setFormatCode('#,##0.00');

                $sheet->getStyle('A' . $row . ':E' . $row)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB('CCCCCC');
                $row++;
            }

            // Ligne des totaux
            if (count($rows) > 0) {
                $sheet->mergeCells('A' . $row . ':B' . $row);
                $sheet->setCellValue('A' . $row, 'TOTAL (' . count($rows) . ' véhicules)');
                $sheet->setCellValue('C' . $row, (float) $totalKm);
                $sheet->setCellValue('D' . $row, (float) $taxableKm);
                $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('D' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('A' . $row . ':E' . $row)->getFont()->setBold(true)->getColor()->setRGB('8B0000');
                $sheet->getStyle('A' . $row . ':E' . $row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
                $sheet->getStyle('A' . $row . ':E' . $row)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            }

            // Auto-size
            foreach (range('A', 'E') as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }

            $sheetIndex++;
        }

        $filename = 'km_ifta_' . $year . '_' . str_pad($month, 2, '0', STR_PAD_LEFT) . '.xlsx';

        // Stream : en-têtes sur la Response CI4 partagée, corps via
        // php://output (passe par ob -> corps de la réponse)
        $this->response
            ->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment;filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0');

        $objWriter = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($objPHPExcel);
        $objWriter->save('php://output');
    }
}
