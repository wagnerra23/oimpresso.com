---
id: resources-js-pages-relatorios-fechamentocaixa-index-charter
page: /cash-register/{id}
component: resources/js/Pages/Relatorios/FechamentoCaixa/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/relatorios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Relatorios
related_adrs: [93, 104, 358]
related_us: [US-REL-002]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/relatorios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Relatorios/FechamentoCaixa]
  divergence_from_blueprint: "o protótipo não desenha o detalhe do caixa; segue o quadro e a tabela dos relatórios"
related_runbook: memory/requisitos/Relatorios/RUNBOOK-fechamento-caixa.md
---

# Page Charter — /cash-register/{id} (DRAFT)

> Draft · responde também em `/cash-register/register-details` (o caixa aberto de quem abre) e em `/cash-register/close-register/{id?}` (a contagem) · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar e imprimir o fechamento de um caixa: quanto devia haver em dinheiro, quanto foi informado, o que entrou por forma de pagamento e o que foi vendido.

## Goals

- Página inteira, com valores e datas em português, em vez do miolo da janela da clássica solto numa aba.
- Um número só para "Esperado em dinheiro": o do campo que a clássica preenche para gravar e o da tela Caixa do dia.
- Contar por cédula e fechar o caixa sem sair para a clássica.
- Folha impressa sem menu.

## Non-Goals

- ❌ Calcular valor de venda, forma ou esperado na tela: tudo chega pronto de `FechamentoDoCaixa`. A soma das cédulas digitadas e a diferença mostrada antes de gravar são em centavos inteiros.
- ❌ Mudar a janela que o PDV e o relatório clássico buscam por XHR.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Ver exige `view_cash_register`; contar e fechar, `close_cash_register`: as mesmas da clássica | `CashRegisterController` |
| R2 | Só caixa do negócio da sessão; de outro, 404 | `FechamentoDoCaixa::caixa` |
| R3 | A hora é a gravada, a mesma da janela da clássica e da tela Caixa do dia | `FechamentoDoCaixa::quando` |
| R4 | A contagem leva o número do caixa: só fecha o caixa que foi contado | `CashRegisterController::postCloseRegister` |

## Refs

RUNBOOK: [`RUNBOOK-fechamento-caixa.md`](../../../../../memory/requisitos/Relatorios/RUNBOOK-fechamento-caixa.md) · ADR 0093 · ADR 0104 · ADR 0358.
