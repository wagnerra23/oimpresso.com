---
title: "Migração do Delphi: o que fazer com tipo de produto, fórmulas, compras e códigos antigos"
status: proposto
date: "2026-12-14"
owners: [W]
proposed_by: Claude Code, a pedido de [M]
parent_module: Produto
related_adrs: [448]
---

# Migração do Delphi: produtos e compras

> **Status: `proposto`.** Merge deste PR = "sim às 5 regras abaixo". Nenhum código muda aqui e
> nenhum dado foi migrado.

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
| 2 | Item do tipo "bem de consumo" | Vira **uso e consumo** |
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
