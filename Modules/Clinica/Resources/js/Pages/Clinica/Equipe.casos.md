---
id: modules-clinica-pages-clinica-equipe-casos
casos: Equipe da clínica · /clinica/equipe
irmaos: Equipe.charter.md (lei) · Equipe.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: cada pessoa da clínica vê só o que o nível dela permite — e a recepção nunca vê dado clínico.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-004]
---

# Casos de Uso & Aceite — Equipe da clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINEQ-01 | matriz nível × ação (5 níveis × 6 ações) | must | `ClinicaNiveisContratoTest` (C4-09, dataset) |
| UC-CLINEQ-02 | só o Responsável técnico mexe na equipe | must | `ClinicaNiveisContratoTest` (C4-09, dataset) |
| UC-CLINEQ-03 | equipe conta no limite de usuários do plano, se a plataforma ligar | should | `ClinicaNiveisContratoTest` |

---

## UC-CLINEQ-01 · Cada nível faz só o que deve · `must`
- **Aceite:** Dado a matriz de `clinica.niveis` · Quando cada nível chama ver pacientes, abrir ficha, escrever, aceitar, equipe e agenda · Então a resposta do servidor é a da matriz (200/201 ou 403).
- **Status: 🧪**

## UC-CLINEQ-02 · Equipe só do responsável · `must`
- **Aceite:** Dado um Profissional, Supervisionado, Recepção ou Leitura · Quando abre a Equipe · Então 403.
- **Status: 🧪**

## UC-CLINEQ-03 · A equipe conta no limite do plano · `should`
- **Aceite:** Dado a regra `cota_na_equipe` ligada pela plataforma para a clínica e o limite de usuários cheio · Quando cadastro alguém na equipe · Então é recusado com o motivo · E desligada, o cadastro segue como sempre.
- **Status: 🧪**
