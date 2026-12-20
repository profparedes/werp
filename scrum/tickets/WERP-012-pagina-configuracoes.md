# WERP-012 — Página de Configurações de módulos e colunas

- **Fase:** 1 — Fundação
- **Depende de:** WERP-006, WERP-007, WERP-011
- **Bloqueia:** WERP-024
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seção 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com fluxo da tela, endpoints consumidos e decisões de UX.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Implementar a página `/configuracoes` onde o administrador ativa/desativa módulos e escolhe quais colunas opcionais ficam ocultas em cada módulo, consumindo a API Laravel de configurações.

## Escopo

- Criar `apps/web/src/pages/SettingsPage.tsx` listando os 12 módulos retornados por `GET /api/settings/modules` com estado habilitado e contagem de colunas ocultas.
- Para cada módulo, permitir:
  - Toggle de módulo habilitado.
  - Expandir/abrir detalhes e marcar/desmarcar colunas opcionais como visíveis/ocultas.
  - Colunas obrigatórias exibidas como bloqueadas (não ocultáveis) com indicação clara.
- Usar mutação TanStack Query para persistir via API (WERP-007), com feedback de sucesso/erro, estado de loading, tratamento de `422`/`403` e invalidação do cache de `useModuleSettings` (sidebar atualiza imediatamente).
- Bloquear acesso de não-admin (rota/estado vazio com mensagem) coerente com a API.
- Criar componentes auxiliares de UI conforme necessário (ex.: `Switch`, `Accordion`) sem antecipar DataTable.
- Manter salvamento simples e confiável (por módulo ou em lote, conforme contrato definido em WERP-007).

## Fora de escopo

- Aplicar ocultação em tabelas/formulários de módulos (WERP-013/014/024).
- Novos módulos fora do catálogo.

## Critérios de aceite

- [x] Admin consegue ativar/desativar cada módulo e salvar.
- [x] Admin consegue ocultar/exibir colunas opcionais; obrigatórias não são ocultáveis.
- [x] Sidebar reflete alterações após salvar (cache invalidado).
- [x] Erros da API são exibidos de forma clara.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/SettingsPage.tsx`, `apps/web/src/hooks/useModuleSettings.ts`, componentes de UI auxiliares, `apps/web/src/App.tsx` (se precisar ajustar rota), `CONTEXT.md`.
