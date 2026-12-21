# WERP-021 — CRUD API: Inspetores, Equipamentos e Consumíveis

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-015, WERP-019
- **Bloqueia:** WERP-024, WERP-026
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, Form Requests/regras, Resources e decisões.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar no Laravel os CRUDs dos módulos `inspectors` (Inspetores), `equipments` (Equipamentos) e `consumables` (Consumíveis), com validação, autorização, filtros e auditoria.

## Escopo

- Criar Controllers, Form Requests (Store/Update), API Resources, Policies e rotas em `routes/api.php` para:
  - `/api/inspectors`
  - `/api/equipments`
  - `/api/consumables`
- Regras de validação específicas:
  - `inspectors`: nome e nível/modalidade obrigatórios; data de validade válida; status permitido; certificação/registro coerentes.
  - `equipments`: nome/identificação e tipo obrigatórios; data de validade de calibração >= última calibração quando ambas presentes; número de série único por tenant se definido como identificador (documentar decisão).
  - `consumables`: nome e tipo obrigatórios; classificação AWS/lote/certificado opcionais conforme catálogo; validade >= data de referência se existir.
- Listagens com busca e filtros úteis (status, tipo, validade/calibração) conforme motor de WERP-019.
- Aplicar Policies/perfis e `AuditService`.
- Criar testes de feature cobrindo CRUD, validações, filtros, isolamento entre tenants, autorização e soft delete.
- Documentar decisões e exemplos resumidos no `CONTEXT.md`.

## Fora de escopo

- Front-end (WERP-024).
- Alertas de vencimento (WERP-034).
- Outros módulos (tickets 020, 022, 023).

## Critérios de aceite

- [x] Rotas CRUD funcionam para os 3 módulos com autenticação/tenant.
- [x] Validações e coerência de datas aplicadas.
- [x] Busca/filtros essenciais funcionam.
- [x] Testes de feature e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/InspectorController.php`, `EquipmentController.php`, `ConsumableController.php`, `apps/api/app/Http/Requests/Inspector/*`, `Equipment/*`, `Consumable/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/routes/api.php`, `apps/api/tests/Feature/*`, `CONTEXT.md`.
