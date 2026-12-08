-- ============================================================================
-- CyberLab V4 — migrasi 001: skema awal (PostgreSQL)
-- ============================================================================
-- BERKAS INI DIHASILKAN OTOMATIS dari database/schema.pgsql.sql
-- Jangan sunting manual. Regenerasi dengan: php bin/build-migration.php
--
-- Jalankan pada database yang sudah dibuat (Supabase/Neon/Postgres lokal):
--   psql "$DATABASE_URL" -f database/migrations/001_initial_schema.pgsql.sql
-- ============================================================================

-- ============================================================================
-- CyberLab V4 - Skema database PostgreSQL
-- ============================================================================
-- Padanan 1:1 dari database/schema.sql untuk DB_DRIVER=pgsql
-- (Supabase, Neon, Postgres lokal, RDS, dsb.).
--
-- Perbedaan yang disengaja dibanding versi MySQL:
--   * TIDAK ada CREATE DATABASE / USE  -> database dikelola penyedia terkelola.
--     Bila tabel diletakkan di schema khusus, buat schema dulu lalu set
--     DB_SCHEMA=<nama> (aplikasi menjalankan SET search_path setelah connect).
--   * AUTO_INCREMENT  -> serial / bigserial
--   * ENUM            -> varchar + CHECK (migrasi lebih mudah, nilai sama)
--   * TINYINT(1)      -> smallint + CHECK (0,1)  agar query "= 1" tetap sama
--   * DATETIME        -> timestamptz
--   * ON UPDATE CURRENT_TIMESTAMP -> trigger cyberlab_touch_updated_at()
--
-- Impor manual (psql):
--     psql "$DATABASE_URL" -f database/schema.pgsql.sql
-- Setelah mengubah berkas ini jalankan: php bin/build-migration.php
-- ============================================================================

-- ----------------------------------------------------------------------------
-- Riwayat migrasi
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS schema_migrations (
    version    varchar(64) PRIMARY KEY,
    applied_at timestamptz NOT NULL DEFAULT now()
);

-- ----------------------------------------------------------------------------
-- Fungsi bantu: sentuh kolom updated_at pada setiap UPDATE
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION cyberlab_touch_updated_at()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END;
$$;

-- ----------------------------------------------------------------------------
-- Tabel A: users
-- Password HANYA disimpan sebagai hash password_hash().
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id            serial       PRIMARY KEY,
    username      varchar(32)  NOT NULL,
    email         varchar(190) NOT NULL,
    password_hash varchar(255) NOT NULL,
    role          varchar(16)  NOT NULL DEFAULT 'user'
                  CONSTRAINT ck_users_role CHECK (role IN ('user', 'admin')),
    is_active     smallint     NOT NULL DEFAULT 1
                  CONSTRAINT ck_users_is_active CHECK (is_active IN (0, 1)),
    created_at    timestamptz  NOT NULL DEFAULT now(),
    updated_at    timestamptz  NOT NULL DEFAULT now(),
    last_login_at timestamptz  NULL DEFAULT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_users_username ON users (username);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON users (email);
CREATE INDEX IF NOT EXISTS idx_users_role ON users (role);
CREATE INDEX IF NOT EXISTS idx_users_is_active ON users (is_active);

DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at
    BEFORE UPDATE ON users
    FOR EACH ROW EXECUTE FUNCTION cyberlab_touch_updated_at();

