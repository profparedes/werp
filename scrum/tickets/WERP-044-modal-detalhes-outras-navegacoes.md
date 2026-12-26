# WERP-044 — Modal de detalhes no Dashboard e na Central de Arquivos

- **Fase:** 6 — Pós-MVP: Modal de detalhes
- **Depende de:** WERP-043
- **Bloqueia:** WERP-045
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Reutilize o `RecordDetailsModal` criado em WERP-043; não crie um segundo modal nem altere o backend.
- Preserve os fluxos existentes de vencimentos do Dashboard, vínculos de arquivos, permissões e módulos desativados.
- Ao finalizar, **atualize `CONTEXT.md`** com os pontos integrados, comportamento para módulos desativados/registros excluídos, decisões e como testar.
- Execute `npm run build`, `npm run lint` e Prettier nos arquivos alterados e registre o resultado.

## Objetivo

Estender o modal de detalhes de registro para as demais navegações que hoje abrem um registro diretamente por deep link, mantendo o usuário no contexto atual e oferecendo a ação explícita “Ir para a tabela X”.

## Escopo

### Dashboard — itens de vencimento

- Em `apps/web/src/pages/DashboardPage.tsx`, substituir os `<Link to="/modulos/<moduleKey>?record=<id>">` dos itens de vencimento (`ExpirationSection`, usado nos cards de RQS, inspetores e equipamentos) por botões/acionadores que abrem o `RecordDetailsModal` com o `moduleKey` do card e o `id` do item.
- Manter o layout atual das linhas (título, subtítulo, data, badge de dias restantes), acessibilidade (foco visível, botão semântico) e a navegação de “ver todos”/cards para a tabela existente.
- Garantir que os cards de módulos desativados continuem ocultos (comportamento de WERP-037) e que nenhum item abra modal de módulo desativado.
- Usar um único estado de alvo no nível adequado (por card ou na página) e renderizar o modal uma única vez por alvo; fechar o modal não deve alterar filtros/estado do Dashboard.

### Central de Arquivos — “Vinculado a”

- Em `apps/web/src/components/files/FileLinkedRecordsSection.tsx`, trocar o botão “Abrir registro” (hoje `<Link to="/modulos/<entity_type>?record=<entity_id>">`) por um botão que abre o `RecordDetailsModal` para o registro vinculado.
- Validar que `link.entity_type` é uma chave de módulo conhecida antes de abrir/acionar; manter inalterado o comportamento de vínculos de registros excluídos (`entity_label = null`): “Registro excluído”, sem ação de abrir, apenas remoção do vínculo.
- Carregar `useModuleSettings` (ou hook equivalente já disponível) para resolver o módulo/label e verificar `is_enabled`:
  - módulo ativo: abrir o modal normalmente;
  - módulo desativado: o modal ainda pode exibir os detalhes do registro (quando o registro existir), mas a ação “Ir para a tabela X” deve ficar desabilitada/oculta com aviso de módulo desativado, conforme contrato de WERP-043;
  - módulo inexistente/legado: não renderizar acionador ou exibir estado de erro claro sem quebrar a lista de vínculos.
- Manter criação/remoção de vínculos, `RecordPickerModal`, `FileErrorAlert`, estados de loading/erro/vazio e o restante do `FileDetailsSheet` inalterados.
- Ajustar comentários/docstrings que descrevem o atalho como link direto para refletir a abertura do modal.

### Consistência das navegações

- Revisar no front os demais pontos que apontam para `/modulos/<moduleKey>?record=<id>` e garantir que apenas os pontos deste ticket e de WERP-043 usem o modal; navegações para listas de módulos (`/modulos/<moduleKey>` sem `record`) permanecem como estão.
- Anexos (`AttachmentCountButton`, `FileAttachmentsDrawer`, preview de PDF) não são navegação para registro: não abrir modal de detalhes a partir deles nem alterar sua lógica; apenas manter o padrão de acionadores acessíveis e textos coerentes.
- Não alterar o deep link `?record=` no `ModuleWorkspace`; ele continua sendo o destino da ação “Ir para a tabela X”.

## Fora de escopo

- Alterar backend, endpoints, migrations ou banco.
- Criar a Timeline ou sua API (WERP-045/046).
- Mudar regras de vencimento, alertas, dashboard summary ou vínculos de arquivos.
- Adicionar edição/exclusão/anexos dentro do modal de detalhes.
- Testes E2E com Playwright.

## Critérios de aceite

- [ ] Clicar em um item de vencimento do Dashboard abre o `RecordDetailsModal` com os dados do registro, sem sair do Dashboard; o botão “Ir para a tabela X” navega para o deep link existente.
- [ ] “Abrir registro” em “Vinculado a” na Central de Arquivos abre o mesmo modal; registros excluídos continuam sem acionador e vínculos/remoção funcionam como antes.
- [ ] Módulos desativados não geram navegação ativa; o modal exibe o aviso e não oferece “Ir para a tabela X” quando aplicável.
- [ ] Nenhum fluxo de anexos é quebrado e não restou link direto desnecessário para `?record=` nos pontos integrados.
- [ ] `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/DashboardPage.tsx`.
- `apps/web/src/components/files/FileLinkedRecordsSection.tsx` (e ajustes mínimos de texto/tipos em `lib/files.ts` se necessário).
- Reutilização de `apps/web/src/components/modules/RecordDetailsModal.tsx` e `hooks/useModuleSettings.ts`.
- `CONTEXT.md`.
