# WERP-055 — Backend/API: localização pt-BR/en por `Accept-Language` (catálogo, validação e mensagens)

- **Fase:** 10 — Pós-MVP: Internacionalização (i18n)
- **Depende de:** WERP-054
- **Bloqueia:** WERP-056 (as telas de módulos exibem labels/opções do catálogo e erros da API)
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 3 e 7).
- Implemente a localização somente para **`pt_BR`** e **`en`**; preserve os identificadores internos (`module_key`, colunas, valores de opções/enums, códigos de erro) sempre em inglês/chaves estáveis — traduzir apenas labels, descrições e mensagens humanas.
- Mantenha o locale padrão atual (`pt_BR`) quando não houver cabeçalho `Accept-Language` reconhecido, para não quebrar clientes/testes existentes; o front-end (WERP-054/056) enviará explicitamente `Accept-Language: pt-BR` ou `en`.
- Preserve o envelope de erros (`{ error: { code, message, details? } }`), status HTTP, auditoria, RLS/tenant, permissões e regras de negócio; traduzir mensagens não pode alterar códigos/chaves de validação.
- Ao finalizar, **atualize `CONTEXT.md`** com middleware, arquivos de idioma, catálogo localizado, regra do cabeçalho e como testar; marque os critérios de aceite.
- Execute `php artisan test`, `./vendor/bin/pint --test`, `npm run build`, `npm run lint` e Prettier (se alterar front) e registre o resultado.

## Objetivo

Permitir que a API Laravel responda em português (`pt_BR`) ou inglês (`en`) conforme o locale escolhido no front-end, localizando o catálogo oficial de módulos/colunas/opções e as mensagens de erro/validação exibidas ao usuário.

## Escopo

### Front-end: envio do idioma

- Em `apps/web/src/lib/api.ts`, enviar em todas as requisições o cabeçalho `Accept-Language` com o locale ativo do i18next (`pt-BR` ou `en`) — sem sobrescrever um `Accept-Language` explicitamente passado nas opções da requisição —, usando o helper criado em WERP-054 (incluindo durante login/logout e refresh de sessão).
- Não alterar payloads/rotas/contratos existentes; apenas o header.

### Backend: negociação de locale

- Criar middleware (ex.: `apps/api/app/Http/Middleware/SetLocale.php`) registrado nas rotas `api/*` (ou grupo/global apropriado em `bootstrap/app.php`), executado antes de validação/controllers:
  - ler `Accept-Language` (suportar valores simples e listas com qualidade, ex.: `en`, `en-US`, `pt-BR`, `pt-BR,pt;q=0.9,en;q=0.8`);
  - resolver `en` quando a preferência principal/tag começar com `en`; resolver `pt_BR` quando começar com `pt` (`pt`, `pt-BR`, `pt_BR`); valores ausentes/desconhecidos → manter o locale padrão `pt_BR` (`config('app.locale')`);
  - chamar `App::setLocale($locale)` (idealmente isolado por request; garantir que não vaze locale entre requests em Octane/testes);
  - não aplicar a rotas públicas de health/job do cron se não fizer sentido (manter comportamento atual).
- Adicionar arquivos de idioma em `apps/api/lang/en/` (e manter/atualizar `lang/pt_BR/`) para:
  - mensagens padrão do Laravel usadas pela API: `validation.php`, `auth.php`, `pagination.php`, `passwords.php` (traduzir as chaves existentes em pt_BR para en, preservando as chaves/regras de validação);
  - mensagens customizadas da aplicação expostas ao front (ex.: `messages.php`/`errors.php` ou estrutura equivalente).
- Substituir no backend as mensagens humanas fixas em pt-BR exibidas pela API por chaves de tradução (`__('...')`), mantendo os textos em pt_BR equivalentes aos atuais para não quebrar testes/UX existentes:
  - `ApiErrorRenderer` (400/401/403/404/405/409/422/429/500 etc.), `ResolveTenant`, `VerifyCronSecret` (se aplicável);
  - Form Requests e validações com `withMessages`/`messages()` (ex.: Settings, Files, Folders, Files links, Auth, CRUDs);
  - Policies/Controllers/Services que lançam `ApiError`/`ValidationException`/`ConflictException` com mensagens de negócio (ex.: dependentes `409`, cota de armazenamento, vínculos, uploads, RQS/Juntas/Operacional, Data Book, etc.);
  - mensagens de sucesso/erro retornadas em `message`/`details` para o usuário.
- Manter exceções internas de programação/logs/schema/seeders como estão (não precisam de tradução).
- Cuidar para que a localização não quebre asserts de testes existentes (default sem header continua `pt_BR`); ajustar testes apenas onde a estrutura de mensagens mudar e adicionar testes cobrindo en/pt.

### Catálogo localizado

