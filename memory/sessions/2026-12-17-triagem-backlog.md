---
date: "2026-12-17"
topic: "Triagem do backlog sem dono (673 US) e da trilha NF-e Gold — proposta para o [W] aprovar"
authors: ["C"]
related_adrs: ["0070-jira-style-task-management-current-md-removed", "0105-cliente-como-sinal-guiar-sem-mandar", "0116-pivot-gold-manifestacao-destinatario-emenda-0115"]
---

# Triagem do backlog sem dono

> **Só proposta.** Nenhuma task foi mexida. Nada aqui muda status, dono ou cycle: cada ação em lote abaixo espera o "sim" do [W].
> A decisão de arquivar é do [W]; o agente classifica e propõe. A ADR 0105 vale para o agente, não contra pedido do [W] (ADR 0382).
> Sem PII e sem valores.

## 1. De onde vêm os números

- **Fonte:** a própria regra do brief, `php artisan mcp:tasks:unassigned --json`, rodada no container `oimpresso-mcp` do CT 100 em 2026-12-17 15:44 BRT. É a mesma função (`McpTasksUnassignedCommand::detectarNaoAtribuidas`) que gera a linha do brief, então não tem régua paralela.
- **Resultado vivo:** **673** US `todo` (o brief de 2h antes dizia 674; uma saiu nesse meio-tempo). **507 sem dono**, **672 sem cycle**.
- **Âncoras:** conferidas contra `origin/main` `3a5afe865d`. Para cada US, li o bloco no `memory/requisitos/**` e testei se os caminhos citados em `**Implementado em:**` e `**Testado em:**` existem.

### O que o número 674 realmente mede

A flag conta `todo` **sem cycle OU sem dono**. Como o cycle não está sendo usado (o brief mostra `Cycle: —`), **672 das 673 entram só por falta de cycle**. O número que importa para "ninguém cobra" é o **507 sem dono**; as outras 166 têm dono e só não têm cycle.

Além disso, o campo `owner` está com grafias misturadas: `wagner` 116, `[w]` 11, `w` 1, `[f]` 4, `felipe` 5. O sync aceita as cinco formas, então "tasks do Wagner" fica partido em três chaves.

### Idade

| Faixa | US |
|---|---:|
| ≥ 180 dias | 453 |
| 90–179 dias | 122 |
| 30–89 dias | 32 |
| < 30 dias | 66 |

**Dois terços do backlog têm mais de 6 meses.** A mais velha é a US-ACCO-001 (230 dias). Ela é uma das 10 US do Accounting **raspadas de rota Blade** ("Listar Budget", "Criar Chart Of Account"): o SPEC foi gerado a partir das rotas do UltimatePOS, não de pedido de cliente.

## 2. Como classifiquei

Precedência (a primeira que bate vence):

1. **(b) duplicata ou obsoleta** — id legado sem bloco em SPEC nenhum (registro de antes da ADR 0070), módulo removido (ADS pela ADR 0363; SRS, cuja ressurreição é proibida pela §5 de 2026-07-29; MemCofre, que virou SRS), duplicata exata de título, ou item marcado DEPRECATED no próprio SPEC.
2. **(a) já entregue, só falta o status** — `**Implementado em:**` com caminho real (não `_pendente_`, não `_parcial_`) e **todos** os caminhos existem em `origin/main`.
   - **(a1)** com `**Testado em:**` apontando para arquivo de teste que existe. É a evidência mais forte.
   - **(a2)** só com a âncora de código. Antes de fechar, precisa de alguém olhar o DoD.
3. **(c) feature-wish sem sinal de cliente** — sem obra (âncora pendente ou ausente), sem dono, com 150 dias ou mais e prioridade abaixo de P1. Também entram as US **raspadas de rota** (`**Controller/ação:**` no bloco) e as dos verticais **sem cliente pagante nem código** (Autopeças, Comissão, Marketplaces, Comunicação Visual).
   - **(c-arquivar)** módulo sem cliente vivo.
   - **(c-revisar)** módulo com cliente vivo (ROTA LIVRE, Martinho, Financeiro e Vendas do núcleo). O [W] olha antes, porque o sinal pode existir sem estar na US.
4. **(d) viva** — o resto: obra começada (âncora `_parcial_`), P0/P1, pedidos recentes do [W] (verticais de saúde, Jurídico, VozDoCliente, Associações). O dono sugerido vem da matriz §3 do `TEAM.md`.

**Limites do que a máquina viu.** A classe (a) prova que o arquivo existe, não que o aceite foi cumprido. A classe (c) prova ausência de obra e de dono, não ausência de cliente pedindo. Por isso (a2) e (c-revisar) pedem olho humano antes do lote.

## 3. Placar

| Classe | US | Ação proposta |
|---|---:|---|
| (a1) entregue com teste | 67 | fechar `done` em lote |
| (a2) entregue só com âncora | 83 | conferir DoD, depois fechar |
| (b) duplicata/obsoleta | 50 | `cancelled` em lote |
| (c-arquivar) wish sem cliente | 147 | `cancelled` com motivo "ADR 0105, sem sinal" |
| (c-revisar) wish em módulo com cliente | 76 | o [W] escolhe por módulo |
| (d) viva | 250 | dar dono (52 P1 e 19 P0 sem dono primeiro) |
| **Total** | **673** | |

Se os lotes (a1), (b) e (c-arquivar) forem aprovados, o backlog cai de **673 para 409** e o "sem dono" cai na mesma proporção.

## 4. Por módulo

