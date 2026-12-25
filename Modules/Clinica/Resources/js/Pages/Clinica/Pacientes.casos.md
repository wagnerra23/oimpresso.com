---
id: modules-clinica-pages-clinica-pacientes-casos
casos: Pacientes da clínica · /clinica/pacientes
irmaos: Pacientes.charter.md (lei) · Pacientes.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a recepção e o profissional acham o paciente em segundos, no celular.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-CLIN-007]
---

# Casos de Uso & Aceite — Pacientes da clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLILIS-01 | a lista e a busca vêm do servidor, só desta clínica | must | `UsabilidadeU2ContratoTest (U2-06)` |
| UC-CLILIS-02 | busca sem resultado tem próximo passo e botão | must | `e2e/u2/usabilidade-u2.spec.ts (U2-06)` |

---

## UC-CLILIS-01 · a lista e a busca vêm do servidor, só desta clínica · `must`
- **Aceite:** Dado uma busca sem resultado · Quando a tela abre · Então a lista vem vazia, sem erro, e só com pacientes da clínica.
- **Status: 🧪**

## UC-CLILIS-02 · busca sem resultado tem próximo passo e botão · `must`
- **Aceite:** Dado uma busca que não acha ninguém · Quando a tela abre · Então diz o que tentar e mostra "Limpar a busca" e "Marcar para um paciente novo".
- **Status: 🧪**
- 2026-12-24 · [CC] a lista tem página e diz o total (UC-CLIGES-25). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
