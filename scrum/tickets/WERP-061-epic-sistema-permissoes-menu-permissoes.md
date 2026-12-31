# WERP-061 — EPIC: Sistema de permissões por usuário e menu “Permissões”

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-004, WERP-005, WERP-019, WERP-054, WERP-057, WERP-060
- **Bloqueia:** WERP-062, WERP-063, WERP-064, WERP-065, WERP-066, WERP-067
- **Prioridade:** Alta
- **Tipo:** EPIC (dividido nos tickets 062–067)

## Objetivo do EPIC

Criar um sistema de permissões e controle de acesso por usuário dentro da empresa (tenant). O usuário **admin da empresa** poderá visualizar os perfis dos demais usuários da mesma empresa e controlar quais permissões cada usuário pode executar — **visualizar**, **criar**, **editar** e **deletar** — por módulo/recurso. As permissões serão aplicadas de forma autoritativa no backend (Laravel Policies/endpoints) e refletidas na UI (menus, botões, ações, rotas). Um novo item de menu **“Permissões”** (`Permissions`) ficará **acima de Configurações** na sidebar, acessível apenas ao admin da empresa.

## Regras/decisões de arquitetura do EPIC

1. **Admin da empresa:** continua sendo o usuário autenticado com `role = admin` do tenant (já existente no schema). Apenas ele acessa o menu/endpoints de permissões e edita permissões de outros usuários. Contas `admin` têm acesso total implícito ao sistema e **não podem ser restringidas** pela tela de permissões (controles somente leitura/ocultos para alvos `admin`); não há promoção/rebaixamento de admin neste EPIC.
2. **Recursos e ações:** a matriz de permissões cobre os **12 módulos do catálogo** (`companies`, `projects`, `operational`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`) e o recurso **`files`** (Central de Arquivos: pastas, arquivos e vínculos). Ações: `view`, `create`, `update`, `delete`. `create`/`update`/`delete` exigem `view` (o backend normaliza: sem `view`, as demais ficam `false`; ao conceder ação de escrita a UI marca `view`). As configurações de módulos/colunas (`PUT /api/settings/modules/*`) continuam exclusivas de `admin`; o card pessoal de idioma continua disponível a todos.
3. **Compatibilidade e padrão inicial:** a migration/backfill preserva o comportamento atual dos usuários existentes — `viewer` = apenas visualizar todos os recursos; `engineer` e `inspector` = visualizar/criar/editar/deletar em todos os recursos; `admin` = tudo implícito. A partir daí o admin pode ajustar cada usuário (inclusive deixar somente visualização, restringir módulos específicos etc.). O servidor é sempre a autoridade final; a UI apenas oculta/desabilita ações e trata `403`.
4. **Dados derivados:** Dashboard, Timeline, opções de referência e Data Book respeitam a permissão de `view` dos módulos envolvidos; Central de Arquivos e anexos respeitam o recurso `files` combinado com a permissão do módulo do registro.
5. **URL do menu:** `/permissions` (sempre em inglês, conforme WERP-060), com label traduzido `nav.items.permissions` → “Permissões” (`pt-BR`) / “Permissions” (`en`). Posição: seção “Sistema” da sidebar, imediatamente **acima de Configurações**, visível apenas para `admin`.
6. **Segurança/isolamento:** toda operação de permissões é escopada ao tenant atual (`TenantContext`/RLS), valida o papel `admin`, registra auditoria (`audit_log`) nas alterações e nunca expõe senha/remember token. Recursos de outro tenant respondem `404`.
7. **Perfis dos usuários:** a tela/API mostram dados de perfil já existentes (`name`, `email`, `role`, `is_active`, timestamps), sem criar/excluir usuários, convites, reset de senha ou gestão de papel/status neste EPIC.

## Divisão em tickets

| Ticket | Escopo | Depende de |
| --- | --- | --- |
| [WERP-062](./WERP-062-permissoes-schema-dominio.md) | Backend: migration `user_permissions` (RLS/grants), model, `PermissionService`/resolução de permissões efetivas, normalização, backfill e auditoria de domínio. | 061 |
| [WERP-063](./WERP-063-permissoes-api-usuarios.md) | Backend/API: endpoints admin de listar/ver/atualizar permissões de usuários do tenant e expor permissões efetivas do próprio usuário em `/api/auth/login` e `/api/auth/me`; validações i18n e testes. | 062 |
| [WERP-064](./WERP-064-permissoes-enforcement-backend.md) | Backend: aplicar permissões efetivas em todas as Policies/endpoints (CRUD dos 12 módulos, arquivos/pastas/vínculos, Dashboard, Timeline, Data Book, referências) e testes de autorização. | 063 |
| [WERP-065](./WERP-065-permissoes-front-contrato-menu-rota.md) | Front-end: contrato TS/helpers de permissão, sessão (`/auth/me`/login), rota `/permissions` com guarda admin e item de menu “Permissões” acima de Configurações (i18n). | 060, 063 |
| [WERP-066](./WERP-066-permissoes-pagina-admin.md) | Front-end: página `/permissions` com lista de usuários da empresa, perfil selecionado e matriz de permissões (visualizar/criar/editar/deletar) com salvar/descartar, estados e i18n. | 064, 065 |
| [WERP-067](./WERP-067-permissoes-enforcement-front.md) | Front-end: aplicar as permissões em sidebar, Dashboard/Timeline, ações dos módulos (criar/editar/excluir/em lote/anexos), Central de Arquivos, Data Book e referências; estados sem permissão e tratamento de `403`. | 064, 065, 066 |

## Ordem sugerida

Execução **sequencial**: `WERP-062 → WERP-063 → WERP-064 → WERP-065 → WERP-066 → WERP-067`. Cada ticket deve atualizar `CONTEXT.md` com o que foi implementado e validar backend (`php artisan test`, Pint) e/ou front (`npm run build`, `npm run lint`, Prettier e testes web) conforme o escopo. Nenhum ticket antecipa o escopo do seguinte.

## Fora de escopo do EPIC

- CRUD de usuários (criar/desativar/excluir), convites, reset de senha, alteração de `role`, MFA/SSO ou múltiplos admins por tenant.
- Permissões por linha/registro (row-level), por campo/coluna, por pasta individual ou escopo fino dentro de um módulo.
- Novos idiomas ou tradução de dados do usuário.
- Realtime/WebSocket para propagar permissões imediatamente entre sessões (o servidor aplica na próxima requisição; o front atualiza a sessão ao revalidar/`403`/recarregar).

## Critérios de aceite do EPIC

- [ ] Existe um admin da empresa capaz de listar/visualizar os perfis dos demais usuários do mesmo tenant e configurar permissões de visualizar/criar/editar/deletar por módulo/recurso na nova página `/permissions`.
- [ ] O menu “Permissões” aparece acima de Configurações na sidebar e é acessível somente ao admin; não-admin recebe redirect/`403`.
- [ ] Permissões são persistidas por tenant/usuário/recurso, auditadas, normalizadas (`view` exigido para escrita) e aplicadas de forma autoritativa no backend em todos os endpoints relevantes.
- [ ] Usuários existentes mantêm o comportamento atual após o backfill; admin nunca perde acesso; usuários de outro tenant não são listados/editáveis.
- [ ] Front-end oculta/desabilita ações sem permissão, trata `403` de forma amigável e mantém acessibilidade, responsividade e paridade `pt-BR`/`en`.
- [ ] Todos os testes de backend/front, builds, linters e Prettier passam; `CONTEXT.md` documenta schema, endpoints, matriz, UI e como testar.
