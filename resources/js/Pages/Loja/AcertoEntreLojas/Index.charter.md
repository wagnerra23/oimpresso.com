---
page: /loja/acerto-entre-lojas
component: resources/js/Pages/Loja/AcertoEntreLojas/Index.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Vestuario
related_prototype: n/a — segue as telas da loja (cartões e lista)
tier: B
related_us: [US-VEST-033]
charter_version: 1
---

# Page Charter — Acerto entre lojas (`/loja/acerto-entre-lojas`)

> **Chave por empresa:** `acerto_entre_lojas` (nasce desligada; desligada, a rota dá 404 e o item do menu some).
> **Permissões:** `purchase_n_sell_report.view`, só o que envolve as lojas da pessoa; acertar e desfazer pedem acesso a todas as lojas.

## Mission

Dizer quanto uma loja deve à outra quando a parcela, a troca ou o vale de uma foi feito na outra, e fechar isso por período.

## Regras

- R1 Quem ficou com o dinheiro deve a quem entregou a peça ou devolveu o valor.
- R2 Junta por CNPJ. Loja do mesmo CNPJ só aparece se a pessoa pedir.
- R3 O fechado não se refaz: o que chegou depois, mudou ou foi apagado entra no próximo acerto, só pela diferença.
- R4 Desfaz-se só o último.
- R5 É registro gerencial: não lança dinheiro, título nem conta.
- R6 A soma dos saldos de todas as lojas é zero, e a tela mostra a conferência.
- R7 A conta é toda do servidor (`App\Services\Loja\AcertoEntreLojas` e `OperacoesEntreLojas`).

## Goals — Features (faz)

- Saldo por par de lojas no período, com cada operação.
- "Acertar", com o tamanho do que vai ser fechado, e "Desfazer" o último.
- Consulta dos acertos já feitos.

## Non-Goals — Features (NÃO faz)

- ❌ Pagar, transferir dinheiro ou criar título.
- ❌ Contar o que foi recebido fora do caixa (boleto, link, Financeiro): não é de loja nenhuma.
- ❌ Contar o custo da peça que mudou de loja: isso é da transferência.

## UX Targets

- Cabe em 1280px e no celular sem rolagem para o lado.

## Refs

- Casos: `Index.casos.md` ao lado; regras do servidor em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (UC-VLOJ-670 a 679).
