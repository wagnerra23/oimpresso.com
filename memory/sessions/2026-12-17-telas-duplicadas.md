---
date: "2026-12-17"
topic: "Telas duplicadas (Blade × React e React × React): qual é a canônica, quem usa a outra e onde aposentar primeiro"
authors: ["C"]
related_adrs: ["0104-processo-mwart-canonico-unico-caminho", "0106-recalibracao-velocidade-fator-10x-ia-pair", "0277-rota-migracao-blade-ondas-completude"]
---

# Telas duplicadas: onde aposentar primeiro

## Contexto

Ordem do [W] em 17/12: *"não deixe telas duplicadas no sistema"*. Antes de migrar tela nova, aposentam-se as
duplicadas. Pela ADR 0277 §1, uma tela só está migrada quando a rota Blade morre ou vira 302; existir a tela
React não basta. Este documento lista cada duplicata, diz qual é a canônica, quem ainda usa a outra, o que
falta para o cutover (302 e apagar a versão velha) e o risco. No fim vem o top 5 de onde aposentar.

Só análise. Nenhuma chave, rota ou tela foi alterada. Base: `origin/main` 3a5afe865d. Dono da rota: o
[`ROADMAP-ONDAS-BLADE-ADVERSARIOS.md`](../requisitos/Mwart/ROADMAP-ONDAS-BLADE-ADVERSARIOS.md).

## Recibos

| O quê | Como | Resultado |
|---|---|---|
| Duplicatas Blade × React | `node scripts/governance/blade-migration-census.mjs --json`, tipo `hibrido` | **80** ações que servem Blade e React (core 50 · Repair 11 · Crm 7 · Woocommerce, Officeimpresso e Spreadsheet 3 cada · Superadmin 2 · Cms 1) |
| Mecanismo que escolhe a tela | Leitura do corpo de cada uma das 80 ações (e de um nível de método auxiliar) | 38 por chave do GrowthBook (`useV2*`) · 18 por `config('mwart.<chave>')` · 11 só por parâmetro de escape (`?classico`, `?legacy`, `?legado`) · 7 só pelo cabeçalho `X-Inertia` · 6 por regra própria |
| Empresas vivas | Produção, só leitura: empresas com documento em `transactions` nos últimos 90 dias. A tabela `users` não tem `last_login_at`, então login não entrou | **biz=1, 4 (ROTA LIVRE), 199 e 235** |
| Quem cai em cada tela | Produção: `FeatureFlagService::isOn` para as 31 chaves, por empresa viva, e `config('mwart')` inteiro | Coluna "React liga em" da tabela |
| Uso | `governance/route-hits.json` (30 dias até 14/12; conta cerca de 9 vezes menos que o banco, serve só para ordenar) | Coluna "acessos" |
| Tamanho | Linhas da view Blade principal de cada ação (sem os parciais) | Coluna "linhas Blade" |
| Gêmeas React × React | `git grep` do `Inertia::render` das duas telas, charters e a medição da sessão irmã de vendas (nota `telas-de-venda-medicao-2026-12-17.md`, mesma data) | Ver seção própria |

## As 80 duplicatas Blade × React, em 5 grupos

