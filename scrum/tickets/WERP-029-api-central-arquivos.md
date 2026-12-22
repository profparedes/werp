# WERP-029 — API da Central de Arquivos e vínculos

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-019, WERP-027, WERP-028
- **Bloqueia:** WERP-030, WERP-031, WERP-032, WERP-033, WERP-035, WERP-038
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com todos os endpoints, payloads, regras, exemplos resumidos e limitações.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Expor endpoints autenticados no Laravel para gerenciar pastas, registrar arquivos via fluxo de URL assinada, gerar URLs de visualização/download e criar/remover vínculos de arquivos a registros de qualquer módulo.

## Escopo

- **Pastas:**
  - `GET /api/folders` (árvore ou lista plana por tenant; escolher e documentar), `POST /api/folders`, `PATCH /api/folders/{id}`, `DELETE /api/folders/{id}` (decidir comportamento para arquivos filhos: mover para raiz ou bloquear; documentar).
- **Arquivos:**
  - `POST /api/files/upload-url`: valida nome, MIME, tamanho; gera `file_id`/`storage_key`; retorna URL assinada de upload e dados para confirmação (expiração, método, headers).
  - `POST /api/files`: confirma metadados após upload bem-sucedido (nome, `file_id`/`storage_key`, `folder_id`, mime, size), cria linha em `files` e atualiza `storage_used_bytes` do tenant (validação básica de cota pode ser feita aqui ou refinada em WERP-033).
  - `GET /api/files`: lista com filtros por pasta, busca por nome, paginação.
  - `PATCH /api/files/{id}`: renomear (`name`) e/ou mover (`folder_id`) arquivo do tenant, validando pasta de destino do mesmo tenant e registrando auditoria (necessário para WERP-030 e WERP-038).
  - `GET /api/files/{id}/url`: retorna URL assinada temporária de visualização (15 min) e metadados do arquivo.
  - `DELETE /api/files/{id}`: soft delete; se houver vínculos ativos, retornar `409` (regra detalhada em WERP-033).
- **Vínculos:**
  - `POST /api/file-links` (`file_id`, `entity_type`, `entity_id`): valida que arquivo e entidade pertencem ao tenant, que a entidade existe no módulo correspondente (mapa dos 12 módulos no Laravel) e não está deletada; retorna `409` se vínculo já existir.
  - `DELETE /api/file-links/{id}` e/ou `DELETE /api/file-links?fileId=&entityType=&entityId=`.
  - `GET /api/files/{id}/links`: retorna vínculos com metadados suficientes para o front ("Vinculado a").
  - `GET /api/file-links?entity_type=&entity_id=`: lista arquivos vinculados a uma linha de módulo (para ícone de anexos na tabela).
- Usar `auth:sanctum`, `TenantContext`, Form Requests, API Resources, Policies (viewer leitura; escrita conforme regra), `AuditService` nas escritas e resposta padronizada de WERP-019.
- Criar testes de feature: fluxo upload-url/confirm, URL de visualização, validação de vínculo (módulo inválido, entidade de outro tenant, entidade deletada), unicidade de vínculo, permissões e isolamento entre tenants.

## Fora de escopo

- Telas (WERP-030/031).
- Geração de ZIP/Data Book (WERP-035).
- Limpeza automática de objetos órfãos no bucket.

## Critérios de aceite

- [ ] Fluxo upload-url → upload direto → confirmação de metadados funciona.
- [ ] Renomear/mover arquivo (`PATCH /api/files/{id}`) valida tenant/pasta e funciona.
- [ ] URL de visualização expira e é gerada apenas para arquivo do tenant.
- [ ] Vínculos validam tenant e existência da entidade nos 12 módulos.
- [ ] Listagens de arquivos por pasta e por entidade funcionam.
- [ ] Testes de feature e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/FolderController.php`, `FileController.php`, `FileLinkController.php`, `apps/api/app/Http/Requests/File/*`, `Folder/*`, `FileLink/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/routes/api.php`, `apps/api/tests/Feature/*`, `CONTEXT.md`.
