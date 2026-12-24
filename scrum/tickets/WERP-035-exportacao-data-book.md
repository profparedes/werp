# WERP-035 — Exportação básica de Data Book por Projeto

- **Fase:** 4 — Rastreabilidade, alertas e entrega
- **Depende de:** WERP-022, WERP-023, WERP-029, WERP-031
- **Bloqueia:** WERP-037
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 1, 6.3, 6.4, 7 Fase 4 e 8).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com formato de exportação, endpoints, bibliotecas usadas, limitações e como testar.
- Execute `php artisan test`, Pint, `npm run build` e `npm run lint` (conforme arquivos alterados) e registre o resultado.

## Objetivo

Entregar uma exportação básica de Data Book de um Projeto/OS no Laravel, consolidando os documentos e registros vinculados (IEIS, EPS, RQPS, RQS, juntas, inspeções e arquivos PDF) em um pacote baixável para demonstração comercial.

## Escopo

- Criar endpoint autenticado Laravel (ex.: `GET /api/projects/{id}/data-book` ou `POST /api/projects/{id}/data-book/export`) que:
  - Valida projeto do tenant e não deletado.
  - Reúne dados do projeto: empresa, IEIS vinculadas, EPS/RQPS relacionados, juntas do projeto com soldadores/EPS/consumíveis/equipamentos, inspeções e arquivos vinculados a esses registros (via `file_links`).
  - Gera um pacote: escolher abordagem simples e viável no Render free tier — ex.: PDF-resumo/índice gerado no servidor (ex.: `barryvdh/laravel-dompdf`) + ZIP (`ZipArchive`) com os PDFs vinculados baixados do storage ou um índice com links assinados temporários. Documentar claramente a escolha e limitações (arquivos grandes/muitos PDFs podem exigir fila/Redis pós-investimento).
  - Inclui checklist de pendências (ex.: RQS vencida, inspeção reprovada/pendente, documento obrigatório sem anexo) para destacar valor.
- Gerar links assinados temporários (via `StorageService`) para os PDFs referenciados, sem expor credenciais.
- Registrar exportação em `audit_log` (se aplicável).
- Criar botão "Exportar Data Book" na página do módulo `projects` (ou ação de linha) no front-end com feedback de loading/erro e download do arquivo/pacote (lidar com blob/stream da API e erro de autenticação).
- Considerar limite de tamanho/tempo do Render free tier; se necessário, limitar quantidade de arquivos e informar na UI.
- Criar testes de feature para o endpoint (acesso negado a projeto de outro tenant, conteúdo/checklist do Data Book, projeto sem vínculos).

## Fora de escopo

- Geração assíncrona com Redis/BullMQ/Horizon (pós-investimento, conforme `architecture.md` seção 8).
- Editor de templates de relatório.
- Assinatura digital de PDFs.

## Critérios de aceite

- [x] Projeto com dados do seed gera Data Book coerente com seus vínculos.
- [x] Acesso a projeto de outro tenant é negado.
- [x] Pendências relevantes são listadas no pacote/índice.
- [x] Ação de exportação funciona na UI com feedback.
- [x] Limitações documentadas no `CONTEXT.md`.
- [x] Testes, Pint, build e lint passam conforme aplicável.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/DataBookController.php`, `apps/api/app/Services/DataBookService.php` (ou similar), `apps/api/composer.json` (biblioteca de PDF se usada), `apps/api/routes/api.php`, `apps/api/tests/**`, `apps/web/src/pages/ModulePage.tsx` ou componente de ação específico, `apps/web/src/hooks/useProjects.ts`, `CONTEXT.md`.
