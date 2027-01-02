---
page: /sells/create
component: resources/js/Pages/Sells/Create.tsx
related_visual_comparison: memory/requisitos/Sells/sells-create-visual-comparison.md
related_prototype: prototipo-ui/cowork/Wagner/vendas-create-page.jsx (ancora medida em 2026-09-07 — mesmo Canon ADR 0110 do charter e mesma mecanica de pills + scroll-spy. E FONTE de design, NAO autorizacao de mudanca — a tela viva e a do cliente ROTA LIVRE biz=4 e toca VALOR e ESTOQUE)
owner: wagner
status: live
last_validated: "2026-06-02"
parent_module: Sells
related_adrs: [110, 107, 104, 93, 105]
related_us: [US-SELL-001, US-SELL-007, US-SELL-008, US-SELL-088]
tier: A
charter_version: 2
---

# Page Charter — /sells/create

> **Status:** live (US-SELL-001 a US-SELL-008 mergeados). Form pattern canon do **Cockpit Pattern V2** ADR 0110 — sticky header com filter pills + sticky footer com ações.

> **Decisão [W] 2026-12-17 — "A V2 vira o PDV".** Esta tela passa a ser o **PDV de balcão**, servida só
> em `/pos/create`. No cutover da US-SELL-009, `/sells/create` (cadastro, rascunho, cotação) e a edição
> passam para `Sells/CreateV3.tsx`; até lá esta tela segue atendendo as duas rotas. A Blade de criação
> (`sale_pos/create`, `sell/create`) foi apagada no mesmo dia (*"Apagar agora"*): esta tela é a única
> resposta de nova venda, sem flag `useV2SellsCreate`.

---

## Mission

Cadastrar venda completa (cliente + produtos + pagamento + frete + impostos) numa tela única longa, com navegação rápida via filter pills entre seções e ações sempre acessíveis no footer sticky — substitui `sell.create.blade.php` legacy.

---

## Goals — Features (faz)

- AppShellV2 + topnav inline com breadcrumb
- Header sticky no topo: h1 "Adicionar venda" + subtitle + 5 filter pills `rounded-full` (Dados / Produtos / Pagamento / Resumo / Mais opções)
- Pills com ícones lucide (FileText / Package / CreditCard / Receipt / Settings2) + counter Produtos quando > 0
- Click pill faz `scrollToSection(id)` smooth scroll + scroll-spy via IntersectionObserver marca pill ativa
- 4 KPIs gigantes (Itens / Total venda / Pago / Status pgto) com tone semântico rose/emerald/amber
- 8 campos sempre visíveis: Cliente / Data / Status / Loja + Produtos + Pagamentos + Desconto + Notas
- Cliente novo cadastrado sem sair da venda (painel lateral; botão ou Enter) e já escolhido; a opção some para quem não pode cadastrar, quando o servidor informa (`permissions.criarCliente`) (UC-SCLI-01/02)
- Cliente que chega pelo link traz crédito, prazo e tabela de preço, como o escolhido na busca (UC-SADI-02)
- Leve N pague M, cupom por código e vale-presente, cada um só com a chave da empresa ligada (`leve_pague`, `cupom`, `vale_presente`). A conta é do servidor; a tela mostra e manda o que mostrou (UC-SDLJ-01 a 05, UC-VALEP-04/05)
- Venda recusada pelo limite de desconto: a gerente libera só aquela venda, com usuário e senha, no próprio aviso (chave `desconto_do_item_no_limite`). A senha não entra no rascunho nem no log (UC-SDLJ-06/07)
- Venda com valor a receber pergunta "Gravar a prazo?" antes de gravar; peça repetida soma na linha da mesma variação; quantidade fracionada aparece com as casas que tem (UC-S22 a 24)
- Crediário (chave `crediario`): venda a prazo em N parcelas, com a lista de vencimentos e valores e quem retirou; a última fecha o centavo e o servidor recusa plano que não soma (`_components/CrediarioParcelas`, UC-VLOJ-130 a 132)
- 11 campos colapsáveis em `<details>` "Mais opções" (o 11º é o sinal para liberar a produção, P-026, que vem do cliente) com persist localStorage `oimpresso.sells.create.advanced.open`
- ProductSearchAutocomplete (debounce + min query) + tabela editável produtos (5 cols) · "Configurar campos de busca" com o EAN à parte do SKU e o nome que a empresa deu aos campos personalizados (UC-V459, 2026-12-29)
- PaymentRow split de pagamento + indicador saldo (falta/troco/exato)
- Footer sticky no bottom: Cancelar + Salvar venda (sempre visíveis em form longo)
- Atalho Cmd+Enter / Ctrl+Enter submete (US-SELL-007)
- Atalho Esc faz blur do input ativo — autocompletes têm Esc próprio (US-SELL-007)
- Auto-save draft localStorage `oimpresso.sells.create.draft.{biz}.{user}` debounced 500ms + recover ao montar com confirm + TTL 24h + clear no onSuccess (US-SELL-007 — Larissa atende telefone no meio)
- `<FieldError>` inline por campo (`role="alert"`) + auto-open `<details>` "Mais opções" quando erro está em campo colapsado (US-SELL-010 — gap UX detectado pelo design-arte 2026-05-13)

