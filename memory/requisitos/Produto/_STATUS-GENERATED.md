---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Produto · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 14 |
| CU no SDD | 21 |
| Telas (.tsx) | 11 |
| Telas com `casos.md` | 15 |
| UC declarados | 313 |
| UC com teste que os cita | 297 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-PROD-09` sem UC | caso de uso que o exercite — Código de barras + etiqueta |
| `CU-PROD-12` sem UC | caso de uso que o exercite — Correção de valor / agregação de inventário |
| `US-PROD-024` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — [G-03] ⚠️Tier0 · Custo médio + valor/custo em estoque — SPIK |
| `US-PROD-033` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Decisão [W]: Fórmula do Delphi sem lista de materiais entra  |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-PROD-020 | `todo` | [G-04] Governança do Produto: casos.md + revisar SPEC |
| US-PROD-021 | `todo` | [G-01] Kardex real na tela React StockHistory (deixar de linkar Blade) |
| US-PROD-022 | `todo` | [G-02] ⚠️Tier0 · Multiplicador/markup por tabela de preço (SellingPriceGroup.mul |
| US-PROD-023 | `todo` | [G-05] Finalizar + promover as **6 telas React não-cadastrais** do Produto (draf |
| US-PROD-025 | `todo` | [G-06] UI de BOM drag-drop + baixa-de-componente do kit no PDV |
| US-PROD-026 | `todo` | Fornecedores/cotação por produto (melhor preço no drawer) |
| US-PROD-027 | `todo` | [V0] Travar o acidente do 0-row: preço zero em tabela é inerte só por sorte do P |
| US-PROD-029 | `todo` | Cadastro de produto em ROTA PARALELA (o `ProductController` da Larissa não é toc |
| US-PROD-031 | `todo` | Importar produtos exportados do Bling, Tiny ou Omie sem montar planilha |
| US-PROD-032 | `todo` | ⚠️Tier0 · Formação de preço: imposto do Simples, comissão e lucro tirados do pre |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-CAD-01 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-02 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-03 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-04 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-05 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-06 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-08 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-09 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-10 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-11 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-12 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-13 | Cadastros/Index | 📝 sem_teste |
| UC-CAD-14 | Cadastros/Index | 📝 sem_teste |
| UC-EST-92 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-ETQ-01 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-ETQ-02 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-ETQ-03 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-ETQ-05 | Etiquetas/Index | 📝 sem_teste |
| UC-FLX-07 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-08 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-14 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-17 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-18 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-19 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-31 | Index | 🧪 aguarda veredito da lane |
| UC-FLX-35 | Create | 🧪 aguarda veredito da lane |
| UC-FLX-38 | Create | 🧪 aguarda veredito da lane |
| UC-IMP-01 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-IMP-03 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-INSMET-10 | Create | 🧪 aguarda veredito da lane |
| UC-MODIF-14 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-NFTR-24 | Index | 🧪 aguarda veredito da lane |
| UC-NFTR-29 | Index | 🧪 aguarda veredito da lane |
| UC-NFTR-32 | Create | 🧪 aguarda veredito da lane |
| UC-PATPRC-01 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-02 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-03 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-04 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-05 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-06 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-07 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PATPRC-08 | AtualizarPreco/Index | 🧪 aguarda veredito da lane |
| UC-PBOM-01 | bom-combo (blade) | 🧪 aguarda veredito da lane |
| UC-PBOM-02 | bom-combo (blade) | 🧪 aguarda veredito da lane |
| UC-PBOM-03 | bom-combo (blade) | 🧪 aguarda veredito da lane |
| UC-PBOM-04 | bom-combo (blade) | 🧪 aguarda veredito da lane |
| UC-PBULK-01 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-02 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-03 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-04 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-05 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-06 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-07 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-08 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-09 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-10 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-11 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-12 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-13 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-14 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-15 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-16 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-17 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PBULK-18 | BulkEdit | 🧪 aguarda veredito da lane |
| UC-PCAD-01 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-02 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-03 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-04 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-05 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-06 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-07 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-08 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-09 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-10 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-11 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-12 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-13 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-14 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-15 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-16 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-17 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-18 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-19 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-20 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-21 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-22 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-23 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-24 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-25 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-26 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-27 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-28 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-29 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-30 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-31 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-32 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-33 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-34 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-35 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-36 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-37 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-38 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-39 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-40 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-41 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-42 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-43 | Create | 🧪 aguarda veredito da lane |
| UC-PCAD-44 | Create | 🧪 aguarda veredito da lane |
| UC-PCADAP-01 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-02 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-03 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-04 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-05 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-06 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-07 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-08 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-09 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-10 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-11 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-12 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-13 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-14 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-15 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-16 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-17 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-18 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-19 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-20 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-21 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-22 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-23 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-24 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-25 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCADAP-26 | Cadastros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-02 | Edit | 🧪 aguarda veredito da lane |
| UC-PCROT-04 | Index | 🧪 aguarda veredito da lane |
| UC-PEDIT-01 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-02 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-03 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-04 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-05 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-06 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-07 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-08 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-09 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-10 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-11 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-12 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-13 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-14 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-15 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-16 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-17 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-18 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-19 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-20 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-21 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-22 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-23 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-24 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-25 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-26 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-27 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-28 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-29 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-30 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-31 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-32 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-33 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-34 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-35 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-36 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-37 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-38 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-39 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-40 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-41 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-42 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-43 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-44 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-45 | Edit | 🧪 aguarda veredito da lane |
| UC-PEDIT-46 | Edit | 🧪 aguarda veredito da lane |
| UC-PETQ-01 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PETQ-02 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PETQ-03 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PETQ-04 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PETQ-05 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PETQ-06 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-PFIX-01 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PFIX-02 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PFIX-03 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PFIX-04 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PFIX-05 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PFIX-06 | ajuste-estoque-relatorio (blade) | 🧪 aguarda veredito da lane |
| UC-PIDX-01 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-02 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-03 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-04 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-05 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-06 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-07 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-08 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-09 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-10 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-11 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-12 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-13 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-14 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-15 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-16 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-17 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-18 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-19 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-20 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-21 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-22 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-23 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-24 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-25 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-26 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-27 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-28 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-29 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-30 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-31 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-32 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-33 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-34 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-35 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-36 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-37 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-38 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-39 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-40 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-41 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-42 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-43 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-44 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-45 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-46 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-47 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-48 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-49 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-50 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-51 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-52 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-53 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-54 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-55 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-56 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-57 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-58 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-59 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-60 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-61 | Index | 🧪 aguarda veredito da lane |
| UC-PIDX-62 | Index | 🧪 aguarda veredito da lane |
| UC-PIMP-01 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-02 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-03 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-04 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-05 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-06 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-07 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-08 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-09 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-10 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PIMP-11 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-PINIC-01 | estoque-inicial (blade) | 🧪 aguarda veredito da lane |
| UC-PINIC-02 | estoque-inicial (blade) | 🧪 aguarda veredito da lane |
| UC-PINIC-03 | estoque-inicial (blade) | 🧪 aguarda veredito da lane |
| UC-PINIC-04 | estoque-inicial (blade) | 🧪 aguarda veredito da lane |
| UC-PQCK-01 | quick-add (blade) | 🧪 aguarda veredito da lane |
| UC-PQCK-02 | quick-add (blade) | 🧪 aguarda veredito da lane |
| UC-PQCK-03 | quick-add (blade) | 🧪 aguarda veredito da lane |
| UC-PQCK-04 | quick-add (blade) | 🧪 aguarda veredito da lane |
| UC-PRC-01 | AtualizarPreco/Index | 📝 sem_teste |
| UC-PRC-02 | AtualizarPreco/Index | 📝 sem_teste |
| UC-PSHOW-01 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-02 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-03 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-04 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-05 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-06 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-07 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-08 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-09 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-10 | Show | 🧪 aguarda veredito da lane |
| UC-PSHOW-11 | Show | 🧪 aguarda veredito da lane |
| UC-PSTK-01 | StockHistory | 🧪 aguarda veredito da lane |
| UC-PSTK-02 | StockHistory | 🧪 aguarda veredito da lane |
| UC-PSTK-03 | StockHistory | 🧪 aguarda veredito da lane |
| UC-PSTK-04 | StockHistory | 🧪 aguarda veredito da lane |
| UC-PSTK-05 | StockHistory | 🧪 aguarda veredito da lane |
| UC-PTAB-01 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-02 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-03 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-04 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-05 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-06 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PTAB-07 | SellingPrices | 🧪 aguarda veredito da lane |
| UC-PURCRE-09 | Index | 🧪 aguarda veredito da lane |
| UC-RLT-06 | Index | 🧪 aguarda veredito da lane |
| UC-RLT-07 | Index | 🧪 aguarda veredito da lane |
| UC-SUPRI-162 | Etiquetas/Index | 🧪 aguarda veredito da lane |
| UC-TRCRT-06 | Index | 🧪 aguarda veredito da lane |
| UC-TRCRT-07 | Index | 🧪 aguarda veredito da lane |
| UC-TRCRT-08 | Index | 🧪 aguarda veredito da lane |
| UC-V412 | Index | 🧪 aguarda veredito da lane |
| UC-V453 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-160 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-162 | Importacao/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-710 | Create | 🧪 aguarda veredito da lane |
| UC-VLOJ-711 | Etiquetas/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
