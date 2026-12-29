# KB — UI Catalog (auto-gerado bulk W31-10)

> **Ultima atualizacao:** 2026-12-22 (auditoria do KB, lote 5 — reescrito à mão; o gerador `bash /tmp/generate_catalogs.sh` citado na v1 não existe no repo).
> **Fonte viva dos arquivos de cada tela:** `npm run screen:files -- <tela>` (charter, casos, scorecard, e2e, RUNBOOK). Esta página é só o índice.
> Pages dir: `resources/js/Pages/kb/` + `Modules/KB/Resources/js/Pages/ads/Admin/`

## Telas Inertia

| Tela | Rota | Quem serve | Charter |
|---|---|---|---|
| `kb/Index.v2.tsx` | `/kb` (e 302 de `/kb/v2` e `/sops`) | `KbController@indexV2` | `Index.v2.charter.md` |
| `kb/Graph.tsx` | `/kb/graph` | closure sem props — fachada (US-KB-006) | `Graph.charter.md` (`draft`) |
| `ads/Admin/Graph.tsx` (em `Modules/KB/Resources/js/Pages/`) | `/ads/admin/graph` | `Admin/GraphController@index`, rota em `Modules/Forja/Http/routes.php` | `Graph.charter.md` (`draft`) |

Componentes com charter próprio em `kb/_components/`: `NodeReader`, `PathsDialog`, `TroubleshooterDialog` (os três `draft`).

A tela `kb/Index.tsx` saiu em 2026-12-17 ([#12693](https://github.com/wagnerra23/oimpresso.com/pull/12693)).
A tela `Jana/Memoria` é servida pelo `MemoriaController` do KB, mas o charter e a página moram na Jana.

## Blade legacy restantes

sem Blade legacy direto neste modulo

## Migracao planejada (MWART — [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md))

- Estimativa de telas Blade alvo MWART: **0**
- Prioridade: **N/A — Inertia/React majoritario**
- Skill canon: `migracao-blade-react` (Tier B auto-trigger)
- Cross-ref: `memory/sessions/2026-05-17-blade-migration-plan.md` (plano executivo cross-projeto)

## Convencoes

- **Charter obrigatorio** antes de `Write` em `.tsx` ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md))
- **review.md** = avaliacao Wagner pos-smoke browser (criar quando aprovar visualmente em prod)
- **Status pipeline:**
  - `legacy` — sem charter, sem review (precisa charter + MWART F1 design)
  - `charter-WIP` — charter aberto sem status valido
  - `awaiting-smoke-browser` — charter `draft` aceito, falta smoke manual em biz=1 (teste automatizado é no tenant 98, [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md))
  - `review-pending` — tela em revisao por Wagner
  - `reviewed-no-charter` — review.md existe mas charter ausente (regularizar)
  - `live` — charter status `live` + smoke validado biz=1

## Como regenerar

Não há gerador. Para a lista viva de arquivos por tela use `npm run screen:files -- <tela>` e `npm run screen-coverage:report`.

---
Gerado por W31-10 (bulk-screen-review-r1, areas isoladas, sem git ops).
