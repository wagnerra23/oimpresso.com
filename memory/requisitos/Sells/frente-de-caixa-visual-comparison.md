---
id: requisitos-sells-frente-de-caixa-visual-comparison
session: 2027-01-02 — frente de caixa no lugar da venda de balcão, por chave
page: /pos/create
component: resources/js/Pages/Sells/Pos/FrenteDeCaixa.tsx
visual_source: prototipo-ui/cowork/Wagner/pdv-frente-de-caixa.html
canon_method: protótipo no git (ADR 0438) + componentes da casa (ADR 0253)
related_adrs: [0093, 0104, 0107, 0114, 0253, 0438]
charter_impact: cria FrenteDeCaixa.charter.md (status draft; o [W] aprova)
---

# Comparação visual — Frente de caixa

> Conferida em fotos da tela de verdade, com dados fictícios, contra fotos do protótipo: 30 cenas em computador (1440), 1024, 1920, tablet em pé e celular (390), claro e escuro. Sem erro de JavaScript e sem rolagem para o lado em nenhuma. Ainda não conferida em produção.

## 15 dimensões

| # | Dimensão | Protótipo | Tela | Situação |
|---|---|---|---|---|
| 1 | Estrutura | topo escuro, peças à esquerda, carrinho à direita | igual | paridade |
| 2 | Topo | voltar, loja, operadora, ações com atalho | igual, sem "Conectado" | desvio 1 |
| 3 | Busca e código | campo único, foco sempre pronto para o leitor | igual | paridade |
| 4 | Filtros | categorias em linha | categorias e marcas do cadastro | paridade |
| 5 | Cartão do produto | foto, nome, preço, saldo | igual, com "promoção" e quantos já estão no carrinho | desvio 2 |
| 6 | Cor e tamanho | grade num toque | igual, na ordem do cadastro | paridade |
| 7 | Carrinho | peça, quantidade, desconto, total | igual | paridade |
| 8 | Cliente | botão no alto do carrinho | igual, com vendedor ao lado | desvio 3 |
| 9 | Total e receber | total grande, formas com atalho | igual | paridade |
| 10 | Dinheiro | notas sugeridas e troco grande | igual | paridade |
| 11 | Dividir, a prazo, Pix, cartão | janelas próprias | igual; cartão até 12 vezes; QR só com Pix confirmado ligado | desvio 4 |
| 12 | Troca | escolhe a venda e a peça | igual, e grava na hora | desvio 5 |
| 13 | Conclusão | número, troco, imprimir, nova venda | igual | paridade |
| 14 | Telas pequenas | carrinho vira gaveta embaixo | igual | paridade |
| 15 | Acessibilidade | contraste, foco, 44 px | nomes em todo botão, foco preso nas janelas, movimento reduzido respeitado | paridade |

## Desvios escolhidos

1. **Sem "Conectado".** A tela só fala da internet quando ela falta; aviso permanente vira paisagem.
2. **Selo "promoção"** no cartão: o preço já vem com ela e a operadora precisa saber por quê.
3. **Vendedor** aparece só na empresa que paga comissão por venda.
4. **Pix:** sem a confirmação do banco ligada, a tela pede para conferir o recebimento, sem fingir que confirmou.
5. **Troca grava na hora**, como crédito do cliente cadastrado. Venda sem cliente, ou por pagar, vai para a devolução completa.
6. **"Abrir a venda completa"** no rodapé, para o que esta tela não faz.
