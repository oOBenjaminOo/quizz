-- Une séance générée garde ses propres questions sans questionnaire de référence.
ALTER TABLE sessions MODIFY questionnaire_id BIGINT UNSIGNED NULL;
