---
id: resources-js-pages-relatorios-impostos-index-casos
casos: Relatório de impostos (abas) · /reports/tax-details?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra imposto por alíquota; valor diferente da Blade, ou transação de outro negócio, é incidente fiscal.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Relatório de impostos (abas)

> Thread `sistema/playbook/07`. Derivados do `ReportController::getTaxDetails` (por aba: entrada = compra `received`, saída
> = venda `final`, despesa; coluna por alíquota = Σ imposto do item × (quantidade − devolvido), quebrando o imposto
> composto na proporção das alíquotas que o compõem, + o imposto da própria transação com a mesma quebra) e do
> `tax_report.blade.php` (ordem: entrada e despesa por data crescente, saída por data decrescente; rodapé por coluna),
> lidos em 2026-10-08 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/ImpostosReportPageTest.php`](../../../../../tests/Feature/Relatorios/ImpostosReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RIM-01 · Imposto por alíquota igual ao da Blade, com a quebra do composto · `must` `[T0]` `[valor]`
- **Aceite:** Dado uma compra com um item na alíquota de 10% (imposto 2 por unidade, 3 comprados, 1 devolvido), um item
  num imposto composto de 5% + 15% (imposto 4, 1 unidade) e imposto da própria compra de 5 na alíquota de 10% · Quando
  abro a aba entrada e peço o JSON do DataTable da Blade · Então as colunas são as mesmas nos dois: 10% = 9, 5% = 1,
  15% = 3, composto = 4.
- **Status: 🧪**

## UC-RIM-02 · Cada aba com o seu tipo de transação · `must`
- **Aceite:** Dado uma compra recebida, uma venda finalizada e uma despesa, todas com imposto · Quando troco de aba ·
  Então entrada mostra só a compra, saída só a venda e despesa só a despesa · E compra pendente e venda em rascunho não
  aparecem.
- **Status: 🧪**

## UC-RIM-03 · Paginação na ordem de cada aba · `must`
- **Aceite:** Dado mais compras do que cabem numa página · Quando abro a aba entrada · Então ela traz 25, da mais antiga
  para a mais recente, e a página 2 traz o resto · E o rodapé soma o total só das linhas da página.
- **Status: 🧪**

## UC-RIM-04 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma compra de um fornecedor do negócio 99 · Quando o 98 filtra por esse fornecedor · Então não vê nada
  · Dado usuário sem `tax_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## UC-RIM-05 · Resumo "saída menos entrada" igual ao da Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado uma compra com imposto 5 e um item com 2 de imposto (3 comprados, 1 devolvido), uma venda finalizada
  com imposto 12 e um item com 1 de imposto (2 vendidos), uma venda em rascunho e uma despesa com imposto 3 · Quando abro
  `/reports/tax-report?tela=nova` e peço o JSON do topo da Blade · Então a diferença é a mesma nos dois: 14 − 9 − 3 = 2.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RIM-06 · As abas de imposto à vista · `should`
- **Aceite:** Dado a tela de impostos · Então notas emitidas, notas de compra e as três do imposto antigo aparecem como abas, a atual marcada (`aria-selected`) · Quando clico outra aba · Então a tela pede a mesma rota com o `tipo` novo, mantendo local, contato e período, na página 1 · E sem transação o vazio diz o próximo passo.
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RIM-06`.
- **Status: 🧪**

## Backlog
- [BACKLOG] Abas que outros módulos injetam na página de impostos, como a Blade.

## UC-RIM-08 · O imposto vem das notas · `must` `[T0]` `[valor]`
- **Aceite:** Dado notas emitidas e notas de fornecedor que viraram compra recebida · Quando abro o relatório · Então ele abre em
  "Notas emitidas", com ICMS, ICMS-ST, Difal, IPI, PIS e Cofins iguais aos do XML autorizado, e "Notas de compra" ao lado · E nota de
  teste, de entrada emitida pela empresa ou sem XML aparece com aviso e não soma · E a cancelada não aparece · E quem é de uma loja só
  vê as dela · E o CSV traz todas as linhas do período.
- As abas do cadastro antigo de impostos viram "Imposto antigo: compras, vendas e despesas", com os números de antes (UC-RIM-01 a 05 e 07).
- **Fora:** nota de serviço (NFS-e), IBS e CBS; o mês fechado, com IBS e CBS, está na conferência do Fiscal.
- **Teste:** `tests/Feature/Relatorios/ImpostosDasNotasTest.php` e `tests/js/relatorios-usabilidade-onda-f.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIM-07 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/tax-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, por loja e para quem só tem uma loja, que não vê a outra ·
  E sem `tax_report.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RIM-09 · Contato com busca · `should`
- **Medido antes:** em Itens, abrir o filtro com 12.885 clientes travava a página por 6 segundos, e só dava para achar rolando.
- **Aceite:** Quando abro o filtro · Então vejo os 50 primeiros, quantos há no total e um campo de busca · E a busca vale na lista inteira, sem acento, por qualquer parte do nome ·
  E escolher filtra, "Todos" limpa e quem não existe recebe "Nada encontrado".
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/js/relatorios-seletor-com-busca.test.tsx`.
- **Status: 🧪**
