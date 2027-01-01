---
id: resources-js-pages-relatorios-validade-index-casos
casos: Validade de estoque · /reports/stock-expiry
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz quanto ainda há de cada lote e quando vence; saldo diferente da Blade, ou estoque de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Validade de estoque

> Thread `sistema/playbook/07`. Derivados do `ReportController::getStockExpiryReport` (ramo `ajax()`: só produto com
> controle de estoque; saldo = comprado − vendido − ajustado − devolvido, agrupado por variação × validade × lote; saldo
> zero fica fora; filtro "Ver estoque" = validade até a data da faixa; ordem pela validade, crescente, no `report.js`) e
> do rodapé da Blade, lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ValidadeReportPageTest.php`](../../../../../tests/Feature/Relatorios/ValidadeReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RVL-01 · Mesmo saldo que a Blade · `must` `[T0]` `[estoque]`
- **Aceite:** Dado um lote comprado de 10, com 3 vendidos, 1 ajustado e 1 devolvido · Quando abro a tela nova e peço o
  JSON do DataTable da Blade · Então o saldo é 5 nos dois e bate com a conta direta em `purchase_lines` · E um lote já
  zerado não aparece.
- **Status: 🧪**

## UC-RVL-02 · Filtro de faixa de validade · `must`
- **Aceite:** Dado um lote que vence em 5 dias e outro em 2 anos · Quando escolho "vence em 1 semana" · Então só o
  primeiro aparece.
- **Status: 🧪**

## UC-RVL-03 · Paginação pela validade · `must`
- **Aceite:** Dado mais lotes do que cabem numa página · Quando abro a tela nova · Então ela traz 25, do que vence antes
  para o que vence depois, e a página 2 traz o resto · E o rodapé soma o saldo só das linhas da página.
- **Status: 🧪**

## UC-RVL-04 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado um lote do negócio 99 · Quando o 98 abre a tela nova · Então não o vê · Dado usuário sem
  `stock_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RVL-05 · Vencido e vence em N dias · `should`
- **Aceite:** Dado lotes que venceram há 3 dias, vencem hoje, em 10 e em 60 dias · Quando abro a tela nova · Então cada linha traz os dias até vencer contados no servidor no fuso do negócio (-3, 0, 10, 60) · E a tela mostra o selo "vencido há 3 dias", "vence hoje" e "vence em 10 dias" (o de 60 fica sem selo).
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RVL-06 · O endereço abre a tela nova · `must` `[T0]`
- **Aceite:** Quando abro `/reports/stock-expiry` pelo menu ou por favorito com filtros · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E sem `stock_report.view` é 403 nas duas e no arquivo.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVL-07 · Subcategoria, fabricação, busca e arquivo · `should`
- **Aceite:** Dado uma categoria com subcategoria · Então escolho a subcategoria, e onde há Fabricação, só os fabricados · E a busca por produto, SKU, lote ou loja vale em todas as páginas · E os saldos são os da clássica com os mesmos filtros · E o CSV traz as linhas do filtro.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVL-08 · No celular, o saldo e a validade vêm perto do nome · `should`
- **Aceite:** Dado uma tela de 360 · Então produto, saldo e validade aparecem sem arrastar, e o total da página também · E o selo do vencimento aparece inteiro, mesmo com o total em mais de uma unidade · E o local vai embaixo do nome.
- **Teste:** `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.
