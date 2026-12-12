-- QR Studio — databaseschema (MariaDB 10.5+ / MySQL 8+)
--
-- Alle id's zijn UUID's (v7, tijdgeordend) als CHAR(36), aangemaakt in PHP.
-- De app maakt deze tabellen bij het eerste bezoek zelf aan; je hoeft dit bestand
-- alleen handmatig te importeren als je dat liever zelf doet.
--
-- Database en gebruiker aanmaken (eenmalig, als beheerder):
--   CREATE DATABASE qrstudio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   CREATE USER 'qrstudio'@'localhost' IDENTIFIED BY '<sterk wachtwoord>';
--   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON qrstudio.* TO 'qrstudio'@'localhost';
--   FLUSH PRIVILEGES;

CREATE TABLE IF NOT EXISTS users (
    id            CHAR(36)     CHARACTER SET ascii NOT NULL,
    email         VARCHAR(190) NOT NULL,
    name          VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL,
    last_login_at DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS codes (
    id           CHAR(36)      CHARACTER SET ascii NOT NULL,
    user_id      CHAR(36)      CHARACTER SET ascii NOT NULL,
    name         VARCHAR(200)  NOT NULL DEFAULT '',
    type         VARCHAR(20)   NOT NULL DEFAULT 'text',
    mode         ENUM('static', 'dynamic') NOT NULL DEFAULT 'static',
    data         MEDIUMTEXT    NOT NULL,
    payload      TEXT          NOT NULL,
    style        MEDIUMTEXT    NOT NULL,
    tags         VARCHAR(1000) NOT NULL DEFAULT '',
    notes        TEXT          NULL,
    favorite     TINYINT(1)    NOT NULL DEFAULT 0,
    slug         VARCHAR(40)   CHARACTER SET ascii COLLATE ascii_bin NULL,
    target       MEDIUMTEXT    NULL,
    is_active    TINYINT(1)    NOT NULL DEFAULT 1,
    expires_at   DATE          NULL,
    fallback_url VARCHAR(2000) NOT NULL DEFAULT '',
    created_at   DATETIME      NOT NULL,
    updated_at   DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY codes_slug (slug),
    KEY codes_user_updated (user_id, updated_at),
    CONSTRAINT codes_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scans (
    id         CHAR(36)    CHARACTER SET ascii NOT NULL,
    code_id    CHAR(36)    CHARACTER SET ascii NOT NULL,
    scanned_at DATETIME    NOT NULL,
    visitor    CHAR(16)    CHARACTER SET ascii NOT NULL DEFAULT '',
    device     VARCHAR(30) NOT NULL DEFAULT '',
    os         VARCHAR(30) NOT NULL DEFAULT '',
    browser    VARCHAR(30) NOT NULL DEFAULT '',
    lang       CHAR(2)     CHARACTER SET ascii NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY scans_code_time (code_id, scanned_at),
    CONSTRAINT scans_code_fk FOREIGN KEY (code_id) REFERENCES codes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS files (
    id            CHAR(36)     CHARACTER SET ascii NOT NULL,
    user_id       CHAR(36)     CHARACTER SET ascii NOT NULL,
    stored_name   VARCHAR(64)  CHARACTER SET ascii NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime          VARCHAR(50)  NOT NULL,
    size          INT UNSIGNED NOT NULL,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY files_stored (stored_name),
    KEY files_user (user_id),
    CONSTRAINT files_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_settings (
    user_id CHAR(36)    CHARACTER SET ascii NOT NULL,
    skey    VARCHAR(50) CHARACTER SET ascii NOT NULL,
    value   MEDIUMTEXT  NOT NULL,
    PRIMARY KEY (user_id, skey),
    CONSTRAINT user_settings_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_settings (
    skey  VARCHAR(50) CHARACTER SET ascii NOT NULL,
    value TEXT        NOT NULL,
    PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           CHAR(36)     CHARACTER SET ascii NOT NULL,
    email        VARCHAR(190) NOT NULL,
    ip_hash      CHAR(64)     CHARACTER SET ascii NOT NULL,
    attempted_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY login_attempts_email (email, attempted_at),
    KEY login_attempts_ip (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (skey, value) VALUES ('schema_version', '1');
