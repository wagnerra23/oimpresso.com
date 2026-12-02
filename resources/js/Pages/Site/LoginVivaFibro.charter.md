---
id: resources-js-pages-site-loginvivafibro-charter
page: /entrar/vivafibro
component: resources/js/Pages/Site/LoginVivaFibro.tsx
related_prototype: "n/a — prévia aprovada em 2026-12-02 (login-vivafibro, computador e celular, nota acima de 9,75)"
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Auth
related_adrs: [463, 471]
tier: B
charter_version: 1
---

# Page Charter — /entrar/vivafibro (DRAFT · entrada com a marca VivaFibro)

> Nasce na US-ASSOC-017. Casos: [`LoginVivaFibro.casos.md`](LoginVivaFibro.casos.md).

## Mission

Deixar a associação entrar no sistema vendo só a marca VivaFibro.

## Goals — Features (faz)

- Usuário, senha (mostrar/ocultar), manter conectado, esqueci a senha
- Posta no mesmo `POST /login`; guarda `marca=vivafibro` na sessão para o título das telas
- Painel da marca no computador; no celular, só logo e "Voltar ao site"
- Mostra o aviso de sucesso quando a conta acabou de ser criada

## Non-Goals — Features (NÃO faz)

- Não tem login social. O cadastro não é aqui: o link "Comece o teste grátis" leva a `/cadastro/vivafibro` (PR C1, ADR 0471)

## UX Targets

- PT-BR; Plus Jakarta Sans; contraste AA; alvo de toque de 52 px ou mais

## Refs

- `app/Http/Controllers/Auth/LoginController.php::showLoginVivaFibro`
- `public/uniafibro/login-vivafibro.css`
