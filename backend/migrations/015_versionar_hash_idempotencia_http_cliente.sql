BEGIN;

-- A 014 não distinguia algoritmos. Escritores antigos continuam gravando V1
-- durante a implantação; o escritor atualizado identifica V2 explicitamente.
ALTER TABLE idempotencia_http_cliente
    ADD COLUMN IF NOT EXISTS versao_hash SMALLINT NOT NULL DEFAULT 1
        CHECK (versao_hash IN (1, 2));

COMMIT;