| Grupo | O que significa | Ações | Linhas Blade | Canônica | Quem ainda usa a outra | O que falta | Risco |
|---|---|---|---|---|---|---|---|
| **A** | React é o padrão para as 4 empresas vivas; a Blade só abre por `?classico`/`?legacy`/`?legado` ou chave ligada para todas | 29 | 5349 | React | Ninguém pelo caminho normal; só quem digita o parâmetro | F5: rota sem parâmetro, 302 do `?classico` para a tela React, apagar a Blade e o ramo do controller | **Baixo**; o cliente não percebe |
| **B** | React ligado só na biz=1 | 21 | 5350 | React (decidido no MWART) | **biz=4, 199 e 235 ainda veem a Blade** | Ligar a chave por empresa, aviso à ROTA LIVRE, 7 dias de canary, depois o F5 | **Médio a alto**: muda a tela do cliente piloto; produto e compras mexem em valor e estoque |
| **C** | React existe, mas está desligado para todas as empresas | 22 | 4523 | **Blade, de fato** | Todas veem a Blade; o React não serve a ninguém | Decisão [W] por tela: ligar o React (e cair no B) ou apagar o React | Baixo para apagar; o de ligar é o do B |
| **D** | React só quando a navegação é interna (cabeçalho `X-Inertia`); abrir a URL direto, numa aba nova ou dar F5 cai na Blade | 6 | 1949 | React | **Todas as empresas**, sempre que abrem o link direto | Inverter o ramo (React padrão, `?classico` temporário), depois o F5 | Médio: `sells/edit` mexe em valor |
| — | Não é tela duplicada | 2 | — | — | — | `contacts/ledger` só usa a Blade para gerar o PDF; `register-pay` não renderiza tela | — |

> O grupo D vem da leitura do código (`if (request()->header('X-Inertia'))` sem outro caminho para o React). Não foi reproduzido em produção abrindo a URL numa aba nova; é o primeiro passo antes de mexer.

### Tabela completa

`Grupo · módulo · rota · tela React · regra · React liga em (empresas vivas) · acessos 30d · linhas da view Blade`

