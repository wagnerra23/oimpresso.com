---
id: resources-js-pages-report-salesrepresentative-index-casos
casos: Comissão por vendedor · /reports/sales-representative-report?tela=nova
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela mostra quanto o vendedor recebe; número diferente do relatório antigo ou comissão de outro negócio é incidente.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Comissão por vendedor

> Thread `comissoes/playbook/02`. Derivados da ficha da thread e do `ReportController` (linhas 1221–1360) +
> `public/js/report.js` (`salesRepresentativeTotal*`), medidos em 2026-10-06 — não do `Index.tsx`.
> Teste: [`tests/Feature/Users/SalesRepresentativeReportPageTest.php`](../../../../../tests/Feature/Users/SalesRepresentativeReportPageTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC · ⬜ não verificado · ❌ quebrou.

## UC-COM-03 · Mesmo filtro, mesmo total que o relatório antigo · `must` `[T0]` `[valor]`
- **Aceite:** Dado vendedor (5%), período e local, com uma venda de 2 × 150 · Quando peço
  `/reports/sales-representative-total-commission` · Então `total_sales_with_commission = 300` e
  `total_commission = 15`, igual à conta refeita no teste · E outro vendedor no mesmo filtro dá 0 (controle
  positivo) · E a Page `Report/SalesRepresentative/Index` não recebe total nenhum: mostra o JSON dos mesmos
  três endpoints que a Blade usa.
- **Status: 🧪**

## UC-COM-04 · Mesma permissão da Blade, vendedores só do meu negócio · `must` `[T0]`
- **Medido antes:** a Blade e os três endpoints exigem só `sales_representative.view`, e o filtro de vendedor
  lista todos os usuários do negócio — ela **não** trava no usuário logado. A tela mantém (travar é decisão [W]).
- **Aceite:** Dado `sales_representative.view` · Então `vendedores` traz usuário do meu negócio e não traz o
  de outro negócio · Dado usuário sem a permissão · Então 403, na tela nova e na Blade.
- **Status: 🧪**

## UC-COM-05 · O abatimento da devolução sai da base da comissão · `must` `[T0]` `[valor]`
- **Aceite:** Dado o vendedor com uma venda de 10 × 100,00 + 1 × 500,00 = 1.500,00 · Quando uma devolução devolve 2 un e abate 10% do item de 500,00 · Então `total_sales_with_commission` = (10 − 2) × 100,00 + 500,00 − 50,00 = 1.250,00 · O abatimento entra pelo preço sem imposto (proporção `unit_price / unit_price_inc_tax`) e só conta de ocorrência efetivada (nem rascunho nem cancelada) · A mesma base vale no relatório do app (`/api/app/relatorios`) e na folha do Essentials · A consulta pela outra empresa dá 0 · Sem abatimento, nada muda no número de hoje.
- **Teste:** `tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php` — `UC-COM-05`.
- **Status: 🧪**

## UC-SBCOM-01 · A venda nasce com o % de comissão do cliente congelado · `must` `[T0]` `[valor]`
- **Medido antes (Delphi Sabor Brasil, `COMISSAO_FINANCEIRO`, 2026-10-29):** o % do lançamento é o gravado na
  venda (`VENDA.COMISSAO_REPRESENTANTE`) em 1.318 de 1.643 lançamentos, e o % atual do cliente em só 1.105 —
  o cliente muda de % e a venda antiga não.
- **Aceite:** Dado cliente com `comissao_representante_percentual = 7,5` · Quando nasce a venda dele · Então
  `transactions.comissao_cliente_percentual = 7,5` · E mudar o cliente para 15 depois não muda a venda · Dado
  cliente sem % · Então a venda nasce sem % (a regra não liga para ele).
- Teste: [`tests/Feature/Sells/ComissaoPorClienteContratoTest.php`](../../../../../tests/Feature/Sells/ComissaoPorClienteContratoTest.php), lane `sells-pest.yml`.
- **Status: 🧪**

## UC-SBCOM-02 · Cada parcela gera parcela × % da venda; só a recebida é liberada · `must` `[T0]` `[valor]`
- **Medido antes:** no Delphi a comissão é uma linha por parcela e `VALOR_COMISSAO = VALOR × PERC / 100` em
  1.643 de 1.643; `VALOR` é o valor da parcela do financeiro em 1.641 de 1.643, e a soma das parcelas é o total
  da nota, com ST, em 981 de 1.011 vendas (325 das 330 com ST). Nenhuma venda tinha frete.
- **Aceite:** Dado venda de 3.000,00 a 10% com três parcelas (1.200,00 quitada · 900,00 vencida · 900,00 a
  vencer) · Quando calculo o período · Então liberada 120,00, vencida 90,00, aberta 90,00 · E a soma é 300,00 =
  3.000,00 × 10% (segundo caminho).
- **Status: 🧪**

## UC-SBCOM-03 · Venda sem % não entra; parcela paga depois passa a liberada · `must` `[T0]` `[valor]`
- **Aceite:** Dado uma venda sem % do cliente no mesmo período · Então ela não aparece · Quando a parcela
  vencida é quitada · Então liberada 210,00, vencida 0, aberta 90,00.
- **Status: 🧪**

## UC-SBCOM-04 · Rota com a permissão do relatório; outra empresa fora · `must` `[T0]`
- **Aceite:** `GET /reports/comissao-por-cliente?inicio&fim` · Dado usuário sem `sales_representative.view` ·
  Então 403 · Dado venda de outra empresa com % · Então não entra na soma · Dado representante de outra
  empresa no filtro · Então 404.
- **Status: 🧪**

## Apresentação · onda F de usabilidade (2026-12-14)
> Só apresentação: nenhum endpoint, conta ou prop mudou; os UCs acima seguem valendo como estão.

## UC-SRCOM-01 · Falha na busca mostra o erro e "Tentar de novo" · `should`
- **Aceite:** Dado que um dos endpoints do resumo falha · Então a tela diz "Não foi possível carregar o resumo." com o próximo passo · Quando clico "Tentar de novo" · Então as buscas são refeitas com os mesmos filtros.
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-SRCOM-01`.
- **Status: 🧪**

## UC-SRCOM-02 · Filtros com rótulo, atalhos de período e um cartão por total · `should`
- **Aceite:** Dado a tela · Então vendedor e local têm rótulo visível e o período tem os atalhos Dia, Semana e Mês · E vendas − devoluções, comissão e despesas aparecem cada um no seu cartão, com skeleton enquanto carregam · E sem vendedor o cartão da comissão diz para escolher um.
- **Teste:** [`tests/js/relatorios-usabilidade-onda-f.test.tsx`](../../../../../tests/js/relatorios-usabilidade-onda-f.test.tsx) — `UC-SRCOM-02`.
- **Status: 🧪**

## UC-COM-06 · O endereço abre a tela nova, com as quatro listas · `must` `[T0]`
- **Aceite:** Quando abro `/reports/sales-representative-report` pelo menu · Então recebo esta Page · E com `?classico=1`, a um clique em
  "Abrir a versão clássica", recebo a Blade · E sem `sales_representative.view` é 403 nas duas.
- **Só na clássica:** ordenar clicando em qualquer coluna.
- **Origem:** [W] 2026-12-25, *"Começar agora"*, à proposta de abrir os relatórios na versão nova por padrão.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php` e `tests/Feature/CutoverMenu/RelatoriosSemXInertiaTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-07 · As quatro listas dão os números da clássica · `must` `[T0]` `[valor]`
- **Como:** vendas adicionadas, vendas com comissão, despesas e pagamentos com comissão são lidas dos mesmos endereços da Blade (`/sells`,
  `/expenses`, `/reports/sell-payment-report`), com os mesmos filtros e a mesma ordem; a tela não refaz permissão nem valor.
- **Aceite:** Dado um vendedor com uma venda feita por ele, uma com comissão dele, uma despesa e movimento fora do período · Então cada lista
  traz só o que é dela, com total, pago e falta receber batendo com a conta direta · E a lista com comissão soma a base do resumo.
- **Teste:** `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-08 · A lista mostra, soma a página e abre a venda · `must`
- **Aceite:** Dado mais linhas do que cabem · Então vejo 25, o total desta página, quantas em cada situação e as outras páginas · E o nº da
  venda abre a venda · E "Pagamentos com comissão" só aparece na empresa que paga comissão pelo recebido.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-09 · Sem vendedor, sem acesso ou com falha, a lista diz o que fazer · `should` `[T0]`
- **Medido antes:** na clássica, sem vendedor, "Vendas com comissão" repete todas as vendas e "Pagamentos com comissão" vem vazia; sem acesso
  às vendas, a tabela abre um alerta técnico.
- **Aceite:** Sem vendedor, as listas de comissão pedem um · Sem acesso, a tela diz que falta o acesso · Com falha, oferece "Tentar de novo" ·
  E HTML que venha numa célula vira texto, nunca roda, e no arquivo texto que viraria fórmula ganha apóstrofo.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-10 · Totais só da pessoa e da equipe, quando a empresa liga a regra · `must` `[T0]` `[valor]`
- **Aceite:** Dado a regra de UC-RVP-09 ligada · Então o filtro só oferece a pessoa e a equipe · E vendas, devoluções (pela venda devolvida) e despesas somam só as delas ·
  E a comissão de outra pessoa é recusada · E quem abre todas as despesas continua vendo o total delas.
- **Origem:** achado do avaliador na leitura do segundo pacote dos relatórios (2026-12-28). Nasce desligada: ligar é decisão de cada empresa, com o sim de [W].
- **Teste:** `tests/Feature/Relatorios/SoAsPropriasNosRelatoriosTest.php` e `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-11 · A lista mostra a venda que teve devolução · `should`
- **Medido antes:** a clássica põe um sinal ao lado do número da venda com devolução; a tela nova não punha (visto em 2026-12-31).
- **Aceite:** Dado uma venda com devolução nas listas de vendas · Então o número leva o sinal "Venda com devolução", e no arquivo sai "(com devolução)".
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx` e `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-12 · A aba já aberta não esvazia a lista · `should`
- **Medido antes:** clicar de novo em "Vendas adicionadas" deixava "Nenhuma venda no período", com vendas no total (visto nas fotos de 2026-12-31).
- **Aceite:** Dado a lista carregada · Quando clico na aba que já está aberta · Então as linhas continuam.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## UC-COM-13 · No celular, o total vem logo depois da venda · `should`
- **Aceite:** Dado uma tela de 360 · Então data, documento e total aparecem sem arrastar, na linha e no total da página.
- **Teste:** `tests/js/relatorios-vendas-e-vendedores.test.tsx`.
- **Status: ⬜**: vira 🧪 com o run da lane.

## Backlog
- [BACKLOG] Travar o vendedor no usuário logado quando ele não for gestor — decisão [W] (a Blade não faz).
- [BACKLOG] Comissão pela regra, com o valor a pagar (pedido de 2026-10-27, US-COMM-016) `[V0]` — Dado um vendedor com vendas no mês, itens com regra de produto de 2% e um item sem regra · Quando abro o relatório do mês · Então ele mostra o total a pagar ao vendedor pela regra da US-COMM-015 e o detalhe por venda e item: base, regra aplicada e comissão; o item sem regra aparece com zero, e o detalhe sai em CSV. Fica atrás da flag `SELLS_COMISSAO_POR_REGRA`; com ela desligada o relatório não muda. O número é calculado na leitura: congelar o que foi pago e estornar são das US-COMM-002 e 003. **Depende do [W]:** nos modelos de Fluxos dele (UC-FLX-05), a comissão nasce no faturamento, lançada sobre o valor faturado; a US-COMM-015 calcula sobre o preço sem imposto, e este caso calcula na leitura. Qual base e qual momento valem é decisão dele. Pedido da CyberStudio, que hoje calcula a comissão à mão a partir do relatório de produtos vendidos.
  - Pedido: P-109
  - Âncora: US-COMM-016 (PR #10076) · relatório de comissão por vendedor
  - Fazer: Somar a regra da US-COMM-015 por vendedor no período, dentro do relatório de comissão que já existe. O número é calculado na leitura; congelar o que foi pago e estornar ficam para as US-COMM-002 e 003.
  - Hoje: miss | Não tem | O relatório usa só o percentual fixo do vendedor
  - Comunicação visual: ok | Sim | comissão diferente por serviço
  - Clientes: CyberStudio
  - Etiquetas: valor, miss, cv, decisao

## Pedidos de clientes

> Pedidos de clientes registrados com `node scripts/casos-backlog/novo.mjs`. Cada um aparece na
> página "Casos de uso por tela"; quando ganhar teste, vira caso de uso com id e a linha `Pedido de origem`.

- `[BACKLOG]` **Comissão do representante por cliente, liberada quando o cliente paga a parcela** `[V0]` — Dado
  um representante com 10% no cliente A e 2% no cliente B, Quando o cliente A paga a primeira de três
  parcelas, Então só a comissão dessa parcela fica liberada para pagar; as outras duas seguem em aberto e a
  parcela vencida fica pendente. O percentual mora no cadastro do cliente. O Sabor Brasil trabalha assim no
  Delphi: 1.643 lançamentos de comissão por parcela, percentuais de 2% a 15%, três representantes ativos. Mexe
  em valor: Regra Mestre. Pedido de Sabor Brasil. Falta decisão [W]: Momento da comissão: na parcela recebida
  (como o Sabor Brasil) ou no faturamento (modelos de Fluxos do Wagner). Mexe em valor ou estoque: Regra
  Mestre.
  - Pedido: P-156
  - Âncora: US-COMM-016 · Comissionados/Index.casos.md
  - Fazer: Percentual de comissão por cliente e liberação por parcela recebida, com o relatório mostrando aberto, liberado e vencido por representante.
  - Hoje: part | UC-SBCOM-01..04 | cálculo e rota JSON `GET /reports/comissao-por-cliente` feitos; falta a seção na tela e o campo % no cadastro do cliente
  - Clientes: Sabor Brasil
  - Etiquetas: valor, miss, decisao
