# WERP-045 — API autenticada da Timeline de prazos

- **Fase:** 7 — Pós-MVP: Timeline
- **Depende de:** WERP-044
- **Bloqueia:** WERP-046
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente somente o backend/API e a configuração da Timeline; a página e os componentes visuais ficam para WERP-046.
- Não criar tabelas, migrations, jobs ou persistência: a Timeline é uma leitura agregada e derivada dos registros existentes.
- Garanta autenticação, isolamento por tenant/RLS, exclusão de soft-deleted, respeito aos módulos desativados e acesso de leitura para `viewer`.
- Ao finalizar, **atualize `CONTEXT.md`** com contrato da API, fontes de data, regras de bucket/ordenação/filtros, configuração, decisões e como testar.
- Execute `php artisan test` e `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Expor uma API autenticada e somente leitura que consolide, por data, os prazos relevantes da empresa (vencidos, vencendo hoje e próximos de vencer) para alimentar a página Timeline.

## Escopo

### Fonte dos prazos

- Criar `App\Services\TimelineService` (ou nome equivalente) que consulta, para o tenant atual, os registros **não deletados** dos módulos habilitados para o tenant, usando as seguintes fontes e campos de data:

| Módulo | Campo de data | Título/subtítulo | Observações |
| --- | --- | --- | --- |
| `projects` | `end_date` | `code` / `name` | Somente projetos não concluídos/cancelados (`status` em `planned`, `in_progress`, `on_hold`); ignorar `end_date` nulo. |
| `rqs` | `expiration_date` | `code` / `welder_name` (+ `sinete` se houver) | Ignorar data nula (não ocorre no schema atual). |
| `rqps` | `expiration_date` | `code` / `title` | Ignorar `expiration_date` nulo. |
| `inspectors` | `expiration_date` | `name` / `registration_code` ou certificação | Ignorar data nula (não ocorre no schema atual). |
| `equipments` | `calibration_expiration_date` | `name` / `serial_number` | Ignorar `calibration_expiration_date` nulo. |
| `consumables` | `expiration_date` | `name` / `batch_number` ou `certificate_number` | Ignorar `expiration_date` nulo. |

- Não incluir módulos sem data de vencimento/prazo (`companies`, `operational`, `eps`, `ieis`, `joints`, `inspections`) nem criar datas sintéticas.
- Todos os registros devem ser filtrados explicitamente por `tenant_id` (além do `BelongsToTenant`/RLS) e excluir soft-deleted; o status do registro não deve ser alterado pela Timeline (apenas exposto no item).
- Módulos desativados no tenant (`tenant_module_settings.is_enabled = false`; ausência de linha = habilitado, como em Settings) devem ser ignorados antes de montar os itens e o resumo. Se todos estiverem desativados, retornar resposta válida com listas vazias.

### Buckets, janela e ordenação

- Usar a data de hoje em **UTC** (`Carbon::today()`), seguindo o padrão do Dashboard/alertas.
- Classificar cada prazo em:
  - `overdue`: `date < today` (incluir **todos** os vencidos, independentemente da idade);
  - `today`: `date == today`;
  - `upcoming`: `today < date <= today + window_days` (limite superior inclusivo).
- `window_days` vir de `config/timeline.php` (`env('TIMELINE_WINDOW_DAYS', 90)`), validado como inteiro não negativo (default 90 quando inválido); documentar `TIMELINE_WINDOW_DAYS` em `apps/api/.env.example`. Prazos futuros além da janela não entram na Timeline.
- Calcular `days_remaining` como diferença em dias UTC entre `date` e `today` (negativo para vencidos, `0` para hoje, positivo para próximos).
- Ordenação determinística dos itens:
  1. bucket na ordem `overdue`, `today`, `upcoming`;
  2. dentro de `overdue`, data **decrescente** (vencimento mais recente primeiro) e depois título; dentro de `today`/`upcoming`, data **crescente** e depois título;
  3. desempate final por módulo (ordem oficial do catálogo), título case-insensitive e `id`.
- `summary` e `summary.by_module` devem ser calculados sobre todos os itens elegíveis (módulos habilitados, dentro das regras acima) **antes** dos filtros opcionais; `summary.by_module` deve conter uma entrada com contadores (inclusive zeros) para cada módulo-fonte habilitado.
- Os filtros opcionais da query afetam apenas `items`:
  - `module`: um dos módulos-fonte (`projects`, `rqs`, `rqps`, `inspectors`, `equipments`, `consumables`); valor inválido → `422` com envelope de erro padrão;
  - `bucket`: `overdue`, `today` ou `upcoming`; valor inválido → `422`.
- Itens filtrados devem preservar a ordenação global acima.

### Endpoint e contrato

- Registrar rota autenticada `GET /api/timeline` no grupo com `EstablishTenantContext`, `auth:sanctum` e `ResolveTenant`, usando `TimelineController` invocável (ou controller com método `index`) e `TimelineRequest` para validação dos filtros.
- Resposta `200` no envelope `{ "data": ... }`:

```json
{
  "data": {
    "generated_at": "2026-12-25T12:00:00+00:00",
    "today": "2026-12-25",
    "window_days": 90,
    "filters": { "module": null, "bucket": null },
    "summary": {
      "overdue": 2,
      "today": 1,
      "upcoming": 3,
      "total": 6,
      "by_module": {
        "projects": { "overdue": 0, "today": 0, "upcoming": 1, "total": 1 },
        "rqs": { "overdue": 1, "today": 1, "upcoming": 1, "total": 3 }
      }
    },
    "items": [
      {
        "id": "uuid-do-registro",
        "module_key": "rqs",
        "module_label": "RQS",
        "title": "RQS-2026-001",
        "subtitle": "João da Silva (SIN-001)",
        "date": "2026-12-20",
        "date_field": "expiration_date",
        "date_label": "Data de validade",
        "days_remaining": -5,
        "bucket": "overdue",
        "status": "active"
      }
    ]
  }
}
```

- `module_label` e `date_label` devem vir de labels amigáveis em pt-BR (preferencialmente derivados do catálogo/definições do módulo, sem duplicar strings desnecessariamente); `status` é o valor bruto do enum/campo (pode ser `null` quando o registro não tiver status).
- Não é necessário expor todos os campos do registro na Timeline; o front abrirá o modal de detalhes usando `module_key` + `id`.
- Acesso permitido a qualquer usuário autenticado, inclusive `viewer`; a rota é somente leitura e não grava auditoria nem dados.
- Adicionar `TimelineApiTest` (feature) cobrindo: `401` sem autenticação; `200` para `viewer`; isolamento entre tenants; cada uma das seis fontes e seus campos de data; exclusão de datas nulas e soft-deleted; exclusão de projetos `completed`/`cancelled`; limites de bucket (`ontem`, `hoje`, `hoje + window`, `hoje + window + 1`, vencido antigo); `days_remaining`; ordenação; filtros `module`/`bucket` e `422` para inválidos; `summary`/`by_module` antes dos filtros e com zeros; módulo desativado excluído; configuração `window_days`; formato do envelope e labels.

## Fora de escopo

- Página, rota ou componentes do front-end (WERP-046).
- Novas migrations, tabelas, colunas, models, jobs agendados ou persistência de itens da Timeline.
- Alterar o endpoint/contrato do Dashboard ou dos alertas de vencimento.
- Adicionar campos de data a módulos que não os possuem.
- Notificações, exportação ou filtros de intervalo de datas além de `module`/`bucket`.

## Critérios de aceite

- [ ] `GET /api/timeline` exige autenticação, funciona para `viewer` e isola dados por tenant/RLS, ignorando soft-deleted e módulos desativados.
- [ ] As seis fontes de prazo são consolidadas com data/label/status corretos; projetos concluídos/cancelados e registros sem data são excluídos.
- [ ] Buckets `overdue`/`today`/`upcoming`, janela configurável, `days_remaining`, ordenação e filtros `module`/`bucket` (com `422` em inválidos) seguem o contrato e os testes.
- [ ] `summary`/`by_module` refletem todos os itens elegíveis antes dos filtros e incluem módulos habilitados com zeros; resposta segue o envelope padrão.
- [ ] `php artisan test` e `./vendor/bin/pint --test` passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/config/timeline.php`, `apps/api/.env.example` (`TIMELINE_WINDOW_DAYS`).
- `apps/api/app/Services/TimelineService.php`, `apps/api/app/Http/Controllers/Api/TimelineController.php`, `apps/api/app/Http/Requests/TimelineRequest.php` (ou equivalente).
- `apps/api/routes/api.php`.
- `apps/api/tests/Feature/TimelineApiTest.php` (e ajustes de suporte apenas se necessário).
- `CONTEXT.md`.
