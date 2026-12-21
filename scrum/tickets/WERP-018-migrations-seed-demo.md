# WERP-018 — Migrations aplicadas, seeders e dados de demonstração

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-003, WERP-004, WERP-015, WERP-016, WERP-017
- **Bloqueia:** WERP-026, WERP-034, WERP-036
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 5 e 7, Fase 1).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com como rodar migrations/seed, credenciais demo, dados criados e validação de RLS.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Validar todas as migrations (incluindo RLS) em banco limpo e criar seeders/factories de uma empresa modelo com dados fictícios realistas para demonstração a investidores.

## Escopo

- Revisar/executar todas as migrations em PostgreSQL limpo (via role proprietária) e garantir que o SQL de RLS/policies das tabelas de núcleo e domínio está aplicado.
- Criar seeders e factories Laravel:
  - Tenant de demonstração com nome realista (ex.: "Solda Forte Engenharia") e configurações de módulos ativas.
  - Usuários de demo para perfis principais (`admin`, `engineer`, `inspector`, `viewer`) com senha hash conhecida e documentada no `CONTEXT.md` (credenciais apenas para ambiente de demonstração/dev).
  - Empresas, projetos, soldadores, inspetores, equipamentos, consumíveis, RQS (algumas vencendo em breve e algumas vencidas), RQPS, EPS, IEIS, juntas e inspeções coerentes entre si.
  - Dados idempotentes ou com instrução de reset seguro (`migrate:fresh --seed`) documentada.
- Criar `DatabaseSeeder` encadeando os seeders de demo e factories para geração de dados auxiliares.
- Garantir que o seed funcione com `TenantContext`/`BelongsToTenant` (definir tenant explicitamente sem vazar entre tenants) e que as policies RLS permitam a carga com a role de runtime/seed correta (documentar).
- Adicionar comando Artisan de demonstração se útil (ex.: `php artisan werp:seed-demo`) e validar login com um usuário demo via endpoint de auth (teste manual documentado).
- Documentar no `CONTEXT.md` o passo a passo completo: provisionar Supabase, criar roles, `.env`, `php artisan migrate --seed`, credenciais de login demo.

## Fora de escopo

- Endpoints CRUD dos módulos (tickets 019–023).
- Deploy de banco em produção (WERP-036).
- Arquivos/PDFs reais (Central de Arquivos virá depois).

## Critérios de aceite

- [x] Migrations aplicam do zero em PostgreSQL limpo sem erros.
- [x] RLS habilitada e validada nas tabelas de núcleo e domínio.
- [x] Seed cria tenant demo com dados realistas e relacionados, com reset/idempotência documentada.
- [x] Credenciais demo e forma de login documentadas no `CONTEXT.md`.
- [x] Testes de seed (se viável no ambiente de testes) e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/seeders/*`, `apps/api/database/factories/*`, `apps/api/app/Console/Commands/*` (se aplicável), `apps/api/tests/**`, `CONTEXT.md`.
