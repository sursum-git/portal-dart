CREATE TABLE IF NOT EXISTS contratante (
    id UUID PRIMARY KEY,
    nome VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS unidade_organizacional (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    superior_id UUID NULL,
    nome VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    FOREIGN KEY (contratante_id, superior_id) REFERENCES unidade_organizacional (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS usuario (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    nome VARCHAR(160) NOT NULL,
    identificador_login VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'pessoa' CHECK (tipo IN ('pessoa', 'tecnica')),
    versao_autorizacao BIGINT NOT NULL DEFAULT 1,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, identificador_login),
    UNIQUE (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS grupo_acesso (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    nome VARCHAR(120) NOT NULL,
    UNIQUE (contratante_id, nome),
    UNIQUE (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS usuario_grupo (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    grupo_id UUID NOT NULL,
    PRIMARY KEY (contratante_id, usuario_id, grupo_id),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, grupo_id) REFERENCES grupo_acesso (contratante_id, id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS usuario_unidade (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    unidade_id UUID NOT NULL,
    PRIMARY KEY (contratante_id, usuario_id, unidade_id),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, unidade_id) REFERENCES unidade_organizacional (contratante_id, id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS permissao_grupo (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    grupo_id UUID NOT NULL,
    recurso VARCHAR(120) NOT NULL,
    operacao VARCHAR(80) NOT NULL,
    unidade_id UUID NULL,
    UNIQUE NULLS NOT DISTINCT (contratante_id, grupo_id, recurso, operacao, unidade_id),
    FOREIGN KEY (contratante_id, grupo_id) REFERENCES grupo_acesso (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, unidade_id) REFERENCES unidade_organizacional (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS token_renovacao (
    hash CHAR(64) PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    expira_em TIMESTAMPTZ NOT NULL,
    consumido_em TIMESTAMPTZ NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

