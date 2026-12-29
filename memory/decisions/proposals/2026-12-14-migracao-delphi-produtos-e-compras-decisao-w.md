---
title: "Migração do Delphi: o que fazer com tipo de produto, fórmulas, compras e códigos antigos"
status: aceito
decidido: "2026-12-14 — [W] mergeou o #12388 (as 5 regras)"
date: "2026-12-14"
owners: [W]
proposed_by: Claude Code, a pedido de [M]
parent_module: Produto
related_adrs: [448]
---

# Migração do Delphi: produtos e compras

> **Status: `aceito`.** O [W] aprovou as 5 regras em 2026-12-14
> ([#12388](https://github.com/wagnerra23/oimpresso.com/pull/12388)). A decisão sobre Fórmula, tomada
> depois, está na seção "Fórmula é a mesma coisa que composição".

## A situação

Vamos trazer clientes do Delphi para o oimpresso, começando por um piloto. Antes de migrar, olhamos
cópias dos bancos de 3 clientes para saber em que estado estão os produtos e as compras.

**O que encontramos:** os cadastros trazem problemas que já existem no Delphi hoje:

- **Compras ligadas ao produto errado.** Em um cliente são 604 itens de compra. A nota diz uma coisa e o sistema aponta para outra, o que pode deixar errado o custo do produto.
- **Vendas e compras com código de produto que não existe mais.** Em parte dos casos o cliente trocou o código. Nos outros, não sabemos o motivo.
- **Produtos que parecem serviço** e um tipo de produto que não temos na nossa lista.
- **Fórmulas de material** que o oimpresso ainda não sabe calcular.

**Por que precisa de decisão:** sem uma regra, cada caso seria resolvido de um jeito. O cliente
poderia ver custo, estoque ou histórico errado e achar que o erro é do oimpresso.

**O que propomos:** trazer os dados como estão no Delphi. O que parecer errado ganha um aviso, e o
cliente avalia se quiser. Não corrigimos por conta própria nem pedimos revisão item a item.

## As 5 regras

| | Situação no Delphi | O que fazer no oimpresso |
|---|---|---|
| 1 | Item cadastrado como produto, mas que parece serviço | Continua **produto** |
| 2 | Item do modelo "bem de consumo" | Vira **uso e consumo** |
| 3 | Fórmula de material que as 6 regras atuais não cobrem | Acrescentar **arredondar para cima** e **calcular por um lado só** |
| 4 | Compra ligada ao produto errado | Vem como está, marcada **"a conferir"** |
| 5 | Venda ou compra com código de produto que não existe mais | Liga ao produto novo **se a troca estiver registrada**. Senão, fica só o texto |

## Exemplos (dados fictícios)

**1. Produto que parece serviço.** "Instalação de placa" está como produto. Há clientes que
cadastram assim para emitir só nota de produto. Se trocássemos para serviço, mudaria a nota deles.

**2. Bem de consumo.** Esse tipo não existe na nossa lista. O mais próximo é uso e consumo.

**3. Fórmulas.**
- Arredondar para cima: um ilhós a cada 50 cm, numa borda de 2,20 m, dá 4,4. Precisa virar 5.
- Um lado só: o bastão vai apenas na largura do banner, não na volta toda.

**4. Compra no produto errado.** A nota diz "Parafuso", código 100 do fornecedor. No Delphi, o item
foi ligado ao **nosso** produto 100, que é "Lona". A compra vem igual, com o aviso, e a pessoa
confirma o produto certo na próxima compra.

**5. Código que não existe mais.**

| | Troca registrada (`LN10` virou `LONA10`) | Sem registro |
|---|---|---|
| A venda ou compra antiga aparece? | Sim | Sim |
| O item fica ligado a um produto? | Sim, ao `LONA10` | Não, aparece só o texto |
| No cadastro do produto | Mostra "código anterior: LN10" e a data | Nada muda |

- Não criamos produto para código antigo.
- Na busca, o código atual vem primeiro, porque um código antigo pode hoje ser de outro produto.
- O estoque parte do **saldo atual** do Delphi, não da soma dos movimentos antigos.

## Onde o aviso "a conferir" aparece (regra 4)

| Onde | O que a pessoa vê |
|---|---|
| **Na compra e no cadastro do produto** | O selo "a conferir" no item. É o aviso principal: quem lança a compra nem sempre tem acesso às decisões da Jana |
| **Na Jana** | Um cartão só, com o resumo: "604 itens de compra vieram ligados a um produto que parece errado. Quer conferir?". Ele abre a lista, começando pelos produtos que ainda são comprados |

- Os dois leem a mesma marca: conferiu em um lugar, some do outro.
- É um cartão por empresa, nunca um por item. O cliente pode dispensar o cartão.
- A Jana não corrige sozinha. Trocar o produto da compra pode mudar custo e estoque, então a pessoa vê
  o antes e o depois e confirma.
- O selo vem primeiro e não depende da Jana. O cartão entra na aba Decisões que já existe e passa para
  a tela única da Jana quando ela for construída.

## Fórmula é a mesma coisa que composição

Decisão do [W] em 2026-12-14, trazida por [M]. Os tipos Fórmula, Composição e Personalizado do Delphi
seguem um caminho só:

| No Delphi | No oimpresso |
|---|---|
| **Com** lista de materiais | Receita na **Fabricação**. Aparece na consulta e pode ser vendido, como no Delphi |
| **Sem** lista de materiais | Só no cadastro, como **Produto**, com o aviso "a conferir" |

A segunda linha foi proposta do Claude e **confirmada pelo [W] em 2026-12-17** ("Sim, a conferir",
US-PROD-033). São 36 itens "Fórmula" do cliente A, com modelo `PRODUTO`: nenhum tem lista de
materiais, e 35 já foram comprados. Na Fabricação, seriam receitas vazias. O importador já segue a
regra: `import-produto-tipos.py` dá o tipo pelo modelo e grava o aviso `formula_sem_composicao`
(teste `test_um_aviso_para_cada_motivo`).

**O que era a Fórmula no Delphi** ([W], 2026-12-17): um produto com fórmula e fluxo juntos, em que
se escolhiam variações na venda, como o tipo de lona e a qualidade da impressão. Hoje o importador traz
esses itens como produto simples (`type: single`, sem variações), então **as opções de escolha não
vêm**. O aviso "a conferir" é o que sinaliza isso: quem conferir sabe que o produto tinha variações
no Delphi e precisa montá-las no oimpresso.

**Decisão do [W] em 2026-12-17: fica só o aviso.** O importador não traz as variações da Fórmula.

## O tipo sai do modelo, não do nome

Revisão pedida pelo [W] no [#12400](https://github.com/wagnerra23/oimpresso.com/pull/12400). No Delphi, o
tipo tem um **nome** (`DESCRICAO`, texto livre de cada empresa) e um **modelo** (`CLASSIFICACAO`, 8
opções fixas em `wrConversao.Produto.pas`). O tipo do item sai do modelo. O nome e o modelo originais
também são guardados no produto.

| Modelo no Delphi | Tipo do item | Ativos: A | B | C |
|---|---|---:|---:|---:|
| `PRODUTO` | Produto | 1.372 | 784 | 1.998 |
| `SERVICO` | Serviço | 2 | 232 | 116 |
| `MATERIAPRIMA` | Matéria-prima | 1.186 | 495 | 77 |
| `USOECONSUMO` | Uso e consumo | 86 | 0 | 0 |
| `BEMDECONSUMO` (fora dos 8) | Uso e consumo (regra 2) | 0 | 58 | 0 |
| `PATRIMONIO` | **Patrimônio** (opção nova) | 0 | 93 | 3 |
| `COMPOSICAO` | Produto, com receita se tiver lista | 0 | 0 | 65 |
| `PERSONALIZADO` | Produto, com receita se tiver lista | 0 | 0 | 0 |
| `VARIACAO` | Produto, "a conferir" | 0 | 0 | 0 |
| Sem tipo | Vazio, "a conferir" | 1 | 1 | 0 |

**Nomes que não batem com o modelo, ou que o modelo não explica (itens ativos):**

| Cliente | Nome | Modelo | Ativos | O que fazer |
|---|---|---|---:|---|
| A | Serviço | `PRODUTO` | 172 | Continua Produto (regra 1) |
| A | Fórmula | `PRODUTO` | 36 | Produto, "a conferir" |
| B | Insumos | `BEMDECONSUMO` | 34 | Uso e consumo (regra 2) |
| B | Manutenção | `BEMDECONSUMO` | 24 | Uso e consumo (regra 2) |
| B | Ferramenta | `PATRIMONIO` | 80 | Patrimônio |
| B | Despesa administrativa | `SERVICO` | 4 | Serviço |
| C | Folha | `PRODUTO` | 53 | Produto |
| C | Kit | `PRODUTO` | 5 | Produto |

**Quando o nome e o modelo discordam, vale o modelo, com o aviso "a conferir".** Decisão do [W] em
2026-12-14 para o tipo chamado "Serviço" com modelo `PRODUTO`: o item entra como **Produto**, com aviso,
como na regra 1. Em 27 bancos de clientes lidos no mesmo dia, são 787 produtos em 9 bancos.

**O que a contagem mostrou:**

- **Regra 2 continua valendo.** "Bem de consumo" não é nome de tipo: é um valor antigo gravado no campo
  do modelo. O Delphi atual não o reconhece e o trata como Produto.
- **"Fórmula" tem modelo `PRODUTO` nos 3 clientes.** Pode ser efeito da atualização 1120 do Delphi, que
  gravou `PRODUTO` em todo tipo sem modelo. Só o cliente A tem itens nesse tipo.
- **Ter receita não depende do tipo.** No cliente B, os itens com lista de materiais são 82 produtos, 133
  serviços e 3 matérias-primas. No C, 1 dos 65 itens `COMPOSICAO` não tem lista. Por isso o que manda
  é a lista, e o tipo do item não muda quando ele ganha receita.
- **Variação não tem nenhum item nos 3 clientes.** Se aparecer em outro, o item entra como Produto "a
  conferir", e montar a variação fica para quando houver caso real.

### Conferência em mais 27 bancos

Feita na [revisão pedida pelo [W]](https://github.com/wagnerra23/oimpresso.com/pull/12400), só em
consulta. Conta **todos** os produtos, não só os ativos.

| O que apareceu | Produtos | Bancos |
|---|---:|---:|
| Nome "Serviço", modelo `PRODUTO` | 787 | 9 |
| Nome "Uso e consumo", modelo `PRODUTO` | 233 | 3 |
| Nome "Matéria-prima", modelo `PRODUTO` | 148 | 1 |
| Modelo `PATRIMONIO` | 536 | 6 |
| Modelo `COMPOSICAO` | 264 | 8 |
| Modelo `VARIACAO` | 186 | 3 |

- "Fórmula" tem modelo `PRODUTO` nos 5 bancos em que é usada.
- 919 produtos têm lista de materiais, e só 19 deles têm modelo `COMPOSICAO`.
- Variação existe em outros clientes, mas 152 dos 186 estão em tipos chamados "Outros" e "Dp. pessoal".
  Continua entrando como Produto "a conferir".

## O que foi medido

Leitura em cópias dos backups de 3 clientes, em 2026-12-14. Os nomes ficam fora porque este
repositório é público.

| Cliente | O que apareceu |
|---|---|
| A | 172 itens ativos entram na regra 1; 144 estão sem NCM e vêm com aviso |
| A | De 19.978 itens de compra: 604 no produto errado, 159 suspeitos e 2.406 com código que não existe mais |
| B | 219 produtos montados, com 1.041 linhas de material; 58 itens ativos são "bem de consumo" |
| C | 1.350 trocas de código registradas, todas levam a um produto que existe |
| C | 5.926 itens de venda com código que não existe mais; o registro de trocas resolve só 291 |

Os 604 foram achados comparando as descrições por programa. Na amostra conferida, 44 de 45 estavam
mesmo errados.

## O que ainda falta

- **No importador, marcar "a conferir"** quando o nome do tipo for igual ao de outro modelo, como
  "Serviço" com modelo `PRODUTO`. O tipo não muda (regra 1): é só o aviso.
- **No importador, aceitar banco antigo** sem a coluna `CLASSIFICACAO`.
- **Confirmar com o cliente B** uma conta que aparece em 58 linhas: área × 2,5. Parece ser tinta.
- **Tratar as fórmulas fora do padrão** do cliente B: 150 linhas têm conta sem nome, e 59 foram
  alteradas à mão.
- **Criar a marca "a conferir".** O oimpresso já tem a tabela que liga o código do fornecedor ao
  nosso produto (`compras_produto_fornecedor`), mas ela não tem essa marca.
- **Criar o cartão da Jana.** O motor de decisões já recebe avisos de outros módulos, mas nenhum trata
  de compra ligada ao produto errado.

## Para dizer sim ou não

- **Sim a tudo:** mergeie este PR. O código vem depois, em PRs separados.
- **Não a alguma regra:** comente o número dela (1 a 5).

A regra 3 acrescenta itens à lista da ADR 0448. Se aprovada, vira uma ADR nova, sem alterar a antiga.
