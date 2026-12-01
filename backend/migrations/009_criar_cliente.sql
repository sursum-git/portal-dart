BEGIN;

CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE IF NOT EXISTS situacao_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo VARCHAR(80) NOT NULL,
    nome VARCHAR(160) NOT NULL,
    comportamento VARCHAR(20) NOT NULL CHECK (comportamento IN ('ativo', 'bloqueado', 'inativo', 'incompleto')),
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo_erp_padrao VARCHAR(120),
    -- Registro parcial do ERP pode chegar sem os nomes exigidos na criação pelo portal.
    nome_abreviado VARCHAR(160),
    razao_social VARCHAR(255),
    situacao_padrao_id UUID NOT NULL,
    versao BIGINT NOT NULL DEFAULT 1 CHECK (versao > 0),
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (contratante_id, id),
    FOREIGN KEY (contratante_id, situacao_padrao_id) REFERENCES situacao_cliente (contratante_id, id)
);

CREATE OR REPLACE FUNCTION preservar_id_cliente() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'O identificador de Cliente não pode ser alterado.' USING ERRCODE = '23514';
END;
$$;

CREATE OR REPLACE TRIGGER cliente_id_imutavel
    BEFORE UPDATE ON cliente
    FOR EACH ROW WHEN (OLD.id IS DISTINCT FROM NEW.id)
    EXECUTE FUNCTION preservar_id_cliente();

