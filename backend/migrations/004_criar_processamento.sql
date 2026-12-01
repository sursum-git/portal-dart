CREATE TABLE IF NOT EXISTS processamento_assincrono (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    servico VARCHAR(160) NOT NULL,
    entrada JSONB NOT NULL,
    saida JSONB NULL,
    idempotencia VARCHAR(190) NOT NULL,
    hash_entrada CHAR(64) NOT NULL,
    correlacao UUID NOT NULL,
    webhook_url TEXT NULL,
    situacao VARCHAR(20) NOT NULL CHECK (situacao IN ('pendente', 'processando', 'concluido', 'falhou')),
    tentativas INTEGER NOT NULL DEFAULT 0,
    progresso SMALLINT NOT NULL DEFAULT 0 CHECK (progresso BETWEEN 0 AND 100),
    erro TEXT NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (contratante_id, idempotencia),
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS evento_outbox (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    tipo VARCHAR(160) NOT NULL,
    agregado_id UUID NOT NULL,
    carga JSONB NOT NULL,
    correlacao UUID NOT NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publicado_em TIMESTAMPTZ NULL
);

CREATE INDEX IF NOT EXISTS evento_outbox_pendente_idx ON evento_outbox (criado_em) WHERE publicado_em IS NULL;

CREATE TABLE IF NOT EXISTS entrega_webhook (
    id UUID PRIMARY KEY,
    processamento_id UUID NOT NULL REFERENCES processamento_assincrono(id),
    url TEXT NOT NULL,
    corpo JSONB NOT NULL,
    assinatura CHAR(64) NOT NULL,
    tentativas INTEGER NOT NULL DEFAULT 0,
    entregue_em TIMESTAMPTZ NULL,
    proxima_tentativa_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

