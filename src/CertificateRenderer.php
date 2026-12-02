<?php

declare(strict_types=1);

namespace App;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;
use ZipArchive;

final class CertificateRenderer
{
    private const SVG_WIDTH = 2970.0;
    private const SVG_HEIGHT = 2100.0;
    private const PAGE_WIDTH_MM = 297.0;
    private const PAGE_HEIGHT_MM = 210.0;
    private const PNG_WIDTH_PX = 3508;
    private const PNG_HEIGHT_PX = 2480;

    /** @var array<string, mixed>|null */
    private static ?array $fieldsCache = null;

    /** @var array<string, string>|null */
    private static ?array $tcpdfFontsCache = null;

    public static function renderPng(array $cert, bool $force = false): string
    {
        self::ensureDirectory(CERT_CACHE_PATH);
        $certId = (int) ($cert['id'] ?? 0);
        $outputPath = CERT_CACHE_PATH . "/cert_{$certId}.png";

        if (!$force && $certId > 0 && is_file($outputPath)) {
            return $outputPath;
        }

        $basePngPath = ASSETS_PATH . '/certificate/base-blank.png';
        if (!is_file($basePngPath)) {
            throw new RuntimeException('Certificate base PNG template not found.');
        }

        $image = imagecreatefrompng($basePngPath);
        if ($image === false) {
            throw new RuntimeException('Failed to load certificate base PNG template.');
        }

        try {
            imagealphablending($image, true);
            imagesavealpha($image, true);
            if (function_exists('imageantialias')) {
                @imageantialias($image, true);
            }

            $fields = self::loadFields();
            $fonts = self::fontPaths();

            $sx = self::PNG_WIDTH_PX / self::SVG_WIDTH;
            $sy = self::PNG_HEIGHT_PX / self::SVG_HEIGHT;

            $colors = [
                'orange_cert' => imagecolorallocate($image, 224, 86, 28),   // #e0561c
                'orange_name' => imagecolorallocate($image, 242, 106, 46),  // #f26a2e
                'navy_dark'   => imagecolorallocate($image, 26, 35, 126),   // #1a237e
                'navy'        => imagecolorallocate($image, 31, 31, 138),   // #1f1f8a
                'gold'        => imagecolorallocate($image, 255, 232, 0),   // #ffe800
            ];

            $certNo = (string) ($cert['certificate_number'] ?? '');
            $studentName = mb_strtoupper(trim((string) ($cert['student_name'] ?? '')), 'UTF-8');
            $durationText = self::buildDurationText($cert);
            $courseName = mb_strtoupper(trim((string) ($cert['course_name'] ?? '')), 'UTF-8');
            $dateText = format_award_date((string) ($cert['award_date'] ?? ''));
            $awardYear = self::resolveAwardYear($cert);

            // 1. certificate_no_top (left-aligned, baseline y=250 SVG)
            $topField = $fields['certificate_no_top'] ?? [];
            $topX = (float) ($topField['x'] ?? 2510);
            $topMaxW = 295.0;
            $topSize = self::fitGdFontSize($certNo, $fonts['montserrat_800'], 32.0, 18.0, $topMaxW * $sx, $sx);
            self::drawGdTextLeft($image, $certNo, $fonts['montserrat_800'], $topSize, $topX * $sx, 250.0 * $sy, $colors['orange_cert']);

            // 2. student_name (centered at x=1830, box y=915..1035, max width 1440 SVG)
            $nameField = $fields['student_name'] ?? [];
            $nameCenterX = (float) ($nameField['x'] ?? 1080) + ((float) ($nameField['w'] ?? 1500) / 2.0);
            $nameCenterY = (float) ($nameField['y'] ?? 915) + ((float) ($nameField['h'] ?? 120) / 2.0);
            $nameSize = self::fitGdFontSize($studentName, $fonts['playfair_800'], 112.0, 52.0, 1440.0 * $sx, $sx);
            self::drawGdTextCentered($image, $studentName, $fonts['playfair_800'], $nameSize, $nameCenterX * $sx, $nameCenterY * $sy, $colors['orange_name']);

            // 3. duration_line (centered at x=1830, baseline y=1134 SVG, max width 1660 SVG)
            $durSize = self::fitGdFontSize($durationText, $fonts['montserrat_600'], 44.0, 26.0, 1660.0 * $sx, $sx);
            self::drawGdTextCenteredBaseline($image, $durationText, $fonts['montserrat_600'], $durSize, 1830.0 * $sx, 1134.0 * $sy, $colors['navy_dark']);

            // 4. course_name (centered inside navy ribbon at x=1830, y_center=1229 SVG)
            $courseSize = self::fitGdFontSize($courseName, $fonts['montserrat_800'], 64.0, 32.0, 1620.0 * $sx, $sx);
            self::drawGdTextCentered($image, $courseName, $fonts['montserrat_800'], $courseSize, 1830.0 * $sx, 1229.0 * $sy, $colors['gold']);

            // 5. date_awarded (centered at x=1830, box y=1330..1405)
            $dateField = $fields['date_awarded'] ?? [];
            $dateCenterX = (float) ($dateField['x'] ?? 1080) + ((float) ($dateField['w'] ?? 1500) / 2.0);
            $dateCenterY = (float) ($dateField['y'] ?? 1330) + ((float) ($dateField['h'] ?? 75) / 2.0);
            $dateSize = self::fitGdFontSize($dateText, $fonts['playfair_600_italic'], 54.0, 36.0, 1460.0 * $sx, $sx);
            self::drawGdTextCentered($image, $dateText, $fonts['playfair_600_italic'], $dateSize, $dateCenterX * $sx, $dateCenterY * $sy, $colors['navy']);

            // 6. qr_code (x=1685, y=1488, w=290, h=290 SVG -> nearest-neighbor resize)
            $qrField = $fields['qr_code'] ?? [];
            $qrX = (int) round(((float) ($qrField['x'] ?? 1685)) * $sx);
            $qrY = (int) round(((float) ($qrField['y'] ?? 1488)) * $sy);
            $qrW = (int) round(((float) ($qrField['w'] ?? 290)) * $sx);
            $qrH = (int) round(((float) ($qrField['h'] ?? 290)) * $sy);

            $qrGd = self::buildQrGdImage(self::verificationUrl($certNo), 10);
            try {
                $srcW = imagesx($qrGd);
                $srcH = imagesy($qrGd);
                imagecopyresized($image, $qrGd, $qrX, $qrY, 0, 0, $qrW, $qrH, $srcW, $srcH);
            } finally {
                unset($qrGd);
            }

            // 7. certificate_no_bottom (left-aligned, baseline y=1914 SVG, max width 340 SVG)
            $botField = $fields['certificate_no_bottom'] ?? [];
            $botX = (float) ($botField['x'] ?? 1712);
            $botSize = self::fitGdFontSize($certNo, $fonts['montserrat_800'], 32.0, 18.0, 340.0 * $sx, $sx);
            self::drawGdTextLeft($image, $certNo, $fonts['montserrat_800'], $botSize, $botX * $sx, 1914.0 * $sy, $colors['orange_cert']);

            // 8. seal_year (cx=392, cy=1640, r=112, text centered at (392, 1756) flanked by two 5-point gold stars)
            $yearSize = self::fitGdFontSize($awardYear, $fonts['montserrat_800'], 28.0, 20.0, 100.0 * $sx, $sx);
            self::drawGdTextCentered($image, $awardYear, $fonts['montserrat_800'], $yearSize, 392.0 * $sx, 1756.0 * $sy, $colors['gold']);

            foreach ([-29.0, 29.0] as $angleDeg) {
                $rad = deg2rad($angleDeg);
                $starCx = (392.0 + 116.0 * sin($rad)) * $sx;
                $starCy = (1640.0 + 116.0 * cos($rad)) * $sy;
                $starPoints = self::starPolygonPoints($starCx, $starCy, 9.5 * $sx, 4.0 * $sx, $angleDeg);
                imagefilledpolygon($image, $starPoints, $colors['gold']);
            }

            if (!imagepng($image, $outputPath, 6)) {
                throw new RuntimeException('Failed to write rendered PNG certificate.');
            }
        } finally {
            unset($image);
        }

        return $outputPath;
    }

