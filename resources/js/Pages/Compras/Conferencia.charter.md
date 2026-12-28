---
id: resources-js-pages-compras-conferencia-charter
page: /compras/{id}/conferencia
component: resources/js/Pages/Compras/Conferencia.tsx
related_prototype: n/a (herda PT-02 Form; sem desenho próprio no protótipo)
related_us: [US-COM-034]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter: /compras/{id}/conferencia (DRAFT)

## Mission
Quem recebe a mercadoria diz o que chegou bom, o que veio com defeito e o que faltou, e o estoque fica só com o que é bom.

## Goals (faz)
- Listar os itens da compra recebida, com lote.
- Registrar bom, com defeito e o motivo; o que falta sai da conta sozinho.
- Mandar o que faltou ou tem defeito para a devolução ao fornecedor.
- Na conferência cega, não mostrar a quantidade da compra.

## Non-Goals (não faz)
- Não aceita mais do que a compra diz: o que veio a mais é outra compra.
- Não confere a mesma linha duas vezes.

## Permissões e chave
`purchase.update`, nas filiais do usuário. Desligada por empresa: regras `conferencia_no_recebimento` e `conferencia_cega`.
