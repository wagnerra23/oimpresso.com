---
id: requisitos-produto-sdd-tela-cadastro-produto-v1-0
slug: produto-sdd
title: "SDD — Tela de Cadastro de Produto (domínio Produto / registro-mãe do ERP)"
type: sdd
module: Produto
status: ativo
owner: wagner
version: 1.0.17
last_updated: 2026-10-27
related_docs:
  - SPEC.md
  - BRIEFING.md
  - CAPTERRA-FICHA.md
  - CAPTERRA-INVENTARIO.md
  - produtos-gap.md
  - UI-CATALOG.md
  - _telas/RUNBOOK-produto-create.md
  - _telas/RUNBOOK-produto-selling-prices.md
  - _telas/RUNBOOK-produto-stock-history.md
  - _telas/RUNBOOK-produto-bulk-edit.md
  - _telas/estoque-inicial.casos.md
  - _telas/bom-combo.casos.md
  - _telas/quick-add.casos.md
  - _telas/ajuste-estoque-relatorio.casos.md
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0101-tests-business-id-1-nunca-cliente
  - 0104-processo-mwart-canonico-unico-caminho
  - 0106-recalibracao-velocidade-fator-10x-ia-pair
  - 0107-emendation-0104-visual-comparison-gate-f3
  - 0110-cockpit-pattern-v2-canon-list-detail
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0149-mwart-screen-pattern-reuse-cowork
  - 0190-primary-button-roxo-universal-295
  - produto/adr/arq/0001-selling-price-multiplier
---

# SDD — Software Design Document · Tela de Cadastro de Produto (domínio Produto)

> **Escopo deste documento:** consolidar, num único design document, a arquitetura, governança, design system e casos de uso da família de telas de **cadastro de produto** (`/products/*` e `/products/unificado`). Produto é o **registro-mãe do ERP** — o insumo de preço/custo/estoque que **Vendas, Compras, Fiscal e Produção** consomem. Este SDD **não substitui** o [SPEC.md](SPEC.md) (user stories `US-PROD-NNN`) nem os charters por página — ele é o mapa de cima que amarra tudo.
>
> **Fontes canônicas:** charters em `resources/js/Pages/Produto/*.charter.md`, RUNBOOKs em `_telas/RUNBOOK-produto-*.md`, [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) (nota de capacidade 61/100), [produtos-gap.md](produtos-gap.md) (mockup Cowork), ADRs em `memory/decisions/`, design system em `memory/requisitos/_DesignSystem/` + handoff DS v6.
>
> **Documento-modelo:** [SDD-TEMPLATE.md](../_DesignSystem/SDD-TEMPLATE.md) — formato canônico **extraído deste SDD** (este é o exemplar de origem). _(Até 2026-07-26 esta linha apontava para `../Sells/SDD-tela-vendas-FINAL-v1.2.md`, que **nunca existiu** no repo — link podre corrigido, não apagado.)_

> ### 🔖 Changelog v1.0.8 (2026-10-20) — §6.1: três casos de uso que o benchmark de concorrentes expôs
> Pesquisa de concorrentes feita para a tela de cadastro (Bling, Tiny/Olist, Conta Azul, Omie, Shopify),
> cruzada com o §6 inteiro. O §6 já cobria o que eles fazem em variação, preço, estoque, kit, importação
> e etiqueta. Faltavam três eixos que **todos** os concorrentes BR tratam no cadastro e que o SDD não
> tinha: **dados fiscais para emitir nota** (`CU-PROD-16`), **peso e dimensões** (`CU-PROD-17`) e
> **aviso do que falta para emitir nota** (`CU-PROD-18`). `CU-PROD-13` segue reservado (não usado).
> Correção de premissa feita antes de escrever: o NCM **não é ausente no sistema** — ele é editado na
> tela de Tributação do módulo fiscal, que já tem sugestão fiscal da Jana. O que falta é o **cadastro**
> capturar ou apontar isso.
> **Mesmo dia, segunda rodada:** [M] decidiu que **o NCM entra no cadastro** (ratificação [W] no merge).
> A pesquisa foi refeita com ERPs de **comunicação visual** (Calcgraf, Mubisys, Zênite, GestãoClick,
> Nortgraf, Everflow, shopVOX), porque a gráfica que imprime sob encomenda emite nota de **serviço**:
> o NCM não pode ser exigido de todo produto. Entram `CU-PROD-19` (natureza mercadoria × serviço e
> campos da nota de serviço) e `CV-06`…`CV-11` (§6.2). **Nenhum CU, fluxo ou risco existente alterado.** [M+C]
>
> ### 🔖 Changelog v1.0.7 (2026-07-27) — §5.4.1: as 5 ações em massa do Blade × 1 (quebrada) no React
> Achado da Camada 1 disparado por [W] (*"existe o bulk do produto na consulta/lista, no blade existe isso"*).
> Medido: a lista Blade tem **5** ações em massa (excluir · editar · +localização · −localização · desativar),
> o React tem **1** e ela posta em `/products/mass-update`, **rota inexistente** (a real é `/products/bulk-update`).
> Separa dois assuntos: a **flag** `enable_product_bulk_edit=false` é do **upstream** ("will be depreciated"),
> logo ligar é decisão de produto [W] — e as **4 ausentes** são **bloqueador de migração** independente dela
> (promover as telas a `live` sem portá-las tira função que a persona tem hoje).
> Declara o não-medido: se o payload do `BulkEdit.tsx` bate com o `bulkUpdate` — não afirmar "1 caractere".
> **Só §5.4.1 novo — zero CU, fluxo, risco ou roadmap alterado.**
>
> ### 🔖 Changelog v1.0.6 (2026-07-27) — badge de proveniência nas 12 seções
> O [SDD-TEMPLATE.md](../_DesignSystem/SDD-TEMPLATE.md) foi **extraído deste exemplar** em 2026-07-26
> e, ao formalizar, exigiu *"badge obrigatório por seção"* (`⚙️ derivado` = re-rodável do fonte ·
> `🖐 curado` = foto datada que envelhece) — regra que o próprio exemplar de origem **não tinha**
> (`grep -cE "⚙️|🖐"` → **0**). As 12 seções passam a declarar a sua proveniência, com a fonte que a
> tabela do template atribui a cada uma: **🖐 curado** em §0/§2/§9/§10 · **⚙️ derivado** em
> §1/§3/§4/§5/§7/§8/§11 · **⚙️+🖐 misto** em §6 (o enunciado do CU é derivado das 3 fontes; o
> **estado** ✅/🟡/🔴/⬜ é curado e sai do veredito da lane).
> **Só forma — zero conteúdo técnico alterado:** nenhum CU, fluxo, risco ou item de roadmap mudou.
> O *formato de renderização* do badge (blockquote sob o cabeçalho) é escolha deste PR — o template
> define a tabela e a obrigatoriedade, não a marcação; não havia precedente no repo (`grep` = 0).
>
> ### 🔖 Changelog v1.0.5 (2026-07-27) — os 4 fluxos SEM tela React entram no SDD (§5.3 F9–F12)
> Run do agent [`sdd-from-source`](../../decisions/0351-sdd-from-source.md) sobre as **4 lacunas
> restantes** do painel [`_STATUS-GENERATED.md`](_STATUS-GENERATED.md), por decisão [W] 2026-07-26:
> *"1 e 2 são requeridos sim. tem que ter tudo do blade"*. As 7 telas do módulo já tinham trio; o
> que faltava eram os fluxos que **não têm `.tsx` nenhum** — e por isso ficavam fora do alcance do
> `casos-coverage-guard` (que varre só `Pages/**`).
> **Novos §5.3 F9–F12:** estoque inicial (`OpeningStockController`) · BOM/kit (`ProductBomController`
> + `BomResolver`) · quick-add (`saveQuickProduct`, chamado de **10 Blades** de venda/compra e de
> **0** telas React) · ajuste "Fix" do relatório (`adjustProductStock`).
> **`CU-PROD-04` e `CU-PROD-08` de ✅ → 🟡 parcial**; `CU-PROD-05` item 4 de ⬜ → 🔴 medido.
> **Dois achados de bookkeeping:** (a) `tests/Feature/Domain/Inventory/{BomResolverTest,
> ReservarEstoqueBomTest}.php` **não rodam em lugar nenhum** — auto-pulam fora do sqlite e não
> constam de `.github/ci-sqlite-pest.list` nem de lane alguma (as 3 portas medidas na nota do F10);
> (b) os **dois writers de estoque inicial parseiam a validade de formas diferentes** (`uf_date` ×
> `Carbon::createFromFormat('d-m-Y')`).
> **Quarta instância da família `UC-PTAB-04`** (id cru do request gravado sem checar tenant):
> agora em `component_variation_id` (BOM) e em `category_id`/`brand_id`/`unit_id`/`tax` (quick-add).
> Contratos executáveis em [`_telas/*.casos.md`](_telas/) (UC-PINIC/PBOM/PQCK/PFIX — 14 UC, 0 órfão),
> com 3 Pest failing-first + 1 citação no `EstoqueFixMismatchNumUfTest`, todos na lane
> `Estoque · MySQL` (**advisory**). **Nenhum item marcado ✅** — não rodei teste (CT 100, ADR 0062).
>
> ### 🔖 Changelog v1.0.4 (2026-07-26) — a edição em massa entra no SDD (§5.3 F5.1 + §6.1 CU-PROD-06)
> ### 🔖 Changelog v1.0.5 (2026-07-27) — os 3 achados Tier 0 do #4823 fechados
> Os três achados que o #4823 deixou explicitamente para [W] foram provados por **dois caminhos
> independentes** (estático + lane `Estoque · Pest (MySQL)` real) e corrigidos com decisão [W]:
> **(1)** `default_sell_price_inc_tax` → `sell_price_inc_tax` nos 4 sites (`UC-PBULK-01`);
> **(2)** guard de tenant no `bulkUpdate`, espelhando o `saveSellingPrices` de
> [#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300) — `UC-PBULK-03` provou que a
> variação gravava linha na tabela de preço de **outro business** (`price_group_id=2`), com a
> pré-condição anti-vácuo satisfeita (o laço rodou; não foi verde-por-não-execução);
> **(3)** rota fantasma `/products/mass-update` — **decisão [W]: repontar** pro writer real
> `/products/bulk-update` (sem alias). Charter/RUNBOOK/casos corrigidos aqui; **a linha do `.tsx`
> viaja junto com o `UC-PBULK-05`** — sozinha o ganho é zero (o writer estoura em `dpp_inc_tax` e
> reverte o lote) e custa um contrato visreg pra tela `POST`-only. Cálculo completo em
> [`BulkEdit.casos.md`](../../../resources/js/Pages/Produto/BulkEdit.casos.md); tentativa em
> [#4845](https://github.com/wagnerra23/oimpresso.com/pull/4845) (fechado). **Premissas corrigidas no mesmo PR** (regra de precedência): o item 5 do
> `CU-PROD-14` e o `UC-PSHOW-05` do `Show.casos.md` descreviam o campo inexistente como *"venda com
> imposto"*. A feature-flag `enable_product_bulk_edit` segue **`false`** — nada foi religado.
>
> ### 🔖 Changelog v1.0.4 (2026-07-26) — BulkEdit entra no SDD
> Run do agent [`sdd-from-source`](../../decisions/0351-sdd-from-source.md) sobre `Produto/BulkEdit`
> — a **última** tela do módulo sem `casos.md`. Novo **§5.3 F5.1** (o fluxo real `bulkEdit`→`bulkUpdate`,
> com as 3 medições que mudam a leitura: feature-flag `enable_product_bulk_edit = false` · rota de
> submit `/products/mass-update` **inexistente** · reader manda 2 campos e writer lê 5 sem `??`) e
> **`CU-PROD-06` de ✅ → 🟡 parcial** (item 2 🔴, item 4 🟡 com o eixo *tabela de preço* aberto).
> **Correção de premissa herdada:** o campo `default_sell_price_inc_tax`, que a v1.0.3 e o
> `CU-PROD-14` descreviam como *"venda com imposto"*, **não é coluna de `variations`** — 4 telas
> React entregam preço de venda `0`. Contrato executável em
> [`BulkEdit.casos.md`](../../../resources/js/Pages/Produto/BulkEdit.casos.md) (UC-PBULK-01..06) com
> `ProdutoBulkEditContratoTest` failing-first na lane `Estoque · MySQL` (**advisory**).
> **Nenhum item marcado ✅** — não rodei teste (CT 100, ADR 0062); o veredito é da lane.
>
> ### 🔖 Changelog v1.0.3 (2026-07-26) — a ficha entra no SDD (§5.3 F7 + §6.1 CU-PROD-14)
> Run do agent [`sdd-from-source`](../../decisions/0351-sdd-from-source.md) sobre `Produto/Show`,
> triangulando React + Blade + Delphi. Novos: **§5.3 F7** (fluxo real da ficha + as 6 entradas
> contadas + a existência da **segunda ficha**, `/products/view/{id}`, que é a que roda em prod) e
> **§6.1 `CU-PROD-14`** (consultar a ficha). `CU-PROD-13` fica **reservado** pro "Editar produto"
> proposto no B1-controle. O CU nasce 🟡: 3 itens 🔴 provados por leitura + varredura contada
> (custo sem gate de permissão · `location_name`/`current_stock` fora do payload · eixo da variação
> carregado e descartado) e 1 🔶 de decisão [W] (base de imposto). Contrato executável em
> [`Show.casos.md`](../../../resources/js/Pages/Produto/Show.casos.md) (UC-PSHOW-01..07) com
> `ProdutoShowContratoTest` failing-first na lane `Estoque · MySQL`. **Nenhum item marcado ✅** —
> não rodei teste (CT 100, ADR 0062); o veredito é da lane.
>
> ### 🔖 Changelog v1.0.2 (2026-07-17) — corrige a premissa falsa do multiplicador
> A v1.0.0/v1.0.1 herdaram da ADR ARQ-0001 a leitura *"multiplicador oco / preço por tabela é 1:1 / não funciona"*. **É falsa** (Errata ARQ-0001, confirmada por 2 adversários + golden DB-backed): o preço por (variação × tabela) **funciona** (`fixed`+`percentage`, chega na venda em `ProductUtil.php:1064`/`SellPosController.php:1790`); o `mult=1.00` é prop cosmético do protótipo `/unificado`. Corrigidos: §0.2 (buraco "multiplicador oco"), §5.2 (modelo de dados), §5.3 F2. O gap G-02 vira **"falta a regra de tabela inteira"** (default por grupo), não "criar multiplicador". Re-enquadrar a nota C02/61 da FICHA e a US-PROD-022 = decisão [W].
>
> ### 🔖 Changelog v1.0.1 (2026-07-15) — correção de claim, não de escopo
> **`CU-PROD-10` deixa de ser `✅ (reusa guard)` e vira 🟡 parcial.** O ✅ da v1.0.0 nunca foi medido —
> era leitura de código. Quando o `UC-PTAB-04` rodou pela 1ª vez em CI ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300)),
> **reprovou**: o guard reusado cobre `App\Product`, e a tabela de preço não é `Product` — o
> `price_group_id` entrava cru do request e gravava linha cross-tenant. Corrigido no mesmo PR
> (failing-first), mas **por validação explícita**, não por global scope. E o item 2 ("cross-tenant → 404")
> segue **falso no POST** (302 — exceção engolida por `catch` genérico); decisão [W] pendente.
> Itens 3-4 rebaixados a ⬜ não-verificado: nenhum teste os cita.
> **Nada no código piorou** — o que mudou foi o documento parar de afirmar o que não media.
> Lição de método registrada em [`proibicoes.md`](../../proibicoes.md) §5, entrada 2026-07-15.
>
> ### 🔖 Changelog v1.0.0 (2026-07-10)
> Primeiro SDD do domínio Produto, criado logo após o SPEC (G-04 da onda Produto). Consolida:
> - **§1–§5** — visão, personas, governança, design system e arquitetura do cadastro core.
> - **§6** — casos de uso `CU-PROD` (paridade/core) + `CV` (comunicação visual) + `OF` (oficina), cada um com lista de teste.
> - **§10** — roadmap de evolução por trilha (construção · comunicação visual · oficina · balcão/varejo).
> **Diferença central vs o SDD de Vendas:** aqui o eixo de risco não é fiscal, é **cálculo de valor/estoque (Tier 0 REGRA MESTRE)** — preço, custo, margem, multiplicador de tabela e `num_uf` (§3.1). E o produto atende **duas verticais com naturezas de catálogo diferentes** (§1.0).

---

## 0. Base empírica: benchmark de capacidade + as duas verticais

> 🖐 **curado** — foto datada, deriva de [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) + medição carimbada. Envelhece sozinho: confira a data antes de confiar no número.

Esta seção registra **de onde vem** o material que fundamenta os casos de uso e o roadmap — sem histórico de suporte próprio ainda (o `casos.md` é a US-PROD-020), a base empírica é o benchmark de capacidade e o mockup Cowork das duas verticais.

### 0.1 Três fontes de verdade cruzadas

| Fonte | O que traz | Onde |
|---|---|---|
| **Código real** | O que o cadastro **já faz** hoje (CRUD, variação, preço por tabela, estoque, BOM, import) | `app/Http/Controllers/ProductController.php` (~2.729 LOC), `ProdutoUnificadoController.php`, `Inventory/ProductBomController.php`, `Pages/Produto/` (8 Pages) |
| **Benchmark Capterra** | Nota de capacidade **61/100** vs líderes BR/global + os 6 gaps priorizados (G-01..G-06) | [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) · [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) |
| **Mockup Cowork "Picker Mecânica"** | O que a UI viva **ainda não tem** (drawer rico, lista densa, tabela de preços por nível, fornecedores, BOM, aplicação por veículo) | [produtos-gap.md](produtos-gap.md) · `_cowork-handoff-staging/oimpresso-erp-conunica-o-visual/project/produtos-page.jsx` |

### 0.2 O que o benchmark expôs (leitura adversarial da FICHA §8)

A `module-grade 71` (UX/DS das 8 telas) **esconde** três buracos de valor/estoque que só o benchmark de capacidade contra Tiny/Linx/Shopify revelou:

| Buraco | Sintoma | CU/Gap |
|---|---|---|
| **Kardex é fachada** | `StockHistory.tsx` não recebe `movements` no render Inertia (prop `undefined`); timeline real só no Blade legacy (grade 47) | CU-PROD-11 · G-01 |
| **~~Multiplicador de preço oco~~ Regra de tabela inteira ausente** | ⚠️ **corrigido 2026-07-17** (Errata [ADR ARQ-0001](adr/arq/0001-selling-price-multiplier.md)): preço por (variação × tabela) **funciona** (`fixed` + `percentage`, chega na venda em `ProductUtil.php:1064`/`SellPosController.php:1790`). O `mult=1.00` é prop **cosmético** do protótipo `/unificado`, não multiplicador neutralizado — a coluna `mult` nem existe. Gap real: falta a **regra de tabela inteira** ("Atacado −15% em tudo") como default; hoje é célula a célula | CU-PROD-03 · G-02 |
| **Valor-em-estoque ausente** | KPIs `margem_media`/`sem_giro`/`stockQty` zerados no `/unificado`; sem custo médio nem valor de inventário | CU-PROD-12 · G-03 |

> ⚠️ A rede de segurança de valor **termina onde o Produto começa**: Produto **define** preço/custo/margem que Sells **consome** — o mesmo parser `num_uf` que inflou 16 vendas ×100k em Sells (incidente 2026-06-05) roda em `alert_quantity`/preços do produto, **sem teste E2E de que a conta fecha** (§3.1).

---

## 1. Visão geral

> ⚙️ **derivado** — re-rodável de [BRIEFING.md](BRIEFING.md) + rotas reais (`routes/web.php`). Se as rotas ou o BRIEFING mudaram, re-derive esta seção; não remende à mão.

A tela de cadastro de produto é o **registro-mãe do ERP** — nada em Vendas, Compras, Fiscal ou Produção existe sem um produto cadastrado antes. É um **wrapper Inertia/React sobre `App\Product`** do UltimatePOS legacy, em migração Blade→React via processo MWART ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) — **8 telas React existem, todas `status: draft`/`awaiting-smoke-browser`, zero `live`** (o Blade coexiste como fallback via branch dual no header `X-Inertia`). Finalizar e promover essas telas é a US-PROD-023. _(Retrato da escrita deste SDD. Em 2026-10-15 a lista `Index` é `live` e a `/products` serve a tela React por padrão, com o Blade só em `?classico=1`. O estado vivo é o `status:` de cada charter.)_

### 1.0 As duas verticais do produto

O oimpresso é **dedicado a comunicação visual e oficina** ([ADR 0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md), modular especializado por vertical). O cadastro core atende **três naturezas de catálogo** — e a maturidade é assimétrica:

