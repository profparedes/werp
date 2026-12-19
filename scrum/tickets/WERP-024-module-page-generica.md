# WERP-024 — ModulePage genérica para listagem e CRUD

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-006, WERP-007, WERP-011, WERP-013, WERP-014, WERP-020, WERP-021, WERP-022, WERP-023
- **Bloqueia:** WERP-025, WERP-026, WERP-031
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 6.2 e 7, Fase 2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com padrão de página, hooks de dados, como adicionar novos módulos e pendências.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar a página genérica `/modulos/:moduleKey` que renderiza listagem e CRUD completo de qualquer um dos 12 módulos a partir do catálogo/configurações retornados pela API Laravel e dos endpoints REST.

## Escopo

- Criar `apps/web/src/pages/ModulePage.tsx` resolvendo o módulo pelo `moduleKey` nas configurações/catálogo da API (404/estado de erro se inválido ou desabilitado para o tenant).
- Buscar dados do endpoint Laravel correspondente com TanStack Query (`useQuery`/`useMutation`), incluindo paginação/busca/filtros básicos suportados pela API (`page`, `pageSize`, `search`, filtros).
- Montar colunas do `DataTable` a partir da definição do catálogo (API/`packages/shared-types`), aplicando `hidden_columns` do tenant em `columnVisibility` e formatando valores (datas, enums, booleanos, referências como ID ou rótulo quando disponível).
- Ações por linha: editar (abre formulário padrão de WERP-014), excluir (com confirmação, chamando `DELETE /api/<recurso>/{id}` e invalidando cache) e criar registro no topo da página.
- Exibir apenas ações permitidas ao perfil do usuário (viewer não cria/edita/exclui); perfil obtido da sessão (`/api/auth/me`).
- Exibir feedback de sucesso/erro em mutações, incluindo `409` de exclusão com dependentes e erros `422`; estados de loading/vazio/erro.
- Criar hooks reutilizáveis em `apps/web/src/hooks/` (ex.: `useModuleList`, `useModuleMutations`) mapeando `moduleKey` para endpoint REST da API Laravel (`/api/companies`, `/api/projects`, `/api/welders`, `/api/rqs`, `/api/inspectors`, `/api/equipments`, `/api/consumables`, `/api/rqps`, `/api/eps`, `/api/ieis`, `/api/joints`, `/api/inspections`) e chaves de query.
- Ajustar o catálogo/helper se necessário (ex.: incluir `api_endpoint` no contrato do Laravel/shared-types) para evitar duplicação de mapeamento.
- Garantir que todos os 12 módulos abram e listem dados do seed.

## Fora de escopo

- Selects dinâmicos de relacionamentos e UX específica (WERP-025).
- Anexos de arquivos nas linhas (WERP-031).
- Dashboard (WERP-026).

## Critérios de aceite

- [ ] Todas as rotas `/modulos/:moduleKey` válidas renderizam tabela com dados da API Laravel.
- [ ] Criar, editar e excluir funcionam para os módulos com feedback e invalidação de cache.
- [ ] Colunas ocultas do tenant não aparecem na tabela nem no formulário.
- [ ] Módulo desabilitado não é acessível pela URL direta.
- [ ] Ações respeitam o perfil do usuário.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/ModulePage.tsx`, `apps/web/src/hooks/useModule*.ts`, `apps/web/src/lib/module-endpoints.ts` (ou similar), `packages/shared-types` (ajustes de tipos), `apps/web/src/App.tsx`, `CONTEXT.md`.
