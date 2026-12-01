CREATE TABLE IF NOT EXISTS registro_sincronizacao (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    entidade VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    versao BIGINT NOT NULL CHECK (versao > 0),
    dados JSONB NOT NULL,
    excluido BOOLEAN NOT NULL DEFAULT FALSE,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, entidade, registro_id)
);

CREATE TABLE IF NOT EXISTS escopo_sincronizacao_usuario (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    entidade VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    PRIMARY KEY (contratante_id, usuario_id, entidade, registro_id),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS alteracao_sincronizacao (
    sequencia BIGSERIAL PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    entidade VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    versao BIGINT NOT NULL,
    dados JSONB NOT NULL,
    excluido BOOLEAN NOT NULL,
    destinatario_usuario_id UUID NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, destinatario_usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS alteracao_sincronizacao_delta_idx
    ON alteracao_sincronizacao (contratante_id, sequencia);

CREATE TABLE IF NOT EXISTS operacao_offline_recebida (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    operacao_id UUID NOT NULL,
    hash_conteudo CHAR(64) NOT NULL,
    situacao VARCHAR(20) NOT NULL CHECK (situacao IN ('aplicada', 'conflito', 'rejeitada')),
    resultado JSONB NOT NULL,
    recebido_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, usuario_id, operacao_id),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

