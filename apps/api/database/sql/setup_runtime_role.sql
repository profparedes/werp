-- WERP — criação da role de runtime `werp_app` (executar com a role proprietária).
-- Não inclui senha: defina-a fora do Git, por exemplo:
--   ALTER ROLE werp_app WITH LOGIN PASSWORD '<senha-forte>';
-- Execute com psql (ou SQL Editor do Supabase) DEPOIS de rodar as migrations.
-- No Supabase/Neon a role de runtime deve ter formato `werp_app.<project-ref>`
-- na string de conexão do Session Pooler/direta.

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'werp_app') THEN
        CREATE ROLE werp_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS;
    ELSE
        BEGIN
            ALTER ROLE werp_app WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS;
        EXCEPTION WHEN insufficient_privilege THEN
            -- Em bancos gerenciados (ex.: Supabase), a role proprietária pode não ter
            -- permissão para alterar atributos da role existente; os grants abaixo seguem valendo.
            RAISE NOTICE 'Role werp_app já existe; sem permissão para ALTER ROLE neste ambiente (atributos atuais preservados).';
        END;
    END IF;
END
$$;

-- A role de runtime só acessa o schema public e não pode criar objetos.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO werp_app;

-- DML nas tabelas de núcleo, cadastros base, documentos técnicos e rastreabilidade (RLS continua filtrando as linhas por tenant).
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE
    tenants,
    users,
    tenant_module_settings,
    audit_log,
    companies,
    projects,
    welders,
    inspectors,
    equipments,
    consumables,
    rqs,
    rqps,
    eps,
    ieis,
    joints,
    inspections,
    folders,
    files,
    file_links
TO werp_app;

-- Tokens Sanctum (WERP-005): sem RLS (lookup do token acontece antes do TenantContext).
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE personal_access_tokens TO werp_app;

-- Sequências (audit_log.id BIGSERIAL, personal_access_tokens.id BIGSERIAL).
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO werp_app;

-- Lookups de autenticação (SECURITY DEFINER) e futuras tabelas/sequências criadas pela role proprietária.
GRANT EXECUTE ON FUNCTION werp_auth_lookup_user(TEXT) TO werp_app;
GRANT EXECUTE ON FUNCTION werp_auth_lookup_tenant_id(UUID) TO werp_app;
-- Listagem segura de tenants para o job de alertas de vencimento (WERP-034).
GRANT EXECUTE ON FUNCTION werp_job_list_tenant_ids() TO werp_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO werp_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO werp_app;
