---
id: pages-nutricao-prontuario-casos
casos: Prontuário nutricional · /nutricao/planos/{id}
irmaos: Prontuario.charter.md (lei) · Prontuario.tsx (tela)
tecnica: Caso de uso = narrativa do nutricionista da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: prontuário apagado ou alterado fere a Res. CFN 594/2017; prescrição por quem não tem CRN é exercício ilegal; outra profissão lendo o prontuário é quebra de sigilo; IMC digitado à mão diverge do peso.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar NutricaoProntuarioContratoTest."
related_us: [US-NUT-001, US-NUT-002, US-NUT-003, US-NUT-005, US-NUT-006, US-LC-017, US-LC-018]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-NUTP-10; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Prontuário nutricional (`/nutricao/planos/{id}`)

> **Âncora:** ADR 0461 D4 (prontuário e sigilo por profissão), Res. CFN 594/2017 e SPEC US-NUT-001, US-NUT-002 e US-NUT-005. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-NUTP-01 | só o nutricionista do plano abre; fisioterapeuta da equipe, carteira do LinhaCuidado e 99 → 404, inclusive ao gravar | must | `NutricaoProntuarioContratoTest` |
| UC-NUTP-02 | anamnese, diagnóstico nutricional, conduta e evolução gravam com o CRN do autor; tipo fora da norma e texto vazio recusados | must | `NutricaoProntuarioContratoTest` |
| UC-NUTP-03 | corrigir é retificar: o original fica; retificar registro de outro prontuário é recusado | must | `NutricaoProntuarioContratoTest` |
| UC-NUTP-04 | só nutricionista com CRN completo escreve e prescreve; sem CRN lê e recebe 403 ao gravar | must | `NutricaoProntuarioContratoTest` |
| UC-NUTP-05 | antropometria: IMC calculado, data futura e peso fora da faixa recusados, série por data na tela | must | `NutricaoProntuarioContratoTest` |
| UC-NUTP-06 | o autor assina o registro com ICP-Brasil; o documento é o texto exato; quem não escreveu não assina | must | `ProfissionalFluxoCompletoContratoTest` (C3-07) |
| UC-NUTP-07 | na associação com linha de cuidado, CRN sem conferência, suspenso ou vencido lê e não escreve | must | `ConselhoConferidoContratoTest` (C3-03) |
| UC-NUTP-08 | recordatório 24h e plano alimentar por alimento e porção com o CRN; vigente é o mais recente já começado; sem TACO embutida | must | `NutricaoPlanoAlimentarContratoTest` |
| UC-NUTP-09 | termo de telenutrição aceito por versão do texto; prescrição de suplementos da Res. CFN 656/2020 com CRN, assinada com ICP-Brasil só pelo autor | must | `NutricaoTelenutricaoContratoTest` |

---

## UC-NUTP-01 · Sigilo do prontuário nutricional · `must`
- **Aceite:** Dado um plano com nutricionista e fisioterapeuta na equipe · Quando o nutricionista abre · Então vê o prontuário e pode escrever. A fisioterapeuta (mesmo com `nutricao.access`), quem tem a carteira do LinhaCuidado e o nutricionista da 99 recebem 404, inclusive ao gravar registro; nada é gravado.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUTP-01`.
- **Status: 🧪**

## UC-NUTP-02 · As 4 partes da Res. CFN 594/2017 · `must`
- **Aceite:** Dado o nutricionista com CRN 12345/SC · Quando grava anamnese, diagnóstico nutricional, conduta e evolução · Então os 4 registros ficam no plano, com o paciente do plano, a empresa da sessão e o CRN 12345/SC gravados. Tipo "receita" e texto vazio são recusados.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUTP-02`.
- **Status: 🧪**

## UC-NUTP-03 · Corrigir sem apagar · `must`
- **Aceite:** Dado um diagnóstico com erro · Quando o nutricionista retifica · Então o original continua com o texto dele e a retificação aponta para ele, com o tipo do original. Retificar um registro de outro prontuário (da 99) é recusado.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUTP-03`.
- **Status: 🧪**

## UC-NUTP-04 · Só CRN escreve e prescreve · `must`
- **Persona:** nutricionista recém-incluída na equipe, ainda sem o número do CRN cadastrado.
- **Aceite:** Dado a nutricionista sem registro · Quando abre o prontuário · Então lê, com `pode_escrever` falso; ao gravar registro ou medida · Então 403. A fisioterapeuta da equipe recebe 404. Só o nutricionista com CRN, registro e UF pode prescrever.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUTP-04`.
- **Status: 🧪**

