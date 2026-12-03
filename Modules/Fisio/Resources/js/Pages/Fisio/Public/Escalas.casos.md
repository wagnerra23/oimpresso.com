---
id: modules-fisio-pages-fisio-public-escalas-casos
casos: Fisio · Como você está? · /fisio/consulta/{consulta}/escalas
irmaos: Escalas.charter.md (lei) · Escalas.tsx (tela) · Modules/Fisio/Services/Jornada/EscalasPreConsulta.php (regra)
tecnica: Caso de uso = narrativa do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: o laudo se monta com o que o paciente já disse. Se ele digitar na consulta o que podia ter respondido no celular, a consulta perde tempo e o laudo perde dado.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — FisioJornadaE1ContratoTest entra na lane verticais-pest (MySQL) neste PR."
related_us: [US-FISIO-100]
---

# Casos de Uso & Aceite — Fisio · Como você está? (`/fisio/consulta/{consulta}/escalas`)

> **Âncora:** E1-03 (escalas no app antes da consulta aparecem para o profissional com resumo). ADR 0478.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FESC-01 | o link abre as 3 escalas sem dado pessoal; responder grava | must | `FisioJornadaE1ContratoTest` |
| UC-FESC-02 | uma resposta por atendimento; fora da faixa ou link ruim não grava | must | `FisioJornadaE1ContratoTest` |
| UC-FESC-03 | sem autorização de teleatendimento nada é gravado | must | `FisioJornadaE1ContratoTest` |

## UC-FESC-01 · Três toques `[T0]` · `must`

- **Dado** o link assinado do atendimento,
- **Quando** o paciente abre e responde dor, cansaço e função,
- **Então** a resposta é gravada e a página não mostra o nome nem nada clínico.
- **Status:** 🧪

## UC-FESC-02 · Uma vez por consulta · `must`

- **Dado** uma resposta já gravada,
- **Quando** o paciente manda de novo, manda 11, ou abre sem assinatura,
- **Então** nada muda (403 para link ruim, erro no campo para fora da faixa) e a linha do tempo tem um evento só.
- **Status:** 🧪

## UC-FESC-03 · Autorização do paciente `[T0]` · `must`

- **Dado** paciente sem a autorização de teleatendimento,
- **Quando** abre ou responde,
- **Então** vê que precisa autorizar no app e nada é gravado.
- **Status:** 🧪
