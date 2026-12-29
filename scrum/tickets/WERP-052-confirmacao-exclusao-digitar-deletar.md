# WERP-052 — Confirmação de exclusão por digitação de “DELETAR”

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-024
- **Bloqueia:** WERP-053 (reutiliza o campo/helper no modal de exclusão em lote)
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend, endpoints, regras de `409`/dependentes, soft delete ou auditoria.
- Preserve o comportamento atual do `DeleteModuleRecordDialog`: mensagem de dependentes `409`, erro visível no modal, loading no botão enquanto `isPending`, `onOpenChange` bloqueado durante exclusão e textos pt-BR.
- Ao finalizar, **atualize `CONTEXT.md`** com o componente/helper criado, regra de comparação, reset de estado, integração e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e o teste unitário do helper; registre o resultado.

## Objetivo

Adicionar uma confirmação forte no modal de exclusão de registros de módulos: o usuário precisa digitar exatamente a palavra **“DELETAR”** para habilitar o botão de exclusão, que permanece desabilitado antes disso.

## Escopo

### Componente/helper reutilizável

- Criar um campo reutilizável de confirmação por digitação (ex.: `apps/web/src/components/ui/type-to-confirm-input.tsx` ou `components/forms/...`) e um helper puro (ex.: `apps/web/src/lib/delete-confirmation.ts`) com:
  - constante da palavra esperada (`DELETE_CONFIRMATION_WORD = "DELETAR"`);
  - função pura `isDeleteConfirmationValid(value)` que compara o texto após `trim()` com `DELETAR` (comparação exata, sensível a maiúsculas/minúsculas) e retorna boolean;
  - input controlado com label/instrução clara em pt-BR (ex.: “Digite **DELETAR** para habilitar a exclusão”), `autoComplete="off"`, `spellCheck={false}`, `autoCapitalize="characters"`, foco visível, `disabled` suportado, `aria-describedby` ligando a instrução e feedback/erro acessível quando necessário.
- Componente visual compacto e compatível com o `Dialog` (não quebrar largura em mobile), mantendo o padrão Shadcn/Tailwind existente.

### Integração no modal de exclusão de registros

- Em `apps/web/src/components/modules/DeleteModuleRecordDialog.tsx`:
  - renderizar o campo de confirmação acima do rodapé, sempre que o modal estiver aberto (para o registro alvo);
  - manter o botão **“Excluir”** (`variant="destructive"`) com `disabled` enquanto `!isDeleteConfirmationValid(value)` **ou** `isPending`;
  - ao digitar exatamente `DELETAR` (após `trim`), habilitar o botão; se o texto for alterado para algo inválido, desabilitar novamente;
  - resetar o texto digitado ao abrir/fechar o modal, ao trocar de registro alvo e após exclusão bem-sucedida (ex.: estado local + reset por `open`/`record.id`), para nunca reaproveitar a confirmação de outra ação;
  - manter erros (`409`/dependências/rede) visíveis no modal; em erro, preservar o texto digitado e permitir tentar novamente (botão reabilitado quando não estiver `isPending`), sem fechar o modal;
  - `Enter` no input não deve confirmar exclusão automaticamente; a confirmação ocorre apenas pelo clique no botão habilitado (ou comportamento explícito e seguro equivalente);
  - enquanto `isPending`, input e botão “Cancelar”/`X`/`Esc` permanecem bloqueados como hoje; mostrar estado “Excluindo...”.

### Teste unitário

- Criar `apps/web/tests/delete-confirmation.test.ts` (executável via `node --import tsx --test`) cobrindo: vazio, `DELETAR`, minúsculas/maiúsculas mistas, espaços nas extremidades, texto parcial (“DELET”), palavra com espaços internos e outros textos; validar também a constante da palavra.

## Fora de escopo

- Alterar `ConfirmDeleteDialog` da Central de Arquivos (remoção de vínculo/arquivo/pasta) neste ticket.
- Exclusão em lote/bulk delete e action bar (WERP-053) — apenas disponibilizar o campo/helper reutilizável.
- Alterar backend, endpoint `DELETE`, mensagens/regras de `409`, auditoria ou permissões.
- Confirmação por digitação em operações não destrutivas (salvar/editar).

## Critérios de aceite

- [ ] O modal de exclusão de registro de módulo exige digitar exatamente `DELETAR` para habilitar o botão “Excluir”; antes disso o botão fica desabilitado e o input mostra a instrução.
- [ ] Alterar o texto para algo inválido desabilita novamente; fechar/reabrir ou trocar de registro limpa o campo; `Enter` não exclui sem confirmação explícita.
- [ ] Erros `409`/dependentes continuam visíveis e o modal permanece aberto; durante o envio o botão/input ficam bloqueados com loading e o fluxo de sucesso existente é preservado.
- [ ] `node --import tsx --test apps/web/tests/delete-confirmation.test.ts`, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/lib/delete-confirmation.ts` (constante + helper puro).
- Componente de campo de confirmação em `apps/web/src/components/ui/` ou `apps/web/src/components/forms/`.
- `apps/web/src/components/modules/DeleteModuleRecordDialog.tsx`.
- `apps/web/tests/delete-confirmation.test.ts`.
- `CONTEXT.md`.
