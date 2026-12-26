# WERP-046 — Página Timeline no menu, abaixo do Dashboard

- **Fase:** 7 — Pós-MVP: Timeline
- **Depende de:** WERP-045
- **Bloqueia:** —
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas o front-end da Timeline consumindo `GET /api/timeline`; não altere backend, migrations ou contrato da API além de ajustes de tipos no front.
- Reutilize o `RecordDetailsModal` de WERP-043 para abrir os registros; não crie outro modal nem alterar o deep link `?record=`.
- Preserve o padrão visual/acessibilidade (Tailwind/Shadcn, componentes existentes), textos pt-BR e comportamento responsivo do AppShell/Sidebar.
- Ao finalizar, **atualize `CONTEXT.md`** com rota, item de navegação, hook/tipos, layout, filtros, estados, integração com o modal e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e o teste unitário aplicável e registre o resultado.

## Objetivo

Adicionar a página **Timeline** imediatamente abaixo de **Dashboard** na navegação, exibindo em uma tabela visual os prazos por data — vencidos, vencendo hoje e próximos de vencer — com filtros, destaque de urgência e acesso aos detalhes de cada registro.

## Escopo

### Rota e navegação

- Em `apps/web/src/App.tsx`, adicionar a rota filha `timeline` (`/timeline`) dentro do layout protegido (`ProtectedRoute` + `AppShell`), sem restrição de admin (todos os perfis autenticados podem visualizar).
- Em `apps/web/src/components/layout/SidebarNav.tsx`, adicionar o item **Timeline** na seção “Visão geral”, **imediatamente abaixo de Dashboard**, com ícone adequado (ex.: `CalendarClock`), `NavLink` para `/timeline`, suporte a modo recolhido/mobile, `onNavigate` e estado ativo como os demais links.
- `useDocumentTitle` deve exibir “Timeline”.

### Hook, tipos e cliente da API

- Criar `apps/web/src/hooks/useTimeline.ts` com tipos `TimelineItem`, `TimelineSummary`, `TimelineResponse`, `TimelineBucket`, `TimelineFilters` (`module?`, `bucket?`), chamando `GET /timeline` via `api` e query params opcionais; usar chave de cache dedicada em `queryKeys` (`queryKeys.timeline`), preservando os padrões do TanStack Query do projeto.
- Adicionar helpers puros em `apps/web/src/lib/timeline.ts` (ex.: labels/descrições de buckets, formatação de dias restantes, chave estável de item) e cobri-los com `apps/web/tests/timeline.test.ts` executável por `node --import tsx --test apps/web/tests/timeline.test.ts`.
- Invalidar a query da Timeline quando mutações de módulos alterarem registros (ex.: no fluxo de `useModuleMutations` após criar/editar/excluir) e configurar `refetchOnMount`/`staleTime` curto para que a página reflita dados atualizados ao navegar de volta; não é necessário WebSocket/tempo real.
- Mapear `ApiError` para mensagens amigáveis, incluindo erro de rede/`422` de filtro e sessão expirada conforme padrão existente (`api`/auth store).

### Página `/timeline`

- Criar `apps/web/src/pages/TimelinePage.tsx` com cabeçalho “Timeline” e descrição curta sobre prazos e vencimentos; indicar o horizonte retornado pela API (ex.: “Próximos 90 dias”).
- **Resumo visual:** cards/indicadores no topo para `Vencidos`, `Vencem hoje` e `Próximos` usando `summary` da API, com cores/ícones distintos e texto (não depender apenas de cor); opcionalmente tornar os cards clicáveis para aplicar o filtro de bucket correspondente, com estado acessível.
- **Filtros:**
  - select de módulo com “Todos os módulos” e as opções derivadas dos módulos presentes em `summary.by_module` (labels via `useModuleSettings`/catálogo, na ordem oficial; chaves sem label usam fallback);
  - filtro de bucket com opções “Todos”, “Vencidos”, “Hoje”, “Próximos” (chips ou select acessível);
  - botão “Limpar filtros” quando houver filtro ativo;
  - os filtros devem consultar a API com `module`/`bucket` (query key incluindo os filtros), mantendo o resumo geral da API visível.
