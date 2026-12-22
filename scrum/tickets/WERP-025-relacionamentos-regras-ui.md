# WERP-025 — Relacionamentos e regras de negócio nos módulos

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-022, WERP-023, WERP-024
- **Bloqueia:** WERP-026, WERP-035
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 6 e 7, Fase 2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com mapeamento de relacionamentos, componentes criados e decisões de UX.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Melhorar a usabilidade dos módulos com vínculos: selects pesquisáveis de registros relacionados (via API Laravel, respeitando tenant e soft delete), exibição legível de referências na tabela e atalhos entre registros vinculados.

## Escopo

- Estender o formulário padrão (WERP-014) para suportar campos `reference` dinâmicos:
  - Buscar opções do módulo referenciado via endpoint Laravel de listagem (ex.: `GET /api/welders?search=...&pageSize=20`) com debounce/busca e exibir rótulo amigável (ex.: Soldador: nome + sinete; Projeto: código + nome; EPS: código + revisão).
  - Excluir registros deletados (já filtrados pela API) e manter valor atual ao editar (carregar opção selecionada mesmo fora da primeira página).
- Na `DataTable`/`ModulePage` (WERP-024), formatar colunas de referência com o rótulo amigável quando disponível (usar `include` da API ou cache por query) e permitir navegação/atalho para o registro relacionado quando simples.
- Aplicar regras de UX específicas do domínio:
  - RQS: vinculada a Soldador; mostrar status de vigência (vigente, vence em X dias, vencida) com badge.
  - EPS: vinculada a RQPS; IEIS: vinculada a EPS e Projeto; Juntas: Projeto, Soldador, EPS, Consumível, Equipamento; Inspeções: Junta e Inspetor.
  - Em Inspeções, permitir filtrar/selecionar junta exibindo código do projeto + junta.
- Tratar corretamente erros `422` do Laravel em selects de referência (ex.: registro inválido/de outro tenant).
- Manter acessibilidade e performance (não disparar dezenas de requisições por linha; usar cache/`include`).
- Documentar no `CONTEXT.md` o mapa de relacionamentos entre módulos.

## Fora de escopo

- Regras de workflow/aprovação (ex.: calcular status da junta a partir de inspeções) — avaliar em ticket futuro.
- Central de Arquivos (tickets 027+).
- Alertas por e-mail/cron (WERP-034).

## Critérios de aceite

- [x] Campos de referência carregam opções reais da API Laravel filtradas por tenant.
- [x] Tabelas exibem rótulos legíveis para referências e badges de vigência de RQS.
- [x] Formulários de RQS/EPS/IEIS/Juntas/Inspeções permitem selecionar vínculos corretamente.
- [x] Nenhuma regressão nos CRUDs existentes.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/forms/*`, `apps/web/src/components/data-table/*`, `apps/web/src/hooks/*`, `apps/web/src/lib/module-endpoints.ts`, `packages/shared-types` (metadados de referência se necessário), `CONTEXT.md`.
