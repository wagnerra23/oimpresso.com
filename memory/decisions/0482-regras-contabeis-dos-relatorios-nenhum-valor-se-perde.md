---
slug: 0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde
number: 482
title: "Regras contábeis dos relatórios: cada valor lançado cai num lugar definido, e máquina garante"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [E, W]
decided_at: "2026-12-03"
module: Financeiro
quarter: 2026-Q4
tags: [financeiro, relatorios, dre, impostos, estoque, producao, conservacao, multi-tenant]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0172-deprecar-modulo-accounting-fundir-financeiro
  - 0183-caixa-fisico-bridge-financeiro-canon
  - 0175-fix-observer-conta-bancaria-opcional
  - 0093-multi-tenant-isolation-tier-0
  - 0264-governanca-executavel-trio-dominio-e2e
pii: false
review_triggers:
  - "nova forma de lançar valor (tela, API, importação, módulo) — entra na classificação fechada (D-G2) antes do merge"
  - "empresa em regime diferente do previsto em D9/D10 (ex.: Lucro Real com crédito de PIS/Cofins)"
  - "conciliação diária (D-G7) acusar divergência entre Lucro e Prejuízo e DRE numa empresa"
  - "decisão de aposentar o Lucro e Prejuízo de /reports em favor da DRE (D16)"
---

# ADR 0482 — Regras contábeis dos relatórios: cada valor lançado cai num lugar definido, e máquina garante

> **Status: proposta.** Aprovação item a item por quem responde pelo financeiro (Eliana [E] e o contador),
> ratificação pelo merge do [W]. Os itens marcados **depende do regime** têm uma regra por regime tributário.

## Contexto

Pedido de 2026-12-03: *independente de como o usuário lance as informações, nenhuma despesa, receita ou
outro indicador pode se perder; tem que aparecer obrigatoriamente nos relatórios.*

Sete auditores leram o código do `main` (`cc80e94b66`), um por fonte de valor: vendas, compras, despesas,
títulos do Financeiro, impostos, produção/OS e estoque. Foi **leitura de código, sem banco e sem teste**.
As causas 2 e 3 abaixo foram conferidas linha a linha. O resultado completo, com a matriz
lançamento × relatório, está na página publicada a partir da auditoria (artefato "Onde o valor se perde").

Três causas explicam a maior parte das perdas:

1. **Duas contabilidades que não se falam.** O Lucro e Prejuízo (`/reports/profit-loss`,
   `TransactionUtil::getProfitLossDetails`) lê vendas, compras e despesas. A DRE do Financeiro
   (`DreService::montar`) lê só `fin_titulos`. O que existe de um lado e não gera o outro aparece num
   relatório e falta no outro.
2. **Lançamento quitado vira título "cancelado".** `TituloAutoService.php:107` cancela o título de venda e
   compra quando `payment_status` não é `due`/`partial` ("pagou no caixa, não cria conta pendente"), e
   `DreService.php:221` ignora título cancelado. Venda e compra pagas somem da DRE; só a venda do PDV volta,
   pelo título de fechamento de caixa da [ADR 0183](./0183-caixa-fisico-bridge-financeiro-canon.md).
3. **Título automático nasce sem plano de contas.** `TituloAutoService` não grava `plano_conta_id`, e
   `DreService::rowPertenceALinha` (`:517-520`) descarta título sem código de plano. A correção
   (`financeiro:backfill-plano-conta`) roda uma vez por semana.

Além disso, a auditoria achou perdas em impostos (o imposto da NF-e fica só no XML; retenções não aparecem
em relatório; ICMS-ST entra como receita), em produção (material consumido na OS não vira custo; OS de
Comunicação Visual não gera venda; terceiros sempre zero) e em estoque (compra não recebida conta como
estoque; sobra de inventário não aparece no resultado).

Nada disso é uma correção esperando ser escrita: cada perda depende de uma regra que ninguém definiu. Esta
ADR define as regras e o mecanismo que as mantém.

## Decisão — as regras

Cada regra diz **onde o valor cai** e **em que data**. Onde a norma decide, ela é citada.

### DRE e títulos

