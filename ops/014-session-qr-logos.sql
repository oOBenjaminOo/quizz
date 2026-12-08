SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_session_qr_logos (
    session_id BIGINT UNSIGNED PRIMARY KEY,
    logo_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (logo_id) REFERENCES quiz_qr_logos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (slug,label) VALUES
    ('quizz.sessions.qr_logo','Choisir le logo du QR code d’une séance');
