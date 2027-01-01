---
id: resources-js-pages-relatorios-vendasproduto-index-casos
casos: Vendas por produto · /reports/product-sell-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto saiu de cada produto e por quanto; número diferente da Blade, ou venda de outro negócio, é incidente.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Vendas por produto

> Thread `sistema/playbook/07`. Derivados do `ReportController::getproductSellReport` (ramo `ajax()`: só venda `final`;
> quantidade = vendido − devolvido; subtotal = quantidade × preço com imposto; ordem pelo nº da venda, decrescente, no
> `report.js`) e do rodapé da aba "Detalhado" da Blade (`sum_table_col` e `__sum_stock` ignoram a linha filha de combo),
> lidos em 2026-10-07 — não do `Index.tsx`.
> Teste: [`tests/Feature/Relatorios/VendasProdutoReportPageTest.php`](../../../../../tests/Feature/Relatorios/VendasProdutoReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-RVP-01 · Mesma quantidade e mesmo subtotal que a Blade · `must` `[T0]` `[valor]`
- **Aceite:** Dado um item de venda finalizada de 5 a 20 com imposto, 1 devolvido · Quando abro a tela nova e peço o JSON
  do DataTable da Blade · Então quantidade e subtotal são os mesmos nos dois e batem com a conta direta em
  `transaction_sell_lines` (4 · 80) · E venda em rascunho não aparece.
- **Status: 🧪**

## UC-RVP-02 · Rodapé da página sem a linha filha de combo · `must` `[valor]`
- **Aceite:** Dado um combo (linha mãe 2 a 30 e linha filha 2 a 10) · Quando abro a tela nova · Então as duas linhas
  aparecem · E o rodapé soma só a mãe: quantidade 2, subtotal 60.
- **Status: 🧪**

## UC-RVP-03 · Paginação pelo nº da venda · `must`
- **Aceite:** Dado mais itens do que cabem numa página · Quando abro a tela nova · Então ela traz 25, em ordem de nº da
  venda decrescente, e a página 2 traz o resto.
- **Status: 🧪**

## UC-RVP-04 · Só o meu negócio, com a mesma permissão da Blade · `must` `[T0]`
- **Aceite:** Dado uma venda a um cliente do negócio 99 · Quando o 98 pede esse cliente · Então não vê nada · E
  `clientes` não traz o do 99 · Dado usuário sem `purchase_n_sell_report.view` · Então 403 na tela nova e na Blade.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhuma consulta, conta ou prop mudou; os UCs acima seguem valendo como estão. Enquanto a tela consulta, a tabela esmaece e anuncia "Atualizando o relatório…"; se a consulta falha, a tela diz o que aconteceu e oferece "Tentar de novo" (repete a mesma consulta); o vazio diz o próximo passo; o período só consulta com a data completa (o ano sendo digitado não dispara consulta). Teste dos componentes: [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx).

## UC-RVP-05 · As cinco leituras de vendas por produto ligadas · `should`
- **Aceite:** Dado esta tela · Então a barra mostra Detalhado (marcado), Com a compra de origem, Agrupado por dia, Por categoria e Por marca · Quando clico outra leitura · Então vou para a rota dela com `tela=nova` e os mesmos filtros (cliente, grupo, local, categoria, marca, período).
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-RVP-05`.
- **Status: 🧪**

## UC-RVP-06 · O endereço abre a tela nova, com os números da clássica · `must` `[T0]` `[valor]`
- **Aceite:** Dado duas lojas com vendas dentro e fora do período · Quando abro `/reports/product-sell-report` pelo menu, por favorito com filtros ou por
  link do sistema · Então recebo esta Page, já filtrada · E com `?classico=1`, que nenhuma tela oferece mais ([W] 2027-01-01), recebo a Blade · E as duas dão os mesmos números por período, com horário, por loja,
  categoria, marca, cliente e para quem só tem uma loja, que não vê a outra · E sem `purchase_n_sell_report.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVP-07 · Horário dentro do período · `must` `[valor]`
- **Aceite:** Dado uma venda às 18h30 do último dia · Quando escolho "Das 08:00 às 18:00" · Então ela não entra, nesta e nas outras
  quatro leituras, com os mesmos números da clássica · E cada horário fica desligado sem a data do seu lado.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php` e `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVP-08 · Campos personalizados, busca, venda e arquivo · `should`
- **Aceite:** Dado que a empresa nomeou o campo personalizado 1 do produto · Então a coluna aparece com esse nome, na tela e no CSV, e a
  busca a encontra; sem nome, não aparece, como na clássica · E o nº da venda abre a venda · E desconto e imposto só ocupam coluna quando
  alguma linha da página os tem; o CSV leva todas.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVP-09 · Só as próprias vendas, quando a empresa liga a regra · `must` `[T0]`
- **Aceite:** Dado quem na lista de Vendas só vê as próprias · Com a regra "Só as próprias vendas também nos relatórios" (Segurança › Regras) desligada · Então
  as cinco abas mostram tudo, como sempre · E ligada · Então mostram só as que a pessoa criou, as de comissão dela conforme a permissão e as da equipe,
  na nova, na clássica e no CSV, com o aviso na tela · E quem vê todas as vendas, ou é de outra empresa, não muda.
- **Origem:** achado do avaliador na leitura do segundo pacote dos relatórios (2026-12-28). Nasce desligada: ligar é decisão de cada empresa, com o sim de [W].
- **Teste:** `tests/Feature/Relatorios/SoAsPropriasNosRelatoriosTest.php` e `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVP-10 · Uma data só também filtra · `must` `[valor]`
- **Medido antes:** com só uma das datas preenchida, a tela mostrava a data e a lista vinha inteira, sem aviso.
- **Aceite:** Dado movimento em junho e em julho · Quando preencho só "De" 01/07 · Então vejo de julho em diante · E só "Até" 30/06 · Então vejo até junho, com o dia 30 inteiro ·
  E cada metade dá os números do período fechado · E cada horário vale com a data do seu lado.
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-RVP-11 · Cliente, nas cinco leituras, com busca · `should`
- **Medido antes:** em Itens, abrir o filtro com 12.885 clientes travava a página por 6 segundos, e só dava para achar rolando.
- **Aceite:** Quando abro o filtro · Então vejo os 50 primeiros, quantos há no total e um campo de busca · E a busca vale na lista inteira, sem acento, por qualquer parte do nome ·
  E escolher filtra, "Todos" limpa e quem não existe recebe "Nada encontrado".
- **Origem:** teste dos filtros em produção pedido pelo [W] em 2027-01-01, e o sim dele ao conserto.
- **Teste:** `tests/js/relatorios-seletor-com-busca.test.tsx`.
- **Status: 🧪**

## Backlog
- [BACKLOG] Ordenar clicando em qualquer coluna, como a Blade.
