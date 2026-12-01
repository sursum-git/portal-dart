CREATE TABLE IF NOT EXISTS registro_core_versionado (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    tipo VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    versao BIGINT NOT NULL DEFAULT 1 CHECK (versao > 0),
    dados JSONB NOT NULL,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, tipo, registro_id)
);

CREATE TABLE IF NOT EXISTS auditoria_alteracao (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    tipo VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    versao_anterior BIGINT NOT NULL,
    versao_nova BIGINT NOT NULL,
    antes JSONB NOT NULL,
    depois JSONB NOT NULL,
    usuario_id UUID NOT NULL,
    programa VARCHAR(120) NOT NULL,
    correlacao UUID NOT NULL,
    ocorrido_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS auditoria_alteracao_registro_idx
    ON auditoria_alteracao (contratante_id, tipo, registro_id, ocorrido_em);

CREATE TABLE IF NOT EXISTS semaforo_edicao (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    tipo VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    token_hash CHAR(64) NOT NULL,
    usuario_id UUID NOT NULL,
    expira_em TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (contratante_id, tipo, registro_id),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

