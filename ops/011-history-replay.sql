SET NAMES utf8mb4;

ALTER TABLE sessions ADD COLUMN IF NOT EXISTS host_name VARCHAR(200) NULL;

UPDATE sessions s
JOIN users u ON BINARY s.owner_subject = BINARY CAST(u.id AS CHAR)
SET s.host_name = LEFT(COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''), u.username), 200)
WHERE s.host_name IS NULL;
