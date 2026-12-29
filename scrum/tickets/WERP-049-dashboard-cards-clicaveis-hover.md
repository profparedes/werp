# WERP-049 — Dashboard: cards de módulos/atalhos clicáveis, hover e ajustes dos cards de vencimento

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-026, WERP-044
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`), sem alterar backend, endpoints, migrations, `packages/shared-types` ou `DashboardService`.
- Preserve os fluxos existentes do Dashboard: contadores por módulo habilitado, ocultação de módulos desativados, cards de vencimento com `RecordDetailsModal` por item, totais de juntas/inspeções, loading/erro/retry e regras de `admin`/`viewer`.
- Preserve acessibilidade: cards clicáveis devem ser acionáveis por teclado (Tab/Enter), ter foco visível e não conter controles interativos aninhados.
- Ao finalizar, **atualize `CONTEXT.md`** com o novo layout/comportamento dos cards, decisões visuais, arquivos e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Tornar mais direto e compacto o Dashboard: os cards de indicadores por módulo e os cards de atalhos devem ser clicáveis em toda a sua área (sem botões “Abrir módulo”/“Acessar →”), com efeito de hover perceptível, cards de módulo mais baixos e estreitos conforme o layout de referência (título, número, “registros ativos” e ícone à direita), mantendo os cards de vencimento com seus links e removendo apenas a descrição desses cards.

## Escopo

### Cards de indicadores por módulo

- Em `apps/web/src/pages/DashboardPage.tsx`, transformar cada card de módulo em um **único acionador de navegação** para `/modulos/{module.key}`:
  - clicar em qualquer área do card (incluindo número, título, ícone, “registros ativos” e espaços internos) navega para a tabela do módulo;
  - remover o bloco/botão **“Abrir módulo”** e sua seta (`ArrowRight`), removendo também `CardContent`/linha extra que aumentava a altura;
  - usar elemento semântico de link (`<Link>` estilizado ou `<Link>` envolvendo o card) com foco visível e cursor de clique, sem aninhar botões/links internos;
  - não exibir/habilitar cards de módulos desativados (regra já existente via `modules`/`useEnabledModules`).
- Compactar o visual conforme a imagem de referência:
  - título do módulo em caixa alta/muted no topo esquerdo;
  - número grande (`tabular-nums`), texto “registros ativos” abaixo;
  - ícone do módulo em tile arredondado no topo direito (como o bloco `bg-primary/10 text-primary`);
  - reduzir paddings/gaps e remover a área de botão para diminuir a **altura** do card;
  - reduzir a **largura** dos cards usando grid mais denso/adaptativo (ex.: `grid-cols-[repeat(auto-fill,minmax(220px,1fr))]` ou equivalente responsivo), de modo que caibam mais cards por linha em telas médias/grandes sem ficar espremidos em mobile;
  - manter estado de loading (`DashboardSkeleton`) coerente com a nova grade/altura.
- Adicionar efeito de **hover/focus** perceptível nos cards clicáveis: transição suave de borda/sombra/fundo (e/ou leve elevação) para sinalizar clique, sem prejudicar contraste nem causar layout shift perceptível.

### Atalhos

- Em `apps/web/src/pages/DashboardPage.tsx`, nos cards de **Atalhos** (Central de Arquivos quando `features.files` habilitada; Configurações somente para `admin`):
  - remover o botão **“Acessar →”** e sua área `CardContent`;
  - tornar o card inteiro clicável para `/arquivos` e `/configuracoes`, respectivamente, com a mesma mecânica acessível e o mesmo efeito de hover/focus dos cards de módulo;
  - preservar os títulos, ícones, descrições e regras de visibilidade existentes (`VITE_FEATURE_FILES`, `isAdmin`).

### Cards de vencimento

- Em `ExpirationCard`:
  - **remover** a prop/uso de `description` e o `CardDescription` correspondente, incluindo os textos passados em `DashboardPage` para RQS, Inspetores e Equipamentos;
  - manter o botão/link **“Abrir RQS” / “Abrir inspetores” / “Abrir equipamentos”** (o usuário pode continuar acessando a tabela por ele), bem como os itens de vencimento clicáveis e o `RecordDetailsModal` já existente;
  - manter a estrutura, contadores (“Vencem em até N dias”/“Vencidas”), listas e estados vazios inalterados.

### Hover/consistência

- O efeito de hover deve aparecer somente em cards realmente clicáveis (cards de módulo e atalhos), com `focus-visible` equivalente para navegação por teclado; evitar cursor/hover enganoso em partes não clicáveis dos cards de vencimento (os itens internos e o link continuam com seus próprios hovers).

## Fora de escopo

- Alterar itens de vencimento, `RecordDetailsModal`, consultas, API, `useDashboard` ou textos/regras de negócio dos buckets.
- Adicionar novos módulos/atalhos, badges de tendência, gráficos ou animações complexas.
- Alterar a sidebar, o header ou a Timeline.
- Persistir estado de hover/cards ou criar configuração de layout.

## Critérios de aceite

- [x] Clicar em qualquer ponto de um card de indicador por módulo abre `/modulos/{module.key}`; o botão “Abrir módulo” foi removido e o card ficou mais baixo/estreito conforme o layout de referência (título em caixa alta, número, “registros ativos”, ícone em tile à direita).
- [x] Os cards de Atalhos (Arquivos/Configurações conforme permissão/flag) são clicáveis por inteiro, sem o botão “Acessar →”, mantendo os destinos corretos.
- [x] Cards clicáveis têm hover e foco visível claros, navegação por teclado funciona e não há controles interativos aninhados.
- [x] `ExpirationCard` não renderiza mais descrição; o link “Abrir …”, os itens clicáveis e o modal de detalhes continuam funcionando, assim como loading/erro/estado vazio e ocultação de módulos desativados.
- [x] `npm run build`, `npm run lint`, Prettier e testes aplicáveis passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/DashboardPage.tsx` (cards de módulo, atalhos, remoção das descrições passadas a `ExpirationCard`, grid/esqueletos).
- `apps/web/src/components/ui/card.tsx` (apenas se necessário para suportar o card clicável/compacto sem quebrar outros usos).
- `CONTEXT.md`.
