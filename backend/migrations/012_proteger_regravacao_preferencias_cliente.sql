BEGIN;

-- Um escritor anterior à 011 só conhece o indicador. Depois do DELETE ele
-- reconstruiria a preferência a partir da vigência inteira do titular.
CREATE OR REPLACE FUNCTION impedir_exclusao_preferencia_cliente() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Exclusão de % recusada: periodos_preferencia contém histórico.', TG_TABLE_NAME
        USING ERRCODE = '55000',
              HINT = 'Use o repositório com suporte a períodos para regravar o vínculo na mesma transação.';
END;
$$;

CREATE OR REPLACE TRIGGER proteger_historico_preferencia
    BEFORE DELETE ON cliente_contato_tipo
    FOR EACH ROW WHEN (NOT isempty(OLD.periodos_preferencia))
    EXECUTE FUNCTION impedir_exclusao_preferencia_cliente();

CREATE OR REPLACE TRIGGER proteger_historico_preferencia
    BEFORE DELETE ON cliente_endereco_tipo
    FOR EACH ROW WHEN (NOT isempty(OLD.periodos_preferencia))
    EXECUTE FUNCTION impedir_exclusao_preferencia_cliente();

COMMIT;