---

## Non-Goals — Features (NÃO faz)

- ❌ POS rápido (vai pra `/sale-pos/create`)
- ❌ Cotação (vai pra `/sells/quotation/create` — FSM stage `quote_draft`/`quote_sent` via `InitialStageResolver`)
- ❌ NFC-e auto (vai por flag `NFEBRASIL_AUTO_EMISSION_NFCE` — backend handler `EmitirNfceAoFinalizarVenda` listener)
- ❌ Print direto (rota separada Blade `/sells/{id}/print`)
- ❌ Tabs com troca de conteúdo (canon = pills + scroll-spy)

---

## UX Targets

- p95 first-paint < 1200ms
- 0 erros JS console
- Cabe em monitor 1280px sem scroll horizontal (ROTA LIVRE)
- Save click → response < 800ms
- Footer sticky permanece visível durante scroll do form longo
- Pill ativa muda ao rolar pra outra seção (scroll-spy IntersectionObserver)
- Tipografia canon: h1 24px, pill 12px, KPI value 36px

---

## UX Anti-patterns

- ❌ Tabs `border-b-2` em vez de pills (testado anti-regressão)
- ❌ Botões Cancelar/Salvar duplicados (canon = 1x no footer)
- ❌ KPIs custom inline (canon = pattern V2 grandes 4-col)
- ❌ Cor crua `bg-(gray|red|...)-N`
- ❌ `font-bold` em h1
- ❌ Mandar `pos_settings` inteiro nas props: guarda as chaves secretas de cartão (UC-S21). Precisou de um ajuste, mande só ele
- ❌ `sessionStorage` em vez de localStorage prefixed
- ❌ `Object.entries` direto em props UltimatePOS forDropdowns (use helper `dropdownEntries()` — auto-mem GOTCHAS)

---

## Tests anti-regressão

**Casos de uso (spec executável):** [`memory/requisitos/Sells/CASOS-USO-CREATE-VENDA.md`](../../../../memory/requisitos/Sells/CASOS-USO-CREATE-VENDA.md) — 15 CU em Given/When/Then + paridade Blade↔V2 + mapa CU→Pest. **Regra de cutover:** religar a flag `useV2SellsCreate` só quando todo CU `must` estiver 🟢 + smoke biz=4 (PRE-MERGE-UI Camada 4).

- [tests/Feature/Sells/SellsCreatePageTest.php](../../../../tests/Feature/Sells/SellsCreatePageTest.php) — ~49 testes estruturais
- [tests/Feature/Sells/SellPosControllerCreateTest.php](../../../../tests/Feature/Sells/SellPosControllerCreateTest.php) — backend dual response
- [tests/Feature/Design/CockpitPatternConformanceTest.php](../../../../tests/Feature/Design/CockpitPatternConformanceTest.php) — sistêmico
- + suites: CustomerAutoApplyOnSelect · QuickAddCustomerSheet · ProductSearchAutocomplete(Race/ConfigurableFields) · ProductLineCardComponent · CommissionSplitEditor · CriarOsPorVenda · MultiTenantSqlGuard

---

## Refs

- [DESIGN.md §16 Cockpit V2](../../../../DESIGN.md)
- [ADR 0110 Cockpit Pattern V2](../../../../memory/decisions/0110-cockpit-pattern-v2-canon-list-detail.md)
- PR #257, #258, #259, #261 — sequência migração visual

## UCs cobertos (PRECISA TER · rastreável · §10.4 [CC])

> Cada item vem de um Caso de Uso ("A tela precisa:") amarrado a um GUARD Pest `uc-<id>`
> (`tests/Feature/Guards/UcGuardsTest.php`) via [`scripts/design/audit/uc-registry.json`](../../../../scripts/design/audit/uc-registry.json).
> ✅ = elemento presente + travado (some o elemento = build vermelho). 🟡 = gap conhecido (acende no `protocol_freshness`, advisory).

