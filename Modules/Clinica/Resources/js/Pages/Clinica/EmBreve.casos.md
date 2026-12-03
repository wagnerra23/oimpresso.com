---
id: modules-clinica-pages-clinica-embreve-casos
casos: Em breve · /clinica/{recurso}
irmaos: EmBreve.charter.md (lei) · EmBreve.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: grátis até poder pagar — o profissional vê o valor antes de existir preço.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-005]
---

# Casos de Uso & Aceite — Em breve

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINPLANO-01 | recurso pago mostra o ganho, sem travar o prontuário | must | `ClinicaComercialContratoTest` (C4-07) |
| UC-CLINPLANO-02 | lista de interesse sem cobrança | must | `ClinicaComercialContratoTest` (C4-07) |

---

## UC-CLINPLANO-01 · Ganho sem trava · `must`
- **Aceite:** Dado a clínica no Grátis · Quando abre agenda, lembretes, financeiro ou NFS-e · Então vê o ganho, sem valor em reais, e o atendimento segue registrando.
- **Status: 🧪**

## UC-CLINPLANO-02 · Quero saber quando sair · `must`
- **Aceite:** Dado o Responsável técnico · Quando pede o aviso · Então a clínica entra uma vez na lista de interesse e nenhuma cobrança nasce; quem não decide o plano não pede.
- **Status: 🧪**