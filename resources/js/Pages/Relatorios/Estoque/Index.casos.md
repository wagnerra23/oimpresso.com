---
id: resources-js-pages-relatorios-estoque-index-casos
casos: Relatório de estoque · /reports/stock-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz quanto há e quanto vale o estoque; número diferente da Blade, ou estoque de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Relatório de estoque

> Thread `sistema/playbook/07`. Derivados do `ReportController::getStockReport` (linhas de
> `ProductUtil::getProductStockDetails`; valor pela venda = estoque × preço do grupo, ou de venda; lucro potencial = valor
> pela venda − valor pela compra; preço só com `access_default_selling_price`) e do `stock_report_table.blade.php`
> (colunas de valor só com `view_product_stock_value`; ordem pelo SKU, crescente; rodapé somando a página), lidos em
> 2026-10-08 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/EstoqueReportPageTest.php`](../../../../../tests/Feature/Relatorios/EstoqueReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RES-01 · Estoque e valores iguais aos da Blade · `must` `[T0]` `[estoque]` `[valor]`
- **Aceite:** Dado num local próprio um produto com estoque 7, preço de venda 20, comprado 7 a 12 e 2 vendidos · Quando
  abro a tela nova e peço o JSON do DataTable da Blade · Então estoque, valor pela compra, valor pela venda, lucro
  potencial e vendido são os mesmos nos dois e batem com a conta à mão: 7 · 84 · 140 · 56 · 2.
- **Status: 🧪**

## UC-RES-02 · Preço e valores só com a permissão, como na Blade · `must` `[T0]`
- **Aceite:** Dado usuário sem `view_product_stock_value` · Quando abro a tela nova · Então as colunas de valor não vêm ·
  Dado usuário sem `access_default_selling_price` · Então o preço de venda não vem.
- **Status: 🧪**

## UC-RES-03 · Paginação pelo SKU · `must`
- **Aceite:** Dado mais produtos do que cabem numa página · Quando abro a tela nova · Então ela traz 25, em ordem de SKU,
  e a página 2 traz o resto.
- **Status: 🧪**

## UC-RES-04 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado estoque num local do negócio 99 · Quando o 98 pede esse local · Então não vê nada · Dado usuário sem
  `stock_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## UC-RES-05 · O JSON da Blade também esconde os valores sem a permissão · `must` `[T0]`
- **Aceite:** Dado usuário com `view_product_stock_value` · Quando pede o JSON do DataTable · Então vêm valor pela compra,
  pela venda e lucro potencial (84 · 140 · 56) · Dado usuário sem a permissão · Então as três colunas vêm vazias.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RES-07 · Busca por nome ou SKU no servidor · `should` `[T0]`
- **Aceite:** Dado produtos com o termo no nome ou no SKU · Quando busco · Então vêm só os do meu negócio que casam, em todas as páginas, e a paginação conta só o resultado · E `%`/`_` na busca são texto.
- **Status: 🧪**

## UC-RES-08 · Ordem por SKU ou por produto · `should`
- **Aceite:** Dado produtos com SKU e nome em ordens opostas · Quando ordeno por produto ou por SKU decrescente · Então a tabela segue a ordem pedida · E coluna fora da whitelist volta para SKU crescente.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RES-06 · Abaixo do mínimo dito com texto · `should`
- **Aceite:** Dado um produto abaixo do alerta de estoque · Então a linha, além do fundo, leva o selo "abaixo do mínimo" · E o produto acima do alerta não leva.
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RES-06`.
- **Status: 🧪**

## UC-RES-09 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com estoque · Quando abro `/reports/stock-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por loja e para quem só tem uma loja, que não vê a outra ·
  E sem `stock_report.view` é 403 nas duas.
- **Só na clássica:** a janela de preços por grupo.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RES-11 · O resumo do topo e o total da tabela medem coisas diferentes, e a tela diz o quê · `must` `[valor]` `[estoque]`
- **Aceite:** Dado 10 peças compradas a 12 e 3 vendidas a 20, pelas telas de compra e venda · Quando abro o relatório · Então o
  resumo e o total da tabela dão os mesmos 84 e 140 · E com uma compra pendente de 5, o resumo passa a 144 e 240 e a tabela
  continua em 84 e 140 · E com uma venda acima do saldo, a tabela fica negativa e o resumo não · E a clássica dá os mesmos
  números nos dois lugares · E a nota de cada bloco diz o que ele mede.
- **Regra:** o resumo soma o que foi comprado até hoje, recebido ou não, menos o vendido, em todas as páginas; a tabela usa o
  saldo de cada local e só a página. São as duas contas que a clássica já mostrava; nenhuma mudou.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php` e `tests/js/relatorios-onda-f-backend.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RES-10 · Resumo, histórico, subcategoria, fabricação e campos personalizados · `must` `[valor]` `[estoque]`
- **Aceite:** Dado produto com subcategoria e campo personalizado · Quando filtro por loja, categoria e subcategoria · Então
  o resumo do topo (compra, venda, lucro potencial, margem) é o de `/reports/get-stock-value` · E a linha abre o histórico
  do produto naquela loja · E o campo personalizado aparece quando tem nome ou está preenchido · E sem
  `view_product_stock_value` não há resumo nem coluna de valor, nem no CSV.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.
