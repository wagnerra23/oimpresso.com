---
id: resources-js-pages-plataforma-clientes-charter
page: /plataforma/clientes
component: resources/js/Pages/Plataforma/Clientes.tsx
related_prototype: "n/a — padrão \"Navegação e usabilidade para todos\" da aba Comercialização (PR U2)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Plataforma
related_adrs: [469, 305]
tier: B
charter_version: 1
---

# Page Charter — Clientes da plataforma (DRAFT)

> Nasce no PR U2 (US-SUPER-013). Casos: [`Clientes.casos.md`](Clientes.casos.md).

## Mission

Ver cada cliente (associação, clínica ou empresa), desde quando e quantas pessoas ele cuida — o número, nunca quem.

## Goals — Features (faz)

- Lista de empresas com tipo, data e número de pessoas cuidadas; busca pelo nome da empresa
- Entrar na empresa só pelo Suporte, com motivo e registro (aba Acessos)

## Non-Goals — Features (NÃO faz)

> Vêm das REGRAS que [W] escreveu no pedido do PR U2 (recepção sem dado clínico, plataforma só agregado, nenhum preço inventado).

- Nenhum nome de pessoa atendida
- Não entra na empresa sem registro

## UX Targets

- Computador; tabela legível com letra de 16 px
