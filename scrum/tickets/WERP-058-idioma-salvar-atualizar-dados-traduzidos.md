# WERP-058 — Idioma: salvar preferência e atualizar dados traduzidos sem reload manual

- **Fase:** 11 — Pós-MVP: Ajustes de i18n, URLs e anexos
- **Depende de:** WERP-054, WERP-055, WERP-056, WERP-057
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend/API, contratos, endpoints ou persistência da preferência de idioma (que continua em `localStorage["werp.locale.<userId>"]`).
- Preserve os dois idiomas suportados (`pt-BR` e `en`), a detecção por IP e a paridade de chaves dos recursos i18next (WERP-054/057).
- Ao finalizar, **atualize `CONTEXT.md`** com o comportamento do botão Salvar, estratégia de atualização dos dados localizados, arquivos alterados e como testar.
- Execute a suíte web (`node --import tsx --test apps/web/tests/*.test.ts`), `npm run build`, `npm run lint` e Prettier nos arquivos alterados; registre o resultado.

## Objetivo

Corrigir o problema em que, ao alternar o idioma para inglês em Configurações, os módulos do menu lateral esquerdo (e outros dados localizados vindos da API) continuam no idioma anterior até o usuário recarregar a tela. Adotar também, na troca manual de idioma, um fluxo explícito de **Salvar**: a seleção fica em rascunho, o botão Salvar persiste a preferência e força a atualização de todo o sistema sem exigir reload manual.

## Escopo

### Card de idioma em Configurações (`SettingsPage`)

- Transformar os radios de idioma em **estado de rascunho** (`draftLocale`): marcar a outra opção não aplica nem persiste imediatamente; apenas altera a seleção pendente e habilita o botão **Salvar** quando o valor diferir do locale ativo e houver usuário autenticado.
- Adicionar botão **Salvar** (e, se fizer sentido, **Descartar**/reset) com estados `Salvar`/`Salvando...`/salvo, `disabled` quando não houver alteração ou durante o salvamento; manter `fieldset`/legenda/descrição acessíveis e indicar alterações pendentes.
- Ao clicar em **Salvar**:
  1. chamar `changeUserLocale(userId, draftLocale)` (persiste em `localStorage` do usuário, aplica no i18next e atualiza `<html lang>`);
  2. forçar a atualização dos dados traduzidos/derivados do idioma já em cache, sem perder o estado da página (preferir invalidação/refetch do TanStack Query em vez de `window.location.reload()`), garantindo que `GET /api/settings/modules` (labels/descrições dos módulos na sidebar), `GET /api/catalog` e demais consultas ativas/localizadas passem a responder com o novo `Accept-Language`;
  3. exibir feedback de sucesso quando aplicável e tratar falhas de persistência (ex.: `localStorage` indisponível) sem trocar o idioma exibido.
- Manter o locale ativo sem mudança visual enquanto o rascunho não for salvo; após salvar, todos os textos estáticos (`t`/`useTranslation`), formatadores (`Intl`) e textos vindos da API devem refletir o novo idioma.

### Atualização da sidebar e consultas localizadas

- Investigar/confirmar a causa do cache obsoleto: `useEnabledModules`/`useModuleSettings` compartilham a query `settings/modules` (staleTime de 30s) cujo payload da API é localizado por `Accept-Language`; a troca de idioma não invalida essa query nem as demais respostas localizadas.
- Implementar a atualização de forma centralizada e reutilizável (helper/hook em `i18n`/`resolve-locale`/`query-client` ou listener de troca de idioma disparado somente na troca manual/salvamento), invalidando/refazendo todas as consultas cujos dados exibidos dependem do idioma (no mínimo `settings.modules` e `catalog`; incluir também as demais consultas ativas que retornam labels/mensagens localizadas) para que a sidebar atualize imediatamente o nome dos módulos.
- Não invalidar/limpar a sessão (`auth`) nem deslogar o usuário; não quebrar o boot/login/logout, que já aplicam o locale antes de renderizar o shell.
- Se necessário, incluir o locale nas query keys das consultas localizadas, mantendo a invalidação coerente; documentar a decisão no `CONTEXT.md`.

### i18n e testes

- Adicionar/ajustar chaves em `pt-BR` e `en` para o botão Salvar, estados de salvamento/sucesso/erro e textos auxiliares do card, mantendo paridade.
- Adicionar teste unitário aplicável (por exemplo, helper de comparação/seleção de rascunho ou de invalidação/localização) em `apps/web/tests/` e manter `i18n.test.ts` passando.
- Validar manualmente: em Configurações selecionar Inglês e notar que a interface ainda não mudou; clicar em Salvar e confirmar que todo o app muda para inglês, incluindo os nomes dos módulos na sidebar, sem recarregar a página; repetir voltando para pt-BR; confirmar que a preferência persiste após relogar/recarregar.

## Fora de escopo

- Alterações em backend/API, middleware de locale, `Accept-Language` ou recursos de tradução do catálogo do Laravel.
- Novos idiomas, tradução de conteúdo do usuário ou PDFs/e-mails.
- Redesenhar a página de Configurações além do necessário para o card de idioma.
- Realtime/sincronização de idioma entre abas ou dispositivos.

## Critérios de aceite

- [x] Marcar outro idioma em Configurações apenas altera o rascunho; nada é persistido/aplicado antes de clicar em Salvar.
- [x] O botão Salvar fica habilitado somente com alteração pendente e mostra estado de salvamento; após salvar, a preferência é persistida por usuário e o idioma é aplicado.
- [x] Após salvar, os módulos do menu lateral e demais dados localizados em cache atualizam para o novo idioma sem o usuário precisar recarregar a tela manualmente.
- [x] Textos estáticos, `<html lang>`, formatadores e `<title>` acompanham o novo idioma; o botão Salvar/estados e mensagens estão traduzidos em `pt-BR` e `en` com paridade.
- [x] Suíte web, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/SettingsPage.tsx` (card de idioma com rascunho e botão Salvar).
- `apps/web/src/i18n/resolve-locale.ts`, `apps/web/src/i18n/locales/{pt-BR,en}.ts` e, se aplicável, `apps/web/src/lib/query-client.ts`.
- `apps/web/src/components/layout/SidebarNav.tsx` / `apps/web/src/hooks/useModuleSettings.ts` (garantia de atualização dos labels; revisar se precisam de mudança além da invalidação).
- `apps/web/tests/` (teste unitário aplicável).
- `CONTEXT.md`.
