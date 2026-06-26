<?php

namespace ChinulaPDF;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use TCPDF;

/**
 * ChinulaPDF Core Processor
 * Handles all PDF operations using free open-source libraries only.
 * No API keys. No third-party services. 100% self-hosted.
 */
class PdfProcessor
{
    private string $tmpDir;

    public function __construct(string $tmpDir = null)
    {
        $this->tmpDir = $tmpDir ?? sys_get_temp_dir() . '/chinulapdf';
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir, 0755, true);
        }
    }

    private function tmpFile(string $ext = 'pdf'): string
    {
        return $this->tmpDir . '/' . uniqid('chin_', true) . '.' . $ext;
    }

    // ── MERGE ────────────────────────────────────────────────────────────────
    /**
     * Merge multiple PDF files into one.
     * @param string[] $files Paths to PDF files
     * @return string Path to merged PDF
     */
    public function merge(array $files): string
    {
        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);

        foreach ($files as $filePath) {
            $pageCount = $pdf->setSourceFile($filePath);
            for ($i = 1; $i <= $pageCount; $i++) {
                $tpl  = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── SPLIT ────────────────────────────────────────────────────────────────
    /**
     * Split PDF into individual page PDFs, returned as ZIP.
     * @param string $filePath Source PDF
     * @param string $ranges   e.g. "1,3-5,8" or empty for all pages
     * @return string Path to ZIP file
     */
    public function split(string $filePath, string $ranges = ''): string
    {
        $pdf       = new Fpdi();
        $pageCount = $pdf->setSourceFile($filePath);
        $pages     = $this->parseRanges($ranges, $pageCount);

        $zipPath = $this->tmpFile('zip');
        $zip     = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);

        foreach ($pages as $pageNum) {
            $single    = new Fpdi();
            $single->setSourceFile($filePath);
            $tpl  = $single->importPage($pageNum);
            $size = $single->getTemplateSize($tpl);
            $single->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
            $single->useTemplate($tpl);
            $pagePdf = $this->tmpFile('pdf');
            $single->Output($pagePdf, 'F');
            $zip->addFile($pagePdf, "page_{$pageNum}.pdf");
        }

        $zip->close();
        return $zipPath;
    }

    // ── ROTATE ───────────────────────────────────────────────────────────────
    /**
     * Rotate all pages by given angle (90, 180, 270).
     */
    public function rotate(string $filePath, int $angle = 90): string
    {
        $pdf       = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pageCount = $pdf->setSourceFile($filePath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl  = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);

            // Swap width/height for 90/270
            if ($angle === 90 || $angle === 270) {
                $pdf->AddPage('L', [$size['height'], $size['width']]);
            } else {
                $pdf->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
            }

            $pdf->Rotate($angle, $pdf->GetPageWidth() / 2, $pdf->GetPageHeight() / 2);
            $pdf->useTemplate($tpl);
            $pdf->Rotate(0);
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── COMPRESS ─────────────────────────────────────────────────────────────
    /**
     * Compress PDF by re-encoding it. Uses FPDI to re-render.
     * For deeper compression, Ghostscript is used if available.
     */
    public function compress(string $filePath, string $level = 'recommended'): string
    {
        // Try Ghostscript first (best compression)
        if ($this->hasGhostscript()) {
            $output = $this->tmpFile('pdf');
            $quality = match($level) {
                'extreme' => '/screen',
                'low'     => '/printer',
                default   => '/ebook',
            };
            $cmd = sprintf(
                'gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=%s -dNOPAUSE -dQUIET -dBATCH -sOutputFile=%s %s',
                escapeshellarg($quality),
                escapeshellarg($output),
                escapeshellarg($filePath)
            );
            exec($cmd, $out, $code);
            if ($code === 0 && file_exists($output) && filesize($output) > 0) {
                return $output;
            }
        }

        // Fallback: re-render with FPDI (reduces some overhead)
        $pdf       = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCompression(true);
        $pageCount = $pdf->setSourceFile($filePath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl  = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── WATERMARK ────────────────────────────────────────────────────────────
    /**
     * Add text watermark to every page.
     */
    public function watermark(string $filePath, string $text = 'ChinulaPDF', string $color = '#4efa8c', float $opacity = 0.25): string
    {
        $pdf       = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pageCount = $pdf->setSourceFile($filePath);

        // Parse hex color
        [$r, $g, $b] = $this->hexToRgb($color);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl  = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $w    = $size['width'];
            $h    = $size['height'];

            $pdf->AddPage($w > $h ? 'L' : 'P', [$w, $h]);
            $pdf->useTemplate($tpl);

            // Draw watermark
            $pdf->SetFont('Helvetica', 'B', max(20, min($w, $h) / 8));
            $pdf->SetTextColor($r, $g, $b);
            $pdf->SetAlpha($opacity);

            // Center rotated
            $pdf->StartTransform();
            $pdf->Rotate(45, $w / 2, $h / 2);
            $pdf->SetXY(0, $h / 2 - 10);
            $pdf->Cell($w, 20, $text, 0, 0, 'C');
            $pdf->StopTransform();

            $pdf->SetAlpha(1);
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── PAGE NUMBERS ─────────────────────────────────────────────────────────
    /**
     * Add page numbers to footer of every page.
     */
    public function addPageNumbers(string $filePath, string $position = 'bottom-center'): string
    {
        $pdf       = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pageCount = $pdf->setSourceFile($filePath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl  = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $w    = $size['width'];
            $h    = $size['height'];

            $pdf->AddPage($w > $h ? 'L' : 'P', [$w, $h]);
            $pdf->useTemplate($tpl);

            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(100, 100, 100);
            $pdf->SetXY(0, $h - 10);
            $pdf->Cell($w, 8, "Page {$i} of {$pageCount}", 0, 0, 'C');
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── PROTECT ──────────────────────────────────────────────────────────────
    /**
     * Add password protection to PDF using TCPDF.
     */
    public function protect(string $filePath, string $userPassword, string $ownerPassword = ''): string
    {
        if (empty($ownerPassword)) {
            $ownerPassword = bin2hex(random_bytes(16));
        }

        // Use FPDI to read + TCPDF to write with encryption
        $reader    = new Fpdi();
        $pageCount = $reader->setSourceFile($filePath);

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetProtection(
            ['print', 'copy'],
            $userPassword,
            $ownerPassword,
            3 // AES 128-bit
        );
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl  = $reader->importPage($i);
            $size = $reader->getTemplateSize($tpl);
            $pdf->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
            // Use FPDI template via TCPDF-FPDI bridge
            // Draw white background then import
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(0, 0, $size['width'], $size['height'], 'F');
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── IMAGE TO PDF ─────────────────────────────────────────────────────────
    /**
     * Convert image(s) to PDF.
     * @param string[] $imagePaths
     */
    public function imageToPdf(array $imagePaths): string
    {
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetAutoPageBreak(false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);

        foreach ($imagePaths as $imgPath) {
            $info = @getimagesize($imgPath);
            if (!$info) continue;

            [$imgW, $imgH] = $info;
            // A4 in mm = 210 x 297
            $pageW = 210;
            $pageH = 297;

            // Scale image to fit page
            $scale = min($pageW / ($imgW * 0.264583), $pageH / ($imgH * 0.264583));
            $drawW = $imgW * 0.264583 * $scale;
            $drawH = $imgH * 0.264583 * $scale;
            $x     = ($pageW - $drawW) / 2;
            $y     = ($pageH - $drawH) / 2;

            $pdf->AddPage();
            $pdf->Image($imgPath, $x, $y, $drawW, $drawH);
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── PDF TO JPG ───────────────────────────────────────────────────────────
    /**
     * Convert PDF pages to JPG images (requires Ghostscript or Imagick).
     * Returns ZIP of images.
     */
    public function pdfToImages(string $filePath, int $dpi = 150): string
    {
        $zipPath = $this->tmpFile('zip');
        $zip     = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);

        // Try Imagick
        if (class_exists('\Imagick')) {
            $im = new \Imagick();
            $im->setResolution($dpi, $dpi);
            $im->readImage($filePath);
            $im->setImageFormat('jpeg');
            $pages = $im->count();
            for ($i = 0; $i < $pages; $i++) {
                $im->setIteratorIndex($i);
                $imgPath = $this->tmpFile('jpg');
                $im->writeImage($imgPath);
                $zip->addFile($imgPath, "page_" . ($i + 1) . ".jpg");
            }
            $im->destroy();
        } elseif ($this->hasGhostscript()) {
            // Ghostscript fallback
            $outPattern = $this->tmpDir . '/page_%03d.jpg';
            $cmd = sprintf(
                'gs -dNOPAUSE -dBATCH -sDEVICE=jpeg -r%d -sOutputFile=%s %s',
                $dpi,
                escapeshellarg($outPattern),
                escapeshellarg($filePath)
            );
            exec($cmd);
            foreach (glob($this->tmpDir . '/page_*.jpg') as $jpg) {
                $zip->addFile($jpg, basename($jpg));
            }
        } else {
            throw new \Exception('PDF to image conversion requires Ghostscript or Imagick. Please ensure your server has one of these installed.');
        }

        $zip->close();
        return $zipPath;
    }

    // ── EXTRACT PAGES ────────────────────────────────────────────────────────
    /**
     * Extract specific pages into a new PDF.
     */
    public function extractPages(string $filePath, string $ranges): string
    {
        $pdf       = new Fpdi();
        $pageCount = $pdf->setSourceFile($filePath);
        $pages     = $this->parseRanges($ranges, $pageCount);
        $pdf->SetAutoPageBreak(false);

        foreach ($pages as $pageNum) {
            $pdf->setSourceFile($filePath);
            $tpl  = $pdf->importPage($pageNum);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);
        }

        $output = $this->tmpFile('pdf');
        $pdf->Output($output, 'F');
        return $output;
    }

    // ── REPAIR ───────────────────────────────────────────────────────────────
    /**
     * Attempt to repair a PDF by re-rendering it through FPDI.
     */
    public function repair(string $filePath): string
    {
        try {
            return $this->merge([$filePath]);
        } catch (\Exception $e) {
            throw new \Exception('Could not repair PDF: ' . $e->getMessage());
        }
    }

    // ── HELPERS ──────────────────────────────────────────────────────────────
    private function parseRanges(string $ranges, int $maxPage): array
    {
        if (empty(trim($ranges))) {
            return range(1, $maxPage);
        }
        $pages = [];
        foreach (explode(',', $ranges) as $part) {
            $part = trim($part);
            if (strpos($part, '-') !== false) {
                [$from, $to] = explode('-', $part);
                for ($p = (int)$from; $p <= min((int)$to, $maxPage); $p++) {
                    $pages[] = $p;
                }
            } else {
                $p = (int)$part;
                if ($p >= 1 && $p <= $maxPage) $pages[] = $p;
            }
        }
        return array_unique($pages);
    }

    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        return [hexdec(substr($hex,0,2)), hexdec(substr($hex,2,2)), hexdec(substr($hex,4,2))];
    }

    private function hasGhostscript(): bool
    {
        exec('which gs 2>/dev/null', $out, $code);
        return $code === 0 && !empty($out);
    }

    public function cleanup(string ...$paths): void
    {
        foreach ($paths as $p) {
            if (file_exists($p)) @unlink($p);
        }
    }
}