| Módulo | Total | Sem dono | Mais velha (dias) | (a) entregue | (b) dup/obsoleta | (c) wish | (d) viva | Dono sugerido (§3) |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| Jana | 41 | 35 | 230 | 8 | 0 | 11 | 22 | F |
| OficinaAuto | 32 | 31 | 221 | 5 | 0 | 14 | 13 | M/F |
| Financeiro | 31 | 25 | 230 | 5 | 0 | 14 | 12 | M/E (tela) · F/E (boleto) |
| Whatsapp | 30 | 19 | 222 | 14 | 1 | 3 | 12 | F |
| Infra | 28 | 15 | 223 | 3 | 0 | 7 | 18 | W/F |
| Governance | 25 | 25 | 210 | 0 | 0 | 21 | 4 | M/F |
| COPI | 23 | 0 | 227 | 0 | 23 | 0 | 0 | [W] decide (sem linha na matriz) |
| Officeimpresso | 22 | 22 | 120 | 11 | 0 | 0 | 11 | M/F |
| Sells | 22 | 11 | 223 | 3 | 0 | 5 | 14 | M/F |
| NfeBrasil | 19 | 15 | 230 | 2 | 0 | 11 | 6 | F/E |
| RecurringBilling | 19 | 15 | 230 | 5 | 2 | 4 | 8 | F/E |
| Crm | 18 | 17 | 219 | 2 | 0 | 3 | 13 | M/F |
| Marketplaces | 18 | 18 | 219 | 0 | 0 | 18 | 0 | M/F |
| Vestuario | 18 | 18 | 221 | 7 | 0 | 8 | 3 | M/F |
| Connector | 17 | 11 | 210 | 11 | 0 | 0 | 6 | M/F |
| Autopecas | 15 | 15 | 221 | 0 | 0 | 15 | 0 | M/F |
| Accounting | 14 | 10 | 230 | 0 | 0 | 10 | 4 | M/L |
| Comissao | 14 | 14 | 219 | 0 | 0 | 14 | 0 | M/E |
| Fiscal | 14 | 14 | 210 | 7 | 0 | 4 | 3 | F/E |
| NFSe | 13 | 0 | 230 | 0 | 0 | 0 | 13 | F/E |
| Arquivos | 12 | 12 | 168 | 0 | 0 | 8 | 4 | M/F |
| Compras | 12 | 6 | 210 | 2 | 0 | 4 | 6 | M/F |
| Essentials | 12 | 12 | 230 | 3 | 0 | 9 | 0 | M/L |
| Mwart | 11 | 9 | 223 | 0 | 0 | 3 | 8 | M/F |
| PontoWr2 | 11 | 11 | 230 | 11 | 0 | 0 | 0 | F |
| Associacoes | 10 | 0 | 16 | 10 | 0 | 0 | 0 | [W] decide (sem linha na matriz) |
| ComunicacaoVisual | 10 | 10 | 221 | 0 | 0 | 10 | 0 | M/F |
| Forja | 10 | 0 | 202 | 0 | 0 | 0 | 10 | M/F |
| Cms | 9 | 9 | 210 | 1 | 0 | 3 | 5 | M/L/E |
| PaymentGateway | 9 | 4 | 206 | 1 | 0 | 2 | 6 | F/E |
| Ponto | 9 | 9 | 210 | 4 | 0 | 1 | 4 | F |
| VozDoCliente | 8 | 5 | 64 | 0 | 0 | 0 | 8 | [W] decide (sem linha na matriz) |
| EvolutionAgent | 7 | 7 | 230 | 0 | 0 | 7 | 0 | [W] decide (sem linha na matriz) |
| Fisio | 7 | 6 | 60 | 5 | 0 | 0 | 2 | [W] decide (sem linha na matriz) |
| Juridico | 7 | 7 | 15 | 2 | 0 | 0 | 5 | [W] decide (sem linha na matriz) |
| SRS | 6 | 6 | 210 | 0 | 6 | 0 | 0 | [W] decide (sem linha na matriz) |
| TeamMcp | 6 | 6 | 210 | 5 | 0 | 0 | 1 | [W] decide (sem linha na matriz) |
| Woocommerce | 6 | 6 | 210 | 4 | 0 | 0 | 2 | M/F |
| LaravelAI | 5 | 5 | 230 | 0 | 0 | 5 | 0 | [W] decide (sem linha na matriz) |
| Cliente | 5 | 5 | 167 | 0 | 0 | 4 | 1 | M/F |
| KB | 5 | 5 | 210 | 2 | 0 | 2 | 1 | M/F |
| Spreadsheet | 5 | 5 | 210 | 2 | 0 | 1 | 2 | M/L |
| NotificationTemplate | 4 | 4 | 69 | 1 | 0 | 0 | 3 | M/F |
| LinhaCuidado | 3 | 3 | 16 | 2 | 0 | 0 | 1 | [W] decide (sem linha na matriz) |
| Nutricao | 3 | 3 | 16 | 2 | 0 | 0 | 1 | [W] decide (sem linha na matriz) |
| Superadmin | 3 | 3 | 210 | 1 | 0 | 0 | 2 | W/F |
| TerapiaOcupacional | 3 | 3 | 16 | 0 | 0 | 0 | 3 | [W] decide (sem linha na matriz) |
| Sistema | 2 | 0 | 184 | 0 | 2 | 0 | 0 | M/F |
| GROW | 2 | 0 | 227 | 0 | 2 | 0 | 0 | [W] decide (sem linha na matriz) |
| INFRA | 2 | 0 | 227 | 0 | 2 | 0 | 0 | W/F |
| MEMCOFRE | 2 | 0 | 227 | 0 | 2 | 0 | 0 | [W] decide (sem linha na matriz) |
| PONTO | 2 | 0 | 227 | 0 | 2 | 0 | 0 | [W] decide (sem linha na matriz) |
| PROJECTMGMT | 2 | 0 | 226 | 0 | 2 | 0 | 0 | [W] decide (sem linha na matriz) |
| ADS | 2 | 2 | 179 | 0 | 2 | 0 | 0 | [W] decide (sem linha na matriz) |
| ConsultaOs | 2 | 2 | 168 | 0 | 0 | 2 | 0 | M/F |
| EducacaoFisica | 2 | 2 | 16 | 2 | 0 | 0 | 0 | [W] decide (sem linha na matriz) |
| Medicina | 2 | 2 | 16 | 2 | 0 | 0 | 0 | [W] decide (sem linha na matriz) |
| MemoriaAutonoma | 2 | 0 | 221 | 0 | 0 | 0 | 2 | [W] decide (sem linha na matriz) |
| NucleoPaciente | 2 | 1 | 19 | 1 | 0 | 0 | 1 | [W] decide (sem linha na matriz) |
| Psicologia | 2 | 2 | 16 | 2 | 0 | 0 | 0 | [W] decide (sem linha na matriz) |
| Relatorios | 2 | 0 | 14 | 0 | 0 | 0 | 2 | M/F |
| ServicoSocial | 2 | 2 | 16 | 2 | 0 | 0 | 0 | [W] decide (sem linha na matriz) |
| CMS | 1 | 0 | 227 | 0 | 1 | 0 | 0 | M/L/E |
| FIN | 1 | 0 | 227 | 0 | 1 | 0 | 0 | M/E |
| Vendas | 1 | 0 | 184 | 0 | 1 | 0 | 0 | M/F |
| OFFICE | 1 | 0 | 227 | 0 | 1 | 0 | 0 | [W] decide (sem linha na matriz) |
| Admin | 1 | 1 | 221 | 0 | 0 | 0 | 1 | [W] decide (sem linha na matriz) |
| Auditoria | 1 | 1 | 168 | 0 | 0 | 0 | 1 | M/F |
| Documentacao | 1 | 0 | 116 | 0 | 0 | 0 | 1 | M/F |
| Mcp | 1 | 0 | 210 | 0 | 0 | 0 | 1 | W/F |
| ProductCatalogue | 1 | 0 | 35 | 0 | 0 | 0 | 1 | M/F |
| Produto | 1 | 0 | 167 | 0 | 0 | 0 | 1 | M/F |
| Repair | 1 | 1 | 103 | 0 | 0 | 0 | 1 | M/F |
| TaskRegistry | 1 | 0 | 224 | 0 | 0 | 0 | 1 | M/F |
| **Total** | **673** | **507** | **230** | **150** | **50** | **223** | **250** | |

