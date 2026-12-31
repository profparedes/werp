# Backlog WERP — Tickets de Desenvolvimento

Tickets pequenos e sequenciais, pensados para serem executados em solicitações separadas por agentes de IA.

**Stack:** Back-end **Laravel (PHP 8.3+)** + PostgreSQL **Supabase** + Laravel Sanctum + Storage S3-compatible; Front-end **React 19 + Vite + TypeScript** + Tailwind/Shadcn + TanStack + Zustand.

## Regras para todos os tickets

1. **Antes de iniciar:** ler sempre a versão mais recente de [`CONTEXT.md`](../../CONTEXT.md), o ticket atual e as seções relevantes de [`architecture.md`](../../architecture.md).
2. **Escopo:** implementar somente o que está no ticket; não antecipar tickets futuros.
3. **Ao finalizar:** atualizar `CONTEXT.md` com o que foi implementado, decisões, arquivos/endpoints, variáveis de ambiente, histórico e pendências.
4. **Validação:** executar as validações indicadas no ticket (`php artisan test`/Pint no back; `npm run build`/`npm run lint` no front) e registrar o resultado.

## Ordem recomendada

### Fase 1 — Fundação

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-001](./WERP-001-bootstrap-laravel-api.md) | Bootstrap do backend Laravel e padronização da API | — |
| [WERP-002](./WERP-002-supabase-postgres-laravel.md) | Configuração do PostgreSQL do Supabase e ambiente de dados no Laravel | 001 |
| [WERP-003](./WERP-003-migrations-models-nucleo.md) | Migrations e models do núcleo multi-tenant | 002 |
| [WERP-004](./WERP-004-rls-tenant-auditoria.md) | RLS, contexto de tenant, soft delete e auditoria no Laravel | 003 |
| [WERP-005](./WERP-005-autenticacao-sanctum.md) | Autenticação com Laravel Sanctum e endpoints /api/auth | 001, 003, 004 |
| [WERP-006](./WERP-006-catalogo-modulos-colunas.md) | Catálogo oficial de módulos e colunas no Laravel e contrato TS | 005 |
| [WERP-007](./WERP-007-api-configuracao-modulos.md) | API de configuração de módulos e colunas por tenant | 003, 004, 005, 006 |
| [WERP-008](./WERP-008-frontend-tailwind-shadcn.md) | Front-end: Tailwind CSS, Shadcn/UI e tokens visuais | — |
| [WERP-009](./WERP-009-frontend-infra-http.md) | Front-end: roteamento, TanStack Query, Zustand e cliente HTTP | 008 |
| [WERP-010](./WERP-010-frontend-login-sessao.md) | Front-end: login e guarda de sessão com Sanctum | 005, 009 |
| [WERP-011](./WERP-011-appshell-sidebar-header.md) | AppShell, sidebar dinâmica e header | 005, 007, 010 |
| [WERP-012](./WERP-012-pagina-configuracoes.md) | Página de Configurações de módulos e colunas | 006, 007, 011 |

### Fase 2 — Dados e CRUD

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-013](./WERP-013-data-table-generica.md) | Componente DataTable reutilizável | 006, 008 |
| [WERP-014](./WERP-014-formulario-crud-padrao.md) | Componente de formulário CRUD padrão | 006, 008, 009 |
| [WERP-015](./WERP-015-schema-cadastros-base.md) | Migrations e models dos cadastros base | 003, 004 |
| [WERP-016](./WERP-016-schema-documentos-tecnicos.md) | Migrations e models dos documentos técnicos | 015 |
| [WERP-017](./WERP-017-schema-rastreabilidade.md) | Migrations e models de rastreabilidade (juntas e inspeções) | 015, 016 |
| [WERP-018](./WERP-018-migrations-seed-demo.md) | Migrations aplicadas, seeders e dados de demonstração | 003, 004, 015, 016, 017 |
| [WERP-019](./WERP-019-motor-crud-api.md) | Camada base de CRUD na API Laravel | 004, 005, 006 |
| [WERP-020](./WERP-020-crud-empresas-projetos-soldadores.md) | CRUD API: Empresas, Projetos e Soldadores | 015, 019 |
| [WERP-021](./WERP-021-crud-inspetores-equipamentos-consumiveis.md) | CRUD API: Inspetores, Equipamentos e Consumíveis | 015, 019 |
| [WERP-022](./WERP-022-crud-documentos-tecnicos.md) | CRUD API: RQS, RQPS, EPS e IEIS | 016, 019, 020 |
| [WERP-023](./WERP-023-crud-juntas-inspecoes.md) | CRUD API: Juntas e Inspeções | 017, 019, 020, 021, 022 |
| [WERP-024](./WERP-024-module-page-generica.md) | ModulePage genérica para listagem e CRUD | 006, 007, 011, 013, 014, 020–023 |
| [WERP-025](./WERP-025-relacionamentos-regras-ui.md) | Relacionamentos e regras de negócio nos módulos | 022, 023, 024 |
| [WERP-026](./WERP-026-dashboard-indicadores.md) | Dashboard com indicadores e vencimentos | 007, 011, 020–023 |

