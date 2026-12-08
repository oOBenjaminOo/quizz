SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS questionnaires (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_subject VARCHAR(191) NOT NULL,
 title VARCHAR(200) NOT NULL,
 questions JSON NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 questionnaire_id BIGINT UNSIGNED NULL,
 owner_subject VARCHAR(191) NOT NULL,
 host_name VARCHAR(200) NULL,
 public_code CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 title VARCHAR(200) NOT NULL,
 questions JSON NOT NULL,
 status ENUM('waiting','running','finished') NOT NULL DEFAULT 'waiting',
 question_number INT UNSIGNED NOT NULL DEFAULT 0,
 question_deadline DATETIME(6) NULL,
 paused_remaining_us BIGINT UNSIGNED NULL,
 advance_reason ENUM('all_answered','timeout') NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finished_at DATETIME(6) NULL,
 FOREIGN KEY (questionnaire_id) REFERENCES questionnaires(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS participants (
 session_id BIGINT UNSIGNED NOT NULL,
 id BIGINT UNSIGNED NOT NULL,
 display_name VARCHAR(200) NOT NULL,
 access_code_hash BINARY(32) NOT NULL,
 browser_token_hash BINARY(32) NULL,
 joined_at DATETIME(6) NULL,
 PRIMARY KEY (session_id, id),
 UNIQUE (session_id, access_code_hash),
 FOREIGN KEY (session_id) REFERENCES sessions(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS answers (
 session_id BIGINT UNSIGNED NOT NULL,
 participant_id BIGINT UNSIGNED NOT NULL,
 question_number INT UNSIGNED NOT NULL,
 selected_options JSON NOT NULL,
 is_correct BOOLEAN NOT NULL,
 answered_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY (session_id, participant_id, question_number),
 KEY (session_id, question_number),
 FOREIGN KEY (session_id, participant_id) REFERENCES participants(session_id, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quiz_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    public_url VARCHAR(2048) NOT NULL,
    updated_by VARCHAR(191) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE participants ADD COLUMN IF NOT EXISTS display_code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_participant_display_code ON participants (session_id, display_code);

CREATE TABLE IF NOT EXISTS quiz_qr_logos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    mime VARCHAR(32) NOT NULL,
    image MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quiz_qr_config (
    id TINYINT UNSIGNED PRIMARY KEY,
    logo_id INT UNSIGNED NULL,
    logo_size TINYINT UNSIGNED NOT NULL DEFAULT 22,
    FOREIGN KEY (logo_id) REFERENCES quiz_qr_logos(id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE sessions
    ADD COLUMN IF NOT EXISTS question_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    ADD COLUMN IF NOT EXISTS correction_number INT UNSIGNED NOT NULL DEFAULT 0;

-- Importer dans la base Quizz utilisée par l’application.
ALTER TABLE questionnaires
    ADD COLUMN IF NOT EXISTS visibility ENUM('private','public') NOT NULL DEFAULT 'private',
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;


CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL DEFAULT '',
    last_name VARCHAR(100) NOT NULL DEFAULT '',
    password_hash VARCHAR(255) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN IF NOT EXISTS session_version INT UNSIGNED NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    label VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_permissions (
    user_id BIGINT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, permission_id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (permission_id) REFERENCES permissions(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
    client_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    attempts SMALLINT UNSIGNED NOT NULL,
    window_at DATETIME NOT NULL,
    last_at DATETIME NOT NULL,
    INDEX (last_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (slug,label) VALUES
    ('quizz.animate','Animer des séances et gérer ses questionnaires'),
    ('quizz.questionnaires.manage_all','Voir, modifier et supprimer tous les questionnaires'),
    ('quizz.config.update','Modifier l’adresse HTTPS publique'),
    ('quizz.config.qr','Gérer le QR code et les logos'),
    ('quizz.users.manage','Gérer les comptes et leurs permissions');

-- Importer dans la base Quizz utilisée par l’application.
ALTER TABLE questionnaires
    ADD COLUMN IF NOT EXISTS public_read_only BOOLEAN NOT NULL DEFAULT FALSE;
CREATE TABLE IF NOT EXISTS quiz_exam_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level TINYINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    format ENUM('xlsx','xlsxs') NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    contents MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (level, created_at, id)
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (slug,label) VALUES
    ('quizz.exams.manage','Gérer les fichiers d’examens blancs SSIAP');

CREATE TABLE IF NOT EXISTS quiz_site_banks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_subject VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    questions JSON NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (owner_subject, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO permissions (slug,label) VALUES
    ('quizz.exams.toggle','Activer ou désactiver les banques de questions'),
    ('quizz.history.view_all','Voir l’historique de toutes les séances'),
    ('quizz.history.delete_all','Supprimer les séances des autres animateurs');

CREATE TABLE IF NOT EXISTS quiz_session_qr_logos (
    session_id BIGINT UNSIGNED PRIMARY KEY,
    logo_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (logo_id) REFERENCES quiz_qr_logos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (slug,label) VALUES
    ('quizz.sessions.qr_logo','Choisir le logo du QR code d’une séance');
