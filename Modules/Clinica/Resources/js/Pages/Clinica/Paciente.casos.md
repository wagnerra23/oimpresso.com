---
id: modules-clinica-pages-clinica-paciente-casos
casos: Ficha do paciente · /clinica/pacientes/{id}
irmaos: Paciente.charter.md (lei) · Paciente.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o paciente só indica o profissional se tiver certeza de que ele vê só o que foi liberado.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-003]
---

# Casos de Uso & Aceite — Ficha do paciente na clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINPAC-01 | só o que o paciente liberou, para este profissional | must | `ClinicaCompartilhamentoContratoTest` (C4-03) |
| UC-CLINPAC-02 | revogado some na hora; o prontuário da clínica fica | must | `ClinicaCompartilhamentoContratoTest` (C4-04) |
| UC-CLINPAC-03 | a associação vê só o fato, nunca a evolução | must | `ClinicaCompartilhamentoContratoTest` (C4-05) |
| UC-CLINPAC-04 | nota privada só do autor, cifrada | must | `ClinicaNiveisContratoTest` (C4-09) |
| UC-CLINPAC-05 | supervisionado pendente até o aceite | must | `ClinicaNiveisContratoTest` (C4-10) |
| UC-CLINPAC-06 | o 1º atendimento chega ao plano do paciente | must | `ClinicaFluxoIndicacaoContratoTest` (C4-08) · `e2e/c4-clinica-indicada.spec.ts` |

---

## UC-CLINPAC-01 · Só o liberado · `must`
- **Aceite:** Dado o paciente que liberou só as etapas · Quando o profissional abre a ficha · Então vê as 6 etapas e "não liberou" em documentos e evolução; um colega da mesma clínica sem autorização não vê nada.
- **Status: 🧪**

## UC-CLINPAC-02 · Revogar vale na hora · `must`
- **Aceite:** Dado um atendimento já registrado · Quando o paciente revoga · Então nenhuma seção abre mais, nenhuma leitura nova é feita e o atendimento continua no prontuário da clínica.
- **Status: 🧪**

## UC-CLINPAC-03 · Associação vê o fato · `must`
- **Aceite:** Dado `escrever_plano` · Quando a clínica registra o atendimento · Então a associação vê "Primeiro atendimento de medicina" e nunca o texto; sem a permissão, não vê nada novo.
- **Status: 🧪**

## UC-CLINPAC-04 · Nota privada · `must`
- **Aceite:** Dado a psicóloga que escreveu nota privada · Quando outra pessoa (inclusive o Responsável técnico) abre a ficha · Então a nota não vem; no banco, evolução e nota estão cifradas.
- **Status: 🧪**

## UC-CLINPAC-05 · Supervisionado · `must`
- **Aceite:** Dado o registro do supervisionado · Quando ele mesmo ou outro profissional tenta aceitar · Então 403; quando o supervisor aceita, vale e vai ao plano.
- **Status: 🧪**

## UC-CLINPAC-06 · Do convite ao plano · `must`
- **Aceite:** Dado o paciente que convidou · Quando o profissional registra o 1º atendimento · Então a área do paciente mostra "Em atendimento" e "Primeiro atendimento", sem o texto clínico.
- **Status: 🧪**