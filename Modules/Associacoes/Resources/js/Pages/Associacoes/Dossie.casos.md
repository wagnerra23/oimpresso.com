---
id: modules-associacoes-pages-associacoes-dossie-casos
casos: Dossiê da associação · /associacoes/{id}/dossie
irmaos: Dossie.charter.md (lei) · Dossie.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno da rede vazando para associação ou para o site; lei errada no dossiê de uma associação.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: []
---

# Casos de Uso & Aceite — Dossiê da associação (`/associacoes/{id}/dossie`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DOSSIE-01 | prazos do MROSC pelo tempo de CNPJ | must | `DossieDaRedeTest` |

---

## UC-DOSSIE-01 · prazos do MROSC pelo tempo de CNPJ · `must`
- **Aceite:** Dado uma associação fundada em 12/03/2024 · Quando o dossiê é aberto em 02/12/2026 · Então município e estado aparecem liberados e a União a partir de 12/03/2027; sem data de fundação, nenhum prazo é liberado.
- **Teste:** `DossieDaRedeTest` — `UC-DOSSIE-01`.
- **Status: 🧪**
