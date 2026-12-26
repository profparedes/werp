# WERP-043 — Modal reutilizável de detalhes do registro e abertura por referências

- **Fase:** 6 — Pós-MVP: Modal de detalhes
- **Depende de:** WERP-042
- **Bloqueia:** WERP-044
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas o modal de detalhes e a troca das células de referência da tabela de módulos; Dashboard, Central de Arquivos e Timeline ficam para os próximos tickets.
- Mantenha o contrato de deep link `/modulos/<moduleKey>?record=<id>` existente (edição para perfis de escrita; filtro/destaque para leitura) — ele continua sendo o destino da ação “Ir para a tabela X”.
- Preserve o padrão visual/acessibilidade (Shadcn `Dialog`, Radix), textos pt-BR e o comportamento de módulos desativados.
- Ao finalizar, **atualize `CONTEXT.md`** com o componente, props, formatatação de campos, fluxo de abertura/fechamento, decisão sobre módulos desativados e como testar.
- Execute `npm run build`, `npm run lint` e Prettier nos arquivos alterados e registre o resultado.

## Objetivo

Permitir que o usuário clique em um registro relacionado em uma tabela e veja **todos os seus campos** em um modal, sem perder o contexto da tabela atual, com uma ação explícita **“Ir para a tabela X”** quando quiser abrir o registro no módulo de origem.

## Escopo

### Componente reutilizável `RecordDetailsModal`

- Criar `apps/web/src/components/modules/RecordDetailsModal.tsx` (pode extrair helpers puros para `lib/`), controlado por:
  - `open: boolean`;
  - `onOpenChange: (open: boolean) => void`;
  - `moduleKey: ModuleKey | null` (módulo do registro);
  - `recordId: string | null`.
- Resolver a definição do módulo em `useModuleSettings()` (catálogo + estado do tenant) e buscar o registro com `useModuleRecord(module, recordId)` (TanStack Query já deduplica/cacheia por módulo/id). Não criar endpoint novo no backend.
- Header do modal:
  - título com o label do módulo e o identificador amigável do registro (usar `formatReferenceLabel` quando possível ou campo `name`/`code`/`title`; fallback para UUID curto);
  - descrição discreta com o ID completo ou subtítulo do módulo;
  - botão X de fechar (padrão do `DialogContent`), fechamento por `Esc` e clique no backdrop (comportamento Radix), foco inicial gerenciado pelo diálogo e retorno de foco ao elemento acionador ao fechar;
  - layout responsivo com rolagem interna (`max-h`) para muitos campos em telas pequenas.
- Conteúdo:
  - renderizar **todas as colunas do catálogo** do módulo (`module.columns`), inclusive as ocultas por `hidden_columns`, na ordem oficial, com label amigável;
  - formatar valores conforme o tipo da coluna: datas com `formatModuleDate` (`DD/MM/AAAA`), selects com o label da opção (fallback valor bruto), booleanos com “Sim/Não”, textarea preservando quebras de linha, campos vazios/nulos como “—”;
  - referências (`type = "reference"`): resolver o label amigável via `useReferenceLabels`/`collectReferenceIds` (ou mecanismo equivalente já existente) com fallback para UUID curto; não é necessário transformar referências internas do modal em novas navegações neste ticket;
  - se o módulo for `rqs`, exibir também a vigência (`RqsValidityBadge` já existente) como informação complementar, sem substituir a coluna `expiration_date`;
  - não exibir `tenant_id` nem metadados internos que não estejam no catálogo; timestamps `created_at`/`updated_at` só aparecem se existirem como colunas do módulo.
- Estados:
  - **carregando:** skeleton/spinner acessível (`aria-busy`, texto para leitores de tela) sem exibir dados do registro anterior;
  - **erro 404** (`ApiError` com status 404): mensagem “Registro não encontrado ou excluído”; não mostrar ação de ir para tabela;
  - **outro erro:** mensagem amigável (usar `ApiError.message` quando disponível) com botão “Tentar novamente” (`refetch`);
  - **módulo inexistente/não carregado:** mensagem “Módulo não encontrado” sem ação de navegação;
  - **módulo desativado no tenant:** ainda permitir visualizar os detalhes do registro (quando o usuário chegou por um vínculo existente), mas **não** oferecer navegação ativa para a tabela; mostrar aviso curto de que o módulo está desativado e desabilitar/ocultar “Ir para a tabela X”;
  - ao trocar `moduleKey`/`recordId` com o modal aberto, não reutilizar dados antigos na tela (query key distinta; estado de carregamento/erro deve refletir o novo alvo).
