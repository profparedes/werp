# WERP-024 — ModulePage genérica para listagem e CRUD

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-006, WERP-007, WERP-011, WERP-013, WERP-014, WERP-020, WERP-021, WERP-022, WERP-023
- **Bloqueia:** WERP-025, WERP-026, WERP-031, WERP-038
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
- Ações por linha: editar (abre o `ModuleFormDialog` de WERP-014), excluir (com confirmação, chamando `DELETE /api/<recurso>/{id}` e invalidando cache).
- **Adicionar registro no topo da tabela com botão contextual** no formato `+ <Singular>` derivado do módulo (ex.: `+ Soldador`, `+ Empresa`, `+ Projeto`, `+ RQS`, `+ Junta`, `+ Inspeção`), nunca um rótulo genérico como "Novo". Esses rótulos singulares devem vir do catálogo/contrato (`singular_label` ou `add_label` em `ModuleDefinition` no Laravel e em `packages/shared-types`, ou mapa equivalente documentado no front se não fizer sentido alterar o contrato). O clique abre o `ModuleFormDialog` em modo de criação (modal/dialog, sem navegar para outra página) com exatamente os mesmos campos/colunas visíveis da tabela do módulo (catálogo menos `hidden_columns`), respeitando tipos e validações de WERP-014.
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

- [x] Todas as rotas `/modulos/:moduleKey` válidas renderizam tabela com dados da API Laravel.
- [x] Criar, editar e excluir funcionam para os módulos com feedback e invalidação de cache.
- [x] Cada tabela exibe o botão contextual `+ <Singular>` (ex.: `+ Soldador`) que abre o modal de criação com os mesmos campos/colunas visíveis da tabela, sem navegação de página.
- [x] Colunas ocultas do tenant não aparecem na tabela nem no formulário.
- [x] Módulo desabilitado não é acessível pela URL direta.
- [x] Ações respeitam o perfil do usuário.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Validações

- `php artisan test` (Docker `werp-php:8.5`, SQLite em memória): 228 passaram, 4 skip (exclusivos de PostgreSQL), 6863 asserções.
- `./vendor/bin/pint --test`: 235 arquivos, PASS.
- `npm run build`: PASS (`@werp/shared-types` + `tsc -b && vite build`; JS 568,65 kB / CSS 51,04 kB, aviso de chunk > 500 kB do Vite).
- `npm run lint`: PASS.
- `prettier --check` nos arquivos criados/alterados: PASS.

## Arquivos/áreas esperadas

- `apps/web/src/pages/ModulePage.tsx`, `apps/web/src/hooks/useModule*.ts`, `apps/web/src/lib/module-endpoints.ts` (ou similar), `packages/shared-types` e catálogo Laravel (ajustes de tipos/metadados, ex.: rótulo singular), `apps/web/src/App.tsx`, `CONTEXT.md`.

> **Nota de escopo (atualizado):** o envio de anexos por drag-and-drop dentro do modal de criação/edição (arquivos do computador ou da Central de Arquivos, com upload para a pasta do módulo) **não** faz parte deste ticket; será implementado em **WERP-038**, reutilizando este modal e os componentes de arquivos de WERP-029/030/031.
