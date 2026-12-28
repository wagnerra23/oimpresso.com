---
module: Vestuario
version: "1.0"
last_updated: "2026-11-12"
owner: wagner
status: ativo
status_detalhe: "live em produção via ROTA LIVRE biz=4 desde 2024-Q1"
piloto: ROTA LIVRE — LARISSA COMERCIO DE ARTIGOS DO VESTUARIO LTDA - ME
piloto_inicio: 2024-Q1
cnae_principal: "4781-4/00"
related_adrs:
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0093-multi-tenant-isolation-tier-0
  - 0035-stack-ai-canonica-wagner-2026-04-26
  - 0066-format-date-shift-3h-preservado-legacy-clientes
  - 0089-capterra-driven-module-evolution
  - 0105-cliente-como-sinal-guiar-sem-mandar
---
<!-- schema-allowlist: US-VEST-* vivem sob "## 3. Capacidades em produção" e "## 4. Capacidades faltantes" (separação prod-vs-backlog deste módulo); headings não casam o gate "User stories" mas o conteúdo US existe e é canônico -->
<!-- pii-allowlist: o único CNPJ literal do arquivo (seção 2 cliente piloto) foi trocado pelo CNPJ fake canônico 11.222.333/0001-81 -->

# Especificação funcional — Modules/Vestuario

> Convenção do ID: `US-VEST-NNN` para user stories, `R-VEST-NNN` para regras Gherkin.
> Campo `Implementado em` linka com Page React (`resources/js/Pages/...`) ou Controller core UltimatePOS quando capacidade já existe no núcleo.

> **Duas camadas neste módulo.** As US 001 a 009 (§3) descrevem o que a ROTA LIVRE usa há 2+ anos pelo **núcleo** (UltimatePOS + `Modules/{Financeiro, NfeBrasil}`). A pasta `Modules/Vestuario/` existe desde 2026-05 e guarda o que é só do vertical: etiqueta (US-VEST-020), curva de compra (US-VEST-031) e remarcação (US-VEST-032). As rotas do módulo exigem o pacote `vestuario_module` da empresa (`Modules/Vestuario/Http/Middleware/VestuarioLiberado.php`). Ver ADR 0121 §P7.

## 1. Visão

Módulo vertical pra **lojas de vestuário/moda brasileiras** (CNAE 4781-4/00). Cobre o ciclo completo balcão+ecommerce+estoque-por-tamanho-cor-estação+troca-CDC+comissão-vendedor+fidelidade+sazonalidade.

## 2. Cliente piloto — ROTA LIVRE

