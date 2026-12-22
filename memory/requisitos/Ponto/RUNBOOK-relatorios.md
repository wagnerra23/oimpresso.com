---
owner: W
last_validated: "2026-12-22"
slug: ponto-runbook-relatorios
title: "Ponto — Runbook do catálogo de Relatórios (/ponto/relatorios · Relatorios/Index)"
type: runbook
module: Ponto
tela: Ponto/Relatorios/Index
status: ativo
date: 2026-08-28
related_adrs:
  - 0104-processo-mwart-canonico-unico-caminho
---

# RUNBOOK — Catálogo de Relatórios (`Ponto/Relatorios/Index`)

> **Este RUNBOOK é RETROATIVO, e isso importa para ler o resto.** A tela já está em Inertia/React
> desde antes deste documento — o F3 do MWART não está pendente, está *feito*.
> Ele nasce porque o hook `block-mwart-violation` ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) §F1)
> barra `Edit` em `Pages/Ponto/Relatorios/*.tsx` enquanto não existir `RUNBOOK-relatorios.md`
> aqui, e o bloqueio **não tem escape**.
>
> Conteúdo **derivado** do SDD, do controller e do `.tsx`. Onde algo não foi medido, está dito
> que não foi. Anti-padrão inventado em RUNBOOK é pior que ausente: parece canon.

---

## 1. O que é a tela

**Catálogo** de relatórios do módulo — 7 cards, cada um com flag `disponivel`, sobre um filtro
comum de período (`<input type="month">`) e, para os relatórios por pessoa, colaborador.

| Rota | Método | Controller |
|---|---|---|
| `GET /ponto/relatorios` | `index` | `RelatorioController@index` |
| `GET /ponto/relatorios/{chave}` | `gerar` | idem |

Título: **"Relatórios · Geração de documentos"** (`Index.tsx:132`). SubNav ativo: `relatorios`.

As 7 chaves (medidas no controller em 2026-12-22): `afd`, `aej`, `espelho`, `he`, `banco-horas`,
`atrasos`, `esocial`. O `afdt` saiu do catálogo (ADR 0413 W7): é formato da Portaria 1510/2009, e a
importação de AFDT legado continua em Importações.

---

## 2. O estado real (medido em 2026-12-22)

`RelatorioController@gerar()` despacha por chave:

| Chave | O que sai | Disponível quando | Contrato |
|---|---|---|---|
| `afd` | AFD Portaria 671/2021 leiaute "004", por colaborador, de `ponto_marcacoes`, sem `.p7s` | identidade do REP-P configurada (INPI e CNPJ do desenvolvedor) | UC-RELIDX-06..09 |
| `aej` | AEJ leiaute 002, do empregador, lendo a apuração (ADR 0420) | identidade do PTRP configurada | UC-RELIDX-10..12 |
| `espelho` | o PDF do espelho, o mesmo do `GET /ponto/espelho/{id}/imprimir` | sempre | UC-RELIDX-04 |
| `he` · `banco-horas` · `atrasos` | CSV da competência para a folha (`ExportacaoFolhaService`, US-PONTO-019) | sempre | UC-RELIDX-13..16 |
| `esocial` | `abort(501)` | nunca (`disponivel: false`) | UC-RELIDX-01, 17 |

- Dado legal ausente **recusa** (422 com o motivo), nunca inventa campo. Só o empregador da sessão entra no arquivo; colaborador de outro empregador dá 404 (Tier 0).
- Nenhum arquivo leva assinatura CAdES `.p7s`: depende do e-CNPJ A1 e de ADR nova (ADR 0413 D2, US-PONTO-009).
- Fluxo de ponta a ponta no SDD §5.3 F8 e F14.

> **O que este parágrafo dizia em 2026-08-28:** `gerar()` era `abort(501)` para qualquer chave, só o `espelho` tinha `disponivel: true`, e o único card habilitado levava a um 501. Isso não vale mais: o `espelho` passou a sair pela rota do catálogo, e AFD, AEJ e a folha passaram a existir.

---

## 3. O seletor de colaborador

Medido em 2026-12-22: `index()` envia `colaboradores` (`buildColaboradoresElegiveis($businessId)`, escopado à
empresa) e o filtro aparece para os relatórios com `requer_colaborador: true` (`afd`, `espelho`).
Relatório por pessoa não gera sem um escolhido (UC-RELIDX-03). Em 2026-08-28 o backend não mandava
essa prop e o seletor nunca aparecia.