- **Tabela gráfica/visual de prazos:**
  - usar tabela semântica (`<table>` com `<caption class="sr-only">`, `thead`, `tbody`) em um card com rolagem horizontal em telas pequenas ou layout alternativo acessível;
  - agrupar/seccionar as linhas por bucket na ordem **Vencidos → Hoje → Próximos** (respeitando a ordenação entregue pela API dentro de cada grupo), com cabeçalhos de grupo e indicador visual (cor/ícone/barra lateral) distinto por urgência;
  - colunas claras: **Data** (formatada com `formatModuleDate`), **Item** (título em destaque, subtítulo e badge do módulo/label), **Status** (label amigável da opção do catálogo quando disponível; fallback valor bruto/“—”) e **Urgência** (badge com texto: “Vencido há N dias”, “Vence hoje”, “Vence em N dias”, com variantes visuais `destructive`/`warning`/etc. coerentes com o design system);
  - cada linha deve permitir abrir o `RecordDetailsModal` (ex.: botão no título ou ação “Ver detalhes” com foco visível, `aria-label` incluindo o título), passando `module_key` e `id`; o modal já oferece “Ir para a tabela X”;
  - manter a tabela legível com muitos itens e sem quebrar textos longos (truncamento/`title` ou quebra controlada).
- **Estados:**
  - loading: skeleton/indicadores e linhas com `aria-busy` e texto para leitor de tela;
  - erro: alerta com mensagem amigável e botão “Tentar novamente” (`refetch`), sem renderizar tabela vazia como se não houvesse dados;
  - vazio sem filtros: estado vazio explicando que não há prazos no período/módulos habilitados;
  - vazio com filtros: mensagem específica (“Nenhum item para os filtros selecionados”) com botão “Limpar filtros”;
  - módulo desativado: a API já exclui os itens; a página não deve oferecer filtro/ação para módulo inexistente ou desativado.
- Responsividade: cabeçalho, cards e filtros se reorganizam em telas pequenas; sidebar mobile fecha ao navegar (via `onNavigate`); não introduzir overflow horizontal na página.

## Fora de escopo

- Alterações no backend/API, migrations, seeders ou configuração `TIMELINE_WINDOW_DAYS` (WERP-045).
- Novas fontes de data além das seis da API, edição/exclusão/criação de registros na Timeline, exportação, notificações ou calendário mensal interativo.
- Alterar Dashboard, Central de Arquivos, modal de detalhes ou deep link existentes além de reutilizá-los.
- Testes E2E com Playwright.

## Critérios de aceite

- [ ] `/timeline` está acessível a todos os perfis autenticados e o item “Timeline” aparece imediatamente abaixo de Dashboard na sidebar (desktop recolhida/expandida e mobile), com estado ativo e título da página.
- [ ] A página consome `GET /api/timeline`, exibe resumo por bucket, filtros de módulo/bucket via API, tabela visual agrupada por urgência com data/item/status/urgência, e estados de loading/erro/vazio (com e sem filtros) e “Limpar filtros”.
- [ ] Clicar em um item abre o `RecordDetailsModal` com o registro correto e a ação “Ir para a tabela X” funciona; a página permanece coerente após voltar.
- [ ] Layout responsivo e acessível (tabela semântica, textos além de cor, foco visível, leitor de tela) e sem overflow horizontal da página.
- [ ] `npm run build`, `npm run lint`, Prettier e `node --import tsx --test apps/web/tests/timeline.test.ts` passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/App.tsx`, `apps/web/src/components/layout/SidebarNav.tsx`.
- `apps/web/src/pages/TimelinePage.tsx`, `apps/web/src/hooks/useTimeline.ts`, `apps/web/src/lib/timeline.ts`, `apps/web/src/lib/query-client.ts`, `apps/web/src/hooks/useModuleMutations.ts` (invalidação).
- Reutilização de `apps/web/src/components/modules/RecordDetailsModal.tsx`, `hooks/useModuleSettings.ts`, `lib/module-format.ts` e componentes `ui/*`.
- `apps/web/tests/timeline.test.ts`.
- `CONTEXT.md`.
