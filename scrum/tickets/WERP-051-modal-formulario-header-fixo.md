# WERP-051 — Modal de formulário: cabeçalho fixo ao rolar

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-014, WERP-038
- **Bloqueia:** —
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend, endpoints, validação, payload de formulário, anexos/drag-and-drop ou `packages/shared-types`.
- Preserve todo o comportamento existente do `ModuleFormDialog`: criação/edição, reset ao abrir/fechar, validação local e `422` por campo, erro geral/`409`, confirmação de descarte, anexos (pendentes/pós-create, retry, drag-and-drop) e acessibilidade Radix.
- Ao finalizar, **atualize `CONTEXT.md`** com a estrutura do modal/cabeçalho fixo, decisões de rolagem e como testar.
- Execute `npm run build`, `npm run lint` e Prettier nos arquivos alterados; registre o resultado.

## Objetivo

Garantir que o cabeçalho do modal de cadastro/edição (título, descrição e botão de fechar) permaneça fixo no topo enquanto o usuário rola o formulário, especialmente no modo de edição com muitos campos e anexos.

## Escopo

- Reestruturar o `DialogContent`/layout do `ModuleFormDialog` para que:
  - o cabeçalho (`DialogHeader` com `DialogTitle`/`DialogDescription` e o botão `X` de fechar do `DialogContent`) fique **fixo no topo** da área do modal e não role junto com os campos;
  - o conteúdo do formulário (campos, mensagens de erro/status, seção de anexos e rodapé) role em uma região interna própria, mantendo `max-h-[90vh]`/limite de altura em desktop e mobile;
  - o cabeçalho tenha fundo opaco (`bg-background`/equivalente), padding e separador discreto (ex.: `border-b`), impedindo que o conteúdo apareça por baixo ao rolar; o botão `X` permaneça visível e clicável no canto superior direito sem sobrepor o título;
  - o título/descrição longos quebrem linha de forma controlada em telas pequenas, sem empurrar o `X` nem gerar overflow horizontal.
- Aplicar o mesmo comportamento nos modos `create` e `edit` (o componente é compartilhado), incluindo os estado pós-criação com anexos (`createdRecord`), sem alterar o fluxo de salvamento/fechamento.
- Preservar acessibilidade e foco: `DialogTitle`/`DialogDescription` continuam associados pelo Radix, foco inicial e retorno de foco inalterados, rolagem por teclado/touch funcional, `aria-busy` do formulário preservado.
- Garantir que o `FileDropZone`/área de drag-and-drop e o `ModuleAttachmentsSection` continuem funcionando dentro da região rolável (sem cortar drop zone nem esconder botões do rodapé).

## Fora de escopo

- Alterar o `RecordDetailsModal`, `DeleteModuleRecordDialog`, `ConfirmDeleteDialog` ou outros diálogos (cada um tem seu layout; apenas o formulário de módulo é alvo).
- Fixar rodapé ou criar cabeçalho fixo genérico em `components/ui/dialog.tsx` que altere outros consumidores — a menos que a mudança seja opt-in e não mude o comportamento dos demais.
- Mudanças no conteúdo/validação dos campos, anexos, backend ou API.

## Critérios de aceite

- [ ] Ao abrir o modal de criar/editar um módulo com conteúdo maior que a altura disponível, o cabeçalho (título, descrição e `X`) permanece visível no topo enquanto apenas o corpo do formulário rola.
- [ ] O cabeçalho tem fundo opaco/separador e não deixa o conteúdo aparecer por baixo; o `X` continua acessível e não sobrepõe título/descrição em desktop e mobile.
- [ ] Criação, edição, erros gerais/`422`, anexos/drag-and-drop, confirmação de descarte e foco/`Esc` continuam funcionando sem regressão.
- [ ] `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/forms/ModuleFormDialog.tsx` (estrutura do `DialogContent`/`DialogHeader`/região de rolagem).
- `apps/web/src/components/ui/dialog.tsx` (somente se necessária uma composição opt-in que preserve os demais diálogos).
- `CONTEXT.md`.