    public static function renderPdf(array $cert, bool $force = false): string
    {
        self::ensureDirectory(CERT_CACHE_PATH);
        $certId = (int) ($cert['id'] ?? 0);
        $outputPath = CERT_CACHE_PATH . "/cert_{$certId}.pdf";

        if (!$force && $certId > 0 && is_file($outputPath)) {
            return $outputPath;
        }

        return self::renderCombinedPdf([$cert], $outputPath);
    }

    public static function renderCombinedPdf(array $certs, string $outputPath): string
    {
        if ($certs === []) {
            throw new RuntimeException('No certificates provided for PDF rendering.');
        }

        $basePdfPath = ASSETS_PATH . '/certificate/base-blank.pdf';
        if (!is_file($basePdfPath)) {
            throw new RuntimeException('Certificate base PDF template not found.');
        }

        self::ensureDirectory(dirname($outputPath));
        $fontDefs = self::ensureTcpdfFonts();
        $fields = self::loadFields();
        $ttfPaths = self::fontPaths();

        $pdf = new Fpdi('L', 'mm', [self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM], true, 'UTF-8', false);
        $pdf->SetCreator('GLAD Solar & CCTV Academy Certificate Portal');
        $pdf->SetAuthor('GLAD Solar & CCTV Academy');
        $pdf->SetTitle(count($certs) === 1
            ? 'Certificate ' . (string) ($certs[0]['certificate_number'] ?? '')
            : 'GLAD Academy Certificates');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetCellPadding(0);

        foreach ($fontDefs as $fontMeta) {
            $pdf->AddFont($fontMeta['name'], '', $fontMeta['php']);
        }

        $pageCount = $pdf->setSourceFile($basePdfPath);
        if ($pageCount < 1) {
            throw new RuntimeException('Certificate base PDF template has no pages.');
        }
        $tplId = $pdf->importPage(1);

        $tempQrFiles = [];

        try {
            foreach ($certs as $cert) {
                $pdf->AddPage('L', [self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM]);
                $pdf->useTemplate($tplId, 0, 0, self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM);

                $certNo = (string) ($cert['certificate_number'] ?? '');
                $studentName = mb_strtoupper(trim((string) ($cert['student_name'] ?? '')), 'UTF-8');
                $durationText = self::buildDurationText($cert);
                $courseName = mb_strtoupper(trim((string) ($cert['course_name'] ?? '')), 'UTF-8');
                $dateText = format_award_date((string) ($cert['award_date'] ?? ''));
                $awardYear = self::resolveAwardYear($cert);

                // 1. certificate_no_top
                $topField = $fields['certificate_no_top'] ?? [];
                $topXMm = self::svgToMm((float) ($topField['x'] ?? 2510));
                $topSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['montserrat_800']['name'], $certNo, 32.0, 18.0, 295.0);
                self::drawPdfTextLeftBaseline(
                    $pdf,
                    $fontDefs['montserrat_800']['name'],
                    $topSizeSvg,
                    [224, 86, 28],
                    $topXMm,
                    self::svgToMm(250.0),
                    $certNo
                );

                // 2. student_name
                $nameField = $fields['student_name'] ?? [];
                $nameCenterX = self::svgToMm((float) ($nameField['x'] ?? 1080) + ((float) ($nameField['w'] ?? 1500) / 2.0));
                $nameCenterY = self::svgToMm((float) ($nameField['y'] ?? 915) + ((float) ($nameField['h'] ?? 120) / 2.0));
                $nameSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['playfair_800']['name'], $studentName, 112.0, 52.0, 1440.0);
                self::drawPdfTextCentered(
                    $pdf,
                    $fontDefs['playfair_800']['name'],
                    $ttfPaths['playfair_800'],
                    $nameSizeSvg,
                    [242, 106, 46],
                    $nameCenterX,
                    $nameCenterY,
                    $studentName
                );

                // 3. duration_line
                $durSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['montserrat_600']['name'], $durationText, 44.0, 26.0, 1660.0);
                self::drawPdfTextCenteredBaseline(
                    $pdf,
                    $fontDefs['montserrat_600']['name'],
                    $durSizeSvg,
                    [26, 35, 126],
                    self::svgToMm(1830.0),
                    self::svgToMm(1134.0),
                    $durationText
                );

