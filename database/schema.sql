-- =====================================================================
--  Pulse Analytics - centralised multi-website analytics platform
--  MySQL 5.7+ / MariaDB 10.3+  (tested on MariaDB 10.4)
--  Import with phpMyAdmin or:  mysql -u user -p db_name < schema.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Administrators
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(100) NOT NULL,
    email           VARCHAR(190) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('admin','viewer') NOT NULL DEFAULT 'admin',
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until    DATETIME NULL,
    last_login_at   DATETIME NULL,
    last_login_ip   VARCHAR(45) NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Websites
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS websites (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                 VARCHAR(150) NOT NULL,
    url                  VARCHAR(255) NOT NULL,
    domain               VARCHAR(190) NOT NULL,
    tracking_id          CHAR(24) NOT NULL,
    status               ENUM('active','paused','archived') NOT NULL DEFAULT 'active',
    tracking_enabled     TINYINT(1) NOT NULL DEFAULT 1,
    tracking_verified_at DATETIME NULL,
    check_uptime         TINYINT(1) NOT NULL DEFAULT 1,
    alert_email          VARCHAR(190) NULL,
    notes                TEXT NULL,
    last_event_at        DATETIME NULL,
    created_at           DATETIME NOT NULL,
    updated_at           DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_websites_tracking (tracking_id),
    KEY idx_websites_domain (domain),
    KEY idx_websites_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Server-to-server ingestion keys (optional, hashed)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tracking_api_keys (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id   INT UNSIGNED NOT NULL,
    label        VARCHAR(100) NOT NULL,
    key_prefix   CHAR(8) NOT NULL,
    key_hash     CHAR(64) NOT NULL,
    last_used_at DATETIME NULL,
    created_at   DATETIME NOT NULL,
    revoked_at   DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_api_key_hash (key_hash),
    KEY idx_api_key_site (website_id),
    CONSTRAINT fk_api_key_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Visitors (one row per first-party visitor cookie per website)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS visitors (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id         INT UNSIGNED NOT NULL,
    visitor_uid        CHAR(32) NOT NULL,
    first_seen_at      DATETIME NOT NULL,
    last_seen_at       DATETIME NOT NULL,
    sessions_count     INT UNSIGNED NOT NULL DEFAULT 0,
    page_views_count   INT UNSIGNED NOT NULL DEFAULT 0,
    first_country      CHAR(2) NULL,
    first_device_type  VARCHAR(20) NULL,
    first_browser      VARCHAR(60) NULL,
    first_os           VARCHAR(60) NULL,
    first_referrer_host VARCHAR(190) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_visitor_site_uid (website_id, visitor_uid),
    KEY idx_visitors_site_seen (website_id, last_seen_at),
    KEY idx_visitors_site_first (website_id, first_seen_at),
    CONSTRAINT fk_visitors_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Sessions (a visit; closed after inactivity timeout)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id       INT UNSIGNED NOT NULL,
    visitor_id       BIGINT UNSIGNED NOT NULL,
    session_uid      CHAR(32) NOT NULL,
    started_at       DATETIME NOT NULL,
    last_activity_at DATETIME NOT NULL,
    ended_at         DATETIME NULL,
    duration         INT UNSIGNED NOT NULL DEFAULT 0,
    page_views       INT UNSIGNED NOT NULL DEFAULT 0,
    events_count     INT UNSIGNED NOT NULL DEFAULT 0,
    is_bounce        TINYINT(1) NOT NULL DEFAULT 1,
    is_new_visitor   TINYINT(1) NOT NULL DEFAULT 1,
    entry_path       VARCHAR(512) NULL,
    exit_path        VARCHAR(512) NULL,
    entry_url        VARCHAR(1024) NULL,
    referrer_url     VARCHAR(1024) NULL,
    referrer_host    VARCHAR(190) NULL,
    source           VARCHAR(40) NOT NULL DEFAULT 'direct',
    medium           VARCHAR(60) NULL,
    campaign         VARCHAR(190) NULL,
    campaign_term    VARCHAR(190) NULL,
    campaign_content VARCHAR(190) NULL,
    country          CHAR(2) NULL,
    region           VARCHAR(120) NULL,
    city             VARCHAR(120) NULL,
    device_type      VARCHAR(20) NOT NULL DEFAULT 'desktop',
    browser          VARCHAR(60) NULL,
    browser_version  VARCHAR(30) NULL,
    os               VARCHAR(60) NULL,
    os_version       VARCHAR(30) NULL,
    screen_w         SMALLINT UNSIGNED NULL,
    screen_h         SMALLINT UNSIGNED NULL,
    language         VARCHAR(20) NULL,
    ip_hash          CHAR(64) NULL,
    user_agent       VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sessions_uid (website_id, session_uid),
    KEY idx_sessions_site_started (website_id, started_at),
    KEY idx_sessions_site_activity (website_id, last_activity_at),
    KEY idx_sessions_site_visitor (website_id, visitor_id),
    KEY idx_sessions_started (started_at),
    CONSTRAINT fk_sessions_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE,
    CONSTRAINT fk_sessions_visitor FOREIGN KEY (visitor_id) REFERENCES visitors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Page views
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS page_views (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id   INT UNSIGNED NOT NULL,
    session_id   BIGINT UNSIGNED NOT NULL,
    visitor_id   BIGINT UNSIGNED NOT NULL,
    event_uid    CHAR(32) NOT NULL,
    url          VARCHAR(1024) NOT NULL,
    path         VARCHAR(512) NOT NULL,
    title        VARCHAR(255) NULL,
    referrer_url VARCHAR(1024) NULL,
    is_landing   TINYINT(1) NOT NULL DEFAULT 0,
    is_exit      TINYINT(1) NOT NULL DEFAULT 0,
    duration     INT UNSIGNED NULL,
    scroll_depth TINYINT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pv_event (website_id, event_uid),
    KEY idx_pv_site_created (website_id, created_at),
    KEY idx_pv_site_path (website_id, path, created_at),
    KEY idx_pv_session (session_id, id),
    CONSTRAINT fk_pv_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE,
    CONSTRAINT fk_pv_session FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- All non-page-view events (outbound, download, custom, goals, forms)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tracking_events (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id INT UNSIGNED NOT NULL,
    session_id BIGINT UNSIGNED NULL,
    visitor_id BIGINT UNSIGNED NULL,
    event_uid  CHAR(32) NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    event_name VARCHAR(120) NOT NULL,
    url        VARCHAR(1024) NULL,
    path       VARCHAR(512) NULL,
    value      DECIMAL(14,2) NULL,
    metadata   LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_event_uid (website_id, event_uid),
    KEY idx_events_site_created (website_id, created_at),
    KEY idx_events_site_type (website_id, event_type, created_at),
    KEY idx_events_site_name (website_id, event_name, created_at),
    KEY idx_events_session (session_id, created_at),
    CONSTRAINT fk_events_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE,
    CONSTRAINT fk_events_session FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Goals and conversions
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS analytics_goals (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id  INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    goal_type   ENUM('custom_event','pageview','download','outbound','session_duration','pages_per_session') NOT NULL,
    match_value VARCHAR(190) NOT NULL DEFAULT '',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_goals_site (website_id),
    CONSTRAINT fk_goals_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversions (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id INT UNSIGNED NOT NULL,
    goal_id    INT UNSIGNED NOT NULL,
    session_id BIGINT UNSIGNED NOT NULL,
    visitor_id BIGINT UNSIGNED NOT NULL,
    value      DECIMAL(14,2) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conversion_session_goal (goal_id, session_id),
    KEY idx_conversions_site_created (website_id, created_at),
    CONSTRAINT fk_conversions_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE,
    CONSTRAINT fk_conversions_goal FOREIGN KEY (goal_id) REFERENCES analytics_goals (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Uptime monitoring (separate from visitor analytics)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS website_uptime (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id       INT UNSIGNED NOT NULL,
    checked_at       DATETIME NOT NULL,
    http_status      SMALLINT NULL,
    response_time_ms INT UNSIGNED NULL,
    is_up            TINYINT(1) NOT NULL DEFAULT 0,
    ssl_valid        TINYINT(1) NULL,
    ssl_expires_at   DATE NULL,
    ssl_days_left    SMALLINT NULL,
    error_message    VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_uptime_site_checked (website_id, checked_at),
    KEY idx_uptime_checked (checked_at),
    CONSTRAINT fk_uptime_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS website_alerts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id   INT UNSIGNED NOT NULL,
    alert_type   VARCHAR(40) NOT NULL,
    severity     ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
    message      VARCHAR(500) NOT NULL,
    is_resolved  TINYINT(1) NOT NULL DEFAULT 0,
    triggered_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    resolved_at  DATETIME NULL,
    notified_at  DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_alerts_site_open (website_id, is_resolved, alert_type),
    KEY idx_alerts_open (is_resolved, triggered_at),
    CONSTRAINT fk_alerts_website FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Audit log
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_user_id INT UNSIGNED NULL,
    action        VARCHAR(60) NOT NULL,
    entity_type   VARCHAR(40) NULL,
    entity_id     VARCHAR(64) NULL,
    description   VARCHAR(500) NULL,
    ip_address    VARCHAR(45) NULL,
    user_agent    VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_audit_created (created_at),
    KEY idx_audit_user (admin_user_id),
    KEY idx_audit_action (action),
    CONSTRAINT fk_audit_user FOREIGN KEY (admin_user_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key   VARCHAR(100) NOT NULL,
    setting_value MEDIUMTEXT NULL,
    updated_at    DATETIME NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Rate limiting buckets
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rate_limits (
    bucket       VARCHAR(190) NOT NULL,
    window_start INT UNSIGNED NOT NULL,
    hits         INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket, window_start),
    KEY idx_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Country lookup cache (no IP addresses stored)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS geo_cache (
    prefix       VARCHAR(64) NOT NULL,
    country_code CHAR(2) NULL,
    region       VARCHAR(120) NULL,
    city         VARCHAR(120) NULL,
    expires_at   DATETIME NOT NULL,
    PRIMARY KEY (prefix),
    KEY idx_geo_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Scheduled reports
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS scheduled_reports (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name         VARCHAR(120) NOT NULL,
    frequency    ENUM('daily','weekly','monthly') NOT NULL DEFAULT 'weekly',
    recipients   VARCHAR(500) NOT NULL,
    website_ids  VARCHAR(255) NOT NULL DEFAULT 'all',
    report_type  VARCHAR(40) NOT NULL DEFAULT 'summary',
    format       ENUM('csv','xlsx') NOT NULL DEFAULT 'csv',
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    last_run_at  DATETIME NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Default settings (safe production defaults)
-- ---------------------------------------------------------------------
INSERT INTO settings (setting_key, setting_value, updated_at) VALUES
    ('app_name', 'Pulse Analytics', NOW()),
    ('app_timezone', 'Asia/Manila', NOW()),
    ('tracking_base_url', '', NOW()),
    ('retention_events_days', '180', NOW()),
    ('retention_pageviews_days', '180', NOW()),
    ('retention_visitors_days', '365', NOW()),
    ('retention_sessions_days', '365', NOW()),
    ('retention_alerts_days', '180', NOW()),
    ('retention_audit_days', '365', NOW()),
    ('anonymize_ip', '1', NOW()),
    ('respect_dnt', '0', NOW()),
    ('track_bots', '0', NOW()),
    ('geo_enabled', '1', NOW()),
    ('consent_mode', 'inherit', NOW()),
    ('session_timeout', '1800', NOW()),
    ('active_window', '300', NOW()),
    ('uptime_timeout', '10', NOW()),
    ('slow_threshold_ms', '3000', NOW()),
    ('ssl_warn_days', '21', NOW()),
    ('uptime_enabled', '1', NOW()),
    ('alert_email', '', NOW()),
    ('email_alerts_enabled', '0', NOW()),
    ('report_timezone', 'Asia/Manila', NOW()),
    ('privacy_notice_url', '', NOW()),
    ('privacy_contact_email', '', NOW())
ON DUPLICATE KEY UPDATE setting_key = setting_key;
