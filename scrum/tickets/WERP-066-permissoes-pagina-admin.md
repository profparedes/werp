# WERP-066 — Permissões: página administrativa com perfis e matriz de permissões

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-064 (referência de regras), WERP-065
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) a página `/permissions` e seus hooks/estados; **não** altere backend (o contrato é o de WERP-063/064) nem o enforcement das telas de negócio (WERP-067).
- Consuma os endpoints `GET /api/permissions/users`, `GET /api/permissions/users/{id}` e `PUT /api/permissions/users/{id}` com TanStack Query; respeite `403`/`404`/`422`, loading, retry, estados vazios, acessibilidade e responsividade.
- Todos os textos visíveis/ARIA devem usar i18next em `pt-BR` e `en` com paridade; não deixar strings hardcoded; labels de módulos vêm do catálogo/API localizado com fallback seguro.
- Ao finalizar, **atualize `CONTEXT.md`** com hooks, fluxo da página, regras de normalização da UI, mensagens e como testar; execute suíte web, `npm run build`, `npm run lint` e Prettier nos arquivos alterados.

## Objetivo

Entregar a página **Permissões** em `/permissions` para o admin da empresa visualizar os perfis dos demais usuários da mesma empresa e controlar, por recurso, quais ações cada usuário pode executar: **visualizar**, **criar**, **editar** e **deletar**. A página deve deixar explícito o estado atual, permitir editar em rascunho, salvar/descartar alterações e tratar erros sem perder contexto.

## Escopo

### Hooks e dados (`hooks/usePermissions.ts` + `lib/query-client.ts`)

- Tipar respostas conforme WERP-063 (usuário/perfil + matriz `PermissionMatrix`).
- Criar `usePermissionUsers()` (`GET /api/permissions/users`) e `useUserPermissions(userId)`/mutation `useUpdateUserPermissions()` (`PUT /api/permissions/users/{id}`) com query keys em `queryKeys.permissions.*` e invalidação das queries afetadas após salvar (lista/detalhe; e sessão se o alvo for o próprio admin, embora admin seja somente leitura).
- Tratar erros `ApiError` (`403`, `404`, `422` por campo, rede) com mensagens localizadas (`describePermissionError`/similar), `retry` manual e estados `isPending`/`isFetching` sem duplicar requisições.

### Layout e fluxo da página (`PermissionsPage.tsx`)

- Cabeçalho com badge/indicação de admin, título “Permissões”/“Permissions”, descrição curta e `useDocumentTitle(t("permissions.documentTitle"))`.
- **Lista de usuários da mesma empresa:** carregar via API; exibir nome (iniciais/avatar), e-mail, papel (`role`) e status ativo/inativo com badges; busca local (nome/e-mail) se útil; estados loading skeleton, erro com retry, vazio; seleção de um usuário (primeiro não-admin ou seleção explícita) com destaque acessível (`aria-current`/botão) e layout responsivo (lista + detalhe em telas grandes; empilhado/seleção em mobile).
- **Perfil selecionado:** mostrar dados disponíveis (`name`, `email`, `role`, `is_active`, datas quando fizer sentido), sem senha; para alvos `admin`, controles de permissão desabilitados/somente leitura com aviso de que admin tem acesso total e não pode ser restringido (e não precisa de rascunho).
- **Matriz de permissões:** uma linha por recurso (12 módulos do catálogo, na ordem oficial, com ícone/label vindos do catálogo + recurso **Arquivos**/`files` traduzido) e colunas **Visualizar / Criar / Editar / Deletar** (“View / Create / Edit / Delete” em inglês) com controles acessíveis (Switch/Checkbox com `aria-label`/label associado, foco visível, `disabled` durante salvamento).
  - Regras de UI: sem `Visualizar`, as ações de escrita ficam desmarcadas e desabilitadas; marcar qualquer ação de escrita (se `Visualizar` estiver permitido) liga automaticamente `Visualizar` se necessário (consistente com a normalização do backend); desmarcar `Visualizar` limpa `Criar/Editar/Deletar`.
  - Estado de rascunho por usuário selecionado: alterações habilitam **Salvar** e **Descartar**; trocar de usuário com alterações não salvas deve descartar com confirmação/clara ou preservar rascunho por usuário (escolher e documentar comportamento seguro); indicar “Alterações não salvas”.