| Natureza | Exemplo | Precificação | Estado atual |
|---|---|---|---|
| **Balcão / revenda (varejo)** | Camiseta tam×cor (ROTA LIVRE), autopeça de prateleira | qtd × preço de tabela | ✅ Maduro — variação+SKU (C01), estoque inicial (C03), import/bulk (C08) 🟢 |
| **Comunicação visual (produção)** | Banner, adesivo, fachada, lona — **item sob medida** | **preço por m²** (L×A) + material/substrato + acabamento + BOM "desmonta peça-por-peça" (lona+tinta+ilhós+mão de obra) | 🟡 Parcial — o cadastro core trata como produto de prateleira; a máquina de m² vive **separada** em `Modules/ComunicacaoVisual` (`comvis_materiais`, `OrcamentoCalculator`) e **não conversa** com o `App\Product` (§5.4) |
| **Oficina (peça + serviço)** | Peça com **aplicação por veículo** (marca/modelo/ano) + código **OEM** + equivalências + fornecedor; **mão de obra** com tempo padrão | peça: custo+markup; serviço: tabela de tempo × valor/hora | 🟡 Parcial — `service_order_items` (`tipo: peca|mao_obra|servico_terceiro`) referencia `product_id`, mas o cadastro core **não tem** aplicação/OEM/equivalência/fornecedor (§5.4). O mockup Cowork "Picker Mecânica" já desenhou isso ([produtos-gap.md](produtos-gap.md)) |

> **Insight de mercado** (estado-da-arte, §11): sistemas líderes de gráfica calculam o preço por m² assim que largura×altura são informados e **"desmontam o produto peça por peça"** (tinta, lona, ilhós, mão de obra) pra garantir margem; sistemas de oficina **gravam automaticamente a aplicação da peça** (marca/modelo/ano) ao lançá-la numa OS. O cadastro core do oimpresso ainda não expressa nenhum dos dois nativamente — é o maior retorno do roadmap (§10.2/§10.3).

### 1.1 Família de telas

| Rota | Página Inertia | Charter | Status | Papel |
|---|---|---|---|---|
| `/products` | `Pages/Produto/Index.tsx` (~456 LOC) | Index.charter.md v1 · Tier A | draft (grade 83) | Lista lite — cards + busca + tabs de categoria + KPI strip |
| `/products/create` | `Pages/Produto/Create.tsx` | Create.charter.md v1 · Tier A | draft (grade 80) | Cadastro — form full-width, 8 campos + Avançado colapsável |
| `/products/{id}/edit` | `Pages/Produto/Edit.tsx` | Edit.charter.md · Tier A | draft (grade 79) | Edição |
| `/products/{id}` | `Pages/Produto/Show.tsx` | Show.charter.md · Tier A | draft (grade 70) | Detalhe do produto |
| `/products/{id}/selling-prices` | `Pages/Produto/SellingPrices.tsx` | SellingPrices.charter.md · Tier A | draft (grade 68) | Matriz preço por tabela × variação |
| `/products/bulk-edit` | `Pages/Produto/BulkEdit.tsx` | BulkEdit.charter.md · Tier A | draft (grade 81) | Edição em massa |
| `/products/{id}/stock-history` | `Pages/Produto/StockHistory.tsx` | StockHistory.charter.md · Tier A | draft (grade **47** — fachada) | Kardex — **hoje só linka Blade** (CU-PROD-11) |
| `/products/unificado` | `Pages/Produto/Unificado/Index.tsx` | Unificado/Index.charter.md · Tier A | draft (grade 56) | Cockpit denso 5 sub-views (produtos/insumos·BOM/tabelas/histórico) |

> ⚠️ **Não confundir** `Produto` (cadastro **interno**, este SDD) com `Modules/ProductCatalogue` (catálogo **público** + QR via `CatalogueQrService`, Blade) — domínios separados, não compartilham controller nem Pages.

---

## 2. Público-alvo e personas

> 🖐 **curado** — deriva de `memory/clientes/*/personas/`, **[W] valida**. Foto datada: persona só muda por decisão do dono, nunca por inferência do agente.

O design é dirigido por perfis reais (princípio "cliente como sinal qualificado" — [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)).

### P1 · Larissa — ROTA LIVRE (biz=4, vestuário) — 99% do volume
- Balconista não-técnica, Android low-end / monitor 1280×1024. Cadastra ~3-8 produtos/semana: variação tam×cor, preço por tabela, estoque inicial.
- **Decisões de design derivadas:** 8 campos sempre visíveis + ~22 colapsáveis em "Avançado" (`<details>`), defaults conservadores (`type='single'`, `enable_stock=true`, `tax_type='exclusive'`), parse numérico pt-BR anti-`num_uf`-×100 no submit, cabe em 1280px sem scroll horizontal, quick-add inline (cadastro mínimo nome+SKU sem sair do fluxo de venda/compra).
- **Regra de ouro de teste:** smoke **NUNCA em biz=4** — só biz=1 ([ADR 0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md)).

### P2 · Wagner — WR2 SC (biz=1) — operador-dono e cobaia segura
- Usa o `/unificado` como gestor: valor em estoque, margem média, produtos sem giro, tabelas de preço. Único business de smoke/canary.
- **Decisões derivadas:** KPIs `Inertia::defer`, 5 sub-views densas, totalizadores de inventário (hoje zerados — G-03), permissão `can:product.view` no `/unificado` (hoje ausente — G-05).

### P3 · Gráficas comunicação visual (OfficeImpresso: Vargas, Extreme, Gold, Fixar, Produart)
- Cadastram **material precificado por m²** (lona, adesivo, ACM), **insumo consumível** (bobina, tinta, ilhós) com baixa automática, e **produto de produção** cujo preço vem do cálculo por m² + BOM, não digitado de cabeça.
- **Decisões derivadas:** tipo de linha "material/m²" com `preco_custo_m2`/`preco_venda_m2`/`gramatura`; BOM que "desmonta" o produto pra garantir margem; preço autoritativo server-side reusando `OrcamentoCalculator` (CV-05).

### P4 · Oficinas (OficinaAuto — candidato Martinho Caçambas)
- Cadastram **peça com aplicação por veículo** (marca/modelo/ano), **código OEM + equivalências**, **fornecedor com cotação**, e **serviço/mão de obra** com tempo padrão.
- **Decisões derivadas:** tipo de linha "peça" com aplicação+OEM+equivalência+fornecedor e "serviço" com tempo×valor/hora; kit de revisão = BOM de peças+serviços; drawer com "melhor cotação por fornecedor" (mockup Picker Mecânica).

---

## 3. Governança aplicável

> ⚙️ **derivado** — re-rodável de [proibicoes.md](../../proibicoes.md) + as ADRs citadas. Se uma ADR nova supersede alguma daqui, esta seção está velha. _(Pendência de reconciliação do §3.1 registrada no Histórico — decisão [W].)_

Camadas em ordem de precedência (Constituição v2 — [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md)).

### 3.1 Tier 0 — IRREVOGÁVEL (sem ADR mãe nova é proibido)

- **⚠️ REGRA MESTRE — cálculo de valor/estoque** ([proibicoes.md](../../proibicoes.md)): **este é o eixo de risco nº1 do Produto.** Toda mudança em **preço, custo, margem, multiplicador de tabela, valor/custo em estoque ou `num_uf`** exige **dupla-confirmação (2 caminhos numéricos independentes) + tabela antes→depois + aprovação humana** antes de mergear. Cai aqui: multiplicador de tabela (CU-PROD-03/G-02), agregação de valor em estoque (CU-PROD-12/G-03), preço por m² (CV-01), custo/margem por fornecedor (OF-03). Teste E2E ancora no **contrato** (SPEC/casos), nunca na implementação (senão vira tautológico — proibicoes §5).
- **`num_uf` em preço de custo/venda** — mesmo parser que inflou vendas ×100k em Sells (incidente 2026-06-05). Frontend **nunca** manda float locale-ambíguo; arredonda 2 casas no submit; separador de milhar tem sempre 3 dígitos. Guard de regressão obrigatório em qualquer campo monetário do form.
- **Multi-tenant isolation** ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)): `business_id` global scope em `App\Product` + `ProductBom` (`ScopeByBusiness`) + `firstOrFail` cross-tenant → **404** (não 403). Toda query nova de catálogo herda o scope. `localStorage` sempre prefixado `oimpresso.produto.b<bizId>.*`.
- **Auditoria de estoque append-only** — movimento de kardex nunca sofre UPDATE/DELETE; ajuste é novo movimento. Kardex é a fonte-de-verdade de quantidade e é a base de qualquer valor-em-estoque futuro.

### 3.2 Processo de mudança

- **Charter Tier A** ao lado de cada `.tsx` (as 8 já têm charter `draft`). Promover `draft`→`live` exige **smoke browser biz=1 + `review.md`** (US-PROD-023).
- **MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) é o único caminho Blade→Inertia: branch dual `X-Inertia` no controller, 5 fases, gate visual F1.5/F3 ([ADR 0107](../../decisions/0107-emendation-0104-visual-comparison-gate-f3.md)) — Wagner aprova **screenshot**, não tabela. Reuso de screen-pattern via [ADR 0149](../../decisions/0149-mwart-screen-pattern-reuse-cowork.md).
- **SPEC ancora o teste** — sem [SPEC.md](SPEC.md), teste de cálculo de valor vira tautológico. O SPEC (G-04) é pré-requisito de G-02/G-03; o `casos.md` (US-PROD-020) é pré-requisito do `casos-gate`.
- **Commit discipline:** 1 PR = 1 intent, ≤300 linhas, conventional commits.

### 3.3 Fronteira com os módulos verticais

- **Não** duplicar a máquina de m² dentro do core: `OrcamentoCalculator` é a **fonte de preço autoritativa** de comunicação visual (CV-05). O cadastro core empresta o material; o cálculo fica no módulo.
- **Não** inventar campos de veículo/OEM no core sem ADR — a aplicação por veículo é feature nova de escopo (§10.3), medida por sinal (ADR 0105) antes de investir.

---

## 4. Design system aplicável

> ⚙️ **derivado** — re-rodável de `memory/requisitos/_DesignSystem/` + o PT-0X aplicável + os charters de `Pages/Produto/`. Token ou PT que mudar no DS invalida esta seção.

Hierarquia da Constituição UI v2 ([ADR UI-0013](../_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md)) — camada superior herda e nunca contradiz. Tokens do **DS v6** (git SSOT, DTCG/Style Dictionary, OKLCH).

| Camada | O que vale pra Produto |
|---|---|
| **1 · Fundações** | Tokens imutáveis sem ADR. **Primary roxo** `oklch(0.55 0.15 295)` ([ADR 0190](../../decisions/0190-primary-button-roxo-universal-295.md)) — nunca o azul shadcn. Fonte operacional **IBM Plex Sans/Mono**. Type RAMP `--fs-1..9` (h1 = `--fs-7` 22px). `tabular-nums` (`.num`/`.tabular`) obrigatório em **todo preço/custo/margem/quantidade** — dinheiro sempre alinhado. Status: success(verde 162)/warning(âmbar 75)/destructive(vermelho 18)/info(azul 244), cada um com `-soft`/`-fg`. |
| **2 · Shell** | AppShellV2 (Persistent Layout) + PageHeader v3. Sidebar dark-fixed (`--sb-bg`). |
| **3 · Padrão de Tela** | **Index/Unificado = [PT-01 Lista](../_DesignSystem/padroes-tela/PT-01-Lista.md)** (6 slots: PageHeader → ModuleTopNav → Toolbar → BulkBar → Table/Grid → Drawer). Matriz de paridade 3-way **CONFORME** ([produto-index-setor-matrix.md](_telas/produto-index-setor-matrix.md)). **Create/Edit = form full-width** (divergência declarada no charter: form não tem "conversa em foco", logo não usa o Cockpit 3-col). |
| **4 · Módulo** | Classes semânticas escopadas — **nunca cor crua Tailwind** (anti-padrão AP1; remover blue-leak `sky-700` e stone cru do `/unificado` — US-PROD-023). |

### 4.1 Componentes DS v6 relevantes (handoff DS v6)

Do handoff estão prontos e são os blocos de montagem das telas de produto:

- **Genéricos:** `PageHeader`, `DataTable`/`DataTablePro` (grid denso `/unificado`), `Drawer` (drawer rico do mockup), `Input`, `Checkbox`/`Switch`, `DropdownMenu`, `FilterChip`, `EmptyState`, `Skeleton`, `StatusBadge`, `TagChip` (categoria), `KpiCard`/`KpiFilterCard` (strip de totalizadores), `Modal`, `Toast`, `Pagination`.
- **Print-craft (comunicação visual):** `Dimension` (cota técnica L×A — "3.000 mm"), `RegistrationMark` (mira de registro — glyph do sistema), `ProofFrame` (folha de prova com crop marks), `ProofStrip` (tira de controle CMYK/densidade). Uso natural nos itens/preview de material por m² e no cabeçalho de seções de produção.
- **Oficina:** `PlacaVeiculo` (placa Mercosul) + `TagChip` por categoria/hue — casam com a aplicação por veículo e o "Picker Mecânica".

**Gates de qualidade visual:** PRE-MERGE-UI (4 camadas) + `node scripts/design/ds-guard.mjs <arquivos>` + `node scripts/design/integrity-check.mjs` ao formalizar + comparação visual aprovada por screenshot (gate F3).

### 4.2 Padrão do tri-campo Custo · Margem · Valor + progressive disclosure da Formação de Preço

> **Natureza deste bloco:** era evidência pra uma decisão de fronteira; **[W] DECIDIU (Opção A) em 2026-07-17** — *onde fica a fronteira entre a aba geral (básico) e a Formação de Preço (composto)*. A evidência abaixo fundamentou a decisão; agora é **regra de desenho da aba geral**.
>
> ### ✅ DECISÃO [W] 2026-07-17 — Opção A (via aprovação no [PR #4446](https://github.com/wagnerra23/oimpresso.com/pull/4446))
>
> **Os 3 campos de dinheiro — Custo · Margem/Markup · Valor (`AR-PROD-006/007/008`) — ficam na ABA GERAL** (cadastro básico), com a Margem/Markup **derivada e visível**. A **decomposição** (custo fixo/variável/comissão/perda/lucro-desejado, `AR-PROD-090..103`) fica **fora** da aba geral — em collapse "Avançado" ou tela separada (modelo Bling "Formação de Preço" nomeada). É o padrão de 10/10 concorrentes, e o dado interno confirma (`0/5.559` usam a decomposição). As **4 guardas de desenho** abaixo passam de "recomendação" a **contrato de desenho** da aba geral.
>
> **O que isto NÃO decide:** continua valendo a **REGRA MESTRE** (`[V0]`) pra qualquer código que toque esses 3 campos — a decisão fixa **onde ficam na tela**, não autoriza mexer no cálculo sem dupla-confirmação + antes→depois + aprovação. E a **Formação de Preço** (composição) segue como item de roadmap (charter próprio, PARIDADE §5) — a decisão só a separa da aba geral, não a cancela. Implementação entra pela US-PROD-023 (promover as 8 telas) via o trio (charter + casos + teste).
>
> **Origem:** pergunta [F] 2026-07-17 sobre usabilidade da aba geral + 3 pesquisas de mercado (2 de binding do tri-campo global/BR, 1 de progressive disclosure) + medição direta em base real.

#### A distinção que resolve a confusão: margem **simples** ≠ markup **composto**

São **duas camadas**, e tratá-las como uma só foi a fonte da confusão (o `Create.tsx` promete um card "Preço & Imposto" que não tem preço — §1.1 do PARIDADE):

| Camada | O que é | Onde o mercado põe |
|---|---|---|
| **Básico** | Custo + Valor, **Margem/Markup DERIVADA e visível** (`((V/C)−1)×100`) | ficha, sempre visível |
| **Composto** | decomposição custo fixo + variável + comissão + perda + lucro-desejado → preço sugerido | **ferramenta/aba/rota separada** |

A Margem % do cabeçalho (AR-PROD-007) é da camada **básica** — é o número que tranquiliza, e o mercado a deixa **visível**. O que se esconde é a **composição** (AR-PROD-090..103), não o indicador.

#### O que o mercado faz — com a premissa checada (⚠️ lápide 2026-07-16 [proibicoes](../../proibicoes.md))

**Padrão universal (17 concorrentes, 8 BR + 9 globais):** o cadastro básico pede **~2 campos de dinheiro (custo + preço)** com a margem **derivada**; a composição **nunca** fica inline por default — vai pra pricelist (Odoo/SAP/Zoho), price rules (QuickBooks/NetSuite), ferramenta "Formação de Preço" (Bling) ou BOM (Katana). No BR o número principal exibido chama-se **"Markup"** e usa a **mesma fórmula do legado** (`((PV/Custo)−1)×100`, confirmado em Linx Microvix por fonte primária).

**Antes de copiar qualquer um, a premissa deles precisa valer aqui:**

| Referência de mercado | Premissa DELES | Vale no oimpresso? |
|---|---|---|
| Separar composição pra fora da ficha (10/10) | preço composto é **política multi-eixo** (cliente/canal/volume/imposto), não atributo do produto | **Sim** — nosso preço por tabela (`SellingPrice`) já é contexto separado (§5.2) |
| Markup como número principal (Linx/Hiper/Tiny) | base é **custo digitado**, markup deriva | **Sim** — nosso `variations.profit_percent` deriva do custo (§1.1 PARIDADE) |
| Flag de direção de recálculo (BC enum / Linx) | custo muda com frequência → precisa escolher o que trava | **Parcial** — nosso `TEM_MARGEM_FIXA_CONTIBUICAO` existe no legado (84% em `N`), o oimpresso **não tem**; é refinamento, não base |
| "Margem derivada read-only" (Odoo extremo) | quem cadastra não precisa editar a margem | **A confirmar** — no legado a Margem % **é editável** (binding bidirecional, AR-PROD-008); não copiar o read-only sem decidir |

> ⚠️ **Anti-padrão do BC a evitar:** rotular o campo "Profit %" quando a fórmula é de margem → o usuário digita 40 achando markup e recebe margem. **Rotular explícito "Markup %".**

#### O que a UX diz (NN/g) — e a correção da hipótese "assusta"

Progressive disclosure é o padrão para o caso 80/20: **caminho comum sempre visível + "Avançado" colapsável/tela secundária + smart defaults**, no máximo **1 nível** (3+ níveis = redesenhar). Mas o NN/g **não fundamenta em medo** — fundamenta em **frequência/learnability**. A moldura "assusta o usuário" **não tem citação** (pesquisada, não encontrada). O motor real da separação é responsabilidade: composição é política multi-eixo, não identidade do produto. *(Registrado porque o argumento forte pra defender o desenho é "ninguém usa" + "é decisão de outra natureza", não "assusta".)*

#### Recibo de uso (medição datada — ⚠️ regra fact-anchor [proibicoes](../../proibicoes.md) 2026-07-17)

> **Query:** `SUM(IIF(qualquer componente CALC_PVENDA_* <> 0))` em `PRODUTO` · **Sistema medido:** 4 bases Firebird de clientes de comunicação visual (anonimizados) + 1 de oficina · **Data:** 2026-07-17 · **Resultado:**

| | Produtos | Usam a formação avançada (componentes ≠ 0) |
|---|---|---|
| 4 clientes comunicação visual | **5.559** | **0** |
| 1 cliente oficina (Martinho, medido antes) | 4.342 | 0 (`CALC_PMARKUP` não fechava fórmula) |

Em 17/07, **nenhum produto** preenchia a decomposição de custo nessas bases. **Não** é "ninguém usará" (atemporal) — é "o dado medido nesta data diz zero". Achado lateral: a completude do par custo+valor **varia muito** (3,7% a 77% por cliente) — muitos produtos de gráfica têm **só valor, sem custo** (precificados por m²); a tela básica **precisa tolerar custo ausente** (pareia com o guard custo-zero → preço-zero, US-PROD-027).

#### Guardas de desenho da aba geral (contrato — [W] Opção A 2026-07-17)

1. **Básico = Custo + Valor + Margem/Markup derivada visível.** Composição fica fora (collapse "Avançado" ou tela, modelo Bling "Formação de Preço" nomeada).
2. **Rotular "Markup %"**, nunca "Profit %"/"Margem" ambíguo (anti-padrão BC).
3. **Tolerar custo ausente** (produto por m²) — nunca zerar o preço quando custo=0.
4. **Nenhum campo obrigatório/validável dentro de collapse fechado** (anti-padrão Baymard/Falcon) + **no máx. 1 nível** de disclosure (NN/g).

> **Decisão fechada** ([W] Opção A, 2026-07-17): os 3 campos `[V0]` ficam na aba geral (guarda 1). A implementação entra pela **US-PROD-023** via o trio (charter `Create` carimba os campos + `Create.casos.md` + teste). **Sem teste ainda** — este é o contrato de desenho, não o código; a REGRA MESTRE `[V0]` vale quando o cálculo for tocado.

---

## 5. Arquitetura

> ⚙️ **derivado** — re-rodável do caminho real Controller→Service→Model (fonte 1). Os `arquivo:linha` daqui apodrecem no primeiro refactor: re-derive do fonte, nunca confie no número da linha isolado.

### 5.1 Visão em camadas

