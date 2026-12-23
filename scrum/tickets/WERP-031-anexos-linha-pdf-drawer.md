# WERP-031 — Anexos nas linhas e PdfPreviewDrawer

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-013, WERP-024, WERP-029
- **Bloqueia:** WERP-032, WERP-035, WERP-038
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 3, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com componentes criados, fluxo de anexos e limitações.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Adicionar acesso a arquivos diretamente nas linhas das tabelas dos módulos: ícone com contagem de anexos, upload/seleção de arquivo existente e visualizador lateral de PDF sem sair da tela, consumindo a API Laravel.

## Escopo

- Adicionar coluna/ação de anexos na `DataTable`/`ModulePage` para todos os módulos (ou configurável), mostrando ícone de clipe com contagem de vínculos obtida via API (`GET /api/file-links?entity_type=&entity_id=`); considerar carregamento eficiente (evitar N+1 quando possível, documentar abordagem).
- Ao clicar no ícone, abrir painel/gaveta lateral (stack de drawers via Zustand de WERP-009) listando arquivos vinculados ao registro.
- Implementar ações no painel:
  - Anexar novo arquivo (upload via mesmo fluxo de WERP-030) ou escolher arquivo existente na Central de Arquivos via `FilePickerModal` (navegando por pastas/busca).
  - Remover vínculo (`DELETE /api/file-links/...`), sem apagar o arquivo da Central.
  - Abrir arquivo: para PDF, abrir `PdfPreviewDrawer` com iframe/embed usando URL assinada obtida de `GET /api/files/{id}/url`; para imagens, preview `<img>`; fallback para link externo.
- Implementar `PdfPreviewDrawer` como drawer empilhável sobre o drawer de anexos/registro, mantendo contexto da tela; suportar fechar e voltar.
- Invalidar caches de anexos/arquivos após upload/vínculo/remoção.
- Respeitar permissões (viewer pode ver/baixar; não pode anexar/remover); tratar erros `403`/`409`/`422` da API.
- Reutilizar `FilePickerModal`, hooks de upload (`useFiles`) e de vínculos (`useFileLinks`) no drag-and-drop do modal de cadastro/pasta por módulo (WERP-038), evitando duplicar lógica.

## Fora de escopo

- Seção "Vinculado a" na Central de Arquivos (WERP-032).
- Edição/OCR de PDFs.
- Visualizador de PDF customizado com anotações.

## Critérios de aceite

- [x] Linhas dos módulos exibem contagem correta de anexos.
- [x] É possível anexar arquivo novo ou existente e removê-lo do registro.
- [x] `PdfPreviewDrawer` abre PDF em URL assinada sem sair da página e sem conflitar com o drawer pai.
- [x] Caches são invalidados após cada operação.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/files/*`, `apps/web/src/components/data-table/*` (slot de ações), `apps/web/src/pages/ModulePage.tsx`, `apps/web/src/store/*` (drawer stack), `apps/web/src/hooks/useFileLinks.ts`, `CONTEXT.md`.
