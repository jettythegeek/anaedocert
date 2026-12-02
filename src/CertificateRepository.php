<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;

final class CertificateRepository
{
    private const BASE_SELECT = <<<'SQL'
        SELECT
            c.*,
            cr.name AS course_name,
            cr.code AS course_code,
            sc.name AS study_center_name,
            sc.code AS study_center_code,
            sc.location AS study_center_location,
            co.name AS cohort_name,
            a.name AS issued_by_name
        FROM certificates c
        INNER JOIN courses cr ON cr.id = c.course_id
        INNER JOIN study_centers sc ON sc.id = c.study_center_id
        LEFT JOIN cohorts co ON co.id = c.cohort_id
        LEFT JOIN admins a ON a.id = c.issued_by
    SQL;

    public static function findById(int $id): ?array
    {
        return Database::fetchOne(self::BASE_SELECT . ' WHERE c.id = ? LIMIT 1', [$id]);
    }

    public static function findByNumber(string $certNo): ?array
    {
        $normalized = CertificateNumberService::normalize($certNo);
        if ($normalized === '') {
            return null;
        }
        return Database::fetchOne(self::BASE_SELECT . ' WHERE c.certificate_number = ? LIMIT 1', [$normalized]);
    }

    public static function findByIds(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        return Database::fetchAll(
            self::BASE_SELECT . " WHERE c.id IN ({$placeholders}) ORDER BY c.id ASC",
            $cleanIds
        );
    }

    public static function findByCohort(int $cohortId): array
    {
        return Database::fetchAll(
            self::BASE_SELECT . ' WHERE c.cohort_id = ? ORDER BY c.id ASC',
            [$cohortId]
        );
    }