| Campo | Valor |
|-------|-------|
| Razão social | LARISSA COMERCIO DE ARTIGOS DO VESTUARIO LTDA - ME |
| CNPJ | 11.222.333/0001-81 <!-- pii-allowlist: CNPJ fake canônico (era PII real do cliente piloto ROTA LIVRE) --> |
| Endereço único | BL0001 "ROTA LIVRE" — Termas do Gravatal, Gravatal/SC, CEP 88735-0 |
| Telefone | (48) 3626-XXXX <!-- redactado — PII cliente real (ROTA LIVRE) --> |
| Timezone | `America/Sao_Paulo` |
| `business_id` | 4 |
| Volume operacional | 17.251+ vendas (~99% do sistema novo Laravel) |
| Primeira venda | 2021-05-13 |
| Cadastro | 2021-02-01 |
| Operadora principal | Dona da loja (role `Admin#4`) |
| Auxiliares | Vendedor de balcão (Vendas#4), operador de caixa (Caixa#4) |

**Sensibilidades operacionais documentadas** ([`memory/reference/cliente-rotalivre.md`](../../reference/cliente-rotalivre.md)):

1. **Horários decorados com shift +3h** ([ADR 0066](../../decisions/0066-format-date-shift-3h-preservado-legacy-clientes.md)) — qualquer correção visual de datetime quebra percepção. NÃO mexer.
2. **`transaction_date` retroativo é fluxo normal** — Larissa registra balcão em lote no fim do dia. Não tentar "corrigir" por algoritmo.
3. **Monitor 1280px** — telas com 21+ colunas inutilizam. DataTables sempre com `columnDefs` escondendo colunas opcionais.
4. **Role custom precisa `location.4` explícita** — `default_location` é pré-requisito da busca de produto em `/sells/create`.
5. **Operação de vestuário real**: pico 14h-17h SP, "Cliente Balcão" + clientes pessoa física identificados pelo nome, 2 esquemas de invoice convivendo (`2026/NNNN` + `17NNN`).

## 3. Capacidades em produção (validadas em ROTA LIVRE 2 anos)

> Estas US descrevem o que **já funciona em prod**. Marcadas `live` no título e `status: done` na linha de metadados (é essa linha que os lints e o MCP leem). Implementação via núcleo UltimatePOS + módulos compartilhados; nenhuma delas tem teste que declare `@covers-us` (dívida que o anchor-lint registra).

### US-VEST-001 · Cadastro de produto com variações tamanho + cor `live`

> status: done · type: story
> **Área:** Catalog
> **Implementado em:** [`app/Variation.php`](../../../app/Variation.php) · [`app/ProductVariation.php`](../../../app/ProductVariation.php) · [`app/VariationTemplate.php`](../../../app/VariationTemplate.php) · [`app/Http/Controllers/VariationTemplateController.php`](../../../app/Http/Controllers/VariationTemplateController.php) · tela `/products` em Inertia (`ProductController`)

**Como** Larissa-Admin
**Quero** cadastrar SKU "Camiseta Básica Algodão" com matriz tamanho (PP/P/M/G/GG) × cor (preta/branca/azul) gerando 15 variations
**Para** controlar estoque por combinação tamanho+cor sem criar 15 produtos separados

**Definition of Done:** (em prod)
- [x] Modelo `Variation` filho de `ProductVariation` (parent) com SKU+sub_sku independentes
- [x] `VariationTemplate` reutilizável (ex: "tamanhos PP-GG", "cores básicas") por business
- [x] `VariationLocationDetails` mantém estoque por (variation_id, location_id) — multi-location
- [x] DataTables produtos com filtro por variação, cor, tamanho — locale pt-BR
- [x] Multi-tenant: scope `business_id` em `Product`, `Variation`, `VariationTemplate`

### US-VEST-002 · Venda balcão (PDV) com leitor de código de barras `live`

> status: done · type: story
> **Área:** POS
> **Rota:** `GET /pos/create`
> **Implementado em:** [`app/Http/Controllers/SellPosController.php`](../../../app/Http/Controllers/SellPosController.php) · tela Inertia Sells/Create

**Como** vendedor de balcão
**Quero** abrir POS, bipar código de barras da etiqueta, escolher tamanho+cor da peça, finalizar com cartão/dinheiro/pix
**Para** atender cliente balcão em ≤30 segundos sem digitação

**Definition of Done:** (em prod)
- [x] `default_location` da role pré-seleciona BL0001
- [x] Busca produto por `sub_sku` (código de barras) ou nome
- [x] Múltiplos meios de pagamento na mesma venda (split tender)
- [x] Estoque deduzido em tempo real por `(variation_id, location_id)`
- [x] Impressão recibo direto sem preview

### US-VEST-003 · Emissão de NFC-e modelo 65 a partir do POS `live (parcial — biz=4 não usa hoje, mas infra existe)`

> status: done · type: story
> **Área:** Fiscal
> **Implementado em:** [`Modules/NfeBrasil/`](../../../Modules/NfeBrasil/) — ver [SPEC NfeBrasil §US-NFE-002](../NfeBrasil/SPEC.md)

**Status real ROTA LIVRE 2026-05:** infra pronta, ROTA LIVRE ainda **não emite NFC-e regularmente** (operação caixa em SC tem regime particular). Pendente discovery: regime tributário de Larissa (MEI? Simples? estoque equivalente a CMV declarado?). Bloqueador comercial, não técnico.

### US-VEST-004 · Histórico de vendas com filtros (cliente, período, vendedor) `live`

> status: done · type: story
> **Área:** Reports
> **Rota:** `GET /sells`
> **Implementado em:** [`app/Http/Controllers/SellController.php`](../../../app/Http/Controllers/SellController.php) — tela Inertia Sells/Index

**Como** Larissa-Admin
**Quero** listar vendas filtrando por data, cliente, status pagamento, vendedor
**Para** auditar fechamento mensal e responder dúvida de cliente (ex: "comprei dia 15, qual valor?")

**Definition of Done:** (em prod)
- [x] Lista com colunas opcionais escondidas por padrão (monitor 1280px da operadora); a regra vem do tempo do DataTables Blade
- [x] Locale pt-BR DataTables (`public/locale/datatables/pt-BR.json`)
- [x] Coluna `transaction_date` aceita retroativo (Larissa registra em lote)
- [x] Export CSV com escape correto de PT-BR
- [x] Multi-tenant scopado por `business_id`

### US-VEST-005 · Estoque por localização (matriz tamanho × cor × loja) `live`

> status: done · type: story
> **Área:** Stock
> **Implementado em:** [`app/VariationLocationDetails.php`](../../../app/VariationLocationDetails.php) · tela `/products` (Inertia)

**Como** Larissa-Admin
**Quero** ver tabela "Camiseta Básica" com 15 linhas (5 tamanhos × 3 cores) mostrando qty disponível em BL0001
**Para** decidir o que repor antes da próxima compra

**Definition of Done:** (em prod)
- [x] Tabela `variation_location_details` com qty_available indexed por (variation_id, location_id)
- [x] Movimentações via `Transaction::sell|purchase|opening_stock` ajustam automaticamente
- [x] `OpeningStock` permite carga inicial sem afetar `purchase`/`sell` históricos

### US-VEST-006 · Compra (purchase) com fornecedor + recebimento `live`

> status: done · type: story
> **Área:** Purchases
> **Implementado em:** [`app/Http/Controllers/PurchaseController.php`](../../../app/Http/Controllers/PurchaseController.php)

**Como** Larissa-Admin
**Quero** registrar compra de fornecedor "Confecção XYZ" com 50 peças (5 tam × 2 cor × 5un cada) entrando em BL0001
**Para** ter estoque atualizado e rastrear contas a pagar

**Definition of Done:** (em prod)
- [x] Validação do fornecedor dentro da ação `store` do `PurchaseController` (não há FormRequest)
- [x] Linha de purchase grava por (variation_id, qty, unit_cost)
- [x] Atualiza estoque + cria payable em `Modules/Financeiro` (via Observer Transaction)
- [x] Custo médio ponderado calculado em `Variation::default_purchase_price`

### US-VEST-007 · Conta a receber (boleto Asaas) e a pagar `live`

> status: done · type: story
> **Área:** Financeiro
> **Implementado em:** [`Modules/Financeiro/`](../../../Modules/Financeiro/) · [`Modules/RecurringBilling/`](../../../Modules/RecurringBilling/) — ver [SPEC RecurringBilling §US-RB-044](../RecurringBilling/SPEC.md)

ROTA LIVRE usa Asaas como adapter de boleto + extrato (Inter PJ planejado em US-RB-045..047). NFe automática boleto-pago é diferencial cross-vertical (US-RB-044, hoje pronta server-side).

### US-VEST-008 · Múltiplos schemes de invoice convivendo (`2026/NNNN` + `17NNN`) `live`

> status: done · type: story
> **Área:** Invoice numbering
> **Implementado em:** [`app/Http/Controllers/InvoiceSchemeController.php`](../../../app/Http/Controllers/InvoiceSchemeController.php) · tabela `invoice_schemes`

**Como** Larissa-Admin
**Quero** rodar 2 schemes em paralelo (legacy `17NNN` antigo + `2026/NNNN` novo)
**Para** não quebrar referência cruzada com ERPs/contadores antigos

**Definition of Done:** (em prod)
- [x] Vários `invoice_schemes` por business (UltimatePOS core)
- [x] Default scheme por location/role configurável
- [x] Rebuild de número em transferência interna funciona

### US-VEST-009 · Sidebar/topnav adaptado por monitor 1280px `live`

> status: done · type: story
> **Área:** UX
> **Implementado em:** [`app/Utils/Util.php`](../../../app/Utils/Util.php) (`format_date` com o shift) · [`public/locale/datatables/pt-BR.json`](../../../public/locale/datatables/pt-BR.json) — o `DataController` do módulo só monta menu e permissões; o ajuste de 1280px não tem um arquivo dono

**Definition of Done (em prod, em forma genérica):**
- [x] Locale pt-BR DataTables global
- [x] CSS responsivo monitor 1280px (testado pela operadora)
- [x] Customização `format_date` shift +3h preservada (ADR 0066)

## 4. Capacidades faltantes (gaps específicos vestuário) — backlog priorizado

> Tudo aqui é **gap real** identificado vs concorrentes verticais (Linx Microvix, ProMoz, Vendizap, Bling Loja). Origem: análise comparativa estado-da-arte 2026-Q2.

### US-VEST-020 · Etiqueta/código de barras com tamanho+cor (impressão térmica) `p0`

> owner: — · priority: p0 · estimate: 12h · status: done · type: story
> blocked_by: —
> **Implementado em:** `Modules/Vestuario/Http/Controllers/EtiquetaTagController.php` · `Modules/Vestuario/Services/EtiquetaTagService.php` · `Modules/Vestuario/Services/VestuarioSettingsResolver.php` · `Modules/Vestuario/Resources/views/etiquetas/pdf.blade.php` · `resources/js/Pages/Vestuario/Etiquetas/Index.tsx` · verificado@9a7e10f (2026-07-28) — cutover ROTA LIVRE pendente (coexiste com `/labels/show`); ver [SDD §0.3](SDD-tela-etiqueta-tag-v1.0.md)
> **Testado em:** `Modules/Vestuario/Tests/Feature/EtiquetaTagContratoTest.php` · `Modules/Vestuario/Tests/Feature/UsVest020EtiquetaTagControllerTest.php` · `Modules/Vestuario/Tests/Feature/W27EtiquetaGradeTest.php`

**Contexto.** Hoje ROTA LIVRE imprime etiqueta padrão UltimatePOS (apenas SKU+nome+preço). Concorrentes verticais (Linx Microvix, ProMoz) imprimem etiqueta com **TAM-COR-COLEÇÃO** legível humano + código barras + QR pra consulta estoque. Sem isso, balcão precisa ler barcode tiny e perde 5-10s por peça.

> **Contrato de uso desta US:** o design e os casos de uso vivem no
> [SDD §5.3/§6](SDD-tela-etiqueta-tag-v1.0.md) (`CU-VEST-01`…`CU-VEST-08`); o contrato de teste
> vive em [`Index.casos.md`](../../../resources/js/Pages/Vestuario/Etiquetas/Index.casos.md)
> (`UC-VET-01`…`UC-VET-09`). O RUNBOOK MWART é [`RUNBOOK-etiqueta-tag.md`](RUNBOOK-etiqueta-tag.md).

**Acceptance criteria:**
- [x] Layout etiqueta térmica (Argox/Zebra padrão) com campos: nome, tamanho, cor, valor, código barras, QR — `EtiquetaTagService::buildZpl`; o código de barras é o `sub_sku` (EAN-13 quando ele já é um EAN válido, Code128 nos demais), que é o que o PDV procura (#10640)
- [x] Geração lote: selecionar produto + variação → imprime N etiquetas — `EtiquetaTagController::storeZpl`; a peça é achada por nome ou SKU (`resources/js/Pages/Vestuario/Etiquetas/_components/BuscaVariacao.tsx`, #10665)
- [x] Configurável por business (largura/altura/margem) — `vestuario_settings.etiqueta.*` via `VestuarioSettingsResolver`
- [x] Impressão direta via `escpos-php` ou navegador (PDF + autoprint) — **parcial**: entregue como download `.zpl` (envio TCP/USB pelo operador) + PDF download; **não há autoprint**
- [x] Test Pest: gera PDF com 10 etiquetas, valida campos presentes — `UsVest020EtiquetaTagControllerTest`

> ⚠️ **`status: done` = código entregue e coberto por teste, NÃO "em uso pelo cliente".** O
> cutover da ROTA LIVRE não ocorreu (o [`BRIEFING.md`](BRIEFING.md) é o dono desse estado). A
> reconciliação `todo → done` foi feita em 2026-07-28 porque o código, os testes e o BRIEFING já
> diziam entregue enquanto esta linha ainda dizia backlog.

### US-VEST-021 · Devolução/troca com prazo CDC + crédito em conta-cliente `p0`

> owner: — · priority: p0 · estimate: 16h · status: doing · type: story
> blocked_by: —

**Implementado em:** _pendente_ — o prazo CDC com sobreposição do gestor não existe. Já entregue no núcleo, verificado em 2026-11-12: `app/Services/Sells/ValeTrocaService.php`, `app/Http/Controllers/SellReturnController.php` (`POST /sell-return/{id}/vale-troca`) e `resources/js/Pages/SellReturn/Add.tsx`; a devolução vira saldo de Adiantamento do cliente (UC-SRETVT-01..05 em `resources/js/Pages/SellReturn/Index.casos.md`) e a tela de devolução já oferece o vale-troca. A âncora fica `_pendente_` porque a US segue aberta: `_parcial_` com `status: doing` é conflito no doneness-lint.

> **Decisão [W] 2026-10-26:** o crédito é o saldo de **Adiantamento** do cliente (`contacts.balance`), que o caixa já aceita. As tabelas `vestuario_devolucoes` e `vestuario_creditos_cliente` e o `Modules/Vestuario/Services/DevolucaoService.php` ficaram sem chamador em produção; o destino deles é decisão [W] aberta. Os critérios abaixo que pediam tabela própria foram escritos antes dessa decisão e estão marcados como superados.

**Contexto.** CDC (Lei 8.078/90 art. 49) garante 7 dias devolução compras online + prazo legal 30d defeitos. Vestuário é setor com **alta taxa de troca por tamanho** (~15-25% segundo Linx Retail Insights). Hoje ROTA LIVRE faz troca via "criar venda nova + cancelar antiga" — perde rastreabilidade e quebra DRE. Concorrentes (Linx, ProMoz) têm fluxo dedicado **Devolução** que gera crédito automático na ficha do cliente, usável próxima compra.

**Acceptance criteria:**
- [ ] ~~Tabela própria de devoluções~~ — superado pela decisão de 2026-10-26: a devolução é a `sell_return` do núcleo
- [ ] Validação automática: dias_desde_venda ≤ 7 (online) ou ≤ 30 (defeito) — fora disso, gestor sobrepõe com motivo
- [x] Crédito vai pro saldo de Adiantamento do cliente (`ValeTrocaService`), decisão [W] 2026-10-26
- [x] Próxima venda do cliente usa o saldo como forma de pagamento Adiantamento (o caixa já aceita)
- [ ] Estoque retorna pra location origem
- [ ] Audit log Spatie por mutação
- [ ] Teste Pest: 3 cenários (devolução prazo OK, fora prazo com override, defeito 30d)

### US-VEST-022 · Comissão de vendedor (% sobre venda + meta) `p1`

> owner: — · priority: p1 · estimate: 16h · status: todo · type: story
> blocked_by: US-VEST-029 (estação)

**Contexto.** UltimatePOS tem `SalesCommissionAgentController` mas **calcula só por percentual fixo plano**. Vestuário típico tem: comissão escalonada (3% até meta, 5% acima), bônus por categoria/marca específica, comissão diferente PDV vs ecommerce. ROTA LIVRE hoje não usa comissão (operação familiar) mas habilita revenda módulo a outras lojas.

**Acceptance criteria:**
- [ ] Tabela `vest_comissao_regras` (id, business_id, vendedor_user_id, tipo enum [linear, escalonada, por_categoria], pct_base, meta_valor, pct_bonus)
- [ ] Job mensal `CalcularComissoesJob` agrupa vendas do vendedor no período
- [ ] Tela `/vestuario/comissoes` lista vendedor × mês × valor + status (calculada/paga/disputada)
- [ ] Permissão `vestuario.comissoes.manage`
- [ ] Audit log + reapuração permitida (com motivo)
- [ ] Test Pest: 3 cenários (linear, escalonada batida, com bônus categoria)

### US-VEST-023 · Liquidação por categoria/marca/estação (desconto em massa) `p1`

> owner: — · priority: p1 · estimate: 10h · status: todo · type: story
> blocked_by: —

**Contexto.** Hoje ROTA LIVRE precisa editar peça-a-peça pra aplicar desconto de troca-de-estação. Linx Microvix tem **"Campanha de Liquidação"** — define categoria/marca/estação + % desconto + período → aplica em todas variações automaticamente.

**Acceptance criteria:**
- [ ] Tabela `vest_liquidacoes` (id, business_id, nome, escopo_tipo enum [categoria, marca, estacao, manual], escopo_ids JSON, pct_desconto, data_inicio, data_fim, ativa)
- [ ] Aplica em runtime no carrinho POS — preço efetivo = preço × (1 - pct_desconto)
- [ ] Etiqueta etiqueta vermelha "LIQUIDAÇÃO -30%" automática
- [ ] Conflito 2 liquidações → maior desconto vence (configurável)
- [ ] Relatório fim de campanha: peças vendidas × desconto efetivo × margem real

### US-VEST-024 · Programa fidelidade (R$ [redacted Tier 0] = 1 ponto) com resgate em desconto `p1`

> owner: — · priority: p1 · estimate: 18h · status: todo · type: story
> blocked_by: —

**Contexto.** UltimatePOS core **não tem** programa fidelidade nativo. Vestuário usa fidelidade pra reter cliente (~70% das compradoras retornam, segundo SPC Brasil). Linx, ProMoz, Vendizap todos oferecem.

**Acceptance criteria:**
- [ ] Tabela `vest_fidelidade_regras` (id, business_id, pts_por_real, valor_minimo_resgate, validade_pontos_dias)
- [ ] Tabela `vest_fidelidade_movimentos` (id, business_id, contact_id, transaction_id, pontos, tipo [credito/debito], data_expiracao)
- [ ] Listener em `TransactionPaid` (event existente) credita pontos
- [ ] No POS: tela checkout mostra saldo cliente + opção "usar X pontos = R$ Y desconto"
- [ ] Cron diário expira pontos vencidos
- [ ] LGPD: opt-in explícito do cliente armazenado (Art. 7 LGPD)

### US-VEST-025 · Vale-presente / cartão presente (gift card) `p2`

> owner: — · priority: p2 · estimate: 12h · status: todo · type: story
> blocked_by: —

**Contexto.** Diferencial sazonal (Dia das Mães, Natal). Cliente compra "vale R$ [redacted Tier 0]" → recebedor usa em qualquer compra futura. UltimatePOS não tem nativo.

**Acceptance criteria:**
- [ ] Tabela `vest_gift_cards` (id, business_id, codigo único, valor_emitido, valor_disponivel, comprador_contact_id, beneficiario_contact_id?, validade_at, status)
- [ ] Emissão: gera código aleatório 8 chars + QR + PDF impressão
- [ ] Resgate no POS: bipa código → valida saldo → debita parcial/total
- [ ] Anti-fraude: rate-limit tentativas por IP/business
- [ ] Audit log toda movimentação

### US-VEST-026 · Crediário próprio (layaway / parcelado loja) `p2`

> owner: — · priority: p2 · estimate: 24h · status: todo · type: story
> blocked_by: US-VEST-021 (devolução)

**Contexto.** Loja-de-bairro brasileira oferece "fiado" / parcelado próprio (sem cartão). Cliente paga sinal + N parcelas mensais direto na loja. ROTA LIVRE faz informalmente hoje. Concorrentes (ProMoz) têm módulo formal com análise de crédito + carnê.

**Acceptance criteria:**
- [ ] Tabela `vest_crediarios` (id, business_id, contact_id, transaction_id_origem, valor_total, n_parcelas, parcela_valor, dia_vencimento_mes, status)
- [ ] Tabela `vest_crediario_parcelas` (id, crediario_id, n_parcela, vencimento, valor, pago_em?, status)
- [ ] Score interno simples: histórico inadimplência do contact (% atraso) → bloqueia score < 50%
- [ ] Carnê PDF imprimível com N folhas
- [ ] Cron diário marca atrasadas + dispara WhatsApp/SMS lembrete (via `Modules/Whatsapp` futuro)
- [ ] Integra com Asaas: pode emitir boleto da parcela individual

### US-VEST-027 · Provador / fila / pré-venda (separação reserva 24h) `p3`

> owner: — · priority: p3 · estimate: 14h · status: todo · type: story
> blocked_by: —

**Contexto.** Grandes lojas de vestuário (>50m²) têm provador com fila. Cliente leva 5 peças, prova, decide 2 — outras 3 voltam. Hoje em ROTA LIVRE (operação pequena) não é dor; vira diferencial pra revenda futura em lojas maiores. Linx tem.

**Acceptance criteria:**
- [ ] Tabela `vest_reservas_provador` (id, business_id, contact_id?, peças JSON [variation_id, qty], status [provando, decidindo, finalizada, devolvida], expira_em)
- [ ] App tablet operadora: criar reserva, scan barcode, expira 30min
- [ ] Estoque temporariamente subtraído (não vende paralelo)
- [ ] Pós-prova: cria venda só do que ficou + libera estoque do que voltou

### US-VEST-028 · Vendas externas (sacoleira / venda direta) `p3`

> owner: — · priority: p3 · estimate: 16h · status: todo · type: story
> blocked_by: US-VEST-022 (comissão)

**Contexto.** Modelo comum em vestuário interior BR: sacoleira retira N peças, vende em rede pessoal, devolve não-vendido + paga vendido. UltimatePOS não modela.

**Acceptance criteria:**
- [ ] Tabela `vest_sacoleiras` (id, business_id, contact_id, limite_credito, ativa)
- [ ] Tabela `vest_consignacoes` (id, sacoleira_id, retirada_at, devolucao_at, peças JSON, status)
- [ ] Conferência devolução: 3 buckets (vendida, devolvida, perdida-cobrar)
- [ ] Comissão sacoleira % sobre vendido (reusa US-VEST-022)
- [ ] Estoque sai pra location virtual "Sacoleira-X" e volta na conferência

### US-VEST-029 · Atributo "estação" (verão/inverno/meia-estação/atemporal) `p1`

> owner: — · priority: p1 · estimate: 6h · status: todo · type: story
> blocked_by: —

**Contexto.** Hoje "estação" é prefixo no nome ("Verão24-Camiseta-..."). Quebra busca, relatório por coleção, liquidação automática.

**Acceptance criteria:**
- [ ] Migration adiciona `products.estacao_id` (FK pra `vest_estacoes`)
- [ ] Tabela `vest_estacoes` (id, business_id, nome, ano, ativa, data_inicio, data_fim)
- [ ] Filtro `/products?estacao=Verao24`
- [ ] Relatório "rotação por estação" (sell-through %)
- [ ] Pré-requisito de US-VEST-022 (comissão por estação) e US-VEST-023 (liquidação)

### US-VEST-031 · Sugestão de compra por tamanho pela curva de venda `p1`

> owner: — · priority: p1 · estimate: 8h · status: done · type: story
> blocked_by: —
> **Implementado em:** `Modules/Vestuario/Services/CurvaDeCompra.php` · `Modules/Vestuario/Http/Controllers/CurvaCompraController.php` · `resources/js/Pages/Purchase/_components/SugerirPelaCurva.tsx` — cálculo, endpoint GET /vestuario/curva-compra e botão "Sugerir pela curva" na tela da compra
> **Testado em:** `Modules/Vestuario/Tests/Feature/CurvaDeCompraContratoTest.php` · `tests/Feature/Purchase/SugerirPelaCurvaContratoTest.php` · `tests/js/purchase-sugerir-curva.test.tsx`
> Contrato: `UC-VCUR-01..03` em `memory/requisitos/Vestuario/_telas/curva-de-compra.casos.md`.

> **Decisão [W] 2026-10-26:** aprovada como sugestão editável. Na compra, o sistema sugere a quantidade por tamanho pela proporção vendida nos últimos 90 dias do produto, ou da categoria quando o produto é novo. Quem compra pode mudar a sugestão, e nada entra no estoque nem no pedido sem confirmação. Afeta a ROTA LIVRE (biz=4): teste no tenant 98, nada na biz=4.

Lacuna "Grade cor e tamanho com curva de compra" (levantamento 2026-10-25, frente Verticais).

**DoD:**

- Para um produto com grade, sugere a quantidade de cada variação (tamanho, ou cor × tamanho) pela proporção vendida nos últimos 90 dias daquele produto.
- Produto novo (sem venda no período): usa a proporção da categoria, casando as variações pelo nome (ex.: "M", "Azul - M").
- Quem compra digita o total de peças; a divisão usa o maior resto, então a soma bate com o total.
- É sugestão editável: nada entra no pedido nem no estoque sem a confirmação de quem compra.
- Sem venda no produto nem na categoria: não sugere (diz por quê).
- Tier 0: vendas e produtos só da empresa.

### US-VEST-032 · Remarcação por coleção, com prévia e reversão `p2`

> owner: — · priority: p2 · estimate: 10h · status: done · type: story
> blocked_by: —
> **Implementado em:** `Modules/Vestuario/Services/Remarcacao.php` · `Modules/Vestuario/Http/Controllers/RemarcacaoController.php` · `resources/js/Pages/Vestuario/Remarcacao/Index.tsx` · `Modules/Vestuario/Database/Migrations/2026_10_27_000001_create_vestuario_remarcacoes_tables.php`
> **Testado em:** `Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php` · `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php`
> Contrato: `UC-VREM-01..04` em `memory/requisitos/Vestuario/_telas/remarcacao.casos.md` · `UC-VREM-05..07` em `resources/js/Pages/Vestuario/Remarcacao/Index.casos.md`.

> **Decisão [W] 2026-10-27:** lacuna P2 "Remarcação por coleção" liberada ("pode destravar todos"). Quem remarca escolhe a coleção ou um filtro de produtos, aplica um novo preço (percentual ou valor), vê a prévia por produto e grava; depois pode reverter; as etiquetas novas saem para impressão. Muda preço em massa: prévia antes → depois obrigatória, nada gravado sem confirmação, histórico para reverter (regra mestre de valor). Teste no tenant 98, nada na biz=4.

Diferente da US-VEST-023 (liquidação aplicada em runtime no carrinho): aqui o preço do cadastro muda e fica registrado em lote.

**DoD:**

- Filtro por categoria, subcategoria, marca ou trecho do nome (a "coleção" vira atributo na US-VEST-029); sem filtro, recusa. Até 2000 variações por lote.
- Novo preço de etiqueta por percentual (ex.: −30%) ou valor fixo, arredondado a 2 casas; preço sem imposto e margem derivados pela taxa do produto.
- Prévia antes → depois por variação; gravar só com a prévia em dia (se algum preço mudou, pede nova prévia).
- Lote guarda o antes de cada variação; reverter devolve o antes e não pisa em preço mexido depois (conta como conflito).
- Tabelas de preço (`variation_group_prices`) não são tocadas. A prévia avisa quantas peças têm preço de grupo: o fixo não muda e o percentual acompanha o preço novo.
- Liga por empresa: setting `remarcacao.enabled` do Vestuário, desligado por padrão. `status: done` aqui é código entregue; ligar na ROTA LIVRE é decisão [W] e segue desligado.
- Depois de gravar, as variações remarcadas vão para a tela de etiquetas.
- Tier 0: produtos, lotes e reversão só da empresa.

### US-VEST-033 · Casos da loja de roupa pequena, média e grande `p1`

> owner: wagner · priority: p1 · estimate: 80h · status: done · type: story
> blocked_by: —
> **Implementado em:** `app/Services/Loja/RegrasDaLoja.php` · `app/Services/Loja/PainelDasRegras.php` · `resources/js/Pages/Loja/Regras/Index.tsx` — a chave de cada função, por empresa; os demais serviços em `app/Services/Loja` e as telas em `resources/js/Pages/Loja`
> **Testado em:** `tests/Feature/Domain/Loja/RegrasDaLojaTest.php` · `tests/Feature/Domain/Loja/RegrasNaTelaTest.php`
> Contrato: `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md` (cada UC com o seu teste).

> **Decisão [W] 2026-12-24:** casos de uso por porte, comparados com os melhores do ramo; o que falta se faz desligado por empresa.

**DoD:**

- Cada função nova tem uma chave por empresa, nasce desligada e tem caso de uso com teste.
- Desligada, venda, recebimento, estoque e telas seguem como antes.
- Mensagem a cliente só é preparada; IA paga conta no limite da empresa.
- Tier 0: cada leitura e gravação só da empresa.

### US-VEST-030 · Ecommerce (loja virtual / WhatsApp catálogo) `p3`

> owner: — · priority: p3 · estimate: 60h+ · status: todo · type: epic
> blocked_by: US-VEST-020, US-VEST-029

**Contexto.** Vendizap captura mercado de "loja sem ecommerce que quer começar simples". Catálogo público + WhatsApp Business como canal. ROTA LIVRE não pediu hoje — fica como **ADR feature-wish** até sinal qualificado (ADR 0105).

**Status:** **proposta**, sem código. Aguarda 3+ signals de cliente real (tarefa MCP `decisions-search` quando vier).

## 5. Concorrentes verticais

| Concorrente | Foco | Pricing | Pontos fortes | Lacunas |
|------|------|---------|---------------|---------|
| **Linx Microvix Vestuário** | grandes redes (>5 lojas) | R$ [redacted Tier 0]-2500/m | profundidade SKU, multi-loja, PCP roupa, BI Linx | preço alto, lock-in caro, suporte demorado |
| **ProMoz** | médio-pequeno (1-3 lojas) | R$ [redacted Tier 0]-700/m | UI simples, treinamento bom | falta NFe-de-boleto-pago, BI fraco |
| **Vendizap** | micro (catálogo WhatsApp) | R$ [redacted Tier 0]-150/m | onboarding instant (5min) | sem PDV físico, sem fiscal robusto |
| **Bling Loja** | horizontal raso | R$ [redacted Tier 0]-400/m | integração marketplace | nada vertical (sem matriz tam×cor profunda) |
| **F360** | nicho moda regional | R$ [redacted Tier 0]-800/m | foco regional sul | UI legacy |

## 6. Diferenciais oimpresso vs concorrentes

1. **Jana IA com memória persistente** (ADR 0035-0053) — única vertical moda com IA conversacional contextual. Larissa pergunta "quanto vendi de Verão24 esta semana?" e recebe resposta com dados reais.
2. **NFe-de-boleto-pago automática** (US-RB-044, ADR 0089) — cross-vertical do núcleo. Concorrente nenhum tem.
3. **Multi-tenant Tier 0 IRREVOGÁVEL** (ADR 0093) — isolation por design, não retrofit. Linx Microvix multi-loja mistura schema.
4. **Stack moderna** (Laravel 13.6 + React 19 + Inertia v3 + Pest 4) — concorrentes em PHP 7.x + jQuery legacy.
5. **Governança formal** (Constituição v2 — ADR 0094) — 36% das enterprises não têm; lojas pequenas zero.
6. **Suporte direto via WhatsApp** com pessoa real (Wagner) — concorrentes têm chamado-em-fila.
7. **Customizações preservadas como first-class** (ex: shift +3h ROTA LIVRE — ADR 0066) — concorrente "atualiza e quebra".
8. **Sinal qualificado pra evolução** (ADR 0105) — backlog só recebe item se cliente paga e reporta. Ninguém faz no setor.

## 7. Arquitetura técnica

### Modelos UltimatePOS reaproveitados (núcleo)

| Modelo | Vestuário usa pra | Customização |
|--------|-------------------|--------------|
| `App\Product` | peça (camiseta, calça) | reutilizar; estação/coleção como atributo é a US-VEST-029 (a coluna não existe hoje) |
| `App\Variation` | combinação tam+cor | sub_sku como código de barras impresso |
| `App\VariationTemplate` | template "tamanhos PP-GG", "cores básicas" | reutilizável |
| `App\VariationLocationDetails` | estoque por loja | reutilizar |
| `App\Brands` | marca (Hering, Riachuelo, marca própria) | reutilizar |
| `App\Category`, `App\SubCategory` | feminino/masculino/infantil > calça/blusa/vestido | reutilizar |
| `App\Transaction` (`type=sell\|purchase`) | venda + compra | reutilizar |
| `App\Contact` | cliente final + fornecedor | reutilizar |
| `Modules\Financeiro` | AR/AP, extrato bancário | reutilizar |
| `Modules\NfeBrasil` | NFC-e modelo 65 PDV | reutilizar (US-NFE-002) |
| `Modules\RecurringBilling` | boleto avulso Asaas | reutilizar (US-RB-044) |

### Tabelas do módulo

Existem hoje, com prefixo `vestuario_*` e `business_id` + FK desde #10654:

- `vestuario_settings` — configuração por empresa (etiqueta, remarcação)
- `vestuario_remarcacoes` + `vestuario_remarcacao_itens` — lotes da US-VEST-032
- `vestuario_devolucoes` + `vestuario_creditos_cliente` — sem chamador em produção desde a decisão de 2026-10-26 (ver US-VEST-021)

As US abertas do §4 citam nomes `vest_*` (estações, comissão, liquidação, fidelidade, gift card, crediário, provador, sacoleira). São rascunho de desenho, não tabelas; quando uma delas for feita, o nome segue o prefixo `vestuario_*`. Toda tabela nova leva `business_id` indexado + FK + global scope (skill `multi-tenant-patterns`, ADR 0093).

### Padrões obrigatórios

- **Cada controller** scopa por `business_id` (Trait `BusinessScope` no Model + `where business_id=session('business.id')` no Controller defesa em profundidade)
- **Audit log Spatie** em todas mutações financeiras (devolução, comissão, gift_card, crediário)
- **DataController** por sub-feature (sidebar entry, perms Spatie, hooks UltimatePOS)
- **Pest Feature** com 1 happy + 1 isolamento + 1 edge case mínimo por US

## 8. Roadmap próximos 12 meses

| Quarter | US prioridade | Marco |
|---------|---------------|-------|
| **2026-Q2** | US-VEST-029 (estação) + US-VEST-020 (etiqueta) | fundação pra liquidação/comissão (020 entregue; 029 não começou) |
| **2026-Q3** | US-VEST-021 (devolução CDC) + US-VEST-023 (liquidação) + US-VEST-022 (comissão) | paridade Linx Microvix em ROTA LIVRE |
| **2026-Q4** | US-VEST-024 (fidelidade) + US-VEST-025 (gift card) | sazonalidade Black Friday + Natal |
| **2027-Q1** | US-VEST-026 (crediário) + US-VEST-027 (provador) | revenda pra 2º cliente Vestuario |
| **2027-Q2** | US-VEST-028 (sacoleira) + revisão US-VEST-030 (ecommerce — só com sinal) | network effect |

> Cadência ajustada por **ADR 0106** (recalibração 10x IA-pair) e **ADR 0105** (cliente como sinal). Tasks via `tasks-create` no MCP, não TODO inline.

## 9. Anti-padrões (o que NÃO fazer)

- ⛔ **Mexer no `format_date` shift +3h** — ADR 0066, Larissa decorou. Quebrar = regressão percebida.
- ⛔ **Adicionar coluna default em DataTables `/sells`** sem checar largura 1280px (ADR 0094 §1).
- ⛔ **Criar role custom sem `location.4` explícita** — trava busca produto em `/sells/create` (incidente 2026-04-24).
- ⛔ **Usar `withoutGlobalScopes` em Model com `business_id`** sem comment `// SUPERADMIN: <razão>` (Tier 0 ADR 0093).
- ⛔ **Hard-deletar `Variation` com sell_lines históricos** — quebra rastreabilidade contábil. Usar soft delete.
- ⛔ **Criar tabela `vestuario_*` sem `business_id` indexed + FK** — Tier 0 IRREVOGÁVEL.
- ⛔ **Subir feature de fidelidade sem opt-in LGPD** — Art. 7 LGPD (consentimento explícito).
- ⛔ **Implementar US-VEST-030 (ecommerce) sem 3+ sinais qualificados** — ADR 0105.
- ⛔ **Usar `business_id=4` em teste, fixture ou smoke** (cliente piloto, produção real) — teste automatizado roda no tenant fictício 98 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)); smoke manual em produção fica na biz=1 (regra R6 de [`proibicoes.md`](../../proibicoes.md)).
- ⛔ **PII de Larissa ou clientes finais em PR/log/commit** — usar `[REDACTED]` ou `PiiRedactor` (ADR 0094 §6).

## 10. Métricas de sucesso

### Operacional ROTA LIVRE (validar manutenção)

- **Disponibilidade**: ≥99.5% mês (Hostinger SLA)
- **Tempo médio venda balcão**: ≤30s do scan ao recibo (US-VEST-002)
- **Erro de estoque (físico vs sistema)**: ≤0.5% mês
- **Reclamação Larissa via WhatsApp**: ≤1 por semana sobre bug oimpresso

### Negócio (revenda módulo Vestuario)

- **Q3-2026**: 2º cliente Vestuario assinando (sinal de revendabilidade)
- **Q4-2026**: 5 clientes Vestuario MRR somado ≥ R$ [redacted Tier 0]k (validação P5 ADR 0121)
- **2027-Q4**: 15 clientes Vestuario, MRR ≥ R$ [redacted Tier 0]k (lifecycle = "ativo" ADR 0121)

### Técnico (qualidade)

- **Cobertura Pest módulo**: ≥70% linhas (target Sprint S5+)
- **Multi-tenant isolation tests**: 100% das US-VEST-* (regra Tier 0)
- **Pest verde local antes de PR**: 100% (auto-mem `feedback_tenancy_changes_require_pest_local.md`)
- **PII em log/commit**: 0 ocorrências (skill `commit-discipline` Tier A enforce)

## 11. Decisões pendentes

- [ ] Regime tributário ROTA LIVRE — discovery com Larissa (MEI? Simples? bloqueador US-VEST-003 NFC-e regular)
- [ ] Comissão vendedor: começar pelo escalonado simples (US-VEST-022) ou fechar discovery com 1 loja real antes de codar?
- [ ] Etiqueta térmica: padrão Argox/Zebra é universal SC ou tem variação regional?
- [ ] Programa fidelidade: pontos não-transferíveis (LGPD-easy) ou transferíveis (Linx tem)?
- [ ] Crediário: integrar com Asaas (boleto por parcela) ou ficar 100% offline (carnê PDF)?
- [ ] Ecommerce US-VEST-030: aguardar sinal qualificado real (ADR 0105) — não codar antes.

## 12. Referências

- ADR 0121 — Modular especializado por vertical (mãe deste módulo)
- ADR 0094 — Constituição v2 (princípios duros)
- ADR 0093 — Multi-tenant Tier 0 IRREVOGÁVEL
- ADR 0066 — `format_date` shift +3h preservado
- ADR 0089 — Capterra-driven evolution
- ADR 0105 — Cliente como sinal qualificado
- ADR 0106 — Recalibração velocidade fator 10x IA-pair
- [`memory/reference/cliente-rotalivre.md`](../../reference/cliente-rotalivre.md) — perfil, sensibilidades e incidentes da cliente piloto (as auto-mems antigas foram migradas para `memory/reference/`)
- SPEC `Modules/RecurringBilling` — fluxo boleto-pago + NFe automática (US-RB-044)
- SPEC `Modules/NfeBrasil` — NFC-e modelo 65 (US-NFE-002)
- SPEC `Modules/Financeiro` — extrato bancário + AR/AP

---

**Última atualização:** 2026-11-12 — reconciliação com os lotes 0 a 4 da auditoria (etiqueta bipável e busca por nome, remarcação, botão da curva na compra, acesso pelo pacote): status das US 001 a 009, 031 e 032, âncoras 008, 009 e 021, fósseis de antes de a pasta do módulo existir.

**2026-05-10** — SPEC criada formalizando o que ROTA LIVRE usa em prod há 2 anos + identificando gaps vertical vs Linx Microvix/ProMoz/Vendizap.