## UC-NUTP-05 · Antropometria com gráfico · `must`
- **Aceite:** Dado 68,4 kg hoje e 72 kg há 4 semanas, com 165 cm · Quando a tela abre · Então as medidas vêm em ordem de data, com IMC 26,4 (sobrepeso) e 25,1 calculados no servidor e a cintura de 80 cm. Data no futuro e peso de 7 kg são recusados.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUTP-05`.
- **Status: 🧪**

## UC-NUTP-06 · Assinar o registro com ICP-Brasil · `must`
- **Persona:** nutricionista que atende pela associação e quer dispensar o papel (Res. CFM 1.821/2007, ADR 0472).
- **Aceite:** Dado um registro que ela escreveu · Quando baixa o documento, assina no assinador A1/A3 e envia o .p7s · Então o registro mostra "assinado ICP-Brasil · v1" e só o hash do documento fica guardado. Se o texto mudar depois, a assinatura fica invalidada e só uma nova versão assinada vale. Quem não escreveu o registro não baixa o documento para assinar (403).
- **Teste:** `ProfissionalFluxoCompletoContratoTest` — `C3-07 · UC-NUTP-06`.
- **Status: 🧪**

## UC-NUTP-07 · CRN conferido para escrever · `must`
- **Aceite:** Dado a associação com a linha de cuidado · Quando o CRN da nutricionista não foi conferido, está suspenso ou a conferência venceu · Então o prontuário abre, `pode_escrever` vem falso e gravar responde 403. Conferido ativo, grava.
- **Teste:** `ConselhoConferidoContratoTest` — `C3-03 · UC-NUTP-07`.
- **Status: 🧪**

## UC-NUTP-08 · Recordatório 24h e plano alimentar por porções · `must`
- **Âncora:** SPEC US-NUT-003 (DoD: a TACO só entra com os termos de reuso conferidos; sem eles, o plano sai por texto e porções).
- **Aceite:** Dado a nutricionista com CRN 12345/SC · Quando grava o recordatório do dia anterior com refeição, horário, alimento e quantidade · Então ele aparece no prontuário. Dia futuro, item sem alimento e refeição sem itens são recusados. Quando prescreve o plano por refeição com alimento e porção · Então o plano grava com o CRN carimbado; entre três planos (há 10 dias, hoje e mês que vem) o vigente é o de hoje; nenhum se altera nem se apaga. A tela informa `taco_liberada` falso e não calcula nutrientes. Nutricionista sem CRN lê e recebe 403 ao gravar; a fisioterapeuta da equipe e a nutricionista da 99 recebem 404, e nada é gravado.
- **Teste:** `NutricaoPlanoAlimentarContratoTest` — `UC-NUTP-08`.
- **Status: 🧪**

## UC-NUTP-09 · Termo de telenutrição e suplementos com ICP-Brasil · `must`
- **Âncora:** SPEC US-NUT-006 (DoD: termo conforme a Res. CFN 760/2023; prescrição conforme a Res. CFN 656/2020).
- **Aceite:** Dado a nutricionista com CRN 12345/SC · Quando abre o prontuário sem aceite · Então a tela mostra o termo da versão atual e "sem aceite". Registrar o aceite sem confirmar que o paciente leu, ou com forma fora de papel/eletrônica, é recusado; confirmado, o aceite vale para aquela versão, e mudar o texto do termo exige aceite novo. Quando prescreve suplemento · Então cada item exige composição, forma, dose, frequência e duração; a prescrição grava com o CRN carimbado e não se altera nem se apaga. O documento a assinar traz a Res. CFN 656/2020 e o CRN; assinada, a tela mostra a assinatura válida. A colega da equipe não baixa para assinar a prescrição de outra (403); sem CRN não prescreve nem registra o termo (403); a 99 recebe 404.
- **Teste:** `NutricaoTelenutricaoContratoTest` — `UC-NUTP-09`.
- **Status: 🧪**

## UC-NUTP-10 · Depois das 21h, medida, plano, recordatório, termo e suplementos usam a data de hoje `[must]`
- **Persona:** o nutricionista que registra à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando registro qualquer um deles · Então a data sugerida é 20/12, e os envios vão com ela.
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-NUTP-10` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Cálculo de nutrientes do plano pela TACO, quando os termos forem conferidos (US-NUT-003); diário do app com sintomas intestinais e dor (US-NUT-004).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-NUT-001/002/005 (lote 4 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-02 · [CC] UC-NUTP-06 (assinatura ICP-Brasil do registro) e UC-NUTP-07 (CRN conferido) — lote C3 do VivaFibro, ADR 0472.
- 2026-12-08 · [CC] UC-NUTP-08 recordatório 24h e plano por porções (US-NUT-003, sem TACO).
- 2026-12-08 · [CC] UC-NUTP-09 termo de telenutrição e suplementos com ICP-Brasil (US-NUT-006).
