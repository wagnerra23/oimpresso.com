---
id: modules-clinica-pages-clinica-hoje-casos
casos: Hoje da clínica · /clinica
irmaos: Hoje.charter.md (lei) · Hoje.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a clínica pequena abre o sistema no celular entre um paciente e outro.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-002]
---

# Casos de Uso & Aceite — Hoje da clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINHOJE-01 | só os pacientes desta clínica | must | `ClinicaCompartilhamentoContratoTest` (C4-06) |
| UC-CLINHOJE-02 | a Recepção vê só nomes | must | `ClinicaNiveisContratoTest` (C4-09) |
| UC-CLINHOJE-03 | registro do supervisionado espera o aceite | must | `ClinicaNiveisContratoTest` (C4-10) |

---

## UC-CLINHOJE-01 · Só os meus pacientes · `must`
- **Aceite:** Dado duas clínicas indicadas por pacientes diferentes · Quando A abre o Hoje · Então só o paciente de A aparece.
- **Status: 🧪**

## UC-CLINHOJE-02 · Recepção sem dado clínico · `must`
- **Aceite:** Dado um atendimento registrado · Quando a Recepção abre o Hoje · Então vê o nome do paciente e nenhum texto clínico, e a ficha responde 403.
- **Status: 🧪**

## UC-CLINHOJE-03 · Pendente de aceite · `must`
- **Aceite:** Dado um registro do supervisionado · Quando o supervisor abre o Hoje · Então o registro aparece com "Aceitar".
- **Status: 🧪**