# WERP-060 — URLs do front-end sempre em inglês por padrão

- **Fase:** 11 — Pós-MVP: Ajustes de i18n, URLs e anexos
- **Depende de:** WERP-009, WERP-054, WERP-057
- **Bloqueia:** WERP-065 (rota `/permissions` do menu Permissões)
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) e documentação; **não altere rotas `/api/*` do Laravel** (que já usam inglês), chaves de módulos (`ModuleKey`), nomes de pastas reais da Central de Arquivos, conteúdo do usuário ou nomes de arquivos baixados.
- Preserve navegação, deep link `?record=<id>`, parâmetros de busca/hash, autenticação/redirect de sessão e o fallback SPA do `vercel.json`.
- Ao finalizar, **atualize `CONTEXT.md`** com o mapa de rotas, redirecionamentos legados e a convenção de novas rotas em inglês; execute build, lint, Prettier e os testes web aplicáveis.

## Objetivo

Padronizar todas as URLs (rotas do React Router) do front-end para nomes em **inglês**, independentes do idioma da interface; manter redirects de compatibilidade para as URLs antigas em português. A partir deste ticket, toda nova rota/menu deve usar caminho em inglês (ex.: o futuro menu Permissões será `/permissions`, com label traduzido “Permissões”/“Permissions”).

## Escopo

### Mapa de rotas canônicas

- Registrar em `apps/web/src/App.tsx` as rotas canônicas em inglês:
  - `/` → Dashboard (mantém);
  - `/timeline` → Timeline (mantém);
  - `/login` → `LoginPage` (substitui `/entrar`);
  - `/settings` → `SettingsPage` (substitui `/configuracoes`);
  - `/files` → `FilesPage` (substitui `/arquivos`);
  - `/modules/:moduleKey` → `ModulePage` (substitui `/modulos/:moduleKey`);
  - `*` → `NotFoundPage` (mantém).
- Criar redirects de compatibilidade para as URLs antigas, preservando `search` e `hash` e usando `replace`: `/entrar` → `/login`, `/configuracoes` → `/settings`, `/arquivos` → `/files`, `/modulos/:moduleKey` → `/modules/:moduleKey` (também `/modulos` se aplicável redirecionar para `/`). As URLs antigas não devem renderizar telas duplicadas nem gerar 404.
- Centralizar os caminhos em um módulo reutilizável (ex.: `apps/web/src/lib/routes.ts`) com constantes/helpers para rotas estáticas e de módulo (incluindo montagem de `?record=` quando fizer sentido), evitando strings de rota espalhadas; preparar espaço/documentação para `/permissions`.

### Atualização de todos os pontos de navegação

- Substituir todas as ocorrências de `/configuracoes`, `/arquivos`, `/modulos`, `/entrar` no front-end (`App.tsx`, `SidebarNav`, `AppHeader`, `ProtectedRoute`, `RecordDetailsModal`, `ModuleWorkspace`, `FilesPage`, `DashboardPage`, `ModulePage`, `NotFoundPage`, hooks/helpers e comentários/documentação de UI) pelas rotas canônicas/constantes.
- Atualizar `useDocumentTitle`, estados de redirect (`ProtectedRoute` deve redirecionar para `/login` mantendo `state.from` com `pathname + search + hash`) e o retorno pós-logout (`navigate("/login", { replace: true })`).
- Ajustar textos/i18n apenas quando necessário para refletir links; os labels visíveis (“Configurações”, “Arquivos”, “Módulos”) continuam traduzidos em `pt-BR`/`en` — apenas a URL é em inglês.
- Adicionar/ajustar teste unitário em `apps/web/tests/` para helpers de rota/redirect aplicáveis (ex.: montagem de rota de módulo com `record`), e garantir que os testes existentes não referenciem rotas antigas.

## Fora de escopo

- Alterar endpoints/rotas da API Laravel (`/api/*`), nomes de parâmetros/envelopes ou `vercel.json` (o rewrite SPA já cobre as novas rotas).
- Renomear chaves de módulo, pastas da Central de Arquivos, labels do catálogo ou conteúdo de dados.
- Traduzir slugs/nomes de arquivos gerados pelo usuário/backend ou alterar o contrato de download do Data Book.
- Implementar a página/menu de Permissões (ficará em WERP-065/066).

## Critérios de aceite

- [ ] As rotas canônicas do app são `/`, `/timeline`, `/login`, `/settings`, `/files`, `/modules/:moduleKey` e `*`; nenhuma rota ativa usa caminho em português.
- [ ] URLs antigas (`/entrar`, `/configuracoes`, `/arquivos`, `/modulos/:moduleKey`) redirecionam com `replace` para as equivalentes em inglês preservando query/hash; links internos, deep links `?record=` e redirects de autenticação continuam funcionando.
- [ ] Nenhuma referência restante às rotas antigas em `apps/web/src` (exceto a definição dos redirects legados e documentação).
- [ ] Rota `/permissions` está reservada/documentada para o ticket de Permissões; convenção “novas rotas sempre em inglês” registrada.
- [ ] Suíte web, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado com o mapa de rotas e redirecionamentos.

## Arquivos/áreas esperadas

- `apps/web/src/App.tsx`.
- `apps/web/src/lib/routes.ts` (novo, se adotado) e testes em `apps/web/tests/`.
- `apps/web/src/components/layout/{SidebarNav,AppHeader}.tsx`.
- `apps/web/src/components/auth/ProtectedRoute.tsx`.
- `apps/web/src/components/modules/{ModuleWorkspace,RecordDetailsModal}.tsx`.
- `apps/web/src/pages/{DashboardPage,FilesPage,LoginPage,ModulePage,NotFoundPage,SettingsPage,TimelinePage}.tsx`.
- `apps/web/src/hooks/`, `apps/web/src/lib/` e `CONTEXT.md` (varredura de referências).
