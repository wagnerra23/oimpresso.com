---
id: requisitos-estoque-spec
module: Estoque
title: "SPEC — Estoque (cross-cutting: saldo, reserva, movimentação)"
status: ativo
version: "1.0"
last_updated: "2026-12-30"
owner: wagner
owners: [W]
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
  - "0129-state-machine-canonica-fsm-rbac"
  - "0192-auto-faturar-os-venda-jobsheet-observer"
doc_raiz: ./DOC-RAIZ-ESTOQUE.md
---

# SPEC — Estoque

> Módulo **cross-cutting** (não é um `Modules/<X>`): governa o saldo de estoque
> (`variation_location_details.qty_available`), reserva (FSM `stock_reservations`) e toda
> movimentação (compra/venda/devolução/transferência/ajuste/opening/OS). A arquitetura,
> invariantes e riscos vivem no **[DOC-RAIZ-ESTOQUE.md](./DOC-RAIZ-ESTOQUE.md)** — leitura
> obrigatória antes de qualquer US deste SPEC.

## Invariantes (do doc raiz §7)

- INV-1 saldo só por caminho auditável · INV-2 rascunho não movimenta · INV-3 tudo em transação ·
  INV-4 reserva ≠ baixa · INV-5 `enable_stock=0` não movimenta · INV-6 tenant fixado por IDs globais.

## User Stories

<!-- US-ESTOQUE-* criadas via MCP tasks-create -->

### US-ESTOQUE-002 · Contagem de inventário: abrir, contar com coletor, ver divergência e aprovar o ajuste

> owner: wagner · priority: p0 · estimate: 24h · status: doing · type: story · origin: lacunas-concorrencia-2026-10-25
> blocked_by: —

**Implementado em:** _pendente_ — parte 1 feita (abrir, contar, fechar e divergência em `App\Services\Estoque\ContagemInventarioService`, prova em `tests/Feature/Estoque/ContagemInventarioContratoTest.php`); falta a tela com coletor. A aprovação do ajuste saiu desta US em 2026-11-26 (decisão [W] abaixo).

Lacuna P0 do levantamento de 2026-10-25: `CatalogoProcessos.php` (processo `inventario`) dizia que não existe contagem, nem tabela nem rota, e que o ajuste de estoque só tira e não vem de contagem.

Aceite:

- **Abrir:** escolhe o local; só uma contagem aberta por local de cada vez.
- **Contar:** o coletor lê o SKU da variação (ou o do produto, quando ele tem uma só) e soma 1 a cada leitura; digitar a quantidade substitui. Produto sem controle de estoque é recusado. Quantidade negativa é recusada.
- **Saldo congelado por item:** na primeira contagem do item o sistema guarda o saldo daquele local. A divergência é `contado − saldo guardado`; venda feita depois de contar a prateleira não vira falta falsa. A loja não para durante a contagem.
- **Fechar:** depois de fechada, ninguém conta mais. A tela mostra falta e sobra por item, com o valor pela custo de compra.
- **Aprovar ajuste (parte 2) — saiu desta US.** Decisão [W] 2026-11-26 (item 3 do documento "Movimentação de estoque: o que decidir", de 18/11): a contagem fecha e manda o ajuste para aprovação; quem aprova é a aba Pendências da tela nova de Movimentação de estoque, construída por quem fizer essa tela. A regra continua a mesma: só quem tem a permissão de aprovar inventário. Aplica a diferença sobre o saldo do momento da aprovação, tirando a falta e lançando a sobra, com um movimento auditável por contagem. Regra mestre de estoque: antes→depois apresentado ao [W] e dupla prova antes do merge.
- **Tela (parte 3):** abrir, contar pelo coletor, ver a divergência e fechar mandando o ajuste para aprovação.
- **Tier 0:** contagem, local e produto sempre da mesma empresa; outra empresa não vê, não conta e não fecha.
- **Fora desta US:** zerar itens não contados (decidir se a contagem é total ou por amostra), custo médio (outra US).

### US-ESTOQUE-001 · Toda transferência cai pendente na requisição e só move o estoque quando aprovada

> owner: wagner · priority: p2 · status: todo · type: story · origin: decisao-felipe-2026-10-15
> blocked_by: —

**Implementado em:** _pendente_ — não iniciada. Hoje quem preenche a transferência escolhe a situação (pendente, em trânsito ou concluída) num campo do formulário, e a concluída já move o saldo; não existe a tela da requisição.

Decisões de [F] em 2026-10-15. A tela da requisição é do [W].

- Toda transferência feita em /stock-transfers/create nasce **pendente** na tela da requisição e não mexe no estoque. **Não existe baixa automática** — não há configuração da empresa para pular a requisição.
- Na requisição, quem tem a permissão de aprovar decide: **aprovar** executa a transferência (o saldo sai da origem e entra no destino); **recusar** deixa a situação nova "recusada", que fica no histórico (não exclui).
- Responsável = permissão (ex.: aprovar transferência), não pessoa fixa.
- O campo situação sai do formulário de transferência.
- Depois disso: o "Transferir" do produto (painel e menu da linha da lista de produtos) abre a tela de transferência com produto e local de origem preenchidos.
  _Em 2026-11-24 o do menu da linha entrou antes desta US (UC-PIDX-52 · UC-TRCRT-07): abre a tela de transferência com o produto como "Adicionar", sem local de origem; o do painel, por local, segue para depois._
- Estoque Tier 0: dupla confirmação do saldo (só muda na aprovação, nunca duas vezes) e antes→depois apresentado antes do merge.
- Detalhe: [`StockTransfer/Create.casos.md`](../../../resources/js/Pages/StockTransfer/Create.casos.md) e [`Index.casos.md`](../../../resources/js/Pages/StockTransfer/Index.casos.md), §Backlog.

### US-ESTOQUE-003 · Sugestão de reposição e curva ABC por produto