    public static function search(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(c.certificate_number LIKE ? OR c.student_name LIKE ? OR cr.name LIKE ? OR sc.name LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        if (!empty($filters['cohort_id'])) {
            $where[] = 'c.cohort_id = ?';
            $params[] = (int) $filters['cohort_id'];
        }
        if (!empty($filters['study_center_id'])) {
            $where[] = 'c.study_center_id = ?';
            $params[] = (int) $filters['study_center_id'];
        }
        if (!empty($filters['course_id'])) {
            $where[] = 'c.course_id = ?';
            $params[] = (int) $filters['course_id'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['active', 'revoked'], true)) {
            $where[] = 'c.status = ?';
            $params[] = $filters['status'];
        }

        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $countRow = Database::fetchOne(
            'SELECT COUNT(*) AS total FROM certificates c INNER JOIN courses cr ON cr.id = c.course_id INNER JOIN study_centers sc ON sc.id = c.study_center_id' . $whereSql,
            $params
        );
        $total = (int) ($countRow['total'] ?? 0);
        $perPage = max(1, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $items = Database::fetchAll(
            self::BASE_SELECT . $whereSql . " ORDER BY c.created_at DESC, c.id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public static function issueSingle(array $data, int $adminId): array
    {
        $studentName = trim((string) ($data['student_name'] ?? ''));
        $courseId = (int) ($data['course_id'] ?? 0);
        $studyCenterId = (int) ($data['study_center_id'] ?? 0);
        $awardDate = trim((string) ($data['award_date'] ?? ''));
        $duration = trim((string) ($data['training_duration'] ?? ''));
        $customCertNo = CertificateNumberService::normalize((string) ($data['custom_cert_no'] ?? ''));

        if ($studentName === '') {
            throw new InvalidArgumentException('Student name is required.');
        }
        if ($courseId <= 0 || $studyCenterId <= 0) {
            throw new InvalidArgumentException('Valid course and study center are required.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $awardDate)) {
            throw new InvalidArgumentException('Valid award date is required.');
        }
        if ($duration === '') {
            $duration = Settings::get('default_duration', 'four (4) months');
        }

        $awardYear = (int) substr($awardDate, 0, 4);

        return Database::transaction(function () use (
            $data,
            $studentName,
            $courseId,
            $studyCenterId,
            $awardDate,
            $awardYear,
            $duration,
            $customCertNo,
            $adminId
        ): array {
            $cohortId = self::resolveCohortId($data, $awardDate, $duration, $studyCenterId, $adminId);

            if ($customCertNo !== '') {
                $exists = Database::fetchOne('SELECT id FROM certificates WHERE certificate_number = ? LIMIT 1', [$customCertNo]);
                if ($exists) {
                    throw new InvalidArgumentException("Certificate number {$customCertNo} already exists.");
                }
                $parsed = CertificateNumberService::parseNumber($customCertNo);
                $seqNo = $parsed ? (int) $parsed['sequence_number'] : 0;
                $certNo = $customCertNo;
            } else {
                $alloc = CertificateNumberService::allocateNext($studyCenterId, $awardYear);
                $certNo = $alloc['certificate_number'];
                $seqNo = $alloc['sequence_number'];
            }

            Database::execute(
                'INSERT INTO certificates (certificate_number, sequence_number, award_year, student_name, course_id, study_center_id, cohort_id, training_duration, award_date, status, issued_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $certNo,
                    $seqNo,
                    $awardYear,
                    $studentName,
                    $courseId,
                    $studyCenterId,
                    $cohortId,
                    $duration,
                    $awardDate,
                    'active',
                    $adminId,
                ]
            );

            $id = Database::lastInsertId();
            return self::findById($id) ?? [];
        });
    }

    public static function issueBulk(array $rows, array $batchOptions, int $adminId): array
    {
        if ($rows === []) {
            throw new InvalidArgumentException('No student rows provided for bulk issuance.');
        }

        $awardDate = trim((string) ($batchOptions['award_date'] ?? ''));
        $duration = trim((string) ($batchOptions['training_duration'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $awardDate)) {
            throw new InvalidArgumentException('Valid award date is required.');
        }
        if ($duration === '') {
            $duration = Settings::get('default_duration', 'four (4) months');
        }
        $awardYear = (int) substr($awardDate, 0, 4);

        return Database::transaction(function () use ($rows, $batchOptions, $awardDate, $awardYear, $duration, $adminId): array {
            // Determine if all rows share one study center for cohort metadata
            $centerIds = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['study_center_id'], $rows)));
            $cohortCenterId = count($centerIds) === 1 ? $centerIds[0] : null;

            $cohortId = self::resolveCohortId($batchOptions, $awardDate, $duration, $cohortCenterId, $adminId);
            $cohortName = null;
            if ($cohortId !== null) {
                $cRow = Database::fetchOne('SELECT name FROM cohorts WHERE id = ?', [$cohortId]);
                $cohortName = $cRow['name'] ?? null;
            }

            $issuedIds = [];
            $seenCustom = [];

            foreach ($rows as $idx => $row) {
                $rowLabel = 'Row #' . ($idx + 1);
                $studentName = trim((string) ($row['student_name'] ?? ''));
                $courseId = (int) ($row['course_id'] ?? 0);
                $studyCenterId = (int) ($row['study_center_id'] ?? 0);
                $customCertNo = CertificateNumberService::normalize((string) ($row['custom_cert_no'] ?? ''));

                if ($studentName === '' || $courseId <= 0 || $studyCenterId <= 0) {
                    throw new InvalidArgumentException("{$rowLabel} is missing required student name, course, or study center.");
                }

                if ($customCertNo !== '') {
                    if (isset($seenCustom[$customCertNo])) {
                        throw new InvalidArgumentException("Duplicate certificate number {$customCertNo} found in upload.");
                    }
                    $seenCustom[$customCertNo] = true;
                    $exists = Database::fetchOne('SELECT id FROM certificates WHERE certificate_number = ? LIMIT 1', [$customCertNo]);
                    if ($exists) {
                        throw new InvalidArgumentException("Certificate number {$customCertNo} already exists in the system.");
                    }
                    $parsed = CertificateNumberService::parseNumber($customCertNo);
                    $seqNo = $parsed ? (int) $parsed['sequence_number'] : 0;
                    $certNo = $customCertNo;
                } else {
                    $alloc = CertificateNumberService::allocateNext($studyCenterId, $awardYear);
                    $certNo = $alloc['certificate_number'];
                    $seqNo = $alloc['sequence_number'];
                }

                Database::execute(
                    'INSERT INTO certificates (certificate_number, sequence_number, award_year, student_name, course_id, study_center_id, cohort_id, training_duration, award_date, status, issued_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $certNo,
                        $seqNo,
                        $awardYear,
                        $studentName,
                        $courseId,
                        $studyCenterId,
                        $cohortId,
                        $duration,
                        $awardDate,
                        'active',
                        $adminId,
                    ]
                );
                $issuedIds[] = Database::lastInsertId();
            }

            return [
                'cohort_id' => $cohortId,
                'cohort_name' => $cohortName,
                'issued_count' => count($issuedIds),
                'certificates' => self::findByIds($issuedIds),
            ];
        });
    }

    public static function update(int $id, array $data): bool
    {
        $existing = self::findById($id);
        if (!$existing) {
            return false;
        }

        $studentName = trim((string) ($data['student_name'] ?? $existing['student_name']));
        $courseId = (int) ($data['course_id'] ?? $existing['course_id']);
        $studyCenterId = (int) ($data['study_center_id'] ?? $existing['study_center_id']);
        $duration = trim((string) ($data['training_duration'] ?? $existing['training_duration']));
        $awardDate = trim((string) ($data['award_date'] ?? $existing['award_date']));
        $cohortId = isset($data['cohort_id']) && $data['cohort_id'] !== '' ? (int) $data['cohort_id'] : null;

        if ($studentName === '' || $courseId <= 0 || $studyCenterId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $awardDate)) {
            throw new InvalidArgumentException('Invalid certificate update fields provided.');
        }

        $awardYear = (int) substr($awardDate, 0, 4);

        Database::execute(
            'UPDATE certificates SET student_name = ?, course_id = ?, study_center_id = ?, cohort_id = ?, training_duration = ?, award_date = ?, award_year = ? WHERE id = ?',
            [$studentName, $courseId, $studyCenterId, $cohortId, $duration, $awardDate, $awardYear, $id]
        );

        if (class_exists(CertificateRenderer::class)) {
            CertificateRenderer::invalidateCache($id);
        } else {
            @unlink(CERT_CACHE_PATH . "/cert_{$id}.png");
            @unlink(CERT_CACHE_PATH . "/cert_{$id}.pdf");
        }

        return true;
    }