| Grupo | Módulo | Rota | Tela React | Regra | React liga em | Acessos | Linhas Blade |
|---|---|---|---|---|---|---|---|
| — | core | `/contacts/ledger` | `Cliente/Ledger` | só o PDF usa a Blade | — | 0 | 430 |
| — | Superadmin | `/subscription/{package_id}/register-pay` | — | não renderiza tela | — | 0 | 0 |
| A | Cms | `site-details/index` | `Admin/SiteDetails/Index` | escape:legado | — | 0 | 117 |
| A | core | `/account/index` | `Configuracoes/Contas/Index` | flag:useV2ConfiguracoesContas | 1, 4, 199, 235 | 0 | 469 |
| A | core | `/business/settings` | `Configuracoes/Empresa/Index` | flag:useV2ConfiguracoesEmpresa | 1, 4, 199, 235 | 0 | 224 |
| A | core | `/import-opening-stock` | `Produto/Importacao/Index` | escape:classico | — | 0 | 107 |
| A | core | `/reports/expense-report` | `Relatorios/Despesas/Index` | escape:classico | — | 0 | 95 |
| A | core | `/reports/purchase-sell` | `Relatorios/CompraVenda/Index` | escape:classico | — | 0 | 169 |
| A | core | `/sells/drafts` | `Sells/Drafts` | escape:classico | — | 13 | 167 |
| A | core | `/sells/quotations` | `Sells/Quotations` | mwart:vendas_cotacoes | 1, 4, 199, 235 | 0 | 172 |
| A | core | `/sells/subscriptions` | `Sells/Subscriptions` | escape:classico | — | 0 | 55 |
| A | core | `contacts/show` | `Cliente/Show` | mwart:cliente_show | 1, 4, 199, 235 | 1 | 595 |
| A | core | `notification-templates/index` | `NotificationTemplate/Index` | flag:useV2NotificationTemplates | 1, 4, 199, 235 | 0 | 61 |
| A | core | `pos/create` | `Sells/Create` | flag:useV2SellsCreate | 1, 4, 199, 235 | 0 | 132 |
| A | core | `roles/index` | `Funcoes/Index` | flag:useV2SistemaFuncoes | 1, 4, 199, 235 | 0 | 100 |
| A | core | `selling-price-group/index` | `Produto/Cadastros/Index` | escape:classico | — | 0 | 158 |
| A | core | `sells/create` | `Sells/Create` | flag:useV2SellsCreate | 1, 4, 199, 235 | 19 | 999 |
| A | core | `sells/index` | `Sells/Index` | só `X-Inertia` | — | 52 | 77 |
| A | core | `taxonomies/index` | `Configuracoes/Taxonomias/Index` | flag:useV2Taxonomias | 1, 4, 199, 235 | 0 | 97 |
| A | core | `update-product-price` | `Produto/AtualizarPreco/Index` | escape:classico | — | 0 | 65 |
| A | core | `variation-templates/index` | `Produto/Cadastros/Index` | escape:classico | — | 0 | 55 |
| A | core | `warranties/index` | `Produto/Cadastros/Index` | escape:classico | — | 0 | 103 |
| A | Crm | `b2b-marketplace` | `Crm/Marketplace/Index` | flag:useV2CrmMarketplace | 1, 4, 199, 235 | 0 | 71 |
| A | Crm | `order-request` | `Crm/Pedidos/Index` | flag:useV2CrmPedidos | 1, 4, 199, 235 | 0 | 132 |
| A | Crm | `proposal-template/index` | `Crm/ModeloProposta/Index` | flag:useV2CrmModeloProposta | 1, 4, 199, 235 | 0 | 65 |
| A | Crm | `settings` | `Crm/Configuracoes/Index` | flag:useV2CrmConfiguracoes | 1, 4, 199, 235 | 0 | 41 |
| A | Officeimpresso | `licenca_log/index` | `Officeimpresso/Logs/Index` | flag:useV2OfficeimpressoLogs | 1, 4, 199, 235 | 0 | 295 |
| A | Officeimpresso | `licenca_log/timeline/{licenca_id}` | `Officeimpresso/Logs/Timeline` | flag:useV2OfficeimpressoLogs | 1, 4, 199, 235 | 0 | 88 |
| A | Spreadsheet | `sheets/create` | `Spreadsheet/Editor` | escape:legacy | — | 0 | 109 |
| A | Spreadsheet | `sheets/index` | `Spreadsheet/Index` | flag:useV2SpreadsheetIndex | 1, 4, 199, 235 | 0 | 418 |
| A | Spreadsheet | `sheets/show` | `Spreadsheet/Editor` | escape:legacy | — | 0 | 113 |
| B | core | `/import-sales` | `ImportSales/Index` | mwart:vendas_import_sales | 1 | 0 | 154 |
| B | core | `/import-sales/preview` | `ImportSales/Preview` | mwart:vendas_import_sales | 1 | 0 | 110 |
| B | core | `/kitchen` | `Restaurante/Cozinha/Index` | flag:useV2RestauranteCozinha | 1 | 0 | 76 |
| B | core | `/orders` | `Restaurante/Pedidos/Index` | flag:useV2RestaurantePedidos | 1 | 0 | 145 |
| B | core | `/purchase-return/index` | `PurchaseReturn/Index` | flag:useV2ComprasDevolucoes | 1 | 0 | 186 |
| B | core | `bookings/index` | `Restaurante/Reservas/Index` | flag:useV2RestauranteReservas | 1 | 0 | 415 |
| B | core | `modifiers/index` | `Restaurante/Modificadores/Index` | flag:useV2RestauranteModificadores | 1 | 0 | 202 |
| B | core | `pos/index` | `Sells/Pos/Index` | mwart:vendas_pos_index | 1 | 0 | 67 |
| B | core | `products/create` | `Produto/Create` | flag:useV2ProdutoCadastro | 1 | 15 | 396 |
| B | core | `products/edit` | `Produto/Edit` | flag:useV2ProdutoCadastro | 1 | 0 | 399 |
| B | core | `products/index` | `Produto/Index` | flag:useV2ProdutoCadastro | 1 | 87 | 875 |
| B | core | `purchase-order/index` | `PurchaseOrder/Index` | flag:useV2ComprasPedidos | 1 | 0 | 245 |
| B | core | `purchase-requisition/index` | `PurchaseRequisition/Index` | flag:useV2ComprasRequisicoes | 1 | 0 | 240 |
| B | core | `sales-order/index` | `SalesOrder/Index` | mwart:vendas_sales_order_index | 1 | 0 | 153 |
| B | core | `shipments` | `Sells/Shipments/Index` | mwart:vendas_shipments_index | 1 | 0 | 231 |
| B | core | `tables/index` | `Restaurante/Mesas/Index` | flag:useV2RestauranteMesas | 1 | 0 | 219 |
| B | core | `tax-rates/index` | `Configuracoes/Impostos/Index` | flag:useV2ConfiguracoesImpostos | 1 | 0 | 138 |
| B | Crm | `all-contacts-login` | `Crm/Logins/Index` | flag:useV2CrmLogins | 1 | 0 | 53 |
| B | Repair | `/repair/index` | `Repair/Index` | mwart:repair_index | 1 | 0 | 442 |
| B | Repair | `dashboard/index` | `Repair/Dashboard/Index` | mwart:repair_dashboard_index | 1 | 0 | 111 |
| B | Repair | `job-sheet/index` | `Repair/JobSheet/Index` | mwart:repair_job_sheet_index | 1 | 0 | 493 |
| C | core | `/reports/customer-group` | `Relatorios/GruposClientes/Index` | React só com `?tela=nova` | — | 0 | 110 |
| C | core | `/reports/sales-representative-report` | `Report/SalesRepresentative/Index` | React só com `?tela=nova` | — | 0 | 152 |
| C | core | `/reports/trending-products` | `Relatorios/Tendencia/Index` | React só com `?tela=nova` | — | 0 | 98 |
| C | core | `expense-categories/index` | `Financeiro/CategoriasDespesa/Index` | flag:useV2FinanceiroDespesas | nenhuma | 0 | 53 |
| C | core | `expenses/index` | `Financeiro/Despesas/Index` | flag:useV2FinanceiroDespesas | nenhuma | 0 | 139 |
| C | core | `invoice-schemes/index` | `Configuracoes/EsquemasFatura/Index` | flag:useV2ConfiguracoesEsquemasFatura | nenhuma | 0 | 125 |
| C | core | `types-of-service/index` | `Configuracoes/TiposServico/Index` | flag:useV2ConfiguracoesTiposServico | nenhuma | 0 | 54 |
| C | Crm | `contact-dashboard/index` | `Crm/Portal/Painel/Index` | flag:useV2CrmPortalPainel | nenhuma | 0 | 142 |
| C | Crm | `contact-profile` | `Crm/Portal/Perfil/Index` | flag:useV2CrmPortalPerfil | nenhuma | 0 | 149 |
| C | Officeimpresso | `client/index` | `Officeimpresso/Clientes/Index` | flag:useV2OfficeimpressoClientes | nenhuma | 1 | 167 |
| C | Repair | `/repair-settings/index` | `Repair/Settings/Index` | mwart:repair_settings_index | nenhuma | 0 | 340 |
| C | Repair | `/repair/show` | `Repair/Show` | mwart:repair_show | nenhuma | 0 | 342 |
| C | Repair | `device-models/create` | `Repair/DeviceModels/Create` | mwart:repair_device_models_create | nenhuma | 0 | 54 |
| C | Repair | `device-models/edit` | `Repair/DeviceModels/Edit` | mwart:repair_device_models_edit | nenhuma | 0 | 54 |
| C | Repair | `job-sheet/add-parts/{id}` | `Repair/JobSheet/AddParts` | mwart:repair_job_sheet_add_parts | nenhuma | 0 | 206 |
| C | Repair | `job-sheet/create` | `Repair/JobSheet/Create` | mwart:repair_job_sheet_create | nenhuma | 0 | 607 |
| C | Repair | `job-sheet/edit` | `Repair/JobSheet/Edit` | mwart:repair_job_sheet_edit | nenhuma | 0 | 522 |
| C | Repair | `job-sheet/show` | `Repair/JobSheet/Show` | mwart:repair_job_sheet_show | nenhuma | 0 | 539 |
| C | Superadmin | `/subscription/{package_id}/pay` | `superadmin/Pagar/Index` | flag:useV2SuperadminPagar | nenhuma | 0 | 94 |
| C | Woocommerce | `/` | `Woocommerce/Painel/Index` | flag:useV2WoocommercePainel | nenhuma | 165 | 378 |
| C | Woocommerce | `/api-settings` | `Woocommerce/Configuracao/Index` | flag:useV2WoocommercePainel | nenhuma | 0 | 77 |
| C | Woocommerce | `/view-sync-log` | `Woocommerce/Log/Index` | flag:useV2WoocommercePainel | nenhuma | 0 | 121 |
| D | core | `/products/add-selling-prices/{id}` | `Produto/SellingPrices` | só `X-Inertia` | — | 0 | 105 |
| D | core | `/products/bulk-edit` | `Produto/BulkEdit` | só `X-Inertia` | — | 0 | 193 |
| D | core | `/products/stock-history/{id}` | `Produto/StockHistory` | só `X-Inertia` | — | 2 | 277 |
| D | core | `/sells/{id}` | `Sells/Show` | só `X-Inertia` | — | 2 | 437 |
| D | core | `products/show` | `Produto/Show` | só `X-Inertia` | — | 8 | 37 |
| D | core | `sells/edit` | `Sells/Edit` | só `X-Inertia` | — | 19 | 900 |
Leitura de duas linhas que enganam:

