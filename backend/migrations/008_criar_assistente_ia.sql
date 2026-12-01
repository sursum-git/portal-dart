CREATE TABLE IF NOT EXISTS ferramenta_ia (
    codigo VARCHAR(160) PRIMARY KEY,
    recurso VARCHAR(120) NOT NULL,
    operacao VARCHAR(80) NOT NULL CHECK (operacao = 'consultar'),
    somente_consulta BOOLEAN NOT NULL CHECK (somente_consulta),
    ativa BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS conversa_assistente (
    id UUID PRIMARY KEY,
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    criada_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

CREATE TABLE IF NOT EXISTS mensagem_assistente (
    id UUID PRIMARY KEY,
    conversa_id UUID NOT NULL REFERENCES conversa_assistente(id) ON DELETE CASCADE,
    papel VARCHAR(20) NOT NULL CHECK (papel IN ('usuario', 'assistente')),
    conteudo TEXT NOT NULL,
    fontes JSONB NOT NULL DEFAULT '[]'::jsonb,
    criada_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS auditoria_ferramenta_ia (
    id UUID PRIMARY KEY,
    conversa_id UUID NULL REFERENCES conversa_assistente(id),
    contratante_id UUID NOT NULL REFERENCES contratante(id),
    usuario_id UUID NOT NULL,
    ferramenta VARCHAR(160) NOT NULL,
    argumentos JSONB NOT NULL,
    correlacao UUID NOT NULL,
    situacao VARCHAR(20) NOT NULL CHECK (situacao IN ('sucesso', 'negado', 'rejeitado', 'falhou')),
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)
);

