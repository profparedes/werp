# WERP — Arquitetura Técnica (MVP)

Sistema ERP modular especializado no controle de qualidade, documentação técnica e rastreabilidade de processos de soldagem industrial (conforme práticas das normas **ASME IX, AWS D1.1 e ISO 3834**).

Diferente de sistemas genéricos que exigem que o cliente construa tabelas do zero, o WERP oferece um **catálogo de módulos pré-estruturados** do domínio de soldagem. Cada empresa ativa apenas os módulos que utiliza na sua operação, pode ocultar colunas opcionais para manter a interface limpa e conta com uma **Central de Arquivos** integrada para vincular certificados e laudos (PDF/imagens) diretamente às linhas das tabelas.

> **Objetivo desta arquitetura:** Entregar um sistema funcional, seguro, visualmente profissional e pronto para demonstração a investidores e primeiros clientes piloto com **custo inicial de R\$ 0/mês** (infraestrutura 100% em planos gratuitos).

## 1. Princípios de Design

1. **Relacional e Padronizado (Adeus JSONB dinâmico):** Como o cliente não cria tabelas nem colunas novas, o banco utiliza tabelas relacionais reais no PostgreSQL, modeladas com **Laravel Migrations e Eloquent**. Isso garante integridade referencial nativa (*Foreign Keys*), consultas rápidas, relatórios simples e menos da metade do tempo de desenvolvimento.

2. **Modularidade por Configuração:** Todas as empresas compartilham a mesma estrutura sólida de banco de dados, mas cada *tenant* controla quais módulos aparecem no seu menu e quais colunas opcionais ficam ocultas na interface. O catálogo oficial de módulos/colunas vive no backend Laravel e é exposto via API para o front-end.

3. **Multi-tenant com Defesa em Profundidade:** Todo registro possui `tenant_id`. O isolamento é aplicado na aplicação (contexto de tenant + global scopes do Eloquent) e reforçado no próprio PostgreSQL via **Row-Level Security (RLS)**, impedindo vazamento de dados entre empresas.

4. **Rastreabilidade e Auditoria (Soft Delete):** Registros de soldagem são evidências de qualidade. Exclusões no fluxo normal usam `deleted_at` (*soft delete* via Eloquent) e alterações críticas geram registro em `audit_log`.

5. **Acesso Bidirecional a Documentos:** Qualquer certificado ou laudo pode ser acessado tanto pela **Aba de Arquivos** (visão de pastas) quanto diretamente pela **linha da tabela** correspondente, abrindo em um visualizador lateral sem perder o contexto da tela.

6. **Validação no Servidor como Fonte de Verdade:** Regras de negócio e validação ficam nos **Form Requests/Services do Laravel**, retornando erros `422` estruturados. O front-end usa os metadados do catálogo para validação básica de UX e exibe os erros do servidor.

## 2. Stack Tecnológica (100% Gratuita no MVP)

A escolha das ferramentas prioriza **produtividade no domínio de ERP**, **baixo custo (R\$ 0)** e **facilidade de migração** quando o projeto captar investimento e escalar.

