<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

final class ExcelImportService
{
    private const STUDENT_HEADERS = [
        'student name',
        'name',
        'full name',
        'trainee name',
        'student',
        'trainee',
    ];

    private const COURSE_HEADERS = [
        'course',
        'course name',
        'program',
        'programme',
        'training',
    ];

    private const CENTER_HEADERS = [
        'study center',
        'study centre',
        'center',
        'centre',
        'location',
    ];

    private const CERT_NO_HEADERS = [
        'certificate no',
        'certificate no (optional)',
        'cert no',
        'certificate number',
        'reg no',
        'registration number',
        'reg number',
    ];

    /**
     * Parses an uploaded Excel (.xlsx/.xls) or CSV (.csv) spreadsheet of student rows.
     *
     * @return array{
     *   rows: array<int, array<string, mixed>>,
     *   summary: array{total: int, valid: int, flagged: int},
     *   headers_found: array<int, string>
     * }
     */
    public static function parseFile(string $filePath, string $originalName = ''): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Uploaded spreadsheet file could not be read.');
        }

        $ext = strtolower(pathinfo($originalName !== '' ? $originalName : $filePath, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $reader = new Csv();
            $reader->setInputEncoding('UTF-8');
            $reader->setDelimiter(self::detectCsvDelimiter($filePath));
            $spreadsheet = $reader->load($filePath);
        } else {
            try {
                $spreadsheet = IOFactory::load($filePath);
            } catch (\Throwable $e) {
                throw new InvalidArgumentException('Unable to parse uploaded file. Please upload a valid .xlsx, .xls, or .csv file.');
            }
        }

        $sheet = $spreadsheet->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, true, false);

        // Locate header row (first non-empty row)
        $headerRowIndex = null;
        $rawHeaders = [];
        foreach ($rawRows as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $nonEmpty = false;
            foreach ($row as $cell) {
                if (trim((string) ($cell ?? '')) !== '') {
                    $nonEmpty = true;
                    break;
                }
            }
            if ($nonEmpty) {
                $headerRowIndex = $idx;
                $rawHeaders = $row;
                break;
            }
        }

        if ($headerRowIndex === null) {
            throw new InvalidArgumentException('The uploaded spreadsheet is empty.');
        }

        $headersFound = [];
        $colMap = [
            'student_name'   => null,
            'course'         => null,
            'study_center'   => null,
            'custom_cert_no' => null,
        ];

        foreach ($rawHeaders as $colIdx => $cellVal) {
            $clean = self::cleanCellText($cellVal);
            if ($clean === '') {
                continue;
            }
            $headersFound[] = $clean;
            $norm = self::normalizeHeader($clean);

            if ($colMap['student_name'] === null && in_array($norm, self::STUDENT_HEADERS, true)) {
                $colMap['student_name'] = (int) $colIdx;
            } elseif ($colMap['course'] === null && in_array($norm, self::COURSE_HEADERS, true)) {
                $colMap['course'] = (int) $colIdx;
            } elseif ($colMap['study_center'] === null && in_array($norm, self::CENTER_HEADERS, true)) {
                $colMap['study_center'] = (int) $colIdx;
            } elseif ($colMap['custom_cert_no'] === null && in_array($norm, self::CERT_NO_HEADERS, true)) {
                $colMap['custom_cert_no'] = (int) $colIdx;
            }
        }

        if ($colMap['student_name'] === null && $colMap['course'] === null && $colMap['study_center'] === null) {
            throw new InvalidArgumentException(
                'Could not find expected columns (Student Name, Course, Study Center). Please use the sample template.'
            );
        }

        // Load active courses & study centers from DB
        $courses = Database::fetchAll('SELECT id, name, code, default_duration FROM courses WHERE is_active = 1 ORDER BY id ASC');
        $centers = Database::fetchAll('SELECT id, name, code, location FROM study_centers WHERE is_active = 1 ORDER BY id ASC');

        $courseLookup = [];
        foreach ($courses as $course) {
            $nameKey = mb_strtolower(trim((string) $course['name']), 'UTF-8');
            $courseLookup[$nameKey] = $course;
            $codeKey = mb_strtolower(trim((string) ($course['code'] ?? '')), 'UTF-8');
            if ($codeKey !== '') {
                $courseLookup[$codeKey] = $course;
            }
        }

        $centerLookup = [];
        foreach ($centers as $center) {
            $nameKey = mb_strtolower(trim((string) $center['name']), 'UTF-8');
            $centerLookup[$nameKey] = $center;
            $codeKey = mb_strtolower(trim((string) ($center['code'] ?? '')), 'UTF-8');
            if ($codeKey !== '') {
                $centerLookup[$codeKey] = $center;
            }
        }

        // Collect all non-empty custom cert numbers to check DB collisions in one query
        $candidateCertNos = [];
        $totalRows = count($rawRows);
        for ($i = $headerRowIndex + 1; $i < $totalRows; $i++) {
            $row = $rawRows[$i] ?? [];
            if (!is_array($row) || $colMap['custom_cert_no'] === null) {
                continue;
            }
            $rawCert = self::cleanCellText($row[$colMap['custom_cert_no']] ?? '');
            if ($rawCert !== '') {
                $candidateCertNos[] = CertificateNumberService::normalize($rawCert);
            }
        }

        $existingCertMap = [];
        $uniqueCandidates = array_values(array_unique(array_filter($candidateCertNos)));
        if ($uniqueCandidates !== []) {
            $placeholders = implode(',', array_fill(0, count($uniqueCandidates), '?'));
            $existingRows = Database::fetchAll(
                "SELECT certificate_number FROM certificates WHERE certificate_number IN ({$placeholders})",
                $uniqueCandidates
            );
            foreach ($existingRows as $er) {
                $existingCertMap[CertificateNumberService::normalize((string) $er['certificate_number'])] = true;
            }
        }

        $parsedRows = [];
        $seenCustomNos = [];
        $validCount = 0;
        $flaggedCount = 0;

        for ($i = $headerRowIndex + 1; $i < $totalRows; $i++) {
            $row = $rawRows[$i] ?? [];
            if (!is_array($row)) {
                continue;
            }

            $studentName = $colMap['student_name'] !== null
                ? self::cleanCellText($row[$colMap['student_name']] ?? '')
                : '';
            $courseInput = $colMap['course'] !== null
                ? self::cleanCellText($row[$colMap['course']] ?? '')
                : '';
            $centerInput = $colMap['study_center'] !== null
                ? self::cleanCellText($row[$colMap['study_center']] ?? '')
                : '';
            $customCertRaw = $colMap['custom_cert_no'] !== null
                ? self::cleanCellText($row[$colMap['custom_cert_no']] ?? '')
                : '';

            // Skip completely blank rows
            if ($studentName === '' && $courseInput === '' && $centerInput === '' && $customCertRaw === '') {
                continue;
            }

            $errors = [];

            if ($studentName === '') {
                $errors[] = 'Student name is required.';
            }

            $matchedCourse = null;
            if ($courseInput === '') {
                $errors[] = 'Course is required.';
            } else {
                $cKey = mb_strtolower($courseInput, 'UTF-8');
                if (isset($courseLookup[$cKey])) {
                    $matchedCourse = $courseLookup[$cKey];
                } else {
                    $errors[] = "Unrecognized course: \"{$courseInput}\".";
                }
            }

            $matchedCenter = null;
            if ($centerInput === '') {
                $errors[] = 'Study center is required.';
            } else {
                $scKey = mb_strtolower($centerInput, 'UTF-8');
                if (isset($centerLookup[$scKey])) {
                    $matchedCenter = $centerLookup[$scKey];
                } else {
                    $errors[] = "Unrecognized study center: \"{$centerInput}\".";
                }
            }

            $normCertNo = '';
            if ($customCertRaw !== '') {
                $normCertNo = CertificateNumberService::normalize($customCertRaw);
                if (isset($existingCertMap[$normCertNo])) {
                    $errors[] = "Certificate number {$normCertNo} already exists in the system.";
                }
                if (isset($seenCustomNos[$normCertNo])) {
                    $errors[] = "Duplicate certificate number {$normCertNo} in uploaded file.";
                }
                $seenCustomNos[$normCertNo] = true;
            }

            $isValid = $errors === [];
            if ($isValid) {
                $validCount++;
            } else {
                $flaggedCount++;
            }

            $parsedRows[] = [
                'row_number'         => $i + 1, // 1-based Excel row number
                'student_name'       => $studentName,
                'course_input'       => $courseInput,
                'course_id'          => $matchedCourse !== null ? (int) $matchedCourse['id'] : null,
                'course_name'        => $matchedCourse !== null ? (string) $matchedCourse['name'] : $courseInput,
                'study_center_input' => $centerInput,
                'study_center_id'    => $matchedCenter !== null ? (int) $matchedCenter['id'] : null,
                'study_center_name'  => $matchedCenter !== null ? (string) $matchedCenter['name'] : $centerInput,
                'study_center_code'  => $matchedCenter !== null ? (string) $matchedCenter['code'] : '',
                'custom_cert_no'     => $normCertNo,
                'status'             => $isValid ? 'valid' : 'flagged',
                'errors'             => $errors,
            ];
        }

        return [
            'rows' => $parsedRows,
            'summary' => [
                'total'   => count($parsedRows),
                'valid'   => $validCount,
                'flagged' => $flaggedCount,
            ],
            'headers_found' => $headersFound,
        ];
    }

    /**
     * Generates a styled two-sheet .xlsx upload template in TMP_PATH.
     */
    public static function generateSampleXlsx(array $courses, array $centers): string
    {
        if (!is_dir(TMP_PATH) && !mkdir(TMP_PATH, 0775, true) && !is_dir(TMP_PATH)) {
            throw new RuntimeException('Unable to create temporary directory.');
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('GLAD Solar & CCTV Academy')
            ->setTitle('GLAD Academy Certificate Upload Template');

        // Sheet 1: Students Upload
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Students Upload');

        $headers = ['Student Name', 'Course', 'Study Center', 'Certificate No (Optional)'];
        foreach ($headers as $idx => $title) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet1->setCellValue($col . '1', $title);
        }

        $headerStyle = [
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size'  => 11,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1F1F8A'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => '151560'],
                ],
            ],
        ];
        $sheet1->getStyle('A1:D1')->applyFromArray($headerStyle);
        $sheet1->getRowDimension(1)->setRowHeight(28);
        $sheet1->freezePane('A2');

        $courseNames = array_values(array_filter(array_map(
            static fn (array $c): string => trim((string) ($c['name'] ?? '')),
            $courses
        )));
        if ($courseNames === []) {
            $courseNames = [
                'Solar Power & Inverter Installation',
                'CCTV & Security Surveillance Systems',
                'Solar Power & CCTV Installation',
            ];
        }

        $centerNames = self::preferredSampleCenters($centers);
        $year = date('Y');
        $sampleRows = [
            [
                'Chukwuemeka Okafor',
                $courseNames[0],
                $centerNames[0],
                '',
            ],
            [
                'Ngozi Blessing Eze',
                $courseNames[1 % count($courseNames)],
                $centerNames[1 % count($centerNames)],
                '',
            ],
            [
                'Ibrahim Musa Adeyemi',
                $courseNames[2 % count($courseNames)],
                $centerNames[2 % count($centerNames)],
                'GSOW/00099/' . $year,
            ],
        ];

        foreach ($sampleRows as $rowOffset => $sample) {
            $r = $rowOffset + 2;
            $sheet1->setCellValue("A{$r}", $sample[0]);
            $sheet1->setCellValue("B{$r}", $sample[1]);
            $sheet1->setCellValue("C{$r}", $sample[2]);
            $sheet1->setCellValueExplicit("D{$r}", $sample[3], DataType::TYPE_STRING);
            $sheet1->getRowDimension($r)->setRowHeight(22);
        }

        $sheet1->getStyle('A2:D4')->applyFromArray([
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'D9DEE8'],
                ],
            ],
        ]);

        foreach (['A', 'B', 'C', 'D'] as $col) {
            $sheet1->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Valid Reference Values
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Valid Reference Values');

        $sheet2->setCellValue('A1', 'Active Courses');
        $sheet2->mergeCells('A1:C1');
        $sheet2->getStyle('A1:C1')->applyFromArray($headerStyle);
        $sheet2->getRowDimension(1)->setRowHeight(26);

        $subHeaderStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => '1F1F8A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EEF1FA']],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'D0D7E5'],
                ],
            ],
        ];

        $sheet2->setCellValue('A2', 'Course Name');
        $sheet2->setCellValue('B2', 'Course Code');
        $sheet2->setCellValue('C2', 'Default Duration');
        $sheet2->getStyle('A2:C2')->applyFromArray($subHeaderStyle);
        $sheet2->getRowDimension(2)->setRowHeight(22);

        $rowCursor = 3;
        foreach ($courses as $course) {
            $sheet2->setCellValue("A{$rowCursor}", (string) ($course['name'] ?? ''));
            $sheet2->setCellValue("B{$rowCursor}", (string) ($course['code'] ?? ''));
            $sheet2->setCellValue("C{$rowCursor}", (string) ($course['default_duration'] ?? ''));
            $rowCursor++;
        }

        $rowCursor += 1;
        $sheet2->setCellValue("A{$rowCursor}", 'Active Study Centers');
        $sheet2->mergeCells("A{$rowCursor}:C{$rowCursor}");
        $sheet2->getStyle("A{$rowCursor}:C{$rowCursor}")->applyFromArray($headerStyle);
        $sheet2->getRowDimension($rowCursor)->setRowHeight(26);

        $rowCursor++;
        $sheet2->setCellValue("A{$rowCursor}", 'Study Center Name');
        $sheet2->setCellValue("B{$rowCursor}", 'Center Code');
        $sheet2->setCellValue("C{$rowCursor}", 'Location');
        $sheet2->getStyle("A{$rowCursor}:C{$rowCursor}")->applyFromArray($subHeaderStyle);
        $sheet2->getRowDimension($rowCursor)->setRowHeight(22);

        $rowCursor++;
        foreach ($centers as $center) {
            $sheet2->setCellValue("A{$rowCursor}", (string) ($center['name'] ?? ''));
            $sheet2->setCellValue("B{$rowCursor}", (string) ($center['code'] ?? ''));
            $sheet2->setCellValue("C{$rowCursor}", (string) ($center['location'] ?? ''));
            $rowCursor++;
        }

        foreach (['A', 'B', 'C'] as $col) {
            $sheet2->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $outPath = TMP_PATH . '/sample_template_' . bin2hex(random_bytes(8)) . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($outPath);

        if (!is_file($outPath)) {
            throw new RuntimeException('Failed to generate sample Excel template.');
        }

        return $outPath;
    }

    /**
     * @param array<int, array<string, mixed>> $centers
     * @return string[]
     */
    private static function preferredSampleCenters(array $centers): array
    {
        $available = [];
        foreach ($centers as $c) {
            $name = trim((string) ($c['name'] ?? ''));
            if ($name !== '') {
                $available[mb_strtolower($name, 'UTF-8')] = $name;
            }
        }

        $preferred = [];
        foreach (['umuahia', 'nnewi', 'owerri'] as $target) {
            if (isset($available[$target])) {
                $preferred[] = $available[$target];
            }
        }
        foreach ($available as $name) {
            if (!in_array($name, $preferred, true)) {
                $preferred[] = $name;
            }
        }

        return $preferred !== [] ? $preferred : ['Umuahia', 'Nnewi', 'Owerri'];
    }

    private static function cleanCellText(mixed $val): string
    {
        $str = (string) ($val ?? '');
        $str = preg_replace('/^\x{FEFF}/u', '', $str) ?? $str;
        $str = preg_replace('/[\r\n\t]+/u', ' ', $str) ?? $str;
        return trim($str);
    }

    private static function normalizeHeader(string $header): string
    {
        $h = mb_strtolower(trim($header), 'UTF-8');
        $h = str_replace(['_', '-', '*'], [' ', ' ', ''], $h);
        $h = preg_replace('/\s+/', ' ', $h) ?? $h;
        return trim($h);
    }

    private static function detectCsvDelimiter(string $filePath): string
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            return ',';
        }
        $firstLine = (string) fgets($handle, 8192);
        fclose($handle);

        $counts = [
            ','  => substr_count($firstLine, ','),
            ';'  => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
        ];
        arsort($counts);
        $best = (string) array_key_first($counts);
        return ($counts[$best] ?? 0) > 0 ? $best : ',';
    }
}
