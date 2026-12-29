---
id: requisitos-nfe-brasil-adr-arq-0008-motor-fiscal-unica-fonte
---

# ADR ARQ-0008 (NfeBrasil) · O motor fiscal é a única fonte de imposto; `tax_rates` sai das telas

- **Status**: accepted
- **Data**: 2026-12-28
- **Decisores**: Wagner ("Pode começar todos em ordem", sobre as cinco etapas do levantamento de impostos)
- **Categoria**: arq
- **Substitui**: ARQ-0005 (ponte entre `nfe_fiscal_rules` e `tax_rates`)
- **Relacionado**: ARQ-0006 (cascata), US-NFE-010, US-SELL-078, ADR 0482

## Contexto

Havia dois sistemas de imposto. O do UltimatePOS (`tax_rates`: um nome e um percentual) aparecia no produto,
na compra, na venda, na despesa e nas configurações. O motor (`nfe_fiscal_rules`) faz a nota. Eles não se
falavam: a nota ignora `products.tax`, `item_tax` e `transactions.tax_amount`, e o imposto antigo somado à
venda entrava no total da nota como acréscimo, com ICMS calculado por cima.

Medido em produção em 2026-12-28, só leitura, 108 empresas: 3 alíquotas em `tax_rates`, todas da empresa 1;
1 produto e 1 venda com imposto antigo em 12 meses; nenhuma empresa com imposto padrão de venda ou por item;
nenhuma ligação criada pela ponte e 24 tarefas paradas na fila `nfe_bridge`, que não tem processador.

## Decisão

1. O imposto se configura só em **Fiscal › Tributação**. As telas não oferecem mais o imposto antigo.
2. O campo antigo só aparece em registro que **já tem** imposto antigo, para a pessoa ver ou tirar. O total
   de venda, compra e despesa gravadas não muda.
3. A ponte `SyncFiscalRuleToTaxRate` sai do código. A tabela de ligações fica, vazia.
4. `tax_rates`, `/tax-rates`, a API do Connector e o mapa de impostos do WooCommerce continuam no ar para o
   histórico e para integrações. A tela só sai do menu.

## Consequências

- Uma fonte só para configurar, e a venda deixa de somar um imposto que a nota não conhece.
- Quem precisar cobrar imposto por fora depende do motor: ICMS-ST e IPI no total da venda são a etapa 2.
- As 24 tarefas paradas não rodam mais. Limpar com `jobs:purge-represados --queue=nfe_bridge` (sem `--execute`,
  só mostra).

## Etapas seguintes

2. ICMS-ST e IPI no total da venda, com a prévia igual à nota. 3. Impostos da compra em campos próprios.
4. Relatório de impostos e DAS lendo do Fiscal. 5. Campos fiscais do produto que a nota não lê.
As que mexem em valor seguem a regra mestre: duas provas e o antes e depois aprovado.
