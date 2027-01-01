---
id: resources-js-pages-relatorios-tendencia-index-casos
casos: Produtos em tendência · /reports/trending-products?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o ranking orienta compra e estoque; ordem ou quantidade diferente da Blade, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Produtos em tendência

> Thread `sistema/playbook/07`. Derivados do `ReportController::getTrendingProducts` + `ProductUtil::getTrendingProducts`
> (quantidade vendida − devolvida, só venda `final`, limite 5 por padrão), lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/TendenciaReportPageTest.php`](../../../../../tests/Feature/Relatorios/TendenciaReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RTE-01 · Mesmo período, mesmo ranking que o gráfico da Blade · `must` `[T0]`
- **Aceite:** Dado no período vendas finais de dois produtos (uma com devolução parcial) e uma venda em rascunho ·
  Quando abro a tela nova e a Blade no mesmo período · Então os produtos, a ordem e as quantidades da Page são os do
  gráfico da Blade e batem com a soma direta em `transaction_sell_lines` (quantidade − devolvida) · E o rascunho não
  entra (controle).
- **Status: 🧪**

## UC-RTE-02 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado vendas do mesmo período no negócio 99 · Quando o 98 abre a tela · Então o ranking não muda · E
  `locais` não traz local do 99 · Dado usuário sem `trending_product_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RTE-03 · Nº de produtos aplica ao confirmar e diz o mínimo · `should`
- **Aceite:** Dado o campo Nº de produtos · Quando digito · Então nada é consultado · Quando aperto Enter ou saio do campo · Então a tela pede o ranking com o novo `limit` · Dado o campo vazio ou menor que 1 · Então nada é consultado e o campo diz "Use 1 ou mais." (`aria-invalid`).
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RTE-03`.
- **Status: 🧪**

## UC-RTE-04 · O menu abre a tela nova; a Blade só com `?classico=1` · `must`
- **Aceite:** Dado `/reports/trending-products` · Quando abro como o menu navega (sem `X-Inertia`) · Então recebo a Page ·
  E com `?classico=1` recebo a Blade, cujo formulário de filtro leva `classico=1` para não cair na Page.
- **Origem:** [W] 2026-12-17, *"pode ligar as telas do React"* (grupo C das telas duplicadas; 0 acessos em 90 dias).
- **Teste:** `tests/Feature/Relatorios/TendenciaReportPageTest.php` — `UC-RTE-04 cutover — o GET comum abre a Page; a Blade só com ?classico=1, que o filtro leva adiante`.
- **Status: ⬜** — vira 🧪 com o run da lane.

## UC-RTE-05 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/TendenciaReportPageTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Filtro de subcategoria (na Blade carrega por AJAX a partir da categoria).
- [BACKLOG] Gráfico de colunas, como a Blade e o protótipo.
- [BACKLOG] Colunas "Categoria" e "Total vendido (R$)" do protótipo — exigem a consulta (`ProductUtil::getTrendingProducts`) devolver categoria e valor; hoje devolve só produto, SKU, unidade e quantidade.
