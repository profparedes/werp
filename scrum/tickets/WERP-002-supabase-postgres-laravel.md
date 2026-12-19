# WERP-002 — Configuração do PostgreSQL do Supabase e ambiente de dados no Laravel

- **Fase:** 1 — Fundação
- **Depende de:** WERP-001
- **Bloqueia:** WERP-003, WERP-018, WERP-036
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 5.1 e 5.4).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com decisões (pooler, SSL, roles), variáveis e comandos.
- Execute as validações aplicáveis (`php artisan test`, Pint) e registre o resultado.

## Objetivo

Preparar o Laravel para conectar ao PostgreSQL do Supabase (ou Neon) com credenciais separadas para runtime e migrations, validando a conexão sem criar ainda tabelas de negócio.

## Escopo

- Adicionar/ajustar variáveis de ambiente em `apps/api/.env.example`:
  - `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SSLMODE=require` (ou opções equivalentes do PDO pgsql).
  - Credencial de runtime (`DB_*`) e credencial de migrations (`DB_MIGRATION_*`) — documentar como executar migrations com a role proprietária (ex.: config de conexão `pgsql_migration` em `config/database.php` ou comando/script documentado).
  - Observação sobre Session Pooler vs Transaction Pooler do Supabase (preferir Session Pooler/5432 ou conexão direta para migrations; documentar limitação de prepared statements do transaction pooler).
- Revisar `config/database.php` e garantir conexão `pgsql` compatível com Supabase (SSL, search_path `public`, timezone UTC).
- Criar comando Artisan de diagnóstico simples (ex.: `php artisan werp:db-check`) que executa `select 1` e exibe a versão do PostgreSQL/role atual, sem expor segredos.
- Criar teste/verificação documentada de conexão (`php artisan werp:db-check`) e documentar no `CONTEXT.md` como provisionar o projeto gratuito no Supabase/Neon.
- Garantir que testes automatizados não dependam de banco externo por padrão (configurar `phpunit.xml` com sqlite em memória ou documentar estratégia para testes com Postgres/RLS).

## Fora de escopo

- Criar tabelas/migrations de negócio (WERP-003+).
- Configurar RLS/roles de banco (WERP-004).
- Storage de arquivos (WERP-028).

## Critérios de aceite

- [x] Variáveis de banco (runtime + migration) documentadas no `.env.example`.
- [x] `php artisan werp:db-check` conecta ao Postgres configurado e informa status sem vazar credenciais.
- [x] Estratégia de migrations com role proprietária documentada.
- [x] Testes não exigem banco externo por padrão (ou estratégia documentada).
- [x] Testes e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/config/database.php`, `apps/api/.env.example`, `apps/api/app/Console/Commands/*`, `apps/api/phpunit.xml`, `CONTEXT.md`.
