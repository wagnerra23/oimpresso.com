---
title: "Migração do Delphi: IPI, substituição tributária e outras despesas da compra importada"
status: aceito
date: "2026-12-16"
decided: "2026-12-17"
owners: [W]
proposed_by: Claude Code, a pedido de [M]
parent_module: Purchase
related_adrs: [93]
---

# Compra importada: o total da nota tem impostos que o importador não grava

> **Decidido em 2026-12-17.** O [W] respondeu sobre o PR #12600 com *"faça o certo"*, sem escolher entre
> as opções. As decisões abaixo foram tomadas pelo Claude com essa delegação, depois de reler o código.
> Duas mudam a primeira versão deste documento: a decisão 2 troca de opção e a decisão 4 é nova. O merge
> deste PR ratifica.
>
> **Nada muda no sistema por este documento.** O código vem em PRs separados, e cada um segue a regra de
> valor e estoque: prova por dois caminhos e antes → depois de cada nota, aprovado pelo [W] antes do merge.

| | Pergunta | Decisão |
|---|---|---|
| **1** | O importador grava o IPI e a substituição tributária da nota? | **Sim**, no imposto da compra (`tax_amount`) |
| **2** | Onde vão as outras despesas da nota? | **Numa despesa adicional** (`additional_expense_value_1`), e a tela de editar passa a enviá-la e somá-la |
| **3** | A tela de ver a compra mostra esse imposto quando a compra não tem alíquota cadastrada? | **Sim**, numa linha "Impostos da nota" |
| **4** | O que o importador grava no imposto e no preço de cada item? | **Imposto do item zero** (`item_tax = 0`) e o preço sem desconto preenchido (`pp_without_discount = VALOR_COMPRA`) |

---

## A situação

O total de uma compra no Delphi (`NF_ENTRADA.TOTAL`) é o total da nota. No caso de nota manifestada, é o
valor total da NF-e (`Controller.NF_Entrada_Manifesto.pas`, linhas 1398 e 1472). Esse total soma o IPI, a
substituição tributária e as outras despesas.

O importador grava o total, o desconto e o frete (`import-compras.py`, linhas 341–363). Não grava o
IPI, a substituição tributária nem as outras despesas, então o imposto da compra (`tax_amount`) fica zero.

Isso dá dois problemas:

1. **Editar e salvar muda o total.** A tela de editar refaz o total como soma dos itens (quantidade ×
   `purchase_price_inc_tax`), menos desconto, mais imposto, mais frete (`Edit.tsx`, linhas 140–148), e
   grava esse valor (linha 224). Com o imposto zerado, a conta sai menor que o total da nota. Basta alguém
   abrir a compra, mudar qualquer coisa e salvar.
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

> **Limite da medição:** ela simulou salvar **sem mexer em nenhum item**. Mexer no preço ou no desconto
> de um item dispara outra conta, descrita na decisão 4, que a medição não cobriu.

---

## Decisão 1: o importador grava o IPI e a substituição tributária

**Sim, no imposto da compra (`tax_amount`).**

O dado vai como está no Delphi, e a tela de editar passa a somá-lo, porque ela já soma o `tax_amount`
(`Edit.tsx`, linha 146). O valor vem pronto da nota; não aparece cálculo novo.

**Antes → depois** (exemplo fictício, nota com IPI):

| Nota: itens 1.000,00 · desconto 0 · frete 50,00 · IPI 100,00 · total 1.150,00 | Hoje | Depois |
|---|---|---|
| Imposto da compra gravado (`tax_amount`) | 0,00 | 100,00 |
| Total gravado na migração | 1.150,00 | 1.150,00 (igual) |
| Total depois de abrir na edição e salvar | **1.050,00** | **1.150,00** |

O total da migração não muda. Muda o que acontece quando alguém salva a compra na tela de editar.

## Decisão 2: as outras despesas vão numa despesa adicional

**Opção B**, ao contrário da recomendação da primeira versão.

| | Como fica | Por quê |
|---|---|---|
| A. Somar no `tax_amount` | Outras despesas aparecem como imposto | **Descartada.** Grava o dado com o nome errado: a tela de ver a compra e qualquer conta de imposto passam a tratar despesa como imposto |
| **B. Despesa adicional** (`additional_expense_key_1` = "Outras despesas", `additional_expense_value_1`) | Coluna própria da compra no sistema base, que já entra no total da compra no sistema base | **Escolhida.** O nome fica certo |