> owner: wagner · priority: p2 · estimate: 12h · type: story · origin: lacunas-concorrencia-2026-10-25
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/Compras/Services/CurvaAbcReposicao.php` · `config/compras.php` — (2026-10-27): o cálculo, atrás da flag `COMPRAS_CURVA_ABC_REPOSICAO` (desligada). Falta a tela.

**Testado em:** `Modules/Compras/Tests/Feature/CurvaAbcReposicaoTest.php` (lane `compras-pest.yml`, UC-ABC-01..06).

Hoje existe alerta de estoque baixo e requisição por estoque mínimo (`RequisicaoEstoqueMinimoService`). Faltam a curva ABC (por faturamento e por margem, no período) e a sugestão de quanto comprar pelo giro e pelo prazo do fornecedor. Só leitura: não muda valor nem estoque.

Regras do cálculo (2026-10-27), na empresa inteira, período padrão de 90 dias:

- Vendido e faturamento das vendas finalizadas do período (quantidade − devolvida, preço com imposto).
- Margem = faturamento − custo do lote da venda (o mesmo do relatório de lucro). Venda sem lote amarrado deixa a margem do item nula.
- Curva por faturamento e, à parte, por margem: A enquanto o acumulado antes do item é menor que 80%, B até 95%, C o resto. Margem nula ou negativa é C.
- Sugestão = giro por dia × (prazo do fornecedor da última compra + dias de cobertura) − estoque − a caminho, para cima, nunca negativa. A parte do estoque em endereço bloqueado não conta (UC-ABC-06). Sem prazo cadastrado, prazo 0.
- Não duplica o MRP (US-COM-030): o MRP olha reservas das OS e estoque mínimo por local; aqui é a velocidade de venda.

**Aceite:**
- [x] Curva ABC por faturamento e por margem no período (UC-ABC-01, UC-ABC-02).
- [x] Sugestão de compra pelo giro, prazo do fornecedor e o que está a caminho (UC-ABC-03).
- [x] Tier 0: venda e estoque de outra empresa não entram (UC-ABC-04). Só leitura (UC-ABC-05).
- [ ] Tela com a curva e a sugestão, e o botão que leva a sugestão para a requisição de compra.

### US-ESTOQUE-004 · Reserva da venda sem mexer na tela de Venda, encerrada quando a saída é efetivada

> owner: wagner · priority: p1 · estimate: 4h · type: story · origin: decisao-wagner-2026-11-26
> blocked_by: —

**Implementado em:** `app/Domain/Fsm/SideEffects/ReservarEstoque.php` · `app/Observers/ReservaDaVendaObserver.php`

**Testado em:** `tests/Feature/Estoque/ReservaDaVendaContratoTest.php` (lane `estoque-pest.yml`).

Item 5 do documento "Movimentação de estoque: o que decidir" (18/11). Decisão [W] 2026-11-26: a reserva da venda acontece sem mexer na tela de Venda, que não manda a lista de itens. E a regra do [W]: estoque reservado não é baixado de novo; quando a saída é efetivada, a quantidade sai do saldo reservado e baixa uma vez só do estoque total.

**Aceite:**
- [x] Sem lista de itens, a ação de reserva usa as linhas da própria venda: quantidade vendida menos a devolvida, no local da venda, só de produto que controla estoque. Kit e combo seguem pelo BomResolver.
- [x] Venda já finalizada não reserva: o estoque dela já saiu.
- [x] Reservar não muda o saldo (INV-4).
- [x] Quando a venda vira final, a reserva ativa dela deixa de ser ativa (`released`). Quem baixa o estoque total é o núcleo, uma vez; o encerramento não baixa de novo.
- [x] Venda cancelada ou excluída antes da saída libera a reserva.
- [x] Tier 0: encerrar a reserva de uma venda não toca a de outra empresa.

### US-ESTOQUE-005 · Tela de Movimentação de estoque: pendências, empenhos e reservas, movimentos — o saldo só muda depois da aprovação

> owner: wagner · priority: p1 · status: todo · type: story · origin: decisao-wagner-2026-12-03
> blocked_by: —

**Implementado em:** _pendente_ — não iniciada. Protótipo: aba Movimentação do Estoque no protótipo oficial — [`prototipo-ui/cowork/Wagner/estoque-movimentacao-page.jsx`](../../../prototipo-ui/cowork/Wagner/estoque-movimentacao-page.jsx), porte da tela "Movimentação de produtos · V3" do [L] (rota prevista `/estoque/movimentacao`; o arquivo original está no histórico do git).

Decisão [W] 2026-12-03, textual: *"Segue as regras do Luiz. Conversão de unidade e ligação do item deve entrar nessa tela para que o responsável faça os processos e aí sim, depois da confirmação, a movimentação aconteça."*

É a tela que o item 3 do documento "Movimentação de estoque: o que decidir" (18/11) já chamava de "aba Pendências da tela nova de Movimentação" (US-ESTOQUE-002). Entra no Estoque como mais uma área, ao lado de Ajustes, Transferências, Vencimentos e Contagem, e é nela que o módulo abre. (Em 2026-12-21 a aba Painel saiu do Estoque: os indicadores dela estão na Visão geral, [UI-0037](../_DesignSystem/adr/ui/0037-painel-do-modulo-vai-para-a-visao-geral.md).) A Contagem continua com tela própria.

Três abas:

- **Pendências** — a requisição. Nada aqui muda o saldo. Entram:
  - ajuste, transferência e estoque inicial lançados à mão ("Nova movimentação");
  - a diferença da contagem fechada (US-ESTOQUE-002);
  - a requisição de material da OS (sai do local de origem para Produção);
  - a devolução com defeito, que vai para o local Avariados e espera decidir entre liberar ou baixar;
  - a **ligação do item da nota** ao produto do catálogo (o item do XML que não casou sozinho — US-COM-012);
  - a **conversão de unidade** do item da nota (ex.: 1 rolo = 160 m², 1 kg = 6,25 m²).
- **Empenhos e reservas** — reserva da venda (US-ESTOQUE-004), empenho e peça da OS, material do cliente. Tira do "pode vender", não do saldo (INV-4). Liberar pede motivo.
- **Movimentos** — tudo que já mexeu no saldo: entrada, saída, apontamento, ajuste, transferência, estoque inicial, retalho, fabricação, devolução de compra. Estorno é sempre no documento de origem, nunca aqui.

**Aceite:**
- [ ] Toda linha de Pendências nasce sem mexer no saldo; o saldo só muda quando quem tem a permissão de aprovar aprova. Responsável = permissão, não pessoa fixa.
- [ ] Aprovar uma por uma ou várias de uma vez. As que não podem ser aprovadas ainda ficam e a tela diz por quê.
- [ ] **Ligação do item:** sem produto escolhido, não aprova. Aprovada, a ligação fica gravada para aquele fornecedor e as próximas notas dele ligam sozinhas.
- [ ] **Conversão de unidade:** sem fator informado, não aprova; e só aprova depois da ligação do mesmo item. A entrada no estoque acontece na aprovação da conversão, na unidade do estoque e com o custo da nota.
- [ ] Item da nota com a mesma unidade da compra e do estoque entra direto na aprovação da ligação, sem passar pela conversão.
- [ ] Recusar pede motivo, fica no histórico (não exclui) e volta para quem lançou.
- [ ] Filtro de data pela solicitação ou pelo movimento (quando o saldo mexeu); filtros de tipo, produto, local, situação e "só comigo".
- [ ] Tier 0: só linhas, produtos e locais da empresa; o local fica limitado aos permitidos ao usuário.
- [ ] Regra mestre de estoque: cada aprovação move o saldo uma vez só; antes→depois apresentado ao [W] e dupla prova antes do merge.

**Consequências para o que já existe:**
- Ajuste (`/stock-adjustments/create`) e estoque inicial passam a nascer pendentes, como a transferência já foi decidida na US-ESTOQUE-001. As áreas Ajustes e Transferências do protótipo do Estoque (`estoque-page.jsx`) viram consulta; o lançamento vai para "Nova movimentação". Protótipo do Estoque ajustado em 2026-12-03: a aba Movimentação é a tela do [L] dentro do shell (aprovar ajuste, transferência e diferença de contagem devolve o resultado às abas Ajustes, Transferências e Contagem); Ajustes e Transferências só consulta; formulários mandam para aprovação.
- US-COM-012: a resolução manual do item que não casar é a pendência de ligação desta tela.

### US-ESTOQUE-006 · O servidor confere filial, produto, quantidade e total antes de mexer no estoque

> owner: wagner · priority: p0 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `app/Services/Estoque/PortaDoMovimento.php` (a conferência, uma só para todas as telas) · `app/Http/Middleware/EnvioUnico.php` (clique duplo) · `app/Console/Commands/Estoque/ConferirFiliaisCommand.php` (conferência só de leitura) · `app/Utils/ProductUtil.php` · `PurchaseController`, `PurchaseOrderController`, `PurchaseRequisitionController`, `PurchaseReturnController`, `StockAdjustmentController` e `StockTransferController` em `app/Http/Controllers/` · `resources/js/Pages/Purchase/_components/numerosDaCompra.ts`

**Testado em:** `tests/Feature/Estoque/PortaDoMovimentoTest.php` e `tests/Feature/Estoque/ConferirFiliaisCommandTest.php` (lane `estoque-pest.yml`) · `tests/purchase-numeros-da-compra.test.ts` (vitest).

Compra, pedido, requisição, ajuste, transferência e ordem de fabricação confiavam no que o navegador mandava. A conferência passa a ser do servidor, antes de gravar.

**Antes → depois** (quantidades e valores de exemplo, empresas fictícias; medido pelas rotas das telas):

| Situação | Antes | Depois |
|---|---|---|
| Compra de 2,125 kg | saldo 2,13 e lote 2,125 | saldo 2,125 e lote 2,125 |
| Ajuste de 2,125 lançado e excluído (saldo 10) | saldo 10,005 | saldo 10 |
| Custo de 22,50 com 5% de desconto, na tela de compra | gravava 21375 | grava 21,375 |
| Ajuste de -3 (saldo 10) | saldo 13 | recusado, saldo 10 |
| Transferência de -3 | tirava do destino | recusada |
| Clique duplo na compra de 3 | duas compras, saldo 6 | uma compra, saldo 3 |
| Compra de 3 x 10 com total 1 | gravava total 1 | recusada |
| Compra de 5 com 4 devolvidos, editada para 2 | saldo -2 | recusada, saldo 1 |
| Lote de 5 com 4 usados na fabricação, devolver 5 | saldo -4 | recusada, saldo 1 |
| Excluir a compra que atendia um pedido | pedido continuava concluído | pedido volta a esperar a mercadoria |

**Dupla prova:** cada caso confere o saldo (`variation_location_details`) e o lote (`purchase_lines`), que são gravados por caminhos separados; o número da tela é conferido no navegador (vitest) e no servidor (Pest).

**Aceite:**
- [x] Tier 0: filial, fornecedor, produto e lote são da empresa do usuário; a tela de compra só alcança compra.
- [x] A filial é uma das que o usuário pode usar (as mesmas que a tela oferece), só na empresa que ligar `conferir_loja_ao_gravar`. Nasce desligada: grava como antes e deixa um aviso no registro.
- [x] Quantidade maior que zero, custo não negativo e ao menos um item.
- [x] O total da compra e do pedido fecha com itens, desconto, imposto, frete e despesas, com folga só de arredondamento; o valor do ajuste é calculado no servidor.
- [x] A quantidade entra e volta exata, com até quatro casas.
- [x] O segundo envio igual, da mesma pessoa, em até 20 segundos, não grava de novo; um envio recusado pode ser refeito na hora.
- [x] A linha da compra não fica abaixo do que já foi devolvido, e o que a fabricação já usou não volta ao fornecedor.
- [x] Nada gravado antes é alterado. `php artisan estoque:conferir-filiais` só conta, por empresa, o que estiver em filial, contato ou produto de outra empresa.

### US-ESTOQUE-007 · Pedido, transferência e ordem de fabricação fecham a conta, e as regras que mudam um costume nascem desligadas

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/RegrasDeSuprimentos.php` · `app/Console/Commands/Suprimentos/RegrasDeSuprimentosCommand.php` · `app/Http/Middleware/FiltroSimples.php` · `app/Console/Commands/Compras/CustoMilVezesMaiorCommand.php` · `Modules/Manufacturing/Services/ReaberturaDaOrdem.php` · `Modules/Manufacturing/Services/CustoPeloLoteConsumido.php` · `Modules/Manufacturing/Console/PreviaDoCustoPeloLoteCommand.php` · `app/Utils/TransactionUtil.php`

