BEGIN;

-- Versão 1 identifica recibos sem origem registrada (R1 ou R2).
-- O escritor atualizado grava a versão 2 explicitamente.
ALTER TABLE idempotencia_http_cliente
    ADD COLUMN IF NOT EXISTS versao_hash SMALLINT NOT NULL DEFAULT 1
        CHECK (versao_hash IN (1, 2));

COMMIT;