### Fase 3 — Central de Arquivos

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-027](./WERP-027-schema-central-arquivos.md) | Migrations e models da Central de Arquivos | 003, 004 |
| [WERP-028](./WERP-028-object-storage-urls-assinadas.md) | Camada de Object Storage e URLs assinadas no Laravel | 001, 027 |
| [WERP-029](./WERP-029-api-central-arquivos.md) | API da Central de Arquivos e vínculos | 019, 027, 028 |
| [WERP-030](./WERP-030-pagina-central-arquivos.md) | Página Central de Arquivos (/arquivos) | 008, 011, 029 |
| [WERP-031](./WERP-031-anexos-linha-pdf-drawer.md) | Anexos nas linhas e PdfPreviewDrawer | 013, 024, 029 |
| [WERP-032](./WERP-032-navegacao-vinculado-a.md) | Navegação "Vinculado a" e vínculo bidirecional | 030, 031 |
| [WERP-033](./WERP-033-cota-exclusao-arquivos.md) | Cota de armazenamento e proteção de exclusão de arquivos em uso | 029, 032 |
| [WERP-038](./WERP-038-drag-drop-anexos-modal-pasta-modulo.md) | Drag-and-drop de arquivos no modal de cadastro e pasta automática por módulo | 024, 029, 030, 031, 033 |

### Fase 4 — Rastreabilidade, alertas e entrega

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-034](./WERP-034-alertas-vencimento-cron.md) | Alertas de vencimento (endpoint protegido + comando Artisan + cron GitHub Actions) | 004, 018, 019, 023, 026 |
| [WERP-035](./WERP-035-exportacao-data-book.md) | Exportação básica de Data Book por Projeto | 022, 023, 029, 031 |
| [WERP-036](./WERP-036-deploy-ci-observabilidade.md) | Deploy, CI/CD e observabilidade (Laravel + Vercel + Render) | 001, 010, 018, 028, 030 |
| [WERP-037](./WERP-037-polimento-demo-smoke.md) | Polimento final da demo e smoke test | 032, 033, 034, 035, 036, 038 |

### Fase 5 — Pós-MVP: Operacional, RQS e Juntas

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-039](./WERP-039-schema-operacional-rqs-juntas.md) | Schema aditivo: Operacional, identidade do soldador na RQS e vínculo da Junta com RQS | 038 |
| [WERP-040](./WERP-040-rqs-juntas-identidade-soldador.md) | Backend: RQS como cadastro de soldadores e Juntas vinculadas à RQS | 039 |
| [WERP-041](./WERP-041-operacional-api-remocao-soldadores.md) | Backend: módulo Operacional, substituição de Soldadores e limpeza do legado | 040 |
| [WERP-042](./WERP-042-frontend-operacional-rqs-juntas.md) | Front-end: contrato, rótulos e fluxos de Operacional, RQS e Juntas | 041 |

### Fase 6 — Pós-MVP: Modal de detalhes

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-043](./WERP-043-modal-detalhes-registro.md) | Modal reutilizável de detalhes do registro e abertura por referências | 042 |
| [WERP-044](./WERP-044-modal-detalhes-outras-navegacoes.md) | Modal de detalhes no Dashboard e na Central de Arquivos | 043 |

### Fase 7 — Pós-MVP: Timeline

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-045](./WERP-045-api-timeline.md) | API autenticada da Timeline de prazos | 044 |
| [WERP-046](./WERP-046-pagina-timeline.md) | Página Timeline no menu, abaixo do Dashboard | 045 |

