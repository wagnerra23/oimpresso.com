---
id: resources-js-pages-relatorios-mesas-index-casos
casos: Relatório por mesa · /reports/table-report
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto cada mesa vendeu; total diferente da Blade, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Relatório por mesa

> Thread `sistema/playbook/07`. Derivados do `ReportController::getTableReport` (ramo `ajax()`: só venda `final`; total =
> Σ `final_total` por mesa; período por data da venda) e do `table_report.blade.php` (período padrão = mês corrente;
> ordem pela coluna da mesa), lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/MesasReportPageTest.php`](../../../../../tests/Feature/Relatorios/MesasReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RME-01 · Mesmo total por mesa que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado uma mesa com duas vendas finalizadas no período (100 e 50), uma em rascunho e uma fora do período ·
  Quando abro a tela nova e peço o JSON do DataTable da Blade · Então o total é 150 nos dois e bate com a soma direta
  em `transactions`.
- **Status: 🧪**

## UC-RME-02 · Paginação pelo nome da mesa · `must`
- **Aceite:** Dado mais mesas do que cabem numa página · Quando abro a tela nova · Então ela traz 25, em ordem de nome,
  e a página 2 traz o resto.
- **Status: 🧪**

## UC-RME-03 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma venda numa mesa do negócio 99 · Quando o 98 pede o local dela · Então não vê nada · Dado usuário
  sem `purchase_n_sell_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## UC-RME-04 · Só os locais que o usuário pode ver · `must` `[T0]`
- **Aceite:** Dado mesas com vendas no local A e no local B · Quando um usuário que só pode ver o local A abre a tela nova
  ou pede o JSON da Blade sem escolher local · Então vê só a mesa do A · Dado usuário sem local nenhum · Então não vê
  mesa nenhuma (mesmo desenho do #8986).
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RME-05 · Total do período e participação de cada mesa · `should` `[valor]`
- **Aceite:** Dado 26 mesas no período (duas páginas) · Quando abro a tela nova · Então o total do período chega deferido e soma as mesas das duas páginas (585) · E cada mesa da página mostra sua participação nele (1,7% para a de 10, 6,0% para a de 35) · E venda do negócio 99 não entra.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RME-06 · O endereço abre a tela nova · `must` `[T0]`
- **Aceite:** Quando abro `/reports/table-report` pelo menu ou por favorito com filtros · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E sem `purchase_n_sell_report.view` é 403 nas duas e no arquivo.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RME-07 · Arquivo e impressão · `should`
- **Aceite:** Quando exporto · Então o CSV traz cada mesa do filtro com o total, o mesmo da clássica · E a folha impressa sai sem menu.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.
