BEGIN;

CREATE TABLE IF NOT EXISTS idempotencia_http_cliente (
    contratante_id UUID NOT NULL,
    usuario_id UUID NOT NULL,
    unidade_id UUID NOT NULL,
    operacao TEXT NOT NULL,
    chave VARCHAR(190) NOT NULL,
    hash_carga CHAR(64) NOT NULL,
    permissoes JSONB NOT NULL,
    status SMALLINT NOT NULL CHECK (status BETWEEN 200 AND 299),
    -- TEXT preserva a ordem e a representação numérica do JSON original no replay.
    cabecalhos TEXT NOT NULL,
    corpo TEXT NOT NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, usuario_id, unidade_id, operacao, chave),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, unidade_id) REFERENCES unidade_organizacional (contratante_id, id) ON DELETE CASCADE
);

COMMIT;
