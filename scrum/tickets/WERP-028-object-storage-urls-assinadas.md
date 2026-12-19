# WERP-028 — Camada de Object Storage e URLs assinadas no Laravel

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-001, WERP-027
- **Bloqueia:** WERP-029, WERP-036
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com provedor escolhido, variáveis de ambiente, métodos do serviço e como testar.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar uma abstração de armazenamento de arquivos no Laravel (Supabase Storage ou Cloudflare R2 — escolher e documentar) capaz de gerar URLs assinadas de upload/download e remover objetos.

## Escopo

- Escolher um provedor gratuito compatível com S3 (recomendado Supabase Storage S3-compatible ou Cloudflare R2) e instalar/configurar o driver S3 do Laravel (`league/flysystem-aws-s3-v3`) em `config/filesystems.php` (disco dedicado, ex.: `supabase` ou `r2`).
- Adicionar variáveis de ambiente necessárias (endpoint, bucket, region, access key/secret, `use_path_style_endpoint` etc.) em `apps/api/.env.example` (e validar/centralizar em config se necessário).
- Criar `App\Services\StorageService` (ou `App\Services\FileStorage`) com interface:
  - `createUploadUrl({ key, mimeType, maxSizeBytes? })` retornando URL assinada de upload (método HTTP/headers necessários) e expiração.
  - `createDownloadUrl({ key, expiresInSeconds = 900 })` com expiração padrão de 15 minutos.
  - `deleteObject(key)` e, se suportado, `headObject(key)` para metadados.
  - Implementar com `Storage::disk(...)->temporaryUploadUrl(...)`/`temporaryUrl(...)` quando suportado, ou usar cliente S3/presigner do SDK AWS como fallback; documentar escolha.
- Padronizar chave de objeto como `tenants/{tenant_id}/{uuid}.{ext}` e validar extensões/MIME permitidos (PDF, PNG, JPG/JPEG) em helper.
- Não expor credenciais ao front-end; todas as URLs são geradas pela API.
- Criar testes unitários/feature para geração de chave, validação de MIME e montagem de URL (usando fake/mocks quando possível, sem depender do bucket real).
- Documentar criação do bucket/credenciais gratuitas passo a passo no `CONTEXT.md`.

## Fora de escopo

- Endpoints HTTP de arquivos/links (WERP-029).
- Telas de upload e visualizador (WERP-030/031).
- Controle de cota (WERP-033).

## Critérios de aceite

- [ ] Serviço de storage tipado criado com upload/download/delete.
- [ ] URLs assinadas têm expiração configurável (padrão 15 min) e funcionam com o provedor escolhido.
- [ ] Validação de MIME/extensão e montagem de `storage_key` padronizadas.
- [ ] Variáveis documentadas no `.env.example` e `CONTEXT.md`.
- [ ] Testes e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Services/StorageService.php` (ou similar), `apps/api/config/filesystems.php`, `apps/api/app/Support/*` (helper de chave/MIME), `apps/api/.env.example`, `apps/api/tests/**`, `CONTEXT.md`.
