---
id: resources-js-pages-relatorios-atendentes-index-casos
casos: Atendentes · /reports/service-staff-report
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: total diferente da clássica, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Atendentes

> Derivados do `ReportController` (ramo `ajax()`) e da Blade, lidos em 2026-12-31, não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`](../../../../../tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RAT-01 · O endereço abre a tela nova · `must` `[T0]`
- **Aceite:** Quando abro `/reports/service-staff-report` pelo menu ou por favorito com filtros · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E sem `sales_representative.view` é 403 nas duas e no arquivo.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAT-02 · Os números são os da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado vendas com atendente, desconto em porcentagem e imposto · Quando filtro por período, loja ou atendente · Então subtotal, desconto, imposto e total são os que a clássica pede a `/sells` e os da conta à mão · E o total por atendente soma todas as páginas.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAT-03 · Só as minhas lojas e o meu negócio · `must` `[T0]`
- **Aceite:** Dado quem só tem uma loja · Então vê só as vendas dela · E venda de outra empresa não aparece.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAT-05 · Sem nenhuma permissão de venda, a tela abre com o aviso · `must` `[T0]`
- **Aceite:** Dado quem tem só a permissão do relatório · Então a tela abre com o aviso de que o acesso não inclui as vendas, sem lista, sem total por atendente e sem exportar ·
  E o arquivo é 403 · E com qualquer permissão que abre a lista de Vendas, vejo as mesmas vendas que ela mostra.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php` e `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAT-04 · Só as próprias vendas, para quem só vê as próprias · `must` `[T0]`
- **Aceite:** Dado quem na lista de Vendas só vê as que criou · Então aqui também, na lista e no total por atendente · E quem lá só vê as pagas, as a receber, as parciais ou as vencidas recebe o mesmo recorte.
- **Teste:** `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RAT-06 · No celular, o total vem perto do atendente · `should`
- **Aceite:** Dado uma tela de 360 · Então venda, atendente e total aparecem sem arrastar, nas duas leituras, e o total da página também.
- **Teste:** `tests/js/relatorios-itens-ajustes-atendentes.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
