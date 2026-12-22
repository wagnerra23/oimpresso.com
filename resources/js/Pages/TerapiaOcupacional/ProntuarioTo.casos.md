---
id: pages-terapiaocupacional-prontuario-casos
casos: Prontuário de terapia ocupacional · /terapia-ocupacional/planos/{id}
irmaos: ProntuarioTo.charter.md (lei) · ProntuarioTo.tsx (tela)
tecnica: Caso de uso = narrativa da terapeuta ocupacional da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: prontuário apagado, alterado ou sem assinatura fere a Res. COFFITO 415/2012; escore digitado à mão diverge das respostas; laudo com foto única em vez de série não comprova o que a Lei 15.176/2025 pede; TO calculando a deficiência invade a conclusão da equipe.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "2026-12-01 — lane verticais-pest (MySQL), run 46760095585: os 5 arquivos de teste do TerapiaOcupacional passaram (a única falha do run é a FisioQuestionarioTest UC-FPS-39, que já falha no main)."
related_us: [US-TO-001, US-TO-002, US-TO-003, US-TO-011]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-TOP-09; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Prontuário de TO (`/terapia-ocupacional/planos/{id}`)

> **Âncora:** ADR 0461 D4/D5, Res. COFFITO 415/2012, Lei 15.176/2025 e SPEC US-TO-001, US-TO-002 e US-TO-003. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-TOP-01 | só a TO do plano abre; fisioterapeuta da equipe, carteira do LinhaCuidado e 99 → 404, inclusive ao gravar | must | `TerapiaOcupacionalProntuarioContratoTest` |
| UC-TOP-02 | perfil ocupacional, diagnóstico, prognóstico e evolução assinados com o CREFITO e guarda de 5 anos; tipo fora da norma e texto vazio recusados | must | `TerapiaOcupacionalProntuarioContratoTest` |
| UC-TOP-03 | corrigir é retificar: o original fica; retificar registro de outro prontuário é recusado | must | `TerapiaOcupacionalProntuarioContratoTest` |
| UC-TOP-04 | só TO com CREFITO completo escreve e aplica; sem CREFITO lê e recebe 403 | must | `TerapiaOcupacionalProntuarioContratoTest` |
| UC-TOP-05 | WHODAS 12 em 3 momentos pontuado no servidor e em série por data para o gráfico | must | `TerapiaOcupacionalInstrumentosContratoTest` |
| UC-TOP-06 | Barthel, Lawton e WHODAS 36; resposta inválida, data futura, instrumento fora do catálogo e WHODAS sem registro na OMS recusados | must | `TerapiaOcupacionalInstrumentosContratoTest` |
| UC-TOP-07 | seção funcional do laudo pré-preenchida com a série e os códigos CIF; a 99 não entra; nenhum cálculo de deficiência | must | `TerapiaOcupacionalInstrumentosContratoTest` |
| UC-TOP-08 | a seção da TO no laudo conjunto do ServicoSocial vem deste módulo com a série e os códigos CIF; sem o pacote da TO ou para outra empresa, texto livre | must | `TerapiaOcupacionalLaudoConjuntoContratoTest` |

---

## UC-TOP-01 · Sigilo do prontuário de TO · `must`
- **Aceite:** Dado um plano com TO e fisioterapeuta (ambos CREFITO) na equipe · Quando a TO abre · Então vê o prontuário e pode escrever. O fisioterapeuta (mesmo com `terapiaocupacional.access`), quem tem a carteira do LinhaCuidado e a TO da 99 recebem 404, inclusive ao gravar; nada é gravado.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TOP-01`.
- **Status: 🧪**

## UC-TOP-02 · As 4 partes da Res. COFFITO 415/2012, assinadas · `must`
- **Aceite:** Dado a TO com CREFITO 12345-TO/SC · Quando grava perfil ocupacional, diagnóstico, prognóstico e evolução · Então os 4 registros ficam no plano, com o paciente do plano, a empresa da sessão, o CREFITO gravado, a assinatura que confere com o conteúdo e a guarda até daqui a 5 anos. Tipo "receita" e texto vazio são recusados.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TOP-02`.
- **Status: 🧪**

