# WERP-037 — Polimento final da demo e smoke test

- **Fase:** 4 — Rastreabilidade, alertas e entrega
- **Depende de:** WERP-032, WERP-033, WERP-034, WERP-035, WERP-036, WERP-038
- **Bloqueia:** Nenhum
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seção 7).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com roteiro de demo, resultado dos smoke tests, issues conhecidas e próximos passos pós-MVP.
- Execute as validações aplicáveis (testes Laravel, Pint, build/lint front) e registre o resultado.

## Objetivo

Validar o fluxo completo Laravel + React de ponta a ponta com dados de demonstração, corrigir pequenos problemas de usabilidade/consistência visual e preparar o roteiro de apresentação para investidores.

## Escopo

- Executar roteiro de smoke test ponta a ponta em ambiente local e/ou produção:
  - Login com usuário demo admin (e teste rápido de viewer sem permissões de escrita).
  - Dashboard carregando contadores e vencimentos.
  - Criar/editar/excluir registros em módulos representativos (Empresas, Projetos, Soldadores, RQS, Equipamentos, EPS, IEIS, Juntas, Inspeções).
  - Configurações: desativar/ativar módulo e ocultar coluna opcional, verificando sidebar, tabela e formulário.
  - Módulos/anexos: abrir `+ <Singular>` (ex.: `+ Soldador`) e criar registro com drag-and-drop de arquivo do computador (verificando que foi salvo na pasta `Soldadores` da Central de Arquivos) e de arquivo existente arrastado de `/arquivos` (vinculado ao registro e movido para a pasta do módulo); conferir edição/remoção de vínculo.
  - Central de Arquivos: criar pasta, upload de PDF/imagem via URL assinada, vincular a registro, visualizar no drawer, ver "Vinculado a", tentar excluir arquivo em uso e upload acima da cota.
  - Exportar Data Book de um projeto.
  - Rodar endpoint/comando de alertas manualmente e verificar registro.
- Corrigir bugs e inconsistências encontrados (escopo limitado a polimento; se algo for grande, registrar pendência no `CONTEXT.md` em vez de expandir demais).
- Revisar textos em português, estados vazios, loading/erro, títulos de página, favicon/title e responsividade básica.
- Garantir que o seed demo não exponha dados reais e que credenciais demo estejam documentadas apenas quando apropriado (ambiente de demo).
- Criar/atualizar seção no `CONTEXT.md` com "Roteiro de demonstração" em passos e "Limitações conhecidas do MVP".

## Fora de escopo

- Novas funcionalidades grandes ou refatorações amplas.
- Testes E2E automatizados com Playwright (pode ser próximo passo sugerido se não houver tempo).
- Ajustes de arquitetura pós-investimento.

## Critérios de aceite

- [x] Roteiro de smoke test executado e resultados registrados no `CONTEXT.md` (111/111 checks de API em SQLite descartável + disk `local`; comando de alertas manual com 6 alertas e auditoria).
- [x] Bugs críticos encontrados no fluxo demo corrigidos (ou documentados com justificativa/plano) — textos pt-BR sem "tenant", status Ativo/Inativo, mensagem de cota unificada, Dashboard coerente com módulos desativados; itens maiores registrados em Limitações/Issues no `CONTEXT.md`.
- [x] Roteiro de demonstração documentado passo a passo.
- [x] Limitações conhecidas do MVP listadas claramente.
- [x] Testes Laravel, Pint, build e lint do front passam (ou pendências justificadas) — `php artisan test` 314 testes (309 pass, 5 skip PostgreSQL), Pint PASS, `npm run build` PASS, `npm run lint` PASS, Prettier PASS.
- [x] `CONTEXT.md` atualizado (estado, roteiro, smoke, limitações, issues, próximos passos, histórico e próximo passo).

## Arquivos/áreas esperadas

- Ajustes pontuais em `apps/web/src/**`, `apps/api/app/**`, `apps/api/database/seeders/*`, `CONTEXT.md`.
