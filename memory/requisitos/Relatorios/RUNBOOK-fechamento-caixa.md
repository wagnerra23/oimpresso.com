---
slug: relatorios-runbook-fechamento-caixa
title: "Relatórios — Runbook do fechamento de caixa"
type: runbook
module: Relatorios
tela: Relatorios/FechamentoCaixa/Index
owner: W
status: ativo
last_validated: "2026-12-31"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# RUNBOOK — Fechamento de caixa

## 1. Objetivo

`GET /cash-register/{id}`, `/cash-register/register-details` e `/cash-register/close-register/{id?}` respondem Inertia
`Relatorios/FechamentoCaixa/Index`. O XHR sem `X-Inertia` segue recebendo a janela da Blade, que o PDV antigo e o relatório
clássico mostram por cima da página.

## 2. Pré-condições

`view_cash_register` para ver, `close_cash_register` para contar e fechar. Nada de schema.

## 3. Passo-a-passo (F1–F4)

1. **F1** — este RUNBOOK + charter + casos ao lado da Page.
2. **F2** — `tests/Feature/Relatorios/FechamentoDeCaixaTest.php`: os dados da janela da Blade, as props da Page e a conta à mão.
3. **F3** — `App\Services\Caixa\FechamentoDoCaixa` lê os mesmos métodos do `CashRegisterUtil`, sem consulta própria de valor.
4. **F4** — smoke: abrir um caixa fechado pelo Registro do caixa, comparar com a janela da clássica e imprimir.

## 4. Divergências declaradas

- **Esperado em dinheiro** desconta a despesa paga em dinheiro, como o campo que se grava; o "Total de pagamento" da janela da Blade não desconta.
- **Vale-presente, sinal e crédito** ficam fora das formas, em linha própria, como na tela Caixa do dia.
- **Total por tipo de serviço** soma os tipos; a janela da Blade repete ali o total dos produtos por marca. A Page mostra sempre que a empresa usa tipos.
- A Page mostra ainda o informado e a diferença, que a janela não mostra.

## 5. Falta para o cutover (F5 — decisão [W])

A janela da Blade serve ao PDV antigo e ao relatório clássico; sai junto com eles.
