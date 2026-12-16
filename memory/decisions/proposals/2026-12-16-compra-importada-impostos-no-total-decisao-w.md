---
title: "Migração do Delphi: IPI, substituição tributária e outras despesas da compra importada"
status: proposto
date: "2026-12-16"
owners: [W]
proposed_by: Claude Code, a pedido de [M]
parent_module: Purchase
related_adrs: [93]
---

# Compra importada: o total da nota tem impostos que o importador não grava

> **Para o [W] decidir.** Nada foi alterado no sistema. Este PR traz só este documento.

| | Pergunta | Recomendação |
|---|---|---|
| **1** | O importador grava o IPI e a substituição tributária da nota? | **Sim**, no imposto da compra (`tax_amount`) |
| **2** | Onde vão as outras despesas da nota? | **No mesmo `tax_amount`**, ou numa despesa adicional (ver a decisão 2) |
| **3** | A tela de ver a compra mostra esse imposto quando a compra não tem alíquota cadastrada? | **Sim**, numa linha "Impostos da nota" |

---

## A situação

O total de uma compra no Delphi (`NF_ENTRADA.TOTAL`) é o total da nota. No caso de nota manifestada, é o
valor total da NF-e (`Controller.NF_Entrada_Manifesto.pas`, linhas 1398 e 1472). Esse total soma o IPI, a
substituição tributária e as outras despesas.

O importador grava o total, o desconto e o frete (`import-compras.py`, linhas 341–363). Não grava o
IPI, a substituição tributária nem as outras despesas, então o imposto da compra (`tax_amount`) fica zero.

Isso dá dois problemas:

1. **Editar e salvar muda o total.** A tela de editar refaz o total como soma dos itens (quantidade ×
   custo), menos desconto, mais imposto, mais frete (`Edit.tsx`, linhas 140–148), e grava esse valor
   (linha 224). Com o imposto zerado, a conta sai menor que o total da nota. Basta alguém abrir a compra,
   mudar qualquer coisa e salvar.
2. **A tela de ver a compra não fecha a conta.** A linha de impostos vem vazia, e subtotal − desconto +
   frete não chega ao total mostrado.

### Medido no banco do cliente A

Medição feita em 2026-12-16, na cópia do banco "Testa SPED II", só com consultas de leitura. A cópia já
foi apagada. Para cada nota ativa, a conta da tela de editar foi comparada com o total do Delphi.

| Notas ativas | Total | Batem | O total **baixaria** ao salvar | O total **subiria** |
|---|---|---|---|---|
| Fechadas | 539 | 427 | **112** (21%) | 0 |
| Abertas | 5.071 | 3.984 | 746 | 341 |

- Nas fechadas, **109 das 112** se explicam por IPI, substituição tributária ou outras despesas. Por
  componente, uma nota pode ter mais de um: 87 têm IPI, 13 têm substituição tributária e 24 têm outras
  despesas. Sobram **3** sem explicação.
- A diferença somada é 2,23% do total das notas fechadas. Numa nota, chega a 100% do total.
- Nas abertas, 559 das 1.087 diferenças se explicam do mesmo jeito. As outras 528 ficam sem explicação,
  incluindo as 341 em que o total subiria. Ali o custo do item (`VALOR_COMPRA`) parece diferente do valor
  na nota.

---

## Decisão 1: o importador grava o IPI e a substituição tributária

**Recomendação: sim, no imposto da compra (`tax_amount`).**

Assim o dado vai como está no Delphi, e a tela de editar passa a somá-lo, porque ela já soma o
`tax_amount` (`Edit.tsx`, linha 146). Nenhuma tela nem relatório muda para isso. Nenhum cálculo novo
aparece: o valor vem pronto da nota.

**Antes → depois** (exemplo fictício, com uma nota que tem IPI):

| Nota: itens 1.000,00 · desconto 0 · frete 50,00 · IPI 100,00 · total 1.150,00 | Hoje | Depois |
|---|---|---|
| Imposto da compra gravado (`tax_amount`) | 0,00 | 100,00 |
| Total gravado na migração | 1.150,00 | 1.150,00 (igual) |
| Total depois de abrir na edição e salvar | **1.050,00** | **1.150,00** |

O total da migração não muda. O que muda é o que acontece quando alguém salva a compra na tela de editar.

## Decisão 2: onde vão as outras despesas

São 24 notas fechadas com outras despesas. Duas opções:

| | Como fica | A favor | Contra |
|---|---|---|---|
| **A. Somar no `tax_amount`** (recomendada) | IPI + substituição tributária + outras despesas no imposto da compra | A conta da edição bate nas 109 notas, sem mexer em tela | Outras despesas aparecem com o nome de imposto |
| **B. Despesa adicional** (`additional_expense_value_1`) | Coluna própria da compra no sistema base | O nome fica certo | A tela de editar não envia essa coluna. Antes, precisa conferir se salvar zera o valor |

## Decisão 3: a tela de ver a compra mostra esse imposto

Hoje a linha de impostos só aparece quando a compra tem uma alíquota cadastrada (`tax_id`)
(`PurchaseController@show`, quando monta `purchase_taxes`). A compra importada não tem alíquota, então,
mesmo com o `tax_amount` gravado, a linha continua vazia.

**Recomendação:** quando a compra não tiver alíquota e tiver `tax_amount`, mostrar uma linha "Impostos
da nota" com esse valor. A mudança é só de leitura e vale também para compra lançada no oimpresso sem
alíquota. A outra saída seria cadastrar uma alíquota "Impostos da nota importada" para cada empresa, mas
isso cria configuração nova.

---

## O que fica de fora

- **As 3 notas fechadas sem explicação.** Precisam ser vistas uma a uma antes da carga final.
- **As 528 diferenças sem explicação nas abertas.** O Wagner já decidiu que as notas abertas com
  pendência se resolvem no Delphi antes da migração. Estas são diferenças de valor, não de produto.
  Vale conferir com o cliente se o custo do item inclui algo que a nota não mostra.
- **Gravar o imposto por item** (`purchase_lines.item_tax`): o importador já grava ICMS + IPI por item
  (`import-compras.py`, linha 405), mas a conta da tela de editar não usa esse campo.

## Para responder

Comente no PR, por exemplo: **"1 sim, 2A, 3 sim"**. O código vem depois, em PRs separados: o do
importador, com teste e dry-run mostrando o antes → depois de cada nota; e o da tela, com teste.