"Dono sugerido" segue a linha da matriz §3 do `TEAM.md`. `M/F` quer dizer co-donos (✅ é plural). `[W] decide` aparece onde a matriz não tem linha: os verticais de saúde, o Jurídico, a VozDoCliente e as Associações nasceram depois da matriz. **A matriz precisa de uma linha para esses verticais**, senão toda US nova deles nasce sem dono.

## 5. As listas para os lotes

### (a1) Entregue com teste — 67

- **PontoWr2** (11): US-PONT-001, US-PONT-002, US-PONT-003, US-PONT-004, US-PONT-005, US-PONT-007, US-PONT-008, US-PONT-009, US-PONT-010, US-PONT-011, US-PONT-012
- **Associacoes** (10): US-ASSOC-009, US-ASSOC-011, US-ASSOC-012, US-ASSOC-014, US-ASSOC-041, US-ASSOC-042, US-ASSOC-043, US-ASSOC-044, US-ASSOC-045, US-ASSOC-046
- **Whatsapp** (9): US-WA-320, US-WA-321, US-WA-322, US-WA-323, US-WA-324, US-WA-326, US-WA-327, US-WA-328, US-WA-331
- **Officeimpresso** (8): US-OI-001, US-OI-002, US-OI-003, US-OI-004, US-OI-005, US-OI-006, US-OI-019, US-OI-025
- **Fisio** (5): US-FISIO-002, US-FISIO-003, US-FISIO-081, US-FISIO-082, US-FISIO-083
- **OficinaAuto** (4): US-AUTO-001, US-AUTO-005, US-AUTO-009, US-OFICINA-048
- **TeamMcp** (4): US-TEAM-001, US-TEAM-003, US-TEAM-004, US-TEAM-006
- **Essentials** (3): US-ESS-011, US-ESS-012, US-ESS-013
- **Financeiro** (3): US-FIN-003, US-FIN-087, US-FIN-090
- **Crm** (2): US-CRM-096, US-CRM-098
- **KB** (2): US-KB-004, US-KB-005
- **Sells** (2): US-SELL-062, US-SELL-063
- **Infra** (1): US-INFRA-002
- **NfeBrasil** (1): US-NFE-008
- **NotificationTemplate** (1): US-NOTIF-002
- **RecurringBilling** (1): US-RB-060

Observação: as 11 do **PontoWr2** (US-PONT-*) são telas raspadas de rota que já foram migradas para `resources/js/Pages/Ponto/**`, com teste. O SPEC do PontoWr2 é um espelho do SPEC do `Ponto`. Fechar as 11 e marcar o SPEC do PontoWr2 como histórico.

### (a2) Entregue só com âncora (conferir DoD antes) — 83