| Camada | Ferramenta Escolhida | Hospedagem Gratuita (MVP) | Por que escolher? |
| ----- | ----- | ----- | ----- |
| **Back-end** | **PHP 8.3+ + Laravel** (última versão estável) — API REST em `routes/api.php` | **Render** (Free Tier, via Docker) | Framework maduro para ERPs: Eloquent, Form Requests, Policies, SoftDeletes, Scheduler, filas com driver database, validação e testes nativos. |
| **Front-end** | React 19 + TypeScript + Vite | **Vercel** ou **Cloudflare Pages** (Grátis) | Deploy automático via Git, HTTPS nativo e performance excelente. |
| **UI & Tabelas** | Tailwind CSS + Shadcn/UI + TanStack Table (v8) | — | Visual moderno de nível corporativo (ótimo para investidores). TanStack Table já possui `columnVisibility` nativo para ocultar colunas. |
| **Estado & Cache** | TanStack Query + Zustand + React Router | — | Query gerencia cache de dados da API; Zustand controla estado de UI (drawers empilháveis, sidebar); Router organiza as telas. |
| **ORM / Banco** | **Eloquent + Laravel Migrations** + PostgreSQL 16 | **Supabase** ou **Neon** (Grátis - 500 MB) | PostgreSQL real gerenciado, sem exigir cartão de crédito. Migrations versionadas em PHP e models tipados com casts/relacionamentos. |
| **Autenticação** | **Laravel Sanctum** (tokens Bearer; senhas com hash) | — | Autenticação nativa do Laravel, simples para API SPA separada, sem custo e com suporte a revogação de tokens. O Supabase Auth não é usado no MVP. |
| **Arquivos (PDFs)** | Laravel Filesystem (S3-compatible) + URLs assinadas | **Supabase Storage** (1 GB grátis, S3-compatible) ou **Cloudflare R2** (10 GB grátis, egress zero) | Upload direto do navegador via URL assinada (*presigned URL*) sem sobrecarregar o servidor PHP. |
| **Jobs / Alertas** | Endpoint protegido + comando Artisan / Scheduler + Cron | **GitHub Actions** (Grátis) | Elimina a necessidade de manter Redis + fila dedicada no MVP. Um workflow diário chama o endpoint protegido para gerar alertas de vencimento. |
| **Observabilidade** | Logs JSON do Laravel (Monolog) + Sentry (`sentry-laravel` / `@sentry/react`) | **Sentry** (Free Tier) | Captura erros automaticamente em produção durante testes e demos. |
| **Qualidade** | PHPUnit/Pest (Laravel) + Laravel Pint | — | Testes de feature na API e padronização de código PHP. |

> **Nota sobre hospedagem:** o Render free tier hiberna a API após período sem uso; basta abrir o app 1 minuto antes de uma demo. O Laravel é implantado em container Docker (PHP-FPM/Nginx ou servidor embutido via supervisor), com health check em `GET /api/health`.

## 3. Estrutura do Monorepo

O front-end usa **npm workspaces**; o back-end Laravel usa **Composer** dentro de `apps/api` e **não é um workspace npm**. O pacote `packages/shared-types` contém apenas tipos TypeScript do contrato consumido pelo front-end (o catálogo oficial e as regras de negócio vivem no Laravel).

```text
werp/
├── .github/
│   └── workflows/
│       ├── ci.yml                    # Lint, testes e build em push/PR
│       └── daily-alerts.yml          # Cron diário gratuito para checar vencimentos
├── apps/
│   ├── api/                          # Back-end Laravel (PHP 8.3+)
│   │   ├── app/
│   │   │   ├── Enums/                # Enums de domínio (UserRole, status etc.)
│   │   │   ├── Http/
│   │   │   │   ├── Controllers/Api/  # Controllers REST por módulo
│   │   │   │   ├── Middleware/       # ResolveTenant, ForceJsonResponse etc.
│   │   │   │   ├── Requests/         # Form Requests (validação)
│   │   │   │   └── Resources/        # API Resources (serialização)
│   │   │   ├── Models/               # Models Eloquent (UUID, SoftDeletes, casts)
│   │   │   ├── Policies/             # Autorização por perfil/módulo
│   │   │   ├── Services/             # TenantContext, AuditService, StorageService, DataBook
│   │   │   └── Support/Catalog/      # Catálogo oficial dos 12 módulos e colunas
│   │   ├── config/
│   │   ├── database/
│   │   │   ├── migrations/           # Migrations + policies RLS
│   │   │   ├── seeders/              # Seed da empresa modelo de demonstração
│   │   │   └── factories/
│   │   ├── routes/api.php            # Rotas REST com prefixo /api
│   │   ├── tests/                    # Testes de feature/unit
│   │   ├── Dockerfile                # Imagem de produção para Render
│   │   ├── composer.json
│   │   └── artisan
│   └── web/                          # Front-end (React 19 + Vite + Tailwind + Shadcn/UI)
│       ├── src/
│       │   ├── components/
│       │   │   ├── ui/               # Componentes base do Shadcn/UI
│       │   │   ├── layout/           # AppShell, Sidebar dinâmica, Header
│       │   │   ├── data-table/       # DataTable genérica (TanStack Table)
│       │   │   ├── forms/            # Formulário CRUD padrão
│       │   │   └── files/            # FileExplorer, FilePickerModal, PdfPreviewDrawer
│       │   ├── pages/
│       │   │   ├── DashboardPage.tsx
│       │   │   ├── ModulePage.tsx    # Tela padrão de listagem/CRUD dos módulos
│       │   │   ├── FilesPage.tsx     # Central de Arquivos (/arquivos)
│       │   │   ├── SettingsPage.tsx  # Ativar/desativar módulos e ocultar colunas
│       │   │   └── LoginPage.tsx
│       │   ├── hooks/                # Hooks do TanStack Query
│       │   ├── lib/                  # Cliente HTTP, endpoints, utilitários
│       │   ├── store/                # Zustand (sessão, drawer stack, sidebar)
│       │   └── main.tsx
│       ├── index.html
│       └── package.json
├── packages/
│   └── shared-types/                 # Tipos TS do contrato da API (uso exclusivo do front)
├── scrum/tickets/                    # Backlog WERP-NNN
├── package.json                      # Scripts do front-end e lint/format globais
├── tsconfig.base.json
├── CONTEXT.md                        # Contexto atualizado a cada ticket
└── architecture.md
```

