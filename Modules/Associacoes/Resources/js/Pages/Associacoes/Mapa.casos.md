---
id: modules-associacoes-pages-associacoes-mapa-casos
casos: Mapeamento e tarefas · /associacoes/mapa
irmaos: Mapa.charter.md (lei) · Mapa.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado interno da rede vazando para associação ou para o site; lei errada no dossiê de uma associação.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: []
---

# Casos de Uso & Aceite — Mapeamento e tarefas (`/associacoes/mapa`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-MAPA-01 | dado interno fica separado do público | must | `DossieDaRedeTest` |

---

## UC-MAPA-01 · dado interno fica separado do público · `must`
- **Aceite:** Dado uma entidade do Gerente com liderança no interno · Quando importada · Então a liderança fica só em `interno`, o público não a contém e a abertura vem da Receita quando faltar.
- **Teste:** `DossieDaRedeTest` — `UC-MAPA-01`.
- **Status: 🧪**