-- ----------------------------------------------------------------------------
-- Tabel B: user_profiles (PK = FK, satu baris per user)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_profiles (
    user_id      integer      PRIMARY KEY,
    display_name varchar(64)  NOT NULL,
    avatar       varchar(32)  NOT NULL DEFAULT 'neon',
    bio          varchar(280) NULL DEFAULT NULL,
    created_at   timestamptz  NOT NULL DEFAULT now(),
    updated_at   timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT fk_profiles_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TRIGGER IF EXISTS trg_profiles_updated_at ON user_profiles;
CREATE TRIGGER trg_profiles_updated_at
    BEFORE UPDATE ON user_profiles
    FOR EACH ROW EXECUTE FUNCTION cyberlab_touch_updated_at();

-- ----------------------------------------------------------------------------
-- Tabel C: user_progress (agregat per akun, unik per user)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_progress (
    id                serial    PRIMARY KEY,
    user_id           integer   NOT NULL,
    total_xp          integer   NOT NULL DEFAULT 0 CHECK (total_xp >= 0),
    total_points      integer   NOT NULL DEFAULT 0 CHECK (total_points >= 0),
    current_level     smallint  NOT NULL DEFAULT 1 CHECK (current_level >= 1),
    challenges_solved smallint  NOT NULL DEFAULT 0 CHECK (challenges_solved >= 0),
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fk_progress_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_progress_user ON user_progress (user_id);
CREATE INDEX IF NOT EXISTS idx_progress_points ON user_progress (total_points);

DROP TRIGGER IF EXISTS trg_progress_updated_at ON user_progress;
CREATE TRIGGER trg_progress_updated_at
    BEFORE UPDATE ON user_progress
    FOR EACH ROW EXECUTE FUNCTION cyberlab_touch_updated_at();

-- ----------------------------------------------------------------------------
-- Tabel D: challenge_submissions (satu baris per user + challenge)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS challenge_submissions (
    id            serial      PRIMARY KEY,
    user_id       integer     NOT NULL,
    challenge_id  varchar(64) NOT NULL,
    status        varchar(16) NOT NULL DEFAULT 'in_progress'
                  CONSTRAINT ck_submissions_status CHECK (status IN ('in_progress', 'solved')),
    attempt_count integer     NOT NULL DEFAULT 0 CHECK (attempt_count >= 0),
    hints_used    smallint    NOT NULL DEFAULT 0 CHECK (hints_used >= 0),
    solved_at     timestamptz NULL DEFAULT NULL,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fk_submissions_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_submission_user_challenge
    ON challenge_submissions (user_id, challenge_id);
CREATE INDEX IF NOT EXISTS idx_submissions_user_status
    ON challenge_submissions (user_id, status);
CREATE INDEX IF NOT EXISTS idx_submissions_challenge
    ON challenge_submissions (challenge_id);
CREATE INDEX IF NOT EXISTS idx_submissions_solved_at
    ON challenge_submissions (solved_at);

DROP TRIGGER IF EXISTS trg_submissions_updated_at ON challenge_submissions;
CREATE TRIGGER trg_submissions_updated_at
    BEFORE UPDATE ON challenge_submissions
    FOR EACH ROW EXECUTE FUNCTION cyberlab_touch_updated_at();

-- ----------------------------------------------------------------------------
-- Tabel E: user_achievements (unik per user + achievement_code)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_achievements (
    id               serial      PRIMARY KEY,
    user_id          integer     NOT NULL,
    achievement_code varchar(64) NOT NULL,
    earned_at        timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fk_achievements_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_achievements_user_code
    ON user_achievements (user_id, achievement_code);
CREATE INDEX IF NOT EXISTS idx_achievements_user ON user_achievements (user_id);

-- ----------------------------------------------------------------------------
-- Tabel F: user_settings (PK = FK)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_settings (
    user_id        integer     PRIMARY KEY,
    theme          varchar(16) NOT NULL DEFAULT 'dark',
    language       varchar(8)  NOT NULL DEFAULT 'id',
    reduced_motion smallint    NOT NULL DEFAULT 0
                   CONSTRAINT ck_settings_reduced_motion CHECK (reduced_motion IN (0, 1)),
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fk_settings_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TRIGGER IF EXISTS trg_settings_updated_at ON user_settings;
CREATE TRIGGER trg_settings_updated_at
    BEFORE UPDATE ON user_settings
    FOR EACH ROW EXECUTE FUNCTION cyberlab_touch_updated_at();

-- ----------------------------------------------------------------------------
-- Tabel pendukung: login_attempts (throttling login/registrasi)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
    id           bigserial    PRIMARY KEY,
    identifier   varchar(190) NOT NULL DEFAULT '',
    ip_address   varchar(45)  NOT NULL DEFAULT '',
    action       varchar(32)  NOT NULL DEFAULT 'login',
    successful   smallint     NOT NULL DEFAULT 0
                 CONSTRAINT ck_attempts_successful CHECK (successful IN (0, 1)),
    attempted_at timestamptz  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_attempts_identifier ON login_attempts (identifier, attempted_at);
CREATE INDEX IF NOT EXISTS idx_attempts_ip ON login_attempts (ip_address, attempted_at);
CREATE INDEX IF NOT EXISTS idx_attempts_action ON login_attempts (action, attempted_at);

-- ----------------------------------------------------------------------------
-- Tabel pendukung: local_progress_imports (cegah klaim ganda impor localStorage)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS local_progress_imports (
    id             serial     PRIMARY KEY,
    user_id        integer    NOT NULL,
    payload_hash   char(64)   NOT NULL,
    imported_count smallint   NOT NULL DEFAULT 0 CHECK (imported_count >= 0),
    skipped_count  smallint   NOT NULL DEFAULT 0 CHECK (skipped_count >= 0),
    awarded_xp     integer    NOT NULL DEFAULT 0 CHECK (awarded_xp >= 0),
    awarded_points integer    NOT NULL DEFAULT 0 CHECK (awarded_points >= 0),
    imported_at    timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT fk_imports_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_imports_user_payload
    ON local_progress_imports (user_id, payload_hash);

-- ----------------------------------------------------------------------------
-- Tabel pendukung: activity_events (feed dashboard + audit admin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_events (
    id         bigserial    PRIMARY KEY,
    user_id    integer      NOT NULL,
    event_type varchar(48)  NOT NULL,
    detail     varchar(255) NULL DEFAULT NULL,
    created_at timestamptz  NOT NULL DEFAULT now(),
    CONSTRAINT fk_activity_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_activity_user_created
    ON activity_events (user_id, created_at);

-- ----------------------------------------------------------------------------
-- Tabel pendukung: sessions (SESSION_DRIVER=database)
-- Diperlukan pada hosting serverless/multi-instance: filesystem tidak
-- persisten dan tidak dibagi antar instance.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
    id            varchar(128) PRIMARY KEY,
    user_id       integer      NULL DEFAULT NULL,
    payload       text         NOT NULL,
    last_activity integer      NOT NULL DEFAULT 0,
    created_at    timestamptz  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_sessions_activity ON sessions (last_activity);

-- ----------------------------------------------------------------------------
-- Penanda versi skema
-- ----------------------------------------------------------------------------
INSERT INTO schema_migrations (version)
VALUES ('001_initial_schema')
ON CONFLICT (version) DO NOTHING;
