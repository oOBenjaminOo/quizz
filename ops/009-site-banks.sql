-- À importer dans la base dédiée à Quizz.
CREATE TABLE IF NOT EXISTS quiz_site_banks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_subject VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    questions JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (owner_subject, created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
