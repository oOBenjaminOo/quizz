-- Exécuter dans la base dédiée à Quizz après les migrations 007 à 009.
SET NAMES utf8mb4;

ALTER TABLE sessions ADD COLUMN IF NOT EXISTS paused_remaining_us BIGINT UNSIGNED NULL;
ALTER TABLE quiz_exam_files ADD COLUMN IF NOT EXISTS active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE quiz_site_banks ADD COLUMN IF NOT EXISTS active TINYINT(1) NOT NULL DEFAULT 1;

INSERT INTO permissions (slug,label) VALUES
    ('quizz.exams.toggle','Activer ou désactiver les banques de questions'),
    ('quizz.history.view_all','Voir l’historique de toutes les séances')
ON DUPLICATE KEY UPDATE label=VALUES(label);
