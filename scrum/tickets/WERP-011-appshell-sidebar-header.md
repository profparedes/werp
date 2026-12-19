# WERP-011 — AppShell, sidebar dinâmica e header

- **Fase:** 1 — Fundação
- **Depende de:** WERP-005, WERP-007, WERP-010
- **Bloqueia:** WERP-012, WERP-024
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 3 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com componentes, comportamento da sidebar e decisões de layout.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar o layout autenticado principal (`AppShell`) com sidebar gerada dinamicamente a partir dos módulos habilitados do tenant (API Laravel), header com contexto da empresa/usuário e navegação essencial.

## Escopo

- Criar `apps/web/src/components/layout/AppShell.tsx` com área de conteúdo responsiva, sidebar colapsável (desktop e mobile) e header.
- Criar hook `useModuleSettings` (TanStack Query para `GET /api/settings/modules`) e usar os módulos `is_enabled` para renderizar os itens da sidebar com ícones do catálogo (retornado pela API).
- Sidebar deve incluir Dashboard (`/`), itens de módulos habilitados (`/modulos/:moduleKey`), Arquivos (`/arquivos`, pode ficar visível se feature habilitada) e Configurações (`/configuracoes`, visível apenas para admin).
- Header com nome do tenant, nome/perfil do usuário, botão de sair e toggle de sidebar mobile.
- Criar `DashboardPage` placeholder dentro do AppShell para ser evoluída em WERP-026.
- Integrar `AppShell` às rotas protegidas em `App.tsx` (rotas filhas com `Outlet`).
- Centralizar o logout no header (remover botão provisório de WERP-010, se criado).

## Fora de escopo

- Conteúdo real do Dashboard (WERP-026).
- Página de configurações (WERP-012).
- Página de módulo (WERP-024).

## Critérios de aceite

- [ ] Sidebar exibe apenas módulos habilitados para o tenant.
- [ ] Layout funciona em desktop e mobile, com navegação ativa destacada.
- [ ] Header mostra tenant/usuário e permite logout.
- [ ] Configurações ficam restritas a admin (ou escondidas para não-admin).
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/layout/*`, `apps/web/src/hooks/useModuleSettings.ts`, `apps/web/src/pages/DashboardPage.tsx`, `apps/web/src/App.tsx`, `CONTEXT.md`.
