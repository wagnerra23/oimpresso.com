---
slug: 0490-regras-por-ramo-dos-relatorios-emenda-0482
number: 490
title: "Regras por ramo dos relatórios: roupas e OS (emenda 0482)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [E, W]
decided_at: "2026-12-07"
module: financeiro
quarter: 2026-Q4
tags: [financeiro, relatorios, dre, vestuario, oficina, comunicacao-visual, pdv, os, conservacao]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde
  - 0183-caixa-fisico-bridge-financeiro-canon
  - 0436-os-por-item-producao-dona-da-os-do-pedido
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "novo meio de pagamento, tipo de OS ou canal de venda num ramo — entra na classificação fechada (D-G2 da 0482) antes do merge"
  - "simulação por empresa (D-G6 da 0482) mostrar efeito de uma regra muito diferente do esperado numa empresa"
  - "o contador apontar tratamento fiscal por município diferente do previsto em R10 ou R14"
  - "um ramo novo entrar em produção (hoje: roupas, comunicação visual, mecânica)"
---

# ADR 0490 — Regras por ramo dos relatórios: roupas e OS (emenda 0482)

> **Status: proposta.** Aprovação item a item por quem responde pelo financeiro (Eliana [E] e o contador),
> ratificação pelo merge do [W]. Os itens marcados **escolha do negócio** não são contábeis: o dono do
> negócio decide o parâmetro, e a regra só garante que ele fique registrado num lugar.

## Contexto

A [ADR 0482](./0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md) decidiu onde cada valor
lançado cai nos relatórios (D1–D16) e como a máquina garante (D-G1–D-G8). Ela olhou as fontes de valor
comuns a todas as empresas: venda, compra, despesa, título, imposto, estoque e produção.

A auditoria por ramo de 2026-12-04 (três auditores: comércio de roupas, comunicação visual e mecânica)
achou eventos que **só existem num ramo** e que a 0482 não cobre. A classificação fechada proposta na
0482 (73 combinações de tipo, subtipo, status e origem) não enxerga o meio de pagamento, a venda
suspensa, nem as tabelas próprias de Comunicação visual e de Oficina. Achados principais:

- **Roupas** (cliente piloto, quase todo o volume): devolução e troca no PDV não saem da DRE e a troca
  soma duas receitas; vale-troca usado entra como dinheiro no fechamento do caixa; crediário fica "pago",
  sem conta a receber; cartão sem taxa e sem data de crédito; reembolso em dinheiro não sai do caixa
  registrado; venda suspensa conta como venda.
- **Comunicação visual:** a receita da OS de m² não chega a relatório nenhum, porque a OS não gera venda;
  terceirizado com custo zero; material de OS cancelada some sem virar perda.
- **Mecânica:** a venda da OS só nasce se alguém mudar o status à mão; peça sai do estoque sem custo;
  peça e mão de obra misturadas num total, o que impede separar NF-e e NFS-e; garantia e terceirizado sem
  custo; comissão do mecânico e fatura de frota não existem.

Esta ADR é uma **emenda**: acrescenta regras e não muda nenhuma decisão da 0482, que segue imutável.

## Decisão

Mesmo método da 0482: cada regra tem a recomendação, a **norma que a sustenta** e, quando existe, o
**sistema de mercado** que já trabalha assim. Os sistemas citados vêm da pesquisa de 2026-12-04; a de
roupas trabalhou pelos resumos da busca, então a fonte de mercado é referência, não prova. A norma é a
sustentação; o mercado só mostra que é viável.

### Comércio de roupas

| # | Evento | Regra | Sustentação |
|---|---|---|---|
| **R1** | Vale-troca emitido | É **dívida com o cliente** (adiantamento), não receita. Vira receita quando é usado numa venda nova. Usar o vale **não é entrada de dinheiro** no caixa. | CPC 47 (passivo de contrato); Shopify, Lightspeed |
| **R2** | Vale-troca vencido | Vira receita no vencimento. **O prazo de validade é escolha do negócio.** | CPC 47 |
| **R3** | Crediário | Gera **conta a receber com as parcelas** já na venda; a venda não fica "paga". | Omie |
| **R4** | Cartão | Receita pelo **valor bruto**; a **taxa da maquininha é despesa financeira**; o recebível entra na **data de crédito** de cada parcela. | Omie, Square |
| **R5** | Taxa e frete de marketplace | **Despesa comercial** do pedido, com relatório de margem por pedido. | Bling ("Margem por Pedido") |
| **R6** | Devolução de venda já quitada | **Dedução da receita** no mês da devolução, por lançamento próprio, sem depender de haver título em aberto. | D13 da 0482; IN RFB 1.771/2017 |
| **R7** | Devolução paga em dinheiro | **Saída de caixa** registrada, que entra na conferência do fechamento. | Shopify |
| **R8** | Venda suspensa | **Fora dos relatórios**, como rascunho, até ser finalizada. | D1 da 0482 |

### Ordens de serviço (mecânica e comunicação visual)

