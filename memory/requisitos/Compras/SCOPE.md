---
module: Compras
purpose: "Cockpit de leitura de compras (/compras) e as regras de compra que o CRUD /purchases do core consome: custo no recebimento, recebimento parcial, MRP, cotação, alçada, inspeção. O cockpit complementa — não substitui — o CRUD, pra onde delega criar, editar e excluir."
migracao_ui: "concluido — 0 Blade servido por rota do módulo; resta 1 parcial (partials/metodo_custo_produto) que o módulo injeta no formulário Blade de produto do core"
contains:
  - "ComprasController + ComprasService — lista, KPIs e detalhe do cockpit /compras"
  - "DataController"
  - "InstallController"
  - "CustoDoInsumoService — custo do insumo numa data pelo método da regra da empresa (US-COM-024 · UC-FLX-38); só lê purchase_lines + transactions"
  - "RequisicaoEstoqueMinimoJob + comando compras:requisicao-estoque-minimo — US-COM-027 · UC-FLX-19 estoque abaixo de alert_quantity vira requisição de compra do núcleo (transactions type=purchase_requisition) por local, teto(mínimo − saldo), sem duplicar item em requisição aberta; não move estoque nem cria pedido; desligado por padrão em business.common_settings"
  - "AplicarCustoDoRecebimento — compra recebida grava o custo pela regra da empresa e trata o preço (so_custo | aplicar | propor), só quando a empresa gravou a regra (US-COM-026 · UC-FLX-17)"
  - "Database/Migrations/2026_10_20_120000_create_compras_propostas_preco_table — tabela compras_propostas_preco, proposta de preço pendente gerada no recebimento (business_id, variation_id, transaction_id)"
  - "InsumoMetodoCustoController — PUT /compras/insumos/{variation}/metodo-custo grava o método do insumo (medio | ultimo) da gaveta de /manufacturing/insumos; empresa da sessão, variação da empresa ou 404, purchase.update (US-COM-024 · UC-FLX-38)"
  - "MetodoCustoDoProduto + DataController::product_form_part/after_product_saved — campo Método de custo no formulário Blade de novo e de editar produto, aplicado a todas as variações; só roda com o módulo instalado (system.compras_version)"
  - "InsumoMetodoCusto — entidade da tabela-ponte compras_insumo_metodo_custo (business_id, variation_id) com o método próprio do insumo (medio | ultimo), lida quando a regra é por_insumo; variations do core não ganha coluna"
  - "PropostasPrecoController + PropostasDePreco — fila de preços propostos no detalhe da compra: lista, aprova (troca o preço de venda da variação) e recusa (US-COM-028 · UC-FLX-17); núcleo lê pela interface PropostasDePreco (app/Contracts/Compras)"
  - "CodigosDeFabrica — código do item no fornecedor por variação, lido de compras_produto_fornecedor; o núcleo lê pela interface CodigosDeFabrica (app/Contracts/Compras) no Consultar produto F3 da venda (UC-V454)"
  - "ComprasLiberado — middleware das rotas operacionais de /compras: pacote compras_module da empresa e, onde pedido, a permissão (compras.view)"
  - "NecessidadeDeCompra — MRP: necessidade por insumo e local somando as reservas das OS e das vendas e o estoque mínimo, com data para pedir pelo prazo do fornecedor; só lê estoque (US-COM-030)"
  - "CotacaoDeCompra — cotação entre fornecedores: convida, registra respostas, compara e fecha em pedido de compra; sem tela ainda (US-COM-031)"
  - "AlcadaDoPedido — alçada de valor do pedido de compra por empresa (comprador, gerente, diretoria); desligada por padrão em business.common_settings (US-COM-032)"
  - "InspecaoDoRecebimento — inspeção por linha da compra recebida; o reprovado sai do estoque pela devolução de compra do núcleo; desligada por padrão em business.common_settings; sem tela ainda (US-COM-034)"
  - "CustoMedioMovel + CompraRecebidaCustoMedioObserver + comando compras:custo-medio-semear — custo médio ponderado móvel por variação, recalculado a cada compra recebida e estornado quando ela é cancelada ou excluída; desligado pela flag compras.custo_medio_movel (US-PROD-024)"
  - "ReconciliacaoCustoMedio + comando compras:custo-medio-reconciliar — confere custo guardado, histórico e compras canceladas, por empresa e variação; só grava com --aplicar --business=N; não é agendado"
  - "TransactionSellLineCustoObserver — congela o custo previsto da linha de orçamento no dia (UC-FLX-33 · US-SELL-067)"
  - "CurvaAbcReposicao — curva ABC e sugestão de reposição pelo giro; só leitura (US-ESTOQUE-003)"
  - "AvisoDeFalhaDaAgenda — falha da agenda ou do job de Compras vira task bloqueada no mcp_tasks, pelo HitlEscalationService do Jana"
  - "Database/Migrations/2026_10_27_* — tabelas compras_produto_fornecedor (de-para do item da nota com a variação), compras_prazo_fornecedor, compras_cotacoes + compras_cotacao_itens/fornecedores/respostas, compras_aprovacoes_pedido, compras_custo_medio + compras_custo_medio_movimentos e compras_inspecoes"
  - "CotacoesController — tela da cotação entre fornecedores; só na empresa que ligou `cotacao_de_compra` (US-COM-036)"
  - "CotacaoPublicaController — página aberta, sem login, em que o fornecedor responde a cotação pela senha do endereço (US-COM-036)"
  - "CompraPelaNotaController + PreencherCompraPelaNota — a nota do fornecedor preenche a tela Nova compra; quem grava é o Salvar da tela; só na empresa que ligou `compra_pela_nota` (US-COM-003)"
  - "ConferenciaController — conferência da mercadoria que chegou, com contagem cega opcional; o que falta ou tem defeito sai como devolução ao fornecedor (US-COM-034)"
  - "EntradaXmlController — entrada pelo XML da nota, conferida linha por linha; só na empresa que ligou `entrada_xml`"
  - "AlcadaDaCompraController — limites da alçada do pedido e fila de quem aprova; só na empresa que ligou `alcada_na_compra`"
  - "PrecoDaCompraController — preço de venda sugerido pelo markup no detalhe da compra; só na empresa que ligou `markup_na_compra`"
  - "QualidadeController — conferência por amostra no recebimento e devolução do reprovado; só na empresa que ligou `qualidade_no_recebimento`"
