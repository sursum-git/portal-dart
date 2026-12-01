CREATE TABLE IF NOT EXISTS versao_tema_visual (
    codigo_tema VARCHAR(80) NOT NULL,
    numero INTEGER NOT NULL CHECK (numero > 0),
    tokens JSONB NOT NULL,
    origem_reversao INTEGER NULL,
    criado_em TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (codigo_tema, numero),
    CONSTRAINT versao_tema_visual_origem_reversao_fk
        FOREIGN KEY (codigo_tema, origem_reversao)
        REFERENCES versao_tema_visual (codigo_tema, numero)
        DEFERRABLE INITIALLY DEFERRED
);