### Fase 8 — Operacional (Pós-MVP)

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-047](./WERP-047-deploy-api-render-secrets-alertas.md) | Deploy da API no Render, secrets do GitHub e reativação do cron de alertas | 034, 036 |

> **WERP-047 está adiado temporariamente:** o workflow `Daily expiration alerts` foi desativado manualmente no GitHub em 2026-12-27 até a API ser publicada no Render; o ticket contém o passo a passo completo para retomar.

### Fase 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-048](./WERP-048-largura-padrao-redimensionamento-colunas.md) | DataTable: largura padrão das colunas e redimensionamento por arraste (somente em memória) | 013, 024, 046 |
| [WERP-049](./WERP-049-dashboard-cards-clicaveis-hover.md) | Dashboard: cards de módulos/atalhos clicáveis, hover e ajustes dos cards de vencimento | 026, 044 |
| [WERP-050](./WERP-050-header-dropdowns-empresa-usuario-logout.md) | Header: dropdown de informações da empresa e do usuário e confirmação de logout | 010, 011 |
| [WERP-051](./WERP-051-modal-formulario-header-fixo.md) | Modal de formulário: cabeçalho fixo ao rolar | 014, 038 |
| [WERP-052](./WERP-052-confirmacao-exclusao-digitar-deletar.md) | Confirmação de exclusão por digitação de “DELETAR” | 024 |
| [WERP-053](./WERP-053-exclusao-em-lote-tabelas.md) | Exclusão em lote (bulk delete) nas tabelas de módulos | 024, 048, 052 |

> A Fase 9 é toda de front-end (sem alterações de backend/migrations): **048, 049, 050, 051 e 052** podem ser executados em qualquer ordem; **053** depende de **048** e **052**. Sugestão de sequência: `WERP-048 → WERP-049 → WERP-050 → WERP-051 → WERP-052 → WERP-053`.

### Fase 10 — Pós-MVP: Internacionalização (pt-BR/en)

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-054](./WERP-054-fundacao-i18n-deteccao-ip-settings.md) | Fundação i18n no front-end: i18next, detecção por IP, persistência por usuário e seletor em Configurações | 049, 050, 051, 052, 053 |
| [WERP-055](./WERP-055-backend-api-localizacao-pt-en.md) | Backend/API: localização pt-BR/en por `Accept-Language` (catálogo, validação e mensagens) | 054 |
| [WERP-056](./WERP-056-frontend-i18n-dashboard-timeline-modulos.md) | Front-end i18n: Dashboard, Timeline e módulos/CRUD/modais | 054, 055 |
| [WERP-057](./WERP-057-frontend-i18n-arquivos-anexos-restante.md) | Front-end i18n: Central de Arquivos, anexos e mensagens/helpers restantes | 056 |

> A Fase 10 é **estritamente sequencial**: `WERP-054 → WERP-055 → WERP-056 → WERP-057`. Regras globais: apenas `pt-BR` e `en`; detecção automática por país do IP (`BR` → `pt-BR`; qualquer outro país/erro → `en`); preferência salva em `localStorage` por usuário (`werp.locale.<userId>`); escolha em Configurações acessível a todos os usuários autenticados (módulos/colunas continuam restritos a `admin`).

### Fase 11 — Pós-MVP: Ajustes de i18n, URLs e anexos

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-058](./WERP-058-idioma-salvar-atualizar-dados-traduzidos.md) | Idioma: salvar preferência com botão e atualizar dados traduzidos (sidebar/módulos) sem reload manual | 054, 055, 056, 057 |
| [WERP-059](./WERP-059-confirmacao-exclusao-delete-em-ingles.md) | Confirmação de exclusão: exigir “DELETE” quando o sistema estiver em inglês | 052, 053, 054, 056, 057 |
| [WERP-060](./WERP-060-urls-rotas-front-em-ingles.md) | URLs do front-end sempre em inglês por padrão (rotas canônicas, redirects legados e `/permissions`) | 009, 054, 057 |

> **058, 059 e 060** são independentes entre si e podem ser executados em qualquer ordem. **060** bloqueia a rota `/permissions` do menu Permissões (WERP-065).