- **`/` do Woocommerce com 165 acessos** é a raiz do site (`Site/Home`), que o censo associa a três ações. O painel do Woocommerce não teve uso medido.
- **`sells/index`** está no grupo A: a lista é sempre React. A única Blade que sobra é o modal de vendas suspensas, que o PDV antigo pede.

## Gêmeas React × React

| Gêmeas | Canônica | Quem usa a outra | O que falta | Risco |
|---|---|---|---|---|
| `Sells/Create.tsx` (`/sells/create`, `/pos/create`) × `Sells/CreateV3.tsx` (`/sells/create-v3`, `/sells/{id}/edit-v3`) × Blades `sale_pos/create`, `sale_pos/create_old`, `sell/create` | **Decidida pelo [W] em 2026-10-30:** a V3 substitui `Create` e `Edit`, e o PDV rápido segue tela própria (SPEC Sells e `CreateV3.casos.md`) | Pela nota da sessão irmã: `useV2SellsCreate` vale para todas e `useV3SellsGravar` está ligada em 101 das 102 empresas ativas, então o menu mostra as duas. Em 30 dias a biz=4 fez 259 vendas pela V2 e 0 pela V3. As três Blades só abrem por escape | A lista de paridade da V3 (ST, TEF, sinal, bonificação, duplicar, travas da edição, reparo, restaurante) segue no backlog; depois o F5 com aviso e canary | Alto: é a tela de maior volume do cliente piloto |
| `kb/Index.tsx` (`/kb`) × `kb/Index.v2.tsx` (`/kb/v2` e o atalho `/sops`) | **Indefinida.** As duas estão vivas; o comentário em `Modules/KB/Http/routes.php` diz que o [W] decide depois se promove a V2 | Uso interno; nenhum acesso às duas no ledger de 30 dias | Decisão [W]: qual fica. A outra vira 302 e sai | Baixo |

