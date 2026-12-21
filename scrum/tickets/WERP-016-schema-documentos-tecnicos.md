# WERP-016 — Migrations e models dos documentos técnicos

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-015
- **Bloqueia:** WERP-017, WERP-018, WERP-022
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com tabelas, relacionamentos, colunas e decisões.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar as migrations, policies RLS e models Eloquent dos documentos técnicos de soldagem: `rqs`, `rqps`, `eps` e `ieis`, com seus relacionamentos.

## Escopo

- Criar migrations Laravel seguindo o padrão multi-tenant/soft delete/RLS e alinhadas ao catálogo (WERP-006):
  - `rqs`: `welder_id` FK (`welders`, ON DELETE RESTRICT), `code`, `process`, `standard` (ASME IX/AWS D1.1 etc.), posição, faixa de espessura/diâmetro se aplicável, `issue_date`, `expiration_date`, status/observações; código único por tenant.
  - `rqps`: código, título/descrição, processo, norma, faixa de espessura, data de emissão/validade ou revisão, status/observações.
  - `eps`: `rqps_id` FK (`rqps`, ON DELETE RESTRICT), código único por tenant, revisão, processo, descrição/parâmetros essenciais (campos tipados; JSONB apenas se justificado e documentado), status/observações.
  - `ieis`: `eps_id` FK (`eps`, ON DELETE RESTRICT), `project_id` FK (`projects`, ON DELETE RESTRICT ou SET NULL conforme regra documentada), código único por tenant, revisão, descrição, status/observações.
- Garantir índices em `tenant_id`, FKs e uniques por tenant.
- Criar models Eloquent (`Rqs`, `Rqps`, `Eps`, `Ieis` — ou nomes no singular `Rqs`/`RqsDocument` seguir padrão coerente e documentar), com UUID, tenant scope, SoftDeletes, casts e relacionamentos (`Welder->rqs`, `Rqps->eps`, `Eps->ieis`, `Project->ieis`).
- Aplicar RLS nas novas tabelas na migration conforme padrão de WERP-004.
- Criar testes básicos de relacionamentos/uniques (se banco de teste permitir).

## Fora de escopo

- Seed final (WERP-018).
- Form Requests, Controllers, Resources e rotas (WERP-022).
- Juntas e inspeções (WERP-017).

## Critérios de aceite

- [x] As 4 tabelas existem com FKs, constraints e RLS coerentes.
- [x] Soft delete e timestamps presentes em todas.
- [x] Uniques por tenant definidos para códigos.
- [x] Models com tenant scope, SoftDeletes, casts e relacionamentos funcionando.
- [x] Testes básicos e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*`, `apps/api/app/Models/Rqs.php` (ou equivalente), `Rqps.php`, `Eps.php`, `Ieis.php`, `apps/api/app/Enums/*` (se necessário), `apps/api/tests/**`, `CONTEXT.md`.
