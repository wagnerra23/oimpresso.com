---
id: modules-associacoes-pages-associacoes-leis-casos
casos: Biblioteca de leis · /associacoes/leis
irmaos: Leis.charter.md (lei) · Leis.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno da rede vazando para associação ou para o site; lei errada no dossiê de uma associação.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: []
---

# Casos de Uso & Aceite — Biblioteca de leis (`/associacoes/leis`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-LEIS-01 | lei do Gerente entra no nível certo | must | `DossieDaRedeTest` |
| UC-LEIS-02 | lei municipal publicada vai ao site pela cidade | must | `DossieDaRedeTest` |

---

## UC-LEIS-01 · lei do Gerente entra no nível certo · `must`
- **Aceite:** Dado leis do Gerente com abrangência Brasil, Santa Catarina, uma cidade, uma cidade de outra UF e uma lista de cidades · Quando importadas · Então viram federal, estadual SC, municipal (com a cidade), municipal com a UF certa e referência.
- **Teste:** `DossieDaRedeTest` — `UC-LEIS-01`.
- **Status: 🧪**

## UC-LEIS-02 · lei municipal publicada vai ao site pela cidade · `must`
- **Aceite:** Dado uma lei municipal de Criciúma marcada para o site · Quando o site monta /direitos/leis · Então ela sai com a cidade "criciuma"; lei federal sai sem cidade.
- **Teste:** `DossieDaRedeTest` — `UC-LEIS-02`.
- **Status: 🧪**
