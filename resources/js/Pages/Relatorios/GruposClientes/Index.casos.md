---
id: resources-js-pages-relatorios-gruposclientes-index-casos
casos: Grupos de clientes · /reports/customer-group?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto cada grupo comprou; número diferente da Blade ou venda de outro negócio é incidente.
owner: wagner
last_run: "2026-12-14"
---

# Casos de Uso & Aceite — Grupos de clientes

> Thread `sistema/playbook/07`. Derivados do `ReportController::getCustomerGroup` (ramo `ajax()` do DataTable) e de
> `resources/views/report/customer_group.blade.php`, lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/GruposClientesReportPageTest.php`](../../../../../tests/Feature/Relatorios/GruposClientesReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RGC-01 · Mesmo período, mesmas linhas que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado no período vendas finais em dois grupos e uma venda em rascunho · Quando abro a tela nova e
  peço o JSON do DataTable da Blade no mesmo período · Então as linhas (grupo → total) são as mesmas e batem com
  a soma direta em `transactions` · E o rascunho não entra (controle).
- **Status: 🧪**

## UC-RGC-02 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado as mesmas vendas no negócio 99 · Quando o 98 abre a tela · Então as linhas não mudam · E
  `grupos` e `locais` não trazem nada do 99 · Dado usuário sem `contacts_report.view` · Então 403 na tela nova e
  na Blade.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RGC-03 · Participação de cada grupo no total · `should` `[valor]`
- **Aceite:** Dado vendas de dois grupos no período (750 e 80) · Quando abro a tela nova · Então o total do período é a soma das linhas (830) e as participações são 90,4% e 9,6% · E venda do negócio 99 não entra.
- **Status: 🧪**

## UC-RGC-04 · O menu abre a tela nova; a Blade só com `?classico=1` · `must`
- **Aceite:** Dado `/reports/customer-group` · Quando abro como o menu navega (sem `X-Inertia`) · Então recebo a Page ·
  E com `?classico=1` recebo a Blade, com `classico=1` no formulário · E o JSON do DataTable dela (XHR sem `X-Inertia`) não muda.
- **Origem:** [W] 2026-12-17, *"pode ligar as telas do React"* (grupo C das telas duplicadas; 0 acessos em 90 dias).
- **Teste:** `tests/Feature/Relatorios/GruposClientesReportPageTest.php` — `UC-RGC-04 cutover — o GET comum abre a Page; a Blade só com ?classico=1; o JSON do DataTable não muda`.
- **Status: ⬜** — vira 🧪 com o run da lane.

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).
