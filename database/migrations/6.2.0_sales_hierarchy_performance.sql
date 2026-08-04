-- Upgrade COMPASS E-Detailer v5.9 to v6.2
SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE users MODIFY role ENUM('admin','executive','sales_manager','team_leader','ae','presenter') NOT NULL DEFAULT 'ae';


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