## 4. Catálogo de Módulos Pré-Definidos

O sistema nasce com os módulos essenciais da soldagem industrial já prontos. O administrador da empresa apenas liga/desliga os módulos desejados.

1. **Empresas** (Clientes, Fornecedores e Parceiros)
2. **Projetos / Ordens de Serviço (OS)** (Obras, contratos e escopos para geração de Data Book)
3. **Soldadores** (Cadastro base: nome, matrícula, sinete, status)
4. **RQS — Qualificação de Soldadores** (Vinculado ao Soldador; processo, posição, faixa de espessura, data de validade)
5. **Inspetores** (Cadastro, modalidade/nível de certificação e validade)
6. **Equipamentos** (Máquinas de solda, estufas, instrumentos, nº de série e validade de calibração)
7. **Consumíveis** (Eletrodos, arames, gases, classificação AWS, número de lote e certificado)
8. **RQPS** (*Registro da Qualificação de Procedimento de Soldagem*)
9. **EPS** (*Especificação de Procedimento de Soldagem*, vinculada à RQPS)
10. **IEIS** (*Instrução de Execução e Inspeção de Soldagem*, vinculada à EPS e ao Projeto)
11. **Juntas / Mapa de Solda** (Coração da rastreabilidade: vincula Projeto, Junta, Soldador, EPS, Consumível e Equipamento)
12. **Inspeções / END** (Laudos de EVS, LP, PM, US, RX vinculados à Junta e ao Inspetor)

O catálogo é definido em PHP (`app/Support/Catalog`) com chaves, labels, tipos de coluna, obrigatoriedade (não ocultável), opções, referências entre módulos e colunas opcionais ocultáveis. A API expõe `GET /api/catalog` e `GET /api/settings/modules` para o front-end montar sidebar, tabelas e formulários.

## 5. Modelo de Dados (PostgreSQL)

