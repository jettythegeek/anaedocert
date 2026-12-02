<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\Auth;
use App\CertificateRenderer;
use App\CertificateRepository;
use App\Database;

Auth::requireAdmin();
set_time_limit(180);

$type = strtolower(trim((string) ($_REQUEST['type'] ?? 'single')));

$streamFile = static function (string $filePath, string $downloadName, string $mimeType, bool $unlinkAfter): never {
    if (!is_file($filePath)) {
        http_response_code(500);
        exit('Requested file could not be generated.');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    $size = filesize($filePath);
    if ($size !== false) {
        header('Content-Length: ' . $size);
    }

    readfile($filePath);

    if ($unlinkAfter) {
        @unlink($filePath);
    }
    exit;
};

if ($type === 'single') {
    $id = (int) ($_REQUEST['id'] ?? 0);
    $format = strtolower(trim((string) ($_REQUEST['format'] ?? 'pdf')));
    if (!in_array($format, ['pdf', 'png'], true)) {
        $format = 'pdf';
    }

    $cert = $id > 0 ? CertificateRepository::findById($id) : null;
    if (!$cert) {
        http_response_code(404);
        exit('Certificate not found.');
    }

    $filePath = $format === 'png'
        ? CertificateRenderer::renderPng($cert)
        : CertificateRenderer::renderPdf($cert);

    $certSlug = str_replace('/', '-', (string) ($cert['certificate_number'] ?? 'cert'));
    $downloadName = slugify_filename($certSlug . '_' . (string) ($cert['student_name'] ?? 'student')) . '.' . $format;
    $mime = $format === 'png' ? 'image/png' : 'application/pdf';

    $streamFile($filePath, $downloadName, $mime, false);
}

if ($type === 'cohort') {
    $cohortId = (int) ($_REQUEST['cohort_id'] ?? 0);
    $format = strtolower(trim((string) ($_REQUEST['format'] ?? 'pdf_zip')));
    if (!in_array($format, ['pdf_zip', 'png_zip', 'combined_pdf'], true)) {
        $format = 'pdf_zip';
    }

    if ($cohortId <= 0) {
        http_response_code(400);
        exit('Invalid cohort ID.');
    }

    $cohort = Database::fetchOne('SELECT id, name FROM cohorts WHERE id = ? LIMIT 1', [$cohortId]);
    $certs = CertificateRepository::findByCohort($cohortId);
    if (!$cohort || $certs === []) {
        http_response_code(404);
        exit('No certificates found for this cohort.');
    }

    $label = slugify_filename((string) ($cohort['name'] ?? ('cohort_' . $cohortId)));

    if ($format === 'combined_pdf') {
        if (!is_dir(TMP_PATH)) {
            @mkdir(TMP_PATH, 0775, true);
        }
        $tmpPdf = TMP_PATH . '/' . $label . '_' . bin2hex(random_bytes(6)) . '.pdf';
        CertificateRenderer::renderCombinedPdf($certs, $tmpPdf);
        $streamFile($tmpPdf, $label . '_Certificates.pdf', 'application/pdf', true);
    }

    $zipFormat = $format === 'png_zip' ? 'png' : 'pdf';
    $zipPath = CertificateRenderer::buildZip($certs, $zipFormat, $label);
    $suffix = $zipFormat === 'png' ? 'PNG' : 'PDF';
    $streamFile($zipPath, $label . "_Certificates_{$suffix}.zip", 'application/zip', true);
}

if ($type === 'bulk') {
    $rawIds = $_REQUEST['ids'] ?? [];
    if (is_string($rawIds)) {
        $ids = array_filter(array_map('intval', explode(',', $rawIds)), static fn (int $v): bool => $v > 0);
    } elseif (is_array($rawIds)) {
        $ids = array_filter(array_map('intval', $rawIds), static fn (int $v): bool => $v > 0);
    } else {
        $ids = [];
    }

    $format = strtolower(trim((string) ($_REQUEST['format'] ?? 'pdf_zip')));
    if (!in_array($format, ['pdf_zip', 'png_zip', 'combined_pdf'], true)) {
        $format = 'pdf_zip';
    }

    $certs = CertificateRepository::findByIds(array_values($ids));
    if ($certs === []) {
        http_response_code(400);
        exit('No valid certificates selected for download.');
    }

    $label = 'GLAD_Certificates_' . date('Ymd_His');

    if ($format === 'combined_pdf') {
        if (!is_dir(TMP_PATH)) {
            @mkdir(TMP_PATH, 0775, true);
        }
        $tmpPdf = TMP_PATH . '/' . $label . '_' . bin2hex(random_bytes(6)) . '.pdf';
        CertificateRenderer::renderCombinedPdf($certs, $tmpPdf);
        $streamFile($tmpPdf, $label . '_Combined.pdf', 'application/pdf', true);
    }

    $zipFormat = $format === 'png_zip' ? 'png' : 'pdf';
    $zipPath = CertificateRenderer::buildZip($certs, $zipFormat, $label);
    $suffix = $zipFormat === 'png' ? 'PNG' : 'PDF';
    $streamFile($zipPath, $label . "_{$suffix}.zip", 'application/zip', true);
}

http_response_code(400);
exit('Unsupported download type.');
