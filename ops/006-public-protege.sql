-- Importer dans la base Quizz utilisée par l’application.
ALTER TABLE questionnaires
    ADD COLUMN IF NOT EXISTS public_read_only BOOLEAN NOT NULL DEFAULT FALSE;