### Fase 12 — Pós-MVP: Permissões e controle de acesso (EPIC)

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-061](./WERP-061-epic-sistema-permissoes-menu-permissoes.md) | **EPIC** — Sistema de permissões por usuário e menu “Permissões” acima de Configurações | 004, 005, 019, 054, 057, 060 |
| [WERP-062](./WERP-062-permissoes-schema-dominio.md) | Permissões: schema `user_permissions`, model e `PermissionService` (resolução/normalização/backfill) | 061 |
| [WERP-063](./WERP-063-permissoes-api-usuarios.md) | Permissões: API admin de perfis/permissões de usuários e permissões efetivas em login/`/auth/me` | 062 |
| [WERP-064](./WERP-064-permissoes-enforcement-backend.md) | Permissões: enforcement backend em Policies, arquivos/vínculos, Dashboard, Timeline, referências e Data Book | 063 |
| [WERP-065](./WERP-065-permissoes-front-contrato-menu-rota.md) | Permissões: contrato TS/helpers, estado de sessão, rota `/permissions` e item de menu acima de Configurações | 060, 063 |
| [WERP-066](./WERP-066-permissoes-pagina-admin.md) | Permissões: página admin com lista de perfis e matriz visualizar/criar/editar/deletar | 064, 065 |
| [WERP-067](./WERP-067-permissoes-enforcement-front.md) | Permissões: enforcement no front (menus, telas, CRUD, anexos, arquivos e tratamento de 403) | 064, 065, 066 |

> A Fase 12 é **estritamente sequencial**: `WERP-062 → WERP-063 → WERP-064 → WERP-065 → WERP-066 → WERP-067`, precedida pelo ticket guarda-chuva **061 (EPIC)**. O admin da empresa (`role = admin`) é o único que acessa o menu/rota `/permissions` e gerencia permissões dos demais usuários do mesmo tenant; a matriz cobre os 12 módulos + recurso `files` com ações `view`/`create`/`update`/`delete`; o servidor é a autoridade final e o backfill preserva o comportamento atual dos usuários existentes.

### Fase 13 — Pós-MVP: Anexos no formulário (picker e pasta existente)

| Ticket | Título | Depende de |
| --- | --- | --- |
| [WERP-068](./WERP-068-anexos-formulario-picker-pasta-existente.md) | Anexos no formulário de módulo: escolher da Central de Arquivos ou enviar do computador para pasta existente (remover drag-and-drop) | 029, 030, 031, 033, 038, 051, 057, 060 |

> **WERP-068** é front-end e não altera backend; recomenda-se executá-lo após **WERP-067** para reaproveitar os helpers de permissão de anexos (e após **WERP-060** para as rotas em inglês).

## Sequência pós-MVP

As fases 5–7 são **estritamente sequenciais**: cada ticket depende do anterior e deve ser executado em uma solicitação separada, na ordem `WERP-039 → WERP-040 → WERP-041 → WERP-042 → WERP-043 → WERP-044 → WERP-045 → WERP-046`. Nenhum ticket antecipa o escopo do seguinte. A Fase 10 (i18n) também é sequencial: `WERP-054 → WERP-055 → WERP-056 → WERP-057`. Na Fase 11, **058/059/060** são independentes; na Fase 12, seguir **061 (EPIC) → 062 → 063 → 064 → 065 → 066 → 067**; **068** (Fase 13) vem depois de 060/067.

## Sugestão de execução paralela (MVP)

> A sugestão abaixo vale apenas para o planejamento original do MVP (WERP-001 a WERP-038). Os tickets pós-MVP (WERP-039 a WERP-046) devem ser executados em sequência, conforme a seção anterior.

- **Trilha banco/Laravel:** 001 → 002 → 003 → 004 → 005 → 006 → 007 → 019 → 015–018 → 020–023.
- **Trilha front-end:** 008 → 009 → 010 → 013 → 014 (podem avançar em paralelo usando mocks até 011/024).
- **Central de Arquivos:** iniciar após 019 e 027; front depende de 011/013; WERP-038 (drag-and-drop no modal + pasta por módulo) após 024 e 029–031/033.
- **Entrega:** 036 pode ser preparado após 001/010/028/030 e finalizado antes de 037.