- **Salvar:** desabilitado quando sem alterações ou `isPending`; envia a matriz completa de todos os recursos no formato de WERP-063; loading com spinner/`Salvando...`; feedback de sucesso e de erro (sem fechar/perder rascunho em erro); após sucesso sincronizar o rascunho com a resposta do servidor e invalidar caches. **Descartar** restaura a matriz do servidor e limpa erro; bloquear alterações enquanto salva.
- Não permitir edição de alvos admin; se o backend retornar `403`/`404`/`422`, exibir alerta localizado e manter estado consistente.
- Garantir que apenas admin acesse a página pelo `AdminRoute` (WERP-065) e que a API também rejeite não-admin (`403`).

### i18n, acessibilidade e testes

- Adicionar todas as chaves necessárias em `apps/web/src/i18n/locales/{pt-BR,en}.ts` (namespace `permissions` + labels de ações/recurso `files`, mensagens de erro/sucesso, avisos de admin, estados vazios/loading) com paridade de chaves; revisar `i18n.test.ts`.
- Criar testes unitários para helpers de matriz/rascunho/normalização da UI (ex.: `apps/web/tests/permissions-page.test.ts` ou ampliar `permissions.test.ts`): marcar escrita liga view, desmarcar view limpa escritas, detecção de dirty, montagem do payload completo, formatação de erros.
- Validar manualmente com API + seed: admin vê outros usuários do tenant, abre perfil, altera permissões (ex.: deixa um usuário só com `view` em RQS), salva, recarrega e confirma persistência; tentar editar admin; erros de validação/rede; idiomas pt-BR/en; mobile e teclado.

## Fora de escopo

- Alterar backend/endpoints/schema ou regras de enforcement no servidor (WERP-062–064).
- Ocultar/desabilitar ações nas demais telas conforme a matriz (WERP-067).
- CRUD de usuários, criação/convite, reset de senha, alteração de `role`/`is_active`, exclusão de conta.
- Permissões por registro/coluna ou edição da matriz de contas admin.

## Critérios de aceite

- [ ] `/permissions` lista os usuários da mesma empresa com perfil/status, permite selecionar um usuário não-admin e exibe sua matriz completa de permissões por recurso (12 módulos + Arquivos) com ações Visualizar/Criar/Editar/Deletar.
- [ ] Controles seguem a regra `view` × escrita (marcar escrita liga Visualizar; desmarcar Visualizar limpa escritas) e contas admin ficam somente leitura com aviso claro.
- [ ] Alterações ficam em rascunho com Salvar/Descartar, loading, dirty state, feedback de sucesso/erro e invalidação de cache após salvar; erros `403`/`404`/`422`/rede são exibidos de forma localizada sem perder o rascunho.
- [ ] Todos os textos/ARIA estão em `pt-BR` e `en` com paridade; layout responsivo e navegação por teclado funcionam.
- [ ] Testes unitários de helpers, suíte web, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado com hooks, fluxo e como testar.

## Arquivos/áreas esperadas

- `apps/web/src/pages/PermissionsPage.tsx`.
- `apps/web/src/hooks/usePermissions.ts` e `apps/web/src/lib/permissions.ts` (helpers/descritores adicionais).
- `apps/web/src/lib/query-client.ts` (query keys `permissions`).
- `apps/web/src/i18n/locales/{pt-BR,en}.ts`.
- `apps/web/tests/permissions*.test.ts` e `apps/web/tests/i18n.test.ts`.
- `CONTEXT.md`.
