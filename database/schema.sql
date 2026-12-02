-- GLAD Solar & CCTV Academy — Certificate Verification Portal Schema
-- Compatible with MySQL 8.x and MariaDB 10.4+ (Hostinger hPanel ready)

SET NAMES utf8mb4;
SET time_zone = '+01:00';

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS study_centers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    code VARCHAR(32) NOT NULL UNIQUE,
    location VARCHAR(255) NULL,
    next_sequence INT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL UNIQUE,
    code VARCHAR(40) NULL,
    default_duration VARCHAR(100) NOT NULL DEFAULT 'four (4) months',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cohorts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    award_date DATE NULL,
    training_duration VARCHAR(100) NOT NULL DEFAULT 'four (4) months',
    study_center_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cohorts_center FOREIGN KEY (study_center_id) REFERENCES study_centers(id) ON DELETE SET NULL,
    CONSTRAINT fk_cohorts_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_cohorts_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    certificate_number VARCHAR(64) NOT NULL UNIQUE,
    sequence_number INT UNSIGNED NOT NULL DEFAULT 0,
    award_year SMALLINT UNSIGNED NOT NULL,
    student_name VARCHAR(190) NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    study_center_id INT UNSIGNED NOT NULL,
    cohort_id INT UNSIGNED NULL,
    training_duration VARCHAR(100) NOT NULL DEFAULT 'four (4) months',
    award_date DATE NOT NULL,
    status ENUM('active', 'revoked') NOT NULL DEFAULT 'active',
    revoked_reason VARCHAR(255) NULL,
    revoked_at DATETIME NULL,
    issued_by INT UNSIGNED NULL,
    verification_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_verified_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cert_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cert_center FOREIGN KEY (study_center_id) REFERENCES study_centers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cert_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE SET NULL,
    CONSTRAINT fk_cert_admin FOREIGN KEY (issued_by) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_cert_seq (study_center_id, award_year, sequence_number),
    INDEX idx_cert_cohort (cohort_id),
    INDEX idx_cert_student (student_name),
    INDEX idx_cert_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS verification_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    certificate_id INT UNSIGNED NULL,
    queried_number VARCHAR(100) NOT NULL,
    method ENUM('manual', 'qr', 'direct') NOT NULL DEFAULT 'manual',
    found TINYINT(1) NOT NULL DEFAULT 0,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    verified_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vlog_cert FOREIGN KEY (certificate_id) REFERENCES certificates(id) ON DELETE SET NULL,
    INDEX idx_vlog_time (verified_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
