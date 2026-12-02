<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use App\Auth;
use App\Database;
use App\ExcelImportService;

Auth::requireAdmin();

$courses = Database::fetchAll(
    'SELECT id, name, code, default_duration FROM courses WHERE is_active = 1 ORDER BY id ASC'
);
$centers = Database::fetchAll(
    'SELECT id, name, code, location FROM study_centers WHERE is_active = 1 ORDER BY id ASC'
);

$tmpXlsx = ExcelImportService::generateSampleXlsx($courses, $centers);

if (!is_file($tmpXlsx)) {
    http_response_code(500);
    exit('Unable to generate sample template.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="GLAD-Certificate-Upload-Template.xlsx"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$size = filesize($tmpXlsx);
if ($size !== false) {
    header('Content-Length: ' . $size);
}

readfile($tmpXlsx);
@unlink($tmpXlsx);
exit;
