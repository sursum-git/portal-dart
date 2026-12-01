BEGIN;

-- O PostgreSQL normaliza e combina os trechos adjacentes do multirange.
CREATE OR REPLACE FUNCTION periodos_preferencia_cliente(dados JSONB) RETURNS TSTZMULTIRANGE
LANGUAGE sql STABLE STRICT AS $$
    SELECT COALESCE(range_agg(tstzrange((p->>'inicioEm')::timestamptz, (p->>'fimEm')::timestamptz, '[)')), '{}'::tstzmultirange)
      FROM jsonb_array_elements(dados) AS p
$$;

CREATE OR REPLACE FUNCTION json_preferencia_cliente(periodos TSTZMULTIRANGE) RETURNS JSONB
LANGUAGE sql STABLE STRICT AS $$
    SELECT COALESCE(jsonb_agg(jsonb_build_object('inicioEm', lower(p), 'fimEm', upper(p)) ORDER BY lower(p)), '[]'::jsonb)
      FROM unnest(periodos) AS p
$$;

CREATE OR REPLACE FUNCTION preferencia_cliente_semiaberta(periodos TSTZMULTIRANGE) RETURNS BOOLEAN
LANGUAGE sql IMMUTABLE STRICT AS $$
    SELECT NOT EXISTS (SELECT FROM unnest(periodos) AS p WHERE NOT lower_inc(p) OR upper_inc(p))
$$;

ALTER TABLE cliente_endereco_tipo ADD COLUMN IF NOT EXISTS periodos_preferencia TSTZMULTIRANGE;
UPDATE cliente_endereco_tipo
   SET periodos_preferencia = CASE WHEN padrao THEN tstzmultirange(vigencia) ELSE '{}'::tstzmultirange END
 WHERE periodos_preferencia IS NULL;

-- Compatibilidade com escritas que só enviam o indicador. O trigger da 010
-- preenche a vigência do titular primeiro; alterações posteriores têm efeito a partir de agora.
CREATE OR REPLACE FUNCTION iniciar_preferencia_endereco() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
DECLARE
    restante TSTZMULTIRANGE;
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.periodos_preferencia IS NULL THEN
            NEW.periodos_preferencia := CASE WHEN NEW.padrao THEN tstzmultirange(NEW.vigencia) ELSE '{}'::tstzmultirange END;
        END IF;
    ELSIF NEW.padrao IS DISTINCT FROM OLD.padrao AND NEW.periodos_preferencia IS NOT DISTINCT FROM OLD.periodos_preferencia THEN
        restante := tstzmultirange(NEW.vigencia * tstzrange(statement_timestamp(), NULL, '[)'));
        NEW.periodos_preferencia := CASE WHEN NEW.padrao
            THEN OLD.periodos_preferencia + restante ELSE OLD.periodos_preferencia - restante END;
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE TRIGGER z_preferencia_endereco
    BEFORE INSERT OR UPDATE OF padrao, periodos_preferencia ON cliente_endereco_tipo
    FOR EACH ROW EXECUTE FUNCTION iniciar_preferencia_endereco();

ALTER TABLE cliente_endereco_tipo ALTER COLUMN periodos_preferencia SET NOT NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'cliente_endereco_tipo'::regclass AND conname = 'cliente_endereco_tipo_limite_preferencia') THEN
        ALTER TABLE cliente_endereco_tipo ADD CONSTRAINT cliente_endereco_tipo_limite_preferencia CHECK (
            periodos_preferencia <@ tstzmultirange(vigencia) AND preferencia_cliente_semiaberta(periodos_preferencia)
        );
        ALTER TABLE cliente_endereco_tipo DROP CONSTRAINT cliente_endereco_tipo_padrao_un;
        ALTER TABLE cliente_endereco_tipo ADD CONSTRAINT cliente_endereco_tipo_padrao_un EXCLUDE USING gist (
            contratante_id WITH =, cliente_id WITH =, tipo_endereco_id WITH =, periodos_preferencia WITH &&
        ) WHERE (NOT isempty(periodos_preferencia));
    END IF;
END;
$$;

ALTER TABLE cliente_contato_tipo ADD COLUMN IF NOT EXISTS periodos_preferencia TSTZMULTIRANGE;
UPDATE cliente_contato_tipo
   SET periodos_preferencia = CASE WHEN principal THEN tstzmultirange(vigencia) ELSE '{}'::tstzmultirange END
 WHERE periodos_preferencia IS NULL;

-- Compatibilidade com escritas que só enviam o indicador. O trigger da 010
-- preenche a vigência do titular primeiro; alterações posteriores têm efeito a partir de agora.
CREATE OR REPLACE FUNCTION iniciar_preferencia_contato() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
DECLARE
    restante TSTZMULTIRANGE;
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.periodos_preferencia IS NULL THEN
            NEW.periodos_preferencia := CASE WHEN NEW.principal THEN tstzmultirange(NEW.vigencia) ELSE '{}'::tstzmultirange END;
        END IF;
    ELSIF NEW.principal IS DISTINCT FROM OLD.principal AND NEW.periodos_preferencia IS NOT DISTINCT FROM OLD.periodos_preferencia THEN
        restante := tstzmultirange(NEW.vigencia * tstzrange(statement_timestamp(), NULL, '[)'));
        NEW.periodos_preferencia := CASE WHEN NEW.principal
            THEN OLD.periodos_preferencia + restante ELSE OLD.periodos_preferencia - restante END;
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE TRIGGER z_preferencia_contato
    BEFORE INSERT OR UPDATE OF principal, periodos_preferencia ON cliente_contato_tipo
    FOR EACH ROW EXECUTE FUNCTION iniciar_preferencia_contato();

ALTER TABLE cliente_contato_tipo ALTER COLUMN periodos_preferencia SET NOT NULL;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'cliente_contato_tipo'::regclass AND conname = 'cliente_contato_tipo_limite_preferencia') THEN
        ALTER TABLE cliente_contato_tipo ADD CONSTRAINT cliente_contato_tipo_limite_preferencia CHECK (
            periodos_preferencia <@ tstzmultirange(vigencia) AND preferencia_cliente_semiaberta(periodos_preferencia)
        );
        ALTER TABLE cliente_contato_tipo DROP CONSTRAINT cliente_contato_tipo_principal_un;
        ALTER TABLE cliente_contato_tipo ADD CONSTRAINT cliente_contato_tipo_principal_un EXCLUDE USING gist (
            contratante_id WITH =, cliente_id WITH =, tipo_contato_id WITH =, periodos_preferencia WITH &&
        ) WHERE (NOT isempty(periodos_preferencia));
    END IF;
END;
$$;

COMMIT;
