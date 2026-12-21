# WERP-022 — CRUD API: RQS, RQPS, EPS e IEIS

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-016, WERP-019, WERP-020
- **Bloqueia:** WERP-024, WERP-025, WERP-026, WERP-035
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, Form Requests/regras, Resources e pendências.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar no Laravel os CRUDs dos documentos técnicos `rqs`, `rqps`, `eps` e `ieis`, garantindo validação dos vínculos entre eles e isolamento por tenant.

## Escopo

- Criar Controllers, Form Requests (Store/Update), API Resources, Policies e rotas em `routes/api.php` para:
  - `/api/rqs`
  - `/api/rqps`
  - `/api/eps`
  - `/api/ieis`
- Regras de negócio/validação:
  - `rqs`: `welder_id` obrigatório e existente no tenant (não deletado); código único por tenant; `expiration_date >= issue_date`; processo/norma obrigatórios.
  - `rqps`: código único por tenant; campos técnicos obrigatórios conforme schema/catálogo.
  - `eps`: `rqps_id` obrigatório e existente no tenant; código único por tenant.
  - `ieis`: `eps_id` e `project_id` obrigatórios e existentes no tenant; código único por tenant.
- Incluir filtros de listagem úteis: RQS por soldador, status/validade; EPS por RQPS; IEIS por EPS/projeto.
- Garantir que registros referenciados por outros não possam ser hard-deleted (soft delete apenas); ao excluir documento com dependentes ativos, retornar `409` com mensagem clara (avaliar por módulo e documentar).
- Aplicar Policies/perfis e `AuditService`.
- Criar testes de feature cobrindo CRUD, vínculos inválidos/de outro tenant, unicidade de códigos, regra de exclusão com dependentes, filtros e autorização.
- Documentar contratos e exemplos resumidos no `CONTEXT.md`.

## Fora de escopo

- Front-end e selects dinâmicos (WERP-024/025).
- Juntas e inspeções (WERP-023).
- Geração automática de PDF dos documentos.

## Critérios de aceite

- [x] Rotas CRUD funcionam para os 4 módulos com autenticação/tenant.
- [x] Vínculos inválidos ou de outro tenant retornam `422`/`404` sem vazamento de dados.
- [x] Códigos duplicados retornam erro de conflito/validação documentado.
- [x] Exclusão com dependentes retorna `409` quando aplicável.
- [x] Filtros essenciais funcionam.
- [x] Testes de feature e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/RqsController.php` (ou equivalente), `RqpsController.php`, `EpsController.php`, `IeisController.php`, `apps/api/app/Http/Requests/Rqs/*`, `Rqps/*`, `Eps/*`, `Ieis/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/routes/api.php`, `apps/api/tests/Feature/*`, `CONTEXT.md`.
