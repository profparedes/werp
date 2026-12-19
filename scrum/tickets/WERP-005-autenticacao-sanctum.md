# WERP-005 — Autenticação com Laravel Sanctum e endpoints /api/auth

- **Fase:** 1 — Fundação
- **Depende de:** WERP-001, WERP-003, WERP-004
- **Bloqueia:** WERP-006, WERP-007, WERP-010, WERP-011
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 5.1 e 6.1).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com fluxo de auth, endpoints, payloads, rate limit e como testar.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar autenticação por token com **Laravel Sanctum** (login, logout, usuário atual), integrada ao `TenantContext`, com rotas protegidas e testes de feature.

## Escopo

- Instalar/configurar Laravel Sanctum (`composer require laravel/sanctum`, publicar migration) e ajustar `personal_access_tokens` para `tokenable_id` UUID (`uuidMorphs('tokenable')` conforme compatibilidade com `users.id` UUID).
- Adicionar trait `HasApiTokens` ao model `User`.
- Criar endpoints em `routes/api.php`:
  - `POST /api/auth/login`: valida e-mail/senha via Form Request; usa a função `SECURITY DEFINER` de lookup de auth criada em WERP-004 para obter o usuário antes do tenant; valida `Hash::check` e `is_active`; emite token Sanctum (nome do dispositivo/token); retorna `{ data: { token, token_type: "Bearer", user, tenant } }`.
  - `GET /api/auth/me` (auth:sanctum): retorna usuário autenticado + tenant (sem dados sensíveis) dentro do `TenantContext`.
  - `POST /api/auth/logout` (auth:sanctum): revoga o token atual.
- Criar middleware `ResolveTenant` (ou similar) que, após `auth:sanctum`, define `TenantContext` a partir do usuário autenticado e aplica `set_config` na conexão/transação; registrar no grupo de rotas protegidas.
- Retornar `401` para token ausente/inválido/expirado e `403` para usuário inativo; aplicar rate limit no login (ex.: throttle).
- Formatar erros de validação no envelope padrão da API mantendo estrutura por campo para o front.
- Criar testes de feature: login válido/inválido/inativo, me autenticado/sem token, logout revoga token.
- Documentar no `CONTEXT.md` como criar usuário de teste/seed depois (WERP-018) e como testar via curl.

## Fora de escopo

- Registro/cadastro público de tenant/usuário (não previsto no MVP).
- Recuperação de senha.
- Login no front-end (WERP-010).
- Autorização granular por módulo (Policies virão nos CRUDs).

## Critérios de aceite

- [x] `POST /api/auth/login` emite token Bearer para usuário ativo com senha correta e rejeita inválidos/inativos.
- [x] `GET /api/auth/me` retorna usuário + tenant e exige token válido.
- [x] `POST /api/auth/logout` revoga o token atual.
- [x] Rotas protegidas usam `auth:sanctum` + middleware de tenant.
- [x] Rate limit de login ativo.
- [x] Testes de feature e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/routes/api.php`, `apps/api/app/Http/Controllers/Api/Auth/*`, `apps/api/app/Http/Requests/Auth/*`, `apps/api/app/Http/Middleware/ResolveTenant.php`, `apps/api/app/Http/Resources/*`, `apps/api/config/sanctum.php`, `apps/api/database/migrations/*`, `apps/api/tests/Feature/Auth/*`, `CONTEXT.md`.