| # | Regra | Fundamento |
|---|---|---|
| **D1** | A DRE é por **competência**: o valor cai no mês do fato (venda, compra, despesa, nota), não do pagamento. O **Fluxo de caixa** é o relatório por caixa. Os dois leem o mesmo conjunto de fatos. | Lei 6.404 art. 177; CPC 00 (regime de competência) |
| **D2** | Lançamento pago fica com título **quitado**. **Cancelado** só quando a operação é desfeita (venda cancelada, compra excluída, nota cancelada). | Pagar não desfaz a venda |
| **D3** | A receita da venda na DRE vem do **título da venda**, na data da venda. O título de fechamento de caixa da 0183 passa a ser **só movimento de caixa**, não receita, para a venda do PDV não contar duas vezes depois de D2. *Emenda a 0183 no papel do título CX; o resto da 0183 fica.* | Um fato, uma linha |
| **D4** | **Nenhum título nasce sem plano de contas.** Um mapa padrão por origem e categoria atribui o plano na criação. O que não casar vai para a conta "a classificar", que **aparece na DRE** com alerta, nunca fica fora. | Fim da espera pela rotina semanal |
| **D5** | Juros, multa e desconto por pagamento antecipado entram no **resultado financeiro**. Desconto comercial dado na nota é **dedução da receita**. | Estrutura da DRE (Lei 6.404 art. 187) |
| **D6** | Folha de pagamento entra na DRE como **despesa com pessoal**. Estorno de despesa **reduz a própria despesa**, no mês do estorno. | Competência e natureza da despesa |
| **D7** | Título lançado direto no Financeiro (sem venda, compra ou despesa de origem) é fato de primeira classe: entra na DRE, e o relatório que somar despesa ou receita do período o considera. | Um lançamento não pode depender da tela por onde entrou |

### Impostos

| # | Regra | Fundamento |
|---|---|---|
| **D8** | A DRE tem a linha **"(−) Impostos sobre vendas"**, alimentada pelo **imposto destacado na nota emitida**, na data de emissão. O relatório de Impostos lê a mesma fonte. No Simples Nacional, a linha é o DAS por competência. | O imposto que vale é o da nota, não o cadastro do produto |
| **D9** | **ICMS-ST** cobrado na venda **não é receita**: sai da receita bruta, do título a receber como receita e da base do DAS. | CPC 47 (valores cobrados em nome de terceiros) |
| **D10** | **ISS e tributos federais retidos** não reduzem a receita. Reduzem o que se recebe em dinheiro: baixa com meio "retenção" e, nos federais, crédito a compensar. O ajuste de retenção fica **ligado por padrão**. **IRRF e INSS retidos passam a ser gravados.** | A receita é a do serviço prestado |
| **D11** | Impostos recuperáveis na compra (ICMS, IPI, PIS, Cofins): **depende do regime.** Lucro Real e Presumido: ficam **fora do custo**, como crédito. Simples Nacional: ficam **no custo**. | CPC 16, item 11 |

### Custo e estoque

| # | Regra | Fundamento |
|---|---|---|
| **D12** | Frete, seguro e despesas acessórias da compra **entram no custo do produto**, não como despesa do mês. Compra só entra no estoque e no custo quando **recebida**; pedido e pendente ficam fora. | CPC 16, item 11 |
| **D13** | Devolução, de venda ou de compra, cai **no mês da devolução**. Mês fechado não é reaberto. Devolução de compra **abate o título a pagar**. | O fato ocorre quando a devolução ocorre |
| **D14** | Sobra de inventário é **ganho**, simétrico à falta (que já é perda). Baixa de estoque feita pelas etapas do pedido gera **custo**, não só quantidade. | Simetria; custo acompanha a saída |
| **D15** | **Custo da OS:** o **material** consumido entra como custo das vendas; **terceiros** entram como custo; **horas próprias** ficam só no Lucro por OS (gerencial), porque a folha já está na DRE (D6). Retrabalho tem custo próprio. OS de Oficina e de Comunicação Visual **geram venda com itens, local e custo**. | Custeio sem contar duas vezes |
| **D16** | O **Lucro e Prejuízo de `/reports` e a DRE têm de bater**, com as diferenças explicadas linha a linha. A longo prazo, uma fonte só; qual delas fica é decisão [W] (review trigger). | Duas verdades é a causa nº 1 |

## Decisão — como garantir

