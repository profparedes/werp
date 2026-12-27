-- WERP — creates the runtime role `werp_app` (run with the owner role).
-- No password is included: set it outside Git, for example:
--   ALTER ROLE werp_app WITH LOGIN PASSWORD '<strong-password>';
-- Run with psql (or Supabase SQL Editor) AFTER running the migrations.
-- On Supabase/Neon the runtime role must use the `werp_app.<project-ref>` format
-- in the Session Pooler/direct connection string.

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'werp_app') THEN
        CREATE ROLE werp_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS;
    ELSE
        BEGIN
            ALTER ROLE werp_app WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS;
        EXCEPTION WHEN insufficient_privilege THEN
            -- On managed databases (e.g. Supabase), the owner role may lack permission
            -- to alter attributes of an existing role; the grants below still apply.
            RAISE NOTICE 'Role werp_app já existe; sem permissão para ALTER ROLE neste ambiente (atributos atuais preservados).';
        END;
    END IF;
END
$$;

-- The runtime role only accesses the public schema and cannot create objects.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO werp_app;

-- DML on core tables, base registers, technical documents, and traceability (RLS still filters rows by tenant).
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE
    tenants,
    users,
    tenant_module_settings,
    audit_log,
    companies,
    projects,
    welders,
    operational,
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

-- Sanctum tokens (WERP-005): no RLS (token lookup happens before TenantContext).
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE personal_access_tokens TO werp_app;

-- Sequences (audit_log.id BIGSERIAL, personal_access_tokens.id BIGSERIAL).
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO werp_app;

-- Authentication lookups (SECURITY DEFINER) and future tables/sequences created by the owner role.
GRANT EXECUTE ON FUNCTION werp_auth_lookup_user(TEXT) TO werp_app;
GRANT EXECUTE ON FUNCTION werp_auth_lookup_tenant_id(UUID) TO werp_app;
-- Safe tenant listing for the expiration alerts job (WERP-034).
GRANT EXECUTE ON FUNCTION werp_job_list_tenant_ids() TO werp_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO werp_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO werp_app;
