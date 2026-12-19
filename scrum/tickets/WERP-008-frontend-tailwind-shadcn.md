# WERP-008 — Front-end: Tailwind CSS, Shadcn/UI e tokens visuais

- **Fase:** 1 — Fundação
- **Depende de:** Nenhum
- **Bloqueia:** WERP-009, WERP-013, WERP-014
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2 e 3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com versões, configuração, localização dos componentes e decisões de tema.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Preparar a base visual profissional do front-end com Tailwind CSS, Shadcn/UI e tokens de design adequados a um produto corporativo de soldagem/qualidade.

## Escopo

- Instalar e configurar Tailwind CSS (versão compatível com Vite 8) e utilitários (`clsx`, `tailwind-merge`, `class-variance-authority`, ícones `lucide-react`).
- Configurar Shadcn/UI (ou estrutura equivalente em `apps/web/src/components/ui/`) com alias `@/` no `tsconfig` e `vite.config.ts`.
- Definir tokens de tema (cores primária/secundária, superfícies, sucesso/alerta/erro, tipografia, raio) em CSS variables e suporte a tema claro (prioritário) e escuro.
- Adicionar componentes base iniciais: `Button`, `Input`, `Card`, `Badge`, `Dialog`/`Sheet` (ou preparar instalação conforme necessidade).
- Remover estilos placeholder de `App.css`/`index.css` que conflitem e garantir página inicial estilizada mínima.
- Criar `apps/web/components.json` (ou equivalente) se aplicável.
- O front consumirá a API Laravel; não adicionar dependências de backend no workspace web.

## Fora de escopo

- Rotas, providers e cliente HTTP (WERP-009).
- Layout do app e sidebar (WERP-011).
- Componentes de tabela e formulário complexos (WERP-013/014).

## Critérios de aceite

- [ ] Tailwind e utilitários funcionando no `vite build`.
- [ ] Shadcn/UI configurado com alias `@/` e componentes base em `components/ui`.
- [ ] Tema visual definido via tokens, com aparência limpa e corporativa.
- [ ] Página inicial renderiza sem estilos quebrados.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/package.json`, `apps/web/vite.config.ts`, `apps/web/tsconfig*.json`, `apps/web/src/index.css`, `apps/web/src/App.tsx`, `apps/web/src/components/ui/*`, `apps/web/components.json` (se aplicável), `CONTEXT.md`.