- **Connector** (11): US-CONN-001, US-CONN-003, US-CONN-004, US-CONN-005, US-CONN-006, US-CONN-007, US-CONN-008, US-CONN-009, US-CONN-010, US-CONN-011, US-CONN-012
- **Jana** (8): US-COPI-001, US-COPI-002, US-COPI-005, US-COPI-010, US-COPI-014, US-COPI-030, US-COPI-050, US-COPI-147
- **Fiscal** (7): US-FISCAL-001, US-FISCAL-005, US-FISCAL-009, US-FISCAL-013, US-FISCAL-014, US-FISCAL-017, US-FISCAL-020
- **Vestuario** (7): US-VEST-001, US-VEST-002, US-VEST-004, US-VEST-005, US-VEST-006, US-VEST-008, US-VEST-009
- **Whatsapp** (5): US-WA-053, US-WA-063, US-WA-064, US-WA-093, US-WA-325
- **Ponto** (4): US-PONTO-003, US-PONTO-004, US-PONTO-007, US-PONTO-008
- **RecurringBilling** (4): US-RB-040, US-RB-049, US-RECURRINGBILLING-002, US-RECURRINGBILLING-003
- **Woocommerce** (4): US-WOO-002, US-WOO-004, US-WOO-005, US-WOO-006
- **Officeimpresso** (3): US-OI-009, US-OI-012, US-OI-015
- **Compras** (2): US-COM-002, US-COM-004
- **EducacaoFisica** (2): US-EF-002, US-EF-003
- **Financeiro** (2): US-FIN-001, US-FIN-004
- **Infra** (2): US-INFRA-009, US-INFRA-040
- **Juridico** (2): US-JURIDICO-014, US-JURIDICO-018
- **LinhaCuidado** (2): US-LC-002, US-LC-004
- **Medicina** (2): US-MED-003, US-MED-005
- **Nutricao** (2): US-NUT-002, US-NUT-005
- **Psicologia** (2): US-PSI-002, US-PSI-003
- **ServicoSocial** (2): US-SS-002, US-SS-003
- **Spreadsheet** (2): US-SHEET-001, US-SHEET-002
- **Cms** (1): US-CMS-001
- **NfeBrasil** (1): US-NFE-075
- **NucleoPaciente** (1): US-NP-005
- **OficinaAuto** (1): US-AUTO-002
- **PaymentGateway** (1): US-PG-002
- **Sells** (1): US-SELL-061
- **Superadmin** (1): US-SUPER-011
- **TeamMcp** (1): US-TEAM-007

### (b) Duplicata ou obsoleta — 50