As vendas estão **em voo**: a sessão irmã "ROTA LIVRE: a Larissa vê a venda nova ou a antiga?" mede exatamente isso. Ficam fora do top 5 para não haver duas sessões no mesmo arquivo.

## Top 5: onde aposentar primeiro

Critério: duplicata que **cliente vivo vê** × **risco** baixo × **esforço** pequeno (ADR 0106: fator 10 com IA-pair e margem 2; canary de 7 dias e smoke no relógio real).

| # | Onde | Ações | Linhas Blade que saem | Esforço | Por que nesta posição |
|---|---|---|---|---|---|
| 1 | **Grupo A sem as telas de nova venda**: 26 ações onde o React já é o padrão para as 4 empresas vivas (Configurações da empresa, contas, funções, taxonomias, modelos de notificação, cadastros de produto auxiliares, cotações, rascunhos, assinaturas, importação de estoque, atualizar preço, 2 relatórios, CRM, Officeimpresso, Spreadsheet, site do CMS) | 26 | 4141 | **P**: mecânico, cerca de 1 a 2 dias no total, em PRs por módulo | Maior volume que sai sem o cliente ver nada. Só remove o caminho de escape e a Blade |
| 2 | **Grupo D**: `sells/edit`, `sells/{id}`, `products/show`, `products/stock-history/{id}`, `products/add-selling-prices/{id}`, `products/bulk-edit` | 6 | 1949 | **P** no código (inverter 6 `if`), mais o smoke | Todas as empresas caem na Blade ao abrir um link direto. `sells/edit` (899 linhas) é a tela de editar venda da ROTA LIVRE: pede dupla prova pela regra mestre e combinar com a sessão de vendas |
| 3 | **Cadastro de produto** (`products/index`, `create`, `edit`), grupo B | 3 | 1670 | **P** no código, mais canary de 7 dias | A ROTA LIVRE criou 62 produtos com variação e alterou 66 em 30 dias, tudo na Blade; o React está ligado só na biz=1. Ligar na biz=4 é decisão [W] e passa pela dupla prova num produto com variação da biz=1 |
| 4 | **Grupo C, apagar o React que ninguém usa**: 22 telas com o React desligado para todas (Repair: 8 ações de ordem de serviço e configuração · Woocommerce 3 · despesas e categorias · CRM portal 2 · esquemas de fatura · tipos de serviço · Superadmin pagar · Officeimpresso clientes · 3 relatórios só com `?tela=nova`) | 22 | 0 Blade; tira o React parado | **P** por tela, após a decisão | A duplicata aqui é o React, não a Blade. Cada uma pede decisão [W]: ligar ou apagar |
| 5 | **Grupo B restante, por empresa**: compras (requisição, pedidos, devolução), vendas (importação, entregas, lista do PDV, pedido de venda), impostos, logins do CRM, Repair (lista, painel, ordens) | 13 | 2623 | **M**: ligar e observar por empresa | Só a biz=1 vê o React. O uso medido nas outras é baixo (biz=4: 21 compras e nenhuma devolução em 30 dias), então o risco do cutover é baixo, mas é decisão por empresa |

