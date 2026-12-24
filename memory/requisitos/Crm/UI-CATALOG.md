# Cliente — UI Catalog (auto-gerado bulk W31-10)

> **Ultima atualizacao:** 2026-05-17 (W31-10) · resumo re-medido à mão em 2026-12-22
> ⚠️ **Não há gerador.** O `bash /tmp/generate_catalogs.sh` citado abaixo nunca foi versionado, e o `php artisan ui:catalog-generate` não existe. A fonte viva das telas é `npm run screen-coverage:report` (e `npm run screen:files -- <Mod/Tela>` por tela); a tabela abaixo é retrato de 2026-05-17.
> Pages dir: `resources/js/Pages/Cliente/`

## Resumo

- Telas Inertia tsx do Cliente: **8** em 2026-12-22 (as 7 abaixo + `Grupos/Index.tsx`, com charter e casos)
- Charters `.charter.md`: **8**
- Telas do pipeline CRM ficam fora deste catálogo: **15** em `Modules/Crm/Resources/js/Pages/Crm/`
- Blade do módulo (`Modules/Crm/Resources/views`): **64** `.blade.php` em 2026-12-22. O "0" de 2026-05-17 estava errado

## Telas Inertia tsx

| Tela | Charter | review.md | Status | Round | Smoke pendente |
|---|:---:|:---:|---|---:|:---:|
| `Create.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Edit.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Import.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Index.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Ledger.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Map.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Show.tsx` | OK | - | awaiting-smoke-browser | 1 | sim |
| `Grupos/Index.tsx` | OK | - | não medido | - | - |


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
  - `awaiting-smoke-browser` — charter `draft` aceito, falta smoke biz=1 ([ADR 0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md))
  - `review-pending` — tela em revisao por Wagner
  - `reviewed-no-charter` — review.md existe mas charter ausente (regularizar)
  - `live` — charter status `live` + smoke validado biz=1

## Como regenerar

```bash
bash /tmp/generate_catalogs.sh
```

(Em S4+ vira `php artisan ui:catalog-generate` — issue futura)

---
Gerado por W31-10 (bulk-screen-review-r1, areas isoladas, sem git ops).