- ✅ **UC-V01** (`uc-v01`) — busca rápida de cliente/produto, tabela de preços automática, condições (prazo/pagamento/endereço), rascunho × pedido confirmado.
- ✅ **UC-V02** (`uc-v02`) — busca de produto com estoque/prazo visível, desconto com limite, observação por item.
- ✅ **UC-V03** (`uc-v03`) — seletor de tabela de preços, desconto com limite visível, aprovação de desconto.
- 🟡 **UC-V04** — botão de envio com registro de canal+data, estado "Aguardando aprovação", registro da aprovação, histórico de versões. _(sem cobertura)_
- 🟡 **UC-R01** — busca de kits distinta, expansão dos filhos, subtotal do kit, substituir filho, reserva de estoque dos filhos. _(sem cobertura)_
- 🟡 **UC-C01** — formulário de item personalizado (dimensão/material/acabamento/arte), preço em tempo real, observações de produção. _(sem cobertura)_

## Vender sem internet e Pix confirmado (2026-12-24, chaves da empresa)

- `venda_sem_internet` (UC-VLOJ-368 a 371): antes de gravar, a tela pergunta se há internet de verdade. Sem ela, a venda **paga** fica guardada no navegador e vai sozinha quando voltar, com a mesma chave; o servidor grava uma vez só. A fila aparece no topo, com o que falhou e o motivo. Fiado, parcelas, vale, crédito, cupom, leve e pague, peça de outra loja e orçamento pedem internet. A tela precisa estar aberta antes da queda.
- `pix_confirmado_no_caixa` (UC-VLOJ-372 a 375): com conta de cobrança ligada, o Pix abre uma janela com o QR e a venda só grava quando o banco confirma. Pix pago que ficou sem venda é oferecido antes de cobrar outro, sem prazo, inclusive o de venda desfeita. Só quem pode excluir venda conclui sem esperar, e isso fica escrito na venda.
- Desligadas, a tela e o servidor são os de antes.

## Pedido pela grade e preço por quantidade (2026-12-24, chave `pedido_por_grade`)

- "Digitar pela grade" (`_components/PedidoPorGrade`): escolhe a peça, digita numa matriz de tamanho e cor, e as linhas entram na venda. Reabrir a peça traz o que já está na venda, e confirmar troca as linhas dela.
- O preço cai pelas peças do mesmo modelo, conforme as faixas de `/loja/preco-por-quantidade`. Parte da tabela da venda; com promoção, vale o menor preço. Trocar loja, tabela ou cliente refaz o preço das linhas da grade.
- Peça bipada fora da grade conta para a quantidade, mas só ganha a faixa quando a grade dela é confirmada. O servidor refaz a conta ao gravar e recusa a que não confere (UC-VLOJ-500 a 505).

## 2026-12-24 · Aviso de venda sem estoque

- A linha avisa quando a venda leva mais do que a busca mostrou de saldo na loja (`_components/AvisoSemSaldo.tsx`). Só texto: não trava nem muda valor; quem decide se grava é o servidor (UC-VLOJ-608).

## 2026-12-28 · Balcão de peças (regras de suprimentos da empresa)

- `similares_na_venda`, `peca_pelo_carro` e `venda_perdida` (`_components/BalcaoDePecas.tsx`): a venda oferece a peça similar quando falta saldo, acha a peça pelo carro e anota o que o cliente pediu e não havia. A tela nunca troca a peça sozinha.
- `casco_na_venda` (`_components/CascoNaVenda.tsx`): mostra o casco à parte, com o total da venda, o casco e a soma a receber. O casco não entra no total da venda, na nota nem no faturamento; quem calcula e cobra é o servidor.
- Desligadas, a tela e o que ela envia são os de antes. Casos: UC-SUPRI-100 a 107 em `resources/js/Pages/Suprimentos/Painel.casos.md`.

## 2026-12-28 · Peça reservada (US-SELL-088)

- A linha com reserva de outra venda ou OS mostra "7 disponíveis, 3 reservadas" e avisa quando a venda passa do disponível (`@/Components/shared/AvisoPecaReservada`, dados de `GET /sells/pecas-reservadas`). Sem reserva, nada muda na tela.
- A tela nunca trava. Só a empresa que desliga "Vender peça reservada" na Configuração da empresa tem a venda recusada, e quem recusa é o servidor, na trava que já guardava a peça da cliente (`SeparacaoDaLoja::guardadas`, UC-VLOJ-532).
- Pedido do [W] em 2026-12-28. Casos: UC-SRES-01 a 11.
