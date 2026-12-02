<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use RuntimeException;

final class CertificateNumberService
{
    public static function normalize(string $certNo): string
    {
        $clean = strtoupper(trim($certNo));
        $clean = preg_replace('/\s+/', '', $clean);
        return (string) $clean;
    }

    public static function format(string $centerCode, int $sequenceNumber, int $year): string
    {
        return sprintf('%s/%05d/%04d', strtoupper(trim($centerCode)), $sequenceNumber, $year);
    }

    public static function parseNumber(string $certNo): ?array
    {
        $norm = self::normalize($certNo);
        if (!preg_match('/^([A-Z0-9_-]{2,20})\/(\d{1,8})\/(\d{4})$/', $norm, $m)) {
            return null;
        }
        return [
            'certificate_number' => $norm,
            'center_code' => $m[1],
            'sequence_number' => (int) $m[2],
            'award_year' => (int) $m[3],
        ];
    }

    public static function previewNext(int $studyCenterId, int $awardYear): array
    {
        $center = Database::fetchOne(
            'SELECT id, name, code, next_sequence FROM study_centers WHERE id = ?',
            [$studyCenterId]
        );
        if (!$center) {
            throw new InvalidArgumentException('Selected study center was not found.');
        }

        $maxRow = Database::fetchOne(
            'SELECT COALESCE(MAX(sequence_number), 0) AS max_seq FROM certificates WHERE study_center_id = ? AND award_year = ?',
            [$studyCenterId, $awardYear]
        );
        $nextSeq = max(((int) ($maxRow['max_seq'] ?? 0)) + 1, (int) $center['next_sequence']);

        while (true) {
            $candidate = self::format($center['code'], $nextSeq, $awardYear);
            $exists = Database::fetchOne('SELECT id FROM certificates WHERE certificate_number = ? LIMIT 1', [$candidate]);
            if (!$exists) {
                break;
            }
            $nextSeq++;
        }

        return [
            'certificate_number' => self::format($center['code'], $nextSeq, $awardYear),
            'sequence_number' => $nextSeq,
            'award_year' => $awardYear,
            'center_code' => $center['code'],
            'center_name' => $center['name'],
        ];
    }

    /**
     * Must be called inside Database::transaction() so FOR UPDATE locks prevent duplicate sequences.
     */
    public static function allocateNext(int $studyCenterId, int $awardYear): array
    {
        $pdo = Database::pdo();
        if (!$pdo->inTransaction()) {
            throw new RuntimeException('allocateNext() must run inside a database transaction.');
        }

        $center = Database::fetchOne(
            'SELECT id, name, code, next_sequence FROM study_centers WHERE id = ? FOR UPDATE',
            [$studyCenterId]
        );
        if (!$center) {
            throw new InvalidArgumentException('Selected study center was not found.');
        }

        $maxRow = Database::fetchOne(
            'SELECT COALESCE(MAX(sequence_number), 0) AS max_seq FROM certificates WHERE study_center_id = ? AND award_year = ?',
            [$studyCenterId, $awardYear]
        );
        $nextSeq = max(((int) ($maxRow['max_seq'] ?? 0)) + 1, (int) $center['next_sequence']);

        while (true) {
            $candidate = self::format($center['code'], $nextSeq, $awardYear);
            $exists = Database::fetchOne('SELECT id FROM certificates WHERE certificate_number = ? LIMIT 1', [$candidate]);
            if (!$exists) {
                break;
            }
            $nextSeq++;
        }

        Database::execute(
            'UPDATE study_centers SET next_sequence = ? WHERE id = ?',
            [$nextSeq + 1, $studyCenterId]
        );

        return [
            'certificate_number' => self::format($center['code'], $nextSeq, $awardYear),
            'sequence_number' => $nextSeq,
            'award_year' => $awardYear,
            'center_code' => $center['code'],
            'center_name' => $center['name'],
        ];
    }
}
