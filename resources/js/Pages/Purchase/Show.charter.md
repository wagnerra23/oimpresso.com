---
id: resources-js-pages-purchase-show-charter
page: /purchases/{id}
component: resources/js/Pages/Purchase/Show.tsx
related_prototype: prototipo-ui/cowork/Wagner/compras-page.jsx (DrawerView)
related_visual_comparison: memory/requisitos/Compras/_telas/show-visual-comparison.md
related_runbook: memory/requisitos/Compras/_telas/RUNBOOK-purchase-show.md
related_us: [US-MWART-008]
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: Purchase
related_adrs: [114, 101, 93, 104, 141, 110]
tier: B
charter_version: 1
---

# Page Charter — /purchases/{id} (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters. Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> Backend: `app/Http/Controllers/PurchaseController@show` (rota `GET /purchases/{id}`). Detalhe read-only de uma compra — substitui os Blade legacy `show.blade.php` + `show_details.blade.php` (430+ linhas) e mata o bug 500 do barcode. Classificação de PT: SILENCIOSO (detalhe bespoke — usa cards + tabela de itens, sem assinatura de PT-03 tipo FsmActionPanel/Timeline/`<dl`/StatCard).
>
> **Âncora de design promovida em 2026-09-09** (era `n/a (tela de detalhe bespoke)`): `prototipo-ui/cowork/Wagner/compras-page.jsx` — o `DrawerView` (`:539`), com as abas Resumo · Itens · Documentos · Pagamentos · Histórico (`:543-547`). O hub é fonte de design e não porte reverso pelo mesmo recibo do [`Index.charter.md`](Index.charter.md): `compras-page.jsx:2` declara *“Migrado de Compras.html”*.
>
> ⚠️ **Divergência REGISTRADA, não corrigida — e ela é de duas ordens.**
>
> **1 · Forma:** o protótipo desenha um **drawer** lateral sobre a lista; a tela viva é uma **página** própria (`/purchases/{id}`). Pelo eixo FORMA o protótipo é soberano ([ADR UI-0029](../../../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md)), então isto é **dívida conhecida** — nunca licença pra manter. Mudar a forma da tela é escopo de outro PR e decisão [W].
>
> **2 · Cobertura:** medido em 2026-09-09, das 5 abas do `DrawerView` **3** existem como seção na página — Resumo (`Show.tsx:233`), Itens (`:251`), Pagamentos (`:296`) — e **2 não existem**: **Documentos** (o protótipo mostra a chave da NF-e) e **Histórico** (timeline). A página tem ainda *Totais* (`:326`) e *Notas adicionais* (`:356`), que o drawer não desenha.
>
> ℹ️ **A tela não nasceu do protótipo** — o cabeçalho do `.tsx` declara que ela substitui `show.blade.php` + `show_details.blade.php`. A âncora aqui diz de onde o desenho **deve** vir daqui pra frente, não de onde a tela veio.

---

## Mission
Mostrar tudo de uma compra numa página só: fornecedor, empresa/filial, resumo, itens com custo/desconto/imposto/subtotal, pagamentos registrados, quebra de totais (subtotal, desconto, impostos, frete, total, pago, a pagar) e notas adicionais. É a visão de conferência antes de editar, imprimir ou registrar pagamento.

---

## Goals — Features (faz)
- Cabeçalho com ref/data e pills de status e pagamento.
- 3 cards de contexto: Fornecedor (com CNPJ/CPF, contato, link de documento anexo), Empresa/filial (com labels fiscais 1/2) e Resumo.
- Tabela de itens: produto/variação, SKU, qtd+unidade, custo unit., desconto %, imposto (com nome do tributo) e subtotal.
- Bloco de pagamentos (data, método+nota, valor) com empty-state.
- Bloco de totais: subtotal, desconto (fixo ou %), quebra de impostos, frete, total geral, pago e a pagar (com destaque de saldo).
- Notas adicionais quando presentes.
- Item de compra importada do Delphi cujo produto não existe mais: aparece na tabela de itens só como texto, com o código e "produto não cadastrado", e entra no subtotal. O total da nota não muda (UC-PURSHW-14 · decisão [W] 2026-12-15, 2A).
- Seção "Preços propostos" (US-COM-028): as propostas que o recebimento gerou com a regra em "Propõe novo preço", com Aprovar e Recusar por item (`product.update`), e aviso quando a regra está em Conferido. É a única ação que muda dado nesta tela, e muda o preço do produto, não a compra.
- **Preço pelo markup (chave `markup_na_compra`):** na mesma seção, sugerir pelo custo mais o markup, com final ,90, e aceitar todos; sugerir não muda preço (UC-VLOJ-310 a 314).
- Ações no header gated por permissão: voltar, imprimir (`/purchases/print/{id}`), editar (`purchase.update`), excluir (`purchase.delete`).

---

## Non-Goals — Features (NÃO faz)
- ❌ Não edita a compra nem lança pagamento nesta tela — só exibe; edição/pagamento são fluxos dedicados (inferência pendente de Wagner).
- ❌ Não mostra timeline/histórico de auditoria da transação (não há FsmActionPanel nem Timeline aqui).
- ❌ Não recalcula totais no cliente — os valores vêm prontos do controller.
- ❌ Não acessa compra de outro tenant — `show` carrega a transação escopada por `business_id` (Tier 0, ADR 0093); IDs de outro negócio devem retornar 404/403.

---

## UX targets
- p95 < 1500ms (admin) ; cabe em 1280px (ROTA LIVRE) ; AppShellV2 + PageHeader ; grid responsivo 1→3 colunas.

---

## Automation hooks (faz)
- Nenhuma automação de servidor disparada por esta tela — é render read-only do payload do `show`.

---

## Anti-hooks (NÃO faz automaticamente)
- ❌ Não faz polling nem auto-refresh do detalhe.
- ❌ Exclusão nunca dispara sozinha — exige confirmação explícita com a ref da compra (diálogo `AlertDialog` do DS desde 2026-12-06, antes `confirm()`; UC-PURSHW-13) antes do `router.delete`.
- ❌ Impressão e download de documento abrem só sob clique, nunca automático.

---

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot) — validar impressão e link de documento anexo
- [ ] Confirmar comportamento esperado para `{id}` de outro tenant (404 vs 403)
