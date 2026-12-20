# WERP-014 — Componente de formulário CRUD padrão

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-006, WERP-008, WERP-009
- **Bloqueia:** WERP-024, WERP-025, WERP-031
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 1, 4, 5.2 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com API do componente, tipos suportados, integração com erros Laravel e pendências.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar um componente reutilizável de formulário (em dialog/drawer) para criar e editar registros dos módulos, baseado nas definições de colunas do catálogo (vindas da API) e com suporte a campos ocultos por configuração do tenant e erros `422` do Laravel.

## Escopo

- Instalar `react-hook-form` em `apps/web` (sem duplicar regras de negócio do Laravel; validação básica derivada do catálogo).
- Criar `apps/web/src/components/forms/ModuleFormDialog.tsx` (ou similar) recebendo:
  - Definição do módulo/colunas do catálogo (`ModuleDefinition` do contrato da API/shared-types).
  - `hiddenColumns` do tenant para omitir campos opcionais ocultos do formulário.
  - Valores iniciais, `onSubmit`, estado de loading/erro, mensagem de erro geral.
- Suportar os tipos de campo do catálogo: `text`, `textarea`, `date`, `number`, `select`, `boolean` e `reference` (select simples de opções estáticas; referências dinâmicas podem ser evoluídas em WERP-025).
- Validação básica no cliente: campos `required` do catálogo, formatos simples de data/número; a validação completa vem da API Laravel.
- Mapear erros `422` do Laravel (`ApiError.details` por campo, ex.: `{ sinete: ["..."] }`) para os campos correspondentes via `setError` do react-hook-form; exibir erro de conflito `409`/geral no topo do formulário.
- Exibir validação inline em português, foco no primeiro erro, botões Salvar/Cancelar e confirmação ao fechar com alterações não salvas (se simples).
- Garantir acessibilidade básica (labels associados, `aria-invalid`, fechamento com Esc).

## Fora de escopo

- Busca de referências entre módulos (WERP-025).
- Página de listagem (WERP-024).
- Schemas de validação duplicados no front ou regras de negócio específicas de cada módulo.

## Critérios de aceite

- [x] Formulário renderiza campos dinamicamente a partir da definição do módulo retornada pela API.
- [x] Campos em `hiddenColumns` não são exibidos nem enviados.
- [x] Validação básica e erros `422` da API aparecem nos campos corretos.
- [x] Suporta criação e edição com estados de loading/erro.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/forms/*`, `apps/web/package.json`, `apps/web/src/lib/api.ts` (se necessário ajustar), `CONTEXT.md`.