Fora do top 5, **Restaurante** (cozinha, pedidos, mesas, modificadores e reservas: 5 ações do grupo B, ligadas só na biz=1). O roadmap §4 manda erradicar e não migrar, e mesmo assim as telas React foram feitas. Apagar as duas versões é decisão [W].

## Grupo C: proposta "ligar" ou "apagar" (para o [W] aprovar de uma vez)

O [W] decidiu as duplicatas em 17/12 e pediu a lista do grupo C separada. Regra usada: **o alvo da ADR 0277 é o React**, então liga quando a tela React tem contrato (casos + teste) e a função existe no produto; apaga o React só quando a função não tem uso nenhum e o React é raso. Ligar onde ninguém usa não tem risco de cliente e libera apagar a Blade depois (o caminho do grupo A).

Uso medido em produção, só leitura, 17/12 (contagens por empresa, sem nomes):

| Tela | React (linhas · UCs · testes) | Uso real | Proposta | Motivo |
|---|---|---|---|---|
| Esquemas de fatura (`invoice-schemes`) | 290 · 4 · 1 | Toda empresa tem um; **biz=4 alterou um hoje, 17/12** | **Ligar** | Cliente piloto usa; React pronto |
| Woocommerce: painel, configuração, log (3) | 145+327+154 · 17 · 3 | Integração configurada em biz 1, 41 e 43; a sincronização roda todo dia (última hoje) | **Ligar** | Módulo com uso automático vivo; React pronto |
| Despesas e categorias de despesa (2) | 285+196 · 15 · 2 | Nenhuma despesa lançada em 365 dias; só biz=1 tem categoria | **Ligar** | Função do núcleo no menu; risco zero sem uso |
| Tipos de serviço | 277 · 4 · 1 | Cadastrado só em biz 1 e 5 | **Ligar** | Risco zero |
| Relatórios: tendência, grupos de clientes, vendedor (3) | 391 · 15 · 6 | 0 acessos em 30 dias | **Ligar** | A família Relatórios já é React; hoje o React só abre com `?tela=nova` |
| Officeimpresso: clientes | 144 · 7 · 2 | Tela interna; os logs do mesmo módulo já são React para todos | **Ligar** | Consistência com o próprio módulo |
| Superadmin: pagar assinatura | 126 · 5 · 3 | 71 assinaturas em 365 dias, todas `offline` | **Ligar** | É o fluxo de pagamento da assinatura; React pronto e testado |
| Repair (8): ordem de serviço criar, ver, editar e peças · reparo ver · configurações · modelo de aparelho criar e editar | 3142 · 54 · 15 | **`repair_job_sheets` vazia em produção**; última venda de reparo em 2023 (biz=1) | **Ligar** | Ninguém usa, então ligar não afeta cliente; o React é grande e testado. **Correção da premissa:** a OficinaAuto do Martinho (biz=164) **não usa as telas do Repair**: tem `service_orders` próprio (91 ordens, a última em 13/05/2026). A única ligação é o JSON `business.repair_settings`, que o seeder da OficinaAuto grava; por isso a tela de configurações do Repair pede smoke em biz=1 antes |
| CRM: portal do contato, perfil e painel (2) | 147+106 · 8 · 2 | **Nenhum contato com login** em nenhuma empresa | **Apagar o React** | Função nunca usada e React raso; a Blade fica até o [W] decidir o destino do portal |

