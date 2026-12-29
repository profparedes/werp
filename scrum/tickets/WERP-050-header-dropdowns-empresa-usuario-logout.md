# WERP-050 — Header: dropdown de informações da empresa e do usuário e confirmação de logout

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-010, WERP-011
- **Bloqueia:** —
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) usando os dados já retornados por `GET /api/auth/me` (`AuthTenant`/`AuthUser`); não altere backend, migrations, recursos da API ou `packages/shared-types`.
- Preserve o layout responsivo do `AppHeader`, o botão de menu mobile, o bloco atual de tenant/usuário e o fluxo centralizado de logout (`signOut()` + navegação para `/entrar` com `replace`).
- Preserve acessibilidade (botões reais, `aria-expanded`/`aria-controls`, fechamento por clique fora/`Esc`, retorno de foco, foco visível, labels pt-BR) e não introduza dependências novas sem necessidade (o projeto não possui Radix Dropdown/Popover; pode seguir o padrão de dropdown controlado de `DataTableColumnVisibility`).
- Ao finalizar, **atualize `CONTEXT.md`** com os triggers, campos exibidos, comportamento de fechamento, confirmação de logout, limitações (ex.: campos ausentes no contrato atual) e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Ao clicar no bloco/ícone da empresa no header, exibir um dropdown com informações detalhadas da empresa; ao clicar no avatar/nome do usuário (ex.: “MS”), exibir um dropdown com informações detalhadas da pessoa; e exigir confirmação em modal antes de sair da conta, em vez de encerrar a sessão imediatamente.

## Escopo

### Dropdown da empresa

- Transformar o bloco atual da empresa (`Building2` + textos “Empresa”/nome) em um `<button type="button">` acionável (incluindo o ícone no mobile, onde o texto pode estar truncado/oculto), com `aria-haspopup`, `aria-expanded`, `aria-controls`, foco visível, cursor de clique e indicador discreto de abertura (ex.: `ChevronDown`).
- Ao abrir, mostrar um painel/dropdown ancorado próximo ao gatilho (sem estourar a viewport em mobile; largura máxima com `max-w-[calc(100vw-2rem)]`) contendo os dados disponíveis do `tenant`:
  - **Empresa/Nome** (`tenant.name`);
  - **CNPJ** formatado (ex.: `00.000.000/0000-00`) ou “Não informado” quando `cnpj` for `null`/vazio;
  - **Plano** (exibição amigável do valor de `plan`, com fallback para o valor bruto);
  - **Armazenamento** (uso/cota formatados a partir de `storage_used_bytes`/`storage_limit_bytes`, reutilizando helper de bytes existente se aplicável);
  - demais campos reais úteis do contrato atual, se fizer sentido (ex.: ID/desde), sem inventar dados.
- **Observação de contrato:** `AuthTenant` não possui campo `unit`/“unidade” hoje. Não criar migration nem inventar valor; documentar no `CONTEXT.md` que “unidade” não está disponível no contrato atual e exibir somente os campos reais existentes (CNPJ, plano, armazenamento etc.).

### Dropdown do usuário

- Transformar o bloco do usuário (avatar com iniciais + nome/perfil) em um `<button type="button">` acionável, mantendo o avatar `getInitials` e o texto acessível no mobile (`sr-only` quando o nome visual estiver oculto); incluir `aria-haspopup`, `aria-expanded`, `aria-controls`, foco visível e indicador de abertura.
- Ao abrir, mostrar um painel/dropdown com informações detalhadas do `user`:
  - **Nome** completo;
  - **E-mail** (`user.email`);
  - **Cargo/Perfil** via `roleLabel(user.role)` (Administrador/Engenheiro/Inspetor/Visualizador);
  - **Status** (`Ativo`/`Inativo` conforme `user.is_active`);
  - **Membro desde** (`created_at` formatado em pt-BR, ou “—” quando nulo);
  - opcionalmente **Empresa** (`tenant.name`) para contexto.
- Layout do painel em lista de rótulo/valor (`<dl>`/`<dt>`/`<dd>` ou equivalente), textos longos com quebra/truncamento seguro, sem overflow em mobile.

### Comportamento dos dropdowns

- Apenas um dropdown aberto por vez (abrir um fecha o outro); clicar no gatilho alterna abrir/fechar; clique fora, `Esc` ou interação com outra área fecha o painel e devolve o foco ao gatilho (quando fechado por `Esc`).
- Painéis puramente informativos (sem ações de negócio/edição); não bloquear o restante da página como um modal; z-index acima do header/conteúdo e abaixo de modais/drawers existentes.
- Não interferir no botão de menu mobile (`lg:hidden`) nem no botão `Sair`.

### Confirmação de logout

- O botão **“Sair”** do header deixa de chamar `signOut()` diretamente e passa a abrir um **modal de confirmação** (usar `Dialog`/Shadcn existente):
  - título ex.: “Sair da conta?” e descrição explicando que será necessário entrar novamente;
  - ações “Cancelar” (fecha sem encerrar a sessão) e “Sair” (confirma);
  - somente ao confirmar chamar `handleSignOut`/`signOut()`, exibindo loading no botão de confirmação (“Saindo...”/spinner) e desabilitando Cancelar/X/`Esc`/backdrop enquanto o logout está em andamento;
  - em sucesso (ou falha de rede, como já acontece no `signOut`), limpar sessão/cache, fechar o modal e navegar para `/entrar` com `replace`;
  - fechar dropdowns abertos ao abrir o modal; ao cancelar, retornar foco ao botão “Sair” (comportamento Radix).
- Preservar o texto/aria-label atuais do botão “Sair” e o comportamento em mobile.

## Fora de escopo

- Alterar `/api/auth/me`, `/api/auth/logout`, `TenantResource`/`UserResource`, schema ou adicionar campo “unidade” ao tenant.
- Tela de perfil, edição de dados do usuário/empresa, troca de senha, seletor de tenant ou múltiplos tenants.
- Alterar a sidebar, Dashboard, Timeline ou permissões.
- Criar sistema global de dropdown/popover para outros pontos do app além do necessário para o header.

## Critérios de aceite

- [x] Clicar no bloco/ícone da empresa abre/fecha um dropdown acessível com o nome, CNPJ formatado (ou “Não informado”), plano e armazenamento (e demais dados reais disponíveis), sem overflow em mobile.
- [x] Clicar no avatar/nome do usuário abre/fecha um dropdown acessível com nome, e-mail, cargo/perfil, status e “membro desde” (e dados disponíveis do contrato), mantendo avatar/iniciais e comportamento mobile.
- [x] Os dropdowns fecham por clique fora/`Esc`/abertura do outro, gerenciam foco e não quebram o layout do header; nenhum dado fictício é exibido.
- [x] Clicar em “Sair” abre modal de confirmação; “Cancelar”/`Esc`/backdrop mantêm a sessão; somente “Sair” confirma e encerra a sessão, com loading e navegação para `/entrar`.
- [x] `npm run build`, `npm run lint`, Prettier e testes aplicáveis passam; `CONTEXT.md` atualizado (incluindo a ausência de “unidade” no contrato atual).

## Arquivos/áreas esperadas

- `apps/web/src/components/layout/AppHeader.tsx` (gatilhos, dropdowns, estado do modal de confirmação/logout).
- Componente auxiliar de dropdown informativo em `apps/web/src/components/layout/` ou `components/ui/`, se extraído.
- `apps/web/src/lib/labels.ts` ou novo helper em `apps/web/src/lib/` para formatação de CNPJ/plano/data (se extraído, com teste unitário em `apps/web/tests/`).
- `CONTEXT.md`.