Regra escrita só em documento apodrece ([ADR 0256](./0256-knowledge-survival-meia-vida-catraca-sentinela.md)).
Cada regra vira algo que **falha sozinho** quando desrespeitado:

| # | Mecanismo | O que pega |
|---|---|---|
| **D-G1** | **Esta ADR.** Mudar uma regra exige ADR nova (append-only). | Mudança silenciosa de regra |
| **D-G2** | **Classificação fechada no código:** uma lista única diz, para cada combinação de tipo, subtipo, status e origem, em que linha de cada relatório o valor cai, ou por que fica fora. Teste reprova combinação que não está na lista. | O caminho novo de lançar que ninguém lembrou |
| **D-G3** | **Cada regra vira UC** no `casos.md` do relatório, citado por teste ([ADR 0264](./0264-governanca-executavel-trio-dominio-e2e.md)). Os testes ficam numa lane que roda em todo PR. | Regra sem prova |
| **D-G4** | **Testes de conservação:** lançar pelo caminho real (tela, API, importação, observer) e conferir que o valor chegou a todos os relatórios onde deve estar. Tenants 98 × 99. | Valor que some entre o lançamento e o relatório |
| **D-G5** | **Testes de conciliação:** Lucro e Prejuízo = DRE (D16), Caixa = Fluxo, Impostos = notas emitidas, Lucro por OS do mês ≈ lucro bruto das OS. | Dois relatórios contando o mesmo fato de jeitos diferentes |
| **D-G6** | **Mudança de valor só com simulação por empresa**, mês a mês, antes → depois, apresentada e aprovada antes de ligar, e ligada **por empresa**. | Regra Mestre de cálculo de valor ([proibicoes.md](../proibicoes.md)) |
| **D-G7** | **Conciliação diária em produção**, só leitura, por empresa: avisa quando dois relatórios divergem. Não grava valores no git. | O que não passa pelo código: dado alterado direto no banco, importação por fora |
| **D-G8** | **Mês fechado não muda:** edição e estorno de mês fechado caem no mês atual. | Relatório entregue que muda depois |

**O limite:** D-G2 a D-G5 garantem o que passa pelo código. Dado alterado direto no banco só é pego pela
conciliação diária (D-G7), que acusa a diferença sem saber a causa.

## Fora do escopo desta ADR

- **Defeitos achados no caminho que não dependem de regra contábil** (corrigidos por PR comum, com teste):
  busca de ajuste e de estoque vencido sem filtro de empresa (`StockAdjustmentController.php:491-497`,
  `:591` — Tier 0), estoque pelo preço de venda ignorando locais permitidos (`ReportController.php:87-89`),
  escala 100× das alíquotas criadas pela regra fiscal (`SyncFiscalRuleToTaxRate::cargaEfetiva`), rota
  `/reports/get-opening-stock` sem método, total do estoque inicial editado, corte do último dia do período.
- **Código de venda** (`Pages/Sells/**`, controllers de venda): as regras valem para ele, mas a
  implementação ali é do [W].

## Consequências

- **Os números mudam.** D2, D4, D9 e D12 alteram DRE e Lucro e Prejuízo de meses passados quando aplicados a
  dados antigos. Por isso D-G6 é obrigatório e cada empresa liga a correção separadamente.
- **A 0183 é emendada em um ponto** (D3): o título de fechamento de caixa deixa de ser receita na DRE.
- **O Lucro por OS** passa a ter total do período e a conciliar com o lucro bruto (D-G5), o que exige D15.
- **Implementação em ondas**, cada uma com teste antes do código:
  1. testes de conservação que reproduzem as perdas (vermelhos onde a perda existe), sem mudar produção;
  2. classificação fechada (D-G2) e plano de contas na criação (D4);
  3. quitado × cancelado e título CX (D2, D3), com simulação por empresa;
  4. impostos (D8–D11);
  5. custo, estoque e OS (D12–D15);
  6. conciliação diária em produção (D-G7).

## Aprovação item a item

| Item | Aprovado por | Data | Observação |
|---|---|---|---|
| D1 a D7 (DRE e títulos) | | | |
| D8 a D11 (impostos) | | | D11 por regime |
| D12 a D15 (custo e estoque) | | | |
| D16 (uma fonte só) | [W] | | |
| D-G1 a D-G8 (garantia) | [W] | | |