**Testado em:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php` (lane `estoque-pest.yml`).

**Antes → depois** (exemplos com empresas fictícias, medidos pelas rotas das telas):

| Situação | Antes | Depois |
|---|---|---|
| Receber 7 de um pedido de 5 | pedido parcial para sempre | pedido concluído |
| Receber 7 de 5 numa linha, faltando 2 em outra | pedido concluído | pedido parcial |
| Rascunho de ordem com 6 de insumo, finalizado com 8 | saldo baixava 8 e o lote 6 | saldo e lote baixam 8 |
| Ordem sem insumo suficiente | "algo deu errado" | diz qual insumo falta |
| Filtro fora do formato no endereço da lista | erro 500 | filtro ignorado |

**Regras por empresa, desligadas** (`php artisan suprimentos:regras`): excluir compra paga, receber até o pedido com tolerância em %, excluir pedido já recebido, reabrir ordem finalizada, custo do produto pronto pelo lote consumido e, ao concluir a transferência pela situação, ligar a venda sem lote do destino ao lote que chegou (muda o custo da venda já gravada, não o saldo).

**Custo pelo lote:** (Σ quantidade do lote × custo do lote + custo extra) ÷ quantidade boa. Exemplo: 4 a 10 e 4 a 16, custo extra 40, 10 produzidas com 2 perdidas = 18 por unidade; pelo cadastro (30) seriam 35. Conferido por dois caminhos: os lotes consumidos e o total gravado na ordem. `php artisan fabricacao:previa-custo-pelo-lote` mostra a diferença antes de ligar e não grava nada.

**Aceite:**
- [x] O pedido conclui quando toda linha recebeu o que pediu.
- [x] Regra desligada: tudo segue como antes. Regra ligada numa empresa não vale na outra (Tier 0).
- [x] Reabrir devolve o insumo ao saldo e ao lote de onde saiu, e recusa se parte do produto já saiu.
- [x] Ordem já gravada não muda de custo quando a regra é ligada.

### US-ESTOQUE-008 · Contagem de estoque pela tela, por grupo, com segunda contagem e aprovação

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `resources/js/Pages/Estoque/Contagem/Index.tsx` · `resources/js/Pages/Estoque/Contagem/Show.tsx` · `app/Http/Controllers/ContagemDeEstoqueController.php` · `app/Services/Estoque/ContagemDaLoja.php` · `app/Services/Estoque/ContagemInventarioService.php`

**Testado em:** `tests/Feature/Estoque/ContagemPelaRegraTest.php` · `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php` · `tests/js/contagem-de-estoque.test.tsx`

Uma tela só para a loja e para o estoque em geral. Abre com a chave da loja ou com a regra `contagem_de_estoque` de suprimentos, as duas desligadas por empresa. Contar pede `estoque.contar`; ver a diferença e aprovar, `estoque.aprovar_contagem`.

**Aceite:**
- [x] Contar e fechar não mudam o saldo; aprovar muda uma vez só, com a falta e a sobra.
- [x] O que é do setor e não foi contado aparece e fica com o saldo que tinha.
- [x] Acima do limite da empresa (`recontar_acima_de`), o item é contado de novo antes de fechar.
- [x] Quem conta não recebe o saldo do sistema.
- [x] Com `contagem_aprovada_por_outro`, quem abriu não aprova.

### US-ESTOQUE-009 · Lote que vence antes sai antes, período fechado e pedido encerrado, por empresa

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `app/Utils/TransactionUtil.php` (`mapPurchaseSell`) · `app/Http/Middleware/PeriodoFechado.php` · `app/Http/Controllers/Purchase/EncerrarPedidoController.php` · `resources/js/Pages/PurchaseOrder/_components/EncerrarPedido.tsx`

**Testado em:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`

**Antes → depois**, com a regra ligada (desligada, nada muda):

| Situação | Antes | Depois |
|---|---|---|
| Baixar 7 com lotes de 5: sem validade, 60 dias e 10 dias, comprados nessa ordem | 5 e 2 dos dois mais antigos | 5 do que vence em 10 dias e 2 do de 60 |
| Compra, ajuste ou ordem com data em mês fechado | entrava e mudava o mês | recusado, com a data |
| Pedido de 10 que recebeu 4 e não terá o resto | parcial para sempre, contando 6 a chegar | encerrado com motivo, nada a chegar; dá para reabrir |

A troca do lote não muda a quantidade em saldo, só de qual lote ela sai; vale para as baixas novas, sem refazer as antigas. O período fechado cobre compra, devolução, ajuste, transferência e ordem de fabricação; venda não está nesta regra.

**Aceite:**
- [x] Desligada, a baixa segue a ordem da empresa (primeiro ou último a entrar).
- [x] Trazer para hoje um lançamento do período fechado também é recusado.
- [x] Recalcular a situação do pedido não reabre o que foi encerrado.
- [x] Conserto que vale para todos: duas saídas ao mesmo tempo não levam a mesma peça do lote (`TransactionUtil::lotesComSaldoDeAgora`, UC-EST-66).

### US-ESTOQUE-010 · Ordem de fabricação em andamento: versão da receita, terminar parte e trocar insumo

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `Modules/Manufacturing/Services/VersaoDaReceita.php` · `Modules/Manufacturing/Services/AndamentoDaOrdem.php` · `Modules/Manufacturing/Http/Controllers/AndamentoDaOrdemController.php` · `resources/js/Pages/Manufacturing/_components/AndamentoDaOrdem.tsx`

**Testado em:** `tests/Feature/Estoque/AndamentoDaOrdemTest.php` · `tests/js/manufacturing-ordem-em-andamento.test.tsx`

**Antes → depois**, com a regra `andamento_da_ordem` ligada (desligada, nada muda; a versão da receita é guardada sempre, sem mexer em saldo nem custo):

| Situação | Antes | Depois |
|---|---|---|
| Ordem de 10 com 20 de insumo, 4 prontas | esperar as 10 ou lançar outra ordem à mão | 4 entram e 8 de insumo saem; a ordem segue com 6 e 12 |
| Faltou um insumo e usaram outro | mudar a receita ou deixar o insumo errado na ordem | troca só na ordem, com o custo refeito |
| Receita mudada depois da ordem | o previsto não existia | previsto pela receita da época ao lado do usado |

A parte terminada vira uma ordem finalizada com o número da original e uma barra (`/1`, `/2`); a soma das partes é a ordem de antes, insumo por insumo.

**Aceite:**
- [x] Terminar mais do que falta, ou sem insumo em estoque, não grava nada.
- [x] Ordem finalizada não se divide nem troca insumo.
- [x] Ordem, produto e receita de outra empresa não são lidos nem gravados.

### US-ESTOQUE-011 · Consultas de estoque: situação de hoje, saldo numa data, rastreio do lote e fornecedores

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `app/Services/Estoque/MovimentosDoEstoque.php` · `app/Services/Estoque/ConsultasDeEstoque.php` · `app/Services/Estoque/RastreioDoLote.php` · `app/Http/Controllers/Estoque/ConsultasController.php` · `resources/js/Pages/Estoque/Consultas/Index.tsx`

**Testado em:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` · `tests/js/estoque-consultas.test.tsx`

Só leitura, na empresa que ligou `consultas_de_estoque`. Contas:

- saldo numa data = saldo de hoje menos o que se moveu depois dela; valor = saldo vezes o custo da última entrada até o dia;
- previsto = saldo − bloqueado (com `enderecos_do_estoque`, UC-CEST-09) + a chegar − prometido; cobertura = saldo ÷ média diária da saída de 90 dias;
- nota do fornecedor = prazo (peso 5), devolução (3) e preço (2); sem prazo medido não há nota.

**Aceite:**
- [x] A soma dos movimentos é igual ao extrato do produto e ao saldo do cadastro.
- [x] O lote do insumo leva à ordem, ao produto pronto, à outra filial e ao cliente.
- [x] Custo e valor não saem do servidor para quem não pode ver.

### US-ESTOQUE-012 · Controles de compra, depósito, planejamento, custo e fabricação para empresa média e grande

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-24
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/` · `app/Http/Controllers/Suprimentos/PainelController.php` · `resources/js/Pages/Suprimentos/Painel.tsx` · `app/Http/Controllers/StockAdjustmentController.php` · `database/migrations/2026_12_28_050000_create_estoque_baixas_por_endereco_table.php` · `Modules/Manufacturing/Services/LiberacaoDaOrdem.php` · `Modules/Manufacturing/Services/OrdemEmRascunho.php` · `Modules/Compras/Services/CotacaoPeloLink.php` · `Modules/Jana/Ai/Tools/Compra/EstoqueAcabandoTool.php` · `database/migrations/2026_12_25_000000_create_suprimentos_controles_tables.php`

**Testado em:** `tests/Feature/Estoque/CompraPelaNotaTest.php` · `tests/Feature/Estoque/ControlesDeCompraTest.php` · `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php` · `tests/Feature/Estoque/ControlesDeDepositoTest.php` · `tests/Feature/Estoque/ControlesDePlanejamentoTest.php` · `tests/Feature/Estoque/ControlesEmEscalaTest.php` · `tests/Feature/Estoque/CotacaoEConferenciaTest.php` · `tests/Feature/Estoque/LancamentosSimultaneosTest.php` · `tests/js/suprimentos-painel.test.tsx`

Cada controle é um `Assunto` com regra própria, desligada por empresa: `php artisan suprimentos:regras {empresa} --ligar=regra`. Casos em `resources/js/Pages/Suprimentos/Painel.casos.md`.

**Contas que mudam custo ou conta a pagar (só na empresa que liga):**

| Situação | Antes | Depois | A soma que não muda |
|---|---|---|---|
| Frete de 80 à parte, compra de 10 a 30 e 10 a 10 (`despesa_no_custo_da_compra`) | lotes a 30 e 10 | repartido pelo valor: 36 e 12 | conta a pagar da compra: 400 |
| Nota de 1.060 com ICMS 18, PIS e Cofins 92,50 e IPI 50 (`impostos_fora_do_custo` = 7) | custo 106,00 por unidade | custo 89,95 | valor a pagar: 1.060 |
| Serviço de 30 feito fora numa ordem de 120 para 10 (`fabricacao_em_terceiro`) | 12 por unidade | 15 por unidade | insumo gasto |
| Sobra de 5 a 4 numa ordem de 100 para 10 (`sobra_da_fabricacao`) | principal a 10 | principal a 8 e sobra a 4 | valor em estoque: 100 |
| Desmontar 4 que custaram 15, com 75% de aproveitamento (`desmontar_produto`) | 60 em produto pronto | 30 em insumo e 30 de perda | o insumo nunca volta valendo mais do que o pronto custou |
| Nota de 1.000 em três parcelas (`compra_pela_nota`) | uma conta de 1.000 no primeiro vencimento | três contas com o vencimento de cada uma | total a pagar: 1.000 |

**Bloqueado não conta; o que só espera conta para comprar, mas não sai (UC-SUPRI-70).** `MercadoriaPresa` devolve as duas quantidades na mesma leitura:

