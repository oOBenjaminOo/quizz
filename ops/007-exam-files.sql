-- Importer dans la base de Quizz autonome avant de déployer la nouvelle version.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_exam_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level TINYINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    format ENUM('xlsx','xlsxs') NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (level, created_at, id)
) ENGINE=InnoDB;

INSERT INTO permissions (slug,label) VALUES
    ('quizz.exams.manage','Gérer les fichiers d’examens blancs SSIAP')
ON DUPLICATE KEY UPDATE label=VALUES(label);
