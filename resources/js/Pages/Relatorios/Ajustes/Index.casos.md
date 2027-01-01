---
id: resources-js-pages-relatorios-ajustes-index-casos
casos: Ajustes de estoque · /reports/stock-adjustment-report
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: total diferente da clássica, ou ajuste de outra loja, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Ajustes de estoque

> Derivados do `ReportController` (ramo `ajax()`) e da Blade, lidos em 2026-12-31, não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`](../../../../../tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RAJ-01 · O endereço abre a tela nova · `must` `[T0]`
- **Aceite:** Quando abro `/reports/stock-adjustment-report` pelo menu ou por favorito com filtros · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E sem `stock_report.view` é 403 nas duas e no arquivo.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAJ-02 · Totais, motivos e lista são os da clássica · `must` `[T0]` `[valor]` `[estoque]`
- **Aceite:** Dado ajustes em duas lojas, dentro e fora do período · Então os quatro totais, o total por motivo e a lista são os da clássica e os da conta à mão · E a soma da lista é o total do topo.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAJ-03 · Cada um vê o que a permissão deixa · `must` `[T0]` `[valor]`
- **Aceite:** Sem `view_purchase_price`, nenhum valor sai do servidor, e ajustes e peças continuam · Sem poder ver compras, a lista não aparece, os totais seguem e a tela diz por quê · Quem só vê as próprias compras vê só os próprios ajustes.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAJ-04 · Só as minhas lojas e o meu negócio · `must` `[T0]`
- **Aceite:** Dado quem só tem uma loja · Então vê só os ajustes dela · E ajuste de outra empresa não aparece.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAJ-05 · A ref. abre o ajuste na própria tela · `should`
- **Aceite:** Quando clico na ref. · Então vejo o detalhe do ajuste por cima do relatório, o mesmo da lista de ajustes.
- **Teste:** `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