| US | Módulo | Dias | Motivo | Título |
|---|---|---:|---|---|
| CMS-3 | CMS | 227 | id legado sem bloco no SPEC | CMS-003 Decidir migrar landing inteira pro Inertia |
| COPI-25 | COPI | 227 | id legado sem bloco no SPEC | MEM-EVAL-3 backfill facts + re-rodar gabarito (mede ΔR@3) |
| COPI-27 | COPI | 227 | id legado sem bloco no SPEC | MEM-S8-4 Auto-promote logic (facts hits≥5 → core_memory) |
| COPI-28 | COPI | 227 | id legado sem bloco no SPEC | MEM-MET-4 = /copiloto/admin/qualidade trend 30d das 8 métricas + RAGAS |
| COPI-29 | COPI | 227 | id legado sem bloco no SPEC | MEM-P2-2 RRF tuning A/B semantic_ratio 0.3 vs 0.7 |
| COPI-30 | COPI | 227 | id legado sem bloco no SPEC | MEM-GAP-1: Knowledge UI equivalente Anthropic Projects |
| COPI-33 | COPI | 227 | id legado sem bloco no SPEC | MEM-KB-4 F3: taxonomia 2 tabelas + tag cloud sidebar |
| COPI-34 | COPI | 227 | id legado sem bloco no SPEC | MEM-KB-5 F4: grafo mcp_memory_relations + tool memory-graph |
| COPI-35 | COPI | 227 | id legado sem bloco no SPEC | MEM-KB-6 F5: chunking semântico + Scout searchable + Meilisearch dedic |
| COPI-36 | COPI | 227 | id legado sem bloco no SPEC | MEM-KB-7 F6: signals dinâmicos + auto-promote hits>=5 |
| COPI-37 | COPI | 227 | id legado sem bloco no SPEC | MEM-KB-8 F7: integração log retrieval + dashboard "docs mais lidos" |
| COPI-39 | COPI | 227 | id legado sem bloco no SPEC | MEM-CC-UI-1: Page /copiloto/admin/cc-sessions — KB sessões CC do time |
| COPI-41 | COPI | 227 | id legado sem bloco no SPEC | MEM-S8-2 ConversationSummarizer (>15 turnos → resumo <200 tokens) |
| COPI-45 | COPI | 227 | id legado sem bloco no SPEC | COP-006 ApurarQualidadeJob + tabela copiloto_qualidade_scores |
| COPI-46 | COPI | 227 | id legado sem bloco no SPEC | COP-009 ApurarMetasAtivasJob (scheduler diário) |
| COPI-47 | COPI | 227 | id legado sem bloco no SPEC | COP-010 SuggestionEngine parsear JSON → Sugestao rows |
| COPI-48 | COPI | 227 | id legado sem bloco no SPEC | COP-011 Tela LGPD /copiloto/memoria (listar + esquecer + opt-out) |
| COPI-49 | COPI | 227 | id legado sem bloco no SPEC | COP-013 Drivers php e http (além de SqlDriver) |
| COPI-50 | COPI | 227 | id legado sem bloco no SPEC | COP-014 Wizard 3 passos /copiloto/metas/create |
| COPI-51 | COPI | 227 | id legado sem bloco no SPEC | COP-MCP-d-fine: granularidade fina por Tool (DecisionsSearchTool checa |
| COPI-52 | COPI | 227 | id legado sem bloco no SPEC | MEM-CHAT-ENT-2 polish UI Copiloto: avatar real + separadores de dia +  |
| COPI-53 | COPI | 227 | id legado sem bloco no SPEC | MEM-CHAT-ENT-3 edit + regenerate em mensagens |
| COPI-54 | COPI | 227 | id legado sem bloco no SPEC | MEM-CHAT-ENT-4 anexar imagem (vision) + GPT-4o |
| COPI-55 | COPI | 227 | id legado sem bloco no SPEC | MEM-CHAT-ENT-5 anexar PDF/Excel + extração contexto |
| FIN-7 | FIN | 227 | id legado sem bloco no SPEC | FIN-007 Conciliação Pix automática |
| FORJA-133 | Vendas | 184 | id legado sem bloco no SPEC | Sync now: endereço cliente ↔ venda |
| FORJA-134 | Sistema | 184 | id legado sem bloco no SPEC | Painel de saúde — frescor do censo de gates |
| FORJA-160 | Sistema | 184 | id legado sem bloco no SPEC | Épico — Identidade única (roxo canon) |
| GROW-1 | GROW | 227 | id legado sem bloco no SPEC | GRO-001 Reunião de elicitação de escopo Grow |
| GROW-2 | GROW | 227 | id legado sem bloco no SPEC | GRO-002 SPEC memory/requisitos/Grow/SPEC.md |
| INFRA-4 | INFRA | 227 | id legado sem bloco no SPEC | INF-007 Sentry (observabilidade aplicação) |
| INFRA-5 | INFRA | 227 | id legado sem bloco no SPEC | INF-008 Backup automático pré-deploy (formalizar) |
| MEMCOFRE-1 | MEMCOFRE | 227 | MemCofre virou SRS, que saiu | MEM-001 UI de upload de evidência |
| MEMCOFRE-2 | MEMCOFRE | 227 | MemCofre virou SRS, que saiu | MEM-002 Página listagem Doc* entidades |
| OFFICE-1 | OFFICE | 227 | id legado sem bloco no SPEC | OFF-002 Auditoria untracked Modules/Connector no servidor |
| PONTO-3 | PONTO | 227 | id legado sem bloco no SPEC | PNT-003 Comparativo pontowr2_vs_concorrentes_capterra_*.md |
| PONTO-4 | PONTO | 227 | id legado sem bloco no SPEC | PNT-004 10 moves Tier A/B/C priorizados em SPEC |
| PROJECT-2 | PROJECTMGMT | 226 | id legado sem bloco no SPEC | Tools D2 AI-native — tasks-summarize-comments + tasks-suggest-priority |
| PROJECT-3 | PROJECTMGMT | 226 | id legado sem bloco no SPEC | Migração gradual SPECs — frontmatter YAML novo (project/epic/cycle/com |
| US-ADS-001 | ADS | 179 | módulo removido (ADR 0363) | Audit Tier 0 — escopar os ~85 DB::table('mcp_*') crus por business_id |
| US-ADS-002 | ADS | 165 | módulo removido (ADR 0363) | Elevar tela Admin/Graph a ≥70 (extrair HEX inline p/ tokens + a11y) |
| US-RECURRINGBILLING-005 | RecurringBilling | 179 | dup de US-RB-040 | Cobertura Pest dos 3 drivers de boleto (Inter/C6/Asaas) |
| US-RECURRINGBILLING-007 | RecurringBilling | 179 | dup de US-RB-042 | Completar cancelar() C6/Asaas + UI Cancelar título + audit log |
| US-SRS-001 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Cadastrar fonte de documentação (Doc Source) |
| US-SRS-002 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Cadastrar requisito (Requirement) e linkar evidências |
| US-SRS-003 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Ingest job (process source → evidences) |
| US-SRS-004 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Search hybrid (FULLTEXT + chat) |
| US-SRS-005 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Audit log SRS (validation runs) |
| US-SRS-006 | SRS | 210 | ressuscitar é proibido (§5 2026-07-29) | — Memcofre legacy prefix (compat layer) |
| US-WA-002d | Whatsapp | 179 | driver Baileys custom marcado DEPRECATED 2026-05-27 | ~~BaileysDriver custom~~ [DEPRECATED 2026-05-27] |

Três itens desta lista merecem uma olhada antes de cancelar, porque o tema pode ter sobrevivido com outro id:
- **FIN-7** (conciliação Pix): procurar US equivalente no SPEC do Financeiro/PaymentGateway antes de cancelar.
- **INFRA-4** (Sentry): o CT 100 roda um container GlitchTip, que é compatível com Sentry. Provavelmente já entregue com outro nome.
- **INFRA-5** (backup pré-deploy): coberto pela US-INFRA-041 (backup/DR no deploy), que está viva.

### (c-arquivar) Wish sem cliente — 147

Raspadas de rota (inventário do UltimatePOS, não pedido):
- **Accounting** (10): US-ACCO-001, US-ACCO-002, US-ACCO-003, US-ACCO-004, US-ACCO-005, US-ACCO-006, US-ACCO-007, US-ACCO-008, US-ACCO-009, US-ACCO-010
- **ComunicacaoVisual** (1): US-COMVIS-010

Verticais sem cliente pagante nem código:
- **Marketplaces** (18): US-MKT-004, US-MKT-005, US-MKT-010, US-MKT-011, US-MKT-012, US-MKT-013, US-MKT-014, US-MKT-015, US-MKT-016, US-MKT-017, US-MKT-018, US-MKT-019, US-MKT-020, US-MKT-021, US-MKT-022, US-MKT-023, US-MKT-024, US-MKT-025
- **Autopecas** (15): US-AP-001, US-AP-002, US-AP-003, US-AP-004, US-AP-005, US-AP-006, US-AP-007, US-AP-008, US-AP-009, US-AP-010, US-AP-011, US-AP-012, US-AP-013, US-AP-014, US-AP-015
- **Comissao** (14): US-COMM-002, US-COMM-003, US-COMM-004, US-COMM-005, US-COMM-006, US-COMM-007, US-COMM-008, US-COMM-009, US-COMM-010, US-COMM-011, US-COMM-012, US-COMM-013, US-COMM-014, US-COMM-016
- **ComunicacaoVisual** (9): US-COMVIS-008, US-COMVIS-011, US-COMVIS-012, US-COMVIS-013, US-COMVIS-014, US-COMVIS-015, US-COMVIS-016, US-COMVIS-017, US-COMVIS-018

Sem obra, sem dono, 150 dias ou mais, abaixo de P1:
- **Governance** (21): US-GOV-002, US-GOV-005, US-GOV-006, US-GOV-007, US-GOV-008, US-GOV-009, US-GOV-010, US-GOV-028, US-GOV-029, US-GOV-030, US-GOV-033, US-GOV-036, US-GOV-037, US-GOV-038, US-GOV-039, US-GOV-040, US-GOV-041, US-GOV-044, US-GOV-047, US-GOV-048, US-GOV-053
- **Jana** (11): US-COPI-072, US-COPI-073, US-COPI-074, US-COPI-075, US-COPI-101, US-COPI-102, US-COPI-103, US-COPI-104, US-COPI-119, US-COPI-129, US-COPI-131
- **Essentials** (9): US-ESS-002, US-ESS-003, US-ESS-004, US-ESS-006, US-ESS-007, US-ESS-008, US-ESS-009, US-ESS-010, US-ESSE-001
- **Arquivos** (8): US-ARQ-011, US-ARQ-012, US-ARQ-014, US-ARQ-015, US-ARQ-016, US-ARQ-017, US-ARQ-024, US-ARQ-025
- **EvolutionAgent** (7): US-EVOL-001, US-EVOL-002, US-EVOL-003, US-EVOL-004, US-EVOL-005, US-EVOL-006, US-EVOL-007
- **Infra** (7): US-INFRA-024, US-INFRA-025, US-INFRA-030, US-INFRA-036, US-INFRA-037, US-INFRA-038, US-INFRA-039
- **LaravelAI** (5): US-AI-001, US-AI-002, US-AI-003, US-AI-004, US-AI-005
- **Cms** (3): US-CMS-002, US-CMS-003, US-CMS-010
- **Mwart** (3): US-MWART-009, US-MWART-011, US-MWART-013
- **ConsultaOs** (2): US-CONSULTA-002, US-CONSULTA-003
- **KB** (2): US-KB-006, US-KB-007
- **Ponto** (1): US-PONTO-006
- **Spreadsheet** (1): US-SHEET-005

### (c-revisar) Wish em módulo com cliente vivo — 76

- **Financeiro** (14): US-FIN-002, US-FIN-005, US-FIN-006, US-FIN-007, US-FIN-008, US-FIN-010, US-FIN-011, US-FIN-012, US-FIN-039, US-FIN-041, US-FIN-042, US-FIN-065, US-FIN-066, US-FIN-067
- **OficinaAuto** (14): US-AUTO-004, US-AUTO-011, US-AUTO-013, US-AUTO-015, US-AUTO-016, US-AUTO-018, US-OFICINA-007, US-OFICINA-015, US-OFICINA-016, US-OFICINA-019, US-OFICINA-020, US-OFICINA-021, US-OFICINA-022, US-OFICINA-046
- **NfeBrasil** (11): US-NFE-001, US-NFE-002, US-NFE-003, US-NFE-005, US-NFE-007, US-NFE-009, US-NFE-055, US-NFE-056, US-NFE-057, US-NFE-058, US-NFE-063
- **Vestuario** (8): US-VEST-003, US-VEST-007, US-VEST-025, US-VEST-026, US-VEST-027, US-VEST-028, US-VEST-029, US-VEST-030
- **Sells** (5): US-SELL-020, US-SELL-022, US-SELL-025, US-SELL-026, US-SELL-048
- **Cliente** (4): US-CRM-082, US-CRM-083, US-CRM-084, US-CRM-085
- **Compras** (4): US-COM-012, US-COM-014, US-COM-018, US-COM-020
- **Fiscal** (4): US-FISCAL-003, US-FISCAL-004, US-FISCAL-006, US-FISCAL-024
- **RecurringBilling** (4): US-RB-001, US-RB-004, US-RB-005, US-RB-030
- **Crm** (3): US-CRM-041, US-CRM-061, US-CRM-062
- **Whatsapp** (3): US-WA-002b, US-WA-010b, US-WA-057
- **PaymentGateway** (2): US-PG-012, US-PG-013

### (d) Viva: P0/P1 sem dono — 71

Estas são as primeiras a receber dono. As outras 179 vivas (P2/P3, sem prioridade, ou já com dono) estão na tabela da §4.

| US | Módulo | Prio | Dias | Âncora | Dono sugerido |
|---|---|---|---:|---|---|
| US-RB-042 | RecurringBilling | P0 | 225 | parcial | F/E |
| US-AUTO-010 | OficinaAuto | P0 | 221 | pendente | M/F |
| US-AUTO-012 | OficinaAuto | P0 | 221 | pendente | M/F |
| US-SELL-027 | Sells | P0 | 220 | pendente | M/F |
| US-CRM-002 | Crm | P0 | 219 | pendente | M/F |
| US-CRM-011 | Crm | P0 | 219 | pendente | M/F |
| US-CRM-012 | Crm | P0 | 219 | pendente | M/F |
| US-CRM-014 | Crm | P0 | 219 | parcial | M/F |
| US-CRM-021 | Crm | P0 | 219 | pendente | M/F |
| US-CRM-022 | Crm | P0 | 219 | pendente | M/F |
| US-CRM-050 | Crm | P0 | 219 | pendente | M/F |
| US-GOV-011 | Governance | P0 | 206 | pendente | M/F |
| US-INFRA-026 | Infra | P0 | 203 | parcial | W/F |
| US-SELL-046 | Sells | P0 | 187 | pendente | M/F |
| US-COPI-124 | Jana | P0 | 180 | pendente | F |
| US-COPI-125 | Jana | P0 | 180 | pendente | F |
| US-COPI-126 | Jana | P0 | 180 | pendente | F |
| US-SELL-051 | Sells | P0 | 180 | pendente | M/F |
| US-WA-315 | Whatsapp | P0 | 180 | parcial | F |
| US-AUTO-007 | OficinaAuto | P1 | 221 | pendente | M/F |
| US-AUTO-017 | OficinaAuto | P1 | 221 | pendente | M/F |
| US-VEST-022 | Vestuario | P1 | 221 | sem-ancora | M/F |
| US-VEST-023 | Vestuario | P1 | 221 | sem-ancora | M/F |
| US-VEST-024 | Vestuario | P1 | 221 | sem-ancora | M/F |
| US-CRM-013 | Crm | P1 | 219 | pendente | M/F |
| US-CRM-031 | Crm | P1 | 219 | pendente | M/F |
| US-CRM-040 | Crm | P1 | 219 | pendente | M/F |
| US-CRM-060 | Crm | P1 | 219 | pendente | M/F |
| US-OFICINA-008 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-OFICINA-009 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-OFICINA-010 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-OFICINA-011 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-OFICINA-013 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-OFICINA-017 | OficinaAuto | P1 | 219 | parcial | M/F |
| US-OFICINA-018 | OficinaAuto | P1 | 219 | pendente | M/F |
| US-WA-079 | Whatsapp | P1 | 210 | pendente | F |
| US-GOV-012 | Governance | P1 | 206 | pendente | M/F |
| US-FIN-045 | Financeiro | P1 | 204 | pendente | M/E (tela) · F/E (boleto) |
| US-INFRA-013 | Infra | P1 | 204 | pendente | W/F |
| US-INFRA-018 | Infra | P1 | 203 | pendente | W/F |
| US-INFRA-029 | Infra | P1 | 203 | pendente | W/F |
| US-INFRA-031 | Infra | P1 | 202 | parcial | W/F |
| US-COPI-118 | Jana | P1 | 199 | pendente | F |
| US-SELL-047 | Sells | P1 | 187 | pendente | M/F |
| US-MWART-004 | Mwart | P1 | 186 | parcial | M/F |
| US-FIN-055 | Financeiro | P1 | 185 | pendente | M/E (tela) · F/E (boleto) |
| US-FIN-058 | Financeiro | P1 | 180 | pendente | M/E (tela) · F/E (boleto) |
| US-RB-055 | RecurringBilling | P1 | 180 | pendente | F/E |
| US-SELL-052 | Sells | P1 | 180 | pendente | M/F |
| US-WA-316 | Whatsapp | P1 | 180 | parcial | F |
| US-WA-317 | Whatsapp | P1 | 180 | parcial | F |
| US-COPI-128 | Jana | P1 | 179 | pendente | F |
| US-FIN-060 | Financeiro | P1 | 179 | pendente | M/E (tela) · F/E (boleto) |
| US-INFRA-041 | Infra | P1 | 179 | pendente | W/F |
| US-INFRA-046 | Infra | P1 | 179 | pendente | W/F |
| US-WA-318 | Whatsapp | P1 | 179 | parcial | F |
| US-PG-011 | PaymentGateway | P1 | 167 | pendente | F/E |
| US-RB-056 | RecurringBilling | P1 | 167 | pendente | F/E |
| US-COPI-135 | Jana | P1 | 153 | sem-ancora | F |
| US-COPI-139 | Jana | P1 | 153 | sem-ancora | F |
| US-GOV-060 | Governance | P1 | 132 | pendente | M/F |
| US-FISCAL-026 | Fiscal | P1 | 51 | pendente | F/E |
| US-NFE-073 | NfeBrasil | P1 | 51 | parcial | F/E |
| US-FISIO-084 | Fisio | P1 | 16 | pendente | [W] decide (sem linha na matriz) |
| US-JURIDICO-022 | Juridico | P1 | 13 | pendente | [W] decide (sem linha na matriz) |
| US-JURIDICO-023 | Juridico | P1 | 13 | pendente | [W] decide (sem linha na matriz) |
| US-JURIDICO-024 | Juridico | P1 | 13 | pendente | [W] decide (sem linha na matriz) |
| US-JURIDICO-025 | Juridico | P1 | 13 | pendente | [W] decide (sem linha na matriz) |
| US-VOZDOCLIENTE-004 | VozDoCliente | P1 | 6 | pendente | [W] decide (sem linha na matriz) |
| US-VOZDOCLIENTE-005 | VozDoCliente | P1 | 6 | pendente | [W] decide (sem linha na matriz) |
| US-VOZDOCLIENTE-006 | VozDoCliente | P1 | 6 | pendente | [W] decide (sem linha na matriz) |

## 6. Trilha NF-e Gold (US-NFE-042 a 048 e 053)

**Dormente há 222 dias**, desde 2026-05-09 (ADR 0116, PR #308). Na mesma data o [W] pediu: *"não abandona o projeto. guarde inativo"*.

| US | Status MCP | Dono | Observação |
|---|---|---|---|
| US-NFE-042 Discovery | `todo` | wagner | **Nunca feito.** É ela que decide se as outras acordam |
| US-NFE-043 Proposta comercial | `blocked` | wagner | depende da 042 |
| US-NFE-044 Upgrade on-prem | **`done`** | wagner | ⚠️ marcada `done` em 2026-10-26 sem obra. O SPEC diz `_pendente_` e "não executado". **Status falso** |
| US-NFE-045 Config fiscal | `blocked` | wagner | |
| US-NFE-046 Smoke SEFAZ-SP | `blocked` | wagner | |
| US-NFE-047 Treinamento + cutover | `blocked` | wagner | |
| US-NFE-048 Runbook on-prem | `blocked` | wagner | |
| US-NFE-053 Smoke manifestação Gold | `todo` | wagner | depende de certificado da Gold |

**Sinal de cliente Gold: nenhum.** O que procurei:
- `git log origin/main --since=2026-07-01 --grep=gold`: só commits de "golden" (teste/SPED), nenhum da cliente.
- Sessões: a única é a de 2026-05-09. O SPEC só mudou depois disso para ancorar âncoras (#3577, 2026-07-01), não por contato com a cliente.
- A matriz de clientes legados mantém a Gold como "trilha dormente — reativar quando…", sem data.
- Em maio a premissa era que a cliente **estava migrando para o Mubisys, com janela curta**. Sete meses depois, sem discovery, a janela provavelmente fechou.

O que **não** está dormente: a manifestação do destinatário (US-NFE-049 a 052) foi entregue para todo cliente, com âncora verificada em junho. O valor técnico da trilha Gold já foi colhido.

**Proposta: arquivar** as 043, 045, 046, 047, 048 e 053 como `cancelled`, com o motivo "dormente desde 2026-05-09, sem sinal da cliente (ADR 0105)". Manter o critério de reativação da ADR 0116 no cabeçalho da §7 do SPEC do NfeBrasil, para não perder o caminho de volta. A 042 (discovery) também é cancelada, ou vira uma única US "Reabrir contato com a Gold" se o [W] quiser manter a porta aberta. **Corrigir a US-NFE-044 de `done` para `cancelled`**, para o painel não contar entrega que não houve.

Isso **contraria a orientação de 2026-05-09** ("guarde inativo"). Por isso é decisão do [W], não deste agente. A alternativa que respeita a orientação: tirar as 8 do nome do Wagner (dono vazio). Elas continuam `blocked`, mas param de ocupar o `my-work` dele.

## 7. Ações em lote para o [W] aprovar

Cada lote é independente. A execução é `tasks-update` no MCP, uma US por vez. Editar o SPEC não muda o status de uma US que já existe no banco: desde a ADR 0144, status, dono, sprint e prioridade vivem no banco, e o `mcp:tasks:sync` só atualiza título e descrição. A única exceção é o fechamento por âncora da ADR 0355, que vale só para âncora carimbada a partir da decisão. O FSM das tasks não deixa ir direto de `todo` para `done`: o caminho é `doing` → `review` → `done`. Para `cancelled`, a passagem é direta.

| # | Lote | US | Efeito | Precisa de quê |
|---|---|---:|---|---|
| L1 | Fechar (a1) como `done` | 67 | −67 | "sim" do [W] |
| L2 | Conferir DoD de (a2) e fechar o que passar | 83 | até −83 | um revisor por módulo (Felipe pode revisar) |
| L3 | Cancelar (b) | 50 | −50 | "sim" do [W]. Olhar FIN-7/INFRA-4/INFRA-5 antes |
| L4 | Cancelar (c-arquivar) com motivo ADR 0105 | 147 | −147 | "sim" do [W] |
| L5 | (c-revisar): o [W] escolhe por módulo | 76 | ? | 10 min do [W] por módulo |
| L6 | Dar dono às 71 vivas P0/P1 pela matriz §3 | 71 | −71 sem dono | "sim" do [W]. Respeitar o WIP de cada um |
| L7 | NF-e Gold: arquivar (ou só tirar o dono) e corrigir a 044 | 8 | −8 do `my-work` | decisão do [W] (contraria a 0116) |
| L8 | Normalizar `owner` (`[w]`, `w` → `wagner`; `[f]` → `felipe`) | 16 | higiene | "sim" do [W] |
| L9 | Linha nova na matriz §3 para verticais de saúde, Jurídico, VozDoCliente e Associações | — | evita US nascer sem dono | ADR/decisão do [W] |

Sugestão de ordem: **L3 → L1 → L7 → L4**. São os lotes que só pedem "sim" e somam 272 US fora do backlog. Depois L6 e L9, que resolvem a causa (US nascendo sem dono), e L2/L5 por último, porque precisam de olho humano.

Sobre a flag do brief: enquanto o cycle não for usado, ela vai continuar acusando "sem cycle" em quase tudo. Vale decidir se a flag passa a contar só "sem dono" (mudança no `McpTasksUnassignedCommand`, fora deste PR).

## 8. Como reproduzir

```bash
tailscale ssh root@ct100-mcp "docker exec oimpresso-mcp php artisan mcp:tasks:unassigned --json"
```

A classificação cruzou esse JSON com os blocos `### US-…` de `memory/requisitos/**/*.md` em `origin/main` `3a5afe865d`. Os três critérios estão na §2.

## 9. Aplicado em 2026-12-17 (L1 e L3, a pedido do [W])

O [W] pediu os dois lotes: *"aplica o lote das obsoletas e o das entregues com teste"*.

**Antes de aplicar**, recontei no CT 100: as 117 US seguiam em `todo` e sem dono. Reli o bloco de cada US da (a1) no SPEC e tirei 3 que o próprio SPEC diz estarem parciais. Elas continuam em `todo`:

- **US-ASSOC-046**: falta o vídeo ao vivo e o registro de presença no prontuário.
- **US-OI-006**: a âncora é `_parcial_`.
- **US-RB-060**: falta o link do PDF do boleto CNAB e a fatura recorrente emitir boleto/Pix comum.

**L1 — 64 US fechadas como `done`.** Cada uma passou por `doing` → `review` → `done` via `tasks-update` (autor `claude`). O `acceptance_ref` de cada uma é o primeiro teste citado em **Testado em:** no SPEC. Conferi que todos os arquivos de teste existem. As 64 são a lista (a1) da §5 menos as 3 acima.

**L3 — 50 US canceladas.** Passaram direto de `todo` para `cancelled`, e o motivo de cada uma está na tabela (b) da §5. Os três casos marcados para olhar antes:

- **FIN-7**: o tema segue vivo na US-FIN-032 (webhook Pix que dá baixa sozinho) e na US-FINA-002 (conciliar extrato Asaas).
- **INFRA-4**: a ADR 0429 trocou o Sentry pelo GlitchTip no CT 100.
- **INFRA-5**: coberta pela US-INFRA-041.

**Recontagem depois** (`mcp:tasks:unassigned --json`): total **670 → 556**, sem dono 507 → 444. Nenhuma das 114 ficou na lista. As 3 parciais seguem lá.

Não mexi no SPEC. Das 64, 50 não têm linha `status:` e 16 já diziam `done`.
