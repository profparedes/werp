# WERP-027 — Migrations e models da Central de Arquivos

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-003, WERP-004
- **Bloqueia:** WERP-028, WERP-029, WERP-035
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com tabelas, colunas, constraints, índices, models e migrations geradas.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar as migrations, policies RLS e models Eloquent da Central de Arquivos e vínculos bidirecionais: `folders`, `files` e `file_links`.

## Escopo

- Criar migrations Laravel seguindo `architecture.md` (seção 5.3) e padrão RLS de WERP-004:
  - `folders`: `id` UUID, `tenant_id`, `parent_id` (self FK, ON DELETE CASCADE), `name`, `created_at`, `updated_at`; unique `(tenant_id, parent_id, name)` (avaliar tratamento de parent nulo no PostgreSQL; documentar solução, ex.: índice único parcial ou coluna `parent_id` default/tratamento na aplicação).
  - `files`: `id` UUID, `tenant_id`, `folder_id` (FK opcional, ON DELETE SET NULL), `name`, `storage_key` (unique), `mime_type`, `size_bytes`, `deleted_at`, `uploaded_by` FK `users`, `created_at`, `updated_at`; índices por tenant/folder.
  - `file_links`: `id` UUID, `tenant_id`, `file_id` FK (`files`, ON DELETE RESTRICT), `entity_type`, `entity_id` UUID, `created_at`; unique `(file_id, entity_type, entity_id)`; índices em `(tenant_id, entity_type, entity_id)` e `file_id`.
- Criar models `Folder`, `File` (ou `StoredFile` se conflitar com classe nativa `File` do PHP — escolher nome seguro, ex.: `StoredFile` com `$table = 'files'` e documentar), `FileLink`, com `HasUuids`, `BelongsToTenant`, `SoftDeletes` onde aplicável, casts e relacionamentos (`Folder->parent/children/files`, `StoredFile->folder/links/uploader`, `FileLink->file`).
- Aplicar RLS nas novas tabelas conforme padrão de WERP-004.
- Criar testes básicos de relacionamentos/constraints (se banco de teste permitir).

## Fora de escopo

- Integração com Supabase Storage/R2 (WERP-028).
- Endpoints e telas (WERP-029/030).
- Upload real de arquivos.

## Critérios de aceite

- [ ] Tabelas `folders`, `files` e `file_links` criadas com FKs, uniques, índices e RLS.
- [ ] Constraint de arquivo em uso (`ON DELETE RESTRICT`) garantida no banco.
- [ ] Models com UUID, tenant scope, casts e relacionamentos funcionando (sem conflito com classes nativas do PHP).
- [ ] Testes básicos e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*`, `apps/api/app/Models/Folder.php`, `StoredFile.php` (ou `File.php`), `FileLink.php`, `apps/api/tests/**`, `CONTEXT.md`.