---

## 4. Fontes canônicas (ordem de precedência)

Vale a regra-mestre de [proibicoes.md](../../proibicoes.md):
**teste verde citando o UC > `.casos.md` > `.charter.md` > `SPEC.md`**.

| Ordem | Fonte | Papel |
|---|---|---|
| 1 | [`SDD-espelho-e-jornada-v1.0.md`](SDD-espelho-e-jornada-v1.0.md) §5.3 **F8**, §5.4 item 4, §6.5 **CU-PONTO-14** | fluxo, dívida e caso de uso |
| 2 | `Relatorios/Index.casos.md` | contrato executável (UC) |
| 3 | `Relatorios/Index.charter.md` — **`status: draft`** | intenção-lei, não ratificada |
| 4 | [`SPEC.md`](SPEC.md) US-PONTO-006 (AFD legacy) · **US-PONTO-009 (AEJ canon)** · US-PONTO-019 (folha) | escopo |
| 5 | Lei: **Portaria MTP 671/2021 Anexo VI** (AEJ) | contrato de domínio |

⚠️ **`AFDT` não é mais exportado** — a Portaria 671/2021 o substituiu pelo **AEJ** e o card saiu do
catálogo (ADR 0413 W7). Não o traga de volta.

---

## 5. Estado MEDIDO em 2026-08-28

| Item | Estado |
|---|---|
| Tela em Inertia/React sobre `AppShellV2` | ✅ |
| `Index.charter.md` | ✅ existe — **`status: draft`** |
| `Index.casos.md` | ✅ existe |
| Scorecard | ✅ `ponto-relatorios-index.yaml` |
| Cor crua no `.tsx` | 1: `:132 text-stone-400` (padrão do `os-page-h`) |
| Mapa `cor` → token | ✅ já tokenizado (`corClasses`), com nota no fonte de que **azul hue 240 é proibido** no DS roxo |
| Relatórios funcionais **por esta rota** | em 2026-08-28: **0 de 8**. Em 2026-12-22: **6 de 7** (todos menos `esocial`) — ver §2 |

O bloco `// @docvault` no topo do `.tsx` cita `US-PONT-012`, `R-PONT-001/005` e um teste sob o
módulo **`PontoWr2`** — ⚠️ **nome legacy: no disco o módulo é `Ponto`, e `PontoWr2` não existe.**
O path completo **não é reproduzido aqui de propósito**: doc vivo citando um `Modules/<X>` que não
existe conta como **ghost** no `knowledge-drift`, e a catraca `sdd-scorecard --ratchet` (GT-G3)
reprova por isso — foi o que aconteceu na 1ª versão deste arquivo (`ghost_count` 12 → 13).
Não verifiquei se esses ids e esse teste existem hoje; **não os trate como âncora** sem conferir.

Cobertura **não é restateada aqui** — rode `npm run screen-coverage:report` e `npm run casos:report`.

---

## 6. Verificação

```bash
node .claude/hooks/block-mwart-violation.mjs   # path no stdin: rc=0 após este RUNBOOK
node scripts/memory-schemas/validate.mjs memory/requisitos/Ponto/RUNBOOK-relatorios.md
npm run typecheck:baseline:check               # delta deve ser +0
npm run casos:check
```

Pest e PHPStan **não** rodam local nem no Hostinger — CT 100, sempre
([ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md)).

---

## 7. Não fazer

- ❌ **Não marcar relatório como `disponivel: true` antes de o `gerar()` responder** por aquela
  chave. É a violação direta de `CU-PONTO-14` (hoje só o `esocial` está nesse caso, e está `false`).
- ❌ **Não gerar AFD/AEJ inventando dado legal ausente** (INPI, CPF, PTRP, motivo de marcação manual): é recusa com contagem (UC-RELIDX-08, 11).
- ❌ **Não usar cor crua nos cards.** O mapa `corClasses` já traduz a "cor" lógica do backend para
  token do DS, e o fonte registra que **azul (hue 240) é proibido** — `'blue'` cai no primary roxo.
- ❌ **Não trazer o `afdt` de volta ao catálogo** — ver §4.
- ❌ **Não promover o charter a `status: live`** — depende de [W] aprovar Non-Goals + Anti-hooks.
