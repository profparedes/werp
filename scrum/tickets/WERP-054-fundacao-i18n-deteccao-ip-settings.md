# WERP-054 — Fundação i18n no front-end: i18next, detecção por IP, persistência por usuário e seletor em Configurações

- **Fase:** 10 — Pós-MVP: Internacionalização (i18n)
- **Depende de:** WERP-049, WERP-050, WERP-051, WERP-052, WERP-053
- **Bloqueia:** WERP-055, WERP-056, WERP-057
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend, endpoints, migrations ou `packages/shared-types` (a localização da API/catálogo fica em WERP-055).
- Idiomas suportados **somente**: `pt-BR` (Português) e `en` (English). Não adicionar outros idiomas, seletor de idioma por tenant ou tradução automática de conteúdo livre do banco.
- Não usar `navigator.language`/`Accept-Language` do navegador para a decisão automática por país: a regra é **país do IP = BR → `pt-BR`; qualquer outro país/falha → `en`**.
- Preserve todo o comportamento existente de autenticação, rotas, permissões, Configurações de módulos (restritas a admin) e layout responsivo/acessível.
- Ao finalizar, **atualize `CONTEXT.md`** com bibliotecas, estrutura dos recursos, fluxo de resolução de idioma (preferência do usuário x IP), chave do `localStorage`, fallback, mudanças de rota/sidebar e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Criar a infraestrutura de internacionalização do front-end com **i18next/react-i18next**, detectar automaticamente o idioma pelo país do IP (somente Brasil em português; todos os demais em inglês), permitir alterar o idioma em Configurações gravando a preferência no `localStorage` junto com o ID do usuário autenticado, e traduzir o shell/login/Configurações como base para os tickets seguintes.

## Escopo

### Dependências e estrutura i18n

- Adicionar `i18next` e `react-i18next` em `apps/web/package.json`/`package-lock.json` (sem `i18next-browser-languagedetector`, pois a detecção é customizada por IP/preferência).
- Criar `apps/web/src/i18n/` com:
  - configuração do i18next (`initReactI18next`, `initImmediate: false` ou inicialização aguardada antes de renderizar o app, `fallbackLng: "pt-BR"`, `supportedLngs: ["pt-BR", "en"]`, `interpolation.escapeValue = false`);
  - recursos de tradução em pt-BR e en (ex.: `locales/pt-BR.json` e `locales/en.json` ou módulos TS equivalentes), organizados por namespaces/seções (`common`, `auth`, `nav`, `header`, `settings`, `errors`…), com as mesmas chaves nos dois idiomas;
  - helpers de idioma: `SupportedLocale` (`"pt-BR" | "en"`), `isSupportedLocale`, `normalizeLocale`, `localeFromCountry(countryCode)` (`BR` → `"pt-BR"`; qualquer outro valor/ausente/erro → `"en"`), `getIntlLocale(locale)` (`pt-BR` → `pt-BR`, `en` → `en-US` ou `en`), `document.documentElement.lang` sincronizado com o idioma ativo, e `formatModuleDate`/números/bytes/data-hora usando o locale ativo (atualizar os formatters hoje fixos em `"pt-BR"` em `lib/module-format.ts`, `lib/files.ts`, `pages/DashboardPage.tsx`, `pages/TimelinePage.tsx` para respeitar o idioma).
  - testes unitários em `apps/web/tests/i18n.test.ts` cobrindo `localeFromCountry` (`BR`/`br`/`US`/`AR`/`PT`/vazio/`null`), validação/normalização de locale, `getIntlLocale`, fallback e paridade de chaves entre os dois arquivos de recurso (as chaves devem ser idênticas; textos podem variar).

### Resolução do idioma (IP + preferência do usuário)

- Chave de persistência no `localStorage`: **`werp.locale.<userId>`** com valor `"pt-BR"` ou `"en"`, onde `<userId>` é o `user.id` do usuário autenticado (`AuthUser.id`). Cada usuário tem sua própria chave; nunca gravar/ler preferência de outro usuário ou sem usuário logado. (O ID do usuário fica embutido na chave; documentar a decisão no `CONTEXT.md`.)
- Fluxo ao abrir o app:
  1. Enquanto o usuário autenticado ainda não é conhecido (`initialize()`/`/auth/me` em andamento), resolver o idioma automático por IP.
  2. Com usuário autenticado: se existir `localStorage["werp.locale.<userId>"]` válido, usar essa preferência **sem** depender do IP; caso contrário, usar o idioma detectado por IP.
  3. Sem usuário autenticado (ex.: tela de login): usar o idioma detectado por IP.