Resumo: **ligar 20, apagar 2.** Ligar = chave GrowthBook para todas as empresas (ou `mwart.<chave>.enabled` sem lista, no Repair), e as 20 passam para o caminho do grupo A.

## Ranking anterior: migração nova, fica para depois

A primeira versão deste documento ranqueou telas Blade **sem** par React para migrar. Pela ordem do [W], esse
trabalho vem depois das duplicatas. Resumo para não se perder:

| # | Tela só Blade | Sinal de uso |
|---|---|---|
| 1 | Estoque inicial (`/opening-stock/add`) | biz=4 fez 7 lançamentos em 30 dias |
| 2 | Contas bancárias: editar, transferir, depositar, encerrar, livro da conta, fluxo de caixa, balancete | biz=4 fez 9 movimentos; a lista já é React (grupo A) e cada ação volta à Blade |
| 3 | Relatórios legados restantes (10 ações) | 0 acessos em 30 dias |

O cadastro de produto e a devolução de compra, que estavam nesse ranking, eram duplicatas e subiram para o top 5 acima.

Também segue valendo: das 291 ações só-Blade do censo, **275 não tiveram nenhum acesso em 30 dias**. A ADR 0277 pode ganhar mais apagando do que migrando, mas isso pede decisão [W] por tela.

## Para o [W] decidir

1. Começa pelo **#1** (grupo A, 26 ações, sem efeito para o cliente)? É a minha recomendação.
2. Grupo C: para cada uma das 22 telas, ligar o React ou apagar? Quer que eu traga a lista dividida em "ligar" e "apagar" com o motivo de cada uma?
3. `kb/Index` × `kb/Index.v2`: qual fica?

Nada foi alterado em produção. As consultas foram só leitura e agregadas por empresa, sem nomes nem dados pessoais.
