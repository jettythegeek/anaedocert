<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';
\App\Auth::requireAdmin();

$centerId = (int) ($_GET['study_center_id'] ?? 0);
if ($centerId <= 0) {
    json_response(['error' => 'A valid study_center_id is required.'], 400);
}

$awardDate = trim((string) ($_GET['award_date'] ?? date('Y-m-d')));
if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $awardDate, $matches)) {
    $year = (int) $matches[1];
} else {
    $year = (int) date('Y');
}

try {
    $preview = \App\CertificateNumberService::previewNext($centerId, $year);
    json_response($preview);
} catch (\InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 404);
}
