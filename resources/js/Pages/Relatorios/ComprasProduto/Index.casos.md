---
id: resources-js-pages-relatorios-comprasproduto-index-casos
casos: Compras por produto · /reports/product-purchase-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto entrou de cada produto e a que custo; número diferente da Blade, ou compra de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Compras por produto

> Thread `sistema/playbook/07`. Derivados do `ReportController::getproductPurchaseReport` (ramo `ajax()`: quantidade =
> comprado − devolvido; subtotal = (comprado − devolvido − ajustado) × preço com imposto; ordem pela ref. da compra,
> decrescente, no `report.js`) e do rodapé da Blade, lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ComprasProdutoReportPageTest.php`](../../../../../tests/Feature/Relatorios/ComprasProdutoReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RCP-01 · Mesma quantidade e mesmo subtotal que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado um item de compra de 10 a 12 com imposto, 2 devolvidos e 1 ajustado · Quando abro a tela nova e peço o
  JSON do DataTable da Blade · Então quantidade, ajustado e subtotal são os mesmos nos dois e batem com a conta direta em
  `purchase_lines` (8 · 1 · 84).
- **Status: 🧪**

## UC-RCP-02 · Paginação pela ref. da compra e rodapé da página · `must`
- **Aceite:** Dado mais itens do que cabem numa página · Quando abro a tela nova · Então ela traz 25, em ordem de ref. da
  compra decrescente, e a página 2 traz o resto · E o rodapé soma só as linhas da página.
- **Status: 🧪**

## UC-RCP-03 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma compra de um fornecedor do negócio 99 · Quando o 98 pede esse fornecedor · Então não vê nada · E
  `fornecedores` não traz o do 99 · Dado usuário sem `purchase_n_sell_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

> Revisão de 2026-12-30 (G-6): quem não vê o preço de compra lê "—" no custo e no subtotal (UC-EST-94, `tests/Feature/Estoque/CustoPorOutraPortaTest.php`); para quem vê, os números e os UCs acima seguem iguais.

## Backlog
- [BACKLOG] Filtro por produto (busca com autocompletar), como a Blade.
- [BACKLOG] Ref. da compra abrindo a compra, como a Blade.

## UC-RCP-04 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/product-purchase-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, por loja e para quem só tem uma loja, que não vê a outra ·
  E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RCP-05 · Busca por produto e link da compra · `should`
- **Aceite:** Dado compras de dois produtos · Quando busco o SKU de um · Então só a linha dele aparece · E a ref. abre a compra.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RCP-06 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RCP-07 · Fornecedor com busca · `should`
- **Medido antes:** em Itens, abrir o filtro com 12.885 clientes travava a página por 6 segundos, e só dava para achar rolando.
- **Aceite:** Quando abro o filtro · Então vejo os 50 primeiros, quantos há no total e um campo de busca · E a busca vale na lista inteira, sem acento, por qualquer parte do nome ·
  E escolher filtra, "Todos" limpa e quem não existe recebe "Nada encontrado".
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/js/relatorios-seletor-com-busca.test.tsx`.
- **Status: 🧪**
