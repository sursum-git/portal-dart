BEGIN;

-- O vínculo herda o período do titular. A FK composta propaga alterações de vigência
-- e impede divergência mesmo para escritas concorrentes fora do repositório.

ALTER TABLE cliente_endereco ADD COLUMN IF NOT EXISTS vigencia TSTZRANGE
    GENERATED ALWAYS AS (tstzrange(inicio_em, fim_em, '[)')) STORED;
ALTER TABLE cliente_endereco_tipo ADD COLUMN IF NOT EXISTS vigencia TSTZRANGE;

UPDATE cliente_endereco_tipo v SET vigencia = p.vigencia
  FROM cliente_endereco p
 WHERE (v.contratante_id, v.cliente_id, v.cliente_endereco_id) = (p.contratante_id, p.cliente_id, p.id)
   AND v.vigencia IS DISTINCT FROM p.vigencia;

CREATE OR REPLACE FUNCTION vigencia_vinculo_endereco() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    SELECT p.vigencia INTO NEW.vigencia FROM cliente_endereco p
     WHERE (p.contratante_id, p.cliente_id, p.id) = (NEW.contratante_id, NEW.cliente_id, NEW.cliente_endereco_id);
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Titular do vínculo indisponível.' USING ERRCODE = '23503';
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE TRIGGER preencher_vigencia_vinculo_endereco
    BEFORE INSERT OR UPDATE OF contratante_id, cliente_id, cliente_endereco_id ON cliente_endereco_tipo
    FOR EACH ROW EXECUTE FUNCTION vigencia_vinculo_endereco();

ALTER TABLE cliente_endereco_tipo ALTER COLUMN vigencia SET NOT NULL;
DO $$
DECLARE
    fk_anterior NAME;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'cliente_endereco_tipo'::regclass AND conname = 'cliente_endereco_tipo_vigencia_fk') THEN
        ALTER TABLE cliente_endereco ADD CONSTRAINT cliente_endereco_titular_vigencia_un
            UNIQUE (contratante_id, cliente_id, id, vigencia);
        SELECT conname INTO STRICT fk_anterior FROM pg_constraint
         WHERE contype = 'f' AND conrelid = 'cliente_endereco_tipo'::regclass AND confrelid = 'cliente_endereco'::regclass;
        EXECUTE format('ALTER TABLE cliente_endereco_tipo DROP CONSTRAINT %I', fk_anterior);
        ALTER TABLE cliente_endereco_tipo ADD CONSTRAINT cliente_endereco_tipo_vigencia_fk
            FOREIGN KEY (contratante_id, cliente_id, cliente_endereco_id, vigencia)
            REFERENCES cliente_endereco (contratante_id, cliente_id, id, vigencia) ON UPDATE CASCADE;
        DROP INDEX cliente_endereco_tipo_padrao_un;
        -- O mesmo nome mantém a reaplicação da migração 009 compatível com os novos períodos.
        ALTER TABLE cliente_endereco_tipo ADD CONSTRAINT cliente_endereco_tipo_padrao_un
            EXCLUDE USING gist (contratante_id WITH =, cliente_id WITH =, tipo_endereco_id WITH =, vigencia WITH &&)
            WHERE (padrao);
    END IF;
END;
$$;

ALTER TABLE cliente_contato ADD COLUMN IF NOT EXISTS vigencia TSTZRANGE
    GENERATED ALWAYS AS (tstzrange(inicio_em, fim_em, '[)')) STORED;
ALTER TABLE cliente_contato_tipo ADD COLUMN IF NOT EXISTS vigencia TSTZRANGE;

UPDATE cliente_contato_tipo v SET vigencia = p.vigencia
  FROM cliente_contato p
 WHERE (v.contratante_id, v.cliente_id, v.cliente_contato_id) = (p.contratante_id, p.cliente_id, p.id)
   AND v.vigencia IS DISTINCT FROM p.vigencia;

CREATE OR REPLACE FUNCTION vigencia_vinculo_contato() RETURNS TRIGGER
LANGUAGE plpgsql AS $$
BEGIN
    SELECT p.vigencia INTO NEW.vigencia FROM cliente_contato p
     WHERE (p.contratante_id, p.cliente_id, p.id) = (NEW.contratante_id, NEW.cliente_id, NEW.cliente_contato_id);
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Titular do vínculo indisponível.' USING ERRCODE = '23503';
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE TRIGGER preencher_vigencia_vinculo_contato
    BEFORE INSERT OR UPDATE OF contratante_id, cliente_id, cliente_contato_id ON cliente_contato_tipo
    FOR EACH ROW EXECUTE FUNCTION vigencia_vinculo_contato();

ALTER TABLE cliente_contato_tipo ALTER COLUMN vigencia SET NOT NULL;
DO $$
DECLARE
    fk_anterior NAME;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'cliente_contato_tipo'::regclass AND conname = 'cliente_contato_tipo_vigencia_fk') THEN
        ALTER TABLE cliente_contato ADD CONSTRAINT cliente_contato_titular_vigencia_un
            UNIQUE (contratante_id, cliente_id, id, vigencia);
        SELECT conname INTO STRICT fk_anterior FROM pg_constraint
         WHERE contype = 'f' AND conrelid = 'cliente_contato_tipo'::regclass AND confrelid = 'cliente_contato'::regclass;
        EXECUTE format('ALTER TABLE cliente_contato_tipo DROP CONSTRAINT %I', fk_anterior);
        ALTER TABLE cliente_contato_tipo ADD CONSTRAINT cliente_contato_tipo_vigencia_fk
            FOREIGN KEY (contratante_id, cliente_id, cliente_contato_id, vigencia)
            REFERENCES cliente_contato (contratante_id, cliente_id, id, vigencia) ON UPDATE CASCADE;
        DROP INDEX cliente_contato_tipo_principal_un;
        -- O mesmo nome mantém a reaplicação da migração 009 compatível com os novos períodos.
        ALTER TABLE cliente_contato_tipo ADD CONSTRAINT cliente_contato_tipo_principal_un
            EXCLUDE USING gist (contratante_id WITH =, cliente_id WITH =, tipo_contato_id WITH =, vigencia WITH &&)
            WHERE (principal);
    END IF;
END;
$$;

COMMIT;
