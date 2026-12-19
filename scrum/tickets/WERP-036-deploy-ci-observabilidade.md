# WERP-036 — Deploy, CI/CD e observabilidade (Laravel + Vercel + Render)

- **Fase:** 4 — Rastreabilidade, alertas e entrega
- **Depende de:** WERP-001, WERP-010, WERP-018, WERP-028, WERP-030
- **Bloqueia:** WERP-037
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 3 e 7, Fase 1/4).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com configurações de deploy, secrets necessários, pipelines, URLs (se disponíveis) e como monitorar erros.
- Execute as validações aplicáveis (testes PHP, Pint, build/lint front, build Docker se possível) e registre o resultado.

## Objetivo

Colocar o WERP em produção usando apenas planos gratuitos: API **Laravel** em container Docker no Render free tier, front-end na Vercel (ou Cloudflare Pages), PostgreSQL/Storage no Supabase, CI no GitHub Actions e observabilidade com logs estruturados + Sentry.

## Escopo

- **API Laravel (Render):**
  - Criar `apps/api/Dockerfile` de produção (PHP 8.3+ com extensões necessárias: `pdo_pgsql`, `pgsql`, `zip`, `gd`, `mbstring`, `bcmath` etc.) e configuração de servidor (php-fpm + nginx ou servidor embutido/supervisor) compatível com o plano free do Render, escutando na porta `$PORT`.
  - Configurar health check do Render apontando para `/api/health`.
  - Documentar/automatizar aplicação de migrations em produção usando role proprietária (`DB_MIGRATION_*` ou comando de release seguro, sem rodar migrations com role de runtime se possível).
  - Configurar/descrever variáveis de ambiente de produção: `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `FRONTEND_URL`, `DB_*`, credenciais de storage, `CRON_SECRET`, Sentry DSN.
- **Front-end (Vercel):**
  - Preparar configuração de deploy na Vercel (build command/output `apps/web/dist`, `VITE_API_URL` apontando para `https://<api>/api`, rewrite SPA para `index.html`). Adicionar `vercel.json` se necessário.
- **CI/.github/workflows/ci.yml:**
  - Job PHP: `composer install`, `php artisan test` (com Postgres service container se testes exigirem Postgres/RLS), Pint check.
  - Job web: `npm ci`, `npm run lint`, `npm run build`.
  - Rodar em push/PR.
- **Observabilidade:**
  - Configurar logs do Laravel para stdout/JSON (Monolog) em produção.
  - Integrar `sentry/sentry-laravel` (e opcionalmente `@sentry/react` no front) com ativação condicional via DSN/variável de ambiente, sem quebrar dev local. Documentar filtros de ruído e privacidade básica (não enviar dados sensíveis).
- **Smoke test pós-deploy:** documentar comandos `curl`/checklist para validar `/api/health`, login (`/api/auth/login`), dashboard e rotas protegidas.

## Fora de escopo

- Domínio customizado pago.
- Fila/Redis/Horizon, autoscaling ou backups pagos.
- Amplo monitoramento de infraestrutura.

## Critérios de aceite

- [ ] Dockerfile e configuração de execução da API Laravel no Render documentados e funcionais.
- [ ] Build de produção do front e configuração Vercel documentados.
- [ ] `.github/workflows/ci.yml` valida testes/Pint da API e lint/build do front em push/PR.
- [ ] Variáveis de ambiente de produção listadas e documentadas sem segredos no repositório.
- [ ] Sentry/logs configurados de forma condicional e segura.
- [ ] Checklist de deploy e smoke test no `CONTEXT.md`.
- [ ] Validações locais e Pint/build/lint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/Dockerfile` (e configs de servidor/supervisor), `render.yaml` (se aplicável), `.github/workflows/ci.yml`, `vercel.json` (se necessário), `apps/api/config/logging.php`, `apps/api/config/sentry.php` (se aplicável), `apps/api/composer.json`, `apps/web/package.json`, `apps/web/src/main.tsx` (Sentry opcional), `apps/api/.env.example`, `CONTEXT.md`.
