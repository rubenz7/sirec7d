<?php

declare(strict_types=1);

namespace Concilio;

final class ReportPdf extends \FPDF
{
    private array $widths = [];
    public function __construct(private array $report)
    {
        parent::__construct(count($report['heads']) > 8 ? 'L' : 'P', 'mm', 'A4');
        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(true, 20);
        $this->AliasNbPages();
    }
    private function text1252(mixed $text): string
    {
        return iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$text) ?: '';
    }
    public function Header(): void
    {
        $width = $this->GetPageWidth() - 24;
        $this->SetFillColor(20, 33, 52);
        $this->Rect(0, 0, $this->GetPageWidth(), 33, 'F');
        $this->Image(dirname(__DIR__).'/public/assets/images/logos/institucion.png', 12, 8, 43);
        $this->SetTextColor(255);
        $this->SetFont('Helvetica', 'B', 14);
        $this->SetXY(65, 9);
        $this->Cell($width - 53, 7, $this->text1252($this->report['event']['title']), 0, 1, 'R');
        $this->SetFont('Helvetica', '', 9);
        $this->SetX(65);
        $this->Cell($width - 53, 6, $this->text1252(mb_substr($this->report['event']['slogan'], 0, 90)), 0, 1, 'R');
        $this->SetXY(12, 39);
        $this->SetTextColor(20, 33, 52);
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell($width, 7, $this->text1252($this->report['title']), 0, 1);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(80, 95, 115);
        $this->Cell($width, 6, $this->text1252('SIREC 7D | Emitido: '.date('d/m/Y H:i').($this->report['date'] ? ' | Fecha consultada: '.$this->report['date'] : '')), 0, 1);
        $this->Ln(3);
        $weights = [];
        foreach ($this->report['heads'] as $head) {
            $weights[] = $head === 'Nombre' ? 4 : (in_array($head, ['COM / clave','Distrito / país','Fecha registro','Hora de ingreso','Hora de entrega'], true) ? 2 : 1.5);
        }
        $this->widths = array_map(static fn ($weight) => $width * $weight / array_sum($weights), $weights);
        $this->SetFillColor(66, 87, 116);
        $this->SetTextColor(255);
        $this->SetFont('Helvetica', 'B', 7);
        foreach ($this->report['heads'] as $i => $head) {
            $this->Cell($this->widths[$i], 8, $this->text1252($head), 0, 0, 'L', true);
        }
        $this->Ln();
        $this->SetTextColor(20, 33, 52);
    }
    public function Footer(): void
    {
        $this->SetY(-15);
        $this->SetDrawColor(165, 189, 222);
        $this->Line(12, $this->GetY() - 3, $this->GetPageWidth() - 12, $this->GetY() - 3);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(66, 87, 116);
        $footer = str_replace('{year}', date('Y'), $this->report['event']['settings']['footer_left'] ?? '© {year} SIREC 7D');
        $this->Cell(0, 5, $this->text1252(mb_substr($footer, 0, 100)), 0, 0);
        $this->Cell(0, 5, $this->text1252('Página '.$this->PageNo().'/{nb}'), 0, 0, 'R');
    }
    public function bytes(): string
    {
        $this->SetTitle($this->report['title'], true);
        $this->SetAuthor('SIREC 7D');
        $this->AddPage();
        $this->SetFont('Helvetica', '', 7);
        if (!$this->report['rows']) {
            $this->Cell(0, 12, 'Sin registros para los filtros seleccionados.', 0, 1);
        }
        foreach ($this->report['rows'] as $index => $row) {
            $lines = [];
            $max = 1;
            foreach ($row as $i => $value) {
                $text = $this->text1252($value);
                $current = '';
                $chunks = [];
                foreach (preg_split('/\s+/', $text) as $word) {
                    if ($this->GetStringWidth($word) > $this->widths[$i] - 3) {
                        if ($current !== '') {
                            $chunks[] = $current;
                            $current = '';
                        }
                        foreach (str_split($word) as $character) {
                            if ($current !== '' && $this->GetStringWidth($current.$character) > $this->widths[$i] - 3) {
                                $chunks[] = $current;
                                $current = '';
                            }
                            $current .= $character;
                        }
                        continue;
                    }
                    $test = trim($current.' '.$word);
                    if ($this->GetStringWidth($test) > $this->widths[$i] - 3 && $current !== '') {
                        $chunks[] = $current;
                        $current = $word;
                    } else {
                        $current = $test;
                    }
                }$chunks[] = $current;
                $lines[$i] = implode("\n", $chunks);
                $max = max($max, count($chunks));
            }
            $height = max(7, $max * 4 + 2);
            $summarySpace = $index === array_key_last($this->report['rows']) ? 12 : 0;
            if ($this->GetY() + $height + $summarySpace > $this->GetPageHeight() - 21) {
                $this->AddPage();
                $this->SetFont('Helvetica', '', 7);
            }
            $y = $this->GetY();
            $x = 12;
            $this->SetFillColor(...($index % 2 ? [237,242,248] : [255,255,255]));
            foreach ($row as $i => $value) {
                $this->Rect($x, $y, $this->widths[$i], $height, 'F');
                $this->SetXY($x + 1, $y + 1);
                $this->MultiCell($this->widths[$i] - 2, 4, $lines[$i], 0, 'L');
                $x += $this->widths[$i];
            }
            $this->SetXY(12, $y + $height);
        }
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 8);
        $this->Cell(0, 6, 'Total de registros: '.count($this->report['rows']), 0, 1);
        return $this->Output('S');
    }
}
