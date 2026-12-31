# WERP-065 — Permissões: contrato no front-end, menu “Permissões” acima de Configurações e rota `/permissions`

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-060, WERP-063
- **Bloqueia:** WERP-066
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); **não** altere backend/API/contratos além do já definido em WERP-063, nem crie ainda a tela completa de gestão (WERP-066) ou o enforcement nas telas de negócio (WERP-067).
- Use as rotas canônicas em inglês de WERP-060, i18next com paridade `pt-BR`/`en` e os padrões de `SettingsPage`/sidebar/guardas existentes.
- Ao finalizar, **atualize `CONTEXT.md`** com o contrato TS de permissões, helpers, estado de sessão, rota/menu e como testar; execute a suíte web, `npm run build`, `npm run lint` e Prettier nos arquivos alterados.

## Objetivo

Preparar a fundação de permissões no front-end: tipar e armazenar as permissões efetivas vindas do backend na sessão, criar helpers puros de checagem, adicionar a rota protegida `/permissions` (admin) e exibir o novo item de menu **“Permissões”/“Permissions” imediatamente acima de Configurações** na sidebar, visível apenas para admin.

## Escopo

### Contrato TS e helpers (`lib/permissions.ts`)

- Definir tipos alinhados ao contrato de WERP-063:
  - `PermissionAction = "view" | "create" | "update" | "delete"` (ou equivalente);
  - `PermissionResource = ModuleKey | "files"` (usar `ModuleKey` de `@werp/shared-types` + `"files"`);
  - `PermissionEntry = { view: boolean; create: boolean; update: boolean; delete: boolean }`;
  - `PermissionMatrix = Record<PermissionResource, PermissionEntry>` (matriz completa retornada pela API).
- Criar helpers puros (substituindo/evoluindo `canWriteModule` de forma compatível conforme WERP-067):
  - `emptyPermissionMatrix()`/`allPermissions(matrix)`/`adminPermissionMatrix()` se útil;
  - `can(matrix, resource, action): boolean` com tratamento seguro de `null`/`undefined` (negado por padrão, exceto admin se o helper receber papel);
  - `canViewModule(matrix, moduleKey)`, `canCreateModule`, `canUpdateModule`, `canDeleteModule`, `canWriteResource(matrix, resource)` e `isAdminRole(role)`;
  - documentar que `admin` sempre recebe matriz completa do backend, mas o helper deve degradar com segurança se a matriz ainda não carregou.
- Atualizar usos existentes de `canWriteModule(role)` apenas se necessário para compilação; o enforcement completo das telas fica para WERP-067.

### Sessão (`AuthUser`/`auth-store`)

- Estender os tipos/respostas de `apps/web/src/store/auth-store.ts` para incluir `permissions: PermissionMatrix` (na sessão/usuário) vinda de `POST /api/auth/login` e `GET /api/auth/me` (`data.permissions` do WERP-063).
- Armazenar/definir `permissions` em `initialize`, `signIn` e `refreshSession`; limpar em `signOut`/sessão expirada; garantir que o boot só exponha o shell (ou que a UI espere) com permissões disponíveis; não quebrar usuários cuja resposta venha sem o campo (fallback seguro/vazio ou matriz legada apenas para robustez, documentar).
- Manter `refreshSession` capaz de atualizar as permissões (para WERP-067 revalidar após `403`/mudanças feitas pelo admin).

### Rota `/permissions` e menu lateral

- Registrar em `App.tsx` a rota `/permissions` protegida por `ProtectedRoute` + `AppShell` + `AdminRoute`, renderizando um componente inicial (ex.: `PermissionsPage` com título/placeholder mínimo ou skeleton) que será completado em WERP-066; não-admin deve ser redirecionado para `/` como no `AdminRoute`.
- Adicionar na sidebar (`SidebarNav`) o item **`nav.items.permissions`** com ícone adequado (ex.: `ShieldCheck`/`KeyRound`), link `/permissions`, **imediatamente acima de Configurações** dentro da seção do sistema, visível somente quando `user?.role === "admin"`; respeitar estados expandido/recolhido (`title`/`sr-only`), item ativo e fechamento da gaveta mobile via `onNavigate`.
- Garantir que Configurações continue aparecendo para todos os usuários autenticados e que a ordem na sidebar seja `Central de Arquivos` (se `features.files`), `Permissões` (admin) e `Configurações`.
- Adicionar chaves i18n em `pt-BR` e `en` para `nav.items.permissions` (“Permissões”/“Permissions”), `permissions.documentTitle` e textos mínimos da página; manter paridade e `useDocumentTitle` na página placeholder.

### Testes e validação

- Adicionar testes unitários em `apps/web/tests/permissions.test.ts` cobrindo helpers (matriz completa, negações, `view`/escritas por módulo/`files`, admin, entrada nula/ausente, normalização se houver).
- Ampliar/garantir `i18n.test.ts` com as novas chaves e paridade; verificar que `SettingsPage`/`SidebarNav` não quebraram com o novo campo de sessão.
- Validar manualmente: admin vê “Permissões” acima de “Configurações” e acessa `/permissions`; usuário não-admin não vê o item e é redirecionado ao tentar a URL direta; sidebar recolhida/mobile preserva labels acessíveis; idioma `pt-BR`/`en` exibe os labels corretos.

## Fora de escopo

- UI completa da página de permissões, listagem de usuários, matriz editável e salvar (WERP-066).
- Ocultar/desabilitar ações de negócio, filtrar sidebar por permissão de módulo ou tratar `403` nas telas (WERP-067).
- Alterações de backend, endpoints ou novos campos de usuário.
- Outras rotas administrativas futuras.

## Critérios de aceite

- [ ] Contrato TS `PermissionMatrix`/ações/recursos e helpers puros de checagem existem em `lib/permissions.ts` e são testados.
- [ ] A sessão (login/boot/refresh) carrega, armazena e limpa as permissões efetivas do usuário sem quebrar o fluxo de autenticação existente.
- [ ] `/permissions` existe sob `ProtectedRoute` + `AppShell` + `AdminRoute`; não-admin é redirecionado; página placeholder tem título traduzido.
- [ ] Sidebar exibe “Permissões”/“Permissions” somente para admin, acima de Configurações, com estado ativo, modo recolhido e gaveta mobile funcionando.
- [ ] Chaves `pt-BR`/`en` com paridade e testes web; `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/lib/permissions.ts` e `apps/web/tests/permissions.test.ts`.
- `apps/web/src/store/auth-store.ts` e tipos correlatos.
- `apps/web/src/App.tsx`, `apps/web/src/components/auth/AdminRoute.tsx` (se necessário).
- `apps/web/src/components/layout/SidebarNav.tsx`.
- `apps/web/src/pages/PermissionsPage.tsx` (placeholder inicial, concluído em WERP-066).
- `apps/web/src/i18n/locales/{pt-BR,en}.ts`, `apps/web/tests/i18n.test.ts`.
- `CONTEXT.md`.
