---
id: requisitos-estoque-spec
module: Estoque
title: "SPEC — Estoque (cross-cutting: saldo, reserva, movimentação)"
status: ativo
version: "1.0"
last_updated: "2026-12-24"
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

**Testado em:** `Modules/Compras/Tests/Feature/CurvaAbcReposicaoTest.php` (lane `compras-pest.yml`, UC-ABC-01..05).

Hoje existe alerta de estoque baixo e requisição por estoque mínimo (`RequisicaoEstoqueMinimoService`). Faltam a curva ABC (por faturamento e por margem, no período) e a sugestão de quanto comprar pelo giro e pelo prazo do fornecedor. Só leitura: não muda valor nem estoque.

Regras do cálculo (2026-10-27), na empresa inteira, período padrão de 90 dias:

- Vendido e faturamento das vendas finalizadas do período (quantidade − devolvida, preço com imposto).
- Margem = faturamento − custo do lote da venda (o mesmo do relatório de lucro). Venda sem lote amarrado deixa a margem do item nula.
- Curva por faturamento e, à parte, por margem: A enquanto o acumulado antes do item é menor que 80%, B até 95%, C o resto. Margem nula ou negativa é C.
- Sugestão = giro por dia × (prazo do fornecedor da última compra + dias de cobertura) − estoque − a caminho, para cima, nunca negativa. Sem prazo cadastrado, prazo 0.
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
