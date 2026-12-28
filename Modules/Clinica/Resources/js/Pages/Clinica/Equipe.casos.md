---
id: modules-clinica-pages-clinica-equipe-casos
casos: Equipe da clínica · /clinica/equipe
irmaos: Equipe.charter.md (lei) · Equipe.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: cada pessoa da clínica vê só o que o nível dela permite — e a recepção nunca vê dado clínico.
owner: wagner
last_run: "2026-12-28"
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
| UC-CLINEQ-05 | quem já tem login na empresa entra na equipe sem login novo | must | `ClinicaNiveisContratoTest` |
| UC-CLINEQ-06 | número do conselho só entra com o estado dele | should | `ClinicaNiveisContratoTest` |
| UC-CLINEQ-04 | da Equipe, quem administra a empresa chega à Segurança | should | `ClinicaNiveisContratoTest` |

---

## UC-CLINEQ-01 · Cada nível faz só o que deve · `must`
- **Aceite:** Dado a matriz de `clinica.niveis` · Quando cada nível chama ver pacientes, abrir ficha, escrever, aceitar, equipe e agenda · Então a resposta do servidor é a da matriz (200/201 ou 403).
- **Status: 🧪**

## UC-CLINEQ-02 · Equipe só do responsável · `must`
- **Aceite:** Dado um Profissional, Supervisionado, Recepção ou Leitura · Quando abre a Equipe · Então 403.
- **Status: 🧪**

## UC-CLINEQ-03 · A equipe conta no limite do plano · `should`
- **Aceite:** Dado a regra `cota_na_equipe` ligada pela plataforma para a clínica e o limite de usuários cheio · Quando cadastro alguém na equipe · Então é recusado com o motivo · E desligada, o cadastro segue como sempre. Quem já tem login na empresa já conta no plano e entra na equipe mesmo com o limite cheio.
- **Status: 🧪**

## UC-CLINEQ-05 · Quem já entra no sistema vai para a equipe com o mesmo login · `must`
- **Aceite:** Dado uma pessoa ativa desta empresa que ainda não está na equipe · Quando o responsável a escolhe em "Quem" e dá o nível · Então ela entra na equipe e em "Quem atende", com o mesmo usuário, senha, e-mail e papéis que já tinha.
- **E:** na clínica que recebeu o módulo pelo pacote, sem o cadastro pelo site, a primeira pessoa entra do mesmo jeito.
- **E:** pessoa de outra empresa, inativa, sem login ou já na equipe → 422 e nada muda; duas vezes ao mesmo tempo → entra uma vez só; o responsável não troca o próprio nível por aqui.
- **Status: 🧪**

## UC-CLINEQ-04 · Da Equipe para a Segurança · `should`
- **Aceite:** Dado a clínica, cujo menu não tem o grupo Usuários · Quando quem administra a empresa abre a Equipe · Então vê "Segurança", que leva às entradas, aos aparelhos e às regras de acesso.
- **E:** quem cuida da equipe sem administrar a empresa não vê o botão.
- **Status: 🧪**

## UC-CLINEQ-06 · O registro no conselho leva o estado certo · `should`
- **Aceite:** Dado alguém entrando na equipe com número no conselho · Quando o estado do conselho não foi escolhido · Então é recusado e a tela pede o estado · E com ele escolhido, o registro nasce com aquele estado.
- **Status: 🧪**