### 5.1 Tabelas de Núcleo (Multi-tenant e Configuração)

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- 1. Empresas usuárias do SaaS (Tenants)
CREATE TABLE tenants (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name VARCHAR(150) NOT NULL,
    cnpj VARCHAR(20),
    plan VARCHAR(50) NOT NULL DEFAULT 'mvp',
    storage_limit_bytes BIGINT NOT NULL DEFAULT 1073741824, -- 1GB no MVP
    storage_used_bytes BIGINT NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- 2. Usuários e Perfis (login via Laravel Sanctum)
CREATE TABLE users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,             -- hash bcrypt/argon2
    role VARCHAR(30) NOT NULL CHECK (role IN ('admin', 'engineer', 'inspector', 'viewer')),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    remember_token VARCHAR(100),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- 3. Controle de Módulos Ativos e Colunas Ocultas por Tenant
CREATE TABLE tenant_module_settings (
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    module_key VARCHAR(50) NOT NULL,             -- ex: 'welders', 'rqs', 'eps', 'ieis', 'joints'
    is_enabled BOOLEAN NOT NULL DEFAULT TRUE,
    hidden_columns TEXT[] NOT NULL DEFAULT '{}', -- colunas opcionais ocultadas pelo cliente
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (tenant_id, module_key)
);
```

Além disso, o Laravel Sanctum cria `personal_access_tokens` com chave UUID (`tokenable_id UUID`) para emissão/revogação de tokens Bearer.

### 5.2 Exemplo de Tabelas de Negócio (Relacionais Reais)

Todas as tabelas de domínio seguem o mesmo padrão: `id` UUID, `tenant_id`, colunas técnicas tipadas, `deleted_at` (soft delete via Eloquent), `created_at` e `updated_at`.

```sql
-- Exemplo: Soldadores
CREATE TABLE welders (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    sinete VARCHAR(30) NOT NULL,               -- Identificação gravada na solda
    registration_code VARCHAR(50),             -- Matrícula (pode ser ocultada)
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    notes TEXT,                                -- Opcional (pode ser ocultada)
    deleted_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (tenant_id, sinete)
);

-- Exemplo: RQS (Qualificações vinculadas ao Soldador)
CREATE TABLE rqs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    welder_id UUID NOT NULL REFERENCES welders(id) ON DELETE RESTRICT,
    code VARCHAR(80) NOT NULL,                 -- Ex: RQS-001/2026
    process VARCHAR(50) NOT NULL,              -- TIG, MIG/MAG, ER, etc.
    standard VARCHAR(50),                      -- ASME IX, AWS D1.1
    issue_date DATE NOT NULL,
    expiration_date DATE NOT NULL,             -- Usado para alertas automáticos
    deleted_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (tenant_id, code)
);
```

*(O mesmo padrão se aplica a `companies`, `projects`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints` e `inspections`.)*

### 5.3 Central de Arquivos e Vínculo Bidirecional

```sql
-- Pastas recursivas da aba "Arquivos"
CREATE TABLE folders (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    parent_id UUID REFERENCES folders(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (tenant_id, parent_id, name)
);

-- Metadados dos arquivos armazenados no Supabase Storage / R2
CREATE TABLE files (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    folder_id UUID REFERENCES folders(id) ON DELETE SET NULL,
    name VARCHAR(255) NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,          -- tenants/{tenant_id}/{uuid}.pdf
    mime_type VARCHAR(100) NOT NULL,
    size_bytes BIGINT NOT NULL,
    deleted_at TIMESTAMPTZ,
    uploaded_by UUID REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Vínculo Polimórfico (Conecta qualquer arquivo a qualquer linha de tabela)
CREATE TABLE file_links (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    file_id UUID NOT NULL REFERENCES files(id) ON DELETE RESTRICT, -- Impede apagar arquivo em uso
    entity_type VARCHAR(50) NOT NULL,          -- 'rqs' | 'eps' | 'equipment' | 'joint' | ...
    entity_id UUID NOT NULL,                   -- ID da linha correspondente
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (file_id, entity_type, entity_id)
);
CREATE INDEX idx_file_links_entity ON file_links(tenant_id, entity_type, entity_id);
CREATE INDEX idx_file_links_file ON file_links(file_id);

-- Trilha de Auditoria
CREATE TABLE audit_log (
    id BIGSERIAL PRIMARY KEY,
    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    user_id UUID REFERENCES users(id),
    entity_type VARCHAR(50) NOT NULL,
    entity_id UUID,
    action VARCHAR(20) NOT NULL,               -- 'create' | 'update' | 'delete' | job
    diff JSONB,                                -- { before, after, meta }
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_audit_log_entity ON audit_log(tenant_id, entity_type, entity_id);
```

### 5.4 RLS e Contexto de Tenant

O isolamento usa duas camadas:

