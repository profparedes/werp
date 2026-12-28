# WERP-047 — Deploy da API no Render, secrets do GitHub e reativação do cron de alertas

- **Fase:** 8 — Operacional (Pós-MVP)
- **Depende de:** WERP-034, WERP-036
- **Bloqueia:** — (execução diária dos alertas de vencimento em produção)
- **Prioridade:** Média
- **Status:** **Adiado temporariamente** — workflow `Daily expiration alerts` desativado manualmente no GitHub em 2026-12-27 (`state: disabled_manually`); retomar quando o deploy da API no Render for feito.

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 3 e 7).
- Este ticket é operacional: **não altere código da aplicação** salvo se o deploy revelar um problema real (nesse caso, documente e trate no escopo mínimo).
- **Nunca commite, cole no ticket ou exponha segredos** (`.env`, `CRON_SECRET`, senhas do Supabase, `APP_KEY`). Reaproveite os valores do `apps/api/.env` local apenas no painel do Render.
- **Não reative o workflow antes de configurar os dois GitHub Secrets** — reativar antes faz os erros diários voltarem.
- Ao finalizar, atualize `CONTEXT.md` (deploy realizado, URL pública, secrets configurados sem valores, workflow reativado), marque os critérios de aceite neste ticket e registre as validações.

## Contexto

- Em 2026-12-27 o run #4 do workflow `.github/workflows/daily-alerts.yml` falhou em 2s com:
  `Secret WERP_API_URL não configurado (ex.: https://werp-api.onrender.com/api).`
- O repositório `profparedes/werp` tem **0 repository secrets** configurados.
- Ainda **não há API publicada no Render nem front-end na Vercel/Cloudflare Pages**.
- O workflow `Daily expiration alerts` (id `466244278`, `.github/workflows/daily-alerts.yml`) foi **desativado manualmente** via API do GitHub para parar as falhas diárias; o CI (`.github/workflows/ci.yml`) continua ativo.
- O `apps/api/.env` local já aponta para o PostgreSQL real do Supabase (runtime `werp_app` + credencial de migrations `DB_MIGRATION_*`); o projeto Supabase já tem as migrations `000001`–`000030` aplicadas. Os valores reais devem ser copiados para o Render, nunca para o repositório.
- O workflow de alertas chama `POST ${WERP_API_URL}/jobs/expiration-alerts` com o header `x-cron-secret: ${CRON_SECRET}`; portanto a API precisa estar pública no Render **e** os dois secrets precisam existir no GitHub com valores coerentes com o Render. O front-end na Vercel **não é necessário** para este workflow (só para a interface web).

## Objetivo

Publicar a API Laravel no Render (free tier), configurar os GitHub Secrets `WERP_API_URL` e `CRON_SECRET`, validar o endpoint `/api/jobs/expiration-alerts` e reativar o workflow diário de alertas de vencimento.

## Passo a passo

### 1. Pré-requisitos