O "contra" da opção B era a dúvida *"salvar zera o valor?"*. Conferido no código: **zera**.
`PurchaseController@update` grava `additional_expense_value_1..4 = 0` quando o campo não vem no pedido
(linhas 1290–1293), e a tela de editar não envia esses campos. Isso **já acontece hoje** com qualquer
compra que tenha despesa adicional, importada ou não. Por isso a opção B vem junto com o conserto da tela
de editar:

- `PurchaseController@edit` passa as quatro despesas adicionais (nome e valor) para a tela;
- `Edit.tsx` as devolve ao salvar e as soma no total: subtotal − desconto + imposto + frete + despesas.

**Antes → depois** (exemplo fictício, nota com outras despesas):

| Nota: itens 1.000,00 · frete 50,00 · outras despesas 30,00 · total 1.080,00 | Hoje | Depois |
|---|---|---|
| Despesa adicional gravada na migração | 0,00 | 30,00 ("Outras despesas") |
| Total depois de abrir na edição e salvar | **1.050,00** | **1.080,00** |
| Despesa adicional depois de salvar | 0,00 | 30,00 (hoje, uma compra que tenha despesa a perde) |

## Decisão 3: a tela de ver a compra mostra o imposto da nota

**Sim.** Hoje a linha de impostos só aparece quando a compra tem uma alíquota cadastrada (`tax_id`)
(`PurchaseController@show`, quando monta `purchase_taxes`). A compra importada não tem alíquota, então,
mesmo com o `tax_amount` gravado, a linha continua vazia.

Quando a compra não tiver alíquota e tiver `tax_amount`, a tela mostra uma linha "Impostos da nota" com
esse valor. As despesas adicionais aparecem também, cada uma com o nome gravado. A mudança é só de
leitura e vale para compra lançada no oimpresso sem alíquota. Cadastrar uma alíquota "Impostos da nota
importada" por empresa foi descartado: cria configuração nova para resolver uma exibição.

## Decisão 4: imposto e preço de cada item

**Nova.** A primeira versão dizia que a conta da tela de editar não usa o imposto do item. **Usa.** Quando
alguém mexe no preço ou no desconto de um item, a tela refaz (`Edit.tsx`, linhas 191–196):

```
purchase_price         = pp_without_discount × (1 − desconto%)
purchase_price_inc_tax = purchase_price + item_tax
```

E o importador grava, por item (`import-compras.py`, linhas 406 e 435–436):

- `item_tax` = ICMS + IPI **da linha inteira**, mas a tela o trata como valor **por unidade** e o
  multiplica pela quantidade;
- `pp_without_discount` fica vazio (zero).

Isso dá três erros, todos só ao mexer num item:

1. **O IPI entra duas vezes**: no `tax_amount` (decisão 1) e de novo no item.
2. **O ICMS entra por fora**, mas ele já está dentro do preço do item na nota. Compra não soma ICMS ao
   total.
3. **Mexer no desconto zera o custo do item**, porque o preço sem desconto é zero.

**Decidido:** o importador grava `item_tax = 0` e `pp_without_discount = VALOR_COMPRA`. O ICMS e o IPI de
cada item continuam guardados no registro de auditoria da importação, como já estão hoje.

**Antes → depois** (exemplo fictício: 10 unidades a 10,00, ICMS 18,00 e IPI 10,00 na linha):

| | Hoje | Depois |
|---|---|---|
| Mudar o desconto do item para 0%: custo unitário | **0,00** | 10,00 |
| Redigitar o preço 10,00: subtotal da linha | **380,00** (10 × (10,00 + 28,00)) | 100,00 |

---

## O que fica de fora

- **As 3 notas fechadas sem explicação.** Precisam ser vistas uma a uma antes da carga final.
- **As 528 diferenças sem explicação nas abertas.** O Wagner já decidiu que as notas abertas com
  pendência se resolvem no Delphi antes da migração. Estas são diferenças de valor, não de produto.
  Vale conferir com o cliente se o custo do item inclui algo que a nota não mostra.
- **Colunas de origem no Delphi.** O importador hoje lê `NF_VICMS` e `NF_VIPI` só dos itens. O PR do
  importador confirma no banco os campos de cabeçalho de IPI, substituição tributária e outras despesas
  antes de gravar.

## Os PRs que vêm

1. **Tela de editar e tela de ver a compra** (decisões 2 e 3): passa e devolve as despesas adicionais,
   soma no total, mostra "Impostos da nota". Com teste. Vale para toda compra, importada ou não.
2. **Importador** (decisões 1, 2 e 4): com teste e dry-run num banco do cliente, mostrando o antes →
   depois de cada nota. A cópia usada na medição foi apagada; o dry-run precisa de uma nova.

O PR 1 entra antes do 2: sem ele, a despesa adicional que o importador gravar some no primeiro salvar.