```
┌────────────────────────────────────────────────────────────────────┐
│ FRONTEND — Inertia/React (resources/js/Pages/Produto/)             │
│  Index · Create · Edit · Show · SellingPrices · BulkEdit ·         │
│  StockHistory · Unificado/Index                                    │
├────────────────────────────────────────────────────────────────────┤
│ HTTP — routes/web.php (auth + business middleware + can:product.*) │
│  Páginas: Route::resource('products') · /products/unificado        │
│  Variação: get_product_variation_row · validate_variation_skus     │
│  SKU:      check_product_sku · quick-add / save_quick_product      │
│  Preço:    add/save-selling-prices                                 │
│  Estoque:  opening-stock/add|save · stock-history                  │
│  Massa:    bulk-edit · bulk-update(-location) · mass-deactivate     │
│  Import:   import-products · import-opening-stock · download-excel  │
│  BOM:      /api/products/{id}/bom (GET/POST/DELETE)                 │
│  Canal:    toggle-woocommerce-sync                                  │
├────────────────────────────────────────────────────────────────────┤
│ CONTROLLERS — app/Http/Controllers/                                │
│  ProductController (~2.729 LOC, UPOS canon — store/update, tipos   │
│    single|variable|combo, SKU server-side, media, product_locations)│
│  ProdutoUnificadoController (222 LOC — cockpit V2, cheio de TODOs) │
│  Inventory/ProductBomController (CRUD BOM, ScopeByBusiness)         │
│  OpeningStockController · ImportProductsController · LabelsController│
├────────────────────────────────────────────────────────────────────┤
│ DOMÍNIO / DADOS — MySQL multi-tenant (business_id global scope)    │
│  products + variations + variation_location_details +              │
│  variation_group_prices + selling_price_groups +                   │
│  product_variations (combo) + product_bom (Domain\Inventory) +     │
│  transactions(purchase) → default_purchase_price (custo)           │
├────────────────────────────────────────────────────────────────────┤
│ FRONTEIRA COM AS VERTICAIS (não fundir com o core)                 │
│  Modules/ComunicacaoVisual: comvis_materiais (preco_*_m2,          │
│    gramatura) + OrcamentoCalculator (preço por m² autoritativo)   │
│  Modules/OficinaAuto: service_order_items (tipo peca|mao_obra) →   │
│    product_id (peça = App\Product)                                 │
└────────────────────────────────────────────────────────────────────┘
```

### 5.2 Modelo de dados (núcleo)

- **`products`** (UltimatePOS legacy) — `type ENUM('single','variable','combo')`, `unit_id`, `category_id`/`sub_category_id`, `brand_id`, `tax`, `barcode_type`, `alert_quantity`, `enable_stock`, `expiry_period`/`enable_sr_no`, `weight`, `product_custom_field1..20`, `woocommerce_disable_sync`.
- **`variations`** — 1 produto variável → N variações (grade tam×cor), cada uma com `sub_sku` (SKU auto + validação de duplicado batch), `default_purchase_price`/`dpp_inc_tax` (**custo**), `default_sell_price`.
- **`selling_price_groups`** + **`variation_group_prices`** — matriz tabela × variação. Preço por (variação × tabela) **funciona** — `price_type ∈ {fixed, percentage}`, lido em `ProductUtil::getVariationGroupPrice` e aplicado na venda. **O que falta** é a **regra de tabela inteira** (default por `selling_price_group`, ex. "−15% em tudo") — hoje o percentual é declarado célula a célula ([ADR ARQ-0001 produto](adr/arq/0001-selling-price-multiplier.md) proposed + Errata 2026-07-17 — CU-PROD-03). ⚠️ A v1 dizia *"`mult` hardcoded 1.00 — não funciona"*; era leitura falsa de um prop cosmético do protótipo.
- **`variation_location_details`** — estoque `qty_available` por variação × localização (base de qualquer valor-em-estoque).
- **`product_bom`** (`App\Domain\Inventory\Models\ProductBom`) — estrutura de componentes; CRUD API multi-tenant pronto, **UI drag-drop pendente** (CU-PROD-05).
- **Fronteira comvis:** **`comvis_materiais`** — `preco_custo_m2`, `preco_venda_m2`, `gramatura_g_m2`, `estoque_minimo_m2` (catálogo de material **separado**, não é `App\Product` — CV-01).
- **Fronteira oficina:** **`service_order_items`** — `tipo ENUM('peca','mao_obra','servico_terceiro')`, `product_id` nullable (peça referencia o core), `quantidade`/`valor_unitario`/`valor_total` (OF-01/OF-04).

### 5.3 Fluxos críticos

**F1 · Cadastrar produto (`store`):** Create.tsx → `useForm` (defaults conservadores) → `POST /products` (`ProductController@store`, DB transaction) → grava `products` + gera **SKU server-side** + cria `variations` (se `variable`) ou `combo_variations` (se `combo`) + `variation_location_details` (opening stock) + `Media`. **SKU nunca é gerado client-side** (charter Non-Goal). Duplicate via `?d=N` pré-preenche com `(copy)`.

**F2 · Preço por tabela (`saveSellingPrices`):** SellingPrices.tsx → matriz grupo × variação → `POST save-selling-prices`. Grava `variation_group_prices` (`fixed`/`percentage`) e o preço **chega na venda** (`SellPosController.php:1790`). O gap G-02 **não** é "1:1 / oco" (leitura corrigida 2026-07-17) — é a ausência da **regra de tabela inteira** (default por grupo). Implementá-la toca cálculo de preço → **REGRA MESTRE** (dupla-confirmação).

**F3 · Kardex (`productStockHistory`):** StockHistory.tsx → **hoje a prop `movements` fica `undefined`**; a timeline real só existe no path `request()->ajax()` (Blade `product.stock_history_details`). A tela React **linka o legacy** em vez de renderizar (grade 47). Fix = passar `movements` via `Inertia::defer` (CU-PROD-11 / G-01).

**F4 · Cockpit `/unificado`:** 5 sub-views (produtos/insumos·BOM/tabelas/histórico). **KPIs `margem_media`/`sem_giro`/`stockQty` zerados** (TODO) — agregação de valor/custo em estoque ausente (CU-PROD-12 / G-03). Falta `can:product.view` (G-05).

**F5 · Import/bulk:** `import-products` + `import-opening-stock` (Excel) + `bulk-edit`/`bulk-update`/`bulk-update-location` + `mass-deactivate`/`mass-delete` + `download-excel` — **forte em superfície** (pareia com Tiny, C08 ✅). O ramo **edição em massa** está detalhado em F5.1 e é bem mais frágil do que a lista de rotas sugere.

**F5.1 · Edição em massa (`bulkEdit` → `bulkUpdate`):** <!-- derivado: re-rodável do fonte -->
`BulkEdit.tsx` → `POST /products/bulk-edit` (`ProductController@bulkEdit`) → gate `product.update` (403)
→ **branch dual MWART**: com header `X-Inertia` renderiza `Produto/BulkEdit`; sem header devolve
`view('product.bulk-edit')`. Entrada: `selected_products` (CSV de IDs) — sem ele o método **não
retorna nada** (`if (! empty(...))` sem `else` → 200 com corpo vazio). Escopo: `Product::where('business_id',
$biz)->whereIn('id', $selected)` → ID alheio é **descartado em silêncio** (não 404). O writer é outro
endpoint: `POST /products/bulk-update` (`@bulkUpdate`) — 1 transação pro lote inteiro, `findOrFail`
escopado por produto, `Variation::where('product_id',…)->findOrFail($key)` por variação, `num_uf` nos
5 campos numéricos, `VariationGroupPrice::updateOrCreate` pros preços por tabela, `catch (\Exception)`
genérico + `rollBack()` + `redirect('products')`.

> ⚠️ **Três medições que mudam a leitura desse fluxo** (2026-07-26, sha `6cd0fbc4f2`):
> **(1) o caminho está DESLIGADO pro operador** — o botão da lista vive atrás de
> `config('constants.enable_product_bulk_edit')`, hardcoded **`false`** (`config/constants.php:84`,
> com a nota upstream *"Will be depreciated in future"*). As demais ações em massa da lista
> (`mass-delete`, `mass-deactivate`, `bulk-update-location`) **não** têm essa trava.
> **(2) a tela React não tinha para onde salvar** — `BulkEdit.tsx` fazia `post('/products/mass-update')`;
> varredura contada do literal no repo: **3** (o `.tsx`, o charter e o RUNBOOK) e **0** em `routes/`.
> ⚖️ **DECIDIDO [W] 2026-07-27**: repontar pro `/products/bulk-update` (sem alias). Doc corrigido
> neste PR; a linha do `.tsx` vai no PR seguinte (hook MWART do project dir).
> **(3) reader e writer não falam a mesma língua** — a Blade (o caller real) manda **5** campos
> numéricos por variação (`default_purchase_price`, `dpp_inc_tax`, `profit_percent`,
> `default_sell_price`, `sell_price_inc_tax`) + `group_prices`; o `useForm` do React manda **2**.
> O writer lê os 5 **sem `??`** → chave ausente vira `ErrorException` engolida pelo catch → lote
> inteiro revertido com *"algo deu errado"*. Mesma família do `preparation_time_in_minutes` do
> `update()` (UC-PEDIT-05/06/07).
> Achados e contratos: `CU-PROD-06` (§6.1) + [`BulkEdit.casos.md`](../../../resources/js/Pages/Produto/BulkEdit.casos.md)
> (UC-PBULK-01..06).

