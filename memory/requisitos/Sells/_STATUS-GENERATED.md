---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Sells · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 84 |
| CU no SDD | 6 |
| Telas (.tsx) | 14 |
| Telas com `casos.md` | 14 |
| UC declarados | 689 |
| UC com teste que os cita | 683 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-SELL-05` sem UC | caso de uso que o exercite — Editar linha em pt-BR sem inflar o decimal |
| `CU-SELL-06` sem UC | caso de uso que o exercite — Venda a prazo (fiado) fecha com saldo devedor |
| `CU-SELL-30` sem UC | caso de uso que o exercite — Enxergar a cobrança num relance |
| `CU-SELL-31` sem UC | caso de uso que o exercite — Reconhecer, na lista, o que já teve devolução |
| `US-SELL-002` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Backend dual Inertia/Blade + feature flag + Pest |
| `US-SELL-003` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Frontend skeleton + AppShellV2 + props contract |
| `US-SELL-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Triagem visibilidade campos (18 → 8 visíveis + 10 colapsávei |
| `US-SELL-005` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Produtos — busca + tabela + cálculos |
| `US-SELL-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pagamento + frete + descontos colapsáveis |
| `US-SELL-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Atalhos + auto-save draft + estados visuais |
| `US-SELL-053` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — FieldError por campo + auto-open details em erro |
| `US-SELL-010` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Investigar State Machines existentes (Repair, Project, mcp_t |
| `US-SELL-011` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Modelar 4 tabelas FSM canônicas (processes + stages + action |
| `US-SELL-012` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Gate de emissão NFe por venda (aplicar FSM canônica em Sale) |
| `US-SELL-013` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Reservas de estoque (stock_reservations) — side-effects FSM  |
| `US-SELL-014` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Multi-documento por venda (transaction_documents poly) — N n |
| `US-SELL-018` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Filtros multi-data com presets Dia/Semana/Mês/Ano + custom · |
| `US-SELL-021` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Especificação campo "Data" (qual data: emissão / NF / fatura |
| `US-SELL-029` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — NFe cancelada via SEFAZ não sofre forceDelete (preserva sequ |
| `US-SELL-030` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — NfeInutilizacaoService — chama SEFAZ + persiste em `nfe_inut |
| `US-SELL-031` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Action FSM crítica (is_critical) exige role explícita (fail- |
| `US-SELL-032` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Observer bloqueia UPDATE direto em current_stage_id (gateway |
| `US-SELL-033` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Processo seed "Venda Com Produção" canônico (9 stages + 12 a |
| `US-SELL-034` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Side-effect `CancelarVendaCascade` orquestra NFe + boleto +  |
| `US-SELL-035` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — UI timeline de transições FSM (drawer + page) · **P2 UX/audi |
| `US-SELL-036` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — FSM rollout — migrar 14 vendas legadas biz=1 via bulk-start- |
| `US-SELL-076` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Cupom de desconto e promoção leve X pague Y no caixa novo |
| `US-SELL-082` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Venda V3 da gráfica aprovada vira uma OS da produção por ite |
| `US-SELL-083` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Painel da produção na gaveta da venda e cartão do gerente (n |
| `US-SELL-084` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pronto para faturar e receber, na gaveta da venda (núcleo da |
| `US-SELL-089` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Dois caixas gravando no mesmo instante não perdem a venda |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-SELL-001 | `desconhecido` | Epic — Migrar /sells/create pra MWART |
| US-SELL-008 | `desconhecido` | QA: audit + smoke biz=1 + canary Wagner 7d + rollback plan |
| US-SELL-040 | `todo` | Pest integration HTTP full do `SellPosController@store` (caminho B) |
| US-SELL-009 | `todo` | Cutover da ROTA LIVRE para a Venda V3 (cadastro e edição) |
| US-SELL-015 | `todo` | Modo "Grade Avançada" — toggle + layout densa base · **P0** |
| US-SELL-016 | `desconhecido` | Multiseleção + ações em lote (imprimir/exportar/agrupar) · **P0** |
| US-SELL-019 | `todo` | Agrupamento drag-to-group por campo do grid · **P1 confirmado** |
| US-SELL-020 | `todo` | Especificação campo "Status" (financeiro vs produção vs fiscal — badges separado |
| US-SELL-022 | `todo` | Sub-linha de produtos por venda (expandir linha) · **P2 confirmado** |
| US-SELL-023 | `todo` | Status produção visível na lista (badge separado) · **P1 (subido!)** |
| US-SELL-024 | `desconhecido` | Campo "venda agrupada" explícito · **P1 (subido!)** |
| US-SELL-025 | `todo` | Botões agrupamento rápido (1-click) · **P3 confirmado** |
| US-SELL-026 | `todo` | Impressão batch de vendas selecionadas (PDF consolidado) · **P2 (subido)** |
| US-SELL-027 | `todo` | Schema discovery dinâmico Grade Avançada · **P0 (subida v2!)** |
| US-SELL-028 | `todo` | Modules/OficinaAuto — schema com multi-placa (cavalo+reboque) · **P1 (emergente  |
| US-SELL-041 | `todo` | NFC-e "emitir agora" no fim do Create (paridade Bling) |
| US-SELL-042 | `todo` | Batch no handlePriceGroupChange — elimina N+1 em /products/list |
| US-SELL-043 | `todo` | Migrar CSS Cowork (.sells-cowork / vd-*) → tokens DS no Sells/Index |
| US-SELL-045 | `desconhecido` | Bug: payload `totals` morto na rede — backend calcula/envia, frontend nunca lê |
| US-SELL-046 | `todo` | Bug: viewMode `grade-avancada` órfão — middleware roteia 6 clientes legacy pra U |
| US-SELL-047 | `todo` | Teste de isolamento multi-tenant REAL da tela Sells (ADR 0093) — gap mascarado p |
| US-SELL-048 | `todo` | Higiene dos snapshots-grep Sells: DELETE/REWRITE por it() (não quarentena) — gat |
| US-SELL-051 | `todo` | Migrar dados históricos transaction_date (timezone/format) — afeta ROTA LIVRE |
| US-SELL-052 | `todo` | Fechar paridade Sells V2 vs Blade (configure-search · quick-add · preço-diferenc |
| US-SELL-056 | `todo` | Keyboard-first coeso no Create — hotkeys configuráveis + Enter-avança + F-key pa |
| US-SELL-057 | `todo` | Skeleton de carregamento no Create + INP < 200ms |
| US-SELL-058 | `desconhecido` | Redesenho do cadastro de venda em tela PARALELA (`/sells/create-v3`) — sem tocar |
| US-SELL-059 | `desconhecido` | Editar venda existente (`/sells/{id}/edit`) — guards de prazo, devolução e tenan |
| US-SELL-062 | `desconhecido` | Listar vendas recorrentes e pausar/retomar (`/sells/subscriptions`) |
| US-SELL-063 | `desconhecido` | Caixa do dia por forma de pagamento e por origem (`/vendas/caixa`) |
| US-SELL-064 | `desconhecido` | Listar vendas de POS com rodapé de totais (`/pos`) |
| US-SELL-065 | `desconhecido` | Cadastro de descontos com ver × editar (`/discount`) |
| US-SELL-066 | `desconhecido` | Devolução de venda em React — lista e registro (`/sell-return`) |
| US-SELL-068 | `desconhecido` | Orçamento aberto avisa que o custo mudou (UC-FLX-34) |
| US-SELL-069 | `desconhecido` | Orçamento abaixo da margem mínima só vira venda com aprovação (UC-FLX-35) |
| US-SELL-072 | `desconhecido` | Venda com nota ou pagamento trava itens e valores — **P1** |
| US-SELL-074 | `todo` | Cliente aprova o orçamento pelo link público, e a aprovação vira pedido |
| US-SELL-085 | `desconhecido` | Fila de remessas: status de envio, entregador e romaneio (`/shipments`) |
| US-SELL-086 | `desconhecido` | Venda V3 grava o plano de parcelas: um título a receber por parcela, com forma e |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-11 | Index | 🧪 aguarda veredito da lane |
| UC-CARNED-01 | Edit | 🧪 aguarda veredito da lane |
| UC-CARNED-02 | Edit | 🧪 aguarda veredito da lane |
| UC-CIDX-06 | Create | 🧪 aguarda veredito da lane |
| UC-CIDX-09 | Create | 🧪 aguarda veredito da lane |
| UC-COMR-01 | Show | 🧪 aguarda veredito da lane |
| UC-COMR-02 | Show | 🧪 aguarda veredito da lane |
| UC-COMR-03 | Show | 🧪 aguarda veredito da lane |
| UC-COMR-04 | Show | 🧪 aguarda veredito da lane |
| UC-COMR-05 | Show | 🧪 aguarda veredito da lane |
| UC-CONS-01 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONS-01B | Consignacao/Index | 📝 sem_teste |
| UC-CONS-02 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONS-03 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONS-04 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONS-05 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONS-06 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-CONSAC-01 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-02 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-03 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-04 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-05 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-06 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-07 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-08 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-09 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-10 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-11 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-12 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CONSAC-13 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-CRISS-01 | Index | 🧪 aguarda veredito da lane |
| UC-CVMAT-06 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-CVMUD-30 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-DRAFT-01 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-02 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-03 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-04 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-05 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-06 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-07 | Drafts | 🧪 aguarda veredito da lane |
| UC-DRAFT-08 | Drafts | 🧪 aguarda veredito da lane |
| UC-ENTR-01 | Show | 🧪 aguarda veredito da lane |
| UC-ENTR-02 | Show | 🧪 aguarda veredito da lane |
| UC-ENTR-03 | Show | 🧪 aguarda veredito da lane |
| UC-ENTR-04 | Show | 🧪 aguarda veredito da lane |
| UC-FLX-02 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-04 | Quotations | 🧪 aguarda veredito da lane |
| UC-FLX-05 | Create | 🧪 aguarda veredito da lane |
| UC-FLX-06 | Quotations | 🧪 aguarda veredito da lane |
| UC-FLX-14 | Drafts | 🧪 aguarda veredito da lane |
| UC-FLX-19 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-23 | Show | 🧪 aguarda veredito da lane |
| UC-FLX-25 | Show | 🧪 aguarda veredito da lane |
| UC-FLX-28 | Create | 🧪 aguarda veredito da lane |
| UC-FLX-30 | Create | 🧪 aguarda veredito da lane |
| UC-FLX-34 | Show | 🧪 aguarda veredito da lane |
| UC-FLX-35 | Drafts | 🧪 aguarda veredito da lane |
| UC-FNFSE-12 | Index | 🧪 aguarda veredito da lane |
| UC-FRENTE-01 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-02 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-03 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-04 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-05 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-06 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-07 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-FRENTE-08 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-GRADL-01 | Create | 🧪 aguarda veredito da lane |
| UC-GRADL-02 | Create | 🧪 aguarda veredito da lane |
| UC-JUNICA-32 | Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-36 | Edit | 🧪 aguarda veredito da lane |
| UC-JUROF-03 | Index | 🧪 aguarda veredito da lane |
| UC-MODIF-18 | Drafts | 🧪 aguarda veredito da lane |
| UC-MOTOR-280 | Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-283 | Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-300 | Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-306 | Index | 🧪 aguarda veredito da lane |
| UC-NFSEM-15 | Show | 🧪 aguarda veredito da lane |
| UC-NFTR-32 | Index | 🧪 aguarda veredito da lane |
| UC-OAC-01 | Quotations | 🧪 aguarda veredito da lane |
| UC-OAC-02 | Quotations | 🧪 aguarda veredito da lane |
| UC-OAC-03 | Quotations | 🧪 aguarda veredito da lane |
| UC-OAC-04 | Quotations | 🧪 aguarda veredito da lane |
| UC-OAC-05 | Quotations | 🧪 aguarda veredito da lane |
| UC-PCLIB-04 | Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-08 | Create | 🧪 aguarda veredito da lane |
| UC-PCPRZ-01 | Quotations | 🧪 aguarda veredito da lane |
| UC-PCROT-15 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-PCROT-16 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-PIDX-53 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-POS-01 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-02 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-03 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-04 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-05 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-06 | Pos/Index | 🧪 stub (não executa) |
| UC-POS-07 | Pos/Index | 🧪 stub (não executa) |
| UC-POS-08 | Pos/Index | 🧪 stub (não executa) |
| UC-POS-09 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-10 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-11 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-12 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-13 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-POS-14 | Pos/Index | 🧪 aguarda veredito da lane |
| UC-QUO-01 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-05 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-06 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-07 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-08 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-09 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-10 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-11 | Index | 🧪 aguarda veredito da lane |
| UC-QUO-12 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-13 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-14 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-15 | Drafts | 🧪 aguarda veredito da lane |
| UC-QUO-16 | Quotations | 🧪 aguarda veredito da lane |
| UC-QUO-17 | Quotations | 🧪 aguarda veredito da lane |
| UC-REM-01 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-02 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-03 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-04 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-05 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-06 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-07 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-08 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-09 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-10 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-11 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-12 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-13 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-14 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REM-15 | Shipments/Index | 🧪 aguarda veredito da lane |
| UC-REQMIN-01 | Index | 🧪 aguarda veredito da lane |
| UC-S01 | Create | 🧪 aguarda veredito da lane |
| UC-S02 | Create | 🧪 aguarda veredito da lane |
| UC-S03 | Create | 🧪 aguarda veredito da lane |
| UC-S04 | Create | 🧪 aguarda veredito da lane |
| UC-S05 | Create | 🧪 aguarda veredito da lane |
| UC-S06 | Create | 🧪 aguarda veredito da lane |
| UC-S07 | Create | 🧪 aguarda veredito da lane |
| UC-S08 | Create | 🧪 aguarda veredito da lane |
| UC-S09 | Create | 🧪 aguarda veredito da lane |
| UC-S10 | Create | 🧪 aguarda veredito da lane |
| UC-S11 | Index | 🧪 aguarda veredito da lane |
| UC-S12 | Index | 🧪 aguarda veredito da lane |
| UC-S13 | Create | 🧪 aguarda veredito da lane |
| UC-S14 | Create | 🧪 aguarda veredito da lane |
| UC-S15 | Create | 🧪 aguarda veredito da lane |
| UC-S16 | Create | 🧪 aguarda veredito da lane |
| UC-S17 | Create | 🧪 aguarda veredito da lane |
| UC-S18 | Create | 🧪 aguarda veredito da lane |
| UC-S19 | Create | 🧪 aguarda veredito da lane |
| UC-S1X | Index | 📝 sem_teste |
| UC-S20 | Create | 🧪 aguarda veredito da lane |
| UC-S21 | Create | 🧪 aguarda veredito da lane |
| UC-S22 | Create | 🧪 aguarda veredito da lane |
| UC-S23 | Create | 🧪 aguarda veredito da lane |
| UC-S24 | Create | 🧪 aguarda veredito da lane |
| UC-S25 | Create | 🧪 aguarda veredito da lane |
| UC-S26 | Create | 🧪 aguarda veredito da lane |
| UC-S30 | Create | 🧪 aguarda veredito da lane |
| UC-SADI-01 | Create | 🧪 aguarda veredito da lane |
| UC-SADI-02 | Create | 🧪 aguarda veredito da lane |
| UC-SADI-03 | Create | 🧪 aguarda veredito da lane |
| UC-SALDO-01 | Create | 🧪 aguarda veredito da lane |
| UC-SALDO-02 | Create | 🧪 aguarda veredito da lane |
| UC-SALDO-03 | Create | 🧪 aguarda veredito da lane |
| UC-SBON-01 | Create | 🧪 aguarda veredito da lane |
| UC-SBON-02 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-03 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-04 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-05 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-06 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-07 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-08 | Index | 🧪 aguarda veredito da lane |
| UC-SBON-09 | Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-01 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-02 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-03 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-04 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-05 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-06 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-07 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-08 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-09 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-10 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-11 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-12 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-13 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-14 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-15 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-16 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-17 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-18 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-19 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-20 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-21 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-22 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-23 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-24 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-25 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-26 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-27 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-28 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-29 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-30 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-31 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCAIXA-32 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-SCLI-01 | Create | 🧪 aguarda veredito da lane |
| UC-SCLI-02 | Create | 🧪 aguarda veredito da lane |
| UC-SCOND-01 | Create | 🧪 aguarda veredito da lane |
| UC-SCOND-02 | Create | 🧪 aguarda veredito da lane |
| UC-SCOND-03 | Create | 🧪 aguarda veredito da lane |
| UC-SDEV-01 | Index | 🧪 aguarda veredito da lane |
| UC-SDEV-02 | Index | 🧪 aguarda veredito da lane |
| UC-SDLJ-01 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-02 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-03 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-04 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-05 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-06 | Create | 🧪 aguarda veredito da lane |
| UC-SDLJ-07 | Create | 🧪 aguarda veredito da lane |
| UC-SDT-01 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-01 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-02 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-03 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-04 | Edit | 🧪 aguarda veredito da lane |
| UC-SDUP-05 | Index | 🧪 aguarda veredito da lane |
| UC-SDUP-06 | Index | 🧪 aguarda veredito da lane |
| UC-SDUP-07 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-08 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-09 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-10 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-11 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-12 | Create | 🧪 aguarda veredito da lane |
| UC-SDUP-13 | Create | 🧪 aguarda veredito da lane |
| UC-SEDIT-01 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-02 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-03 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-04 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-05 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-06 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-07 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-08 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-09 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-10 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-11 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-12 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-13 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-14 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-15 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-16 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEDIT-17 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-18 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-19 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-20 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-21 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-22 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-23 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-24 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-25 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-26 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-31 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-40 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-41 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-42 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-43 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-44 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-45 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-46 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-47 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-48 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-49 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-50 | Create | 🧪 aguarda veredito da lane |
| UC-SEDIT-51 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-52 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-53 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-54 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-55 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-56 | Create | 🧪 aguarda veredito da lane |
| UC-SEDIT-57 | Edit | 🧪 aguarda veredito da lane |
| UC-SEDIT-58 | Edit | 🧪 aguarda veredito da lane |
| UC-SEGU-38 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SEGU-41 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SH-01 | Index | 🧪 aguarda veredito da lane |
| UC-SH-02 | Index | 🧪 aguarda veredito da lane |
| UC-SH-03 | Index | 🧪 aguarda veredito da lane |
| UC-SH-04 | Index | 🧪 aguarda veredito da lane |
| UC-SH-05 | Index | 🧪 aguarda veredito da lane |
| UC-SH-06 | Index | 🧪 aguarda veredito da lane |
| UC-SH-10 | Index | 🧪 aguarda veredito da lane |
| UC-SH-11 | Index | 🧪 aguarda veredito da lane |
| UC-SH-12 | Index | 🧪 aguarda veredito da lane |
| UC-SH-13 | Index | 🧪 aguarda veredito da lane |
| UC-SH-14 | Index | 🧪 aguarda veredito da lane |
| UC-SH-15 | Index | 🧪 aguarda veredito da lane |
| UC-SH-16 | Index | 🧪 aguarda veredito da lane |
| UC-SH-17 | Index | 🧪 aguarda veredito da lane |
| UC-SH-18 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SH-19 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-SH-20 | Index | 🧪 aguarda veredito da lane |
| UC-SH-21 | Index | 🧪 aguarda veredito da lane |
| UC-SH-22 | Index | 🧪 aguarda veredito da lane |
| UC-SH-23 | Index | 🧪 aguarda veredito da lane |
| UC-SH-24 | Index | 🧪 aguarda veredito da lane |
| UC-SH-25 | Index | 🧪 aguarda veredito da lane |
| UC-SH-26 | Index | 🧪 aguarda veredito da lane |
| UC-SH-28 | Index | 🧪 aguarda veredito da lane |
| UC-SH-29 | Index | 🧪 aguarda veredito da lane |
| UC-SH-30 | Index | 🧪 aguarda veredito da lane |
| UC-SH-31 | Index | 🧪 aguarda veredito da lane |
| UC-SH-32 | Index | 🧪 aguarda veredito da lane |
| UC-SH-33 | Index | 🧪 aguarda veredito da lane |
| UC-SH-34 | Index | 🧪 aguarda veredito da lane |
| UC-SH-35 | Index | 🧪 aguarda veredito da lane |
| UC-SH-36 | Index | 🧪 aguarda veredito da lane |
| UC-SHELL-09 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-01 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-02 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-03 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-04 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-05 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-06 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-07 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-08 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-09 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-10 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-11 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-12 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-13 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-14 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-15 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-16 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-17 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-18 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-19 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-20 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-21 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-22 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-23 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-24 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-41 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-42 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-43 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-44 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-45 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-46 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-47 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-48 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-49 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-50 | Index | 🧪 aguarda veredito da lane |
| UC-SIDX-51 | Index | 🧪 aguarda veredito da lane |
| UC-SPRE-01 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-02 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-03 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-04 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-05 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-06 | Create | 🧪 aguarda veredito da lane |
| UC-SPRE-07 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-01 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-02 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-03 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-04 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-05 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-06 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-07 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-08 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-09 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-10 | Create | 🧪 aguarda veredito da lane |
| UC-SRES-11 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-01 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-02 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-03 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-04 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-05 | Create | 🧪 aguarda veredito da lane |
| UC-SRP-06 | Create | 🧪 aguarda veredito da lane |
| UC-SSUB-01 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-02 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-03 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-04 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-05 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-06 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-SSUB-07 | Subscriptions | 🧪 aguarda veredito da lane |
| UC-TEF-01 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-02 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-03 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-04 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-05 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-06 | Create | 🧪 aguarda veredito da lane |
| UC-TEF-07 | Create | 🧪 aguarda veredito da lane |
| UC-TRB-05 | Index | 📝 sem_teste |
| UC-TRB-16 | Create | 📝 sem_teste |
| UC-TRB-24 | Create | 📝 sem_teste |
| UC-TRB-33 | Index | 📝 sem_teste |
| UC-TROCP-03 | Index | 🧪 aguarda veredito da lane |
| UC-V2OFF-01 | Create | 🧪 aguarda veredito da lane |
| UC-V2OFF-02 | Create | 🧪 aguarda veredito da lane |
| UC-V2OFF-03 | Create | 🧪 aguarda veredito da lane |
| UC-V2OFF-04 | Create | 🧪 aguarda veredito da lane |
| UC-V2OFF-05 | Create | 🧪 aguarda veredito da lane |
| UC-V2PIX-01 | Create | 🧪 aguarda veredito da lane |
| UC-V2PIX-02 | Create | 🧪 aguarda veredito da lane |
| UC-V2PIX-03 | Create | 🧪 aguarda veredito da lane |
| UC-V301 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V302 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V303 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V320 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V330 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V331 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V332 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V333 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V334 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V335 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V336 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V337 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V340 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V341 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V342 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V343 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V344 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V345 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V346 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V350 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V351 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V352 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V353 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V354 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V355 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V356 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V360 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V361 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V362 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V363 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V364 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V365 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V366 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V367 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V368 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V369 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V370 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V371 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V372 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V373 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V374 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V380 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V381 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V382 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V383 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V384 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V385 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V386 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V387 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V388 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V389 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V390 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V391 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V392 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V393 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V394 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V395 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V396 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V397 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V398 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V399 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V3ADI-01 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V400 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V401 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V402 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V403 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V404 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V405 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V406 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V407 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V408 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V409 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V410 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V411 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V412 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V413 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V414 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V415 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V416 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V417 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V418 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V419 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V420 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V421 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V422 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V423 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V424 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V425 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V426 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V427 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V428 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V429 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V430 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V431 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V432 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V433 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V434 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V435 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V436 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V440 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V441 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V442 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V443 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V444 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V445 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V446 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V447 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V448 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V449 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V450 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V451 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V452 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V453 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V454 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V455 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V456 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V457 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V458 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V459 | Create | 🧪 aguarda veredito da lane |
| UC-V460 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V461 | Create | 🧪 aguarda veredito da lane |
| UC-V462 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V463 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V464 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V465 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V466 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V467 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V468 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V469 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V470 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V471 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V472 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V473 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V474 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V475 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V476 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V477 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V478 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V479 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V480 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-V481 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-VALC-01 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-02 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-03 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-04 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-05 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-06 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-07 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-08 | Create | 🧪 aguarda veredito da lane |
| UC-VALC-09 | Create | 🧪 aguarda veredito da lane |
| UC-VALEP-04 | Create | 🧪 aguarda veredito da lane |
| UC-VALEP-05 | Create | 🧪 aguarda veredito da lane |
| UC-VAPI-01 | Index | 🧪 aguarda veredito da lane |
| UC-VAPI-02 | Index | 🧪 aguarda veredito da lane |
| UC-VAPI-03 | Index | 🧪 aguarda veredito da lane |
| UC-VAPI-04 | Index | 🧪 aguarda veredito da lane |
| UC-VCAN-01 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-02 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-03 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-04 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-05 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-06 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-07 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-08 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-09 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-10 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-11 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-12 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-13 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-14 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-15 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-16 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-17 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-18 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-19 | Show | 🧪 aguarda veredito da lane |
| UC-VCAN-20 | Index | 🧪 aguarda veredito da lane |
| UC-VCAN-21 | Show | 🧪 aguarda veredito da lane |
| UC-VCOB-01 | Show | 🧪 aguarda veredito da lane |
| UC-VCOB-02 | Show | 🧪 aguarda veredito da lane |
| UC-VCOB-03 | Show | 🧪 aguarda veredito da lane |
| UC-VCOB-04 | Show | 🧪 aguarda veredito da lane |
| UC-VCOB-05 | Show | 🧪 aguarda veredito da lane |
| UC-VCUP-01 | Create | 🧪 aguarda veredito da lane |
| UC-VCUP-02 | Create | 🧪 aguarda veredito da lane |
| UC-VCUP-03 | Create | 🧪 aguarda veredito da lane |
| UC-VCUP-04 | Create | 🧪 aguarda veredito da lane |
| UC-VCUP-05 | Create | 🧪 aguarda veredito da lane |
| UC-VEXC-01 | Index | 🧪 aguarda veredito da lane |
| UC-VEXC-02 | Index | 🧪 aguarda veredito da lane |
| UC-VEXC-03 | Index | 🧪 aguarda veredito da lane |
| UC-VEXC-04 | Index | 🧪 aguarda veredito da lane |
| UC-VEXC-05 | Index | 🧪 aguarda veredito da lane |
| UC-VEXC-06 | Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-100 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-106 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-VLOJ-130 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-133 | Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-200 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-372 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-VLOJ-597 | Edit | 🧪 aguarda veredito da lane |
| UC-VLOJ-650 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-712 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-716 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-720 | Consignacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-721 | Consignacao/Acerto | 🧪 aguarda veredito da lane |
| UC-VLOJ-724 | Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-730 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-736 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-780 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-801 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-821 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-825 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-826 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-827 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-828 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-829 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-830 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VLOJ-831 | Pos/FrenteDeCaixa | 🧪 aguarda veredito da lane |
| UC-VNUM-01 | Create | 🧪 aguarda veredito da lane |
| UC-VNUM-02 | Create | 🧪 aguarda veredito da lane |
| UC-VNUM-03 | Create | 🧪 aguarda veredito da lane |
| UC-VNUM-04 | Create | 🧪 aguarda veredito da lane |
| UC-VOFF-01 | Create | 🧪 aguarda veredito da lane |
| UC-VOFF-02 | Create | 🧪 aguarda veredito da lane |
| UC-VOFF-03 | Create | 🧪 aguarda veredito da lane |
| UC-VOFF-04 | Create | 🧪 aguarda veredito da lane |
| UC-VSHOW-01 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-02 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-03 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-04 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-05 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-06 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-07 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-08 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-09 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-10 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-11 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-12 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-13 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-14 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-17 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-20 | Quotations | 🧪 aguarda veredito da lane |
| UC-VSHOW-21 | Quotations | 🧪 aguarda veredito da lane |
| UC-VSHOW-22 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-23 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-24 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-25 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-26 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-27 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-28 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-29 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-30 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-31 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-32 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-34 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-35 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-36 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-37 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-38 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-41 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-42 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-43 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-44 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-45 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-46 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-47 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-48 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-49 | CreateV3 | 🧪 aguarda veredito da lane |
| UC-VSHOW-50 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-51 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-52 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-53 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-54 | Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-55 | Show | 🧪 aguarda veredito da lane |
| UC-VSHOW-56 | Show | 🧪 aguarda veredito da lane |
| UC-VST-01 | Create | 🧪 aguarda veredito da lane |
| UC-VST-02 | Create | 🧪 aguarda veredito da lane |
| UC-VST-03 | Create | 🧪 aguarda veredito da lane |
| UC-VST-04 | Create | 🧪 aguarda veredito da lane |
| UC-VST-05 | Create | 🧪 aguarda veredito da lane |
| UC-VST-06 | Create | 🧪 aguarda veredito da lane |
| UC-VST-07 | Create | 🧪 aguarda veredito da lane |
| UC-VST-08 | Create | 🧪 aguarda veredito da lane |
| UC-VST-09 | Create | 🧪 aguarda veredito da lane |
| UC-VST-10 | Create | 🧪 aguarda veredito da lane |
| UC-VST-11 | Create | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
