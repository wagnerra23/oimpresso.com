---
id: modules-clinica-pages-clinica-hoje-casos
casos: Hoje da clínica · /clinica
irmaos: Hoje.charter.md (lei) · Hoje.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a clínica pequena abre o sistema no celular entre um paciente e outro.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-002, US-CLIN-007]
---

# Casos de Uso & Aceite — Hoje da clínica

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLIHOJ-01 | só os pacientes desta clínica | must | `ClinicaCompartilhamentoContratoTest` (C4-06) |
| UC-CLIHOJ-02 | a Recepção vê só nomes | must | `ClinicaNiveisContratoTest` (C4-09) · `UsabilidadeU2ContratoTest` (U2-01) |
| UC-CLIHOJ-03 | registro do supervisionado espera o aceite | must | `ClinicaNiveisContratoTest` (C4-10) |
| UC-CLIHOJ-05 | menu por nível, até 6 itens | must | `UsabilidadeU2ContratoTest` (U2-01) · `e2e/u2/usabilidade-u2.spec.ts` (U2-01) |
| UC-CLIHOJ-06 | a clínica é um espaço: ERP fora, também por URL | must | `UsabilidadeU2ContratoTest` (U2-01) |
| UC-CLIHOJ-07 | toda tela vazia com próximo passo e botão | must | `UsabilidadeU2ContratoTest` (U2-06) |
| UC-CLIHOJ-08 | celular: letra 16 px, toque 44 px, axe nos dois temas | must | `e2e/u2/usabilidade-u2.spec.ts` (U2-07) |
| UC-CLIHOJ-09 | grade revisada lado a lado, nota ≥ 9,75 | should | `e2e/u2/usabilidade-u2.spec.ts` (U2-08) |

---

## UC-CLIHOJ-01 · Só os meus pacientes · `must`
- **Aceite:** Dado duas clínicas indicadas por pacientes diferentes · Quando A abre o Hoje · Então só o paciente de A aparece.
- **Status: 🧪**

## UC-CLIHOJ-02 · Recepção sem dado clínico · `must`
- **Aceite:** Dado um atendimento registrado · Quando a Recepção abre o Hoje · Então vê o nome do paciente e nenhum texto clínico — nem o "· indicado" (de onde a pessoa veio) —, e a ficha responde 403.
- **Status: 🧪**

## UC-CLIHOJ-03 · Pendente de aceite · `must`
- **Aceite:** Dado um registro do supervisionado · Quando o supervisor abre o Hoje · Então o registro aparece com "Aceitar".
- **Status: 🧪**

## UC-CLIHOJ-05 · Cada nível vê o seu menu · `must`
- **Aceite:** Dado as 5 pessoas da clínica (Responsável técnico, Profissional, Supervisionado, Recepção, Leitura) · Quando cada uma abre a clínica · Então vê só o seu menu (no máximo 6 itens): Equipe só o Responsável técnico, Agenda quem marca; Financeiro fica fora do menu até existir (nenhum item leva a tela vazia); nada de Vendas nem Produtos. No Hoje, cada recurso "em breve" do plano pago só aparece para quem tem a permissão dele (Agenda online e Lembretes: agenda; Financeiro e NFS-e: financeiro); sem nenhum, nem o título do plano pago aparece.
- **Status: 🧪**

## UC-CLIHOJ-06 · A clínica não é um ERP · `must`
- **Aceite:** Dado a empresa de uma clínica · Quando alguém abre /sells, /products, /fiscal ou /home · Então volta para o Hoje (pedido JSON: 404).
- **Status: 🧪**

## UC-CLIHOJ-07 · Tela vazia com próximo passo · `must`
- **Aceite:** Dado uma clínica sem pacientes ou um dia sem consultas · Quando a tela abre · Então diz o que fazer e tem o botão para fazer ("Marcar a primeira consulta").
- **Status: 🧪**

## UC-CLIHOJ-08 · Feito para o celular e para todos · `must`
- **Aceite:** Dado as telas da clínica em 390 px · Quando medidas · Então todo texto do corpo tem 16 px ou mais, todo alvo de toque 44 px ou mais, não há rolagem lateral e o axe não acha violação séria nos dois temas.
- **Status: 🧪**

## UC-CLIHOJ-09 · Revisão visual · `should`
- **Aceite:** Dado a grade de telas (desktop e celular) gerada pelo e2e-gate · Quando revisada lado a lado · Então a nota é 9,75 ou mais (registrada no PR U2).
- **Status: 🧪**