1. **Aplicação (Laravel):** `TenantContext` mantém o tenant autenticado; trait/global scope `BelongsToTenant` filtra consultas e preenche `tenant_id` em criações.
2. **PostgreSQL (RLS):** a role de runtime da aplicação (`werp_app`) não é dona das tabelas e não possui `BYPASSRLS`. As policies usam:

```sql
USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::uuid)
```

Antes de cada request autenticada (e em jobs por tenant), o Laravel executa `set_config('app.current_tenant_id', :tenant_id, true)` dentro da transação/escopo da operação. As migrations são executadas por uma role proprietária (credencial separada `DB_MIGRATION_*` ou execução controlada no Supabase). Para o login (antes de existir tenant), usa-se uma função `SECURITY DEFINER` restrita que retorna apenas os dados necessários de autenticação por e-mail.

## 6. Como Funcionam os Fluxos Principais

### 6.1 Autenticação e Sessão

* Usuário faz login em `POST /api/auth/login` com e-mail/senha; o Laravel valida via função de lookup de auth + `Hash::check`, verifica `is_active` e emite um token Bearer do Sanctum.
* O front-end armazena o token e envia `Authorization: Bearer <token>` no cliente HTTP. `GET /api/auth/me` retorna usuário, perfil e tenant.
* Rotas da API são protegidas por `auth:sanctum`; o middleware de tenant resolve o `tenant_id` do usuário autenticado e abre o `TenantContext`.
* Autorização por perfil é feita com Laravel Policies/Gates (`admin`, `engineer`, `inspector`, `viewer`).

### 6.2 Ocultação de Colunas e Módulos

* O catálogo oficial de módulos/colunas está no backend Laravel (`app/Support/Catalog`), definindo tipos, colunas **obrigatórias** (não ocultáveis, ex.: `Sinete`, `Código da EPS`) e **opcionais**.
* Ao carregar a tela, o front-end busca `GET /api/settings/modules` (que mescla catálogo + `tenant_module_settings`):
  * **Sidebar:** renderiza apenas os módulos com `is_enabled = true`.
  * **Tabela (TanStack Table):** passa `hidden_columns` diretamente para `columnVisibility`.
  * **Formulário:** omite campos presentes em `hidden_columns`.
* O front-end valida campos obrigatórios básicos usando os metadados do catálogo; a validação completa e as regras de negócio ficam nos Form Requests do Laravel, com erros `422` mapeados para os campos do formulário.

### 6.3 Acesso Duplo aos Arquivos

* **Pela Linha da Tabela:** cada linha exibe um ícone de clipe/PDF com a contagem de anexos obtida de `file_links`. Ao clicar, abre o painel de anexos e o `PdfPreviewDrawer` (gaveta lateral) usando uma URL assinada temporária (expira em 15 min) gerada pela API via Laravel Storage. Também permite anexar um arquivo novo ou escolher um já existente na Central de Arquivos.
* **Pelo Modal de Cadastro/Edição:** o botão contextual `+ <Singular>` de cada tabela abre o `ModuleFormDialog` com os mesmos campos visíveis da tabela e uma área de drag-and-drop. O usuário pode arrastar arquivos do computador (enviados via URL assinada e armazenados automaticamente na pasta raiz do módulo na Central de Arquivos, ex.: `Soldadores`) ou arquivos já existentes de `/arquivos` (vinculados sem reenvio e movidos para a pasta do módulo quando necessário). A pasta do módulo é criada de forma idempotente por tenant (`WERP-038`).
* **Pela Aba de Arquivos (`/arquivos`):** o usuário navega pelas pastas, faz upload em lote de certificados (upload direto via URL assinada) e, ao selecionar um arquivo, visualiza a seção **"Vinculado a"** (consultando `file_links`) com atalhos diretos para abrir o registro correspondente.

### 6.4 Alertas e Data Book