- Detecção por IP:
  - criar serviço/helper em `apps/web/src/lib/geo-locale.ts` (ou equivalente) que consulta um provedor público sem chave via HTTPS com timeout curto (ex.: `~1.5–2s`, `AbortController`), usando endpoint padrão configurável por `VITE_GEO_COUNTRY_URL` (ex.: `https://ipwho.is/`, extraindo `country_code`; documentar a variável em `.env.example`/`vite-env.d.ts` se criar a variável);
  - mapear somente `BR` para `pt-BR`; qualquer outro código de país, resposta inválida, erro de rede, timeout ou ausência do provedor → `en`;
  - não bloquear a renderização além do timeout: aguardar a resolução inicial junto do boot (ex.: tela de loading existente) ou aplicar ao resolver, evitando flash prolongado; cachear o resultado da detecção por IP na sessão/memória (ex.: `sessionStorage` com TTL ou promessa única no módulo) para não repetir a chamada a cada navegação/montagem; nunca usar o resultado de IP como preferência salva do usuário;
  - em ambiente de testes, garantir que a função seja injetável/mockável e que a ausência de `fetch`/resposta não quebre o app.
- Troca/login/logout:
  - ao fazer login, aplicar a preferência do novo usuário ou, se não houver, o idioma automático por IP;
  - ao trocar de usuário (logout → login de outro), não reaproveitar a preferência do usuário anterior;
  - ao fazer logout, voltar a aplicar o idioma automático por IP (não deixar a escolha pessoal do usuário anterior visível na tela de login em computador compartilhado);
  - a troca manual (`changeLanguage`) deve refletir imediatamente na UI sem recarregar a página e atualizar `<html lang>`.

### Seletor de idioma em Configurações

- Adicionar um card/seção **“Idioma” / “Language”** na página `/configuracoes` (`apps/web/src/pages/SettingsPage.tsx`) com as opções “Português (Brasil)” (`pt-BR`) e “English” (`en`), acessível (grupo de rádio/select com label, descrição de que a escolha vale para aquele usuário e é salva no navegador; indicar que sem escolha manual o idioma é detectado automaticamente pelo país de acesso).
- A opção selecionada deve ser gravada em `localStorage["werp.locale.<user.id>"]` e aplicada imediatamente via i18next (título da página, textos do shell e da própria página mudam na hora). Não é necessário salvar no backend nem criar coluna no banco.
- Como a preferência é **por usuário autenticado**, permitir que qualquer perfil autenticado acesse `/configuracoes` para trocar o idioma, mantendo a configuração de módulos/colunas restrita a `admin`:
  - remover a restrição `AdminRoute` da rota `/configuracoes` em `App.tsx` (mantendo-a dentro de `ProtectedRoute` + `AppShell`);
  - na `SettingsPage`, renderizar o card de idioma para todos os usuários autenticados; renderizar a seção atual de módulos/colunas apenas para `admin`; para não-admin, manter o card claro de “Acesso restrito” explicando que só administradores configuram módulos/colunas (sem expor controles de escrita; a API continua retornando `403` para `PUT`);
  - ajustar a sidebar (`SidebarNav.tsx`) para exibir o item **Configurações** a todos os usuários autenticados (o ícone/rota continua o mesmo; atualizar textos/testes/`CONTEXT.md` sobre a mudança de regra);
  - atualizar o título/documento da página (ex.: “Configurações” em vez de apenas “Configurações de módulos” no topo) sem quebrar o layout admin existente.
- O seletor não deve alterar o rascunho/salvamento de módulos; independente de haver alterações não salvas, a troca de idioma apenas re-renderiza os textos (estado de rascunho preservado).

### Tradução da base (escopo desta entrega)