> 🐛 **Defeito de MÓDULO descoberto por este fluxo — `default_sell_price_inc_tax` não existe.**
> Os payloads Inertia de **4 telas** montam `'defaultSellPrice' => (float) ($v->default_sell_price_inc_tax ?? 0)`
> — `ProductController@show` (`:841`), `@addSellingPrices` (`:2043`), `@bulkEdit` (`:2452`) e
> `ProdutoUnificadoController` (`:113`). A tabela `variations` tem `default_sell_price` e
> `sell_price_inc_tax`; **não** tem `default_sell_price_inc_tax` (varredura contada em `database/`:
> **0** referências), e `App\Variation` não define accessor nem `$appends`. Logo o Eloquent devolve
> `null` → `?? 0` → **toda variação chega às quatro telas com preço de venda `0`**.
> Isto **corrige** a leitura do changelog v1.0.3 e do `CU-PROD-14`, que descreviam o campo como
> *"venda com imposto"* assumindo que a coluna existisse. A pendência *"qual base usar (exc × inc)"*
> segue decisão [W]; o que muda é que hoje não é nenhuma das duas. Re-medir com
> `grep -rn "default_sell_price_inc_tax" app/ database/`.
>
> ✅ **CORRIGIDO em 2026-07-27** (decisão [W]: `sell_price_inc_tax`). Os 4 sites passaram a ler a
> coluna real; `grep -rn "default_sell_price_inc_tax" app/` = **0**. Prova por dois caminhos:
> (a) estático — schema/migration + model sem accessor; (b) dinâmico — `UC-PBULK-01` vermelho na
> lane `Estoque · Pest (MySQL)` ([run 30264246760](https://github.com/wagnerra23/oimpresso.com/actions/runs/30264246760)),
> mensagem literal *"Nenhum campo da variação carrega o preço de venda corrente (233.11 nem 256.42)"*.
> **Raio de explosão medido antes do fix:** `Show`/`SellingPrices`/`BulkEdit` têm branch dual e só
> renderizam React com header `X-Inertia`; o sidebar (`AdminSidebarMenu.php:157`) usa `<a href>` puro
> → em prod caía no Blade, que lê as colunas certas. `/products/unificado` é Inertia **direto**
> (alcançável por URL), porém com **0** links apontando pra ela. Defeito real e provado, **sem
> vítima em produção** — por isso coube decisão calma em vez de hotfix.

**F7 · Ficha do produto (`show`):** <!-- derivado: re-rodável do fonte -->
`Show.tsx` → `GET /products/{id}` → `ProductController@show` (`:801-848`) → gate `product.view` (403)
→ **branch dual MWART**: com header `X-Inertia` renderiza `Produto/Show`; sem header devolve
`view('product.show')`. Props eager: `product` (11 campos). Props **deferidas**: `rackDetails` ←
`ProductUtil::getRackDetails($biz,$id,true)` (`:1001-1007`) e `variations` ← `$product->variations->map(...)`.
Entradas contadas em React (`<Link>`/`router.visit` — mandam `X-Inertia`): **6**, em 5 arquivos —
`Produto/Index.tsx:423` · `Unificado/Index.tsx:165` · `SellingPrices.tsx:334,351` · `StockHistory.tsx:165` ·
`Edit.tsx:147`. Saídas: `/products/{id}/edit` e `/products/stock-history/{id}`.

> ⚠️ **Há uma SEGUNDA ficha, e é ela que o operador usa hoje:** `GET /products/view/{id}` →
> `ProductController@view` (`:1873-1920`) → modal `view-modal.blade.php`. Carrega **muito mais**
> (`product_tax`, `variations.group_prices`, `variations.media`, `product_locations`, `warranty`,
> `media`, combo) e resolve `allowed_group_prices` por `selling_price_group.{id}`. As telas React do
> Produto seguem inalcançáveis em prod (sidebar usa `<a href>` puro, sem `X-Inertia` → cai no Blade),
> então **a paridade da ficha é contra a modal**, não contra o `show.blade.php` raso (36 linhas, só
> tabela de rack). Gaps e achados: `CU-PROD-14` (§6.1) + [`Show.casos.md`](../../../resources/js/Pages/Produto/Show.casos.md).

**F8 · Lista do catálogo (`index`):** <!-- derivado: re-rodável do fonte -->
`Index.tsx` → `GET /products` → `ProductController@index` (`:64-374`) → gate
`product.view` **OU** `product.create` (403 — `:66-68`).
→ **um método, TRÊS consumidores**: (a) `request()->ajax()` → **DataTables server-side**
(`:73-312`) com 14 colunas, 7 filtros, busca que alcança `variations.sub_sku` (`:296-301`) e um
dropdown de **10 ações por linha** (`:202-258`); (b) header `X-Inertia` → `Produto/Index`
(`:342-359`); (c) nenhum dos dois → `view('product.index')` (`:361`).
Props eager: `filters` (busca/categoria/mostrarInativos) + `permissions` (create/update/delete/
opening_stock). Props **deferidas**: `kpis` ← `buildProdutoIndexKpis` (`:380-420`), `rows` ←
`buildProdutoIndexRows` (`:425-472`), `categorias` ← `buildProdutoIndexCategorias` (`:477-494`).
Saídas contadas em React: **2** `<Link>` (`:160` novo produto · `:423` card → ficha, gated por
`permissions.update`) + 1 `<a>` pro Blade de importação (`:153`).

> ⚠️ **Os dois branches do mesmo método não obedecem às mesmas regras** — e é isso que torna a
> paridade aqui aferível sem sair do arquivo:
> **(1) permissão de preço** — o branch DataTables gateia as colunas de custo e de venda
> (`index.blade.php:287,294`, `@can('view_purchase_price')`/`@can('access_default_selling_price')`);
> o branch Inertia manda `price`/`cost`/`margin` de toda linha sem consultar permissão nenhuma
> (varredura contada dessas duas permissões em `ProductController.php`: **0**).
> **(2) alcance** — o DataTables pagina server-side sem `limit`; `buildProdutoIndexRows` fecha com
> `->orderBy('name')->limit(200)` e **não há paginação** (0 ocorrências de `page`/`paginate` em
> `Index.tsx`), enquanto o KPI "Total" conta o catálogo inteiro.
> **(3) filtros** — `busca`/`categoria`/`mostrarInativos` chegam ao controller e são **devolvidos
> sem uso**; a filtragem roda no cliente (`Index.tsx:117-133`), *depois* do corte de 200.
> Gaps e achados: `CU-PROD-15` (§6.1) + [`Index.casos.md`](../../../resources/js/Pages/Produto/Index.casos.md).

---

> 🧭 **F9–F12 são os fluxos SEM TELA REACT do módulo.** As 8 famílias acima têm `.tsx` e contrato
> ao lado do arquivo (`Pages/Produto/*.casos.md`, governado pelo `casos-coverage-guard`, required).
> As quatro abaixo **não têm tela React nenhuma** — são Blade pura, ou rota chamada de dentro de
> outro módulo. Decisão [W] 2026-07-26: *"1 e 2 são requeridos sim. tem que ter tudo do blade"*.
> O contrato delas mora em `memory/requisitos/Produto/_telas/<fluxo>.casos.md` — a 2ª casa lida
> pelo [`requisitos-status.mjs`](../../../scripts/governance/requisitos-status.mjs). Não é
> diretório novo: `_telas/` já abriga os `RUNBOOK-*` e os `*-visual-comparison` do módulo.

**F9 · Estoque inicial (saldo de abertura):** <!-- derivado: re-rodável do fonte -->
Botão da lista (gated por `product.opening_stock`) → `GET /opening-stock/add/{product_id}` →
`OpeningStockController@add` → `opening_stock/add.blade.php` (ou `ajax_add` no branch
`request()->ajax()`) + `form-part.blade.php` → `POST /opening-stock/save` →
`OpeningStockController@save`. O payload é `stocks[location_id][variation_id][k][quantity |
purchase_price | exp_date | lot_number | transaction_date | purchase_line_note |
purchase_line_id]`, **tudo como texto formatado** (`@format_quantity`/`@num_format`).
O writer cria `Transaction type='opening_stock'` + `purchase_lines` e chama
`ProductUtil::updateProductQuantity(..., $uf_data = false)` — o `num_uf` é aplicado **antes**, no
controller.
**Consumidores React: 0.** Varredura contada nos **`.tsx`** de `resources/js/Pages/Produto/`:
`opening_stock` aparece 2×, e as duas são o mesmo **booleano de permissão** nas props
(`Edit.tsx:75`, `Index.tsx:29`) — nenhuma tela informa, edita ou exibe saldo de abertura.
(Sem o filtro `*.tsx` o grep pega mais 2 menções em `.md` de contrato — prosa não é código.)
Contrato: `CU-PROD-04` (§6.1) + [`_telas/estoque-inicial.casos.md`](_telas/estoque-inicial.casos.md).

> ⚠️ **Há DOIS writers de estoque inicial, e eles divergem na validade.**
> `OpeningStockController@save` parseia `exp_date` com `ProductUtil::uf_date()` (que lê
> `session('business.date_format')`); `ProductUtil::addSingleProductOpeningStock` — o caminho do
> `store()` e do quick-add — usa `\Carbon::createFromFormat('d-m-Y', …)`, **formato fixo**. Num
> business configurado fora de `d-m-Y`, a mesma data grava valores diferentes conforme o caminho.
> Medido 2026-07-27; remédio é decisão [W] (registrado no §Backlog do casos.md).

**F10 · Combo/kit + BOM:** <!-- derivado: re-rodável do fonte -->
`GET|POST /api/products/{id}/bom` + `DELETE /api/products/{id}/bom/{bom_id}` →
`Inventory\ProductBomController` (gate `product.update`, Tier 0 manual por
`session('user.business_id')`) → tabela `product_bom` → consumo por
`App\Domain\Inventory\Services\BomResolver::resolve($biz, $productId, $variationId, $qtyParent)`,
que decompõe o kit em componentes-folha (recursivo, `MAX_DEPTH = 5`, anti-ciclo por `visited`) e
tem **fallback legado** pro `type='combo'` do UltimatePOS (`variations.combo_variations`, ainda
produzido por `ProductController@store/@update` a partir de
`product/partials/combo_product_form_part.blade.php`).
**Consumidores React: 0.** `combo` aparece 3× nos `.tsx` de `Pages/Produto/` e as três são a mesma
união de tipo TypeScript (`'single' | 'variable' | 'combo'`). A UI drag-drop é a `US-PROD-025` (`todo`).
Contrato: `CU-PROD-05` (§6.1) + [`_telas/bom-combo.casos.md`](_telas/bom-combo.casos.md).

> 🔴 **A cobertura que parecia existir não roda — medido, com a porta nomeada.**
> `tests/Feature/Domain/Inventory/{BomResolverTest,ReservarEstoqueBomTest}.php` fazem
> `markTestSkipped` fora do sqlite e **não estão** em `.github/ci-sqlite-pest.list` (varredura
> contada de `Domain/Inventory` em `.github/` + `scripts/`: **0**). *"Roda em algum lugar?"* — sim,
> o `phpunit.xml` inclui `./tests/Feature` recursivamente e o `shards-plan.mjs` os enumera no
> nightly do CT 100; mas o nightly roda `DB_CONNECTION=mysql`, então lá eles **se auto-pulam**.
> *"Roda no PR?"* — não. *"Bloqueia merge?"* — não (não estão no `required-checks-baseline.json`).
> Resultado: **skip-as-pass em todo lugar**. E o `ProductBomController` tem **0** testes.

**F11 · Quick-add inline (cadastro rápido no meio da venda/compra):** <!-- derivado: re-rodável do fonte -->
`GET /products/quick_add?product_name=&product_for=` → `ProductController@quickAdd` →
`product/partials/quick_add_product.blade.php` (modal) → `POST /products/save_quick_product` →
`ProductController@saveQuickProduct` → `Product::create($request->only($form_fields))` (34 campos)
+ `generateProductSku` se o SKU vier vazio + `ProductUtil::createSingleProductVariation` (é aqui
que o `num_uf` mora) + `addSingleProductOpeningStock` **só quando** `product_for == 'pos'` renderiza
o partial de saldo. Devolve array JSON (`product` + `variation` + `locations`) que o
`public/js/pos.js`/`purchase.js` injeta na venda/compra aberta.
**Entradas contadas: 10 Blades** (`purchase/create|edit` · `purchase_order/create|edit` ·
`sale_pos/{partials/pos_form,partials/pos_form_edit,create_old,edit_old}` · `sell/create|edit`) +
1 chamada JS (`public/js/purchase.js:191`). **Consumidores React: 0** — o `quickAdd` que existe em
`Pages/Sells/` é de **cliente** e de **veículo**, não de produto.
Contrato: `CU-PROD-08` (§6.1) + [`_telas/quick-add.casos.md`](_telas/quick-add.casos.md).

**F12 · Ajuste de saldo pelo relatório de estoque ("Fix"):** <!-- derivado: re-rodável do fonte -->
`report/product_stock_details.blade.php` (único emissor) → `<a href>` com
`?location_id&variation_id&stock={{$row->total_stock_calculated}}` →
**`GET`** `/reports/adjust-product-stock` → `ReportController@adjustProductStock` (gate
`report.stock_details`) → `ProductUtil::fixVariationStockMisMatch` → `UPDATE
variation_location_details.qty_available = num_uf($stock)` + `DELETE` das linhas duplicadas do par.
**Consumidores React: 0.**
Contrato: `US-PROD-028` + `CU-PROD-10` + [`_telas/ajuste-estoque-relatorio.casos.md`](_telas/ajuste-estoque-relatorio.casos.md).

> ⚠️ **É o único ponto do ecossistema que SOBRESCREVE saldo** (`= X`, não `+= delta`), **dentro de
> um `GET`**, com os três parâmetros vindos da querystring e **sem deixar movimentação no kardex**
> (`AR-PROD-064` exige origem + usuário em cada movimento). O eixo numérico foi blindado pela
> `US-PROD-028` ([#4636](https://github.com/wagnerra23/oimpresso.com/pull/4636)); os eixos
> GET→POST/CSRF e recomputação server-side ficaram **explicitamente fora de escopo** por decisão
> [W] registrada na própria US — não se reabre por dentro de um UC.

---

**F6 (vertical comvis) · Material como insumo de preço:** cadastro do material em `comvis_materiais` (m²) → `OrcamentoCalculator::calcular()` resolve preço (override do operador → `preco_venda_m2` do catálogo → erro), calcula `area_m2 = L × A × qtd` e `subtotal = area_m2 × preço/m²` **server-side authoritative** (frontend descartado). Alvo: expor esse material no cadastro core como tipo de linha "material/m²" (CV-01).

### 5.4 Onde os dois mundos ainda não se conversam (dívida central)

O `ProductLineCard` (e o cadastro core) conhecem **`qtd × preço unitário − desconto`**. As duas verticais precisam de mais:

- **Comunicação visual** já tem `OrcamentoCalculator` autoritativo (m², material, BOM, redaction PII) — mas **desconectado** do `App\Product`. O material vive em `comvis_materiais`, não no catálogo core. Um banner não é cadastrável como "produto por m²" hoje.
- **Oficina** referencia `product_id` na peça, mas o cadastro core **não tem** aplicação por veículo, OEM, equivalência nem fornecedor — o mockup "Picker Mecânica" desenhou tudo isso, mas é escopo novo (§10.3).

Fechar essa lacuna é o **maior retorno** do roadmap (§10.2/§10.3) e o que diferencia o cadastro de um PDV genérico.

#### 5.4.1 Ações em massa da lista: 5 no Blade, 1 (quebrada) no React ⚙️ derivado · medido 2026-07-27

A lista Blade (`resources/views/product/partials/product_list.blade.php`, todas sob `@can('product.update')`) oferece **cinco** ações em massa. O React tem **uma**, e ela aponta para uma rota inexistente:

| Ação em massa | Rota real | Blade | React |
|---|---|---|---|
| Excluir | `ProductController@massDestroy` | ✅ ativo | ❌ ausente |
| **Editar em massa** | `POST /products/bulk-edit` → `/products/bulk-update` | ⚠️ atrás de flag | ⚠️ `BulkEdit.tsx:138` posta `/products/mass-update` — **rota inexistente** |
| Adicionar a localização | `POST /products/bulk-update-location` | ✅ ativo | ❌ ausente |
| Remover de localização | idem (`data-type="remove"`) | ✅ ativo | ❌ ausente |
| Desativar | `ProductController@massDeactivate` | ✅ ativo | ❌ ausente |

**Dois assuntos distintos, que não devem andar juntos:**

1. **A flag não é decisão do oimpresso.** `config/constants.php:84` traz `'enable_product_bulk_edit' => false,  //Will be depreciated in future` — o comentário é do **upstream UltimatePOS**. O backend está inteiro (`bulkEdit` + `bulkUpdate` + 3 rotas + `bulk-edit.blade.php` + `bulk_edit_product_row.blade.php`); ligar é **decisão de produto [W]**, e o custo é adotar código que o upstream pretende abandonar. Sinal registrado ([W] 2026-07-27: *"ainda não sei se vou usar mas seria muito bom isso"*) — por [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md) isso é **interesse, não sinal qualificado**: nasce feature-wish, não US ativa.
2. **As 4 ausentes são bloqueador de migração, e independem de (1).** A `US-PROD-023` promove as 8 telas React de `draft` a `live`. Se isso acontecer antes de portá-las, a persona perde excluir/desativar/localização em massa que **tem hoje** no Blade — mesmo padrão do menu de Ações (Blade 10 por linha × React 1, §6.1) que a [auditoria da Camada 1](../../sessions/2026-07-27-auditoria-camada1-sdd-mordida.md) já registrou.

⚠️ **O que NÃO foi medido:** se o payload que o `BulkEdit.tsx` monta corresponde ao que `bulkUpdate` lê. A rota errada é **uma string**, mas neste mesmo módulo o [#4780](https://github.com/wagnerra23/oimpresso.com/pull/4780) provou que `Edit.tsx` manda 18 chaves e `update()` lê 33+, tratando ausência como zero. **Não afirmar "é 1 caractere de conserto" sem o teste de contrato do payload** ([proibicoes §5](../../proibicoes.md) 2026-07-15).

---

## 6. Casos de uso

> ⚙️+🖐 **misto** — o **enunciado** de cada CU é derivado das 3 fontes (React + Blade + Delphi) e é re-rodável; o **estado** (✅/🟡/🔴/⬜) é curado e sai do **veredito da lane**, nunca da leitura do código. [W] confere.

> **Convenção dos testes:** `[must]`/`[should]` prioridade · `[T0]` invariante multi-tenant ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) · `[V0]` **REGRA MESTRE valor/estoque** (dupla-confirmação + antes→depois) · `[perf]` · `[ux]`. Todo CU `must` mapeia pra teste Pest ancorado no SPEC/`casos.md` (nunca na implementação).
>
> **Estrutura:** §6.1 core/paridade (`CU-PROD`) · §6.2 comunicação visual (`CV`) · §6.3 oficina (`OF`) · §6.4 non-goals.

### 6.1 Core / paridade (`CU-PROD`)

#### CU-PROD-01 — Cadastrar produto simples `[must]` ✅
*Dado* nome/SKU/unidade/categoria/preço/imposto; *quando* salvo no Create; *então* persiste em `products` com SKU gerado server-side.
1. `[must]` Campos obrigatórios (name, unit, tax) validados client + server.
2. `[must]` SKU vazio → gerado **server-side**; SKU digitado → validado duplicado.
3. Defaults: `type='single'`, `enable_stock=true`, `tax_type='exclusive'`.
4. `[V0]` Preço de custo e venda passam pelo parser pt-BR sem ×100 (`num_uf`); arredondar 2 casas.
5. `[T0]` Dropdowns (categoria/marca/unidade/imposto) só do business atual.
6. Submit retorna `/products` (paridade legacy).

#### CU-PROD-02 — Produto variável (grade tam×cor) + SKU auto + validação duplicado `[must]` ✅
1. `[must]` Grade tam×cor gera N variações; cada uma com `sub_sku` auto.
2. `[must]` `validate_variation_skus` bloqueia SKU duplicado em **batch** antes de salvar.
3. Preço/estoque por variação, não só no produto-pai.
4. `[V0]` Preço por variação sem inflar decimal.
5. `[T0]` Variações carimbam o business atual.

#### CU-PROD-03 — Preço por tabela (SellingPriceGroup) `[must]` 🟡 **multiplicador oco** (G-02)
1. `[must]` Matriz grupo × variação salva preço por tabela (`variation_group_prices`).
2. `[V0][reg]` **Multiplicador/markup por tabela** — hoje `mult=1.00` hardcoded; resolver ADR ARQ-0001 sob dupla-confirmação (2 caminhos: coluna `multiplier` vs cálculo `VariationGroupPrice`) + tabela antes→depois.
3. `[V0]` Markup aplicado recalcula preço da tabela sem divergir do financeiro.
4. `[T0]` Tabelas só do business atual.

#### CU-PROD-04 — Estoque inicial + localização + alerta + validade/lote `[must]` 🟡 **parcial** (era ✅ — ver v1.0.5)

<!-- derivado: re-rodável do fonte (F9 · OpeningStockController@add/@save · opening_stock/form-part.blade.php · AR-PROD-05*) -->

1. `[must]` Opening stock por localização grava `variation_location_details`. — 🧪 **agora tem
   contrato**: `UC-PINIC-01` (o local é validado contra o dropdown do business) + `UC-EST-07`
   (a entrada em si, via o writer irmão `addSingleProductOpeningStock`).
2. `alert_quantity` dispara alerta de estoque baixo. — ⬜ **não verificado.** O campo é do cadastro
   do produto (`store`/`update`/`saveQuickProduct`), não deste fluxo, e nenhum teste o exercita.
   Paridade em aberto: o legado tem **dois** limiares (`AR-PROD-053`, Estoque Máx. **e** Mín.); o
   oimpresso tem um (`alert_quantity`).
   - ✅ **O mínimo já aparece para o comprador** (US-COM-030, #9878, 2026-10-27): a tela de
     requisições de compra mostra a lista **Necessidade de compra**, com o item abaixo do mínimo,
     quanto comprar (reservado pelas OS + mínimo − saldo − a caminho), o fornecedor da última compra
     e até quando pedir. Só na tela React de requisições, que é ligada por empresa
     (`useV2ComprasRequisicoes`).
   - 🔴 **Falta a ação do comprador** (comentário do [W] em 2026-10-27): a lista só mostra. Gerar
     dali a requisição ou a cotação do item ainda não existe, e a cotação é a US-COM-031, pendente.
     Hoje o comprador cria a requisição pela tela de criar, que já lista os itens no alerta
     (`PurchaseRequisitionController::getRequisitionProducts`).
   - ✅ **Requisição automática, opcional** (US-COM-027 · UC-FLX-19): um job diário, ligado pela
     empresa em Fluxos, põe numa requisição do local o item com saldo abaixo de `alert_quantity`,
     com quantidade = mínimo − saldo, o fornecedor e o preço da última compra. Desligado por
     padrão. A requisição cai na lista de requisições, e o comprador a transforma em pedido.
   - 🔶 **Como calcular o mínimo** (comentário do [W] em 2026-10-27): mínimo = consumo médio por
     dia × prazo total de reposição em dias, com prazo total = cotação + solicitação/aprovação +
     compra + entrega do fornecedor. Exemplo do [W]: Lona 440g, 2 m por dia e 5 dias de reposição
     dão 10 m. Proposta, decisão [W]/[M]: somar uma margem de segurança em dias, porque com 10 m um
     dia de consumo maior ou de atraso do fornecedor já deixa faltar lona (com 2 dias de margem, a
     lona fica com 14 m). O sistema sugere o mínimo e a pessoa confirma, porque mexe em estoque e
     compra.
   - ⚠️ **O que falta para o sistema sugerir o mínimo** (medido no código em 2026-10-27): o prazo do
     fornecedor tem tabela (`compras_prazo_fornecedor`, #9878), mas nenhuma tela grava nela; os
     prazos internos (cotação, aprovação) não têm onde ficar; e o consumo médio não é calculado em
     lugar nenhum. O giro do #9983 (rascunho, US-ESTOQUE-003) conta só as vendas, e insumo como a
     lona é gasto na produção: o consumo precisa contar também a baixa de insumo das OS.
   - ⚠️ **Conflito com o "Pedir até" do MRP:** para item sem OS, o MRP calcula pedir até = hoje −
     prazo do fornecedor e marca **Atrasado** assim que o item tem prazo cadastrado
     (`NecessidadeDeCompra::linha`). Se o mínimo já inclui o prazo de reposição, chegar ao mínimo
     quer dizer "pedir hoje", não "atrasado". Ainda não aparece, porque nenhuma tela cadastra prazo.
   - 🎨 **No protótipo (2026-10-22):** "Quantidade de alerta" passa a se chamar **Estoque mínimo**
     (mesmo campo).
   - 🔶 **Estoque máximo, opcional por produto** (revisão da [M] em 2026-10-27, a partir de um caso
     do [L]; substitui a decisão de 2026-10-22, que dizia não haver máximo). O mínimo diz **quando**
     comprar; o máximo diz **até onde** o estoque pode subir. Caso do [L]: uma barra de ferro de pouco
     giro enferruja parada no estoque; sem teto, uma compra grande demais vira prejuízo. Recupera o
     Estoque Máx. do legado (`AR-PROD-053`).
     - **Regra proposta:** o máximo é o teto. A quantidade pedida não pode fazer o estoque passar
       dele: teto = máximo − saldo − a caminho. Campo vazio = sem máximo, e tudo segue como hoje.
       Exemplo: barra chata 1/4", mínimo 4, máximo 10, saldo 2, nada a caminho: dá para pedir até
       8; se alguém pedir 20, a tela avisa que passa do máximo.
     - **Em aberto, decisão [M]/[W]:** (a) abaixo do teto, a reposição pede até o mínimo (como a
       US-COM-027 faz hoje) ou até o máximo; (b) material reservado para uma OS conta dentro do teto
       ou fica fora dele, porque já tem destino e não fica parado.
     - 🔴 **Não existe no código:** não há coluna de máximo em `products` nem em `variations`, e nem
       a requisição automática (`RequisicaoEstoqueMinimoService`, US-COM-027) nem a Necessidade de
       compra (US-COM-030) leem um máximo. Precisa de US no SPEC do Produto e de Compras antes de
       virar código.
3. `enable_product_expiry`/`enable_lot_number` habilitam validade/lote. — 🟡 **lote sim, validade
   em aberto**: `UC-PINIC-04` trava o lote; a **validade** fica fora do assert porque os **dois
   writers a parseiam de formas diferentes** (`uf_date` no controller × `Carbon::createFromFormat
   ('d-m-Y')` no `addSingleProductOpeningStock` — ver a nota do **F9** em §5.3). Decisão [W].
4. `[V0]` Quantidade fracionada respeita a unidade; `num_uf` não strippa decimal. — 🧪 `UC-PINIC-03`
   cobre os **dois** lados (milhar `"1.500"` → 1500 **e** fracionado `"1,5"` → 1.5), porque um
   remédio que conserte um quebrando o outro tem que reprovar.
5. `[T0]` Estoque no local do business correto. — 🧪 `UC-PINIC-01` (eixo **local**) + `UC-PINIC-02`
   (eixo **produto/variação**). Os dois guards existiam no código e **nunca tiveram teste**.

> ⚠️ **Por que caiu de ✅ pra 🟡 sem o código piorar:** o ✅ da v1.0.0 media **superfície** (a rota
> existe e grava). Ao triangular as 3 fontes (2026-07-27), dois itens ficaram sem prova (`2` e a
> metade "validade" do `3`) e um comportamento apareceu: produto alheio / sem `enable_stock` /
> inexistente devolvem **a mesma mensagem de sucesso** de uma operação que não ocorreu. Mesmo
> movimento — e mesma lição — do `CU-PROD-06` e do `CU-PROD-10`: *o documento parou de afirmar o
> que não media.* Contrato executável em [`_telas/estoque-inicial.casos.md`](_telas/estoque-inicial.casos.md).

#### CU-PROD-05 — Combo/kit + BOM `[should]` 🟡 (UI pendente — G-06)

<!-- derivado: re-rodável do fonte (F10 · ProductBomController · BomResolver · AR-PROD-150..168) -->

1. Combo (`type='combo'`) monta produto de variações-filho. — ⬜ **não verificado.** O caminho
   legado segue vivo (`ProductController@store/@update` monta `combo_variations`; o `BomResolver`
   o aceita por fallback), mas nenhum teste em lane o exercita.
2. BOM (`ProductBom`) CRUD API multi-tenant funciona; **UI drag-drop pendente**. — 🧪 `UC-PBOM-03`
   prova o **ida-e-volta** (o que a API grava é o que o resolver baixa, com a quantidade
   multiplicada e fracionária). A UI segue `US-PROD-025` (`todo`) — e **não ganha UC agora**: caso
   sem código é órfão ([proibicoes §5](../../proibicoes.md) 2026-07-16).
3. `[reg]` Baixa-de-componente do kit no PDV comprovada (Bling tem). — 🟡 o **consumo** é coberto
   por `UC-EST-08` (`EstoqueFabricacaoTest`, em lane); a **resolução** que o alimenta passou a ter
   contrato em `UC-PBOM-03`. O elo PDV→resolver→baixa ponta-a-ponta segue sem prova única.
4. `[T0]` BOM `ScopeByBusiness` + `firstOrFail` cross-tenant. — 🔴 **parcial, e o buraco é o mesmo
   de sempre.** O **produto** componente é validado contra o business (`UC-PBOM-01`, `UC-PBOM-04`),
   mas `component_variation_id` e `parent_variation_id` passam só por `'nullable|integer'` e vão
   diretos pro `ProductBom::create` — varredura contada no controller: **4** `where('business_id')`
   / **4** `firstOrFail()`, **0** sobre `variations`. É a **terceira instância** da família
   `UC-PTAB-04` ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300)) → `UC-PBULK-03` →
   `UC-PBOM-02` (failing-first). O item 4 saiu de ⬜ ("valia por leitura de código") para 🔴 medido.

> 🔴 **Correção de bookkeeping (2026-07-27):** este CU parecia coberto por
> `tests/Feature/Domain/Inventory/{BomResolverTest,ReservarEstoqueBomTest}.php`. **Não está** —
> os dois auto-pulam fora do sqlite e não constam de lane nenhuma (detalhe e as 3 portas medidas
> na nota do **F10** em §5.3). Contrato executável, em MySQL real, em
> [`_telas/bom-combo.casos.md`](_telas/bom-combo.casos.md).

#### CU-PROD-06 — Importação Excel + bulk-edit + mass-ops `[should]` 🟡 **parcial** (era ✅ — ver v1.0.4)
1. `import-products` + `import-opening-stock` (Excel) + `download-excel`. — ⬜ **não verificado** (nenhum teste cita; fora do escopo do run do BulkEdit).
2. `bulk-edit`/`bulk-update`/`bulk-update-location` + `mass-deactivate`/`mass-delete`. — 🔴 **a edição em massa não fecha o ciclo**: (a) o botão está atrás de `enable_product_bulk_edit = false` (`config/constants.php:84`, "Will be depreciated in future") → o operador não chega; (b) a tela React submete pra `/products/mass-update`, **rota inexistente** — **decisão [W] 2026-07-27: repontar** pro `/products/bulk-update`; doc já corrigido, `.tsx` no PR seguinte; (c) a tela manda 2 campos por variação e o writer lê 5 **sem `??`** → o lote inteiro reverte com erro genérico. `UC-PBULK-05` (failing-first). As demais mass-ops (`mass-delete`/`mass-deactivate`/`bulk-update-location`) **estão ligadas** e não têm essa trava.
3. `[V0]` Import de preço/custo passa pelo mesmo guard `num_uf`. — 🧪 **agora tem contrato no ramo bulk**: `num_uf` é aplicado nos 5 campos de `bulkUpdate`; travado por `UC-PBULK-06` (pt-BR `"1.234,56"` → 1234.56). O ramo **import Excel** segue ⬜.
4. `[T0]` Bulk valida `business_id` de **cada** ID antes de aplicar. — 🟡 **verdadeiro no resultado, falso no mecanismo**: `bulkEdit` escopa a matriz (`UC-PBULK-02`, verde esperado) e `bulkUpdate` **aplica e depois reverte** — quem garante o "nada meio-gravado" é o `rollBack()` do catch genérico, não uma validação prévia (`UC-PBULK-04`). E o **eixo tabela de preço está aberto**: `VariationGroupPrice::updateOrCreate(['price_group_id' => $k, …])` recebe `$k` **cru da chave do request**, sem o guard `$allowedPriceGroupIds` que o `saveSellingPrices` ganhou no [#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300) — é o mesmo defeito do `UC-PTAB-04`, na tela irmã (`UC-PBULK-03`, failing-first).

> ⚠️ **Por que este CU caiu de ✅ pra 🟡 sem o código piorar:** o ✅ da v1.0.0 media **superfície**
> (as rotas existem) e não **comportamento**. O run do `sdd-from-source` sobre `Produto/BulkEdit`
> (2026-07-26) triangulou React + Blade + Delphi e mediu: 1 rota fantasma, 1 feature-flag desligada,
> 1 assimetria reader/writer e 1 buraco Tier 0 já conhecido na tela irmã. Mesmo movimento — e mesma
> lição — do `CU-PROD-10` na v1.0.1: *o documento parou de afirmar o que não media.* Contrato
> executável em [`BulkEdit.casos.md`](../../../resources/js/Pages/Produto/BulkEdit.casos.md).

#### CU-PROD-07 — Duplicar produto `[should]` ✅
1. `?d=N` pré-preenche o form com o produto + `(copy)` no nome.
2. `[T0]` Só duplica produto do business atual (externo → 404).

#### CU-PROD-08 — Quick-add inline (sem sair do fluxo) `[should]` 🟡 **parcial** (era ✅ — ver v1.0.5)

<!-- derivado: re-rodável do fonte (F11 · ProductController@quickAdd/@saveQuickProduct · quick_add_product.blade.php) -->

1. `quick_add`/`save_quick_product` cadastra mínimo (nome+SKU+preço) de dentro da venda/compra. —
   🧪 `UC-PQCK-04` (SKU vazio → gerado server-side, no produto **e** na variação) + `UC-PQCK-03`
   `[V0]` (preço pt-BR não infla). Entradas contadas: **10 Blades** de venda/compra + 1 chamada JS;
   **0** consumidores React.
2. `[reg]` Não perde o contexto de origem (venda/OC) ao voltar. — 🟡 **só a metade provável em
   servidor.** `UC-PQCK-01` trava "volta **utilizável**" (produto nasce com variação — sem ela não
   entra na venda que o originou); a reinjeção na tela é `public/js/pos.js`/`purchase.js` e exige
   e2e sobre a Blade legada — registrado no §Backlog, não vira UC como promessa sem defesa.
3. `[T0]` Produto criado no business atual. — 🟡 **verdadeiro no produto, falso nas chaves
   estrangeiras.** `UC-PQCK-01` trava o carimbo do `business_id` (que vem da sessão e sobrescreve
   o payload); mas `category_id`/`brand_id`/`unit_id`/`tax` entram via
   `$request->only($form_fields)` (34 campos) direto no `Product::create`, **sem nenhuma consulta
   de tenant** (varredura contada em `saveQuickProduct`: 0). É a **quarta instância** da família
   `UC-PTAB-04`/`UC-PBULK-03`/`UC-PBOM-02` — `UC-PQCK-02` (failing-first). Impacto honesto:
   contaminação de **taxonomia**, não vazamento de dado (o produto criado é meu).

> ⚠️ **Por que caiu de ✅ pra 🟡 sem o código piorar:** mesmo movimento dos irmãos — o ✅ media que
> a rota existe e cadastra. Medido, o caminho é o de **menor validação do módulo** (varredura
> contada: **0** `$request->validate`/`FormRequest` em `saveQuickProduct`; o `required` de
> `name`/`unit_id`/`barcode_type`/`tax_type` vive **só** no jQuery Validate da Blade) e roda no
> meio de uma venda. Contrato executável em [`_telas/quick-add.casos.md`](_telas/quick-add.casos.md).
>
> 📌 **Sem paridade Delphi — e isso é informação, não lacuna.** O Office Comercial não tem cadastro
> rápido separado (o operador abre a ficha completa), então **não existe `AR-PROD-*` para este
> fluxo**. A régua aqui é o mercado (Bling/Tiny têm), não o legado. Registrado pra impedir que uma
> sessão futura invente um anti-padrão legado que nunca existiu ([proibicoes §5](../../proibicoes.md) 2026-07-16).

#### CU-PROD-09 — Código de barras + etiqueta `[should]` 🟡
1. `barcode_types` (C128 etc) + etiquetas ZPL/PDF (`LabelsController`).
2. Geração auto de GTIN por variação (Hiper tem) — gap.

#### CU-PROD-10 — Isolamento multi-tenant `[must]` 🟡 **parcial** (era ✅ "reusa guard" — falso, ver v1.0.1)
1. `[must][T0]` `App\Product` global scope em toda query. — 🟡 **o guard reusado cobre `Product`, não o que pendura nele.** `VariationGroupPrice` não tem global scope (`$guarded = ['id']`) e o `price_group_id` entrava **cru da chave do array do request** em `saveSellingPrices`: produto MEU + `price_group` ALHEIO gravava linha cross-tenant. Provado vermelho em CI ([#4300](https://github.com/wagnerra23/oimpresso.com/pull/4300), `UC-PTAB-04`) e **corrigido no mesmo PR** (`$allowedPriceGroupIds` resolvido antes do laço + skip + `Log::warning`). ✅ hoje **por validação explícita**, não por global scope — a distinção importa: o próximo model pendurado em `Product` nasce com o mesmo buraco.
2. `[T0]` Cross-tenant por ID → **404** (não 403). — 🔴 **verdadeiro só no GET.** O `addSellingPrices` devolve 404. O **POST** `saveSellingPrices` roda o `findOrFail` dentro de `try { } catch (\Exception $e)`: a `ModelNotFoundException` é engolida pelo catch genérico e vira `redirect('products')` + `success: 0` — **302**. Isolamento não vaza (aborta antes do write + rollback), mas o contrato prometido é falso e a tentativa cross-tenant fica indistinguível de erro de banco no `Log::emergency`. Decisão [W] pendente no §Backlog de [`SellingPrices.casos.md`](../../../resources/js/Pages/Produto/SellingPrices.casos.md): US pra re-lançar antes do catch, ou Non-Goal declarado.
3. `[T0]` `ProductBom` `ScopeByBusiness` + `firstOrFail`. — ⬜ **não verificado** (nenhum teste cita; o ✅ da v1.0.0 valia por leitura de código, não por execução).
4. `[T0]` `localStorage` sempre `oimpresso.produto.b<bizId>.*`. — ⬜ **não verificado** (idem).

> ⚠️ **Por que este CU mudou de ✅ pra 🟡 sem o código piorar:** o ✅ da v1.0.0 nunca foi medido — era leitura de código. Quando o `UC-PTAB-04` rodou pela 1ª vez, reprovou. Os itens 1-2 hoje têm **teste vivo** (`tests/Feature/Produto/TabelaPrecoContratoTest.php`, lane `Estoque · MySQL`); os itens 3-4 seguem sem. O 🟡 é **mais honesto** que o ✅ anterior: mede o que existe em vez de afirmar o que se supunha. Lição registrada em `proibicoes.md` §5, entrada 2026-07-15.

#### CU-PROD-11 — Kardex real na tela React `[must]` 🟡 **fachada** (G-01)
1. `[must][reg]` Controller passa `movements` (JSON) via `Inertia::defer` — data · operação · qty · `stock_before`/`stock_after` · ref clicável (OS/Compra/Venda). Hoje `undefined`.
2. Cor semântica (verde in / vermelho out / âmbar ajuste); **append-only** (sem mutação em GET).
3. Hero KPIs entrada/saída 30d.
4. `[T0]` Kardex só do business; `[perf]` `defer` < 600ms.

#### CU-PROD-12 — Correção de valor / agregação de inventário `[V0]` 🟡 **ausente** (G-03)
1. `[V0]` Agregação **valor em estoque** (Σ preço × qty) e **custo em estoque** (Σ custo × qty) + **margem média** nos KPIs do `/unificado` — hoje zerados.
2. `[V0]` Custo médio recalculado na entrada de compra (SPIKE de descoberta primeiro — a máquina já roda parcialmente, US-PROD-024).
3. `[V0][reg]` Toda conta com **dupla-confirmação (2 caminhos)** + tabela antes→depois + aprovação humana antes de mergear.
4. `[T0]` Agregação nunca soma outro tenant.

> 🔒 **`CU-PROD-13` está RESERVADO — não usar.** A lacuna *"o SDD §6 não tem CU de **editar** produto"*
> foi levantada pelo B1-controle de 2026-07-24 ([`_b1-controle-Edit.casos.agent.md`](_b1-controle-Edit.casos.agent.md) L-1),
> que propôs `CU-PROD-13 — Editar produto`. Segue **pendente de ratificação [W]**; o `Edit.casos.md`
> deriva hoje de `CU-PROD-01/02/10` por analogia. O CU da ficha abaixo pega o **14** pra não ocupar
> o número já pedido.

#### CU-PROD-14 — Consultar a ficha do produto (detalhe read-only) `[must]` 🟡 **parcial**

<!-- derivado: re-rodável do fonte (Show.tsx · ProductController@show :801-848 · view-modal.blade.php · AR-PROD-*) -->

*Dado* um produto do business; *quando* abro `/products/{id}`; *então* vejo a ficha **de leitura** com
identificação, estoque/endereçamento, variações e preços — **respeitando as permissões de custo** — sem
que a consulta altere nada.

1. `[must]` **Custo/preço só a quem tem direito.** Preço de compra/venda por variação é gated por
   `view_purchase_price` / `access_default_selling_price`. — 🔴 **ausente no React.** O branch Inertia
   consulta só `product.view`/`product.update`/`product.delete` (`:803`, `:839-840`); o Blade gateia
   nos 3 partials de detalhe e o Delphi faz o campo **sumir** (`AR-PROD-015`). Provado por
   `UC-PSHOW-01` (failing-first).
2. `[must][T0]` **Cross-tenant por ID → 404.** `Product::where('business_id')->findOrFail()` (`:811-813`).
   — ⬜ guard sem teste até `UC-PSHOW-02` (o §Pest GUARD do charter prometia, não existia).
3. `[must]` **Endereçamento de estoque legível** — a ficha mostra o **nome do local**, não só
   rack/row/position (`AR-PROD-055/057`; Blade `view-modal:127,140`). — 🔴 **quebrado por shape:**
   `getRackDetails` devolve `name`, a página lê `location_name` (`Show.tsx:29,283`) → coluna sempre `—`.
   Mesmo mecanismo zera "Estoque atual" (`current_stock` nunca é devolvido). `UC-PSHOW-03`.
4. `[should]` **Variação identificada pelo eixo** ("Cor - Azul"), como no Blade
   (`variable_product_details:30`). — 🔴 o controller **carrega** `variations.product_variation`
   (`:812`) e o `map` **descarta** (`:831-837`). `UC-PSHOW-04`.
5. `[must][V0]` **Base de imposto declarada** — compra e venda na mesma linha usam a mesma base, ou o
   rótulo diz qual é. O legado exibe **4 colunas rotuladas** (exc/inc × compra/venda). — 🔶 o payload
   mistura `default_purchase_price` (exc) com `sell_price_inc_tax` (inc) sob rótulos neutros;
   **qual base a ficha deve usar é decisão [W]**, não dedução. `UC-PSHOW-05`.
   > ⚠️ **Correção de premissa (v1.0.5).** Até 2026-07-27 este item dizia que o payload trazia
   > `default_sell_price_inc_tax` — **campo que não existe** (ver o bloco 🐛 no §5.3 F5.1). O que
   > viajava era `null → 0`, então a mistura de bases descrita aqui era **hipotética**: não havia
   > preço de venda nenhum pra misturar. Com o campo repontado pra `sell_price_inc_tax`
   > (decisão [W] 2026-07-27 — preserva a intenção do nome quebrado e a paridade com a coluna
   > "venda (inc)" do Blade), a mistura exc × inc passa a ser **real**, e este 🔶 vira um achado
   > vivo em vez de mascarado pelo zero. O item segue decisão [W]; o que mudou é que agora ele
   > tem consequência observável.
6. `[must]` **GET é leitura pura** — consultar não escreve (charter §Anti-hooks; `AR-PROD-064`
   append-only). O irmão `productStockHistory` **faz** UPDATE dentro de um GET no branch `ajax()`.
   `UC-PSHOW-06`.
7. `[should]` **Alerta de reposição visível** (`AR-PROD-053`; Blade `view-modal:67-70`). — 🔴
   `alertQuantity` é enviado (`:826`), declarado (`Show.tsx:23`) e **nunca renderizado** (1 ocorrência
   no arquivo). Mesmo caso de `image`. `UC-PSHOW-07`.

> ⚠️ **A ficha legada de referência é a modal `/products/view/{id}`** (`view-modal.blade.php`, 184
> linhas + 3 partials), **não** o `view('product.show')` que o `show()` devolve sem `X-Inertia` — esse
> é uma tabela de rack de 36 linhas. Comparar contra o arquivo errado daria "paridade ✅" falsa.
> Contrato completo em [`Show.casos.md`](../../../resources/js/Pages/Produto/Show.casos.md).

#### CU-PROD-15 — Consultar o catálogo (lista/porta de entrada) `[must]` 🟡 **parcial**

<!-- derivado: re-rodável do fonte (Index.tsx · ProductController@index :64-374 + builders :380-494 · index.blade.php · AR-PROD-*) -->

*Dado* um operador com direito de ver produtos; *quando* abro `/products`; *então* alcanço **qualquer**
produto do meu business — buscando pelo que está na etiqueta, filtrando o que não quero ver — sem que
a lista mostre valor a quem não pode ver, misture tenant ou esconda item em silêncio.

1. `[must]` **Alcance total do catálogo.** Todo produto ativo é alcançável (paginação/busca
   server-side), e o número entregue bate com o total anunciado. — 🔴 **corte silencioso:**
   `buildProdutoIndexRows` termina em `->limit(200)` (`:447`) sem paginação (0 ocorrências de
   `page`/`paginate` em `Index.tsx`), enquanto `kpis.total` conta o catálogo inteiro (`:382-385`).
   O Blade pagina server-side sem limite. `UC-PIDX-01` (failing-first).
2. `[must]` **Busca server-side, incluindo `sub_sku` da variação.** O Blade procura em
   `variations.sub_sku` **e** em `products.sku` (`:296-301`). — 🔴 o React ignora `filters.busca`
   no servidor e filtra no cliente por `name`/`sku` do **pai** (`Index.tsx:126-131`); `sub_sku`
   aparece **0** vezes na página e nos 3 builders. `UC-PIDX-02`.
3. `[must]` **Preço e custo gated por permissão.** A **própria lista Blade** esconde as colunas com
   `@can('view_purchase_price')`/`@can('access_default_selling_price')` (`index.blade.php:287,294`) e
   o Delphi faz o campo **sumir** (`AR-PROD-015`). — 🔴 `buildProdutoIndexRows` monta
   `price`/`cost`/`margin` pra toda linha sem consultar permissão (`:450-471`). É o `CU-PROD-14.1`
   de novo, agora em **lote**. `UC-PIDX-03`.
4. `[must][T0]` **Isolamento multi-tenant** em linhas, KPIs e contadores. — ⬜ guard sem teste até
   `UC-PIDX-04`. ⚠️ A contenção é **manual**: `App\Product` **não tem global scope**
   (`addGlobalScope` = **0** ocorrências em `app/Product.php`); e
   `buildProdutoIndexCategorias` (`:479-486`) junta `products` **sem** carimbar `business_id` — hoje
   não vaza (o `category_id` é do próprio business), mas por coincidência de dado, não por guard.
5. `[must]` **GET é leitura pura** (charter §Anti-hooks + `AR-PROD-064`). — ⬜ guard sem teste até
   `UC-PIDX-05`; o irmão `productStockHistory` **escreve** dentro de um GET (`CU-PROD-11`).
6. `[should]` **Inativo some por FILTRO, não por regra fixa** (`AR-PROD-003/022`). — 🔴
   `mostrarInativos` é lido (`:347`) e não usado; o ocultamento roda no cliente, *depois* do corte
   de 200 — inativos consomem vagas de produtos ativos. `UC-PIDX-06`.
7. `[should]` **Operar a partir da lista.** O Blade oferece **10 ações por linha** (`:202-258`);
   o React oferece **1** (o card como link). O charter declara Non-Goal pra parte delas (CRUD
   inline, bulk, estoque, preço inline) — **não** pra etiqueta (`CU-PROD-09`), histórico
   (`CU-PROD-11`), tabela de preço (`CU-PROD-03`), duplicar (`CU-PROD-07`) e reativar
   (`AR-PROD-003/022`). 🔶 **decisão [W]** — as 5 sem Non-Goal entram ou viram Non-Goal explícito.

> ⚠️ **Aqui a "Blade legada" é o outro branch do MESMO método.** `index()` serve DataTables, Inertia
> e Blade (`:73`, `:342`, `:361`) — a paridade é comparação interna do controller, o que torna as
> divergências acima aferíveis por leitura direta, sem heurística de tela equivalente.
> Contrato completo em [`Index.casos.md`](../../../resources/js/Pages/Produto/Index.casos.md).

#### CU-PROD-16 — Dados fiscais mínimos para emitir nota `[must]` 🟡 **parcial**

<!-- curado: benchmark de concorrentes 2026-10-20 + medição do código (ProductController::buildProdutoDetalhe :738-752 · mysql-schema.sql products · Pages/Produto/_components/formulario/) -->

*Dado* um operador que cadastra um produto que vai sair em nota (NF-e ou NFC-e); *quando* salvo o
cadastro; *então* o produto tem os dados que a nota exige — **NCM** (8 dígitos), **origem da
mercadoria** e **unidade** — e, quando o produto tem substituição tributária, o **CEST**.

- **Mercado:** Bling e Olist tratam unidade, NCM e origem como obrigatórios para a nota (no Bling a
  nota não é salva sem o NCM). Conta Azul põe NCM, CEST e origem num bloco "Dados fiscais" do
  cadastro. Omie tem a aba "Recomendações fiscais" no próprio cadastro.
- **Hoje no oimpresso:**
  1. ✅ As colunas existem em `products`: `ncm varchar(10) NOT NULL DEFAULT '0'` e `cest`
     (`mysql-schema.sql`), além de `cfop_*`, `cst_*` e `origem_mercadoria`.
  2. ✅ A **origem** já é capturada no cadastro React (`BlocoPrecoImposto.tsx:76`, `UC-PCAD-07`) e a
     **unidade** também.
  3. 🟡 _Em 2026-10-20, ao escrever este CU, `ncm`/`cest` tinham 0 ocorrências em `Create.tsx` e em
     `_components/formulario/`._ No mesmo dia o **NCM** entrou no Novo (`UC-PCAD-13`) e no Editar
     (`UC-PEDIT-11`). Em 2026-10-21 entrou o **CEST**, também no Novo (`UC-PCAD-15`) e no Editar
     (`UC-PEDIT-12`): 7 dígitos (Convênio ICMS 142/2018), opcional, sem aviso quando vazio.
  4. ✅ O NCM é editado na tela de **Tributação** do módulo fiscal (`nfe-brasil.tributacao.index`),
     que já tem **sugestão fiscal da Jana** que nunca se aplica sozinha (`SugestaoFiscalService`,
     UC-NFTR-10..13). A ficha do produto mostra o bloco fiscal e o link para lá
     (`buildProdutoDetalhe :738-752`) — **só** para quem tem o módulo fiscal no pacote e as
     permissões `fiscal.access` + `nfe.tributacao.manage`.
  5. ⚠️ Produto cadastrado sem NCM nasce com `ncm = '0'` (o `DEFAULT` da coluna), não com vazio.
- ✅ **Decidido ([M] 2026-10-20, ratificação [W] no merge do PR):** o **NCM entra no cadastro do
  produto**. A tela de Tributação continua podendo editá-lo.
- **Regra** (implementada no Novo produto — `UC-PCAD-13` e `UC-PCAD-14` do [`Create.casos.md`](../../../resources/js/Pages/Produto/Create.casos.md) — e no Editar — `UC-PEDIT-11` do [`Edit.casos.md`](../../../resources/js/Pages/Produto/Edit.casos.md), que só envia o NCM quando a pessoa mexeu nele):
  1. O campo NCM aparece no cadastro, aceita só 8 dígitos e `'0'` **não** conta como preenchido.
  2. **Não bloqueia o salvamento.** O cadastro mínimo segue nome + SKU (`CU-PROD-01`): um serviço
     (arte, instalação) não tem NCM e não pode ser travado no cadastro.
  3. Quando a natureza do produto é **mercadoria** ou **pendente**, NCM vazio vira aviso de pendência
     (`CU-PROD-18`). Quando é **serviço**, o aviso pede o item da LC 116 (`CU-PROD-19`), não o NCM.
  4. A NF-e já recusa produto marcado como serviço (`NfeService::recusarItensDeServico`); a regra
     acima só antecipa para o cadastro o que a emissão já cobra.
- 🔶 **CFOP padrão de venda no cadastro — decisão do [W] (proposta de 2026-11-06).** O protótipo do
  cadastro (`produto-blade-forms.jsx`, card Fiscal) mostra um campo **CFOP padrão de venda** (5102 no
  exemplo). Ele ficou fora da etapa 1 (#10380) porque o sistema já decide o CFOP em outro lugar.
  Medido em 2026-11-06:
  1. **O emissor atual não lê CFOP do produto.** O motor tributário do NfeBrasil
     (`MotorTributarioService`) escolhe a regra fiscal em quatro níveis: (1) a regra ligada ao próprio
     produto (`fiscal_rule_override_id`, na tela de Tributação), (2) a regra do NCM para a UF de destino,
     (3) a regra padrão do NCM e (4) a regra geral da operação. O CFOP sai dessa regra ou da operação.
  2. **`products` já tem `cfop_interno` e `cfop_externo`** (padrão 5101 e 6101). Quem lê são só os
     emissores antigos do núcleo (`app/Services/NFeService.php` e `NFCeService.php`). Quem grava é o
     cadastro do aplicativo (`Api/App/NovoProdutoController`) e a importação de XML de compra
     (`PurchaseXmlController`). A ficha do produto mostra os dois ("CFOP dentro do estado" e "fora do
     estado"). O cadastro Blade não tem campo de CFOP.
  3. **Já existe CFOP por produto**, pelo nível 1: quem precisa que um produto saia com outro CFOP liga
     uma regra a ele na Tributação, com o contador.
  - **Opções:** **(A)** não pôr CFOP no cadastro, porque a regra fiscal decide, e o protótipo perde o
    campo; **(B)** mostrar `cfop_interno` e `cfop_externo` no cadastro, sabendo que só o emissor antigo
    os lê e que a nota do NfeBrasil não muda; **(C)** criar um CFOP do produto que o motor leia, o que
    muda a nota emitida e precisa do contador.
  - **Recomendação: (A).** Um campo que a nota não usa engana quem preenche (B), e (C) duplica o
    nível 1, que já faz isso com regra versionada.
  - **Se o [W] mergear o PR desta proposta, vale (A):** o cadastro não ganha campo de CFOP, e o card
    Fiscal do protótipo deve trocar o campo por uma linha que leve à Tributação. Para escolher (B) ou
    (C), basta comentar no PR.

#### CU-PROD-17 — Peso e dimensões do produto `[should]` ✅ **no cadastro** (2026-10-21)

<!-- curado: benchmark de concorrentes 2026-10-20 + medição do código (mysql-schema.sql products · BlocoMaisOpcoes.tsx) -->

*Dado* um produto que vai ser despachado ou anunciado em marketplace; *quando* cadastro;
*então* informo peso líquido, peso bruto e as dimensões da embalagem (largura, altura, comprimento).

- **Mercado:** Bling, Olist e Conta Azul pedem peso líquido, peso bruto e dimensões no cadastro. A
  Olist diz que servem à cotação de frete; a Shopee exige dimensões e pesos para publicar, e o
  Bling também para exportar à Amazon. Nos dois o dado é opcional para a nota.
- **Hoje no oimpresso:** _Em 2026-10-20, ao escrever este CU, havia só **um** campo de peso
  (`products.weight varchar(191)`) e nenhuma coluna de dimensão._ Em 2026-10-21 ([M] pediu) entraram
  `peso_liquido` (kg), `largura_cm`, `altura_cm` e `comprimento_cm` (migration
  `2026_10_21_120000`), no Novo (`UC-PCAD-16`) e no Editar (`UC-PEDIT-13`). O `weight` de sempre
  passou a ser mostrado como **"Peso bruto (kg)"**, porque é o peso que o WooCommerce manda para o
  frete. Fora: levar peso e dimensões à nota (volumes do transporte) e ao WooCommerce.
- ⚠️ **Premissa a conferir antes de priorizar:** só vale se o cliente despacha ou vende em
  marketplace. Para venda de balcão o campo não tem uso (ADR 0105 — sinal antes de backlog).

#### CU-PROD-18 — Aviso do que falta para emitir nota `[should]` 🟡 **parcial**

<!-- curado: benchmark de concorrentes 2026-10-20 + protótipo prototipo-ui/cowork/Felipe/erp-shell-v2/Product Cadastro.html -->

*Dado* um produto com dado fiscal faltando ou inválido; *quando* abro ou salvo o cadastro;
*então* vejo **o que falta** (NCM vazio ou `'0'`, origem vazia, EAN inválido) antes de o produto
travar uma nota — sem impedir o cadastro de ser salvo.

- **Mercado:** a Omie mostra alertas de NCM desatualizado, EAN inválido e origem não preenchida.
- **Protótipo:** o `Product Cadastro.html` (Cowork do [F]) já desenha isso no painel lateral —
  *"Faltam: nome, NCM"*.
- **Hoje no oimpresso:** 🟡 o Novo produto avisa NCM vazio ou incompleto (`UC-PCAD-14`), sem impedir
  o salvamento — o cadastro mínimo (`CU-PROD-01`) continua sendo só nome e SKU. O Editar não avisa
  falta de NCM em produto de serviço (`UC-PEDIT-14`). Com tipo EAN-13, EAN-8 ou UPC-A, o Novo e o
  Editar avisam SKU que não vira código de barras válido (`UC-PCAD-17` e `UC-PEDIT-15`): letra, dígito
  a mais ou dígito verificador errado. Esse aviso protege a **etiqueta** (a biblioteca recusa o
  código). Desde 2026-12-28 o EAN tem campo próprio (`variations.ean`, `UC-PCAD-44` e `UC-PEDIT-45`):
  o código inválido é recusado, e é ele que vai na nota fiscal; em branco, vale o SKU que já é um EAN.
  Falta a origem vazia.

#### CU-PROD-19 — Natureza fiscal (mercadoria × serviço) e campos da nota de serviço `[must]` 🟡 **parcial**

<!-- curado: pesquisa de concorrentes de comunicação visual 2026-10-20 + medição do código (Modules/NfeBrasil · Modules/NFSe) -->

*Dado* uma empresa que vende mercadoria e também serviço (gráfica, comunicação visual); *quando* abro
o cadastro de um produto; *então* vejo se ele é **mercadoria**, **serviço** ou **pendente**, e o
cadastro pede os dados da nota certa: NCM para mercadoria, item da LC 116 para serviço.

- **Por que importa:** pela Súmula 156 do STJ, o serviço gráfico personalizado e sob encomenda paga
  **ISS**; o impresso que vai ser revendido ou industrializado paga **ICMS** (LC 157/2016 e a cautelar da
  ADI 4389). Banner, placa, adesivo e sinalização caem no item **24.01** da LC 116, não no 13.05. A
  SEFAZ-SP já tratou esses itens como industrialização (ICMS). **Quem decide o enquadramento é o
  contador**, não o sistema. _(Fontes na [CAPTERRA-FICHA §11](CAPTERRA-FICHA.md); o mérito da ADI 4389 e
  a tese final do Tema 816 do STF não foram confirmados.)_
- **Hoje no oimpresso:**
  1. ✅ A natureza existe por produto: tabela `nfe_naturezas_produto` (`natureza` mercadoria · servico ·
     pendente, `codigo_servico` da LC 116, `fonte`, quem decidiu e quando), uma linha por produto
     (índice único `business_id + product_id`).
  2. ✅ Só o contador decide, com fonte (`UC-NFTR-32`, tela de Tributação). A NF-e recusa item de serviço
     (`UC-NFTR-31`).
  3. 🟡 A natureza aparece no **Editar** (`UC-PEDIT-14`): "Natureza fiscal: Serviço · item 24.01 da LC 116",
     "Mercadoria" ou "A decidir pelo contador", com o link para a Tributação. Produto de serviço não recebe
     o aviso de "sem NCM". O núcleo pede o dado ao NfeBrasil pelo gancho `getModuleData`, sem importá-lo.
     Ainda não aparece no **Novo produto** (produto novo não tem decisão) nem na ficha.
     - 🎨 **Proposta no protótipo (2026-10-22): o Novo produto mostra "A decidir pelo contador" e,
       ao salvar, marca a natureza como `pendente`** (`NaturezaFiscalService::marcarPendente`, que já
       existe), para nenhum serviço novo sair como mercadoria sem o contador ver. ⚠️ **Efeito medido
       no código (2026-10-22):** `pendente` fica do lado da mercadoria na separação da venda
       (`SeparacaoNotasDaVenda`) e **trava a NFS-e da venda** — `NfseController::parteServico`
       devolve `natureza_pendente`: *"o contador decide antes de faturar"*. Ou seja, com a proposta,
       a venda de um produto recém-cadastrado só emite a NFS-e depois da decisão do contador.
       Decisão [M]/[W] antes de virar código.
  4. ✅ **Na NFS-e da venda, o item da LC 116 sai do produto** desde a US-NFE-069 (#9727, 2026-10-21):
     a separação leva o `codigo_servico` de cada linha, e o `NfseController::parteServico` usa esse
     código; serviços com códigos diferentes na mesma venda são recusados (uma NFS-e leva um código só).
     O padrão da empresa (`nfse_provider_configs.lc116_codigo_default`) só vale quando o produto não tem
     código. _(Correção 2026-10-22: até a v1.0.13 este item dizia que o código vinha sempre do padrão da
     empresa — era verdade antes do #9727.)_ O protótipo mostra isso no quadro "Editar produto de
     serviço". O código de tributação nacional (`ctrib_nac`) só existe na emissão.
  5. 🔴 Código de tributação municipal e NBS não existem no código (o único `cTribMun` é um comentário em
     `SnNfseAdapter.php:209`).
- **No cadastro, o que muda:** mostrar a natureza e o item da LC 116 decididos pelo contador (só
  leitura para quem não tem `nfe.tributacao.manage`) e usar a natureza na regra do aviso
  (`CU-PROD-16`/`18`).
- ✅ **Decidido [W] (D-NATUREZA, 2026-10-06), mantido pela [M] em 2026-10-22:** a natureza é **uma por
  produto**, decidida pelo contador com a fonte; enquanto `pendente`, a NF-e sai pelo padrão da UF com
  aviso na Saúde fiscal (R-NFE-034). Se o mesmo item for serviço numa venda e mercadoria em outra
  (banner sob encomenda × banner para revenda), a empresa cadastra dois produtos, como no Bling e no
  Omie.
- ⚠️ **Reforma tributária (IBS/CBS), não medido:** fontes secundárias falam em `cClassTrib` errado
  quando derivado só do NCM, o que sustentaria uma **exceção por produto** (hoje a regra fica em
  `nfe_fiscal_rules`, por NCM). Conferir na NT 2025.002 oficial antes de virar caso.

#### CU-PROD-20 — Locais de armazenagem e endereço no estoque `[should]` 🎨 **só no protótipo** (2026-10-22)

<!-- curado: pedido [M] 2026-10-22 em comentário no protótipo do cadastro + medição do código (business_locations · variation_location_details · product_racks) -->

*Dado* uma empresa com mais de um local de estoque; *quando* cadastro ou edito um produto; *então*
digo em quais locais ele fica e **onde, dentro de cada local** (corredor, prateleira, nível, box), e
qual é o local padrão.

- **Origem:** pedido da [M] em 2026-10-22, num comentário no protótipo: *"Empresas podem ter mais de
  um local de estoque, e aqui não me possibilita informar em qual está, além de ter um campo de
  endereço, para poder descrever a localização do produto dentro de X estoque."*
- **No protótipo** (artefato do cadastro, Novo e Editar): seção Estoque, bloco "Locais de
  armazenagem", uma linha por local com Padrão (rádio), Local de estoque, Endereço no estoque e a
  quantidade; "+ Adicionar local de estoque"; total embaixo. Desde 2026-10-22 o endereço é
  prateleira, fileira e posição.
  - **Novo:** a quantidade é **Qtd. inicial**, digitada.
  - **Editar:** a quantidade é **Em estoque**, só leitura. Ela muda por compra, venda, ajuste ou
    transferência, nunca pelo cadastro (senão o estoque muda sem movimento registrado). Local com
    saldo não pode ser tirado; o botão de remover fica desligado.
- **O que o sistema já tem (medido em 2026-10-22, não é preciso inventar tabela):**
  1. O **local de estoque** é o local do negócio (`business_locations`). O saldo por local já existe
     em `variation_location_details`, e o produto já é ligado aos locais em `product_locations` (a
     seção "Locais do negócio" do cadastro).
  2. A **Qtd. inicial** por local é o estoque inicial que já existe (`CU-PROD-04` item 1,
     `OpeningStockController`), hoje numa tela separada.
  3. O **endereço dentro do local** já existe como prateleira, fileira e posição por local
     (`product_racks`: `rack`, `row`, `position`, com `location_id`). Aparece só quando a empresa liga
     `enable_racks`, `enable_row` ou `enable_position`. O `store()` e o `update()` gravam pelo campo
     `product_racks` (`ProductUtil::addRackDetails`); a ficha mostra (`CU-PROD-14`).
- **Decisões ([M] 2026-10-22):**
  1. ✅ **Local padrão = local sugerido.** O padrão é o local que aparece já preenchido na compra, na
     transferência e na separação; a pessoa pode trocar. A venda continua baixando do local onde ela
     é feita (`ProductUtil::decreaseProductQuantity` recebe o `location_id` da transação), então a
     regra de estoque não muda. Não havia decisão do [W] sobre isso: as regras de fluxo (ADR 0435,
     `fluxos-modelos.casos.md`, `FLUXOS-POR-TIPO-E-PORTE.md`) definem **quando** o material sai
     (venda, separação, etapa), e o local vem do próprio movimento. É como o Omie faz: o local de
     estoque marcado como padrão é sugerido no pedido de venda.
  2. ✅ **Endereço em três campos: prateleira, fileira e posição.** Reaproveita o que o sistema já
     guarda (`product_racks`) e permite ordenar a separação de pedidos. O protótipo já mostra os três
     campos. Os campos só aparecem quando a empresa liga `enable_racks`, `enable_row` e
     `enable_position`, como hoje.
  3. ✅ **As duas seções ficam.** "Locais do negócio" diz onde o produto é vendido; "Locais de
     armazenagem" diz onde ele fica guardado. Podem ser diferentes (por exemplo, guardado no
     depósito e vendido na loja).
- 🔶 **O que falta o [W] decidir para implementar — proposta de 2026-11-06.** Ficou fora da etapa 1 do
  cadastro (#10380). As três decisões da [M] acima seguem. Medido em 2026-11-06: o cadastro React ainda
  não mostra prateleira, fileira e posição (recebe `enableRacks`, mas nenhuma seção usa), e não existe
  coluna de local padrão (`products` não tem, e `product_locations` não tem marca de padrão). Faltam
  dois pontos, os dois de estoque:
  1. **A Qtd. inicial por local fica dentro do cadastro?** Se ficar, o `store()` passa a gravar estoque
     (exceção grande ao Non-Goal "NÃO modifica `store()`" do `Create.charter.md`, e REGRA MESTRE de
     estoque). **Proposta:** não. O cadastro grava locais, padrão e endereço; a quantidade entra pela
     tela de estoque inicial que já existe, aberta pelo botão "Salvar e adicionar estoque inicial"
     (`UC-PCAD-21`, PR próprio). No Editar a coluna segue só leitura ("Em estoque"), como a [M] decidiu.
  2. **Onde mora o local padrão.** **Proposta:** coluna nova `products.local_padrao_id` (nula, do mesmo
     negócio, um dos locais de armazenagem do produto). Quem lê, em PRs seguintes: a compra, a
     transferência e a separação, que já o sugerem preenchido. A venda não lê (baixa do local da venda),
     como a decisão 1 da [M].
  - **O que não precisa de decisão:** o endereço (prateleira, fileira e posição) usa o `product_racks`
    que já existe e o mesmo campo `product_racks` do envio, e aparece só com `enable_racks`,
    `enable_row` e `enable_position` ligados, como hoje.
  - **Se o [W] mergear o PR desta proposta, valem as duas propostas acima.** A implementação começa
    pelo endereço e pelo local padrão, sem tocar em saldo. Para mudar, basta comentar no PR.
- **Casos de uso:** ainda sem id. Estão no backlog do `Create.casos.md` e do `Edit.casos.md` e
  ganham id quando houver teste que os defenda (G-2).
- **No servidor (2026-11-09):** o [W] mergeou a proposta (#10544), então valem as duas propostas. Coluna
  `products.local_padrao_id`; o `store()` e o `update()` gravam o padrão e o endereço (`product_racks`)
  sem mexer em saldo e recusam local de outra empresa. Casos `UC-PCAD-22` e `UC-PEDIT-19`. O bloco
  "Locais de armazenagem" da tela vem no PR seguinte.
- **Na tela (2026-11-10):** o bloco "Locais de armazenagem" está no Novo e no Editar (#10628). No
  Editar entrou a coluna "Em estoque", só leitura, e o local gravado sai só sem saldo, como a [M]
  decidiu: o envio leva `product_racks_remover`, e o servidor confere o saldo de novo, apaga só o
  endereço e não mexe em quantidade. Caso `UC-PEDIT-21`.
- 🔶 **Quem edita os locais de armazenagem — proposta de 2026-11-11.** Pergunta do [F]: quem deveria
  mudar esse dado, o estoquista, o vendedor ou o administrador?
  - **Hoje (medido em 2026-11-11):** quem tem `product.update` edita os locais, junto com o resto do
    produto (nome, preço, impostos). O estoquista que só precisa acertar a prateleira teria de receber
    acesso a preço e imposto. O dado em si não é sensível (não é dado pessoal nem valor em dinheiro); o
    que pede controle é o acesso que vem junto com ele.
  - **Proposta:**
    1. **Permissão nova `product.armazenagem`**, "Editar locais de armazenagem do produto", na tela de
       papéis junto das de Produtos. Nasce sem ninguém, como `sell.aprovar_margem_baixa`: o
       administrador já passa por tudo, e cada empresa marca a permissão no papel do estoquista.
    2. **`product.update` continua bastando.** Quem já edita produto segue editando os locais; ninguém
       perde acesso no dia em que isto entrar.
    3. **Só com `product.armazenagem`, só os locais.** O Editar abre com o resto bloqueado e o bloco
       "Locais de armazenagem" liberado. O envio vai a uma rota própria, que grava só locais, endereço
       e local padrão (as mesmas regras de `UC-PEDIT-19` e `UC-PEDIT-21`, incluindo a de saldo) e ignora
       qualquer outro campo, mesmo que venha.
    4. **Histórico de quem mudou.** Hoje o log do produto (`inventory.product`) não guarda o local padrão,
       e o endereço fica em outra tabela (`product_racks`), sem log. A proposta registra no histórico
       cada troca de endereço, de local padrão e cada local tirado, com quem fez e quando.
    5. **O saldo segue só leitura para todos.** Estoque só muda por compra, venda, ajuste ou
       transferência.
  - **O vendedor** não recebe a permissão por padrão: ele usa o endereço para achar o produto, não
    decide onde guardar. Cada empresa pode dar, se quiser.
  - **Se o [W] mergear o PR desta proposta, vale a proposta** e a implementação vem num PR seguinte.
    Para mudar, basta comentar no PR.
  - **Valendo (2026-11-12):** o merge do #10765 foi autorizado pelo [F], não pelo [W] (registrado no PR).
  - **No servidor (2026-11-12):** permissão `product.armazenagem` na tela de papéis; rota
    `PATCH /products/{id}/armazenagem`, que grava só locais, endereço e local padrão; histórico
    `armazenagem_alterada` no log do produto, com o antes e o depois, também quando a mudança vem do
    Editar completo. Caso `UC-PEDIT-22`. A tela (Editar aberto só com o bloco liberado para quem tem só
    a permissão nova) vem no PR seguinte.
  - **Na tela (2026-11-12):** quem tem só `product.armazenagem` abre o Editar com o nome, o código e o
    bloco "Locais de armazenagem". **Mudança em relação à proposta:** o resto do produto não aparece,
    em vez de aparecer bloqueado, porque o Editar completo mostra preço de compra e de venda, e o
    servidor mandaria esses valores mesmo com os campos travados. Assim o servidor nem envia preço e
    imposto para quem não pode editá-los. Caso `UC-PEDIT-23`. Ainda falta o caminho até a tela: a lista e
    a ficha só mostram "Editar" para quem tem `product.update`.
  - **O caminho até a tela (2026-11-12):** para quem tem só `product.armazenagem`, o menu da linha e o
    painel da lista (`UC-PIDX-47`) e a ficha (`UC-PSHOW-08`) mostram "Locais de armazenagem" no lugar de
    "Editar", só em produto com estoque controlado.

#### CU-PROD-21 — Política de preço do produto `[should]` 🎨 **só no protótipo** (2026-10-22)

<!-- curado: regra da compra em Fluxos (RegrasCompra.php, fsm-regras.jsx) + receita da Fabricação (manufacturing-recipe.jsx) + US-PROD-030 + medição do código em 2026-10-22 -->

*Dado* um produto cujo custo muda quando a compra de um insumo é recebida; *quando* cadastro ou edito
o produto; *então* escolho o que acontece com o preço de venda dele: fica parado, acompanha o custo ou
volta para uma margem alvo.

- **Origem:** pedido do [W] em 2026-10-06 (US-PROD-030), textual: *"tem produto que deve ser sempre
  atualizado o preço a cada compra, ou modificação do item da composição. e tem produto que existe
  tabela de preço dos vendedores e o cliente não quer mudar o valor toda hora então ele escolhe manter
  desatualizado."* A regra da compra em Fluxos pergunta "Quais produtos seguem" e uma das respostas é
  "Política de preço do produto" (`app/Domain/Fsm/Modelos/RegrasCompra.php`, parâmetro `regraEm`). O
  protótipo de Fluxos anota: *"falta o campo no cadastro"* (`fluxos-modelos.casos.md`).
- **As três opções** (nomes do protótipo do [W]: receita da Fabricação, `manufacturing-recipe.jsx`, e
  regra da compra, `fsm-regras.jsx`):
  1. **Preço fixo — só a margem muda.**
  2. **Acompanha o custo — mantém o markup.**
  3. **Margem alvo — recalcula pelo custo**, com o campo **Margem alvo (%)**, que só aparece nessa
     opção.
- **Produto novo começa com Preço fixo.** É a resposta do [W] à pergunta 1 da US-PROD-030 (2026-10-06,
  "mantém o preço") e o padrão do protótipo (`{ tipo: "fixo" }`).
- **Quem decide o quê:** a **política do produto** diz quais produtos seguem a regra. A **regra da
  compra da empresa**, em Fluxos, diz o que acontece com eles: só recalcula o custo, propõe o preço
  novo para alguém aprovar, ou aplica o preço novo sozinho.
- **O que o sistema já tem (medido em 2026-10-22):**
  1. ✅ A regra da compra é aplicada no recebimento (US-COM-026, `AplicarCustoDoRecebimento`,
     2026-10-20), e o preço proposto vai para uma fila de aprovação no detalhe da compra (US-COM-028,
     `PropostasDePreco`, 2026-10-21).
  2. 🔴 Não existe coluna de política em `products` nem em `variations`, e o parâmetro `regraEm` ainda
     não é lido (comentário de `RegrasCompra.php`). Hoje a regra da compra vale para **todos** os
     produtos da empresa.
- **No protótipo** (artefato do cadastro, bloco Preço & Imposto): no **Novo**, "Política de preço" com
  Preço fixo; no **Editar**, o exemplo usa Margem alvo com 45%. A ajuda diz que a regra da compra em
  Fluxos decide se o preço novo entra sozinho ou vai para aprovação.
- **⚠️ O SPEC está atrás do fluxo:** a US-PROD-030 usa outros nomes (*mantém o preço · atualiza na
  hora · atualiza com confirmação*) e põe "com confirmação" no produto. Datas conferidas no git: o
  protótipo do [W] entrou no repositório em 2026-10-06 17:11 UTC (handoff 48, #8806) e o SPEC no mesmo
  dia, às 18:57 UTC (#8818). O que veio depois seguiu o protótipo: a ADR 0435 (2026-10-16, *"o fluxo
  do pedido segue o protótipo Fluxos e regras"*) e a regra da compra no código (2026-10-16 a 21), que
  pôs a escolha "propõe para aprovação" na empresa. Decidido pela [M] em 2026-10-22: **seguem os nomes
  de Fluxos e da Fabricação.** A US-PROD-030 precisa ser atualizada com esses nomes; não foi feito
  neste documento.
- **Ainda em aberto, sem presumir:** as outras respostas do [W] na US-PROD-030 (tabelas de preço,
  aviso na receita, vários níveis da composição) não falam dos três nomes novos; a migração do legado
  (`TEM_MARGEM_FIXA_CONTIBUICAO`) precisa ser refeita para eles.
- 🔶 **Para implementar — o que o protótipo do [W] já decide e o que falta (2026-11-06).** Ficou fora
  da etapa 1 do cadastro (#10380) porque precisa de coluna nova e mexe em valor (REGRA MESTRE de valor).
  - **Já decidido no protótipo do [W] e em Fluxos, sem pergunta nova:**
    1. **Os três nomes e o que cada um faz** (`produto-blade-forms.jsx`, `manufacturing-recipe.jsx`,
       `fsm-regras.jsx`). A conta que o protótipo faz no recebimento (`calcular`, `fsm-regras.jsx`),
       com custo anterior `cA`, custo novo `cN` e preço `P`:
       - **Preço fixo:** o preço fica `P`, só a margem muda.
       - **Acompanha o custo:** `P × cN ÷ cA`, que mantém o markup.
       - **Margem alvo:** `cN ÷ (1 − alvo/100)`. A margem é sobre o **preço de venda**, não markup sobre o
         custo.
       - Nas duas que mudam o preço, o valor é arredondado para cima na casa de 0,10 (`up10`).
    2. **Quem decide o quê.** A política do produto escolhe quais produtos seguem. A regra da compra em
       Fluxos (`RegrasCompra.php`, parâmetro `preco`) decide o resto: só recalcula o custo, propõe o
       preço novo para aprovação, ou aplica sozinho. Isso só vale quando "Quais produtos seguem" está em
       "Política de preço do produto" (`regraEm = produto`), que hoje ninguém lê.
    3. **Padrão Preço fixo** — resposta do [W] de 2026-10-06 na US-PROD-030 e o `{ tipo: "fixo" }` do
       protótipo.
  - **Escolha técnica (do Code, sem decisão do [W]):** coluna `politica_preco` em `products` (`fixo` ·
    `acompanha` · `margem`, padrão `fixo`) e `margem_alvo_pct`. Uma escolha por produto vale para todas
    as variações, como o método de custo (`UC-FLX-38`). O protótipo mostra o campo em dois lugares, no
    cadastro do produto e na receita da Fabricação (`manufacturing-recipe.jsx`). Como a receita fabrica
    um produto, os dois editam o mesmo valor, que fica no produto.
  - **Migração do legado — também já respondida pelo [W]** (US-PROD-030, pergunta 1, 2026-10-06): a flag
    `TEM_MARGEM_FIXA_CONTIBUICAO = S` (mantém a margem e sobe o preço) migra como Acompanha o custo;
    `N` e nulo migram como Preço fixo. Antes de ligar a migração, medir a flag numa base de cliente de
    comunicação visual. Com isso não sobra pergunta para o [W]: os quatro pontos estão respondidos.
  - **Antes de ligar** (REGRA MESTRE de valor): a implementação mostra o antes e o depois do preço numa
    compra de exemplo, conferido por dois caminhos, e só liga com a aprovação do [W].
- **Casos de uso:** `UC-PCAD-23` (`Create.casos.md`) e `UC-PEDIT-20` (`Edit.casos.md`).
- **Na tela e no servidor (2026-11-10), só a escolha:** colunas `products.politica_preco` (padrão
  `fixo`) e `margem_alvo_pct`; o `store()` e o `update()` gravam as duas, e o campo "Política de preço"
  entrou no card "Impostos e preços" do Novo e do Editar, com "Margem alvo (%)" só na opção Margem
  alvo. **Nenhum preço muda neste passo:** o recebimento da compra ainda não lê a política. Isso é o
  passo seguinte, que mexe em valor e liga só depois do antes e depois aprovado pelo [W]. Atenção para
  ele: o padrão da regra da compra em Fluxos já é `regraEm = produto`, então, quando o recebimento
  passar a ler a política, as empresas no padrão deixam de receber proposta de preço para todo produto
  que estiver em Preço fixo, que é o que todo produto existente tem hoje.
- **Decisão do [F] (2026-11-16) sobre o passo seguinte:** a compra segue o que o administrador
  escolheu na regra da compra em Fluxos ("Quais produtos seguem", parâmetro `regraEm`). Os produtos
  que já existem **não** são migrados: com "Política de preço do produto", o produto em Preço fixo
  deixa de receber proposta de preço, porque foi isso que o administrador escolheu. Quem quiser outro
  comportamento muda a regra em Fluxos ou a política do produto. Continua valendo a REGRA MESTRE: o
  recebimento só passa a ler a política depois do antes e depois de uma compra de exemplo, conferido
  por dois caminhos e aprovado pelo [W].
- **Recebimento construído e desligado (2026-11-18):** `AplicarCustoDoRecebimento` passa a ler a
  política de cada produto quando a regra da compra tem `regraEm = produto` **e** a empresa tem a chave
  `compraSeguePoliticaPreco` ligada. A conta fica em `PrecoPelaPolitica` (a do protótipo, com `up10`).
  A chave nasce desligada para todas as empresas, então nada muda até ela ser ligada. Conferido por
  três caminhos, no arranjo do teste (custo de 11,00 para 12,10 com imposto, preço 16,50, imposto 10%):
  Preço fixo 16,50 (só a margem muda, para 36,3636%), Acompanha o custo 18,20, Margem alvo de 40%
  20,20. Ligar a chave depende do antes e depois em produção aprovado pelo [W].

#### CU-PROD-22 — Card Produção: o roteiro do produto `[should]` 🎨 **só no protótipo** (2026-10-22)

<!-- curado: ADR 0436 item 3 · Producao/Roteiros/Index.casos.md (UC-PCROT-02) · medição do código em 2026-11-06 -->

*Dado* um produto que pode virar OS; *quando* abro o Editar; *então* vejo, só para ler, qual roteiro
de produção ele segue, e um link para a tela de Roteiros.

- **No protótipo** (`produto-blade-forms.jsx`, card "Produção", só no Editar): com roteiro, "Impressão
  digital + acabamento · 4 etapas" e "Ver o roteiro"; sem roteiro, "Sem roteiro próprio · usa as etapas
  de produção do modelo da empresa" e "Abrir Roteiros". Não aparece para composição nem para serviço.
- **O que o sistema já tem (medido em 2026-11-06):**
  1. ✅ A ligação produto → roteiro existe (`pcp_produto_roteiro`, por empresa) e é editada em Produção →
     Roteiros (`RoteirosController`).
  2. 🔴 **Sem roteiro, o produto não vira OS.** A ADR 0436 (item 3) diz que, sem roteiro, valem as
     etapas do modelo da empresa, mas isso ainda não existe: o contrato de hoje é o `UC-PCROT-02`
     ("produto sem roteiro não vira OS"). O texto do protótipo para o produto sem roteiro seria falso na
     tela.
- 🔶 **Decisão do [W] (proposta de 2026-11-06).** **Opções:** **(A)** o card entra já, só leitura, com o
  texto de hoje para o produto sem roteiro: "Sem roteiro: este produto não vira OS. Para gerar OS, ligue
  um roteiro em Produção → Roteiros"; quando a ADR 0436 item 3 entrar, o texto passa a ser o do
  protótipo. **(B)** primeiro implementar a ADR 0436 item 3 (a OS usa as etapas do modelo da empresa) e
  só depois pôr o card, com o texto do protótipo.
  - **Recomendação: (A).** O card ajuda já, porque mostra a quem cadastra por que o produto não vira OS,
    e não depende de mudar a criação da OS, que é do módulo Produção.
  - O card aparece só no Editar, só para empresa com o módulo Produção no pacote, e não aparece para
    composição nem para serviço, como no protótipo.
  - **Se o [W] mergear o PR desta proposta, vale (A)** e o card entra num PR seguinte. Para (B), basta
    comentar no PR.
- **Casos de uso:** ainda sem id; ganham id quando houver teste que os defenda (G-2).
- **Na tela (2026-11-09):** o [W] mergeou a proposta (#10545), então vale (A). O card entrou no Editar
  como `UC-PEDIT-18` (`Edit.casos.md`): prop deferida `producao` do `ProductController@edit`, componente
  `BlocoProducao.tsx`. O texto para o produto sem roteiro é o de (A), não o do protótipo.

### 6.2 Vertical comunicação visual (`CV`)

#### CV-01 — Produto/material precificado por m² 🟡 *criar*
1. Tipo de linha "material/m²" com `preco_custo_m2` · `preco_venda_m2` · `gramatura_g_m2` · `estoque_minimo_m2`.
2. `[V0]` Preço calculado `area_m2 = L × A × qtd` × `preço/m²` — **server-side authoritative** (frontend descartado).
3. `[reg]` Não tratar item por m² como produto de prateleira (qtd × preço fixo).
4. Cota técnica L×A exibida com componente `Dimension`.

#### CV-02 — Insumo consumível com baixa automática 🟡 *criar*
1. Insumo (bobina, tinta, ilhós) com unidade coerente (m², litro, unidade).
2. Baixa automática de insumo ao concluir produção + alerta de reposição (`estoque_minimo`).
3. `[V0]` Baixa por m² consumido não strippa decimal.

#### CV-03 — BOM de produção "desmonta peça por peça" 🟡 *criar*
1. Produto de produção com BOM (lona + tinta + ilhós + mão de obra) → **custo exato** → garante margem.
2. `[V0]` Custo do produto = Σ componentes; margem = (preço − custo)/preço, com dupla-confirmação.
3. Reusa `ProductBom` + integra ao cálculo de preço.

#### CV-04 — Acabamento como item adicional 🟡 *criar*
1. Acabamento (`comvis_acabamentos`) soma ao subtotal do item.
2. Preço de acabamento no cálculo authoritative (`OrcamentoCalculator`).

#### CV-05 — Preço autoritativo via `OrcamentoCalculator` (não digitado) 🟡 *criar*
1. `[V0]` A fonte de preço de comunicação visual é o `OrcamentoCalculator` server-side — o cadastro core **empresta o material**, não duplica a máquina de m².
2. `[T0]` Lookup de `Material` via Model com global scope (filtra business_id).
3. `[reg]` Observações livres redactadas (PII) antes de log/span.

#### CV-06 — Tipo de cálculo do material: m², metro linear, peça ou valor fixo 🟡 *estende CV-01*
1. O CV-01 só trata m². Nortgraf e shopVOX cobram também por metro linear e por peça.
2. Hoje: `comvis_materiais.unidade` aceita `m2` · `unidade` · `metro_linear`, e `cv_acabamentos.tipo`
   aceita `m_linear` · `unitario` · `m2` · `fixo` — o dado existe no módulo de Comunicação Visual, não no
   cadastro de produto.

#### CV-07 — Área mínima de cobrança 🟡 *criar no cadastro*
1. Peça de 0,1 m² é cobrada como o mínimo do material (Nortgraf).
2. Hoje: `cv_substratos.minimo_m2` existe no módulo de Comunicação Visual.

#### CV-08 — Largura útil da bobina ou chapa, com perda e emenda 🔴 *criar*
1. Calcgraf calcula aproveitamento de bobina e emendas; shopVOX configura a perda no material.
2. Hoje: nem `comvis_materiais` nem `cv_substratos` têm coluna de largura.

#### CV-09 — Material como variação do produto 🔴 *criar*
1. Um "Banner" com vários substratos (lona 440 g, lona 380 g, vinil) — cada material é uma variação
   (Nortgraf). O `CU-PROD-02` cobre só a grade tamanho × cor.

#### CV-10 — Serviço de instalação e de arte 🟡 *criar no cadastro*
1. Instalação com preço base + por m² + por km, e exigência de NR-35 em altura; arte como serviço
   (Everflow, GestãoClick). O `OF-04` é o equivalente da oficina.
2. Hoje: `cv_instalacoes_catalogo` existe no módulo de Comunicação Visual. Fiscalmente é serviço
   (`CU-PROD-19`).

#### CV-11 — Custo de máquina por hora 🔴 *criar no cadastro*
1. shopVOX tem fórmula de tempo de máquina. Hoje o custo de máquina previsto só existe no orçamento.

> ⚠️ **Fonte fraca, declarada:** Mubisys, Zênite e Calcgraf não têm central de ajuda pública; o que se
> sabe deles vem de páginas comerciais, assim como GestãoClick, Nortgraf e Everflow. Só o shopVOX tem
> ajuda aberta. Os CV-06…11 são ponto de partida — viram UC com teste só com sinal de cliente (ADR 0105).
> E seguem o `CV-05`: o cadastro **empresta** o material do módulo de Comunicação Visual, não duplica.

### 6.3 Vertical oficina (`OF`)

#### OF-01 — Peça com aplicação por veículo 🟡 *criar*
1. Peça grava **aplicação** (marca/modelo/ano) — ao lançar na OS, o sistema associa automaticamente ao veículo.
2. Filtro/busca de peça por aplicação (modelo+ano).
3. Placa exibida com componente `PlacaVeiculo`.

#### OF-02 — Código OEM + equivalências 🟡 *criar*
1. Peça com código **OEM** + lista de **equivalentes/similares**.
2. Busca por OEM retorna a peça e suas equivalências.

#### OF-03 — Fornecedor + cotação (melhor preço) 🟡 *criar* (❌ hoje ausente)
1. Peça com N fornecedores + cotação; **melhor preço destacado** no drawer.
2. `[V0]` Custo por fornecedor entra no cálculo de margem sob dupla-confirmação.
3. `insumos()` hoje retorna `fornecedor => null` (TODO) — CU-PROD-26/C18.

#### OF-04 — Serviço / mão de obra (tempo padrão) 🟡 *criar*
1. Tipo de item "serviço/mão de obra" com tempo padrão × valor/hora (`service_order_items.tipo='mao_obra'`).
2. `[V0]` Valor = tempo × valor/hora, sem inflar decimal.

#### OF-05 — Kit de serviço (revisão) 🟡 *criar*
1. Kit "revisão" = BOM de peças + serviços (óleo + filtro + mão de obra).
2. Expandir kit na OS baixa componentes e soma serviços.

### 6.4 Non-goals explícitos (por design, não regressão)

- ❌ Gerar SKU client-side (server confirma no `store()`).
- ❌ Modificar o método `store()` legacy neste escopo (é o refator C2/US-PROD-040 futuro).
- ❌ Variation builder / combo picker inline no Create (Wave 3 — hoje o legacy cobre).
- ❌ Multi-image gallery (1 imagem — paridade legacy).
- ❌ Duplicar a máquina de m² dentro do core — `OrcamentoCalculator` é a fonte (CV-05).
- ❌ Inventar campos de veículo/OEM/fornecedor sem ADR + sinal (ADR 0105).
- ❌ Confundir `Produto` (cadastro interno) com `Modules/ProductCatalogue` (catálogo público + QR).

---

## 7. Requisitos não-funcionais

> ⚙️ **derivado** — re-rodável dos `ux_targets` dos charters de `Pages/Produto/` + `OBSERVABILITY.md`. Alvo que mudar no charter manda aqui, não o contrário.

| Categoria | Alvo | Fonte |
|---|---|---|
| Performance | p95 first-paint < 800ms (Create/Index) · KPIs `defer` < 600ms · kardex `defer` < 600ms | charters |
| Compatibilidade | Cabe em 1280×1024 sem scroll horizontal (Larissa) · mobile usável | Create.charter |
| Confiabilidade | 0 erros JS console em smoke biz=1 · rollback via remover `X-Inertia` (cai no Blade) | RUNBOOK-create §5 |
| Segurança | Tier 0 `business_id` em tudo · 404 cross-tenant · `can:product.view` no `/unificado` (G-05) | ADR 0093 |
| **Valor/estoque (V0)** | **Dupla-confirmação (2 caminhos) + antes→depois + aprovação humana** em preço/custo/margem/multiplicador/valor-em-estoque · `num_uf` guard em todo campo monetário | proibicoes REGRA MESTRE |
| Governança | SPEC + `casos.md` ancoram todo teste (não-tautológico) · 8 charters `draft`→`live` com smoke | ADR 0094 §5 · US-PROD-020/023 |

---

## 8. Estratégia de qualidade e rollout

> ⚙️ **derivado** — re-rodável dos `casos.md` das telas + os gates de CI + a política de canary. Lane nova ou gate promovido a required invalida esta seção.

### 8.1 Testes
- **Pest Feature** em `tests/Feature/Produto/`: baseline por página (`Wave2CreateBaselineTest`, `Wave2CreateInertiaTest`), guards de multi-tenant, estruturais de página.
- **Suítes-alvo do SDD** (ancoradas no SPEC/`casos.md`): `ProdutoValorGuardTest` (`[V0]` — `num_uf`, multiplicador, valor-em-estoque, **dupla-confirmação**), `ProdutoKardexTest` (CU-PROD-11), `ProdutoTenantGuardTest` (CU-PROD-10), `ProdutoMaterialM2Test` (CV-01..05), `ProdutoPecaOficinaTest` (OF-01..05). Todo teste `[reg]` é **failing-first**.
- **Guards mecânicos de design:** `ds-guard.mjs` + `integrity-check.mjs` + PRE-MERGE-UI.
- **`casos-gate`** (US-PROD-020) trava UC crítico — elemento some → build vermelho.

### 8.2 Rollout canônico
1. Branch dual `X-Inertia` no controller — flag OFF = Blade legacy, zero impacto.
2. Baseline Pest ANTES de mudar comportamento (incluir `[V0]` guards).
3. Smoke **biz=1, NUNCA biz=4** ([ADR 0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md)).
4. `review.md` por tela → promover charter `draft`→`live` (US-PROD-023).
5. **Qualquer mudança Tier 0 valor/estoque** — dupla-confirmação + tabela antes→depois + aprovação Wagner **antes** de mergear.
6. Canary Wagner (biz=1) → habilitar ROTA LIVRE → monitor → remover Blade legacy.

---

## 9. Riscos e dívidas conhecidas

> 🖐 **curado** — foto datada dos gaps do [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) + os `[BACKLOG]` dos `casos.md`. Risco fechado não some sozinho daqui: some quando alguém curar.

| Item | Risco | Mitigação/Plano |
|---|---|---|
| **`num_uf` em preço/custo (mesmo vetor do incidente Sells ×100k)** | **Inflar valor/estoque em todo o ERP** (Produto alimenta Sells+Compras+Fiscal) | `[V0]` guard em todo campo monetário · dupla-confirmação · teste E2E ancorado no SPEC (G-04) |
| Multiplicador de tabela oco (`mult=1.00`) | Preço por tabela aparenta funcionar mas é 1:1 | ADR ARQ-0001 + dupla-confirmação (G-02 / CU-PROD-03) |
| Kardex fachada (grade 47) | Larissa não audita movimento de estoque na UI nova | Passar `movements` no render Inertia (G-01 / CU-PROD-11) |
| Valor/custo em estoque ausente | Sem visão de inventário; KPIs zerados | SPIKE de descoberta antes de codar (US-PROD-024 / CU-PROD-12) |
| 8 telas `draft`, 0 `live` | UI de produto inteira atrás de flag; `module-grade 71` mede telas que nem entraram em prod | Promover `draft`→`live` com smoke biz=1 (US-PROD-023) |
| Sem SPEC/`casos.md` até 2026-07 | Teste vira tautológico (proibicoes §5) | SPEC criado (G-04); `casos.md` = US-PROD-020 (pré-req dos testes de valor) |
| Verticais desconectadas do core | Banner não é cadastrável por m²; peça sem aplicação/OEM/fornecedor | Trilhas §10.2 (comvis) e §10.3 (oficina) — medir sinal (ADR 0105) |
| ~~`/products/unificado` sem `can:product.view`~~ — **não era gap** (corrigido 2026-09-21) | A tela **é gateada** no controller (`ProdutoUnificadoController:139`, `view` OU `create`) desde o #5733 (2026-08-13); middleware ali seria **mais estrito** e trancaria quem só tem `create`. Gap REAL, medido: o caminho `create`-only não tem cobertura de teste | #7583 removeu o TODO; cobertura = resíduo aberto |

---

## 10. Roadmap de evolução

> 🖐 **curado** — **[W] prioriza**; deriva das US pendentes do [SPEC.md](SPEC.md). A ordem é decisão do dono, não cálculo do agente — foto datada da prioridade de hoje.

> Diagnóstico (FICHA §10): o registro-mãe tem **cadastro/variação/import de nível de mercado** (61/100), mas é fraco nos **eixos de valor/estoque** (kardex fachada, multiplicador oco, valor-em-estoque ausente) e ainda **não expressa as duas verticais** nativamente. Priorização respeita [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md) — o heatmap Firebird e o mockup Cowork já são sinal.

### 10.1 Construção (engenharia — destrava o resto)

| ID | Melhoria | Motivação | Amarração |
|---|---|---|---|
| **C1** | Criar **`casos.md`** das telas críticas (Create, SellingPrices, StockHistory) + ligar ao `casos-gate` | Sem rede de casos, teste de valor vira tautológico | US-PROD-020 · pré-req de tudo |
| **C2** | **`[V0]` guard `num_uf`** unificado em todo campo monetário do form | Mesmo parser que inflou vendas ×100k | pré-req dos testes de valor |
| **C3** | Extrair **serviço de pricing autoritativo server-side** (custo/markup/multiplicador) reusando `OrcamentoCalculator` | Client hoje calcula; servidor confia no payload | pré-req de G-02/CV-01/OF-03 |
| **C4** | Promover as **8 telas `draft`→`live`** + `can:product.view` no `/unificado` | 0 telas em prod oficialmente | US-PROD-023 / G-05 |

### 10.2 Comunicação visual (perna forte de mercado, desconectada do core)

| ID | Melhoria | Pain/evidência | Amarração |
|---|---|---|---|
| **CV-a** | **Material por m² no cadastro core** (empresta `comvis_materiais`) | Banner não cadastrável por m² hoje | CV-01 · depende C3 |
| **CV-b** | **BOM "desmonta peça por peça"** (lona+tinta+ilhós+mão de obra) → margem exata | Líderes de gráfica fazem; garante margem | CV-03 · reusa `ProductBom` |
| **CV-c** | **Insumo consumível + baixa automática** (bobina/tinta/ilhós) + alerta | "Produção para por falta de material" | CV-02 |
| **CV-d** | Preço via `OrcamentoCalculator` (não digitado) | `OrcamentoCalculator` já é authoritative | CV-05 |

### 10.3 Oficina (peça + serviço — mockup Picker Mecânica pronto)

| ID | Melhoria | Pain/evidência | Amarração |
|---|---|---|---|
| **OF-a** | **Aplicação por veículo** na peça (marca/modelo/ano) | Sistemas de oficina gravam aplicação ao lançar na OS | OF-01 |
| **OF-b** | **OEM + equivalências** na peça | Busca por código original + similar | OF-02 |
| **OF-c** | **Fornecedor/cotação (melhor preço)** no drawer | `insumos()` retorna `fornecedor=null` (❌ único AUSENTE) | OF-03 · C18 |
| **OF-d** | **Serviço/mão de obra** (tempo padrão) como tipo de item | `service_order_items.tipo='mao_obra'` já existe | OF-04 |

### 10.4 Balcão / varejo (base já boa — refinos)

| ID | Melhoria | Amarração |
|---|---|---|
| **B1** | Kardex real na tela React | G-01 / CU-PROD-11 |
| **B2** | Multiplicador/markup por tabela | G-02 / CU-PROD-03 ⚠️ V0 |
| **B3** | Agregação valor/custo em estoque + custo médio (SPIKE primeiro) | G-03 / CU-PROD-12 ⚠️ V0 |
| **B4** | UI de BOM drag-drop + baixa-de-componente do kit | G-06 / CU-PROD-05 |

### 10.5 Sequência recomendada (ondas)

1. **Onda governança:** C1 (`casos.md`) + C2 (`num_uf` guard) — destrava testes de valor não-tautológicos.
2. **Onda estrutural:** C3 (pricing server-side) + C4 (charters `draft`→`live`) — base pra tudo.
3. **Onda kardex/valor:** B1 (kardex real) + B3 (valor em estoque, com SPIKE) — fecha as fachadas visíveis.
4. **Onda comvis:** CV-a + CV-b + CV-c — cadastro core passa a expressar comunicação visual.
5. **Onda oficina:** OF-a..OF-d — peça com aplicação/OEM/fornecedor + serviço.
6. **Paralelo:** B2 (multiplicador ⚠️ V0), B4 (BOM UI).

**Gate de entrada de cada item:** US no SPEC → CU/`casos.md` → Pest failing-first (`[V0]` onde toca valor) → implementação → gates visuais → smoke biz=1 → (se V0) dupla-confirmação + aprovação → canary.

### 10.6 Pendências de decisão

> 🖐 **curado** — foto datada; sai daqui quando a decisão entrar no caso de uso.

| Desde | O quê | Quem decide | Estado hoje |
|---|---|---|---|
| 2026-11-16 | Editores de **variação** (grade) e de **composição** (kit) no Novo e no Editar React | [F], combinado para 2026-11-17 | **Variação decidida em 2026-11-17** (abaixo), entra como `UC-PCAD-32`. **Composição espera a D2**: segue no formulário clássico |
| 2026-12-22 | **SKU com espaço ou com maiúscula diferente** (`abc ` × `abc` × `ABC`): é o mesmo SKU? O espaço no começo e no fim é cortado antes de gravar? | [W] | Sem regra escrita. A checagem de repetido (`validarSkuDigitado`, `UC-PCAD-34`) corta o espaço só para comparar; o SKU é gravado como chegou. Se `ABC` e `abc` contam como iguais depende da collation da coluna `products.sku`, que não foi medida. Levantado na revisão de QA do cadastro (caso QA-11) |
| 2026-12-22 | **Validade 0 ou negativa** ("Expira em" do `UC-PCAD-12`): aceitar, recusar, ou tratar 0 como "sem validade"? | [W] | Sem regra escrita. O `store()` grava o número que vier (passa pelo `num_uf`), sem limite. Levantado na revisão de QA (caso QA-42) |
| 2026-12-22 | **Alerta de estoque negativo ou com casas decimais**: o alerta de quantidade pode ser abaixo de zero? Pode ser fracionado (ex.: 0,5 kg)? | [W] | Sem regra escrita. O `store()` grava o que vier (passa pelo `num_uf`), e a lista de estoque baixo compara `saldo <= alerta`. Decimal parece necessário para unidade fracionada; negativo não tem uso conhecido. Levantado na revisão de QA (caso QA-49) |

**Decisão do [F] em 2026-11-17 — variação (grade):**

1. O nome da variação vem do **modelo da empresa** (Cadastros → Variações), como no Blade. Texto livre, como no protótipo, deixaria "Cor" e "cor" como coisas diferentes.
2. **Uma variação por produto**, como no protótipo. No sistema, duas variações não cruzam (Cor × Tamanho): viram listas independentes. O Editar continua mostrando os produtos antigos que têm mais de uma.
3. Primeiro o **Novo**; o Editar entra quando estiver decidido onde fica o preço na edição nova.

**Decisão do [F] em 2026-11-17 — composição (kit) espera a D2.** O cadastro guarda a composição no próprio produto (`combo_variations`, que a venda usa para baixar os itens do kit); a Fabricação guarda a receita em `mfg_recipes` (que a ordem de produção consome); e o núcleo tem `product_bom`, sem tela, que as vendas com produção usam para reservar e baixar. A **D2** da [proposta Fabricação × Produção](../../decisions/proposals/2026-10-09-fabricacao-vs-producao-decisao-w.md), aceita pelo [W] em 2026-10-13, fez de `product_bom` a fonte única, mas ainda não está no código (o Manufacturing não cita `product_bom`). Um editor de composição no Novo agora gravaria em `combo_variations` e alimentaria a fonte que a D2 aposenta, deixando o cadastro e a Fabricação mostrarem composições diferentes. Por isso o editor de composição só entra quando a D2 for feita, gravando no mesmo lugar que a Fabricação lê. Quando entrar, mantém a **unidade por item**, como no Blade.

---

## 11. Referências

> ⚙️ **derivado** — só ponteiros. Link que apodrecer aqui é bug de manutenção, não dívida de conteúdo (foi o caso do `SDD-tela-vendas-FINAL-v1.2.md`, corrigido em 2026-07-26).

- **Specs e operacional:** [SPEC.md](SPEC.md) (US-PROD-020..026) · [BRIEFING.md](BRIEFING.md) · [UI-CATALOG.md](UI-CATALOG.md) · RUNBOOKs `_telas/RUNBOOK-produto-{index,create,edit,show,selling-prices,stock-history,bulk-edit}.md`
- **Benchmark de capacidade:** [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) (61/100, gaps G-01..G-06) · [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) (✅6/🟡11/❌1)
- **Mockup Cowork / gap vertical:** [produtos-gap.md](produtos-gap.md) (Picker Mecânica) · [produto-index-setor-matrix.md](_telas/produto-index-setor-matrix.md)
- **Charters (contrato por página):** `resources/js/Pages/Produto/*.charter.md`
- **Fronteira verticais:** `Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php` + `Entities/{Material,Substrato,Acabamento}.php` (`comvis_materiais`, preço por m²) · `Modules/OficinaAuto/Entities/ServiceOrderItem.php` (`tipo peca|mao_obra|servico_terceiro`)
- **Design system:** DS v6 handoff (`colors_and_type.css`, componentes `Dimension`/`RegistrationMark`/`ProofFrame`/`ProofStrip`/`PlacaVeiculo`) · [Constituição UI v2 · UI-0013](../_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md) · [PT-01 Lista](../_DesignSystem/padroes-tela/PT-01-Lista.md) · [PRE-MERGE-UI](../_DesignSystem/PRE-MERGE-UI.md)
- **ADRs centrais:** [0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) Tier 0 · [0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) MWART · [0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) modular por vertical · [0190](../../decisions/0190-primary-button-roxo-universal-295.md) roxo · [ARQ-0001 produto](adr/arq/0001-selling-price-multiplier.md) multiplicador (proposed)
- **Estado-da-arte (mercado, §0/§1.0):** sistemas de gráfica com preço automático por m² + "desmonta peça por peça" (calcgraf.com.br, alfanetworks.com.br) · sistemas de oficina com aplicação por veículo + OEM + fornecedor + mão de obra (oficinaintegrada.com.br, gestaoclick.com.br)
- **Documento-modelo:** [SDD-TEMPLATE.md](../_DesignSystem/SDD-TEMPLATE.md) — extraído deste SDD (2026-07-26). Os casos de uso soltos de Sells (`CASOS-USO-CREATE-VENDA.md`, `CASOS-USO-PIPELINE-VENDAS.md`) estão **fora** da taxonomia [ADR 0345](../../decisions/0345-topicos-vivos-aprendizado-por-critica-revisada.md) — nenhum gate os enxerga; migrar pro §6 de um SDD/Sells é dívida aberta.

---

**Histórico:**

- 2026-12-28 — **`CU-PROD-18` e `AR-PROD-010`: o EAN ganha campo próprio** (`UC-PCAD-44`, `UC-PEDIT-45`), gravado por variação e usado na nota fiscal, na busca e no "Consultar produto" da Venda V3. O EAN ganha um "Bipar" próprio, e o do SKU continua. Preço e estoque não mudam. [L+C]
- 2026-11-18 — **`CU-PROD-21`: o recebimento da compra lê a política, atrás da chave `compraSeguePoliticaPreco`, desligada.** Nada muda até o [W] aprovar o antes e depois e a chave ser ligada. [F+C]
- 2026-11-17 — **Decisões do [F] sobre os editores (§10.6):** variação com o modelo da empresa, uma por produto, primeiro no Novo (`UC-PCAD-32`); composição espera a D2 (`product_bom` como fonte única). [F+C]
- 2026-11-16 — **`CU-PROD-21`: a compra segue a regra do administrador em Fluxos** (`regraEm`), sem migrar os produtos existentes; ligar ainda depende do antes e depois aprovado pelo [W]. Pendência registrada em §10.6: editores de variação e composição, a decidir pelo [F] em 2026-11-17. [F+C]
- 2026-11-11 — **`CU-PROD-20`: proposta de quem edita os locais de armazenagem** (v1.0.18): permissão nova `product.armazenagem` só para os locais, sem dar acesso a preço e imposto; `product.update` continua bastando; rota própria que grava só os locais; histórico de quem mudou. Vale se o [W] mergear o PR. Pergunta do [F]. [F+C]
- 2026-10-22 — **`CU-PROD-21`: política de preço do produto** (v1.0.17): três opções com os nomes de Fluxos e da Fabricação (Preço fixo · Acompanha o custo · Margem alvo), produto novo com Preço fixo, só no protótipo. Registrado que a US-PROD-030 usa outros nomes e ficou atrás do fluxo decidido depois (ADR 0435 e regra da compra no código). [M+C]
- 2026-10-27 — **Estoque mínimo: o comprador e o cálculo** (v1.0.16), a partir do comentário do [W] no #9930: `CU-PROD-04` item 2 passa a dizer que o item abaixo do mínimo já aparece na lista Necessidade de compra (US-COM-030, #9878), que falta gerar a requisição ou a cotação dali (US-COM-031), e como calcular o mínimo (consumo médio × prazo total de reposição, com margem de segurança proposta). Registra o que falta para o sistema sugerir o mínimo e o conflito com o "Pedir até" do MRP. Texto sobreposto com autorização da [M]. Na mesma versão, revisão da [M] a partir de um caso do [L]: o **estoque máximo volta, opcional por produto**, como teto da compra (barra de pouco giro enferruja parada); substitui a decisão de 2026-10-22 de não ter máximo. [F+C] [M+C]
- 2026-10-22 — **Decisões da [M] sobre as pendências de fluxo** (v1.0.15): sem "Estoque máximo"; a requisição segue até o mínimo (`CU-PROD-04` item 2). Natureza uma por produto, mantendo a D-NATUREZA do [W] (`CU-PROD-19`). Roteiro de produção segue a ADR 0436 do [W] (item 3): sem roteiro no produto, a OS usa as etapas de produção do modelo da empresa; o protótipo mostra isso no card Produção. ⚠️ Ainda não funciona: a OS por item (US-PCP-026, #9641) não tem esse padrão, e hoje produto sem roteiro não vira OS (`UC-PCROT-02`). [M+C]
- 2026-10-22 — **Três pendências das regras de fluxo registradas** (v1.0.14): natureza "a decidir" no Novo produto (`CU-PROD-19` item 3, proposta; trava a NFS-e da venda até o contador decidir), item da LC 116 do produto na NFS-e (`CU-PROD-19` item 4, corrigido: já funciona desde o #9727) e estoque mínimo e máximo (`CU-PROD-04` item 2; a requisição pelo mínimo já existe na US-COM-027, o máximo é proposta). [M+C]
- 2026-10-22 — **`CU-PROD-20`: local padrão decidido pela [M]** (v1.0.13): é o local sugerido na compra, na transferência e na separação; a venda continua baixando do local da venda. O protótipo foi revisado contra as regras de fluxo e ganhou o Método de custo (UC-FLX-38) e os campos que a tela real já tem (Venda com imposto, Não está à venda, Expira em, Garantia). [M+C]
- 2026-10-22 — **`CU-PROD-20`: duas decisões da [M]** (v1.0.12): endereço em prateleira, fileira e posição (`product_racks`); as duas seções de locais ficam. O local padrão segue em aberto: não há decisão [W] registrada, e a venda baixa do local da venda. [M+C]
- 2026-10-22 — **§6.1 ganha o `CU-PROD-20`** (v1.0.11): locais de armazenagem e endereço no estoque, pedido da [M] no protótipo. Só no protótipo; três decisões abertas antes de virar código (local padrão × baixa pelo local da venda, endereço em um texto × três campos, seção repetida). [M+C]
- 2026-10-21 — **`CU-PROD-18` ganha o aviso de EAN** (v1.0.10): `UC-PCAD-17` e `UC-PEDIT-15`. O aviso protege a etiqueta; a nota fiscal não usa o EAN hoje. [M+C]
- 2026-10-21 — **`CU-PROD-19` item 3 passa de 🔴 a 🟡** (v1.0.9): o Editar mostra a natureza fiscal decidida pelo contador (`UC-PEDIT-14`) e o aviso de NCM deixa de aparecer para produto de serviço. Falta: Novo produto, ficha, e o item da LC 116 por produto na NFS-e (item 4). [M+C]
- 2026-10-20 — **§6.1 ganha `CU-PROD-16`, `CU-PROD-17` e `CU-PROD-18`** (v1.0.8): dados fiscais para nota, peso e dimensões, aviso de pendência fiscal. Origem: benchmark de concorrentes da tela de cadastro (Bling, Tiny/Olist, Conta Azul, Omie, Shopify), registrado também na [CAPTERRA-FICHA §11](CAPTERRA-FICHA.md). Mesmo dia: [M] decidiu que o NCM entra no cadastro; pesquisa refeita com ERPs de comunicação visual, que trouxe `CU-PROD-19` (natureza mercadoria × serviço) e `CV-06`…`CV-11`. Nenhum UC novo em `casos.md` ainda. [M+C]
- 2026-07-27 — **Badge de proveniência nas 12 seções** (v1.0.6). Fecha a dívida que o próprio exemplar criou ao virar template: o [SDD-TEMPLATE.md](../_DesignSystem/SDD-TEMPLATE.md), extraído daqui em 2026-07-26, passou a exigir badge por seção e este documento tinha **zero** (medido: `grep -cE "⚙️|🖐"` → 0). Badges atribuídos **pela tabela do template**, não por julgamento. Mudança de forma: nenhum CU/fluxo/risco/roadmap tocado. [CC]
- 2026-07-26 (3ª corrida `sdd-from-source`, tela `Produto/Index`) — **§5.3 novo `F8` (lista do catálogo) + §6.1 novo `CU-PROD-15` (consultar o catálogo)**, derivados por triangulação React + Blade + Delphi ([ADR 0351](../../decisions/0351-sdd-from-source.md)). Particularidade do alvo: a "Blade legada" é o **outro branch do mesmo método** `index()` — a paridade é comparação interna do controller. **Achado principal:** a lista React entrega `price`/`cost`/`margin` de todo o catálogo **sem consultar permissão**, enquanto a própria lista Blade gateia as duas colunas com `@can` (`index.blade.php:287,294`) e o Delphi faz o campo sumir (`AR-PROD-015`) — mesmo furo do `CU-PROD-14.1`, agora em lote. **Achado de alcance:** `limit(200)` sem paginação com o KPI anunciando o total (perda silenciosa). **Achado de arquitetura:** `App\Product` **não tem global scope** (`addGlobalScope` = 0) — todo o isolamento do módulo é `where` manual repetido, o que reclassifica o §3.1 (ver ⚠️ abaixo). Trio fechado em [`Index.casos.md`](../../../resources/js/Pages/Produto/Index.casos.md) + `ProdutoIndexContratoTest` (failing-first, lane `Estoque · MySQL`). Nenhum UC ✅ — veredito é da lane. [CC]
  > ⚠️ **Pendência de reconciliação do §3.1 (decisão [W]):** o §3.1 afirma *"`business_id` global scope em `App\Product`"*. Medido nesta corrida: **0** ocorrências de `addGlobalScope` em `app/Product.php` (o model `extends Model` e usa só `LogsActivity`). O §6.1 `CU-PROD-10` já registrou a versão honesta em 2026-07-15 (*"✅ hoje por validação explícita, não por global scope"*) — o §3.1 ficou stale. **Não editei o §3 nesta corrida** (é seção de governança, fora do escopo de escrita do agent); fica proposto pro [W].
- 2026-07-17 (tarde) — **§4.2: decisão [W] Opção A registrada** (aprovada no [PR #4446](https://github.com/wagnerra23/oimpresso.com/pull/4446)). Os 3 campos Custo/Margem/Valor ficam na **aba geral**; a decomposição (Formação de Preço) fica fora. Flip "pendente → decidido"; as 4 guardas viram contrato de desenho. Implementação = US-PROD-023 via trio. [CC]
- 2026-07-17 — **§4.2 nova: padrão do tri-campo Custo/Margem/Valor + progressive disclosure da Formação de Preço** (pergunta [F] sobre usabilidade da aba geral). Evidência de mercado (17 concorrentes BR+global, binding do tri-campo + progressive disclosure UX/NN·g) cruzada com **medição datada** em 5 bases de cliente reais: **0 de 5.559 produtos** de comunicação visual usam a formação avançada (17/07). Distinção-chave registrada: **margem simples** (derivada, visível) ≠ **markup composto** (decomposição, separado). Cada recomendação de mercado vem com **premissa checada** (⚠️ lápide 2026-07-16 "importar solução sem checar se o problema é nosso"). Correção: a hipótese "avançado assusta" **não tem base** — NN/g fundamenta em frequência, não medo. **Evidência pra decisão [W] pendente** (fronteira aba geral × Formação de Preço), não regra decidida. Sem teste. [CC]
- 2026-07-10 — SDD v1.0.0 criado com referência no SDD de Vendas, especializado para o cadastro de produto e as duas verticais do oimpresso (comunicação visual + oficina). Fontes cruzadas: código real + CAPTERRA (61/100) + mockup Cowork + estado-da-arte de mercado. [CC]