- Tornar `App\Support\Catalog\ModuleCatalog` sensível ao locale atual sem mudar as chaves/valores de contrato (`key`, `columns[].key`, `options[].value`, `type`, `reference_module`, `api_endpoint`, `files_folder`, `sortable_columns`, `filterable_columns`):
  - labels/descrições/singular/plural dos 12 módulos (`Empresas`→`Companies`, `Projetos / OS`→`Projects / Work Orders`, `Operacional`→`Operational`, `RQS` manter sigla com descrição en, `Inspetores`→`Inspectors`, `Equipamentos`→`Equipment`, `Consumíveis`→`Consumables`, `RQPS`, `EPS`, `IEIS`, `Juntas / Mapa de Solda`→`Joints / Weld Map`, `Inspeções / END`→`Inspections / NDT` — usar traduções profissionais consistentes);
  - labels das colunas de todos os módulos (incluindo `description`, `status`, `notes`, datas, referências);
  - labels das opções de todos os selects/enums do catálogo (status, tipos, níveis, processos, normas, posições etc.).
- Implementar via arquivos `lang/pt_BR/catalog.php` e `lang/en/catalog.php` (ou estrutura equivalente em arrays) resolvidos em tempo de request (cuidado com cache estático do catálogo que congele o idioma entre requests); os `ModuleKey`/enum values continuam os mesmos. Garantir que validações que dependem do catálogo (ex.: `in:` de opções, colunas ocultáveis, referências) continuem usando chaves/valores e não labels traduzidos.
- Revisar usos do catálogo em `ModuleDefinition::toArray()`/`ModuleColumnDefinition`/`ModuleColumnOption` e endpoints `/api/catalog`, `/api/settings/modules`, Dashboard/Timeline/Data Book (labels derivados do catálogo) para refletirem o idioma do request.
- Testes:
  - `apps/api/tests/Feature/LocalizationTest.php` (ou equivalente) cobrindo: sem header → pt_BR; `Accept-Language: pt-BR` → catálogo e mensagem 422/401/404 em português; `Accept-Language: en`/`en-US` → mesmos endpoints/erros/catálogo em inglês; opções/valores e chaves de coluna inalterados; isolamento de locale entre requests; `Accept-Language: fr` → fallback pt_BR; `pt-BR,en;q=0.9` → pt_BR.
  - Atualizar/estender testes de catálogo/settings/feature que assertem labels fixos, garantindo cobertura dos dois idiomas sem perder as regras existentes.

## Fora de escopo

- Adicionar novos idiomas além de `en` e `pt_BR`.
- Traduzir dados/registros do banco (empresas, projetos, observações do usuário), nomes de usuários ou conteúdo livre.
- Alterar schema, migrations, contratos de campos/valores de enum, regras de permissão/tenant/RLS ou formato de respostas.
- Traduzir logs internos, mensagens de exceções de programação (`LogicException`/`RuntimeException` internas) ou strings de seeders/factories.
- Traduzir layouts/PDF do Data Book além dos labels que já vêm do catálogo (se houver textos fixos no PDF, registrar como pendência no `CONTEXT.md`).
- Alterar as telas do front para traduzir textos estáticos (WERP-056/057).

## Critérios de aceite

- [ ] O cliente HTTP envia `Accept-Language` com o locale ativo em todas as requisições, preservando override explícito; login/logout/refresh continuam funcionando.
- [ ] Middleware resolve `pt`/`pt-BR`→`pt_BR`, `en`/`en-US`→`en`, ausência/desconhecido→`pt_BR`, aplicando o locale por request sem vazar entre requisições; testes de localização passam.
- [ ] Catálogo (`/api/catalog`, `/api/settings/modules` e labels derivados) retorna labels/descrições/opções em pt-BR e en conforme o header, mantendo inalteradas chaves, valores de opções, tipos, referências e allowlists.
- [ ] Mensagens de erro/validação/customizadas da API exibidas ao usuário estão traduzidas nos dois idiomas mantendo códigos de erro/status/envelope; testes existentes (default pt_BR) continuam passando.
- [ ] `php artisan test`, `./vendor/bin/pint --test` e, se houver alteração web, `npm run build`/`npm run lint`/Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/lib/api.ts` (header `Accept-Language`).
- `apps/api/bootstrap/app.php`, `apps/api/app/Http/Middleware/SetLocale.php`.
- `apps/api/lang/en/{validation,auth,pagination,passwords}.php`, `apps/api/lang/en/catalog.php`, `apps/api/lang/en/messages.php` (ou equivalentes) e atualizações em `apps/api/lang/pt_BR/*`.
- `apps/api/app/Exceptions/ApiErrorRenderer.php`, `apps/api/app/Support/Catalog/*`, Form Requests, Controllers/Services/Policies com mensagens humanas.
- `apps/api/tests/Feature/LocalizationTest.php` e testes de catálogo/settings/features ajustados.
- `CONTEXT.md`.
