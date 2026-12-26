# WERP-042 — Front-end: contrato, rótulos e fluxos de Operacional, RQS e Juntas

- **Fase:** 5 — Pós-MVP: Operacional, RQS e Juntas
- **Depende de:** WERP-041
- **Bloqueia:** WERP-043
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas o alinhamento do front-end/contrato TS ao novo backend; não altere API/migrations.
- Mantenha o padrão visual, acessibilidade e textos pt-BR existentes; não crie componentes novos de modal/timeline neste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com o contrato TS, rótulos, textos/fluxos ajustados, limitações e como testar.
- Execute `npm run build`, `npm run lint` e Prettier nos arquivos alterados e registre o resultado.

## Objetivo

Atualizar o contrato TypeScript e o front-end para refletir que **Operacional** substituiu **Soldadores**, que a **RQS** contém a identidade do soldador e que **Juntas** referenciam uma **RQS**, garantindo tabelas, formulários, selects de referência e busca profunda funcionando.

## Escopo

### Contrato compartilhado (`packages/shared-types`)

- Em `packages/shared-types/src/catalog.ts`: substituir `"welders"` por `"operational"` em `MODULE_KEYS` (mesma posição), atualizar comentários/exemplos que citam Soldadores/Welder para Operacional; manter `ModuleDefinition`/colunas sem novas propriedades.
- Confirmar que os tipos de resposta de API existentes (`ModuleRecord`, `ModuleItemResponse`, `ModuleListResponse`, `ModuleListParams`) não hardcodam campos de Soldadores; ajustar apenas se necessário.

### Rótulos, referências e busca profunda (`apps/web/src/lib/reference-labels.ts`)

- Atualizar `MODULE_FOREIGN_KEYS` removendo `welders` e incluindo `operational` (sem dependência externa; usar chave compatível com o mapa, ex.: `id` ou `registration_code`, documentando a escolha).
- Em `formatReferenceLabel`:
  - Remover o caso `welders`; adicionar `operational` com rótulo amigável por `name` + `function` (e/ou matrícula quando presente), com fallback para `id`.
  - Atualizar `rqs` para exibir a identidade do soldador e o código da RQS, por exemplo `welder_name (sinete) — code`, com fallbacks para `code`/`welder_name`/`id`. Isso garante que a coluna de referência da Junta mostre o nome do soldador, não apenas o UUID/código.
- Em `referenceSearchTerm`:
  - Remover `welders`; para `operational` usar `name` (ou `registration_code`/`function`, conforme busca da API); manter `rqs` buscando `code` (e/ou `welder_name`/`sinete`), garantindo que o deep link para `viewer` filtre a listagem por termo suportado pela API.
- Verificar `useReferenceOptions`/`useReferenceLabels`/`collectReferenceIds` com os novos module keys e tipos de coluna; não deve haver requisição a `/api/welders` em nenhum fluxo.

### Fluxos e textos da UI

- Revisar textos user-facing que ainda citam "Soldador/Soldadores" quando se referem ao módulo removido (ex.: placeholder de vínculos em `FileLinkedRecordsSection`, textos de picker/ajuda, descrições, roteiro de UI se aplicável dentro de `apps/web`); onde o contexto for a identidade do soldador na RQS (ex.: Dashboard), manter linguagem coerente ("Soldador: Nome").
- Validar que o módulo **Operacional** aparece na sidebar/configurações com ícone, colunas, botão contextual `+ Operacional` e pasta `Operacional` (via `files_folder` do catálogo), com formulário dinâmico de `name`/`function`/`registration_code`/`status`/`notes` e CRUD funcionando para perfis de escrita; viewer somente leitura.
- Validar que **RQS** exibe e permite criar/editar `welder_name` e `sinete` como campos de texto obrigatórios (sem select de Soldador), mantendo código/processo/norma/posição/faixas/datas/status/observações e o badge de vigência.
- Validar que **Juntas** exibe o select de referência **RQS** (carregando opções via endpoint de RQS, com rótulo amigável mostrando soldador/sinete/código) e que a tabela de Juntas mostra o nome do soldador via rótulo da RQS; criar/editar junta exige RQS e persiste `rqs_id`.
- Validar que Configurações (módulos/colunas) e deep links `/modulos/<moduleKey>?record=<id>` continuam funcionando para `operational` e `rqs`; nenhum link/referência aponta para `welders`.
- Ajustar/remover imports, tipos e testes de front existentes que citem `welders`; adicionar teste unitário em `apps/web/tests` (se aplicável ao padrão sem runner do projeto) para `formatReferenceLabel`/`referenceSearchTerm` de `operational` e `rqs`, executável via `node --import tsx --test`.

## Fora de escopo

- Alterações no backend, migrations, seeders ou banco.
- Criar o modal de detalhes de registro (WERP-043/044) ou a página Timeline (WERP-045/046).
- Redesenho visual amplo, novos componentes genéricos ou mudanças de permissões.
- Testes E2E com Playwright.

## Critérios de aceite

- [ ] `MODULE_KEYS` e o front-end não referenciam mais `welders`; `operational` está alinhado ao catálogo/backend.
- [ ] Rótulos de referência de `operational` e `rqs` são amigáveis; Juntas exibem o soldador da RQS e selects de RQS funcionam em criação/edição.
- [ ] RQS cria/edita com `welder_name`/`sinete`; Operacional opera com suas novas colunas e pasta `Operacional`.
- [ ] Nenhum fluxo (tabela, seleção de referência, deep link, arquivos) chama `/api/welders` ou aponta para o módulo removido; textos coerentes em pt-BR.
- [ ] `npm run build`, `npm run lint`, Prettier e teste unitário aplicável passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `packages/shared-types/src/catalog.ts`, `apps/web/src/lib/reference-labels.ts`, hooks/componentes de referência (`apps/web/src/hooks/useReferenceOptions.ts`, `apps/web/src/components/**`) e textos correlatos em `apps/web/src/**`.
- `apps/web/tests/*` (se adicionado teste de rótulos), `CONTEXT.md`.
