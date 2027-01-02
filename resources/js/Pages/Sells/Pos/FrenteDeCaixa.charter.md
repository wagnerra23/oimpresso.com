---
id: resources-js-pages-sells-pos-frente-de-caixa-charter
page: /pos/create
component: resources/js/Pages/Sells/Pos/FrenteDeCaixa.tsx
related_prototype: prototipo-ui/cowork/Wagner/pdv-frente-de-caixa.html
related_us: [US-SELL-090]
related_runbook: memory/requisitos/Sells/RUNBOOK-frente-de-caixa.md
owner: wagner
status: draft
last_validated: "2027-01-02"
parent_module: Sells
related_adrs: [93, 104, 358, 438]
tier: A
charter_version: 1
---

# Charter — Frente de caixa (`/pos/create`)

> **Chave por empresa:** `frente_de_caixa` (nasce desligada; desligada, "Nova venda" abre a venda completa, como antes).
> **Permissões:** `sell.create` abre. Receber, dar desconto, trocar, lançar despesa, sangria e cadastrar cliente seguem cada um a sua.

## Mission

Vender no balcão sem sair da tela: peça à vista, carrinho à vista, recebimento na hora e a próxima venda começando sozinha.

## Regras

- R1 As linhas do carrinho somam exatamente o total, no centavo. A conta mora em `_components/frente/carrinho.ts` e o servidor confere de novo.
- R2 O preço é o do cliente: tabela dele, senão a do grupo, senão a da loja com o percentual do grupo. A promoção vem por cima. Trocar o cliente troca os preços do carrinho.
- R3 O troco só sai do dinheiro e não vai para o servidor.
- R4 Uma venda grava uma vez: clique duplo, tecla repetida ou envio repetido depois de a rede cair devolvem a mesma venda.
- R5 Peça sem saldo não entra, salvo se a empresa vende sem estoque.
- R6 Suspender guarda só o carrinho. Não mexe em estoque, caixa nem nota, e uma suspensa volta uma vez só.
- R7 A troca grava na hora: a peça volta ao estoque e vira crédito do cliente cadastrado, pelo valor pago. Sem cliente cadastrado, ou com a venda por pagar, leva à devolução completa.
- R8 Recusa do servidor volta ao carrinho com o motivo na peça. Nada que a pessoa montou se perde, nem ao recarregar a página.
- R9 Sem internet, a tela avisa e segue as regras de "Vender sem internet".

## Goals — Features (faz)

- Bipar, buscar e tocar na foto; cor e tamanho num toque só.
- Desconto na peça e na venda, com liberação da gerente quando passa do limite.
- Dinheiro com notas sugeridas, cartão, Pix, a prazo, crediário e divisão entre formas; crédito do cliente abatido.
- Cliente, CPF na nota, vendedor, campanhas e cupom.
- Suspender e retomar, vendas recentes, troca, orçamento, despesa, sangria, suprimento e caixa do dia.
- Atalhos F1 a F10, com lista na própria tela.

## Non-Goals — Features (NÃO faz)

- ❌ Kit, assinatura, balança e mesa de restaurante: a venda completa continua a um toque, em "Abrir a venda completa".
- ❌ Calcular imposto: empresa com ICMS-ST na venda segue na venda completa.
- ❌ Emitir nota: ela sai da venda, pelo caminho de sempre.

## Anti-hooks

- Não gravar venda por rota própria: é sempre `POST /pos`.
- Não pôr dado de cliente no rascunho guardado no navegador além do que a tela mostra, e sempre separado por empresa e pessoa.

## UX Targets

- Peça única: bipar, F6, valor e Enter. Sem rato.
- Botões de toque com 44 px ou mais; sem rolagem para o lado de 390 px a 1920 px, claro e escuro.

## Refs

- Casos: `FrenteDeCaixa.casos.md` ao lado · Comparação com o protótipo: `memory/requisitos/Sells/frente-de-caixa-visual-comparison.md`
