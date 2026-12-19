# WERP-034 — Alertas de vencimento (endpoint protegido + comando Artisan + cron GitHub Actions)

- **Fase:** 4 — Rastreabilidade, alertas e entrega
- **Depende de:** WERP-004, WERP-018, WERP-019, WERP-023, WERP-026
- **Bloqueia:** WERP-037
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 6.4 e 7, Fase 4).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoint, comando Artisan, autenticação do cron, workflow, janela de alerta e limitações (ex.: sem envio de e-mail).
- Execute `php artisan test`, Pint e registre o resultado.

## Objetivo

Automatizar a verificação diária de vencimentos (RQS de soldadores, certificados de inspetores e calibração de equipamentos) por meio de endpoint protegido Laravel chamado por GitHub Actions (e comando Artisan reutilizável), registrando execução/auditoria e alimentando o Dashboard.

## Escopo

- Criar variável de ambiente `CRON_SECRET` em `.env.example`/config e middleware/validação para proteger o endpoint.
- Criar serviço Laravel `ExpirationAlertService` (ou similar) que, por tenant (usando `TenantContext`/iteração explícita segura), identifica:
  - RQS vencidas e vencendo em janela configurável (ex.: 30 dias).
  - Certificados/validades de inspetores vencidos/próximos.
  - Equipamentos com calibração vencida/próxima.
- Criar endpoint `POST /api/jobs/expiration-alerts` protegido por segredo em header (`x-cron-secret`/Bearer), que executa o serviço, registra resultado em `audit_log` (entity_type `job`, action `job` ou equivalente) e retorna resumo JSON `{ checkedAt, tenantsProcessed, alerts: [...] }`.
- Criar comando Artisan `php artisan werp:expiration-alerts` reutilizando o mesmo serviço (para execução local/teste/manual); opcionalmente registrar no Scheduler do Laravel, documentando.
- Garantir idempotência suficiente para execução diária (ex.: registrar execução/evitar duplicar lixo; documentar estratégia).
- Criar workflow `.github/workflows/daily-alerts.yml` com `schedule` diário (cron) + `workflow_dispatch`, chamando a URL da API em produção com o segredo via GitHub Secrets.
- Integrar os alertas gerados (ou consulta direta) ao Dashboard se ainda não estiverem refletidos; evitar duplicação de lógica com WERP-026.
- Criar testes de feature do endpoint/comando (segredo inválido, contagem de vencidos/próximos, isolamento por tenant, registro de auditoria).
- Documentar como configurar secrets no GitHub e testar localmente com `curl`/artisan.

## Fora de escopo

- Envio de e-mails/WhatsApp (pode ser evolução futura).
- Novos canais de notificação.
- Mudanças de UI além do necessário no Dashboard.

## Critérios de aceite

- [ ] Endpoint rejeita chamadas sem segredo válido (`401`/`403`).
- [ ] Serviço/comando identifica corretamente vencidos e próximos do vencimento de RQS, inspetores e equipamentos.
- [ ] Execução fica registrada (auditoria/log) e retorna resumo.
- [ ] Workflow GitHub Actions criado com schedule + dispatch e documentado.
- [ ] Testes e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Services/ExpirationAlertService.php` (ou similar), `apps/api/app/Http/Controllers/Api/JobController.php`, `apps/api/app/Console/Commands/ExpirationAlertsCommand.php`, `apps/api/app/Http/Middleware/*` (se necessário), `apps/api/routes/api.php`, `apps/api/.env.example`, `apps/api/tests/**`, `.github/workflows/daily-alerts.yml`, `apps/web/src/pages/DashboardPage.tsx` (se ajuste necessário), `CONTEXT.md`.