- **comprar, fabricar, prever e a assistente** descontam só o que está em endereço bloqueado. O que está em inspeção, por conferir ou com terceiro continua nosso e fica livre em breve: pedir de novo seria comprar em dobro;
- **a reposição** segue a mesma regra, por `MercadoriaPresa::bloqueadas`: requisição pelo mínimo (UC-REQMIN-09 a 13, que também conta o prometido e o a caminho), necessidade de compra (UC-REQC-11), itens da requisição à mão (UC-REQC-12), sugestão pelo giro (UC-ABC-06) e o cartão e o rascunho de compra da Jana (UC-MOTOR-540 e 541);
- **a perda** (ajuste, descarte de vencido e falta aprovada na contagem) sai primeiro do endereço bloqueado, e excluir o ajuste devolve ao mesmo lugar (UC-SUPRI-71, `estoque_baixas_por_endereco`);
- **ceder a outra filial** desconta tudo o que não pode sair agora: o menor entre saldo − presa e previsto, menos o que a filial guarda.

Só muda na empresa que ligou `enderecos_do_estoque`, `bloquear_ate_conferir` ou `material_com_terceiro`; o saldo mostrado continua o físico.

| Situação | Antes | Depois |
|---|---|---|
| Saldo 10, 4 bloqueadas, mínimo 8 | previsto 10, nada a comprar | previsto 6, comprar 2 |
| Saldo 10, 4 em inspeção, por conferir ou com terceiro, mínimo 8 | previsto 10, nada a comprar | igual |
| O mesmo saldo, guardando 1, com outra filial precisando de 8 | cede 8 | cede 5 |
| Filial com 100, guarda 70, 20 bloqueadas ou em inspeção | cede 30 | cede 10 |
| Filial com 100, guarda 70, 40 bloqueadas | cede 30 e fica com 30 livres | não cede |
| Saldo 10, 4 bloqueadas, 3 reservadas | previsto 7 | previsto 3 |
| Saldo 10, 8 bloqueadas, 5 reservadas, sem mínimo | previsto 5, nada a comprar | previsto -3, comprar 3 |
| Requisição pelo mínimo e cartão da Jana: saldo 10, 4 bloqueadas, mínimo 8 | não pede | pede 2 |
| Os mesmos: saldo 10, 12 no endereço bloqueado, mínimo 8 | não pede | pede 8 |
| Necessidade: reservado 8, mínimo 5, saldo 3 com 2 bloqueadas, 3 a caminho | 7 | 9 |
| Requisição pelo mínimo e cartão: saldo 10, 4 bloqueadas, 5 reservadas, 3 a caminho, mínimo 8 | não pede | pede 4 |
| Os mesmos, sem bloqueio: saldo 10, 5 reservadas, mínimo 8 | não pede | pede 3 |
| Os mesmos, sem bloqueio: saldo 5, 3 a caminho, mínimo 8 | pede 3 todo dia até chegar | não pede |
| Saldo 10, 4 bloqueadas, mínimo 8, perda das 4 | comprar 2 | comprar 2 (sem o desconto no endereço seriam 6) |
| Giro: 1 por dia, 40 dias, estoque 27 com 7 bloqueadas, 5 a caminho | 8 | 15 |

**Vale para todas as empresas, sem chave, porque é conserto:** a entrada soma no banco e não apaga a venda gravada no meio; dois lançamentos ao mesmo tempo não repetem o número; o pedido gerado pela cotação passa pela alçada; o PDF do pedido respeita quem só vê os próprios.

**Cadastro grande, medido em 24/12/2026** com 50 mil produtos, 50 mil lotes e 200 mil itens vendidos: plano 0,9 s, custo por filial 1,1 s, saldo numa data 1,3 s, contagem cíclica 3,1 s, sugestão entre filiais 3,6 s (antes não terminava em 4 minutos) e previsão 6,0 s.

**Aceite:**
- [x] Sem a regra ligada, a tela responde 404 e nenhuma conta muda.
- [x] Filial ou produto de outra empresa é recusado, mesmo para quem vê todas as filiais.
- [x] Toda conta acima tem prova por dois caminhos no teste.
- [x] Nenhuma tela faz uma consulta por produto.
- [x] Mensagem em português, envio repetido explicado e aviso de número de série além do saldo (UC-SUPRI-263).

### US-ESTOQUE-013 · Duas pessoas no mesmo documento não mexem no estoque duas vezes

> owner: wagner · priority: p0 · status: done · type: story · origin: revisao-de-qualidade-2026-12-25
> blocked_by: —

**Implementado em:** `app/Http/Middleware/UmPorVez.php` · `routes/web.php` · `Modules/Manufacturing/Routes/web.php` · `Modules/Connector/Routes/api.php` · `app/Services/Sells/CancelamentoDaVenda.php` · `app/Console/Commands/Estoque/ConferirDobroCommand.php`

**Testado em:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php`

Excluir, devolver, finalizar ou mudar a situação lê o documento e depois mexe no saldo. Com o documento aberto em duas telas, os dois pedidos liam antes de qualquer um gravar, e o saldo andava duas vezes. Agora o segundo pedido espera o primeiro terminar, por documento, e só então lê. A espera mora no banco (`GET_LOCK`), some sozinha se a conexão cair e não segura quem está em outro documento.

**Vale para todas as empresas, sem chave, porque é conserto.** Nenhuma conta muda para quem trabalha sozinho no documento, e nada já gravado é corrigido: `php artisan estoque:conferir-dobro` só conta onde pode ter acontecido.

| Duas pessoas juntas | Antes | Depois |
|---|---|---|
| Excluir a mesma compra de 10, com 20 de outra | saldo 10 | saldo 20 |
| Excluir o mesmo ajuste de 4, saldo certo 10 | saldo 14 | saldo 10 |
| Excluir a mesma venda de 6, saldo certo 10 | saldo 16 | saldo 10 |
| Devolver 8 de uma compra de 10 | saldo -6 | saldo 2 |
| Finalizar a mesma ordem de 10 que usa 20 | produz 20, gasta 40 | produz 10, gasta 20 |
| Receber 4 e 6 do mesmo pedido de 10 | pedido parcial com 4 | pedido completo com 10 |
| Cancelar e excluir a mesma venda de 6, saldo certo 10 | saldo 16 | saldo 10 |
| Cancelar a venda de 6 e devolver 5 dela, saldo certo 10 | saldo 15 | saldo 10 |
| Excluir as duas entradas do mesmo pedido | pedido parcial, sem nada entregue | pedido volta a esperar tudo |

**Aceite:**
- [x] Os mesmos dois pedidos, um de cada vez ou juntos, dão o mesmo saldo e o mesmo lote.
- [x] Quem espera demais recebe um aviso claro, e nada é gravado pela metade.
- [x] O comando de conferência não grava nada, e compara o saldo de cada produto com a soma dos documentos.
- [x] Venda cancelada não aceita devolução.

### US-ESTOQUE-014 · O custo, o lote e o mês fechado valem em todas as portas

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-qualidade-2026-12-25
> blocked_by: —

**Implementado em:** `app/Services/Estoque/CustoDaTransferencia.php` · `app/Services/Estoque/ProdutoSemCusto.php` · `app/Services/Estoque/CustoSoParaQuemVe.php` · `app/Http/Middleware/PrecoDeCompraSoParaQuemVe.php` · `app/Utils/ProductUtil.php` · `app/Console/Commands/Estoque/CustoAntesDeChegarCommand.php` · `app/Services/Suprimentos/PeriodoDoEstoque.php` · `app/Services/Suprimentos/MercadoriaPresa.php` · `app/Services/Suprimentos/Assuntos/ComTerceiros.php` · `app/Services/Suprimentos/Assuntos/PrazoDoFornecedor.php` · `app/Services/Suprimentos/Assuntos/CustoMedioDaEmpresa.php` · `Modules/Compras/Services/CustoMedioMovel.php`

**Testado em:** `tests/Feature/Estoque/CustoLoteEFilialTest.php` · `tests/Feature/Estoque/CustoEscondidoTest.php` · `tests/Feature/Estoque/CustoPorOutraPortaTest.php` · `tests/Feature/Estoque/ConferirFiliaisCommandTest.php` · `tests/js/custo-escondido.test.tsx`

O avaliador achou caminhos em que o valor ou a regra se perdiam ao passar de um documento para outro. O que muda conta ou recusa trabalho nasce desligado, por empresa, em `php artisan suprimentos:regras`:

| Regra | Sem ela | Com ela |
|---|---|---|
| `transferencia_pelo_custo_do_lote` | 12 unidades que custaram 140 chegam valendo 240 | chegam valendo 140 |
| `vencido_nao_entra_na_fabricacao` | o lote vencido vira insumo | sai o que vence hoje ou depois |
| `bloquear_ate_conferir` | a compra é vendida antes da conferência | só depois de conferida, a partir da data escolhida |
| `material_com_terceiro` | o que está no conserto pode ser vendido | segue no saldo e no valor, mas não sai |
| `prazo_do_fornecedor` | o prazo só era lido | tem tela, com o que o fornecedor cumpriu |
| `custo_medio_movel` | só pela configuração da instalação inteira | liga em uma empresa |
| `custo_so_para_quem_ve` | o custo segue a permissão de cada tela | quem não vê preço de compra não o recebe na transferência, no ajuste, na compra, no Editar produto, nos relatórios, no extrato do fornecedor, na auditoria, na API nem na Jana, nem o lucro e a margem, que o revelam, e o servidor grava o certo; lançar e editar compra, pedido, devolução e estoque inicial fica com quem vê o preço (UC-EST-91 a UC-EST-95). Seguem com a permissão deles: total da compra para quem paga ou tem o relatório de compras, impostos, Financeiro, documentos recebidos no Fiscal, custos da Produção e da Gráfica |
| `cambio_na_compra` | a compra nova em outra moeda grava com câmbio 1 | pede o câmbio e mostra o total em reais |
| `periodo_fechado_ate` | já existia, mas venda, devolução avulsa, estoque inicial, sobra e reabertura passavam | nenhuma porta passa |

Vale para todas: o custo médio, onde está ligado, conta a devolução ao fornecedor e a correção de preço.

Vale para todas: só a mercadoria que chegou dá preço. O custo sugerido na transferência, no ajuste e na devolução é o da última entrada recebida, e a compra só troca o custo do cadastro quando é recebida. `php artisan estoque:custo-antes-de-chegar` conta, por empresa, o que está gravado com outro preço; corrigir é decisão à parte (UC-EST-88 a UC-EST-90).

**Aceite:**
- [x] Transferir, devolver e corrigir não criam nem somem valor.
- [x] Com a regra desligada, saldo, custo e recusa são os de antes.
- [x] Nenhum dado gravado é corrigido.

### US-ESTOQUE-015 · Quem cuida da plataforma liga as regras por empresa, sabendo quem é afetado

> owner: wagner · priority: p1 · status: done · type: story · origin: decisao-do-dono-2026-12-25
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/AntesDeLigarRegra.php` · `app/Http/Controllers/Suprimentos/RegrasPorEmpresaController.php` · `resources/js/Pages/Suprimentos/RegrasPorEmpresa.tsx`

