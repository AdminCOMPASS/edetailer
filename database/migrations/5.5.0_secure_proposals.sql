-- COMPASS E-Detailer v5.9 migration
-- Apply only after backing up the existing database.
-- This migration upgrades an existing v5.1 or v5.2 proposal deployment to the
-- centrally secured v5.9 application. The approved proposal structure is held
-- in proposal_json, so no destructive column changes are required.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS service_proposals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    visit_record_id BIGINT UNSIGNED NULL,
    owner_user_id BIGINT UNSIGNED NULL,
    template_type ENUM('course','facility') NOT NULL DEFAULT 'course',
    document_id VARCHAR(80) NOT NULL DEFAULT '',
    title VARCHAR(190) NOT NULL,
    client_company VARCHAR(190) NOT NULL DEFAULT '',
    client_representative VARCHAR(190) NOT NULL DEFAULT '',
    status ENUM('draft','for_review','approved','issued','accepted','declined','archived') NOT NULL DEFAULT 'draft',
    proposal_json LONGTEXT NOT NULL,
    php_total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    usd_total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    approved_by_user_id BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    issued_at DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_service_proposals_document_id (document_id),
    KEY idx_proposals_owner_updated (owner_user_id, updated_at),
    KEY idx_proposals_visit (visit_record_id),
    KEY idx_proposals_status (status),
    KEY idx_proposals_company (client_company),
    KEY idx_proposals_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_proposal_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_proposal_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    proposal_json LONGTEXT NOT NULL,
    title VARCHAR(190) NOT NULL,
    status VARCHAR(30) NOT NULL,
    changed_by_user_id BIGINT UNSIGNED NULL,
    changed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_service_proposal_version (service_proposal_id, version),
    KEY idx_proposal_versions_changed (changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposal_downloads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_proposal_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    document_id VARCHAR(80) NOT NULL DEFAULT '',
    download_mode ENUM('draft','final') NOT NULL DEFAULT 'draft',
    downloaded_at DATETIME NOT NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_proposal_downloads_proposal (service_proposal_id, downloaded_at),
    KEY idx_proposal_downloads_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations(version, applied_at) VALUES ('5.5.0', UTC_TIMESTAMP());
