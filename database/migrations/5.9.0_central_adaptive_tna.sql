-- COMPASS E-Detailer v5.9 centralized adaptive TNA records
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS tna_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, visit_record_id BIGINT UNSIGNED NULL, owner_user_id BIGINT UNSIGNED NULL,
 title VARCHAR(190) NOT NULL, company_name VARCHAR(190) NOT NULL DEFAULT '', representative VARCHAR(190) NOT NULL DEFAULT '',
 business_unit VARCHAR(80) NOT NULL DEFAULT '', industry VARCHAR(120) NOT NULL DEFAULT '', assessment_purpose VARCHAR(190) NOT NULL DEFAULT '',
 status ENUM('draft','for_review','approved','archived') NOT NULL DEFAULT 'draft', tna_json LONGTEXT NOT NULL, completion_pct TINYINT UNSIGNED NOT NULL DEFAULT 0,
 version INT UNSIGNED NOT NULL DEFAULT 1, approved_by_user_id BIGINT UNSIGNED NULL, approved_at DATETIME NULL, created_by_user_id BIGINT UNSIGNED NULL, updated_by_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, deleted_at DATETIME NULL, PRIMARY KEY(id),
 KEY idx_tna_owner_updated(owner_user_id,updated_at), KEY idx_tna_company(company_name), KEY idx_tna_status(status), KEY idx_tna_visit(visit_record_id),
 CONSTRAINT fk_tna_visit FOREIGN KEY(visit_record_id) REFERENCES visit_records(id) ON DELETE SET NULL,
 CONSTRAINT fk_tna_owner FOREIGN KEY(owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_tna_approved FOREIGN KEY(approved_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_tna_created FOREIGN KEY(created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_tna_updated FOREIGN KEY(updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tna_record_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, tna_record_id BIGINT UNSIGNED NOT NULL, version INT UNSIGNED NOT NULL, tna_json LONGTEXT NOT NULL,
 title VARCHAR(190) NOT NULL, status VARCHAR(30) NOT NULL, changed_by_user_id BIGINT UNSIGNED NULL, changed_at DATETIME NOT NULL, PRIMARY KEY(id),
 UNIQUE KEY uq_tna_version(tna_record_id,version), CONSTRAINT fk_tna_version_record FOREIGN KEY(tna_record_id) REFERENCES tna_records(id) ON DELETE CASCADE,
 CONSTRAINT fk_tna_version_user FOREIGN KEY(changed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations(version,applied_at) VALUES('5.9.0',UTC_TIMESTAMP());