**Testado em:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php` · `tests/js/suprimentos-regras.test.tsx`

As regras só ligavam por comando no servidor, sem dizer quem perderia algo. A tela `/suprimentos/regras`, só para `superadmin`, liga uma regra por vez em uma empresa e guarda quem mudou e o que era antes. A regra que esconde o custo confere quem lançou compra, pedido, devolução, estoque inicial, transferência, ajuste ou cotação nos últimos 90 dias sem a permissão de ver preço de compra: enquanto houver alguém, ela não liga, nem pelo comando.

**Aceite:**
- [x] Só quem cuida da plataforma abre a tela e muda.
- [x] A regra muda em uma empresa e em nenhuma outra.
- [x] A regra que tiraria de alguém o que usa hoje não liga e diz o nome.
- [x] Fica registrado quem mudou, quando e o valor anterior.

### US-ESTOQUE-016 · A data do documento é a do lançamento

> owner: wagner · priority: p1 · status: done · type: bug · origin: teste-na-empresa-de-demonstracao-2026-12-25
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/DataDoDocumento.php` · `resources/views/purchase_order/create.blade.php` · `resources/views/purchase_order/edit.blade.php` · `Modules/Manufacturing/Resources/views/production/create.blade.php`

**Testado em:** `tests/Feature/Estoque/AcertoEHoraDasComprasTest.php` · `tests/Feature/Estoque/CampoDeDataDoFormularioTest.php` · `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` · `tests/Feature/Estoque/DatasDeslocadasCommandTest.php`

O formulário antigo de pedido, compra, devolução, transferência e ordem nascia com 3 horas a mais, e abrir para editar somava outras 3 a cada vez que se salvava. A [ADR 0066](../../decisions/0066-format-date-shift-3h-preservado-legacy-clientes.md) guarda a diferença só no que se mostra, nunca no que se grava: o campo do formulário passa a ter a hora certa em todas as empresas. Nas listas e fichas, a hora certa é a regra `hora_certa_nas_listas`, que nasce desligada.

**Aceite:**
- [x] O campo de data nasce com a hora de agora.
- [x] Abrir e salvar não muda a data nem a entrega prometida.
- [x] A lista mostra a hora do lançamento só na empresa que liga a regra; nas outras, a de sempre.
- [x] Nenhuma data gravada é corrigida.
- [x] Editar venda, despesa, agenda do CRM, tarefa, ordem da assistência, desconto no extrato, lançamento da conta e pagamento da folha: o campo traz a hora certa, e nenhum formulário novo volta a somar (UC-SUPRI-68, UC-SEDIT-41). As telas antigas de presença ficam de fora.
- [x] `php artisan documentos:datas-deslocadas` conta, por empresa, as vendas e compras editadas com a data adiantada, e quantas mudaram de dia ou de mês. Só lê; corrigir o que está gravado é decisão à parte (UC-SUPRI-69).

### US-ESTOQUE-017 · A devolução ao fornecedor desconta do que se deve na compra

> owner: wagner · priority: p1 · status: done · type: story · origin: teste-na-empresa-de-demonstracao-2026-12-25
> blocked_by: —

**Implementado em:** `app/Domain/Devolucao/Services/FinanceiroDaDevolucaoCompra.php` · `app/Domain/Devolucao/Services/ConsultaDevolucoesCompra.php` · `resources/js/Pages/PurchaseReturn/_components/AcertoFinanceiroCompra.tsx`

**Testado em:** `tests/Feature/Estoque/AcertoEHoraDasComprasTest.php` · `tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx` · `tests/js/estoque-compras-usabilidade.test.tsx`

O valor devolvido virava um "a receber" à parte e a compra seguia a pagar inteira: quem pagava pela lista pagava a mais. O acerto (abater, receber ou crédito) existia só por configuração do servidor e ainda pedia para agrupar à mão. A regra `acerto_da_devolucao`, por empresa e desligada, traz o acerto para a tela e faz o "abater" descontar na hora, da parcela que vence primeiro, só até cobrir o valor. Cancelar a devolução desfaz. Sem a regra nenhum valor muda; a lista de compras passa a avisar a devolução a acertar.

**Aceite:**
- [x] Compra de 300,00 com 20,00 devolvidos fica a pagar 280,00, na lista e no Financeiro.
- [x] A segunda devolução desconta do que sobrou; cancelar na ordem volta ao valor de antes.
- [x] Conta que sobrou já paga impede o cancelamento, com o motivo.
- [x] Abatimento em duas ou mais parcelas fecha no centavo, na compra e na venda agrupada (UC-SUPRI-67, US-FIN-096).
- [x] Devolução em aberto aparece "Em aberto", não "vencido".

### US-ESTOQUE-018 · O número de série digitado na venda fica guardado e acompanha a peça

> owner: wagner · priority: p1 · status: done · type: bug · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/SeriesDaVenda.php` · `app/Utils/TransactionUtil.php` · `app/Observers/ReservaDaVendaObserver.php` · `resources/js/Pages/Sells/_components/edicaoVenda.ts`

**Testado em:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` · `tests/js/sells-edicao-venda.test.ts` · `tests/js/sells-edit-serie-travada.test.tsx`

A venda pedia o número de série e o servidor o descartava. Agora ele fica na observação do item (`sell_line_note`), onde o formulário antigo sempre o pediu e de onde sai no recibo; não há coluna nova. Com a regra `numero_de_serie` ligada, a peça registrada em Números de série é ligada ao item vendido. Um item com várias peças leva um número por linha, ou separados por vírgula.

| Situação | Antes | Depois | O que não muda |
|---|---|---|---|
| Vender com A1, regra desligada | o número se perde | fica no item e volta na edição | nada é ligado nem recusado |
| Vender com A1 registrado, regra ligada | A1 segue "Em estoque" | A1 vendida nesta venda | saldo: 10 → 9 |
| Vender A1 de novo | aceita | recusada, com o número da outra venda | saldo: 9 |
| Trocar A2 por A3 no item | nada acontece | A2 livre, A3 vendida | saldo |
| Cancelar, excluir ou tirar o item | peça ligada à mão ficava presa | peça livre, uma vez | o estoque volta uma vez, como antes |
| Mudar o número em venda com nota ou de acerto, regra ligada | some, e a tela diz "salvo" | campo fechado e pedido recusado, com o motivo | regra desligada |
| Copiar a venda com A1, regra ligada | a cópia leva A1 | a cópia nasce sem A1 | o resto da observação |
| Vender com número não registrado, regra ligada | nenhum aviso | grava e avisa | a venda não é impedida |

**Aceite:** UC-SEDIT-42 a UC-SEDIT-48 em `resources/js/Pages/Sells/Edit.casos.md`.
- [x] Com a regra desligada, nada muda além de o número ser guardado.
- [x] Peça de outra empresa nunca é ligada nem solta.
- [x] Salvar sem mexer não liga, não solta e não apaga.
- [ ] Devolução da venda ainda não solta a peça sozinha: use "Voltou" em Números de série.

### US-ESTOQUE-020 · Um local pode ser marcado como "não vende e não repõe" (depósito de defeito)

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/LocalForaDaVenda.php` · `app/Services/Suprimentos/Assuntos/LocaisQueNaoVendem.php` · `database/migrations/2026_12_29_010000_create_estoque_locais_fora_da_venda_table.php` · `app/Utils/TransactionUtil.php`

**Testado em:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`

A peça devolvida com defeito precisa de um lugar que conte no estoque sem voltar para a venda. Com a regra `local_que_nao_vende` ligada, a tela Depósito, assunto "Locais que não vendem", marca o local. Quem decide é um serviço só, `LocalForaDaVenda`: a venda é recusada ao gravar o documento, seja qual for a tela, a importação ou a API; quem compra, repõe ou sugere transferência pula o local.

Exemplo: 8 blusas na loja, 1 com defeito no depósito, mínimo 10.

| Situação | Antes | Depois | O que não muda |
|---|---|---|---|
| Requisição das 6h30 e plano, depósito | compra 9 | compra 0 | loja: compra 2 |
| Sobra para a loja | sugere mandar 1 | não sugere | sobra entre lojas que vendem |
| Vender do depósito | aceita | recusada, com o motivo | vender da loja |
| Orçamento do depósito vira venda | aceita | recusada; segue orçamento | ver e apagar o orçamento |
| Venda antiga do depósito | tudo aceito | só não pode levar mais | ver, receber, diminuir, devolver, cancelar |
| Saldo mandado à loja virtual, se ela usa esse local | 1 | 0 | os outros locais |
| Valor do estoque | conta 9 peças | conta 9 peças | valor |
| Devolução, ajuste, transferência, devolução ao fornecedor | aceita | aceita | saldo e lote |

**Aceite:** UC-SUPRI-80 a UC-SUPRI-84 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [x] Nasce desligado; ligado sem nenhum local marcado, nada muda.
- [x] O local de outra empresa não é marcado, e a marca de uma empresa não vale na outra.
- [x] Sempre sobra um local ativo que vende.
- [ ] Acerto de consignação antiga cujo local de origem foi marcado depois é recusado: volte a vender no local, acerte e marque de novo.

