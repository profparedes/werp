# WERP-033 — Cota de armazenamento e proteção de exclusão de arquivos em uso

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-029, WERP-032
- **Bloqueia:** WERP-037, WERP-038
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 5.1, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com regras de cota, consistência de `storage_used_bytes`, endpoints, limitações e como testar.
- Execute `php artisan test`, Pint, `npm run build` e `npm run lint` (conforme arquivos alterados) e registre o resultado.

## Objetivo

Garantir integridade da cota de armazenamento do tenant (1 GiB no MVP) e bloquear exclusões indevidas de arquivos vinculados, mantendo os contadores consistentes no Laravel.

## Escopo

- Validar cota antes de emitir URL de upload e/ou confirmar arquivo em `POST /api/files`: se `storage_used_bytes + size_bytes > storage_limit_bytes`, retornar `413`/`403` com código e mensagem claros; também validar no cliente antes do upload quando possível.
- Implementar atualização atômica/consistente de `storage_used_bytes` em upload confirmado e exclusão/redução, usando transação + lock/SQL atômico para evitar race conditions e nunca deixar o valor negativo.
- Definir e implementar política de exclusão de arquivo:
  - `DELETE /api/files/{id}` deve retornar `409` se existirem `file_links` ativos.
  - Alternativa: endpoint/ação para excluir arquivo removendo vínculos explicitamente ou bloquear até desvincular; escolher e documentar.
  - Após soft delete de arquivo sem vínculos, remover objeto do storage via `StorageService` e debitar cota; se a remoção do storage falhar, registrar log e manter consistência documentada.
- Expor uso/cota do tenant em endpoint existente (`GET /api/auth/me` ou `GET /api/tenant/usage`) e documentar contrato.
- Exibir na UI (`/arquivos` e componentes de anexo de WERP-031/038) mensagem clara quando a cota for atingida e ao tentar excluir arquivo em uso, mostrando vínculos existentes.
- Criar testes de feature para cenários de borda (arquivo exatamente no limite, exclusão com vínculo, upload que excede cota, consistência de `storage_used_bytes` em rollback).

## Fora de escopo

- Planos pagos ou upgrade de cota.
- Limpeza em background de objetos órfãos.
- Billing.

## Critérios de aceite

- [x] Upload que excede a cota é bloqueado com erro claro.
- [x] `storage_used_bytes` reflete uploads e exclusões sem valores negativos.
- [x] Arquivo com vínculos ativos não pode ser excluído silenciosamente (`409` + UI informativa).
- [x] Cota e uso visíveis na Central de Arquivos.
- [x] Testes de feature, Pint, build e lint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/FileController.php`, `apps/api/app/Services/FileService.php` (ou similar), `apps/api/app/Http/Controllers/Api/AuthController.php` ou `TenantController.php`, `apps/api/tests/Feature/*`, `apps/web/src/pages/FilesPage.tsx`, `apps/web/src/components/files/*`, `apps/web/src/hooks/useFiles.ts`, `CONTEXT.md`.
