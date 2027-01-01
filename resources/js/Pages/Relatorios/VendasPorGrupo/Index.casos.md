---
id: resources-js-pages-relatorios-vendasporgrupo-index-casos
casos: Vendas por categoria e por marca · /reports/product-sell-grouped-by
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela soma o que saiu de cada categoria ou marca; número diferente da clássica, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Vendas por categoria e por marca

> Derivados do `ReportController::productSellReportBy` (ramo `ajax()`: só venda `final`; quantidade = Σ (vendido − devolvido);
> subtotal = Σ quantidade × preço com imposto) e das abas "Por categoria" e "Por marca" da Blade, lidos em 2026-12-28, não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`](../../../../../tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RVG-01 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com vendas dentro e fora do período · Quando abro `/reports/product-sell-grouped-by` pelo menu, por favorito com filtros ou por
  link do sistema · Então recebo esta Page, já filtrada, por categoria ou, com `group_by=brand`, por marca · E as duas dão os mesmos números por período, com horário, por loja,
  categoria, marca, cliente e para quem só tem uma loja, que não vê a outra · E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-02 · O estoque soma todos os produtos do grupo · `must` `[T0]` `[valor]`
- **Medido antes:** na clássica a coluna "Estoque atual" traz o saldo de **um** dos produtos vendidos do grupo: a subconsulta não soma.
- **Aceite:** Dado uma categoria com dois produtos vendidos, saldos 10 e 5 · Então a tela nova mostra 15; a clássica mostra 10 ou 5 ·
  E quem só tem uma loja vê só o saldo dela.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-03 · Arquivo com as mesmas linhas · `should`
- **Aceite:** Quando exporto · Então o CSV traz categoria ou marca, estoque, quantidade e subtotal de todas as páginas, com os filtros da tela.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-04 · Só o meu negócio · `must` `[T0]`
- **Aceite:** Dado venda e saldo de outra empresa · Então não entram na soma, nem pedindo a loja dela no endereço.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-05 · Leituras ligadas e volta para a clássica · `should`
- **Aceite:** Dado a leitura por marca · Quando clico "Por categoria" · Então vou para ela com os mesmos filtros · E "Abrir a versão clássica"
  leva a `/reports/product-sell-report?classico=1`.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-06 · A tela diz quais produtos entram no estoque · `should`
- **Aceite:** Dado a leitura por categoria ou marca · Então a tela diz que o estoque soma só os produtos vendidos com os filtros escolhidos, não todos os do grupo.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVG-07 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
