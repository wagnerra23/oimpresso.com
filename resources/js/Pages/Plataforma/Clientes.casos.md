---
id: resources-js-pages-plataforma-clientes-casos
casos: Clientes da plataforma · /plataforma/clientes
irmaos: Clientes.charter.md (lei) · Clientes.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a plataforma sabe quem são os clientes sem ver quem eles atendem.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-SUPER-013]
---

# Casos de Uso & Aceite — Clientes da plataforma

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PLACLI-01 | tipo e número, sem pessoa | must | `UsabilidadeU2ContratoTest (U2-01)` |

---

## UC-PLACLI-01 · tipo e número, sem pessoa · `must`
- **Aceite:** Dado uma clínica com pacientes · Quando o superadmin busca a clínica · Então vê o tipo "clinica" e um número, nunca o nome de um paciente. A empresa operadora (a própria plataforma) não aparece na lista: o "Entrar com registro" leva ao Suporte, que nunca entra nela.
- **Status: 🧪**
