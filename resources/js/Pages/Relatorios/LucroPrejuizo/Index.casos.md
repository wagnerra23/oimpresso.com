---
id: resources-js-pages-relatorios-lucroprejuizo-index-casos
casos: Lucro e prejuízo · /reports/profit-loss?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz se o negócio deu lucro; número diferente da Blade, ou movimento de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Lucro e prejuízo

> Thread `sistema/playbook/07`. Derivados do `ReportController::getProfitLoss` (números de `getProfitLossDetails`, com
> período padrão = ano fiscal), do `TransactionUtil::getProfitLossDetails` (lucro líquido = lucro bruto + arredondamento
> + recuperado + frete de venda + desconto de compra + despesa adicional de venda + desconto de devolução − recompensa −
> despesas − ajustes − fretes de transferência e de compra − despesa adicional de compra − desconto de venda) e do
> `net_gross_profit_report_details.blade.php` (CMV = estoque inicial − compras + estoque final), lidos em 2026-10-08 —
> não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/LucroPrejuizoReportPageTest.php`](../../../../../tests/Feature/Relatorios/LucroPrejuizoReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RLP-01 · Mesmos números que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado num local próprio uma venda finalizada de 100 (sem imposto) com frete de 10 e uma despesa de 30 ·
  Quando abro a tela nova e peço o HTML do partial da Blade · Então total de vendas, frete das vendas, total de despesas,
  lucro bruto e lucro líquido são os mesmos nos dois · E total de vendas 100, frete 10 e despesas 30 batem com a soma
  direta em `transactions` · E o lucro líquido = lucro bruto + 10 − 30.
- **Status: 🧪**

## UC-RLP-02 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma despesa do negócio 99 · Quando o 98 abre a tela nova no mesmo período · Então ela não entra no
  total de despesas · Dado usuário sem `profit_loss_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## UC-RLP-03 · Estoque pelo preço de venda só com a permissão do relatório de lucro · `must` `[T0]`
- **Aceite:** Dado usuário com `profit_loss_report.view` · Quando pede `/reports/get-stock-by-sell-price` · Então 200 com
  o estoque inicial e final · Dado usuário só com `stock_report.view`, ou sem nenhuma das duas · Então 403.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RLP-04 · Blocos com título visível e prejuízo dito em palavra · `should`
- **Aceite:** Dado a tela · Então os dois blocos (saídas e estoque inicial · entradas e estoque final) têm título visível · Dado lucro líquido negativo · Então ele aparece em vermelho e com a palavra "prejuízo no período" (não só a cor).
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RLP-04`.
- **Status: 🧪**

## Backlog
- [BACKLOG] Abas de lucro por produto, categoria, marca, local, venda, data, cliente e dia, como a Blade.

## UC-RLP-05 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/profit-loss` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, por loja e para quem só tem uma loja, que não vê a outra ·
  E filtro em lista no endereço (`start_date[]`) é ignorado, sem erro ·
  E sem `profit_loss_report.view` é 403 nas duas.
- **Só na clássica:** nada.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RLP-06 · O material gasto nas OS é custo, e a empresa pode desligar · `must` `[T0]` `[valor]`
- **Aceite:** Dado 3 peças de custo 10,00 gastas numa OS · Quando abro o relatório do mês · Então o lucro bruto e o líquido caem 30,00 e a linha
  "Material usado nas OS" mostra 30,00 · E na empresa que desligou a regra o lucro é o de antes · E o consumo da Fabricação e da facção não entra ·
  E a saída desfeita deixa de contar.
- **Origem:** ADR 0482 D15 e ADR 0514, US-PCP-035.
- **Teste:** `Modules/Producao/Tests/Feature/ConservacaoCustoMaterialOsTest.php`.
- **Status: 🧪**