### US-ESTOQUE-030 · A ordem de fabricação guarda o insumo dela

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Estoque/ReservaDoInsumoDaOrdem.php` · `app/Services/Suprimentos/Assuntos/ReservasDaOrdem.php` · `app/Services/Estoque/CompromissosDoEstoque.php` · `Modules/Manufacturing/Services/AndamentoDaOrdem.php` · `Modules/Manufacturing/Http/Controllers/ProductionController.php`

**Testado em:** `tests/Feature/Estoque/ReservaDoInsumoDaOrdemTest.php`

Usa a mesma `stock_reservations` da venda e da OS, com o número da ordem em `transaction_id`. A reserva é da necessidade inteira, não vence e nunca muda o saldo: a baixa continua no finalizar. Quem abriu antes é atendido antes. Regra `reservar_insumo_da_ordem`, desligada por empresa.

| Saldo 100, ordem A de 70, ordem B de 50 | Antes | Depois |
|---|---|---|
| Livre para a B | 100 | 30 |
| Falta que o comprador vê | 0 | 20 |
| Finalizar a B primeiro | gasta 50 e a A fica sem | recusada, com a falta |
| Prometido na consulta de estoque | 120 | 120 (sem contar a reserva e a linha) |
| Excluir a A | nada a soltar | 70 voltam a ficar livres, saldo 100 |

**Aceite:** UC-SUPRI-120 a UC-SUPRI-123 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Ordem aberta antes de ligar a regra só reserva pelo botão "Reservar"; desligar a regra solta tudo.

### US-ESTOQUE-031 · O retalho guarda medida e corrida do aço

> owner: wagner · priority: p2 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/RetalhosComMedida.php` · `app/Services/Suprimentos/Assuntos/SobrasDaOrdem.php` · `database/migrations/2026_12_29_020100_add_medida_perda_to_mfg_sobras_remessas.php`

**Testado em:** `tests/Feature/Estoque/RetalhoComMedidaTest.php`

A corrida é o lote do material que a ordem consumiu. O sistema copia, e recusa corrida que a ordem não usou. Regra `medida_da_sobra`, sobre `sobra_da_fabricacao`.

| Chapa de 84,78 kg a 8,00; retalho de 23,55 kg | Antes | Depois |
|---|---|---|
| Custo da ordem | 489,84 | 489,84 (678,24 − 188,40) |
| Corrida do retalho | nenhuma | a da chapa |
| Próxima ordem do mesmo material | nada avisa | mostra o retalho que resta |

**Aceite:** UC-SUPRI-124 e UC-SUPRI-125 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] O peso do retalho é digitado; o sistema não calcula peso pela medida.

### US-ESTOQUE-032 · A peça perdida no terceiro sai da ordem e pode ser cobrada

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/Assuntos/FabricacaoEmTerceiro.php` · `app/Services/Suprimentos/Assuntos/ComTerceiros.php` · `Modules/Manufacturing/Services/OrdemEmRascunho.php` · `Modules/Manufacturing/Services/LiberacaoDaOrdem.php` · `database/migrations/2026_12_29_020100_add_medida_perda_to_mfg_sobras_remessas.php`

**Testado em:** `tests/Feature/Estoque/PerdaNoTerceiroTest.php`

Regra `perda_no_terceiro`, sobre `fabricacao_em_terceiro`. A cobrança vai para Contas a receber, uma por remessa, e não reduz o custo da ordem.

| 100 peças, material 2.000,00, serviço 485,00, 3 perdidas | Antes | Depois |
|---|---|---|
| Peças boas na ordem | 100 | 97 |
| Custo por peça | 24,85 | 25,62 |
| Total da ordem | 2.485,00 | 2.485,00 |
| Entram no estoque ao finalizar | 100 | 97 |

**Aceite:** UC-SUPRI-126 a UC-SUPRI-128 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Para ninguém vender o insumo que já está no terceiro, ligue também `reservar_insumo_da_ordem`.

### US-ESTOQUE-040 · Papel comprado em kg entra no estoque em folhas

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/PapelEmKg.php` · `app/Services/Suprimentos/Assuntos/PapeisEmKg.php` · `app/Http/Controllers/PurchaseController.php` · `Modules/Compras/Services/PreencherCompraPelaNota.php` · `resources/js/Pages/Purchase/_components/numerosDaCompra.ts` · `database/migrations/2026_12_29_070000_create_papel_da_grafica_tables.php`

**Testado em:** `tests/Feature/Estoque/PapelEmKgTest.php` · `tests/js/purchase-papel-em-kg.test.tsx`

Regra `papel_em_kg`. Cada papel tem gramatura e formato; kg por folha = g/m² × largura × altura (em metros) ÷ 1000. A compra manda o peso, e o servidor grava folhas inteiras, com o custo em 10 casas. O estoque fica só em folhas.

A subunidade do núcleo não serve: o fator é da unidade, não do produto, e guarda 4 casas (cada papel pediria um "kg" próprio, e 950,4 kg dariam 10.000,01 folhas). Para resma ela serve: subunidade de 500 folhas.

| 950,4 kg a 8,00, papel 150 g/m² em 66 × 96 | Antes | Depois |
|---|---|---|
| Entra no estoque | 950,4 | 10.000 folhas |
| Custo por unidade | 8,00 | 0,76032 |
| Total da compra | 7.603,20 | 7.603,20 |
| Gastas 4.300 folhas | não tinha como | 3.269,38 |
| Resta em estoque | não tinha como | 5.700 folhas, 4.333,82 |

**Aceite:** UC-SUPRI-140 a UC-SUPRI-142 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] O custo do cadastro tem 4 casas (0,7603): para a ordem fechar no centavo com a compra, ligue também `custo_pelo_lote_consumido`.
- [ ] O pedido de compra, a edição da compra e as telas antigas continuam em folhas.

### US-ESTOQUE-041 · Perda do acerto separada da perda da tiragem na ordem

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Estoque/AcertoETiragem.php` · `app/Services/Suprimentos/Assuntos/AcertoDaOrdem.php` · `Modules/Manufacturing/Services/OrdemEmRascunho.php` · `Modules/Manufacturing/Services/AndamentoDaOrdem.php` · `Modules/Manufacturing/Http/Controllers/ProductionController.php`

**Testado em:** `tests/Feature/Estoque/AcertoETiragemTest.php`

Regra `acerto_e_tiragem`. A quantidade que a ordem já pedia é a base, sem perda. O acerto é uma quantidade fixa, a tiragem é uma porcentagem da base, e as duas entram no consumo da ordem. Apontado o usado, o consumo passa a ser o de verdade.

| 10.000 impressos, 2.500 folhas a 0,7603 | Antes | Previsto | Usado |
|---|---|---|---|
| Acerto | não separava | 200 | 290 |
| Tiragem | não separava | 75 | 110 |
| Folhas da ordem | 2.500 | 2.775 | 2.900 |
| Custo da ordem | 1.900,75 | 2.109,83 | 2.204,87 |

**Aceite:** UC-SUPRI-143 a UC-SUPRI-145 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Finalizar sem apontar é aceito: baixa o previsto, e a linha fica "Sem apontar".

### US-ESTOQUE-042 · Insumo equivalente quando falta o reservado

> owner: wagner · priority: p1 · status: done · type: story · origin: revisao-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Estoque/InsumoEquivalente.php` · `app/Services/Suprimentos/Assuntos/TrocaDeInsumo.php` · `app/Services/Suprimentos/Assuntos/InsumosEquivalentes.php` · `app/Contracts/Fabricacao/OrdemDeFabricacao.php` · `Modules/Manufacturing/Services/OrdemEmRascunho.php`

**Testado em:** `tests/Feature/Estoque/InsumoEquivalenteTest.php`

Regra `insumo_equivalente`, sobre `reservar_insumo_da_ordem`. Os pares ficam em `produtos_similares`, a mesma tabela do balcão de peças. A pessoa escolhe a ordem inteira ou só a falta, diz quem aceitou, e pode desfazer enquanto a ordem está em rascunho.

| Saldo 8.000, ordem A 5.000, ordem B 4.000, outro papel 6.000 | Antes | Troca tudo | Troca só a falta |
|---|---|---|---|
| B reserva do papel dela | 4.000 | 0 | 3.000 |
| B reserva do outro papel | 0 | 4.000 | 1.000 |
| Falta para a B | 1.000 | 0 | 0 |
| Livre do outro papel | 6.000 | 2.000 | 5.000 |

**Aceite:** UC-SUPRI-146 a UC-SUPRI-149 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] O sistema não troca sozinho. Quem não troca segue com a falta na lista do comprador.

### US-ESTOQUE-050 · Validade e etiqueta do que a cozinha preparou

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-restaurante-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Estoque/ValidadeDoPreparo.php` · `Modules/Manufacturing/Http/Controllers/ProductionController.php` · `app/Http/Controllers/LabelsController.php` · `resources/views/labels/partials/preparo.blade.php` · `resources/js/Pages/Produto/Etiquetas/Index.tsx`

**Testado em:** `tests/Feature/Estoque/ValidadeDoPreparoTest.php` · `tests/js/etiqueta-do-preparo.test.tsx`

O preparo é a ordem de fabricação que já existia. A regra `validade_do_preparo`, por empresa e desligada, soma o prazo do cadastro do produto à hora do preparo e imprime a etiqueta pela tela que já existia. O prazo aceita fração de dia: 0,5 são 12 horas. O sistema não escolhe o prazo: quem responde pela cozinha preenche.

| Situação | Antes | Depois, com a regra |
|---|---|---|
| Finalizar sem digitar validade, prazo de 5 dias | lote sem validade | vence 5 dias depois, na mesma hora |
| Finalizar sem digitar lote | lote vazio | número da ordem |
| Validade ou lote digitados | o que foi digitado | igual |
| Produto sem prazo | sem validade | igual, e a etiqueta não sai |
| Quantidade, saldo e custo | 8 kg a 12,50 | igual |

**Aceite:** UC-SUPRI-160 a UC-SUPRI-162 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [x] Reabrir a ordem tira só a data e o lote que o sistema pôs.
- [ ] O lote vencido sai por ajuste com o motivo "Perda": não há baixa automática.

### US-ESTOQUE-051 · Para onde foi o insumo: consumo real contra o da receita

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-restaurante-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Estoque/ConsumoDaReceita.php` · `app/Services/Suprimentos/Assuntos/ConsumoRealETeorico.php` · `resources/js/Pages/Suprimentos/Painel.tsx`

