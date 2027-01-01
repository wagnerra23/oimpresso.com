---
id: resources-js-pages-relatorios-caixa-index-casos
casos: Caixa (registro) · /reports/register-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto entrou em cada caixa; total diferente da Blade, ou caixa de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Caixa (registro)

> Thread `sistema/playbook/07`. Derivados do `ReportController::getRegisterReport` (ramo `ajax()`: valores por forma de
> `TransactionUtil::registerReport` e a coluna `total`, que somava as 13 formas inline) e do `footerCallback` da Blade
> (soma por coluna da página), lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/CaixaReportPageTest.php`](../../../../../tests/Feature/Relatorios/CaixaReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RCX-01 · Mesmos valores e mesmo total que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado um caixa com recebimentos de venda em dinheiro, cartão e uma forma personalizada (e uma devolução,
  que não entra) · Quando abro a tela nova e peço o JSON do DataTable da Blade · Então os valores por forma e o total
  são os mesmos nos dois, batem com a soma direta em `cash_register_transactions` · E o total da Blade continua
  igual à soma das formas (a conta saiu do `addColumn` e foi para `totalDoCaixa`).
- **Status: 🧪**

## UC-RCX-02 · Paginação na ordem da Blade e rodapé da página · `must`
- **Aceite:** Dado mais caixas do que cabem numa página · Quando abro a tela nova · Então ela traz 25, do mais antigo
  para o mais novo, e a página 2 traz o resto · E o rodapé soma só as linhas da página.
- **Status: 🧪**

## UC-RCX-03 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado um caixa do negócio 99 · Quando o 98 abre a tela · Então não o vê · E `usuarios` não traz usuário
  do 99 · Dado usuário sem `register_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RCX-04 · A linha abre o fechamento do caixa · `should` `[T0]`
- **Aceite:** Dado um caixa no período · Quando abro a tela nova com `view_cash_register` · Então a linha traz o link `/cash-register/{id}` (o mesmo detalhe do botão "Ver" da Blade), aberto em outra aba · E sem a permissão não há link · E caixa do negócio 99 não vira link.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## Backlog
- Nenhum item: ver caixa é o UC-RCX-04 e fechar caixa, o UC-RCX-06.

## UC-RCX-05 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/register-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período e para quem só tem uma loja, que não vê a outra ·
  E sem `register_report.view` é 403 nas duas.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RCX-07 · Adiantamento, outros e forma personalizada só ocupam coluna quando têm movimento · `should`
- **Aceite:** Dado as formas adiantamento, outros e as sete personalizadas · Quando nenhuma linha da página tem valor numa delas · Então a coluna
  não aparece, o total não muda e o CSV continua com todas.
- **Teste:** `tests/js/relatorios-onda-f-backend.test.tsx`.
- **Status: 🧪**

## UC-RCX-06 · "Fechar caixa" no caixa aberto · `must`
- **Aceite:** Dado um caixa aberto · Quando tenho `close_cash_register` · Então a linha leva à contagem daquele caixa
  (`/cash-register/close-register/{id}`, tela de Fechamento) · E não passa pela versão antiga ([W] 2027-01-01) ·
  E sem a permissão, ou com o caixa fechado, o link não aparece.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RCX-08 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.
