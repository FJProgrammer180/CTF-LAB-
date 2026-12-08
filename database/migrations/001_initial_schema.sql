-- ============================================================================
-- CyberLab V4 — migrasi 001: skema awal (MySQL/MariaDB)
-- ============================================================================
-- BERKAS INI DIHASILKAN OTOMATIS dari database/schema.sql
-- Jangan sunting manual. Regenerasi dengan: php bin/build-migration.php
--
-- Jalankan pada database yang sudah dibuat:
--   mysql -u root -p cyberlab_db < database/migrations/001_initial_schema.sql
-- ============================================================================

-- ============================================================================
-- CyberLab V4 - Skema database
-- ============================================================================
-- Berkas ini adalah sumber kebenaran (single source of truth) untuk struktur
-- database. Bisa diimpor langsung lewat phpMyAdmin (tab Import) atau CLI:
--     mysql -u root -p < database/schema.sql
--
-- Setelah mengubah berkas ini, jalankan:
--     php bin/build-migration.php
-- agar berkas database/migrations/001_initial_schema.sql ikut diperbarui.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- Riwayat migrasi
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `version`    VARCHAR(64) NOT NULL,
    `applied_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel A: users
-- Akun pengguna. Password HANYA disimpan sebagai hash password_hash().
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`      VARCHAR(32)  NOT NULL,
    `email`         VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role`          ENUM('user','admin') NOT NULL DEFAULT 'user',
    `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at` DATETIME     NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role`),
    KEY `idx_users_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel B: user_profiles
-- Profil tambahan; satu baris tepat untuk satu user (PK = FK).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_profiles` (
    `user_id`      INT UNSIGNED NOT NULL,
    `display_name` VARCHAR(64)  NOT NULL,
    `avatar`       VARCHAR(32)  NOT NULL DEFAULT 'neon',
    `bio`          VARCHAR(280) NULL DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_profiles_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel C: user_progress
-- Agregat progres per akun. Unik per user sehingga hadiah tidak bisa
-- dihitung dua kali untuk satu akun.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_progress` (
    `id`                INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `user_id`           INT UNSIGNED     NOT NULL,
    `total_xp`          INT UNSIGNED     NOT NULL DEFAULT 0,
    `total_points`      INT UNSIGNED     NOT NULL DEFAULT 0,
    `current_level`     TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `challenges_solved` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_progress_user` (`user_id`),
    KEY `idx_progress_points` (`total_points`),
    CONSTRAINT `fk_progress_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel D: challenge_submissions
-- Satu baris per (user, challenge). Unique key mencegah baris "solved" ganda.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `challenge_submissions` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `challenge_id`  VARCHAR(64)  NOT NULL,
    `status`        ENUM('in_progress','solved') NOT NULL DEFAULT 'in_progress',
    `attempt_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `hints_used`    TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    `solved_at`     DATETIME     NULL DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_submission_user_challenge` (`user_id`, `challenge_id`),
    KEY `idx_submissions_user_status` (`user_id`, `status`),
    KEY `idx_submissions_challenge` (`challenge_id`),
    KEY `idx_submissions_solved_at` (`solved_at`),
    CONSTRAINT `fk_submissions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel E: user_achievements
-- Unik per (user, achievement_code) => achievement tidak bisa didapat 2x.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_achievements` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`          INT UNSIGNED NOT NULL,
    `achievement_code` VARCHAR(64)  NOT NULL,
    `earned_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_achievements_user_code` (`user_id`, `achievement_code`),
    KEY `idx_achievements_user` (`user_id`),
    CONSTRAINT `fk_achievements_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel F: user_settings
-- Preferensi per akun (PK = FK).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_settings` (
    `user_id`        INT UNSIGNED NOT NULL,
    `theme`          VARCHAR(16)  NOT NULL DEFAULT 'dark',
    `language`       VARCHAR(8)   NOT NULL DEFAULT 'id',
    `reduced_motion` TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `fk_settings_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel pendukung: login_attempts (throttling login/registrasi)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier`   VARCHAR(190) NOT NULL DEFAULT '',
    `ip_address`   VARCHAR(45)  NOT NULL DEFAULT '',
    `action`       VARCHAR(32)  NOT NULL DEFAULT 'login',
    `successful`   TINYINT(1)   NOT NULL DEFAULT 0,
    `attempted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_identifier` (`identifier`, `attempted_at`),
    KEY `idx_attempts_ip` (`ip_address`, `attempted_at`),
    KEY `idx_attempts_action` (`action`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel pendukung: local_progress_imports
-- Mencegah klaim ganda hasil migrasi localStorage.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `local_progress_imports` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `payload_hash`   CHAR(64)     NOT NULL,
    `imported_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `skipped_count`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `awarded_xp`     INT UNSIGNED NOT NULL DEFAULT 0,
    `awarded_points` INT UNSIGNED NOT NULL DEFAULT 0,
    `imported_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_imports_user_payload` (`user_id`, `payload_hash`),
    CONSTRAINT `fk_imports_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel pendukung: activity_events (feed aktivitas dashboard + audit admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_events` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `event_type` VARCHAR(48)  NOT NULL,
    `detail`     VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_user_created` (`user_id`, `created_at`),
    CONSTRAINT `fk_activity_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Tabel pendukung: sessions (SESSION_DRIVER=database)
-- Diperlukan pada hosting serverless/multi-instance: filesystem tidak
-- persisten dan tidak dibagi antar instance.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sessions` (
    `id`            VARCHAR(128) NOT NULL,
    `user_id`       INT UNSIGNED NULL DEFAULT NULL,
    `payload`       MEDIUMTEXT   NOT NULL,
    `last_activity` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sessions_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Penanda versi skema
-- ----------------------------------------------------------------------------
INSERT INTO `schema_migrations` (`version`)
VALUES ('001_initial_schema')
ON DUPLICATE KEY UPDATE `version` = `version`;