* Um workflow diário do GitHub Actions chama `POST /api/jobs/expiration-alerts` com segredo no header; o Laravel executa o serviço de verificação de vencimentos (RQS, certificados de inspetores e calibração de equipamentos), registra em `audit_log` e retorna um resumo. O mesmo serviço é exposto por um comando Artisan para execução local/manual.
* A exportação de Data Book de um Projeto é gerada sob demanda por um controller/service Laravel (PDF-resumo + pacote ZIP com PDFs vinculados ou índice com links assinados), respeitando os limites de memória/tempo do Render free tier.

## 7. Roadmap de Desenvolvimento (Foco em Apresentação para Investidores)

A meta é ter um produto **navegável, bonito e com dados reais de demonstração** o mais rápido possível.

### Fase 1 — Fundação & Navegação (Semanas 1–2)

* Bootstrap do Laravel em `apps/api`, conexão com PostgreSQL do Supabase/Neon, Sanctum, RLS e CORS.
* Catálogo de módulos no Laravel, endpoints de **Configuração de Módulos** (ligar/desligar módulos e escolher colunas ocultas) e autenticação no front-end.
* Layout principal (`AppShell`, Sidebar dinâmica, Dashboard com cards de resumo).
* Seed de uma **empresa modelo de demonstração** (dados fictícios realistas de soldadores, EPS, consumíveis e juntas) para facilitar pitches.

### Fase 2 — CRUD dos Módulos Principais (Semanas 3–4)

* Componente reutilizável de tabela (`DataTable` com TanStack Table, busca, filtros e ocultação de colunas) e formulários com metadados do catálogo + tratamento de erros Laravel.
* Implementação dos módulos prioritários em Laravel (Controllers, Form Requests, Resources, Policies) e telas no React: **Empresas, Projetos/OS, Soldadores, RQS, Inspetores, Equipamentos, Consumíveis, RQPS, EPS, IEIS, Juntas e Inspeções**.
* Registro automático em `audit_log` nas operações de escrita.

### Fase 3 — Central de Arquivos Bidirecional (Semana 5)

* Integração com Supabase Storage / Cloudflare R2 via Laravel Filesystem S3 e *presigned URLs*.
* Tela `/arquivos` com árvore de pastas, upload e controle de cota.
* Vínculo de arquivos às linhas das tabelas (`file_links`) + visualizador lateral de PDF (`PdfPreviewDrawer`).
* Drag-and-drop de arquivos no modal de criação/edição dos módulos (do computador ou da Central de Arquivos), com pasta raiz automática por módulo (`WERP-038`).

### Fase 4 — Rastreabilidade & Diferenciais de Venda (Semana 6)

* Módulos de **Juntas (Mapa de Solda)** e **Inspeções (END)** conectando Soldador + EPS + Consumível + Laudo PDF.
* **Alertas de Vencimento:** Dashboard destacando RQS de soldadores e calibrações de equipamentos próximos do vencimento (alimentado por endpoint protegido + cron gratuito no GitHub Actions).
* **Exportação básica de relatório / Data Book** (lista de documentos vinculados a um Projeto/OS) para fechar o ciclo de demonstração comercial.
* Deploy em produção (Render Docker + Vercel), CI no GitHub Actions e observabilidade.

## 8. Plano de Evolução (Pós-Investimento)

Quando o WERP conquistar os primeiros clientes pagantes, a arquitetura permite evoluir sem reescrever o sistema:

1. **Upgrade de Infra:** Migrar a API do plano gratuito do Render para instância dedicada (sem *cold start*) e ativar backups diários automatizados no PostgreSQL.
2. **Fila Assíncrona:** Adicionar Redis + Laravel Horizon/Queue apenas quando houver demanda pesada de geração de Data Books em ZIP com centenas de PDFs e importação em massa de planilhas Excel.
3. **Permissões Granulares:** Evoluir as Laravel Policies/Gates para controle de acesso por módulo e por perfil (ex.: Inspetor edita apenas Inspeções/IEIS, Engenheiro edita EPS/RQPS).
4. **Armazenamento e Escala:** Migrar para Storage pago/maior e avaliar CDN/processamento assíncrono de PDFs.
5. **Painel Administrativo Interno (opcional):** Avaliar Filament ou painel próprio para operação interna do SaaS, sem alterar a API pública consumida pelo front-end.
