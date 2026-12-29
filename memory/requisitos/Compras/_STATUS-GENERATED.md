---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Compras · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 37 |
| CU no SDD | 17 |
| Telas (.tsx) | 49 |
| Telas com `casos.md` | 49 |
| UC declarados | 184 |
| UC com teste que os cita | 184 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-COM-06` sem UC | caso de uso que o exercite — Agir sobre a compra pelo menu Ações |
| `CU-COM-09` sem UC | caso de uso que o exercite — Importar DF-e recebida como compra |
| `CU-CFX-01` sem UC | caso de uso que o exercite — Pedir material pela requisição |
| `CU-CFX-02` sem UC | caso de uso que o exercite — Cotar entre fornecedores |
| `CU-CFX-03` sem UC | caso de uso que o exercite — Fazer o pedido, com alçada |
| `CU-CFX-04` sem UC | caso de uso que o exercite — Receber o pedido, em partes |
| `CU-CFX-05` sem UC | caso de uso que o exercite — Atualizar o custo no recebimento |
| `CU-CFX-06` sem UC | caso de uso que o exercite — Gerar o título a pagar |
| `CU-CFX-07` sem UC | caso de uso que o exercite — Devolver ao fornecedor |
| `CU-CFX-08` sem UC | caso de uso que o exercite — Lançar a compra pela nota recebida |
| `US-COM-003` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — — Importar XML DF-e como compra (GAP NOVO) |
| `US-COM-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pest cross-tenant biz=1 vs biz=99 (4 testes) |
| `US-COM-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Fix business_id source: auth() em vez de session() + abort_i |
| `US-COM-009` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Validar JOIN scope contacts.business_id em TransactionUtil:: |
| `US-COM-011` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Teste E2E de cálculo custo/total/estoque da compra (Tier 0 v |
| `US-COM-012` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Matching automático XML→produto (EAN + xProd; fallback manua |
| `US-COM-013` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Recebimento parcial (qty recebida por linha ≠ pedida + trâns |
| `US-COM-024` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Custo do insumo numa data, pelo método da empresa (UC-FLX-38 |
| `US-COM-026` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Compra recebida aplica a regra de custo e preço (UC-FLX-17) |
| `US-COM-027` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Estoque mínimo vira requisição de compra (UC-FLX-19) — **P2* |
| `US-COM-030` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — MRP: necessidade de compra somando todas as OS, com prazo do |
| `US-COM-031` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Cotação de compra entre fornecedores — **P1** |
| `US-COM-032` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Aprovação do pedido de compra por alçada de valor — **P2** |
| `US-COM-034` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inspeção de qualidade no recebimento da compra — **P2** |
| `US-COM-036` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tela de cotação entre fornecedores, com frete e o que já foi |
| `US-COM-028` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Aprovar ou recusar o preço proposto no detalhe da compra (UC |
| `US-COM-029` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Compra a partir de pedido não aceita pedido nem linha de out |
| `US-COM-037` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Editar a compra sem perder unidade, câmbio, lote, validade n |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-COM-001 | `in` | — Cockpit `/compras` (lista paginada + 4 KPIs + drawer) |
| US-COM-002 | `desconhecido` | — Criar compra manual |
| US-COM-004 | `desconhecido` | — Deprecar `/purchases` legacy |
| US-COM-005 | `in` | — Entrada matricial tam×cor (GradeMatrixInput) |
| US-COM-008 | `desconhecido` | Throttle 60/1 em /compras + FormRequest ListarComprasRequest |
| US-COM-010 | `todo` | Adicionar Compras em config/governance/module_clients.yaml (Larissa biz=4 piloto |
| US-COM-014 | `todo` | FSM de estágios PERSISTIDA + auditável |
| US-COM-015 | `todo` | Teste de invariante de estoque no fluxo de entrada |
| US-COM-016 | `todo` | Cobrir fluxo `/compras`→contas a pagar (Observer Financeiro) com teste |
| US-COM-017 | `cancelled` | ~~PiiRedactor no Drawer de compra~~ → RETIRADA (2026-07-03) |
| US-COM-018 | `todo` | Autosave rascunho de compra (`localStorage` `{biz}.{user}` debounced) |
| US-COM-019 | `wontfix` | ~~Eager-load `->with(['contact','location'])` em `listarCompras().paginate()`~~  |
| US-COM-021 | `cancelled` | ~~Investigar flakiness das baselines dark/empty do VRT e reabilitar no gate L2~~ |
| US-COM-022 | `todo` | Lane required de Compras vira árvore-menos-quarentena (vermelha no main há 5 run |
| US-COM-023 | `todo` | Teste de 7 dias do cockpit Compras na ROTA LIVRE (biz=4) |
| US-COM-025 | `desconhecido` | Rastreio do rolo: em que OS cada fração da mídia foi usada (UC-FLX-18) — **P2** |
| US-COM-033 | `todo` | Avaliação automática do fornecedor por entrega — **P3** |
| US-COM-035 | `todo` | Marca "a conferir" na compra do Delphi ligada ao produto errado — **P1** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-ACELJ-01 | AcertoEntreLojas/Index | 🧪 aguarda veredito da lane |
| UC-ACELJ-02 | AcertoEntreLojas/Index | 🧪 aguarda veredito da lane |
| UC-ACELJ-03 | AcertoEntreLojas/Index | 🧪 aguarda veredito da lane |
| UC-ALCOM-01 | AlcadaDaCompra/Index | 🧪 aguarda veredito da lane |
| UC-ATEL-01 | Atendimento/Index | 🧪 aguarda veredito da lane |
| UC-ATEL-02 | Atendimento/Index | 🧪 aguarda veredito da lane |
| UC-CAMPL-01 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CAMPL-02 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-CANIL-01 | Canais/Index | 🧪 aguarda veredito da lane |
| UC-CMP-01 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-02 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-03 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-04 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-05 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-06 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-07 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-08 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-09 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-10 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-11 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-12 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-13 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-14 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-15 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-16 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-17 | Index | 🧪 aguarda veredito da lane |
| UC-CMP-18 | Index | 🧪 aguarda veredito da lane |
| UC-COMPL-01 | Comparar/Index | 🧪 aguarda veredito da lane |
| UC-CONF-01 | Conferencia | 🧪 aguarda veredito da lane |
| UC-CONF-02 | Conferencia | 🧪 aguarda veredito da lane |
| UC-CONF-03 | Conferencia | 🧪 aguarda veredito da lane |
| UC-CONSIG-01 | Consignado/Index | 🧪 aguarda veredito da lane |
| UC-COTA-01 | Cotacoes | 🧪 aguarda veredito da lane |
| UC-COTA-02 | Cotacoes | 🧪 aguarda veredito da lane |
| UC-COTA-03 | Cotacoes | 🧪 aguarda veredito da lane |
| UC-COTA-04 | Cotacoes | 🧪 aguarda veredito da lane |
| UC-COTA-05 | Cotacoes | 🧪 aguarda veredito da lane |
| UC-DCORL-01 | DevolucaoPeloCorreio/Index | 🧪 aguarda veredito da lane |
| UC-DCREG-09 | Index | 🧪 aguarda veredito da lane |
| UC-DIVCOM-01 | DistribuirCompra/Index | 🧪 aguarda veredito da lane |
| UC-ENTXML-01 | EntradaXml/Index | 🧪 aguarda veredito da lane |
| UC-ENTXML-02 | EntradaXml/Index | 🧪 aguarda veredito da lane |
| UC-ENTXML-03 | EntradaXml/Index | 🧪 aguarda veredito da lane |
| UC-ENTXML-04 | EntradaXml/Index | 🧪 aguarda veredito da lane |
| UC-ENVIO-01 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-ENVIO-02 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-FECHL-01 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-FIDEL-01 | Fidelidade/Index | 🧪 aguarda veredito da lane |
| UC-FPADL-01 | ForaDoPadrao/Index | 🧪 aguarda veredito da lane |
| UC-GRUPL-01 | Grupos/Index | 🧪 aguarda veredito da lane |
| UC-GRUPL-02 | Grupos/Index | 🧪 aguarda veredito da lane |
| UC-IAL-01 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-IAL-02 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-IAL-03 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-IAL-04 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-IAL-05 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-IAL-06 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-LAJU-01 | Ajustes/Index | 🧪 aguarda veredito da lane |
| UC-LAJU-02 | Ajustes/Index | 🧪 aguarda veredito da lane |
| UC-LAUPA-01 | AutoatendimentoPainel/Index | 🧪 aguarda veredito da lane |
| UC-LAUPA-02 | AutoatendimentoPainel/Index | 🧪 aguarda veredito da lane |
| UC-LAUPA-03 | AutoatendimentoPainel/Index | 🧪 aguarda veredito da lane |
| UC-LAUTO-01 | Autoatendimento/Index | 🧪 aguarda veredito da lane |
| UC-LAUTO-02 | Autoatendimento/Index | 🧪 aguarda veredito da lane |
| UC-LAUTO-03 | Autoatendimento/Index | 🧪 aguarda veredito da lane |
| UC-LENTR-01 | Entradas/Index | 🧪 aguarda veredito da lane |
| UC-LENTR-02 | Entradas/Index | 🧪 aguarda veredito da lane |
| UC-LFACC-01 | Faccao/Index | 🧪 aguarda veredito da lane |
| UC-LFACC-02 | Faccao/Index | 🧪 aguarda veredito da lane |
| UC-LFACC-03 | Faccao/Index | 🧪 aguarda veredito da lane |
| UC-LFOTO-01 | FotoDaPeca/Index | 🧪 aguarda veredito da lane |
| UC-LFOTO-02 | FotoDaPeca/Index | 🧪 aguarda veredito da lane |
| UC-LFOTO-03 | FotoDaPeca/Index | 🧪 aguarda veredito da lane |
| UC-LFRAN-01 | Franquias/Index | 🧪 aguarda veredito da lane |
| UC-LFRAN-02 | Franquias/Index | 🧪 aguarda veredito da lane |
| UC-LFRAN-03 | Franquias/Index | 🧪 aguarda veredito da lane |
| UC-LFUN-01 | CompraDaFuncionaria/Index | 🧪 aguarda veredito da lane |
| UC-LPED-01 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-LPED-02 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-LPED-03 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-LPED-04 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-LREPA-01 | Repasses/Index | 🧪 aguarda veredito da lane |
| UC-LREPA-02 | Repasses/Index | 🧪 aguarda veredito da lane |
| UC-LTEND-01 | Tendencias/Index | 🧪 aguarda veredito da lane |
| UC-LTEND-02 | Tendencias/Index | 🧪 aguarda veredito da lane |
| UC-MAISV-01 | MaisVendidas/Index | 🧪 aguarda veredito da lane |
| UC-METAL-01 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-METAL-02 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-METAL-03 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-NTRAN-01 | NotasDeTransferencia/Index | 🧪 aguarda veredito da lane |
| UC-NTRAN-02 | NotasDeTransferencia/Index | 🧪 aguarda veredito da lane |
| UC-ORCL-01 | Orcamento/Index | 🧪 aguarda veredito da lane |
| UC-PACKS-01 | Packs/Index | 🧪 aguarda veredito da lane |
| UC-PCAGM-02 | Index | 🧪 aguarda veredito da lane |
| UC-PQTDL-01 | PrecoPorQuantidade/Index | 🧪 aguarda veredito da lane |
| UC-PREVL-01 | Previsao/Index | 🧪 aguarda veredito da lane |
| UC-PREVL-02 | Previsao/Index | 🧪 aguarda veredito da lane |
| UC-QUALI-01 | Qualidade/Index | 🧪 aguarda veredito da lane |
| UC-RECEL-01 | Recebimento/Index | 🧪 aguarda veredito da lane |
| UC-RECEL-02 | Recebimento/Index | 🧪 aguarda veredito da lane |
| UC-REGRAL-01 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-REGRAL-02 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-REGRAL-03 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-REGRAL-04 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-REGRAL-05 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-REMPL-01 | RemarcacaoProgramada/Index | 🧪 aguarda veredito da lane |
| UC-REMPL-02 | RemarcacaoProgramada/Index | 🧪 aguarda veredito da lane |
| UC-RESL-01 | Resumo/Index | 🧪 aguarda veredito da lane |
| UC-RESL-02 | Resumo/Index | 🧪 aguarda veredito da lane |
| UC-SALAL-01 | Salao/Index | 🧪 aguarda veredito da lane |
| UC-SEPAL-01 | Separacao/Index | 🧪 aguarda veredito da lane |
| UC-SEPAL-02 | Separacao/Index | 🧪 aguarda veredito da lane |
| UC-TROUL-01 | TrocaDeOutraLoja/Index | 🧪 aguarda veredito da lane |
| UC-VALEP-01 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-VALEP-02 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-VALEP-03 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-VDIVL-01 | VendaDividida/Index | 🧪 aguarda veredito da lane |
| UC-VEZ-01 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VEZ-02 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VEZ-03 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VEZ-04 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-163 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-164 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-165 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-166 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-167 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-168 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-169 | Colecao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-175 | MinimoMaximo/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-176 | MinimoMaximo/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-177 | MinimoMaximo/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-178 | MinimoMaximo/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-220 | ValePresente/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-227 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-231 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-300 | EntradaXml/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-315 | Packs/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-320 | AlcadaDaCompra/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-325 | Consignado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-330 | DistribuirCompra/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-335 | Qualidade/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-350 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-358 | Ajustes/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-363 | CompraDaFuncionaria/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-400 | Recebimento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-405 | TrocaDeOutraLoja/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-408 | Separacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-420 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-425 | VendaDividida/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-430 | ForaDoPadrao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-435 | Canais/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-440 | DevolucaoPeloCorreio/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-445 | Salao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-450 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-455 | Ia/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-460 | MaisVendidas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-462 | Resumo/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-466 | Atendimento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-470 | RemarcacaoProgramada/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-474 | Orcamento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-475 | Previsao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-478 | Grupos/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-481 | Comparar/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-500 | PrecoPorQuantidade/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-510 | Fidelidade/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-520 | Campanhas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-560 | Pedidos/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-562 | Repasses/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-569 | Entradas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-572 | Faccao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-579 | FotoDaPeca/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-660 | NotasDeTransferencia/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-670 | AcertoEntreLojas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-680 | Autoatendimento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-688 | Franquias/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-698 | Tendencias/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-722 | ListaDaVez/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-740 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-742 | Fechamento/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-752 | Regras/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-753 | TrocaDeOutraLoja/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-754 | Metas/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-755 | Faccao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-759 | AutoatendimentoPainel/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
