---
id: resources-js-pages-relatorios-vendascomcompra-index-casos
casos: Vendas por produto, Detalhado com compra · /reports/product-sell-report-with-purchase?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz de qual compra saiu cada item vendido; quantidade diferente da Blade, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
last_run_nota: "2027-01-01: saiu o link para a versão antiga ([W]); casos relidos, nenhum muda."
---

# Casos de Uso & Aceite — Vendas por produto, Detalhado com compra

> Thread `sistema/playbook/07`. Derivados do `ReportController::getproductSellReportWithPurchase` (ramo `ajax()`: só venda
> `final`; uma linha por vínculo em `transaction_sell_lines_purchase_lines`; quantidade = a do vínculo; estoque inicial
> escrito no lugar da ref.; ordem pela data da venda, decrescente, no `report.js`), lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/VendasComCompraReportPageTest.php`](../../../../../tests/Feature/Relatorios/VendasComCompraReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RVC-01 · Mesma quantidade que a Blade, uma linha por compra de origem · `must` `[T0]`
- **Aceite:** Dado um item vendido de 5 abastecido por duas compras (3 de uma, 2 de outra) · Quando abro a tela nova e peço
  o JSON do DataTable da Blade · Então as duas têm as mesmas 2 linhas, com 3 e 2, que batem com
  `transaction_sell_lines_purchase_lines` · E venda em rascunho não aparece.
- **Status: 🧪**

## UC-RVC-02 · Estoque inicial no lugar da ref. da compra · `must`
- **Aceite:** Dado um item vendido que saiu do estoque inicial · Quando abro a tela nova · Então a coluna da compra diz
  "Estoque inicial", como a Blade.
- **Status: 🧪**

## UC-RVC-03 · Paginação pela data da venda · `must`
- **Aceite:** Dado mais vínculos do que cabem numa página · Quando abro a tela nova · Então ela traz 25, da venda mais
  recente para a mais antiga, e a página 2 traz o resto.
- **Status: 🧪**

## UC-RVC-04 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma venda a um cliente do negócio 99 · Quando o 98 pede esse cliente · Então não vê nada · E
  `clientes` não traz o do 99 · Dado usuário sem `purchase_n_sell_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RVC-05 · As cinco leituras de vendas por produto ligadas · `should`
- **Aceite:** Dado esta tela · Então a barra mostra Com a compra de origem marcada ao lado das outras quatro leituras · Quando clico outra leitura · Então vou para a rota dela com `tela=nova` e os mesmos filtros.
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RVC-05`.
- **Status: 🧪**

## UC-RVC-06 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com vendas dentro e fora do período · Quando abro `/reports/product-sell-report-with-purchase` pelo menu, por favorito com filtros ou por
  link do sistema · Então recebo esta Page, já filtrada, no lugar da página vazia de antes · E as duas dão os mesmos números por período, com horário, por loja,
  categoria, marca, cliente e para quem só tem uma loja, que não vê a outra · E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVC-07 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
