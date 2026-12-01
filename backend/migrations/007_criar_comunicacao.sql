CREATE TABLE IF NOT EXISTS conversa_interna (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    criada_por UUID NOT NULL,
    criada_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (contratante_id, id),
    FOREIGN KEY (contratante_id, criada_por) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS participante_conversa (
    conversa_id UUID NOT NULL REFERENCES conversa_interna(id) ON DELETE CASCADE,
    tipo VARCHAR(20) NOT NULL CHECK (tipo IN ('usuario', 'setor')),
    identificador VARCHAR(160) NOT NULL,
    PRIMARY KEY (conversa_id, tipo, identificador)
);

CREATE TABLE IF NOT EXISTS mensagem_interna (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    conversa_id UUID NOT NULL,
    autor_id UUID NOT NULL,
    texto TEXT NOT NULL,
    criada_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, conversa_id) REFERENCES conversa_interna (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, autor_id) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS comunicado (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    titulo VARCHAR(250) NOT NULL,
    conteudo TEXT NOT NULL DEFAULT '',
    vigencia_inicial TIMESTAMPTZ NOT NULL,
    vigencia_final TIMESTAMPTZ NOT NULL,
    CHECK (vigencia_final >= vigencia_inicial),
    UNIQUE (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS publico_comunicado (
    comunicado_id UUID NOT NULL REFERENCES comunicado(id) ON DELETE CASCADE,
    setor VARCHAR(160) NOT NULL,
    PRIMARY KEY (comunicado_id, setor)
);

CREATE TABLE IF NOT EXISTS leitura_comunicado (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    comunicado_id UUID NOT NULL,
    usuario_id UUID NOT NULL,
    lido_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, comunicado_id, usuario_id),
    FOREIGN KEY (contratante_id, comunicado_id) REFERENCES comunicado (contratante_id, id) ON DELETE CASCADE,
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS documento_core (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    nome VARCHAR(255) NOT NULL,
    chave_armazenamento TEXT NOT NULL,
    hash CHAR(64) NOT NULL,
    publico JSONB NOT NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS solicitacao_aprovacao (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    tipo VARCHAR(120) NOT NULL,
    registro_id UUID NOT NULL,
    versao BIGINT NOT NULL,
    aprovadores JSONB NOT NULL,
    situacao VARCHAR(20) NOT NULL CHECK (situacao IN ('pendente', 'aprovada', 'rejeitada')),
    decidido_por UUID NULL,
    observacao TEXT NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decidido_em TIMESTAMPTZ NULL,
    FOREIGN KEY (contratante_id, decidido_por) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS politica_alerta (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    criticidade VARCHAR(30) NOT NULL,
    canais JSONB NOT NULL,
    PRIMARY KEY (contratante_id, criticidade)
);