not_contains:
  - "Estoque/inventário operacional → Modules/AssetManagement + core UltimatePOS stock"
  - "Vendas/saídas → core UltimatePOS Sells (NÃO é módulo: telas legacy em app/ + resources/views — ghost-rename-map excluded classe C)"
  - "Financeiro de Contas a Pagar → Modules/Financeiro"
  - "NF-e de entrada → Modules/NfeBrasil"
  - "Rastreio do rolo (em que OS cada fração do lote foi usada, US-COM-025) → Modules/Producao: as frações vêm de pcp_consumos, tabela de lá"
depends_on:
  - Jana
trust_required: L3
owner: wagner
permission_prefix: compras.*
charter_adr: 0079
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0180-sidebar-v3-5-grupos-ghosts-header
url_prefixes:
  - /compras/* (única superfície — cockpit `GET /` e `GET /{id}/detalhe` · `POST /propostas-preco/{id}/aprovar` e `/recusar` · `PUT /insumos/{variation}/metodo-custo`, todos sob throttle:60,1 e ComprasLiberado; install 1-clique em `/compras/install`. O CRUD vive em /purchases do núcleo, não aqui)
---

# Modules/Compras — SCOPE

Módulo novo (Wave 1-4.5 do scaffold, PRs #1310/#1315) que organiza fluxo de
compras (entrada de mercadoria) em Inertia/React. Sucessor incremental do core
UltimatePOS Purchase legacy.

## Estado atual — retrato de 2026-05-21 (ponteiro corrigido em 2026-09-04)

- **Wave 1-4.5 scaffold:** Page Inertia + GradeMatrixInput vestuário + Drawer
  5 tabs + Ações dropdown (PRs #1310/#1315/#1317/#1318)
- **Wave A Lanes (2026-05-21):** Exports + Filtros (#?), Importar XML DFE (#?),
  Pest deep (#?) — em paralelo
- ~~**Wave 3 (TODO):** rota `/compras/create`~~ — **CANCELADA pela convergência C1**
  (2026-05-25 · PR #1525). Medido em `origin/main` 2026-09-04: o `primary` do sidebar
  aponta `/purchases/create` e o único ghost é `lista → /compras` — **não há ghost
  `/compras/create`**, e `git grep "compras/create"` devolve **0 hits em código**
  (19 linhas em 5 arquivos, todas em doc). Oráculo — releia, não confie nesta linha:
  `modifyAdminMenu()` em [`DataController.php`](../../../Modules/Compras/Http/Controllers/DataController.php)
  · ADR proposta [`compras-purchase-convergencia-c1`](../../decisions/proposals/compras-purchase-convergencia-c1.md),
  §Consequências: a rota fica *"404 definitivamente"*.
  _Fato datado preservado:_ entre 2026-05-21 (PR #1353 · ADR 0180 Fase 4 Wave B) e
  2026-05-25 (PR #1525) o `/compras/create` existiu no menu — mas no **`primary`**
  (`:114` daquela revisão), **nunca** nos `ghosts`; a palavra "ghost" desta linha já
  estava imprecisa no dia em que foi escrita.

## Permissões

O catálogo do módulo (`user_permissions()` em `DataController`) declara `compras.view`,
`compras.import_xml`, `compras.alcada.gerente` e `compras.alcada.diretoria`. Criar, editar e
excluir compra seguem no `purchase.*` do core, no CRUD `/purchases`.

## Multi-tenant Tier 0

ADR 0093 — todas as queries filtram por `business_id` global scope via core
UltimatePOS `Transaction::auth_scope()`. Compras reusa `transactions` + `purchase_lines`;
desde 2026-10-20 tem tabelas próprias, a começar por `compras_insumo_metodo_custo` (US-COM-024) e
`compras_propostas_preco` (US-COM-026); a lista vive em `Database/Migrations/`, e cada tabela
própria tem `business_id`.
