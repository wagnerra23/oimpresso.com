---
slug: 0517-menu-anterior-sai-do-codigo-emenda-0515
number: 517
title: "O menu anterior sai do código: um menu só, em toda empresa, no portal da marca e na tela antiga (emenda 0515)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-31"
module: core
quarter: 2026-Q4
tags: [navegacao, menu, shell]
supersedes: []
supersedes_partially: []
amends: ["0515-menu-por-ramo-padrao-em-todas-emenda-0511"]
superseded_by: []
related:
  - "0515-menu-por-ramo-padrao-em-todas-emenda-0511"
  - "0511-menu-por-ramo-atras-de-chave-por-empresa"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "O menu por ramo ficar fora do ar em alguma empresa e a lista de links não bastar"
---

# ADR 0517 · O menu anterior sai do código (emenda 0515)

> **Status: proposta.** [W] pediu em 2026-12-31: "Sim pode tirar o outro menu". O merge do [W] confirma.

## Contexto

A [ADR 0515](./0515-menu-por-ramo-padrao-em-todas-emenda-0511.md) pôs o menu por ramo em toda empresa e guardou o anterior por 30 dias,
para três casos: a empresa que a equipe devolvesse, o portal da marca e a tela antiga sem o arquivo do menu novo. No dia da decisão,
nenhuma das 111 empresas em produção tinha a volta ligada.

## Decisão

1. **O menu anterior sai agora**, sem esperar os 30 dias: o desenho dele no React e no Blade, o botão e a rota `/menu-por-ramo`.
   Cai o item 3 da 0515. A chave `menu_novo.menu_anterior` não é mais lida; o que estiver gravado fica como está.
2. **O portal da marca usa o mesmo menu**, só com as telas do recorte dela (`RecorteDaMarca`). Quem barra o acesso segue sendo a rota.
3. **Tela antiga sem JavaScript, ou sem o arquivo do menu**, mostra uma lista de links dos mesmos lugares, com a saída.
4. **A lista dos módulos não sai**: `AdminSidebarMenu`, `modifyAdminMenu` e `LegacyMenuAdapter` seguem, porque o menu por ramo nasce dela.

## Consequências

- Desfazer deixa de ser um clique por empresa: passa a ser reverter o PR, para todas de uma vez.
- Quem não é pessoa da empresa (cliente no portal, contador) segue sem menu da empresa.
- O portal do cliente do CRM tem menu próprio e não muda.
- Testes: `tests/Feature/Menu/MenuPorRamoContratoTest.php` (UC-SHELL-18 e 26) e `tests/js/menu-por-ramo.test.tsx`.
