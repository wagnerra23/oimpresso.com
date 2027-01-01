---
id: resources-js-pages-relatorios-pagamentosvenda-index-casos
casos: Pagamentos de venda · /reports/sell-payment-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto entrou de cada venda; valor ou sinal diferente da Blade, ou pagamento de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Pagamentos de venda

> Thread `sistema/playbook/07`. Derivados do `ReportController::sellPaymentReport` (ramo `ajax()` do DataTable: troco
> devolvido negativo em `editColumn('amount')`, ordem por `paid_on` desc em `public/js/report.js`) e do rodapé da
> Blade (`sum_table_col` da página), lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/PagamentosVendaReportPageTest.php`](../../../../../tests/Feature/Relatorios/PagamentosVendaReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RPV-01 · Mesmos pagamentos e mesmo sinal que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado no período pagamentos de vendas de um cliente, um deles troco devolvido · Quando abro a tela nova
  e peço o JSON do DataTable da Blade com o mesmo filtro · Então os valores por pagamento são os mesmos (troco
  negativo), batem com a soma direta em `transaction_payments` · E o total da página é a soma das linhas exibidas.
- **Status: 🧪**

## UC-RPV-02 · Paginação no servidor, mais recente primeiro · `must`
- **Aceite:** Dado mais pagamentos do que cabem numa página · Quando abro a tela nova · Então ela traz 25 linhas, em
  ordem de `pago em` decrescente, e a página 2 traz o resto · E o total da página 1 é só das 25 da página 1.
- **Status: 🧪**

## UC-RPV-03 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado pagamentos do mesmo cliente-filtro no negócio 99 · Quando o 98 abre a tela · Então as linhas não
  mudam · E `clientes` e `locais` não trazem nada do 99 · Dado usuário sem `purchase_n_sell_report.view` · Então
  403 na tela nova e na Blade.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RPV-04 · Total do período acima da tabela · `must` `[T0]` `[valor]`
- **Aceite:** Dado pagamentos do cliente em duas páginas, um deles troco · Quando abro a tela nova · Então o total do período chega deferido (fora do primeiro desenho) e é a soma de todas as linhas das duas páginas, com o troco negativo, igual à soma direta em `transaction_payments` · E o rodapé "Total desta página" segue somando só a página.
- **Status: 🧪**

## UC-RPV-05 · O número da venda abre a venda · `should`
- **Aceite:** Dado um pagamento de venda · Quando abro a tela nova · Então a linha traz o id da venda e o número vira link para `/sells/{id}` (pagamento pai sem venda fica sem link).
- **Status: 🧪**

## UC-RPV-06 · Ordem por coluna no servidor · `should`
- **Aceite:** Dado pagamentos em duas páginas · Quando ordeno por valor crescente · Então o menor de todas as páginas vem primeiro na página 1 e o maior fica na última · E coluna fora da whitelist (`pago_em`, `valor`) volta para a ordem de sempre, sem erro.
- **Status: 🧪**

## UC-RPV-07 · Exportar CSV com os mesmos filtros · `should` `[T0]`
- **Aceite:** Dado o filtro da tela · Quando clico em Exportar CSV · Então baixo todas as linhas do filtro (não só a página), separador `;`, UTF-8 com BOM, valor como a tela mostra (o troco sai negativo, com o símbolo da moeda) · E pedir o cliente do negócio 99 traz só o cabeçalho · E sem `purchase_n_sell_report.view` é 403.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RPV-10 · Só os recebimentos das próprias vendas, quando a empresa liga a regra · `must` `[T0]` `[valor]`
- **Aceite:** Dado a regra de UC-RVP-09 ligada · Então quem só vê as próprias recebe só os pagamentos delas · E o recebimento de várias vendas de uma vez conta
  só a parte da venda dela · E, pedindo a própria comissão, vê todos os recebimentos que contam para ela, mesmo na venda lançada por outra pessoa · E a do colega não.
- **Origem:** achado do avaliador na leitura do segundo pacote dos relatórios (2026-12-28). Nasce desligada: ligar é decisão de cada empresa, com o sim de [W].
- **Teste:** `tests/Feature/Relatorios/SoAsPropriasNosRelatoriosTest.php` e `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Ações da linha da Blade: ver pagamento, baixar documento (abrir a venda: UC-RPV-05).
- [BACKLOG] Detalhe da forma de pagamento (nº do cheque, do cartão, da conta, nº da transação).

## UC-RPV-08 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/sell-payment-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, por loja e para quem só tem uma loja, que não vê a outra ·
  E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** a janela com o recibo do pagamento.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPV-09 · Busca pelo nº da venda ou cliente e detalhe da forma · `should` `[valor]`
- **Aceite:** Dado recebimentos de duas vendas · Quando busco o nº de uma · Então só o recebimento dela aparece e o total do
  período é o dele · E a forma diz o número do cheque, do cartão ou da conta.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPV-11 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPV-12 · Cliente com busca · `should`
- **Medido antes:** em Itens, abrir o filtro com 12.885 clientes travava a página por 6 segundos, e só dava para achar rolando.
- **Aceite:** Quando abro o filtro · Então vejo os 50 primeiros, quantos há no total e um campo de busca · E a busca vale na lista inteira, sem acento, por qualquer parte do nome ·
  E escolher filtra, "Todos" limpa e quem não existe recebe "Nada encontrado".
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/js/relatorios-seletor-com-busca.test.tsx`.
- **Status: 🧪**
