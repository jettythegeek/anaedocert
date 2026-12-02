<?php

declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

use App\Auth;
use App\CertificateRenderer;
use App\CertificateRepository;

$cert = null;

if (isset($_GET['id']) && $_GET['id'] !== '') {
    if (!Auth::check()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Forbidden: Admin authentication required.');
    }

    $id = (int) $_GET['id'];
    if ($id <= 0) {
        http_response_code(404);
        exit('Certificate not found.');
    }

    $cert = CertificateRepository::findById($id);
    if (!$cert) {
        http_response_code(404);
        exit('Certificate not found.');
    }
} elseif (isset($_GET['cert']) && trim((string) $_GET['cert']) !== '') {
    $certNo = trim((string) $_GET['cert']);
    $cert = CertificateRepository::findByNumber($certNo);
    if (!$cert || ($cert['status'] ?? '') !== 'active') {
        http_response_code(404);
        exit('Certificate not found.');
    }
} else {
    http_response_code(400);
    exit('Missing certificate identifier.');
}

$force = Auth::check() && isset($_GET['refresh']) && $_GET['refresh'] === '1';
$pngPath = CertificateRenderer::renderPng($cert, $force);

if (!is_file($pngPath)) {
    http_response_code(500);
    exit('Unable to render certificate image.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$isThumb = isset($_GET['thumb']) && (string) $_GET['thumb'] === '1';

header('Content-Type: image/png');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . slugify_filename(str_replace('/', '-', (string) $cert['certificate_number'])) . '.png"');

if ($isThumb) {
    $src = imagecreatefrompng($pngPath);
    if ($src === false) {
        http_response_code(500);
        exit;
    }

    $origW = imagesx($src);
    $origH = imagesy($src);
    $targetW = 1400;
    $targetH = max(1, (int) round($origH * ($targetW / max(1, $origW))));

    $thumb = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    imagecopyresampled($thumb, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
    unset($src);

    imagepng($thumb, null, 6);
    unset($thumb);
    exit;
}

$size = filesize($pngPath);
if ($size !== false) {
    header('Content-Length: ' . $size);
}
readfile($pngPath);
exit;
