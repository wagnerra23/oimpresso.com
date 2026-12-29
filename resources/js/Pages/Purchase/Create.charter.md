---
id: resources-js-pages-purchase-create-charter
page: /purchases/create
component: resources/js/Pages/Purchase/Create.tsx
related_prototype: prototipo-ui/cowork/Wagner/compras-grade-matrix.jsx
bundle_source: compras-grade-matrix.jsx
related_runbook: memory/requisitos/Compras/_telas/RUNBOOK-purchase-create.md
related_visual_comparison: memory/requisitos/Compras/_telas/purchase-create-visual-comparison.md
tela: purchase/create
tipo: FORM (CREATE)
modulo: Purchase
status: draft
related_us: [US-COM-002, US-COM-005, US-VEST-031, US-ESTOQUE-040]
status_note: "F3 implementado + modo grade tam×cor (US-COM-005, aguarda smoke/canary Wagner)"
charter_version: 2
last_validated: "2026-11-09"
adr_refs: [0104, 0093, 0114, 0149, 0105]
mwart_pattern_reuse:
  blueprint_cowork: prototipo-ui/cowork/Wagner/compras-page.jsx
  blueprint_grade: prototipo-ui/cowork/Wagner/compras-grade-matrix.jsx
  blueprint_screenshot_approval: "SYNC_LOG (pendente — inclui modo grade)"
  derived_screens: [Create]
  divergence_from_blueprint: "Layout linear top-to-bottom (não drawer-based como Index). Modo grade tam×cor (US-COM-005) usa GradeMatrixInput; entrada manual segue repeater simples."
---

# Charter — Purchase/Create.tsx

## Persona
Maiara/Felipe escritório (compras pequenas/médias ~5-30 itens). **+ Larissa @ ROTA LIVRE biz=4** (vestuário, 1280px, não-técnica): compra por grade tam×cor, 50+ modelos/entrega. Foco velocidade de entrada.

## Goals
- Lançar compra manual rápida (filial, fornecedor, itens, totais).
- Papel cadastrado em "Papel em kg" pode ser lançado pelo peso: a linha mostra as folhas e o servidor grava em folhas (regra `papel_em_kg`, US-ESTOQUE-040).
- Cadastrar da própria busca o fornecedor que não existe, com a permissão `supplier.create` (UC-VLOJ-757).
- **Modo grade (US-COM-005):** produto `variable` → matriz tam×cor → 1 POST único de N `purchase_lines` (1 célula = 1 `variation_id`).
- **Receber um pedido (onda E parte 3):** `?pedido={id}` (botão "Receber" da lista de pedidos) entra com o fornecedor e a
  filial do pedido aberto da empresa e traz as linhas que faltam (prop `pedido_inicial`, UC-PURCRE-20).
- **Compra da Jana (UC-PURCRE-22 · UC-JUNICA-36):** `?rascunho={id}` (prop `rascunho_jana`) entra com o fornecedor e os itens que a Jana guardou, pelo caminho da busca e com o custo do cadastro; o rascunho não traz valor. O Salvar manda `rascunho` e o fecha.
- **Sugerir pela curva (US-VEST-031):** com o Vestuário no pacote, o total digitado vira quantidades por variação na grade, editáveis (UC-PURCRE-16..19).
- **Compra em parcelas (chave `parcelas_na_compra`):** 30/60/90 ou datas e valores; uma conta a pagar por parcela, e a soma tem de dar o total (UC-VLOJ-145/146).
- **Pack de fábrica (chave `pack_na_compra`):** na grade, caixas × composição do pack preenchem as quantidades da cor escolhida; tamanho que a peça não tem recusa a caixa (UC-VLOJ-316 e 318).

## Non-Goals / Anti-hooks
- NÃO grava sugestão: a curva só preenche a grade; item e estoque só mudam com "Adicionar à compra" e "Salvar compra" (decisão [W] 2026-10-26).
- NÃO nasce `Pages/Compras/Create.tsx` — a grade vive aqui (convergência C1 · `compras-purchase-convergencia-c1`).
- NÃO força 2D: catálogo sem variação composta cai pra grade de 1 eixo (auto-detect backend) — nunca grade vazia silenciosa.
- NÃO cria/edita produto pra montar 2 eixos nativos (precisaria ADR de schema — M-AP-4).

## Hierarquia de informação
1. Identificação (filial, fornecedor, data, status, ref)
2. Itens
3. Totais (desconto, impostos, frete, total final)
4. Pagamentos (opcional)
5. Notas

## Regras invariantes
- R-PUR-001 (Tier 0): `business_id` global scope IRREVOGÁVEL.
- R-PUR-002: `permitted_locations` filtra filiais visíveis.
- R-PUR-003: `purchase.create` obrigatória, senão 403.
- R-PUR-004: Status final só após `received` (estoque entra).
- R-PUR-005 (Tier 0): `?pedido=` só serve pedido aberto da empresa da sessão, com fornecedor, num local permitido; fora disso a tela abre vazia.

## Dependências
- AppShellV2 layout persistent.
- PageHeader canon (`@/Components/PageHeader`) — migrado do shared em 2026-10-11 (ADR 0409).
- `useForm` Inertia.
- Card/Input/Button/Select primitives.

## Anti-padrões evitados (LICOES_F3_FINANCEIRO_REJEITADO)
- Sem cópia 1:1 do Blade (não replica `select2`/`select2 inputmask`).
- Validação client-side mínima — backend é fonte de verdade.
- Sem business_id hardcoded.
- Grade: `product_id` resolvido com scope `business_id` (firstOrFail → 404 cross-tenant); `store()` valida ownership das variations.
- Sem Model/Service/endpoint inventado: reusa `App\Variation`/`App\ProductVariation` + `ProductUtil::createOrUpdatePurchaseLines` reais.
