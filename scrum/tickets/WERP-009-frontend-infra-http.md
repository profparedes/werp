# WERP-009 — Front-end: roteamento, TanStack Query, Zustand e cliente HTTP

- **Fase:** 1 — Fundação
- **Depende de:** WERP-008
- **Bloqueia:** WERP-010, WERP-013, WERP-014, WERP-024
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 3 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com estrutura de pastas, variáveis de ambiente do front, padrões de API e pendências.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar a infraestrutura do front-end: React Router, TanStack Query, Zustand, cliente HTTP centralizado para a API Laravel e variáveis de ambiente do Vite.

## Escopo

- Instalar `react-router` (ou `react-router-dom` compatível com React 19), `@tanstack/react-query`, `zustand`.
- Configurar `QueryClientProvider` em `main.tsx` (retry/refetch defaults) e estrutura de rotas em `App.tsx` com páginas placeholder (`/`, `/configuracoes`, `/arquivos`, `/entrar`, `/modulos/:moduleKey`, `*` 404).
- Criar `apps/web/src/lib/api.ts` (ou `http.ts`):
  - Base URL `VITE_API_URL` (ex.: `http://localhost:8000/api`).
  - Injeção de `Authorization: Bearer <token>` quando houver sessão.
  - Parse JSON, timeout/abort quando suportado, erros tipados `ApiError` com `status`, `code`, `message`, `details` (campos de validação `422` do Laravel).
  - Suporte a `AbortSignal` e corpo JSON/FormData.
- Criar `apps/web/src/lib/query-client.ts` e convenções de query keys.
- Criar store Zustand de UI em `apps/web/src/store/` (estado da sidebar e fila de drawers), sem lógica de negócio.
- Adicionar `.env.example` do web com `VITE_API_URL` e tipagem `ImportMetaEnv` em `vite-env.d.ts`.
- Criar layout mínimo com `Outlet` para as rotas.

## Fora de escopo

- Login real e guardas de rota (WERP-010).
- AppShell completo e sidebar dinâmica (WERP-011).
- Páginas de conteúdo reais.

## Critérios de aceite

- [ ] Rotas placeholder funcionam com React Router.
- [ ] TanStack Query e Zustand configurados.
- [ ] Cliente HTTP tipado com tratamento de erros Laravel (`error` envelope e `422` por campo) e token Bearer.
- [ ] `VITE_API_URL` documentada em `.env.example`.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/main.tsx`, `apps/web/src/App.tsx`, `apps/web/src/lib/*`, `apps/web/src/store/*`, `apps/web/src/vite-env.d.ts`, `apps/web/.env.example`, `apps/web/package.json`, `CONTEXT.md`.
