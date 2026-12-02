<?php

namespace App\Domain\Exports\Services;

use App\Domain\Catalog\Services\ExcelImportService;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Generates server-side PDFs (A4, 80mm, 58mm, RTL Arabic), formula-safe XLSX/CSV exports,
 * and SVG/PNG QR codes via Dompdf, PhpSpreadsheet, and chillerlan/php-qrcode.
 */
final class DocumentExportService
{
    public function __construct(
        private readonly ExcelImportService $excel,
    ) {}

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int|string, mixed>>  $rows
     */
    public function exportCsv(array $headers, array $rows): string
    {
        return $this->excel->buildCsvString($headers, $rows);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int|string, mixed>>  $rows
     */
    public function exportXlsx(array $headers, array $rows): string
    {
        return $this->excel->buildXlsxBinary($headers, $rows);
    }

    /**
     * Renders A4, 80mm, or 58mm PDF with full UTF-8 and Arabic RTL support.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int|string, mixed>>  $rows
     */
    public function exportTablePdf(
        string $title,
        array $headers,
        array $rows,
        string $paper = 'a4',
        bool $rtl = false
    ): string {
        $dir = $rtl ? 'rtl' : 'ltr';
        $align = $rtl ? 'right' : 'left';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $thHtml = '';
        foreach ($headers as $h) {
            $thHtml .= '<th style="border:1px solid #d1d5db;padding:4px 6px;background:#f3f4f6;text-align:'.$align.';">'
                .htmlspecialchars((string) $h, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</th>';
        }

        $trHtml = '';
        foreach ($rows as $row) {
            $trHtml .= '<tr>';
            foreach ($row as $cell) {
                $trHtml .= '<td style="border:1px solid #e5e7eb;padding:4px 6px;text-align:'.$align.';">'
                    .htmlspecialchars((string) ($cell ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
            }
            $trHtml .= '</tr>';
        }

        $fontSize = in_array($paper, ['58mm', '80mm'], true) ? '9px' : '11px';
        $html = <<<HTML
<!DOCTYPE html>
<html dir="{$dir}" lang="en">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: "DejaVu Sans", sans-serif; font-size: {$fontSize}; color: #111827; margin: 10px; direction: {$dir}; }
  h1 { font-size: 14px; margin: 0 0 8px 0; }
  table { width: 100%; border-collapse: collapse; }
</style>
</head>
<body>
  <h1>{$safeTitle}</h1>
  <table>
    <thead><tr>{$thHtml}</tr></thead>
    <tbody>{$trHtml}</tbody>
  </table>
</body>
</html>
HTML;

        return $this->renderHtmlPdf($html, $paper);
    }

    public function renderHtmlPdf(string $html, string $paper = 'a4'): string
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');

        match (strtolower($paper)) {
            '58mm' => $dompdf->setPaper([0, 0, 164.41, 841.89]),
            '80mm' => $dompdf->setPaper([0, 0, 226.77, 841.89]),
            default => $dompdf->setPaper('A4', 'portrait'),
        };

        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function renderQrSvg(string $payload, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
        ]);

        return (string) (new QRCode($options))->render($payload);
    }

    public function renderQrPng(string $payload, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
        ]);

        return (string) (new QRCode($options))->render($payload);
    }
}