                // 4. course_name
                $courseSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['montserrat_800']['name'], $courseName, 64.0, 32.0, 1620.0);
                self::drawPdfTextCentered(
                    $pdf,
                    $fontDefs['montserrat_800']['name'],
                    $ttfPaths['montserrat_800'],
                    $courseSizeSvg,
                    [255, 232, 0],
                    self::svgToMm(1830.0),
                    self::svgToMm(1229.0),
                    $courseName
                );

                // 5. date_awarded
                $dateField = $fields['date_awarded'] ?? [];
                $dateCenterX = self::svgToMm((float) ($dateField['x'] ?? 1080) + ((float) ($dateField['w'] ?? 1500) / 2.0));
                $dateCenterY = self::svgToMm((float) ($dateField['y'] ?? 1330) + ((float) ($dateField['h'] ?? 75) / 2.0));
                $dateSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['playfair_600_italic']['name'], $dateText, 54.0, 36.0, 1460.0);
                self::drawPdfTextCentered(
                    $pdf,
                    $fontDefs['playfair_600_italic']['name'],
                    $ttfPaths['playfair_600_italic'],
                    $dateSizeSvg,
                    [31, 31, 138],
                    $dateCenterX,
                    $dateCenterY,
                    $dateText
                );

                // 6. qr_code
                $qrField = $fields['qr_code'] ?? [];
                $qrXMm = self::svgToMm((float) ($qrField['x'] ?? 1685));
                $qrYMm = self::svgToMm((float) ($qrField['y'] ?? 1488));
                $qrWMm = self::svgToMm((float) ($qrField['w'] ?? 290));
                $qrHMm = self::svgToMm((float) ($qrField['h'] ?? 290));

                $qrFile = self::buildQrPngTempFile(self::verificationUrl($certNo), 16);
                $tempQrFiles[] = $qrFile;
                $pdf->Image($qrFile, $qrXMm, $qrYMm, $qrWMm, $qrHMm, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);

                // 7. certificate_no_bottom
                $botField = $fields['certificate_no_bottom'] ?? [];
                $botXMm = self::svgToMm((float) ($botField['x'] ?? 1712));
                $botSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['montserrat_800']['name'], $certNo, 32.0, 18.0, 340.0);
                self::drawPdfTextLeftBaseline(
                    $pdf,
                    $fontDefs['montserrat_800']['name'],
                    $botSizeSvg,
                    [224, 86, 28],
                    $botXMm,
                    self::svgToMm(1914.0),
                    $certNo
                );

                // 8. seal_year + 5-point gold stars
                $yearSizeSvg = self::fitPdfFontSize($pdf, $fontDefs['montserrat_800']['name'], $awardYear, 28.0, 20.0, 100.0);
                self::drawPdfTextCentered(
                    $pdf,
                    $fontDefs['montserrat_800']['name'],
                    $ttfPaths['montserrat_800'],
                    $yearSizeSvg,
                    [255, 232, 0],
                    self::svgToMm(392.0),
                    self::svgToMm(1756.0),
                    $awardYear
                );

                foreach ([-29.0, 29.0] as $angleDeg) {
                    $rad = deg2rad($angleDeg);
                    $starCxMm = self::svgToMm(392.0 + 116.0 * sin($rad));
                    $starCyMm = self::svgToMm(1640.0 + 116.0 * cos($rad));
                    $starPts = self::starPolygonPoints($starCxMm, $starCyMm, self::svgToMm(9.5), self::svgToMm(4.0), $angleDeg);
                    $pdf->Polygon($starPts, 'F', [], [255, 232, 0]);
                }
            }

            $pdf->Output($outputPath, 'F');
        } finally {
            foreach ($tempQrFiles as $tmpQr) {
                if (is_file($tmpQr)) {
                    @unlink($tmpQr);
                }
            }
        }

        if (!is_file($outputPath)) {
            throw new RuntimeException('Failed to write rendered PDF certificate.');
        }

        return $outputPath;
    }

    public static function buildZip(array $certs, string $format = 'pdf', string $zipLabel = 'certificates'): string
    {
        if ($certs === []) {
            throw new RuntimeException('No certificates provided for ZIP export.');
        }

        $ext = strtolower($format) === 'png' ? 'png' : 'pdf';
        self::ensureDirectory(TMP_PATH);
        $safeLabel = slugify_filename($zipLabel);
        $zipPath = TMP_PATH . '/' . $safeLabel . '_' . bin2hex(random_bytes(6)) . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create temporary ZIP archive.');
        }

        $usedNames = [];

        try {
            foreach ($certs as $cert) {
                $renderedPath = $ext === 'png'
                    ? self::renderPng($cert)
                    : self::renderPdf($cert);

                $baseName = slugify_filename((string) ($cert['certificate_number'] ?? '') . '_' . (string) ($cert['student_name'] ?? ''));
                $entryName = $baseName . '.' . $ext;
                if (isset($usedNames[$entryName])) {
                    $usedNames[$entryName]++;
                    $entryName = $baseName . '_' . $usedNames[$entryName] . '.' . $ext;
                } else {
                    $usedNames[$entryName] = 1;
                }

                $zip->addFile($renderedPath, $entryName);
            }
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    public static function invalidateCache(int $certId): void
    {
        if ($certId <= 0) {
            return;
        }
        $png = CERT_CACHE_PATH . "/cert_{$certId}.png";
        $pdf = CERT_CACHE_PATH . "/cert_{$certId}.pdf";
        if (is_file($png)) {
            @unlink($png);
        }
        if (is_file($pdf)) {
            @unlink($pdf);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadFields(): array
    {
        if (self::$fieldsCache === null) {
            $path = ASSETS_PATH . '/certificate/fields.json';
            if (!is_file($path)) {
                throw new RuntimeException('fields.json configuration not found.');
            }
            $raw = file_get_contents($path);
            $decoded = json_decode((string) $raw, true);
            if (!is_array($decoded) || !isset($decoded['fields']) || !is_array($decoded['fields'])) {
                throw new RuntimeException('Invalid fields.json structure.');
            }
            self::$fieldsCache = $decoded['fields'];
        }
        return self::$fieldsCache;
    }

    /**
     * @return array<string, string>
     */
    private static function fontPaths(): array
    {
        $dir = ASSETS_PATH . '/certificate/fonts';
        $paths = [
            'montserrat_600'      => $dir . '/Montserrat-600.ttf',
            'montserrat_800'      => $dir . '/Montserrat-800.ttf',
            'playfair_800'        => $dir . '/PlayfairDisplay-800.ttf',
            'playfair_600_italic' => $dir . '/PlayfairDisplay-600Italic.ttf',
        ];
        foreach ($paths as $key => $path) {
            if (!is_file($path)) {
                throw new RuntimeException("Missing certificate font file ({$key}): {$path}");
            }
        }
        return $paths;
    }

    /**
     * @return array<string, array{name: string, php: string}>
     */
    private static function ensureTcpdfFonts(): array
    {
        if (self::$tcpdfFontsCache !== null) {
            $result = [];
            foreach (self::$tcpdfFontsCache as $key => $fontName) {
                $result[$key] = [
                    'name' => $fontName,
                    'php'  => TMP_PATH . '/tcpdf-fonts/' . $fontName . '.php',
                ];
            }
            return $result;
        }

        $outDir = TMP_PATH . '/tcpdf-fonts';
        self::ensureDirectory($outDir);
        $outPath = rtrim($outDir, '/\\') . '/';

        $paths = self::fontPaths();
        $resolved = [];
        $cachedNames = [];

        foreach ($paths as $key => $ttfPath) {
            $fontName = \TCPDF_FONTS::addTTFfont($ttfPath, 'TrueTypeUnicode', '', 96, $outPath);
            if ($fontName === false || $fontName === '') {
                throw new RuntimeException("Failed to register TCPDF font: {$ttfPath}");
            }
            $cachedNames[$key] = $fontName;
            $resolved[$key] = [
                'name' => $fontName,
                'php'  => $outPath . $fontName . '.php',
            ];
        }

        self::$tcpdfFontsCache = $cachedNames;
        return $resolved;
    }

    private static function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create directory: {$dir}");
        }
    }

    private static function buildDurationText(array $cert): string
    {
        $raw = trim((string) ($cert['training_duration'] ?? ''));
        $duration = $raw !== '' ? $raw : 'four (4) months';
        return 'has successfully completed ' . $duration . ' of intensive training in';
    }

    private static function resolveAwardYear(array $cert): string
    {
        $year = (int) ($cert['award_year'] ?? 0);
        if ($year > 0) {
            return (string) $year;
        }
        $date = (string) ($cert['award_date'] ?? '');
        if (preg_match('/^(\d{4})/', $date, $m)) {
            return $m[1];
        }
        return date('Y');
    }

    private static function verificationUrl(string $certNo): string
    {
        return rtrim(portal_base_url(), '/') . '/v/' . ltrim($certNo, '/');
    }

    private static function svgToMm(float $svg): float
    {
        return $svg * 0.1;
    }

    private static function svgFontToPt(float $svgSize): float
    {
        return $svgSize * 0.1 * (72.0 / 25.4);
    }

    private static function svgFontToGdSize(float $svgSize, float $scale): float
    {
        // PHP GD FreeType assumes 96 DPI (1 pt = 4/3 px), so GD size = px * 0.75
        return ($svgSize * $scale) * 0.75;
    }

    private static function fitGdFontSize(
        string $text,
        string $fontPath,
        float $startSvg,
        float $minSvg,
        float $maxWidthPx,
        float $scale
    ): float {
        if ($text === '') {
            return self::svgFontToGdSize($startSvg, $scale);
        }

        $svgSize = $startSvg;
        while ($svgSize > $minSvg) {
            $gdSize = self::svgFontToGdSize($svgSize, $scale);
            $width = self::gdTextWidth($text, $fontPath, $gdSize);
            if ($width <= $maxWidthPx) {
                return $gdSize;
            }
            $svgSize -= 1.0;
        }

        return self::svgFontToGdSize($minSvg, $scale);
    }

    private static function gdTextWidth(string $text, string $fontPath, float $gdSize): float
    {
        $bbox = imagettfbbox($gdSize, 0.0, $fontPath, $text);
        if ($bbox === false) {
            return 0.0;
        }
        $minX = min($bbox[0], $bbox[6]);
        $maxX = max($bbox[2], $bbox[4]);
        return (float) ($maxX - $minX);
    }

    private static function drawGdTextLeft(
        \GdImage $image,
        string $text,
        string $fontPath,
        float $gdSize,
        float $xPx,
        float $baselineYPx,
        int $color
    ): void {
        if ($text === '') {
            return;
        }
        $bbox = imagettfbbox($gdSize, 0.0, $fontPath, $text);
        $leftOffset = $bbox !== false ? min($bbox[0], $bbox[6]) : 0;
        imagettftext(
            $image,
            $gdSize,
            0.0,
            (int) round($xPx - $leftOffset),
            (int) round($baselineYPx),
            $color,
            $fontPath,
            $text
        );
    }

    private static function drawGdTextCenteredBaseline(
        \GdImage $image,
        string $text,
        string $fontPath,
        float $gdSize,
        float $centerXPx,
        float $baselineYPx,
        int $color
    ): void {
        if ($text === '') {
            return;
        }
        $bbox = imagettfbbox($gdSize, 0.0, $fontPath, $text);
        if ($bbox === false) {
            return;
        }
        $minX = min($bbox[0], $bbox[6]);
        $maxX = max($bbox[2], $bbox[4]);
        $drawX = (int) round($centerXPx - ($minX + $maxX) / 2.0);
        imagettftext($image, $gdSize, 0.0, $drawX, (int) round($baselineYPx), $color, $fontPath, $text);
    }

    private static function drawGdTextCentered(
        \GdImage $image,
        string $text,
        string $fontPath,
        float $gdSize,
        float $centerXPx,
        float $centerYPx,
        int $color
    ): void {
        if ($text === '') {
            return;
        }
        $bbox = imagettfbbox($gdSize, 0.0, $fontPath, $text);
        if ($bbox === false) {
            return;
        }
        $minX = min($bbox[0], $bbox[6]);
        $maxX = max($bbox[2], $bbox[4]);
        $minY = min($bbox[5], $bbox[7]);
        $maxY = max($bbox[1], $bbox[3]);
        $drawX = (int) round($centerXPx - ($minX + $maxX) / 2.0);
        $drawY = (int) round($centerYPx - ($minY + $maxY) / 2.0);
        imagettftext($image, $gdSize, 0.0, $drawX, $drawY, $color, $fontPath, $text);
    }

    private static function fitPdfFontSize(
        Fpdi $pdf,
        string $fontName,
        string $text,
        float $startSvg,
        float $minSvg,
        float $maxWidthSvg
    ): float {
        if ($text === '') {
            return $startSvg;
        }
        $maxWidthMm = self::svgToMm($maxWidthSvg);
        $svgSize = $startSvg;
        while ($svgSize > $minSvg) {
            $pdf->SetFont($fontName, '', self::svgFontToPt($svgSize));
            if ($pdf->GetStringWidth($text) <= $maxWidthMm) {
                return $svgSize;
            }
            $svgSize -= 1.0;
        }
        return $minSvg;
    }

    /**
     * @param array{int, int, int} $rgb
     */
    private static function drawPdfTextLeftBaseline(
        Fpdi $pdf,
        string $fontName,
        float $svgSize,
        array $rgb,
        float $xMm,
        float $baselineMm,
        string $text
    ): void {
        if ($text === '') {
            return;
        }
        $pdf->SetFont($fontName, '', self::svgFontToPt($svgSize));
        $pdf->SetTextColor($rgb[0], $rgb[1], $rgb[2]);
        $pdf->SetXY($xMm, $baselineMm);
        $pdf->Cell(0, 0, $text, 0, 0, 'L', false, '', 0, false, 'L', 'M');
    }

    /**
     * @param array{int, int, int} $rgb
     */
    private static function drawPdfTextCenteredBaseline(
        Fpdi $pdf,
        string $fontName,
        float $svgSize,
        array $rgb,
        float $centerXMm,
        float $baselineMm,
        string $text
    ): void {
        if ($text === '') {
            return;
        }
        $pdf->SetFont($fontName, '', self::svgFontToPt($svgSize));
        $pdf->SetTextColor($rgb[0], $rgb[1], $rgb[2]);
        $boxWidth = self::PAGE_WIDTH_MM;
        $pdf->SetXY($centerXMm - ($boxWidth / 2.0), $baselineMm);
        $pdf->Cell($boxWidth, 0, $text, 0, 0, 'C', false, '', 0, false, 'L', 'M');
    }

    /**
     * @param array{int, int, int} $rgb
     */
    private static function drawPdfTextCentered(
        Fpdi $pdf,
        string $fontName,
        string $ttfPath,
        float $svgSize,
        array $rgb,
        float $centerXMm,
        float $centerYMm,
        string $text
    ): void {
        if ($text === '') {
            return;
        }
        // Compute exact glyph visual center offset in SVG/mm using FreeType bounding box
        $refPxScale = 2.0;
        $refGdSize = self::svgFontToGdSize($svgSize, $refPxScale);
        $bbox = imagettfbbox($refGdSize, 0.0, $ttfPath, $text);
        $baselineShiftMm = 0.0;
        if ($bbox !== false) {
            $minY = min($bbox[5], $bbox[7]);
            $maxY = max($bbox[1], $bbox[3]);
            $baselineShiftSvg = -($minY + $maxY) / (2.0 * $refPxScale);
            $baselineShiftMm = self::svgToMm($baselineShiftSvg);
        }

        self::drawPdfTextCenteredBaseline(
            $pdf,
            $fontName,
            $svgSize,
            $rgb,
            $centerXMm,
            $centerYMm + $baselineShiftMm,
            $text
        );
    }

    private static function buildQrOptions(int $scale, bool $returnResource): QROptions
    {
        return new QROptions([
            'eccLevel'         => EccLevel::H,
            'outputType'       => QROutputInterface::GDIMAGE_PNG,
            'outputBase64'     => false,
            'returnResource'   => $returnResource,
            'quietzoneSize'    => 1,
            'scale'            => $scale,
            'bgColor'          => [255, 255, 255],
            'drawLightModules' => false,
            'moduleValues'     => [
                QRMatrix::M_DARKMODULE     => [31, 31, 138],
                QRMatrix::M_DATA_DARK      => [31, 31, 138],
                QRMatrix::M_FINDER_DARK    => [31, 31, 138],
                QRMatrix::M_SEPARATOR_DARK => [31, 31, 138],
                QRMatrix::M_ALIGNMENT_DARK => [31, 31, 138],
                QRMatrix::M_TIMING_DARK    => [31, 31, 138],
                QRMatrix::M_FORMAT_DARK    => [31, 31, 138],
                QRMatrix::M_VERSION_DARK   => [31, 31, 138],
                QRMatrix::M_QUIETZONE_DARK => [31, 31, 138],
                QRMatrix::M_LOGO_DARK      => [31, 31, 138],
                QRMatrix::M_FINDER_DOT     => [31, 31, 138],
            ],
        ]);
    }

    private static function buildQrGdImage(string $data, int $scale): \GdImage
    {
        $options = self::buildQrOptions($scale, true);
        $resource = (new QRCode($options))->render($data);
        if (!$resource instanceof \GdImage) {
            throw new RuntimeException('Failed to generate QR GD image.');
        }
        return $resource;
    }

    private static function buildQrPngTempFile(string $data, int $scale): string
    {
        self::ensureDirectory(TMP_PATH);
        $tmpFile = TMP_PATH . '/qr_' . bin2hex(random_bytes(8)) . '.png';
        $options = self::buildQrOptions($scale, false);
        (new QRCode($options))->render($data, $tmpFile);
        if (!is_file($tmpFile)) {
            throw new RuntimeException('Failed to write temporary QR PNG file.');
        }
        return $tmpFile;
    }

    /**
     * Builds flat [x0, y0, x1, y1, ...] coordinates for a 5-point star polygon.
     *
     * @return float[]
     */
    private static function starPolygonPoints(
        float $cx,
        float $cy,
        float $outerRadius,
        float $innerRadius,
        float $rotationDeg = 0.0
    ): array {
        $points = [];
        $startAngle = deg2rad(-90.0 + $rotationDeg);
        $step = M_PI / 5.0;

        for ($i = 0; $i < 10; $i++) {
            $r = ($i % 2 === 0) ? $outerRadius : $innerRadius;
            $angle = $startAngle + ($i * $step);
            $points[] = $cx + $r * cos($angle);
            $points[] = $cy + $r * sin($angle);
        }

        return $points;
    }
}