**Testado em:** `tests/Feature/Estoque/ConsumoDaReceitaTest.php` · `tests/js/suprimentos-periodo.test.tsx`

Relatório em `/suprimentos/custos/consumo`, com a regra `consumo_da_receita`, por empresa e desligada. Só lê: nenhum saldo muda. A conta vai da primeira à última contagem fechada do produto na filial, dentro do período.

| Caso | Saiu de fato | Pela ficha | Perda lançada | Sem explicação |
|---|---|---|---|---|
| Carne: 20 + 30 − 8 | 42 | 36 | 2 | 4 |
| Peça: 0 + 5 − 0 | 5 | 3 | 1 | 1 |

"Pela ficha" é o insumo que cada venda gravou, na ficha daquele dia. O valor usa o custo de compra do cadastro, o mesmo do ajuste da contagem.

**Aceite:** UC-SUPRI-163 a UC-SUPRI-166 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [x] Sem as duas contagens, com prato sem ficha ou com data trocada, avisa e não acusa falta.
- [x] O insumo do adicional entra na conta assim que a venda passar a gravá-lo.

### US-ESTOQUE-060 · A peça com número de série fica guardada na OS que a usa

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-da-assistencia-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/SeriesDaOs.php` · `app/Services/Suprimentos/Assuntos/SeriesNaOrdem.php` · `app/Services/Suprimentos/SeriesDaVenda.php` · `app/Services/Sells/ReservaDaOsNaVenda.php` · `Modules/Repair/Observers/JobSheetObserver.php`

**Testado em:** `tests/Feature/Estoque/SerieNaOrdemTest.php`

O técnico bipa a peça em Peças da assistência › Peças usadas na OS. Quando o cliente volta, a busca pelo número diz de qual OS a peça é. Regra `serie_na_ordem`, desligada, que só vale com `numero_de_serie` ligada. Não mexe em saldo nem em lote.

| Situação | Antes | Depois | O que não muda |
|---|---|---|---|
| 10 baterias numeradas, uma aplicada | 10 livres, nenhuma ligação com a OS | 9 livres, B1 na OS | saldo 10 até a venda |
| Venda da OS | B1 segue "Em estoque" | B1 vendida nesta venda | saldo 10 → 9, como antes |
| Venda da OS cancelada | — | B1 volta a constar só na OS | saldo 9 → 10, uma vez |
| B1 em outra OS ou no balcão | aceita | recusada, com o número da OS | — |
| Peça tirada da OS, OS cancelada ou excluída | — | B1 livre | — |

**Aceite:** UC-SUPRI-180 a 182 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Teste verde na lane Estoque.

### US-ESTOQUE-061 · Aparelho da empresa desmontado para tirar peças

> owner: wagner · priority: p2 · status: done · type: story · origin: casos-da-assistencia-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/DesmontagemDeAparelho.php` · `app/Services/Suprimentos/Assuntos/AparelhosDesmontados.php` · `app/Services/Suprimentos/MovimentoInterno.php` · `app/Services/Suprimentos/AjusteDaAssistencia.php`

**Testado em:** `tests/Feature/Estoque/AparelhoDesmontadoTest.php`

O técnico pede, outra pessoa aprova, e só então o estoque muda. O custo é o do lote de onde o aparelho saiu. A peça sem valor divide o que sobrar; sem peça para dividir, a sobra é o jogado fora. Regra `desmontar_aparelho`, desligada; com o número 1, quem pede também aprova. A desmontagem da fabricação não serve aqui: ela desfaz uma receita, e o aparelho usado não tem uma.

| Aparelho de 300 | Antes | Depois da aprovação | Depois de desfazer |
|---|---|---|---|
| Aparelho no saldo | 1 | 0 | 1 |
| Tela, placa e bateria | 0 | 1 de cada, por 180, 80 e 40 | 0 |
| Valor do estoque | 300 | 300 | 300 |
| Informando 180, 80 e 10 | 300 | 270, e 30 jogados fora | 300 |

**Aceite:** UC-SUPRI-183 a 185 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Teste verde na lane Estoque.

### US-ESTOQUE-062 · As peças entregues ao técnico externo e o que falta ele explicar

> owner: wagner · priority: p2 · status: done · type: story · origin: casos-da-assistencia-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/Assuntos/PecasComTecnico.php` · `app/Services/Suprimentos/MercadoriaPresa.php` · `app/Services/Suprimentos/MovimentoInterno.php` · `app/Services/Suprimentos/AjusteDaAssistencia.php`

**Testado em:** `tests/Feature/Estoque/PecaComTecnicoTest.php`

Usa a tabela de "Nosso, com terceiros", marcada como técnico. A peça fica no saldo e presa até alguém dizer o que houve. Regra `peca_com_tecnico`, desligada. Aparelho de cliente mandado para fora não entra aqui: não é estoque da empresa.

| 5 peças de 200 | Saldo | Livre | Falta explicar | Valor em falta |
|---|---|---|---|---|
| Entregou 5 | 5 | 0 | 5 | 1.000 |
| Aplicou 3, sem OS | 2 | 0 | 2 | 400 |
| Devolveu 1 | 2 | 1 | 1 | 200 |
| Perdeu 1, com motivo | 1 | 1 | 0 | 0 |

Aplicada numa OS, a peça fica livre e quem a tira do saldo é a venda da OS.

**Aceite:** UC-SUPRI-186 a 188 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [ ] Teste verde na lane Estoque.

### US-ESTOQUE-080 · A própria empresa fecha o mês do estoque

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-por-porte-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/FechamentoMensal.php` · `app/Services/Suprimentos/PendenciasDoMes.php` · `app/Services/Suprimentos/Assuntos/FecharOMes.php` · `app/Services/Suprimentos/PeriodoDoEstoque.php` · `app/Http/Middleware/PeriodoFechado.php` · `app/Services/Sells/CancelamentoDaVenda.php` · `database/migrations/2026_12_29_110000_create_estoque_fechamentos_table.php`

**Testado em:** `tests/Feature/Estoque/FecharOMesTest.php`

A data do período fechado só era gravada pela equipe da plataforma. Em Custos de estoque, o assunto Fechar o mês deixa a empresa fechar o mês que já terminou, vendo antes o que falta. Nasce desligado, na regra `fechar_o_mes`. A trava é a mesma de US-ESTOQUE-014.

Há duas datas, e vale a maior: a da plataforma (`periodo_fechado_ate`) e a da empresa, na última linha de `estoque_fechamentos`. A empresa só muda a dela, então não afrouxa a da plataforma. Fechar um mês fecha os anteriores; reabrir solta aquele mês e os seguintes. Desligar a regra solta o que a empresa fechou, e a tela da plataforma avisa antes.

| Com novembro fechado pela empresa | Antes | Depois |
|---|---|---|
| Ajuste de 25/11 | entra | recusado, com o motivo |
| Ajuste de hoje | entra | entra |
| Mudar o valor da compra de novembro | muda | recusado, com o motivo |
| Cancelar a venda de novembro | cancela | recusado; a mensagem manda registrar a devolução com a data de hoje |
| Pagar a compra de novembro | entra | entra |
| Estoque 50.000, contador 48.500 | 1.500 só na tela do contador | 1.500 também na lista do que falta para fechar |

**Aceite:** UC-SUPRI-220 a UC-SUPRI-226 em `resources/js/Pages/Suprimentos/Painel.casos.md`.
- [x] Desligado, nada muda.
- [x] Fechar pede `estoque.fechar_mes`; reabrir pede `estoque.reabrir_mes` e motivo.
- [x] Mês corrente e futuro não fecham; fechar de novo grava uma vez só.
- [x] O histórico guarda quem, quando e por quê, e o banco recusa mudar ou apagar.

### US-ESTOQUE-090 · A loja vê quem avisar quando chega o tamanho que faltava

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/Assuntos/EsperaDoTamanho.php` · `resources/js/Pages/Suprimentos/_components/EscolherClienteDoCadastro.tsx`

**Testado em:** `tests/Feature/Estoque/EsperaDoTamanhoTest.php` · `tests/js/suprimentos-painel.test.tsx`

A vendedora anota quem quer uma peça em falta. Quando o saldo da loja cobre a vez da pessoa, ela aparece como "Chegou, avisar", na ordem dos pedidos. "Guardar" usa a reserva que já existe (`reserva_com_sinal`); vencido o prazo, a peça volta e vai para a próxima. O sistema não envia mensagem: abre a conversa pronta. Regra `espera_do_tamanho`, por empresa e desligada.

| Três esperam o M de 120,00, chegam 5 | Antes | Depois |
|---|---|---|
| Quem avisar | caderno | 3 pessoas, em ordem |
| Peças guardadas / livres | 0 / 5 | 3 / 2 |
| Venda recuperada | não se sabe | 360,00 |

**Aceite:** UC-SUPRI-252 a UC-SUPRI-256.
- [x] A peça só sai do saldo quando alguém clica em "Guardar".
- Fora desta entrega: A venda não avisa que a peça tem fila: até ser guardada, ela pode ser vendida a outra pessoa.

### US-ESTOQUE-091 · A venda usa só lote com a validade que o cliente aceita

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/PrazoDoCliente.php` · `app/Services/Suprimentos/Assuntos/PrazoDosClientes.php` · `app/Utils/TransactionUtil.php`

**Testado em:** `tests/Feature/Estoque/PrazoDoClienteTest.php`

Cada cliente pode ter um prazo mínimo de validade, geral ou por produto (o do produto vale no lugar do geral). A venda escolhe entre os lotes aceitos e, se não bastarem, é recusada com o que falta. Regra `prazo_minimo_do_cliente`, por empresa e desligada.