## UC-TOP-03 · Corrigir sem apagar · `must`
- **Aceite:** Dado um diagnóstico com erro · Quando a TO retifica · Então o original continua com o texto dele e a retificação aponta para ele, com o tipo do original. Retificar um registro de outro prontuário (da 99) é recusado.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TOP-03`.
- **Status: 🧪**

## UC-TOP-04 · Só CREFITO escreve e aplica · `must`
- **Persona:** TO recém-incluída na equipe, ainda sem o número do CREFITO cadastrado.
- **Aceite:** Dado a TO sem registro · Quando abre o prontuário · Então lê, com `pode_escrever` falso; ao gravar registro ou aplicar instrumento · Então 403. O fisioterapeuta da equipe recebe 404.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TOP-04`.
- **Status: 🧪**

## UC-TOP-05 · WHODAS em 3 momentos com gráfico · `must`
- **Aceite:** Dado o WHODAS 12 aplicado no basal (todos 4), aos 3 meses (todos 3) e aos 6 meses (todos 2) · Quando a tela abre · Então as 3 aplicações vêm em ordem de data com soma 48, 36 e 24 e percentual 75, 50 e 25, calculados no servidor, e o detalhe por domínio.
- **Teste:** `TerapiaOcupacionalInstrumentosContratoTest` — `UC-TOP-05`.
- **Status: 🧪**

## UC-TOP-06 · Barthel, Lawton, WHODAS 36 e recusas · `must`
- **Aceite:** Dado Barthel com 5 em cada item, Lawton todo independente e WHODAS 36 de quem não trabalha · Então 50, 8 e 32 (32 itens). Banho com 10, data no futuro, COPM e WHODAS 36 sem dizer se trabalha são recusados. Sem o registro na OMS (WHODAS fora dos liberados), o WHODAS é recusado e some do catálogo.
- **Teste:** `TerapiaOcupacionalInstrumentosContratoTest` — `UC-TOP-06`.
- **Status: 🧪**

## UC-TOP-07 · Seção funcional do laudo pré-preenchida · `must`
- **Aceite:** Dado o WHODAS 12 em 3 momentos e um Barthel · Quando a seção funcional é montada · Então locomoção traz a série 75 → 50 → 25 com d4154 e d4501; autocuidado junta Barthel e WHODAS D3; trabalho traz d640 e d850; o aviso diz que não calcula a deficiência. Uma aplicação da 99 com o mesmo número de paciente não entra. Paciente sem aplicação → sem seção.
- **Teste:** `TerapiaOcupacionalInstrumentosContratoTest` — `UC-TOP-07`.
- **Status: 🧪**

## UC-TOP-08 · A seção chega ao laudo conjunto · `must`
- **Aceite:** Dado o WHODAS 12 em 3 momentos e a TO e o assistente social na equipe · Quando o assistente social inicia o laudo com a seção da TO e a TO salva o texto · Então a seção grava a evidência vinda deste módulo (referência `to_aplicacoes#…`, série 8 → 6 → 4 de locomoção, códigos d4154 e d4501, autocuidado, trabalho e o aviso de que não calcula a deficiência). Sem o pacote da TO na empresa, ou para a 99, não há dados: texto livre.
- **Teste:** `TerapiaOcupacionalLaudoConjuntoContratoTest` — `UC-TOP-08`.
- **Status: 🧪**

## UC-TOP-09 · Depois das 21h, o instrumento é aplicado com a data de hoje `[must]`
- **Persona:** o terapeuta que registra à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando aplico um instrumento · Então a data sugerida é 20/12.
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-TOP-09` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Diário de pacing (US-TO-004); termo de telessaúde (US-TO-005).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-TO-001/002/003 (lote 8 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.