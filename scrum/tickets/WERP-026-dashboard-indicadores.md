# WERP-026 — Dashboard com indicadores e vencimentos

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-007, WERP-011, WERP-020, WERP-021, WERP-022, WERP-023
- **Bloqueia:** WERP-034, WERP-037
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 6 e 7, Fase 1 e 4).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoint de indicadores, critérios de cálculo, cards e pendências.
- Execute `php artisan test`, Pint, `npm run build` e `npm run lint` (conforme arquivos alterados) e registre o resultado.

## Objetivo

Transformar o Dashboard placeholder em uma visão executiva inicial com contadores dos módulos e destaque de vencimentos de RQS e calibrações de equipamentos, usando dados reais da API Laravel.

## Escopo

- Criar endpoint autenticado Laravel `GET /api/dashboard/summary` (controller/service) retornando, para o tenant do `TenantContext`:
  - Contadores de registros ativos (não deletados) por módulo relevante (empresas, projetos, soldadores, RQS, equipamentos, juntas, inspeções etc.).
  - RQS vencendo nos próximos 30 dias e vencidas.
  - Equipamentos com calibração vencendo nos próximos 30 dias e vencida.
  - Totais simples úteis (ex.: juntas por status, inspeções pendentes/reprovadas).
- Implementar queries Eloquent eficientes com `BelongsToTenant`/`TenantContext`, filtros `deleted_at IS NULL` e índices adequados.
- Criar testes de feature para o endpoint (tenant isolation, contagens, janela de vencimento).
- Criar/atualizar `DashboardPage` no front-end com cards de resumo (visual corporativo, ícones, números grandes), listas/tabelas resumidas de "Próximos vencimentos" com links para os módulos e estado vazio amigável.
- Carregar dados com TanStack Query e suportar loading/erro; considerar tenant sem dados.
- Não usar números hardcoded; tudo deve vir da API/banco.

## Fora de escopo

- Gráficos complexos (pode ser evolução futura).
- Cron/notificação de alertas (WERP-034).
- Exportação de relatórios (WERP-035).

## Critérios de aceite

- [x] Endpoint `GET /api/dashboard/summary` retorna dados corretos do tenant autenticado.
- [x] Dashboard exibe contadores e listas de vencimentos reais.
- [x] Links navegam para os módulos correspondentes.
- [x] Estados de loading, erro e vazio tratados.
- [x] Testes da API, Pint, build e lint do front passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/DashboardController.php`, `apps/api/app/Services/DashboardService.php` (ou similar), `apps/api/routes/api.php`, `apps/api/tests/Feature/Dashboard/*`, `apps/web/src/pages/DashboardPage.tsx`, `apps/web/src/hooks/useDashboard.ts`, `CONTEXT.md`.
