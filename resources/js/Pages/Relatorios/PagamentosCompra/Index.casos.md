---
id: resources-js-pages-relatorios-pagamentoscompra-index-casos
casos: Pagamentos de compra · /reports/purchase-payment-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto foi pago a cada fornecedor; valor diferente da Blade, ou pagamento de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Pagamentos de compra

> Thread `sistema/playbook/07`. Derivados do `ReportController::purchasePaymentReport` (ramo `ajax()` do DataTable;
> ordem por `paid_on` desc em `public/js/report.js`) e do rodapé da Blade (`sum_table_col` da página), lidos em
> 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/PagamentosCompraReportPageTest.php`](../../../../../tests/Feature/Relatorios/PagamentosCompraReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RPC-01 · Mesmos pagamentos e mesmos valores que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado no período pagamentos de compras de um fornecedor · Quando abro a tela nova e peço o JSON do
  DataTable da Blade com o mesmo filtro · Então os valores por pagamento são os mesmos e batem com a soma direta em
  `transaction_payments` · E o total da página é a soma das linhas exibidas.
- **Status: 🧪**

## UC-RPC-02 · Paginação no servidor, mais recente primeiro · `must`
- **Aceite:** Dado mais pagamentos do que cabem numa página · Quando abro a tela nova · Então ela traz 25 linhas, em
  ordem de `pago em` decrescente, e a página 2 traz o resto · E o total da página 1 é só das 25 da página 1.
- **Status: 🧪**

## UC-RPC-03 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado pagamentos de um fornecedor do negócio 99 · Quando o 98 pede esse fornecedor · Então não vê nada
  · E `fornecedores` e `locais` não trazem nada do 99 · Dado usuário sem `purchase_n_sell_report.view` · Então 403 na
  tela nova e na Blade.
- **Status: 🧪**

> Onda F-backend (2026-12-14): consulta e prop mudaram só onde está dito abaixo; nenhuma fórmula de valor existente mudou.

## UC-RPC-04 · Total do período acima da tabela · `must` `[T0]` `[valor]`
- **Aceite:** Dado pagamentos do fornecedor em duas páginas · Quando abro a tela nova · Então o total do período chega deferido e é a soma de todas as linhas das duas páginas, igual à soma direta em `transaction_payments` · E o rodapé "Total desta página" segue somando só a página.
- **Status: 🧪**

## UC-RPC-05 · A referência da compra abre a compra · `should`
- **Aceite:** Dado um pagamento de compra · Quando abro a tela nova · Então a linha traz o id da compra e a referência vira link para `/purchases/{id}`.
- **Status: 🧪**

## UC-RPC-06 · Ordem por coluna no servidor · `should`
- **Aceite:** Dado pagamentos em duas páginas · Quando ordeno por valor crescente · Então a ordem vale em todas as páginas · E coluna fora da whitelist volta para a ordem de sempre.
- **Status: 🧪**

## UC-RPC-07 · Exportar CSV com os mesmos filtros · `should` `[T0]`
- **Aceite:** Dado o filtro da tela · Quando clico em Exportar CSV · Então baixo todas as linhas do filtro, `;`, UTF-8 com BOM, valor como a tela · E o fornecedor do 99 traz só o cabeçalho · E sem a permissão é 403.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## Backlog
- [BACKLOG] Ações da linha da Blade: ver pagamento, baixar documento (abrir a compra: UC-RPC-05).
- [BACKLOG] Detalhe da forma de pagamento (nº do cheque, do cartão, da conta, nº da transação).

## UC-RPC-08 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com movimento dentro e fora do período · Quando abro `/reports/purchase-payment-report` pelo menu, por favorito com
  filtros ou por link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, por loja e para quem só tem uma loja, que não vê a outra ·
  E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** a janela com o recibo do pagamento.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPC-09 · Busca pela ref., detalhe da forma e documento · `should` `[valor]`
- **Aceite:** Dado pagamentos de duas compras · Quando busco a ref. de uma · Então só o pagamento dela aparece e o total do
  período é o dele · E a forma diz o número do cheque, do cartão ou da conta · E o documento anexado baixa pela linha.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPC-10 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/TelaNovaPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RPC-11 · Fornecedor com busca · `should`
- **Medido antes:** em Itens, abrir o filtro com 12.885 clientes travava a página por 6 segundos, e só dava para achar rolando.
- **Aceite:** Quando abro o filtro · Então vejo os 50 primeiros, quantos há no total e um campo de busca · E a busca vale na lista inteira, sem acento, por qualquer parte do nome ·
  E escolher filtra, "Todos" limpa e quem não existe recebe "Nada encontrado".
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/js/relatorios-seletor-com-busca.test.tsx`.
- **Status: 🧪**