| Cliente de 60 dias pede 80 | Antes | Depois |
|---|---|---|
| Sai do lote A (60 un, 20 dias) | 60 | 0 |
| Sai do lote B (100 un, 120 dias) | 20 | 80 |
| Ficam A / B | 0 / 80 | 60 / 20 |
| Mercadoria em risco de volta, a 10,00 | 600,00 | 0,00 |

**Aceite:** UC-SUPRI-248 a UC-SUPRI-251.
- [x] Recusa também na empresa que vende sem saldo, quando há lote curto.
- Fora desta entrega: Condicional, consignação e reserva de produção não olham o prazo.
- Fora desta entrega: Trocar o cliente de uma venda já lançada não refaz a escolha do lote.

### US-ESTOQUE-092 · O pedido de venda faturado em partes fecha a conta

> owner: wagner · priority: p1 · status: done · type: bug · origin: casos-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Utils/TransactionUtil.php` · `app/Services/Sells/CancelamentoDaVenda.php` · `app/Http/Controllers/SellController.php` · `app/Http/Controllers/SellPosController.php`

**Testado em:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`

Faturar em partes já existia no servidor. Pela leitura do código, sete pontos não fechavam:

| Situação | Antes | Depois |
|---|---|---|
| Cancelar a segunda nota (40) | faltam 0, pedido concluído | faltam 40, pedido parcial |
| Duas notas ao mesmo tempo | uma parte podia se perder | as duas somam |
| Pedido com kit todo faturado | parcial para sempre | concluído |
| Um item faturado a mais e outro a menos | podia concluir | parcial |
| Nota muda em pedido cancelado | o pedido reabria | segue cancelado |
| Notas de 60 e 50 num pedido de 100, com a regra `pedido_a_entregar` ligada | as duas gravam | a segunda é recusada: só faltam 40 |
| Copiar a nota e excluir a cópia, ou venda repetida | devolvia ao pedido o que a cópia não faturou | nada muda |

**Aceite:** UC-SUPRI-240 a UC-SUPRI-243.
- [x] Com a regra `pedido_a_entregar` ligada, a venda não leva mais do que falta no pedido; desligada, entregar a mais continua entrando, com a linha do pedido travada (UC-SUPRI-259).
- Fora desta entrega: Não há tela em React para criar o pedido de venda; entregar é na US-ESTOQUE-094.

### US-ESTOQUE-093 · Produto que só sai em caixa fechada

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/CaixaFechada.php` · `app/Services/Suprimentos/Assuntos/CaixasFechadas.php` · `app/Utils/TransactionUtil.php`

**Testado em:** `tests/Feature/Estoque/CaixaFechadaTest.php`

O produto marcado só é vendido em múltiplo da caixa. O servidor recusa a quantidade quebrada em orçamento, pedido e venda, no ponto por onde todo item é gravado, e diz as duas quantidades que fecham. A gerente pode liberar uma quantidade para um cliente, no dia, uma vez. Regra `so_caixa_fechada`, por empresa e desligada.

| Caixa de 12, saldo 120, pedido de 30 | Antes | Depois |
|---|---|---|
| Vender 30 | grava, saldo 90 (7 caixas e meia) | recusa: use 24 ou 36 |
| Vender 36 | saldo 84 | saldo 84 (7 caixas) |

**Aceite:** UC-SUPRI-244 a UC-SUPRI-247.
- [x] Venda antiga quebrada abre e salva sem mudar.
- [x] Peça usada na OS, acerto de consignação e venda feita sem internet não são recusados: a peça já saiu.
- Fora desta entrega: A tela de venda mostra o motivo ao salvar, não enquanto se digita.

### US-ESTOQUE-094 · Pedidos a entregar, com a Nova venda já preenchida

> owner: wagner · priority: p1 · status: done · type: story · origin: casos-de-estoque-2026-12-28
> blocked_by: —

**Implementado em:** `app/Services/Suprimentos/PedidoAEntregar.php` · `app/Services/Suprimentos/Assuntos/PedidosAEntregar.php` · `app/Services/Sells/VendaPreenchida.php` · `resources/js/Pages/Sells/_components/pedidoAEntregar.ts`

**Testado em:** `tests/Feature/Estoque/PedidosAEntregarTest.php` · `tests/js/sells-pedido-a-entregar.test.tsx` · `tests/Feature/Sells/PedidoDeVendaPelaTelaTest.php`

A lista mostra, por item de pedido de venda, o pedido, o que já saiu, o que falta e o que está livre na loja. "Faturar agora" abre a Nova venda com o menor entre falta e livre, no preço, desconto e imposto do pedido. A lista não grava a venda: pagamento, caixa, limite do cliente, Pix e nota são conferidos na venda, que já tem essas portas. Regra `pedido_a_entregar`, por empresa e desligada.

| Pedido de 1.800,00 (100 × 19,00 − 100,00), saldo 60 | Antes | Depois |
|---|---|---|
| Ver o que falta | não há tela | falta 100, livre 60 |
| Primeira entrega | digitar tudo, no preço de hoje | 60 peças, 1.080,00 |
| Segunda entrega | idem | 40 peças, 720,00 |
| Soma das notas | sem garantia | 1.800,00 |

**Aceite:** UC-SUPRI-257, UC-SUPRI-258, UC-SUPRI-260, UC-SUPRI-261 e UC-S17 (a tela de venda aberta como pedido grava pedido).
- [x] Pedido de outra pessoa (sem ver todos), loja ou empresa não aparece nem abre.
- Fora desta entrega: Kit não entra pela Nova venda, que não monta as peças dele.
- Fora desta entrega: Frete e despesa do pedido viram aviso; a pessoa lança na nota em que for cobrar.
- Fora desta entrega: Quem não pode mudar preço nem dar desconto pode ser recusado, com as regras de alçada da empresa ligadas.

### US-ESTOQUE-095 · Ligar em todas as empresas as funções que só acrescentam tela

> owner: wagner · priority: p1 · status: done · type: story · origin: decisao-w-2026-12-29
> blocked_by: —

**Implementado em:** `app/Console/Commands/Suprimentos/RegrasDeSuprimentosCommand.php` · `app/Services/Suprimentos/RegrasDeSuprimentos.php`

**Testado em:** `tests/Feature/Estoque/RegrasPorEmpresaTest.php`

Decisão do [W] em 2026-12-29: em produção, todas as empresas ativas ficam com as funções que só acrescentam tela, botão ou aviso. `php artisan suprimentos:regras --todas --ligar=telas --simular` mostra o antes e o depois; sem `--simular`, grava. As que recusam, prendem mercadoria ou mudam custo seguem ligadas uma empresa por vez. `pedido_a_entregar` fica nesse segundo grupo: além da lista, recusa a venda acima do que falta no pedido.

**Aceite:** UC-SUPRI-262.
- [x] O que a empresa já tinha ligado, com o número dela, fica igual.
- Fora desta entrega: Empresa criada depois nasce com tudo desligado; rodar o comando de novo a inclui.
- Fora desta entrega: Desligar é uma empresa por vez, na tela ou no comando, para não apagar o que ela já usava.

### US-ESTOQUE-096 · Avisar quando o estoque inicial muda um mês já entregue no SPED

> owner: wagner · priority: p2 · status: done · type: story · origin: decisao-w-2026-12-29
> blocked_by: —

**Implementado em:** `app/Http/Middleware/AvisoDeMesEntregue.php` · `app/Contracts/Fiscal/MesesEntregues.php` · `Modules/Fiscal/Services/Sped/MesesGuardados.php`

**Testado em:** `tests/Feature/Produto/AvisoDeMesEntregueTest.php`

Decisão do [W] em 2026-12-29: avisar na tela, já ligado, e cada empresa pode desligar (`aviso_de_mes_entregue`). O estoque inicial nasce com a data do início do ano, então muda o saldo de mês entregue sem ninguém perceber. Quem quer impedir usa o período fechado.

**Aceite:** UC-PIDX-62, UC-PIMP-11.
- [x] Vale na janela, na tela antiga, no cadastro rápido e nas duas importações.
- Fora desta entrega: Compra, ajuste e transferência com data antiga não avisam.

### US-ESTOQUE-097 · As conferências de estoque rodam todo dia e avisam a equipe quando acham algo

> owner: wagner · priority: p1 · estimate: 4h · status: done · type: story · origin: auditoria-2026-12-30
> blocked_by: —

**Implementado em:** `app/Services/Estoque/AvisoDaConferencia.php` · `app/Console/Commands/Estoque/ConferirDobroCommand.php` · `app/Console/Commands/Estoque/ConferirFiliaisCommand.php` · `app/Console/Kernel.php` · `config/estoque.php`

**Testado em:** `tests/Feature/Estoque/ConferenciasDoEstoqueAvisamTest.php`

`estoque:conferir-filiais` às 4h45 e `estoque:conferir-dobro` às 4h50, com `--avisar`. O aviso segue os canais da conferência do dinheiro: a lista interna, sem empresa dona, e o sino da equipe da plataforma. Nasce desligado; ligar em produção é decisão do [W], com `ESTOQUE_CONFERENCIA_DIARIA_ENABLED=true`. Nada é gravado no estoque e nenhuma conta muda.

**Aceite:** (cada item tem um caso no teste)
- [x] Sem nada errado, as duas saem com 0 e não avisam.
- [x] Documento em dobro vira um aviso com o número dele, e rodar de novo no mesmo dia não repete, nem na lista nem no sino.
- [x] O caso de antes da janela de dois dias não entra no aviso.
- [x] Registro em filial de outra empresa também avisa.
- [x] O aviso de uma empresa não traz documento de outra, e pessoa de empresa cliente não recebe.
- [x] As duas estão agendadas, com a chave desligada de fábrica, e só rodam com ela ligada.
- [x] Sem `--avisar`, a saída segue a de antes e nada é gravado.
- Fora desta entrega: A conferência de filiais não tem janela; o que não for corrigido avisa de novo no dia seguinte.
