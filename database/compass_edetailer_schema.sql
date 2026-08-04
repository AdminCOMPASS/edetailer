-- COMPASS Sales E-Detailer PHP/MySQL Database Schema
-- Compatible with MySQL 8.0+ and MariaDB 10.6+
-- Create the database and database user separately, then import this file.

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(50) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(40) NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL DEFAULT '',
    role ENUM('admin','executive','sales_manager','team_leader','ae','presenter') NOT NULL DEFAULT 'ae',
    password_hash VARCHAR(255) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATETIME NULL,
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role_active (role, active),
    KEY idx_users_expires (expires_at),
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
    token_hash CHAR(64) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    csrf_token VARCHAR(96) NOT NULL,
    created_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(500) NOT NULL DEFAULT '',
    PRIMARY KEY (token_hash),
    KEY idx_sessions_user (user_id),
    KEY idx_sessions_expiry (expires_at),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_ip_limits (
    ip_hash CHAR(64) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (ip_hash),
    KEY idx_login_limits_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workspaces (
    user_id BIGINT UNSIGNED NOT NULL,
    state_json LONGTEXT NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_workspaces_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visit_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT UNSIGNED NULL,
    title VARCHAR(190) NOT NULL,
    company_name VARCHAR(190) NOT NULL DEFAULT '',
    representative VARCHAR(190) NOT NULL DEFAULT '',
    visit_date DATE NULL,
    status ENUM('draft','follow_up','proposal','won','lost','archived') NOT NULL DEFAULT 'draft',
    state_json LONGTEXT NOT NULL,
    php_total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    usd_total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_by_user_id BIGINT UNSIGNED NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_visits_owner_updated (owner_user_id, updated_at),
    KEY idx_visits_company (company_name),
    KEY idx_visits_status (status),
    KEY idx_visits_deleted (deleted_at),
    CONSTRAINT fk_visits_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_visits_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_visits_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visit_record_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    visit_record_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    state_json LONGTEXT NOT NULL,
    title VARCHAR(190) NOT NULL,
    status VARCHAR(30) NOT NULL,
    changed_by_user_id BIGINT UNSIGNED NULL,
    changed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_visit_version (visit_record_id, version),
    KEY idx_visit_versions_changed (changed_at),
    CONSTRAINT fk_visit_versions_record FOREIGN KEY (visit_record_id) REFERENCES visit_records(id) ON DELETE CASCADE,
    CONSTRAINT fk_visit_versions_user FOREIGN KEY (changed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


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
    KEY idx_proposals_deleted (deleted_at),
    CONSTRAINT fk_proposals_visit FOREIGN KEY (visit_record_id) REFERENCES visit_records(id) ON DELETE SET NULL,
    CONSTRAINT fk_proposals_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_proposals_approved_by FOREIGN KEY (approved_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_proposals_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_proposals_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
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
    KEY idx_proposal_versions_changed (changed_at),
    CONSTRAINT fk_proposal_versions_record FOREIGN KEY (service_proposal_id) REFERENCES service_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_proposal_versions_user FOREIGN KEY (changed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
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
    KEY idx_proposal_downloads_user (user_id),
    CONSTRAINT fk_proposal_downloads_record FOREIGN KEY (service_proposal_id) REFERENCES service_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_proposal_downloads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    username VARCHAR(40) NOT NULL DEFAULT '',
    action VARCHAR(80) NOT NULL,
    target_user_id BIGINT UNSIGNED NULL,
    target_visit_id BIGINT UNSIGNED NULL,
    details TEXT NOT NULL,
    ip_address VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_audit_created (created_at),
    KEY idx_audit_user (user_id),
    KEY idx_audit_action (action),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_target_user FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_target_visit FOREIGN KEY (target_visit_id) REFERENCES visit_records(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations(version, applied_at) VALUES ('5.1.0', UTC_TIMESTAMP());
INSERT IGNORE INTO schema_migrations(version, applied_at) VALUES ('5.5.0', UTC_TIMESTAMP());

-- COMPASS E-Detailer v5.9 centralized adaptive TNA records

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

INSERT IGNORE INTO schema_migrations(version, applied_at) VALUES ('5.9.0', UTC_TIMESTAMP());




-- COMPASS E-Detailer v6.2 sales hierarchy, centrally assigned quotas, and performance reviews
CREATE TABLE IF NOT EXISTS sales_teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    code VARCHAR(40) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    team_leader_user_id BIGINT UNSIGNED NULL,
    sales_manager_user_id BIGINT UNSIGNED NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_teams_code (code),
    KEY idx_sales_teams_manager (sales_manager_user_id, active),
    KEY idx_sales_teams_leader (team_leader_user_id, active),
    CONSTRAINT fk_sales_teams_leader FOREIGN KEY (team_leader_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_teams_manager FOREIGN KEY (sales_manager_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_teams_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_team_memberships (
    team_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role_in_team ENUM('member','team_leader','sales_manager') NOT NULL DEFAULT 'member',
    active TINYINT(1) NOT NULL DEFAULT 1,
    assigned_by_user_id BIGINT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL,
    PRIMARY KEY (team_id, user_id),
    KEY idx_memberships_user (user_id, active),
    CONSTRAINT fk_membership_team FOREIGN KEY (team_id) REFERENCES sales_teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_membership_assigner FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales_quotas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    quota_year SMALLINT UNSIGNED NOT NULL,
    quota_category ENUM('sales','collection') NOT NULL DEFAULT 'sales',
    period_type ENUM('week','month','year') NOT NULL,
    period_key VARCHAR(20) NOT NULL,
    business_unit ENUM('Maritime','Offshore','PeopleSkills','Technical Skills','Safety Institute','IMP','Overall COMPASS') NOT NULL,
    currency ENUM('PHP','USD') NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    assigned_by_user_id BIGINT UNSIGNED NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_quota (user_id, quota_category, period_type, period_key, business_unit, currency),
    KEY idx_sales_quota_year (quota_year, period_type, period_key),
    KEY idx_sales_quota_user_year (user_id, quota_year),
    CONSTRAINT fk_sales_quota_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sales_quota_assigner FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS performance_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject_user_id BIGINT UNSIGNED NOT NULL,
    reviewer_user_id BIGINT UNSIGNED NULL,
    review_year SMALLINT UNSIGNED NOT NULL,
    review_month TINYINT UNSIGNED NULL,
    status ENUM('draft','reviewed','acknowledged','archived') NOT NULL DEFAULT 'draft',
    rating VARCHAR(40) NOT NULL DEFAULT '',
    strengths TEXT NOT NULL,
    risks TEXT NOT NULL,
    agreed_actions TEXT NOT NULL,
    review_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_reviews_subject_period (subject_user_id, review_year, review_month),
    KEY idx_reviews_reviewer (reviewer_user_id, updated_at),
    CONSTRAINT fk_reviews_subject FOREIGN KEY (subject_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations(version, applied_at) VALUES ('6.2.0', UTC_TIMESTAMP());

SET FOREIGN_KEY_CHECKS = 1;
