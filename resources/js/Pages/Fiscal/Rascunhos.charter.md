---
page: /fiscal/rascunhos
component: resources/js/Pages/Fiscal/Rascunhos.tsx
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Fiscal
related_prototype: n/a — segue a lista das telas do Fiscal
related_us: [US-VEST-033]
alcance:
  rota: /fiscal/rascunhos
  rota_nome: fiscal.rascunhos
  permission: fiscal.nfe.view
  menu_hook: Modules/Fiscal/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: fiscal_module
tier: B
charter_version: 1
---

# Page Charter — Fiscal/Rascunhos (`/fiscal/rascunhos`)

> **Chaves por empresa:** aparece com `nota_da_condicional` ou `transferencia_com_nota` ligada; sem nenhuma, 404 e a aba some.
> **Permissões:** `fiscal.nfe.view` (ver) · `fiscal.nfe.acoes` (levar crédito, descartar, transmitir).

## Mission

Conferir e transmitir, uma por uma, as notas que a condicional e a transferência entre lojas prepararam.

## Goals — Features (faz)

- Lista o que espera, com CFOP, valor e se falta completar.
- Abre a nota com a conta refeita na hora: itens, ICMS, texto, o que falta e o que o contador confere.
- Transferência para outro estado, no regime normal: a pessoa escolhe levar ou não o crédito do ICMS.
- Transmite em dois cliques, pelo mesmo caminho das outras notas (`NfeService::emitir`), e descarta.

## Non-Goals — Features (NÃO faz)

- ❌ Transmitir sozinha, em lote, por fila ou agenda.
- ❌ Transmitir com pendência.
- ❌ Editar item, valor ou CFOP: muda-se na condicional, na transferência ou no cadastro.

## UX Targets

- Cabe em 1280px sem scroll horizontal.

## Refs

- Casos: [Rascunhos.casos.md](Rascunhos.casos.md); servidor em UC-VLOJ-650 a 667.
- Fontes fiscais: comentário de `Modules\NfeBrasil\Services\Rascunho\MontadorDeRascunho`.