| # | Evento | Regra | Sustentação |
|---|---|---|---|
| **R9** | Quando a OS vira venda | **A OS fechada é a venda**, com itens, local e custo, por um único caminho de fechamento. **A etapa do quadro que fecha a OS (conclusão ou entrega) é escolha do negócio.** | D15 da 0482; Tekmetric, Fullbay, Cyrious |
| **R10** | Peça × serviço | A venda guarda **item por item com o tipo**, para emitir **NF-e da peça e NFS-e do serviço**. | Legislação fiscal (ICMS × ISS) |
| **R11** | Sinal da OS | **Adiantamento de cliente** (passivo), abatido na fatura. | Cyrious, Printavo |
| **R12** | Serviço terceirizado | **Custo da OS**, com fornecedor e conta a pagar vinculada. | D15 da 0482; Tekmetric, Cyrious |
| **R13** | Garantia | OS com **preço zero e custo registrado** (peça e horas), em conta de despesa de garantia. | Shopmonkey |
| **R14** | Peça trazida pelo cliente | Item **sem custo e sem estoque**; cobra só o serviço. | Fiscal: só NFS-e |
| **R15** | Orçado × executado | Guarda **cada versão aprovada**; fatura o executado e mostra a diferença. | Tekmetric |
| **R16** | OS reaberta ou cancelada | **Reabrir desfaz a venda e refaz ao fechar de novo**, sem duplicar. Material consumido em OS cancelada vira **perda**; se volta ao estoque ou vira perda é a **decisão B3, do [W]**. | D2 e D14 da 0482; Tekmetric |
| **R17** | Comissão (instalador e mecânico) | **Despesa comercial**, calculada na venda, por tipo de item. **A regra de cálculo é escolha do negócio.** | Shopmonkey |
| **R18** | Fatura de frota | **Fatura agrupada** do período, com a competência na data de cada OS. | D1 da 0482; AutoLeap |

### Garantia (extensão dos D-G da 0482)

| # | Mecanismo | Pega |
|---|---|---|
| **D-G2a** | A classificação fechada ganha as dimensões que faltam: **meio de pagamento**, venda suspensa, venda reaberta, venda sem itens ou sem local, e as tabelas próprias de Comunicação visual e Oficina. Uma forma nova de lançar em qualquer ramo reprova o teste. | Evento de ramo que ninguém lembrou |
| **D-G3a** | **Um teste por regra** (R1–R18), lançando pelo caminho real de cada ramo (PDV, quadro da oficina, OS de m²), com a mesma quarentena com recibo da onda 1 da 0482 até a correção. | Regra sem prova |
| **D-G5a** | **Conciliação por ramo:** caixa contado = caixa do sistema; Lucro por OS do mês = lucro bruto das OS; notas emitidas = relatório de impostos. | Dois relatórios contando o mesmo fato de jeitos diferentes |
| **D-G6a** | **Simulação por empresa antes de mudar valor** (`financeiro:simular-regras-dre` ganha os cenários desta ADR). Em roupas, a empresa vê o caixa e a DRE mudarem quando o vale-troca deixar de entrar como dinheiro. | Regra Mestre de valor |
| **D-G9** | **Cada regra tem um responsável pela implementação**, registrado na tabela abaixo. | Regra aprovada que ninguém implementa |

### Responsável pela implementação

Quase tudo de roupas e de OS passa pelo código de venda e de PDV, que é do [W]. Esta ADR não autoriza
ninguém a mexer nesse código; ela registra a regra que a mudança terá de seguir.

| Regras | Onde mexe | Responsável |
|---|---|---|
| R1–R4, R6–R8 | venda e PDV | [W] |
| R5 | Marketplaces (relatório novo por pedido) | a definir |
| R9–R18 | venda da OS, Oficina, Comunicação visual e Produção | [W] |
| R10, R14 | emissão de NF-e e NFS-e | [W] com o contador |
| D-G2a, D-G3a, D-G5a, D-G6a | testes, classificação, conciliação e simulação | quem conduzir a 0482 |

## Consequências

- **Os números mudam, e em roupas é o caixa da empresa piloto.** R1, R4 e R7 mudam o fechamento do
  caixa que a operadora confere. Nada liga sem simulação aprovada por empresa (D-G6 da 0482), aviso
  prévio ao cliente e canary de 7 dias, como a 0482 já exige para mudança de valor.
- **R10 é pré-requisito de R9 e de R12 a R18** em mecânica: sem separar peça e serviço não há nota
  fiscal certa nem custo por item.
- **R16 depende da decisão B3 do [W]** sobre o material da OS cancelada.
- **Ordem de entrega** (segue a da 0482): roupas antes de OS, pelo volume; em OS, R10 primeiro.
- O que já existe e esta ADR não muda: os prazos e regras de crediário, de vale e de comissão continuam
  configuração de cada empresa; a ADR só define onde o valor cai nos relatórios.

## Aprovação item a item

| Item | Aprovado por | Data | Observação |
|---|---|---|---|
| R1, R2 (vale-troca) | | | prazo de validade: escolha do negócio |
| R3, R4 (crediário e cartão) | | | |
| R5 (marketplace) | | | |
| R6, R7, R8 (devolução e venda suspensa) | | | |
| R9 a R12 (OS vira venda, peça × serviço, sinal, terceirizado) | | | R10 por município, com o contador |
| R13 a R18 (garantia, peça do cliente, versões, reabertura, comissão, frota) | | | R16 depende da B3 do [W] |
| D-G2a, D-G3a, D-G5a, D-G6a, D-G9 (garantia) | [W] | | |