- Rodapé/ações:
  - botão principal **“Ir para a tabela <label do módulo>”** (ex.: “Ir para a tabela RQS”, “Ir para a tabela Operacional”), habilitado apenas se o módulo existir, estiver ativo e o registro tiver carregado com sucesso;
  - ao clicar: fechar o modal e navegar com `useNavigate` para `/modulos/${moduleKey}?record=${encodeURIComponent(recordId)}`, mantendo o contrato de deep link existente (`ModuleWorkspace` abre edição para quem pode escrever ou filtra/destaca a linha para leitura);
  - botão secundário “Fechar”;
  - não incluir edição/exclusão/anexos dentro deste modal.

### Células de referência da tabela de módulos

- Em `ModuleColumnRenderOptions` (`components/modules/module-columns.tsx`), adicionar callback opcional (ex.: `onOpenReference?: (moduleKey: ModuleKey, id: string) => void`) e trocar o `<Link>` das células de referência por um `<button type="button">` estilizado como link, com foco visível, `title` acessível (“Abrir detalhes de ...”) e o mesmo conteúdo/label/fallback atuais.
- Quando o módulo referenciado estiver desativado (`canNavigateToReference` falso), manter o comportamento atual: exibir apenas o texto formatado, sem botão/acionador.
- Em `ModuleWorkspace`, gerenciar o alvo aberto (`{ moduleKey, recordId } | null`) e renderizar um único `RecordDetailsModal`; passar o callback para `buildModuleColumns`. O clique na referência não deve navegar nem abrir o formulário de edição — deve apenas abrir o modal.
- Garantir que a tabela continue com labels amigáveis (`useReferenceLabels`), deep link `?record=` existente e estados de loading/erro/vazio inalterados.

## Fora de escopo

- Alterar Dashboard, Central de Arquivos/“Vinculado a” ou criar a página/API Timeline (WERP-044 a WERP-046).
- Mudanças no backend, migrations, endpoints, catálogo ou `packages/shared-types`.
- Criar modal de edição, de exclusão ou integrar anexos/drag-and-drop no modal de detalhes.
- Alterar permissões ou adicionar ações de escrita para `viewer`.
- Testes E2E com Playwright.

## Critérios de aceite

- [ ] Clicar em uma referência (ex.: RQS/Soldador na tabela de Juntas, Operacional em outra tabela) abre o `RecordDetailsModal` com todos os campos do catálogo formatados, sem navegar para fora da tabela atual.
- [ ] O modal cobre loading, erro com retry, 404, módulo inexistente/desativado, fechamento por X/Esc/backdrop e retorno de foco; não mostra dados antigos ao trocar de registro.
- [ ] A ação “Ir para a tabela X” fecha o modal e navega para `/modulos/<moduleKey>?record=<id>`, preservando edição para perfis de escrita e filtro/destaque para leitura; fica indisponível para módulo desativado.
- [ ] Células de referência usam botão/modal em vez de `<Link>` direto; módulos desativados continuam sem acionador; deep link existente permanece intacto.
- [ ] `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/modules/RecordDetailsModal.tsx` (e helpers em `apps/web/src/lib/` se necessários).
- `apps/web/src/components/modules/module-columns.tsx`, `apps/web/src/components/modules/ModuleWorkspace.tsx`.
- Reaproveitamento de `apps/web/src/components/modules/RqsValidityBadge.tsx`, `hooks/useModuleList.ts`, `hooks/useModuleSettings.ts`, `hooks/useReferenceOptions.ts`, `lib/reference-labels.ts`, `lib/module-format.ts` e componentes `ui/dialog`.
- `CONTEXT.md`.
