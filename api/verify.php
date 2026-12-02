<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\CertificateNumberService;
use App\CertificateRepository;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$rawBody = '';
$jsonBody = [];
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && stripos($contentType, 'application/json') !== false) {
    $rawBody = (string) file_get_contents('php://input');
    if ($rawBody !== '') {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            $jsonBody = $decoded;
        }
    }
}

$rawCert = (string) ($jsonBody['cert'] ?? $_POST['cert'] ?? $_GET['cert'] ?? '');
$rawCert = trim($rawCert);
if (str_contains($rawCert, '%')) {
    $rawCert = rawurldecode($rawCert);
}

$rawMethod = strtolower(trim((string) ($jsonBody['method'] ?? $_POST['method'] ?? $_GET['method'] ?? 'manual')));
$method = in_array($rawMethod, ['manual', 'qr', 'direct'], true) ? $rawMethod : 'manual';

$normalized = CertificateNumberService::normalize($rawCert);

if ($normalized === '') {
    json_response([
        'found' => false,
        'status' => 'not_found',
        'queried' => '',
        'message' => 'Please enter a valid certificate or registration number.',
    ], 400);
}

try {
    $cert = CertificateRepository::findByNumber($normalized);
    CertificateRepository::logVerification(
        $cert !== null ? (int) $cert['id'] : null,
        $rawCert,
        $method,
        $cert !== null
    );

    if ($cert === null) {
        json_response([
            'found' => false,
            'status' => 'not_found',
            'queried' => $normalized,
            'message' => 'No certificate matching that number was found in our official registry.',
        ]);
    }

    $status = (string) ($cert['status'] ?? 'active');
    $isActive = $status === 'active';
    $previewUrl = $isActive
        ? 'cert-preview.php?cert=' . rawurlencode((string) $cert['certificate_number']) . '&thumb=1'
        : null;

    json_response([
        'found' => true,
        'status' => $status,
        'certificate' => [
            'certificate_number' => (string) $cert['certificate_number'],
            'student_name' => (string) $cert['student_name'],
            'course_name' => (string) $cert['course_name'],
            'study_center_name' => (string) $cert['study_center_name'],
            'study_center_code' => (string) $cert['study_center_code'],
            'training_duration' => (string) $cert['training_duration'],
            'award_date' => (string) $cert['award_date'],
            'award_date_formatted' => format_award_date((string) $cert['award_date']),
            'award_year' => (int) $cert['award_year'],
            'cohort_name' => ($cert['cohort_name'] ?? '') !== '' ? (string) $cert['cohort_name'] : null,
            'status' => $status,
            'revoked_reason' => ($cert['revoked_reason'] ?? '') !== '' ? (string) $cert['revoked_reason'] : null,
            'revoked_at' => ($cert['revoked_at'] ?? '') !== '' ? (string) $cert['revoked_at'] : null,
            'verification_count' => ((int) ($cert['verification_count'] ?? 0)) + 1,
            'preview_url' => $previewUrl,
        ],
    ]);
} catch (\Throwable $e) {
    json_response([
        'found' => false,
        'status' => 'error',
        'queried' => $normalized,
        'message' => APP_DEBUG
            ? 'Verification lookup failed: ' . $e->getMessage()
            : 'Unable to verify certificate right now. Please try again shortly.',
    ], 500);
}