    public static function revoke(int $id, string $reason = ''): bool
    {
        return Database::execute(
            "UPDATE certificates SET status = 'revoked', revoked_reason = ?, revoked_at = NOW() WHERE id = ?",
            [trim($reason) !== '' ? trim($reason) : null, $id]
        ) > 0;
    }

    public static function reinstate(int $id): bool
    {
        return Database::execute(
            "UPDATE certificates SET status = 'active', revoked_reason = NULL, revoked_at = NULL WHERE id = ?",
            [$id]
        ) > 0;
    }

    public static function delete(int $id): bool
    {
        $deleted = Database::execute('DELETE FROM certificates WHERE id = ?', [$id]) > 0;
        if ($deleted) {
            @unlink(CERT_CACHE_PATH . "/cert_{$id}.png");
            @unlink(CERT_CACHE_PATH . "/cert_{$id}.pdf");
        }
        return $deleted;
    }

    public static function logVerification(?int $certId, string $queried, string $method, bool $found): void
    {
        $safeMethod = in_array($method, ['manual', 'qr', 'direct'], true) ? $method : 'manual';
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        Database::execute(
            'INSERT INTO verification_logs (certificate_id, queried_number, method, found, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)',
            [$certId, substr(trim($queried), 0, 100), $safeMethod, $found ? 1 : 0, $ip, $ua]
        );

        if ($certId !== null && $found) {
            Database::execute(
                'UPDATE certificates SET verification_count = verification_count + 1, last_verified_at = NOW() WHERE id = ?',
                [$certId]
            );
        }
    }

    public static function dashboardStats(): array
    {
        $counts = Database::fetchOne(<<<'SQL'
            SELECT
                COUNT(*) AS total_certificates,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_certificates,
                SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) AS revoked_certificates,
                COALESCE(SUM(verification_count), 0) AS total_verifications
            FROM certificates
        SQL);

        $cohortsCount = (int) (Database::fetchOne('SELECT COUNT(*) AS c FROM cohorts')['c'] ?? 0);
        $coursesCount = (int) (Database::fetchOne('SELECT COUNT(*) AS c FROM courses WHERE is_active = 1')['c'] ?? 0);
        $centersCount = (int) (Database::fetchOne('SELECT COUNT(*) AS c FROM study_centers WHERE is_active = 1')['c'] ?? 0);

        $recentCohorts = Database::fetchAll(<<<'SQL'
            SELECT co.*, sc.name AS study_center_name, COUNT(c.id) AS cert_count
            FROM cohorts co
            LEFT JOIN study_centers sc ON sc.id = co.study_center_id
            LEFT JOIN certificates c ON c.cohort_id = co.id
            GROUP BY co.id
            ORDER BY co.created_at DESC, co.id DESC
            LIMIT 5
        SQL);

        $recentCertificates = Database::fetchAll(
            self::BASE_SELECT . ' ORDER BY c.created_at DESC, c.id DESC LIMIT 8'
        );

        return [
            'total_certificates' => (int) ($counts['total_certificates'] ?? 0),
            'active_certificates' => (int) ($counts['active_certificates'] ?? 0),
            'revoked_certificates' => (int) ($counts['revoked_certificates'] ?? 0),
            'total_verifications' => (int) ($counts['total_verifications'] ?? 0),
            'cohorts_count' => $cohortsCount,
            'courses_count' => $coursesCount,
            'centers_count' => $centersCount,
            'recent_cohorts' => $recentCohorts,
            'recent_certificates' => $recentCertificates,
        ];
    }

    private static function resolveCohortId(
        array $options,
        string $awardDate,
        string $duration,
        ?int $studyCenterId,
        int $adminId
    ): ?int {
        $mode = (string) ($options['cohort_mode'] ?? '');
        if ($mode === 'none') {
            return null;
        }
        if ($mode === 'new' || !empty($options['new_cohort_name'])) {
            $name = trim((string) ($options['new_cohort_name'] ?? ''));
            if ($name === '') {
                return null;
            }
            $desc = trim((string) ($options['new_cohort_description'] ?? ''));
            Database::execute(
                'INSERT INTO cohorts (name, description, award_date, training_duration, study_center_id, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$name, $desc !== '' ? $desc : null, $awardDate, $duration, $studyCenterId, $adminId]
            );
            return Database::lastInsertId();
        }
        if (!empty($options['cohort_id'])) {
            $cid = (int) $options['cohort_id'];
            return $cid > 0 ? $cid : null;
        }
        return null;
    }
}
