# WERP-063 — Permissões: API de perfis/permissões de usuários e permissões da própria sessão

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-062
- **Bloqueia:** WERP-064, WERP-065
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas a API de permissões/lista de usuários e o contrato de permissões da sessão; **não** altere ainda as Policies/controllers de CRUD dos módulos nem o front-end (WERP-064/065+).
- Siga o envelope padrão da API (`{ data: ... }` / `{ error: { code, message, details? } }`), status HTTP existentes (`401`/`403`/`404`/`422`), `TenantContext`, Form Requests, Resources, `AuditService` e localização `pt_BR`/`en` por `Accept-Language` (WERP-055).
- Nenhuma resposta pode expor `password`, `remember_token` ou dados de outro tenant; toda rota é autenticada por Sanctum + `EstablishTenantContext` + `ResolveTenant`.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, payloads, regras de autorização/validação, respostas de login/me e como testar.
- Execute `php artisan test`, `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Disponibilizar ao **admin da empresa** endpoints para listar os perfis dos usuários da mesma empresa, consultar e atualizar a matriz de permissões de cada usuário; e expor as permissões efetivas do próprio usuário autenticado no fluxo de login/`/api/auth/me` para o front-end controlar a UI.

## Escopo

### Endpoints administrativos (somente `admin`)

Criar rotas em `apps/api/routes/api.php` (sob o grupo autenticado existente), preferencialmente com prefixo `/api/permissions`, por exemplo:

- `GET /api/permissions/users` — lista os usuários do tenant atual (incluindo inativos e o próprio admin, ordenados de forma determinística, ex.: nome) com dados de perfil (`id`, `name`, `email`, `role`, `is_active`, `created_at`, `updated_at` e, se adotado, `permissions`/resumo) e flag/indicação de que `admin` é somente leitura. Sem senha.
  - Query opcional de busca (`search`) por nome/e-mail, se simples de suportar; sem paginação obrigatória (volume pequeno por empresa), mas documentar.
- `GET /api/permissions/users/{id}` — retorna o perfil do usuário do tenant + matriz de permissões efetivas completa (todos os recursos e ações). `404` para usuário inexistente/de outro tenant.
- `PUT /api/permissions/users/{id}` — atualiza a matriz completa de permissões do usuário alvo:
  - payload sugerido: `{ "permissions": { "companies": { "view": true, "create": false, "update": false, "delete": false }, ... } }` (ou formato equivalente documentado; recursos obrigatórios ou lista parcial? preferência: exigir todos os recursos do catálogo para evitar ambiguidade e normalizar/validar via `PermissionService::sync`).
  - `403 FORBIDDEN` se o solicitante não for `admin`; `404` se o alvo não existir/for de outro tenant; `403`/`422` (decidir e documentar) se o alvo for uma conta `admin` (não pode ser restringido); `422 VALIDATION_ERROR` para recurso desconhecido, campos ausentes/tipo inválido e combinações inconsistentes (`create/update/delete` sem `view`, conforme decisão de WERP-062); atualizar em transação via `PermissionService::sync`, auditar antes/depois e retornar o perfil + matriz atualizada.
  - Alterações feitas pelo admin passam a valer na próxima requisição do usuário alvo (servidor relê as permissões; sem cache obsoleto).

### Permissões da própria sessão

- Estender as respostas de **`POST /api/auth/login`** e **`GET /api/auth/me`** para incluir a matriz de permissões efetivas do usuário autenticado (ex.: `data.permissions`, com todos os recursos/ações; mesma estrutura usada nos endpoints admin). Ajustar `UserResource`/controllers/Resources conforme necessário sem duplicar dados sensíveis nem incluir permissões de terceiros na sessão.
- Para `role = admin`, a matriz retornada deve ser tudo `true`; para não-admin, refletir `PermissionService::effectiveFor($user)` (incluindo fallback legado quando não houver linhas).
- Garantir que `RefreshSession`/revalidação no front (WERP-065) consiga obter a matriz atualizada via `/api/auth/me`.

### Autorização, validação e localização

- Definir Gate/policy/checagem reutilizável para administração de permissões (ex.: `manage-permissions` = `role === Admin`, ou `UserPolicy::managePermissions`) e usá-la nos endpoints; registrar no `AppServiceProvider` se seguir o padrão de `manage-module-settings`.
- Form Requests dedicados com validação dos recursos/ações, mensagens localizadas em `lang/{pt_BR,en}/messages.php` (ou arquivos de validação existentes) e códigos de erro coerentes com o restante da API.
- Auditoria via `AuditService` registrando criação/atualização de permissões do usuário alvo (sem duplicar se o serviço já auditar; documentar entidade/ação/diff).
- Testes de feature (ex.: `tests/Feature/Permissions/PermissionApiTest.php`): 401 sem token; não-admin recebe 403 em todos os endpoints de gestão; admin lista apenas usuários do próprio tenant (não vaza outro tenant, sem senha); GET detalhe/profile + 404 cross-tenant/inexistente; PUT atualiza matriz, normaliza/valida, audita, retorna atualizado; PUT em conta admin rejeitado; `view=false` zera escritas; validação 422; alteração reflete em `/api/auth/me` do usuário alvo; login/me retornam matriz correta para admin e não-admin; mensagens em pt-BR/en.

## Fora de escopo

- Aplicar a matriz nas Policies/CRUD de módulos, arquivos, Dashboard/Timeline/Data Book (WERP-064).
- Front-end, rota `/permissions`, menu, página ou UI de edição (WERP-065–067).
- CRUD/criação de usuários, convites, reset de senha, alteração de papel/status, exclusão de usuário.
- Endpoints públicos ou alteração de autenticação/Sanctum.

## Critérios de aceite

- [ ] `GET /api/permissions/users`, `GET /api/permissions/users/{id}` e `PUT /api/permissions/users/{id}` existem, são autenticados e acessíveis somente ao admin do tenant, com isolamento por tenant e respostas no envelope padrão.
- [ ] Listagem/detalhe exibem perfis permitidos sem dados sensíveis; atualização persiste a matriz completa, normaliza/valida, audita e retorna o estado atualizado.
- [ ] Contas `admin` são somente leitura (não restringíveis) e o admin nunca perde acesso.
- [ ] `POST /api/auth/login` e `GET /api/auth/me` incluem `data.permissions` efetivas do próprio usuário; mudanças feitas pelo admin aparecem na próxima leitura de `/api/auth/me`.
- [ ] Erros/validações/mensagens localizados em `pt_BR`/`en`, testes de feature e Pint passando; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/routes/api.php` (rotas `/api/permissions/...`).
- `apps/api/app/Http/Controllers/Api/PermissionController.php` (ou `Permissions/UserPermissionController.php`).
- `apps/api/app/Http/Requests/Permissions/*`, `apps/api/app/Http/Resources/{UserResource,PermissionResource}.php` (ou equivalentes).
- `apps/api/app/Http/Controllers/Api/Auth/{LoginController,MeController}.php` e Resources de auth.
- `apps/api/app/Providers/AppServiceProvider.php` (Gate se aplicável) e `lang/{pt_BR,en}/messages.php`.
- `apps/api/tests/Feature/Permissions/PermissionApiTest.php` (e ajustes em `tests/Feature/Auth/AuthTest.php`).
- `CONTEXT.md`.
