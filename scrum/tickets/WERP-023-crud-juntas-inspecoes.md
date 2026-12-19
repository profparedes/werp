# WERP-023 — CRUD API: Juntas e Inspeções

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-017, WERP-019, WERP-020, WERP-021, WERP-022
- **Bloqueia:** WERP-024, WERP-025, WERP-034, WERP-035
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, Form Requests/regras, Resources e pendências.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar no Laravel os CRUDs de `joints` (Juntas / Mapa de Solda) e `inspections` (Inspeções / END), fechando a rastreabilidade entre projeto, soldador, EPS, consumível, equipamento e inspetor.

## Escopo

- Criar Controllers, Form Requests (Store/Update), API Resources, Policies e rotas em `routes/api.php` para:
  - `/api/joints`
  - `/api/inspections`
- Regras de validação:
  - `joints`: `project_id`, `welder_id`, `eps_id` obrigatórios e pertencentes ao tenant; `consumable_id` e `equipment_id` opcionais e válidos; código único por projeto/tenant; validar coerência opcional entre projeto da junta e projeto da IEIS/EPS se a regra for adotada (documentar decisão).
  - `inspections`: `joint_id` e `inspector_id` obrigatórios e válidos no tenant; tipo de END e resultado em enums; código/número de laudo único por tenant (ou por junta, documentar); data obrigatória.
- Filtros de listagem: juntas por projeto/soldador/status; inspeções por junta/inspetor/tipo/resultado.
- Retornar dados expandidos opcionais sob demanda (ex.: `?include=welder,eps`) ou manter IDs e enriquecimento no front; escolher abordagem simples, documentar e manter consistente com WERP-019/025.
- Aplicar Policies/perfis e `AuditService`.
- Criar testes de feature cobrindo CRUD, validação de FKs/tenant, uniques, enums, filtros, autorização e soft delete.
- Documentar contratos no `CONTEXT.md`.

## Fora de escopo

- Front-end (WERP-024/025).
- Upload de laudos PDF (Central de Arquivos, tickets 027+).
- Regras de aprovação automática de junta por inspeções.

## Critérios de aceite

- [ ] Rotas CRUD funcionam para `joints` e `inspections` com autenticação/tenant.
- [ ] FKs são validadas contra o tenant e registros deletados são rejeitados.
- [ ] Uniques e enums retornam erros adequados.
- [ ] Filtros essenciais funcionam.
- [ ] Testes de feature e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/JointController.php`, `InspectionController.php`, `apps/api/app/Http/Requests/Joint/*`, `Inspection/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/routes/api.php`, `apps/api/tests/Feature/*`, `CONTEXT.md`.
