---
page: /loja/grupos
component: resources/js/Pages/Loja/Grupos/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Grupos de lojas (`/loja/grupos`)

> **Chave por empresa:** `grupos_de_lojas` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `product.update`.

## Mission

Juntar lojas parecidas e escolher de uma vez as peças que cada grupo vende.

## Regras

- R1 Uma loja fica num grupo só.
- R2 O sortimento é o vínculo peça e loja que o caixa já usa.
- R3 Tirar do grupo não tira da loja que ainda tem saldo.
- R4 A sugestão compara o que cada loja vendeu em 120 dias, por categoria e tamanho (IA-G04); é conta, sem IA paga.
- R5 A conta é toda do servidor (`App\Services\Loja\GruposDeLojas`).

## Goals — Features (faz)

- Grupos com as lojas.
- Sortimento por categoria, coleção ou busca.
- Sugestão de grupos, que só preenche o formulário.

## Non-Goals — Features (NÃO faz)

- ❌ Criar grupo sozinho.
- ❌ Preço por grupo.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-478 a 480).
