# WERP-059 — Confirmação de exclusão: palavra “DELETE” quando o sistema estiver em inglês

- **Fase:** 11 — Pós-MVP: Ajustes de i18n, URLs e anexos
- **Depende de:** WERP-052, WERP-053, WERP-054, WERP-056, WERP-057
- **Bloqueia:** —
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend, endpoints `DELETE`, regras `409`, soft delete ou auditoria.
- Preserve o comportamento atual dos modais de exclusão individual e em lote: reset do campo ao abrir/fechar/trocar de registro, bloqueio durante `isPending`, Enter não confirma sozinho, erros visíveis no modal.
- Ao finalizar, **atualize `CONTEXT.md`** com a regra de palavra por idioma, helper/componente e como testar em pt-BR/en.
- Execute `node --import tsx --test apps/web/tests/*.test.ts`, `npm run build`, `npm run lint` e Prettier nos arquivos alterados; registre o resultado.

## Objetivo

Localizar a confirmação forte de exclusão: no idioma **pt-BR** a palavra exigida continua sendo **“DELETAR”**; no idioma **inglês** (`en`) a palavra exigida deve ser **“DELETE”** (maiúsculas, comparação exata após `trim`). A instrução, o placeholder, o feedback de validação e a lógica de habilitação do botão devem usar sempre a palavra correspondente ao locale ativo.

## Escopo

### Helper de confirmação (`lib/delete-confirmation.ts`)

- Manter a palavra `DELETAR` para `pt-BR` e definir `DELETE` para `en` (ex.: mapa `DELETE_CONFIRMATION_WORDS: Record<SupportedLocale, string>`), com função para obter a palavra esperada pelo locale ativo (com fallback seguro para `pt-BR`) e função `isDeleteConfirmationValid(value, locale)` (ou assinatura equivalente) que compara `value.trim()` exatamente com a palavra do locale, de forma sensível a maiúsculas/minúsculas.
- Manter compatibilidade com o uso atual quando o locale não for informado (padrão `pt-BR`/`DELETAR`), evitando quebrar chamadas existentes; documentar a assinatura final.
- Atualizar/complementar `apps/web/tests/delete-confirmation.test.ts` cobrindo: `pt-BR` (`DELETAR` válido, `DELETE` inválido), `en` (`DELETE` válido, `DELETAR` inválido), minúsculas/maiúsculas mistas, espaços nas extremidades, vazio, texto parcial e demais casos existentes.

### Componente e modais

- Em `TypeToConfirmInput`, usar o locale ativo (`useActiveLocale`) para resolver a palavra esperada por padrão quando `expectedWord` não for passado; placeholder, instrução e mensagem de erro devem refletir a palavra correta. Se `expectedWord` for passado explicitamente, preservar a comparação com esse valor.
- Em `DeleteModuleRecordDialog` e `BulkDeleteModuleRecordsDialog`, validar a confirmação com o locale ativo (ou obter a palavra/validação do componente/helper), garantindo que em inglês o botão só habilite com `DELETE` e em pt-BR com `DELETAR`; resetar o valor normalmente ao mudar de idioma/abrir/fechar/trocar alvo para não reaproveitar confirmação inválida.
- Revisar textos relacionados (`modules.typeToConfirm.*`, `modules.deleteDialog.*`, `modules.bulkDelete.*`) nos dois idiomas para que não haja menção hardcoded a `DELETAR` no inglês; manter `{{word}}` interpolado nos textos e paridade de chaves.
- Verificar se existe outro fluxo destrutivo que reutilize `TypeToConfirmInput`/`isDeleteConfirmationValid` e ajustá-lo para o mesmo comportamento.

## Fora de escopo

- Alterar o `ConfirmDeleteDialog` da Central de Arquivos para exigir digitação (o pedido é apenas a palavra da confirmação existente de exclusão de registros).
- Traduzir a palavra de confirmação para outros idiomas além de `pt-BR` e `en`.
- Alterar backend, endpoints, mensagens de erro da API ou permissões.
- Mudar o layout/estilo dos modais além do necessário para refletir a palavra.

## Critérios de aceite

- [x] Em pt-BR, o modal de exclusão individual e o de exclusão em lote exigem exatamente `DELETAR` para habilitar o botão de excluir.
- [x] Em inglês, os mesmos modais exigem exatamente `DELETE`; digitar `DELETAR` ou `delete` em minúsculas não habilita o botão.
- [x] Instrução, placeholder e feedback de erro exibem a palavra correta conforme o idioma ativo, com paridade de chaves `pt-BR`/`en`.
- [x] Testes unitários do helper, suíte web, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/lib/delete-confirmation.ts`.
- `apps/web/src/components/forms/TypeToConfirmInput.tsx`.
- `apps/web/src/components/modules/DeleteModuleRecordDialog.tsx`.
- `apps/web/src/components/modules/BulkDeleteModuleRecordsDialog.tsx`.
- `apps/web/src/i18n/locales/{pt-BR,en}.ts`.
- `apps/web/tests/delete-confirmation.test.ts`.
- `CONTEXT.md`.
