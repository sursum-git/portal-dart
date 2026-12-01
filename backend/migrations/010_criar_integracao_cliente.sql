BEGIN;

CREATE TABLE IF NOT EXISTS identificador_integracao_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    sistema VARCHAR(120) NOT NULL,
    unidade_id UUID NOT NULL,
    codigo_externo VARCHAR(190) NOT NULL,
    correlacao_criacao UUID,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, sistema, unidade_id, codigo_externo),
    FOREIGN KEY (contratante_id, cliente_id)
        REFERENCES cliente (contratante_id, id),
    FOREIGN KEY (contratante_id, unidade_id)
        REFERENCES unidade_organizacional (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS identificador_integracao_cliente_correlacao_idx
    ON identificador_integracao_cliente (contratante_id, sistema, correlacao_criacao)
    WHERE correlacao_criacao IS NOT NULL AND ativo;

CREATE TABLE IF NOT EXISTS mensagem_integracao_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    sistema VARCHAR(120) NOT NULL,
    unidade_id UUID NOT NULL,
    cliente_id UUID,
    direcao VARCHAR(10) NOT NULL DEFAULT 'entrada'
        CHECK (direcao IN ('entrada', 'saida')),
    chave_idempotencia VARCHAR(190) NOT NULL,
    hash_carga CHAR(64) NOT NULL,
    carga JSONB NOT NULL,
    resultado JSONB NOT NULL DEFAULT '{}'::JSONB,
    situacao VARCHAR(24) NOT NULL CHECK (
        situacao IN (
            'recebido',
            'aplicado',
            'repetido',
            'conflito',
            'vinculo_manual',
            'rejeitado',
            'pendente',
            'enviado',
            'falhou'
        )
    ),
    correlacao UUID NOT NULL,
    recebido_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    concluido_em TIMESTAMPTZ,
    UNIQUE (contratante_id, id),
    UNIQUE (contratante_id, sistema, chave_idempotencia),
    FOREIGN KEY (contratante_id, unidade_id)
        REFERENCES unidade_organizacional (contratante_id, id),
    FOREIGN KEY (contratante_id, cliente_id)
        REFERENCES cliente (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS mensagem_integracao_cliente_cliente_idx
    ON mensagem_integracao_cliente (contratante_id, cliente_id, recebido_em DESC);

CREATE TABLE IF NOT EXISTS versao_campo_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    colecao_filha VARCHAR(40),
    registro_filho_id UUID,
    campo VARCHAR(120) NOT NULL,
    versao_portal BIGINT NOT NULL DEFAULT 0 CHECK (versao_portal >= 0),
    versao_erp BIGINT NOT NULL DEFAULT 0 CHECK (versao_erp >= 0),
    valor_ponto_comum JSONB NOT NULL DEFAULT 'null'::JSONB,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (
        (colecao_filha IS NULL AND registro_filho_id IS NULL)
        OR (colecao_filha IS NOT NULL AND registro_filho_id IS NOT NULL)
    ),
    CHECK (
        colecao_filha IS NULL
        OR colecao_filha IN ('documentos', 'enderecos', 'contatos', 'unidades')
    ),
    UNIQUE NULLS NOT DISTINCT (
        contratante_id,
        cliente_id,
        colecao_filha,
        registro_filho_id,
        campo
    ),
    FOREIGN KEY (contratante_id, cliente_id)
        REFERENCES cliente (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS conflito_sincronizacao_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    cliente_id UUID NOT NULL,
    unidade_id UUID NOT NULL,
    sistema VARCHAR(120) NOT NULL DEFAULT 'erp',
    colecao_filha VARCHAR(40),
    registro_filho_id UUID,
    campo VARCHAR(120) NOT NULL,
    valor_base JSONB NOT NULL,
    valor_portal JSONB NOT NULL,
    valor_erp JSONB NOT NULL,
    versao_cliente_abertura BIGINT NOT NULL DEFAULT 1
        CHECK (versao_cliente_abertura > 0),
    situacao VARCHAR(24) NOT NULL DEFAULT 'aberto' CHECK (
        situacao IN (
            'aberto',
            'resolvido_portal',
            'resolvido_erp',
            'resolvido_informado',
            'cancelado'
        )
    ),
    correlacao UUID NOT NULL,
    aberto_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em TIMESTAMPTZ,
    resolvido_por_usuario_id UUID,
    UNIQUE (contratante_id, id),
    CHECK (
        (colecao_filha IS NULL AND registro_filho_id IS NULL)
        OR (colecao_filha IS NOT NULL AND registro_filho_id IS NOT NULL)
    ),
    CHECK (
        (situacao = 'aberto' AND resolvido_em IS NULL)
        OR (situacao <> 'aberto')
    ),
    FOREIGN KEY (contratante_id, cliente_id)
        REFERENCES cliente (contratante_id, id),
    FOREIGN KEY (contratante_id, unidade_id)
        REFERENCES unidade_organizacional (contratante_id, id),
    FOREIGN KEY (contratante_id, resolvido_por_usuario_id)
        REFERENCES usuario (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS conflito_sincronizacao_cliente_aberto_idx
    ON conflito_sincronizacao_cliente (contratante_id, unidade_id, aberto_em)
    WHERE situacao = 'aberto';

CREATE TABLE IF NOT EXISTS tentativa_integracao_cliente (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    mensagem_id UUID NOT NULL,
    numero INTEGER NOT NULL CHECK (numero > 0),
    idempotencia VARCHAR(190) NOT NULL,
    situacao VARCHAR(24) NOT NULL CHECK (
        situacao IN (
            'pendente',
            'observada',
            'enviada',
            'timeout',
            'erro_transitorio',
            'erro_definitivo'
        )
    ),
    requisicao JSONB NOT NULL DEFAULT '{}'::JSONB,
    resposta JSONB,
    erro TEXT,
    iniciada_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    concluida_em TIMESTAMPTZ,
    proxima_tentativa_em TIMESTAMPTZ,
    UNIQUE (contratante_id, mensagem_id, numero),
    FOREIGN KEY (contratante_id, mensagem_id)
        REFERENCES mensagem_integracao_cliente (contratante_id, id)
);

CREATE INDEX IF NOT EXISTS tentativa_integracao_cliente_pendente_idx
    ON tentativa_integracao_cliente (proxima_tentativa_em, iniciada_em)
    WHERE situacao IN ('pendente', 'timeout', 'erro_transitorio');

CREATE TABLE IF NOT EXISTS configuracao_integracao_cliente (
    contratante_id UUID NOT NULL REFERENCES contratante (id),
    sistema VARCHAR(120) NOT NULL,
    unidade_id UUID NOT NULL,
    modo VARCHAR(16) NOT NULL DEFAULT 'observacao'
        CHECK (modo IN ('observacao', 'envio')),
    endpoint TEXT,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contratante_id, sistema, unidade_id),
    FOREIGN KEY (contratante_id, unidade_id)
        REFERENCES unidade_organizacional (contratante_id, id)
);

COMMIT;