- Conta no [Render](https://dashboard.render.com) conectada ao GitHub (`profparedes/werp`). Pode ser necessário autorizar o repositório no Render.
- Confirmar que o projeto Supabase está ativo e que as credenciais de runtime/migrations estão disponíveis no `apps/api/.env` local (`DB_*`, `DB_MIGRATION_*`) — **não imprimir os valores em logs/commits/tickets**.
- Gerar o segredo compartilhado do cron e guardá-lo em local seguro:
  ```bash
  openssl rand -hex 32
  ```
  O mesmo valor vai para o Render (`CRON_SECRET`) e para o GitHub Secret (`CRON_SECRET`).
- Opcional: DSN do Sentry (`SENTRY_LARAVEL_DSN`) se já houver projeto criado.

### 2. Deploy da API no Render

**Opção A — Blueprint (`render.yaml` na raiz do repo):**

1. Render Dashboard → **New → Blueprint** → selecionar `profparedes/werp`.
2. O Render lê o `render.yaml` e cria o serviço `werp-api` (plano free, região oregon, runtime Docker, `rootDir: apps/api`, `dockerfilePath: ./Dockerfile`, health check `/api/health`).
3. Preencher as variáveis marcadas com `sync: false` no painel (veja a tabela abaixo) e aplicar.

**Opção B — Serviço manual:**

1. Render Dashboard → **New → Web Service** → selecionar `profparedes/werp`.
2. Configurar: **Root Directory** `apps/api`, **Runtime** Docker, **Dockerfile Path** `./Dockerfile`, **Instance Type** Free, **Health Check Path** `/api/health`.
3. Cadastrar as variáveis de ambiente da tabela abaixo e fazer o deploy.

**Variáveis de ambiente mínimas (conforme `render.yaml`):**

| Variável | Valor observado |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | gerar no Render (`generateValue`) ou `php artisan key:generate --show` |
| `APP_URL` | `https://<servico>.onrender.com` (URL gerada pelo Render) |
| `FRONTEND_URL` | domínio do front quando existir (ex.: `https://<app>.vercel.app`); pode ficar com placeholder até o deploy do front |
| `LOG_CHANNEL` / `LOG_LEVEL` | `json` / `info` |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | host do Supabase (Session Pooler 5432 ou conexão direta; **não** usar Transaction Pooler 6543) — copiar do `apps/api/.env` |
| `DB_PORT` | `5432` |
| `DB_DATABASE` | `postgres` |
| `DB_USERNAME` | usuário de runtime (`werp_app` ou `werp_app.<project-ref>` no pooler) — copiar do `.env` |
| `DB_PASSWORD` | senha da role de runtime — copiar do `.env` |
| `DB_SSLMODE` / `DB_SEARCH_PATH` / `DB_TIMEZONE` | `require` / `public` / `UTC` |
| `DB_MIGRATION_*` | credenciais da role proprietária para migrations — copiar do `.env` (só necessárias se for rodar migrations no Render) |
| `FILE_STORAGE_DISK` | `supabase` (ou o valor configurado no `.env`; se o storage ainda não estiver provisionado, o health check/alertas não dependem dele) |
| `SUPABASE_STORAGE_*` | copiar do `.env` se já provisionado; caso contrário, preencher na etapa de Storage |
| `CRON_SECRET` | valor gerado no passo 1 (obrigatório) |
| `EXPIRATION_ALERT_WINDOW_DAYS` | `30` |
| `SENTRY_LARAVEL_DSN` / `SENTRY_ENVIRONMENT` | opcional / `production` |
| `RUN_MIGRATIONS` | `false` (migrations já aplicadas no Supabase; usar `true` apenas pontualmente se precisar migrar) |
| `RUN_OPTIMIZE` | `true` |

- Aguardar o deploy e o health check ficar **Live**. Anotar a URL pública gerada (ex.: `https://werp-api-xxxx.onrender.com`).
- Plano free do Render hiberna por inatividade: a primeira requisição pode levar dezenas de segundos (o workflow tem timeout de 90s e até 2 retries).

### 3. Smoke test da API

Com `$API_URL=https://<servico>.onrender.com` e `$CRON_SECRET` em mãos (sem imprimir o segredo):

```bash
# 1) Health check deve responder 200
curl -i "$API_URL/api/health"

# 2) Sem segredo deve responder 401 UNAUTHENTICATED (middleware fail closed)
curl -i -X POST "$API_URL/api/jobs/expiration-alerts" -H "Accept: application/json"

# 3) Com segredo deve responder 200 com { checkedAt, windowDays, tenantsProcessed, alerts }
curl -i -X POST "$API_URL/api/jobs/expiration-alerts" \
  -H "Accept: application/json" \
  -H "x-cron-secret: $CRON_SECRET"
```

- Confirmar que o JSON retornado tem `checkedAt`, `windowDays`, `tenantsProcessed` e `alerts`.
- Opcional: conferir no Supabase o registro em `audit_log` (`entity_type = job`, `action = job`, `diff.job = expiration_alerts`).

### 4. Configurar os GitHub Secrets

No repositório `profparedes/werp`: **Settings → Secrets and variables → Actions → New repository secret**:

| Secret | Valor |
| --- | --- |
| `WERP_API_URL` | `https://<servico>.onrender.com/api` — **incluir `/api` e não colocar barra final** |
| `CRON_SECRET` | o mesmo valor configurado no Render (`openssl rand -hex 32`) |

- Conferir apenas a existência dos secrets (valores não são legíveis depois de salvos): `gh secret list -R profparedes/werp` ou pela API `GET /repos/profparedes/werp/actions/secrets` (devem aparecer 2).
- Se o `CRON_SECRET` de produção for perdido/rotacionado: gerar novo valor, atualizar no Render (salvar para redeployar) e no GitHub.

### 5. Reativar e validar o workflow

- **Actions → Daily expiration alerts → Enable workflow** (hoje está `disabled_manually`), ou via API:
  ```bash
  PUT /repos/profparedes/werp/actions/workflows/466244278/enable
  ```
- Rodar manualmente: **Actions → Daily expiration alerts → Run workflow** (`workflow_dispatch`).
- Confirmar:
  - run verde;
  - log `Chamando https://<servico>.onrender.com/api/jobs/expiration-alerts` e `Alertas de vencimento executados com sucesso (HTTP 200)`;
  - sem erro de `WERP_API_URL`/`CRON_SECRET` ausente.
- O agendamento passa a rodar diariamente às **11:00 UTC (08:00 America/Sao_Paulo)**. Validar o próximo run agendado (ou ao menos confirmar que o workflow está `active`).

### 6. Documentação

- Atualizar `CONTEXT.md`: decisoes/URLs públicas, secrets configurados (sem valores), status do workflow reativado, eventuais pendências de storage/Vercel.
- Marcar os critérios de aceite deste ticket e registrar as validações executadas.
- Se/quando o front-end for publicado (fora do escopo obrigatório), configurar `VITE_API_URL=https://<servico>.onrender.com/api` na Vercel/Cloudflare Pages e ajustar `FRONTEND_URL` no Render para o domínio do front.

## Fora de escopo

- Deploy do front-end na Vercel/Cloudflare Pages (pode ser feito em seguida; **não é necessário** para este workflow de alertas).
- Domínio customizado, planos pagos, workers/filas/Redis, backups pagos.
- Alterações no endpoint, no middleware `VerifyCronSecret`, no `ExpirationAlertService` ou no comando Artisan (já entregues em WERP-034).
- Nova entrega de migrations/seed em produção ou envio de e-mails/notificações.
- Alterar `.github/workflows/daily-alerts.yml` ou os arquivos de código, salvo correção mínima e documentada se o deploy revelar defeito.

## Critérios de aceite

- [ ] API Laravel publicada no Render free tier, com `/api/health` retornando `200`.
- [ ] Variáveis de produção configuradas no Render, incluindo `CRON_SECRET` (sem segredos no repositório).
- [ ] `POST /api/jobs/expiration-alerts` responde `401` sem segredo e `200` com `x-cron-secret` válido.
- [ ] GitHub Secrets `WERP_API_URL` (com `/api`, sem barra final) e `CRON_SECRET` cadastrados no repositório.
- [ ] Workflow `Daily expiration alerts` reativado (`active`) e execução manual (`workflow_dispatch`) concluída com sucesso (HTTP 200).
- [ ] `CONTEXT.md` atualizado e este ticket com critérios marcados/validações registradas.

## Arquivos/áreas esperadas

- Painel do Render (serviço `werp-api`, variáveis de ambiente) e `render.yaml` apenas se precisar ajustar.
- GitHub: Secrets and variables → Actions; estado do workflow `.github/workflows/daily-alerts.yml`.
- Documentação: `CONTEXT.md`, `scrum/tickets/README.md`, este ticket.

## Observações e riscos

- `https://werp-api.onrender.com` respondeu `404` no teste de 2026-12-27 — ou seja, não era um serviço ativo; a URL real será a gerada pelo Render (ex.: `https://werp-api-xxxx.onrender.com`).
- **Não reativar** o workflow antes dos secrets estarem cadastrados.
- `apps/api/.env` local contém credenciais reais do Supabase: não rodar `migrate:fresh`/seed/smoke destrutivo contra o banco remoto e não commitar o arquivo.
- Cold start do Render free: o workflow tem `--max-time 90`, `--retry 2`, `--retry-delay 5`; se o serviço demorar mais que isso consistentemente, revisar o plano/consumo ou o timeout no workflow.
- Os valores dos secrets do GitHub não podem ser lidos de volta; se `CRON_SECRET` divergir entre Render e GitHub, o endpoint responderá `401`.