CREATE TABLE IF NOT EXISTS cliente_unidade (
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    unidade_id UUID NOT NULL,
    codigo_erp_excecao VARCHAR(120),
    situacao_excecao_id UUID,
    PRIMARY KEY (contratante_id, cliente_id, unidade_id),
    FOREIGN KEY (contratante_id, cliente_id) REFERENCES cliente (contratante_id, id),
    FOREIGN KEY (contratante_id, unidade_id) REFERENCES unidade_organizacional (contratante_id, id),
    FOREIGN KEY (contratante_id, situacao_excecao_id) REFERENCES situacao_cliente (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS tipo_documento (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo VARCHAR(80) NOT NULL,
    nome VARCHAR(160) NOT NULL,
    mascara VARCHAR(120),
    enviar_com_mascara BOOLEAN NOT NULL DEFAULT FALSE,
    valor_padrao VARCHAR(255),
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS cliente_documento (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    tipo_documento_id UUID NOT NULL,
    valor VARCHAR(255) NOT NULL,
    inicio_em TIMESTAMPTZ NOT NULL,
    fim_em TIMESTAMPTZ,
    origem VARCHAR(80) NOT NULL,
    FOREIGN KEY (contratante_id, cliente_id) REFERENCES cliente (contratante_id, id),
    FOREIGN KEY (contratante_id, tipo_documento_id) REFERENCES tipo_documento (contratante_id, id),
    CHECK (fim_em IS NULL OR fim_em > inicio_em),
    CONSTRAINT cliente_documento_vigencia_excl EXCLUDE USING gist (
        contratante_id WITH =,
        cliente_id WITH =,
        tipo_documento_id WITH =,
        tstzrange(inicio_em, fim_em, '[)') WITH &&
    )
);

CREATE TABLE IF NOT EXISTS pais (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    nome VARCHAR(160) NOT NULL,
    nome_normalizado VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS estado (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    pais_id UUID NOT NULL,
    nome VARCHAR(160) NOT NULL,
    nome_normalizado VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, pais_id, id),
    FOREIGN KEY (contratante_id, pais_id) REFERENCES pais (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS cidade (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    estado_id UUID NOT NULL,
    nome VARCHAR(160) NOT NULL,
    nome_normalizado VARCHAR(160) NOT NULL,
    codigo_ibge VARCHAR(7),
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, estado_id, id),
    FOREIGN KEY (contratante_id, estado_id) REFERENCES estado (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS bairro (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cidade_id UUID NOT NULL,
    nome VARCHAR(160) NOT NULL,
    nome_normalizado VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, cidade_id, id),
    FOREIGN KEY (contratante_id, cidade_id) REFERENCES cidade (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS equivalencia_localidade_origem (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    origem VARCHAR(80) NOT NULL,
    codigo_externo VARCHAR(120),
    nome_externo VARCHAR(255),
    pais_id UUID,
    estado_id UUID,
    cidade_id UUID,
    bairro_id UUID,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (num_nonnulls(codigo_externo, nome_externo) >= 1),
    CHECK (num_nonnulls(pais_id, estado_id, cidade_id, bairro_id) = 1),
    FOREIGN KEY (contratante_id, pais_id) REFERENCES pais (contratante_id, id),
    FOREIGN KEY (contratante_id, estado_id) REFERENCES estado (contratante_id, id),
    FOREIGN KEY (contratante_id, cidade_id) REFERENCES cidade (contratante_id, id),
    FOREIGN KEY (contratante_id, bairro_id) REFERENCES bairro (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS tipo_endereco (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo VARCHAR(80) NOT NULL,
    nome VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS cliente_endereco (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    pais_id UUID NOT NULL,
    estado_id UUID,
    cidade_id UUID,
    bairro_id UUID,
    cep VARCHAR(20),
    logradouro VARCHAR(255) NOT NULL,
    numero VARCHAR(32),
    complemento VARCHAR(255),
    sem_numero BOOLEAN NOT NULL DEFAULT FALSE,
    cep_generico BOOLEAN NOT NULL DEFAULT FALSE,
    latitude DOUBLE PRECISION CHECK (latitude BETWEEN -90 AND 90),
    longitude DOUBLE PRECISION CHECK (longitude BETWEEN -180 AND 180),
    inicio_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fim_em TIMESTAMPTZ,
    origem VARCHAR(80) NOT NULL,
    UNIQUE (contratante_id, cliente_id, id),
    CHECK (fim_em IS NULL OR fim_em > inicio_em),
    CHECK (NOT sem_numero OR numero IS NULL),
    CHECK (cidade_id IS NULL OR estado_id IS NOT NULL),
    CHECK (bairro_id IS NULL OR cidade_id IS NOT NULL),
    FOREIGN KEY (contratante_id, cliente_id) REFERENCES cliente (contratante_id, id),
    FOREIGN KEY (contratante_id, pais_id) REFERENCES pais (contratante_id, id),
    FOREIGN KEY (contratante_id, pais_id, estado_id) REFERENCES estado (contratante_id, pais_id, id),
    FOREIGN KEY (contratante_id, estado_id, cidade_id) REFERENCES cidade (contratante_id, estado_id, id),
    FOREIGN KEY (contratante_id, cidade_id, bairro_id) REFERENCES bairro (contratante_id, cidade_id, id)
);

CREATE TABLE IF NOT EXISTS cliente_endereco_tipo (
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    cliente_endereco_id UUID NOT NULL,
    tipo_endereco_id UUID NOT NULL,
    padrao BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (contratante_id, cliente_endereco_id, tipo_endereco_id),
    FOREIGN KEY (contratante_id, cliente_id, cliente_endereco_id) REFERENCES cliente_endereco (contratante_id, cliente_id, id),
    FOREIGN KEY (contratante_id, tipo_endereco_id) REFERENCES tipo_endereco (contratante_id, id)
);

CREATE UNIQUE INDEX IF NOT EXISTS cliente_endereco_tipo_padrao_un
    ON cliente_endereco_tipo (contratante_id, cliente_id, tipo_endereco_id) WHERE padrao;

CREATE TABLE IF NOT EXISTS tipo_contato (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo VARCHAR(80) NOT NULL,
    nome VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS aplicativo_comunicacao (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    codigo VARCHAR(80) NOT NULL,
    nome VARCHAR(160) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, codigo)
);

CREATE TABLE IF NOT EXISTS cliente_contato (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    meio VARCHAR(80) NOT NULL,
    valor VARCHAR(255) NOT NULL,
    inicio_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fim_em TIMESTAMPTZ,
    origem VARCHAR(80) NOT NULL,
    UNIQUE (contratante_id, cliente_id, id),
    CHECK (fim_em IS NULL OR fim_em > inicio_em),
    FOREIGN KEY (contratante_id, cliente_id) REFERENCES cliente (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS cliente_contato_tipo (
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    cliente_contato_id UUID NOT NULL,
    tipo_contato_id UUID NOT NULL,
    principal BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (contratante_id, cliente_contato_id, tipo_contato_id),
    FOREIGN KEY (contratante_id, cliente_id, cliente_contato_id) REFERENCES cliente_contato (contratante_id, cliente_id, id),
    FOREIGN KEY (contratante_id, tipo_contato_id) REFERENCES tipo_contato (contratante_id, id)
);

CREATE UNIQUE INDEX IF NOT EXISTS cliente_contato_tipo_principal_un
    ON cliente_contato_tipo (contratante_id, cliente_id, tipo_contato_id) WHERE principal;

CREATE TABLE IF NOT EXISTS cliente_contato_aplicativo (
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    cliente_contato_id UUID NOT NULL,
    aplicativo_comunicacao_id UUID NOT NULL,
    PRIMARY KEY (contratante_id, cliente_contato_id, aplicativo_comunicacao_id),
    FOREIGN KEY (contratante_id, cliente_id, cliente_contato_id) REFERENCES cliente_contato (contratante_id, cliente_id, id),
    FOREIGN KEY (contratante_id, aplicativo_comunicacao_id) REFERENCES aplicativo_comunicacao (contratante_id, id)
);

ALTER TABLE auditoria_alteracao
    ADD COLUMN IF NOT EXISTS origem VARCHAR(80),
    ADD COLUMN IF NOT EXISTS ip INET,
    ADD COLUMN IF NOT EXISTS sistema_operacional VARCHAR(120),
    ADD COLUMN IF NOT EXISTS equipamento VARCHAR(160);

COMMIT;