- Traduzir com chaves i18next os textos fixos de:
  - `apps/web/src/components/layout/AppShell.tsx`, `AppHeader.tsx`, `SidebarNav.tsx` (incluindo itens de menu, status/erros de carregamento, botões de recolher/expandir, labels acessíveis, dropdowns e modal de logout de WERP-050);
  - `apps/web/src/components/auth/ProtectedRoute.tsx`, `AdminRoute.tsx`, `AuthLoading.tsx` (títulos/mensagens/loading);
  - `apps/web/src/pages/LoginPage.tsx`, `apps/web/src/pages/NotFoundPage.tsx`, `apps/web/src/pages/SettingsPage.tsx`;
  - `apps/web/src/lib/api.ts` (mensagens locais de timeout/rede/erro genérico), `apps/web/src/store/auth-store.ts` (mensagens de sessão/usuário inativo), `apps/web/src/lib/labels.ts` (`roleLabel`, `columnTypeLabel`) e `apps/web/src/hooks/useDocumentTitle.ts` (título base “WERP — Gestão de Soldagem” e títulos já traduzidos/prefixo);
  - `apps/web/src/components/ui/dialog.tsx` (sr-only “Fechar”) e demais textos fixos de `components/ui` usados no shell/login.
- Garantir que textos dinâmicos usem interpolação/pluralização do i18next (ex.: `N de M módulos ativos`, `1 coluna oculta`/`N colunas ocultas`) em vez de concatenar strings traduzidas.
- As telas de negócio (Dashboard, Timeline, módulos/CRUD, Central de Arquivos) e mensagens específicas da API/catálogo serão traduzidas em WERP-055/056/057; ao final de WERP-054 a estrutura já deve estar pronta para receber essas chaves sem retrabalho de configuração.
- Manter `apps/web/index.html` com `lang="pt-BR"` inicial e permitir a atualização dinâmica via `document.documentElement.lang`; `meta description`/título estático continuam como fallback até a aplicação carregar.

## Fora de escopo

- Traduzir telas de negócio, catálogo, mensagens da API/backend ou PDF do Data Book (WERP-055/056/057).
- Adicionar mais idiomas além de `pt-BR`/`en`, seletor “automático” manual, tradução de dados de usuário/registros do banco ou persistência no backend.
- Alterar `AuthTenant`/`AuthUser`, endpoints `/auth/me`/`/auth/logout` ou permissões da API.
- Traduzir logs, comentários de código ou mensagens internas de desenvolvimento.

## Critérios de aceite

- [ ] `i18next`/`react-i18next` configurados com `pt-BR` e `en`, recursos com chaves paritárias e testes unitários de `localeFromCountry`/normalização/formatters/paridade passando.
- [ ] Sem preferência salva, país `BR` detectado pelo IP usa `pt-BR` e qualquer outro país/erro/timeout usa `en`; a detecção não trava a tela além do timeout e é cacheada para não repetir a cada navegação.
- [ ] Usuário logado que escolhe um idioma em `/configuracoes` tem a escolha gravada em `localStorage["werp.locale.<userId>"]` (chave por usuário) e aplicada imediatamente; ao recarregar/login com o mesmo usuário a preferência prevalece sobre o IP; outro usuário não herda a preferência; logout volta ao idioma automático por IP.
- [ ] `/configuracoes` está acessível a todos os usuários autenticados com o card de idioma; módulos/colunas continuam restritos a `admin`; sidebar mostra Configurações para todos e o restante do shell/login/NotFound/Configurações está traduzido.
- [ ] `<html lang>` e formatação de datas/números/bytes refletem o idioma ativo; troca de idioma não recarrega a página nem perde estado de rascunho de módulos.
- [ ] `npm run build`, `npm run lint`, Prettier e testes unitários aplicáveis passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/package.json`, `package-lock.json` (`i18next`, `react-i18next`).
- `apps/web/src/i18n/` (configuração, recursos `pt-BR`/`en`, helpers).
- `apps/web/src/lib/geo-locale.ts`, `apps/web/src/lib/locale-storage.ts` (ou equivalente), `apps/web/src/lib/module-format.ts`, `apps/web/src/lib/files.ts` (formatters), `apps/web/src/lib/api.ts`, `apps/web/src/lib/labels.ts`.
- `apps/web/src/main.tsx`, `apps/web/src/App.tsx`, `apps/web/src/store/auth-store.ts`, `apps/web/src/hooks/useDocumentTitle.ts`.
- `apps/web/src/components/layout/{AppShell,AppHeader,SidebarNav}.tsx`, `apps/web/src/components/auth/*`, `apps/web/src/components/ui/dialog.tsx`.
- `apps/web/src/pages/{LoginPage,SettingsPage,NotFoundPage}.tsx`.
- `apps/web/.env.example`, `apps/web/src/vite-env.d.ts` (se criar `VITE_GEO_COUNTRY_URL`).
- `apps/web/tests/i18n.test.ts`.
- `CONTEXT.md`.
