# WERP-001 — Bootstrap do backend Laravel e padronização da API

- **Fase:** 1 — Fundação
- **Depende de:** Nenhum
- **Bloqueia:** WERP-002, WERP-005, WERP-006, WERP-036
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e das seções relevantes de `architecture.md`.
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com o que foi implementado, decisões, arquivos/endpoints criados, variáveis de ambiente e pendências.
- Execute as validações aplicáveis (`php artisan test`, Pint se configurado) e registre o resultado.

## Objetivo

Substituir o esqueleto Node/Fastify de `apps/api` por uma aplicação **Laravel API-only** (PHP 8.3+), com rotas em `/api`, tratamento JSON de erros, CORS e scripts básicos — preparando a base para banco, autenticação e CRUDs.

## Escopo

- Remover de `apps/api` o esqueleto Node/Fastify (`package.json`, `src/`, `dist/`, `tsconfig.json` etc.) e inicializar um projeto Laravel atual (PHP 8.3+, Composer) dentro de `apps/api`.
- Configurar o Laravel como API-only: rotas em `routes/api.php` com prefixo `/api`, sem front/Blade; `GET /api/health` retornando `{ status: "ok", app: "werp-api", timestamp: ... }`.
- Padronizar respostas de erro JSON para rotas `/api`: `{ error: { code, message, details? } }` (incluindo 404, 405, 422 de validação, 500 sem stack em produção).
- Configurar CORS para a origem do front via variável de ambiente (`FRONTEND_URL` / `config/cors.php`).
- Criar `.env.example` em `apps/api` com `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `FRONTEND_URL`, `LOG_CHANNEL`, `DB_*` (placeholders) e demais variáveis essenciais.
- Configurar locale `pt_BR` para mensagens de validação (ou documentar estratégia) e timezone `UTC`.
- Ajustar a raiz do monorepo: remover `apps/api` do npm workspaces/scripts Node, remover o pacote obsoleto `packages/dynamic-schema` (ou marcar/remover conforme `CONTEXT.md`) e manter `apps/web` + `packages/shared-types`; atualizar scripts do `package.json` raiz para refletirem front/API Laravel.
- Adicionar Laravel Pint e script de teste; criar teste de feature para `GET /api/health`.
- Atualizar `README.md` e `.gitignore` (incluir `apps/api/vendor`, `apps/api/.env`, storage do Laravel etc.).

## Fora de escopo

- Conexão real com Supabase/Postgres (WERP-002).
- Migrations/models, Sanctum, RLS, catálogo e CRUDs.
- Deploy em Docker (WERP-036).

## Critérios de aceite

- [ ] `apps/api` é um app Laravel funcional (artisan/composer) e o esqueleto Node/Fastify foi removido.
- [ ] `GET /api/health` responde `200` no formato acordado.
- [ ] Erros de rotas `/api` retornam JSON padronizado, sem HTML em 404/405/500.
- [ ] CORS configurável por `FRONTEND_URL`.
- [ ] `.env.example` documenta as variáveis usadas.
- [ ] npm workspaces/scripts raiz não incluem mais `apps/api` como pacote Node.
- [ ] Teste de feature do health passa e Pint passa.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/**` (novo app Laravel), `package.json`, `packages/dynamic-schema` (remoção), `.gitignore`, `README.md`, `apps/api/.env.example`, `apps/api/routes/api.php`, `apps/api/bootstrap/app.php`, `CONTEXT.md`.
