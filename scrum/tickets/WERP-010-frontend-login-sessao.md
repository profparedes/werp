# WERP-010 — Front-end: login e guarda de sessão com Sanctum

- **Fase:** 1 — Fundação
- **Depende de:** WERP-005, WERP-009
- **Bloqueia:** WERP-011, WERP-012, WERP-024
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2 e 6.1).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com fluxo de autenticação no front, armazenamento do token, como testar e pendências de segurança.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Implementar autenticação no front-end usando os endpoints Laravel Sanctum (`/api/auth/login`, `/api/auth/me`, `/api/auth/logout`), com persistência de sessão, rota pública `/entrar` e proteção das rotas internas.

## Escopo

- Criar store/hook de sessão (Zustand) que:
  - Persiste o token Bearer (para o MVP, `localStorage` com chave dedicada; documentar risco XSS e opção futura de cookie HttpOnly).
  - Ao inicializar, se houver token, busca `GET /api/auth/me` para validar e obter usuário/tenant/perfil; em `401`, limpa sessão.
  - Fornece `accessToken`, `user`, `tenant`, `signIn(email, password)`, `signOut()`.
- Integrar token ao cliente HTTP de WERP-009 e ao `QueryClient` (limpar cache no logout).
- Criar página `LoginPage` (`/entrar`) com formulário e-mail/senha, estados de loading/erro, exibição de erros de validação/credenciais e visual alinhado ao tema (ex.: layout dividido com marca WERP).
- Criar componente `ProtectedRoute` que redireciona para `/entrar` sem sessão e exibe estado de carregamento enquanto inicializa.
- Após login, armazenar token, buscar/validar `/api/auth/me` e redirecionar para `/`.
- Logout deve chamar `POST /api/auth/logout` (ignorar erro de rede), limpar token/cache e redirecionar para `/entrar`.
- Tratar `403` (usuário inativo) com mensagem clara.
- Documentar no `.env.example` do web `VITE_API_URL` apontando para `/api`.

## Fora de escopo

- Cadastro/recuperação de senha.
- AppShell/sidebar completa (WERP-011).
- Renovação de token/refresh (Sanctum tokens não expiram por padrão no MVP; documentar).

## Critérios de aceite

- [ ] `/entrar` permite login com e-mail/senha via API Laravel.
- [ ] Rotas internas redirecionam para `/entrar` quando sem sessão.
- [ ] Sessão persiste após reload e token é enviado nas requisições da API.
- [ ] Logout revoga token na API, limpa sessão/cache e redireciona para `/entrar`.
- [ ] Erros de login (credenciais inválidas, usuário inativo, validação) são exibidos claramente.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/store/auth*`, `apps/web/src/pages/LoginPage.tsx`, `apps/web/src/components/auth/ProtectedRoute.tsx` (ou similar), `apps/web/src/lib/api.ts`, `apps/web/src/App.tsx`, `apps/web/.env.example`, `CONTEXT.md`.
