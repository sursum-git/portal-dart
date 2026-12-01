CREATE TABLE IF NOT EXISTS regra_parametro (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    codigo VARCHAR(160) NOT NULL,
    entradas JSONB NOT NULL,
    saida JSONB NOT NULL,
    prioridade INTEGER NOT NULL,
    vigencia_inicial TIMESTAMPTZ NOT NULL,
    vigencia_final TIMESTAMPTZ NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (vigencia_final IS NULL OR vigencia_final >= vigencia_inicial)
);

CREATE INDEX IF NOT EXISTS regra_parametro_resolucao_idx
    ON regra_parametro (contratante_id, codigo, prioridade DESC, vigencia_inicial);

CREATE TABLE IF NOT EXISTS lista_geral (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    codigo VARCHAR(120) NOT NULL,
    versao BIGINT NOT NULL DEFAULT 1,
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS opcao_lista_geral (
    id UUID PRIMARY KEY,
    lista_id UUID NOT NULL REFERENCES lista_geral(id) ON DELETE CASCADE,
    valor JSONB NOT NULL,
    rotulo VARCHAR(190) NOT NULL,
    dependencias JSONB NOT NULL DEFAULT '{}'::jsonb,
    ordem INTEGER NOT NULL DEFAULT 0,
    ativo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS versao_interface_declarativa (
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    codigo VARCHAR(160) NOT NULL,
    numero INTEGER NOT NULL CHECK (numero > 0),
    configuracao JSONB NOT NULL,
    origem_reversao INTEGER NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, codigo, numero)
);

