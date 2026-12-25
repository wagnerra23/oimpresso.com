---
id: modules-clinica-pages-clinica-consultas-casos
casos: Agenda da clínica · /clinica/consultas
irmaos: Consultas.charter.md (lei) · Consultas.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a recepção marca a consulta com o paciente no telefone.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-CLIN-007]
---

# Casos de Uso & Aceite — Agenda da clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLICON-01 | paciente novo entra na clínica ao marcar | must | `UsabilidadeU2ContratoTest (U2-04)` |
| UC-CLICON-02 | cancelar tem Desfazer | must | `UsabilidadeU2ContratoTest (U2-04)` |
| UC-CLICON-03 | isolamento e níveis | must | `UsabilidadeU2ContratoTest (U2-04)` |
| UC-CLICON-04 | erro de gente | must | `UsabilidadeU2ContratoTest (U2-06) · e2e/u2/usabilidade-u2.spec.ts (U2-06)` |
| UC-CLICON-05 | marcar em até 30 segundos | must | `e2e/u2/usabilidade-u2.spec.ts (U2-04)` |

---

## UC-CLICON-01 · paciente novo entra na clínica ao marcar · `must`
- **Aceite:** Dado um nome que não está na lista · Quando a recepção marca · Então o paciente nasce na clínica e a consulta aparece no dia.
- **Status: 🧪**

## UC-CLICON-02 · cancelar tem Desfazer · `must`
- **Aceite:** Dado uma consulta marcada · Quando a recepção cancela e toca Desfazer · Então a consulta volta para a agenda.
- **Status: 🧪**

## UC-CLICON-03 · isolamento e níveis · `must`
- **Aceite:** Dado profissional ou paciente de outra empresa · Quando alguém tenta marcar · Então recusa; Supervisionado e Leitura não abrem a agenda.
- **Status: 🧪**

## UC-CLICON-04 · erro de gente · `must`
- **Aceite:** Dado o formulário incompleto · Quando a recepção toca Marcar · Então a mensagem diz o que fazer, sem nome de campo.
- **Status: 🧪**

## UC-CLICON-05 · marcar em até 30 segundos · `must`
- **Aceite:** Dado a recepção no celular, no Hoje · Quando marca uma consulta · Então termina em menos de 30 segundos (cronometrado).
- **Status: 🧪**
- 2026-12-24 · [CC] a agenda leva a "Atender o dia", procura no servidor quem está fora da lista e abre com a pessoa escolhida (UC-CLIGES-25). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
