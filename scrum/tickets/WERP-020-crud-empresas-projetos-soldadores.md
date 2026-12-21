# WERP-020 — CRUD API: Empresas, Projetos e Soldadores

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-015, WERP-019
- **Bloqueia:** WERP-021, WERP-022, WERP-024, WERP-026
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, Form Requests/regras, Resources e decisões.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar no Laravel os CRUDs dos módulos `companies` (Empresas), `projects` (Projetos/OS) e `welders` (Soldadores), com validação, autorização, paginação/filtros e auditoria.

## Escopo

- Criar Controllers, Form Requests (Store/Update), API Resources, Policies e rotas em `routes/api.php` para:
  - `/api/companies`
  - `/api/projects`
  - `/api/welders`
- Regras de validação específicas:
  - `companies`: tipo válido no enum; nome obrigatório; documento/CNPJ opcional com validação básica de formato se preenchido.
  - `projects`: código e nome obrigatórios; `company_id` opcional deve pertencer ao tenant e não estar deletado; datas coerentes (previsão >= início quando ambas preenchidas); código único por tenant.
  - `welders`: nome e sinete obrigatórios; unicidade de sinete por tenant tratada como `409` (ou `422` conforme padrão definido em WERP-019; documentar e manter consistente).
- Listagem/filtros: `projects` por status e busca por código/nome; `welders` busca por nome/sinete e filtro por status; `companies` busca por nome/documento e filtro por tipo.
- Incluir os campos opcionais que podem ser ocultados pelo tenant (a API continua aceitando/retornando; a ocultação é de UI).
- Aplicar Policies/perfis (viewer leitura; escrita conforme regra definida em WERP-019).
- Criar testes de feature cobrindo listagem paginada, busca, criação, validação, unicidade, isolamento entre tenants, autorização e soft delete/auditoria.
- Documentar exemplos resumidos de requisição/resposta no `CONTEXT.md`.

## Fora de escopo

- Front-end (WERP-024).
- Outros módulos (tickets 021–023).
- Validações externas de CNPJ em serviços terceiros.

## Critérios de aceite

- [x] Rotas CRUD funcionam para os 3 módulos com autenticação/tenant.
- [x] Validações e regras específicas retornam erros claros no envelope padrão.
- [x] Conflito de sinete duplicado em welders retorna erro de conflito/validação documentado.
- [x] Filtros/busca configurados funcionam.
- [x] Testes de feature e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/CompanyController.php`, `ProjectController.php`, `WelderController.php`, `apps/api/app/Http/Requests/Company/*`, `Project/*`, `Welder/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/routes/api.php`, `apps/api/tests/Feature/*`, `CONTEXT.md`.
