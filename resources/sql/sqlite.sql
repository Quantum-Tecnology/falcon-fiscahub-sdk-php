-- Tabelas da integração do Fiscal Hub. Troque o prefixo "fiscalhub_" se quiser,
-- e passe o mesmo prefixo para PdoSettingsStore e PdoNoteStore.

CREATE TABLE fiscalhub_settings (
    name  VARCHAR(60) NOT NULL PRIMARY KEY,
    value TEXT NULL
);

-- Uma nota por pagamento e por modo: é este índice que impede duplicidade aqui.
CREATE TABLE fiscalhub_notes (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    reference   VARCHAR(90) NOT NULL,
    is_test     SMALLINT NOT NULL DEFAULT 0,
    status      VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts    INTEGER NOT NULL DEFAULT 0,
    invoice_id  VARCHAR(64) NULL,
    number      VARCHAR(40) NULL,
    access_key  VARCHAR(80) NULL,
    identified  SMALLINT NOT NULL DEFAULT 0,
    last_error  VARCHAR(500) NULL,
    emitted_at  VARCHAR(19) NULL,
    updated_at  VARCHAR(19) NOT NULL,
    CONSTRAINT fiscalhub_notes_reference_unique UNIQUE (reference, is_test)
);

CREATE TABLE fiscalhub_logs (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    operation     VARCHAR(30) NOT NULL,
    reference     VARCHAR(90) NULL,
    successful    SMALLINT NOT NULL,
    status_code   INTEGER NULL,
    duration_ms   INTEGER NOT NULL,
    error_code    VARCHAR(60) NULL,
    error_message VARCHAR(500) NULL,
    created_at    VARCHAR(19) NOT NULL
);

CREATE INDEX fiscalhub_logs_created_at_index ON fiscalhub_logs (created_at);
