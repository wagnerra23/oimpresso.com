---
id: pages-educacaofisica-acompanhamento-casos
casos: Acompanhamento de educação física · /educacao-fisica/planos/{id}
irmaos: Acompanhamento.charter.md (lei) · Acompanhamento.tsx (tela)
tecnica: Caso de uso = narrativa do educador físico da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: prescrição sem encaminhamento ou sem o conselho do autor fere a Res. CONFEF 542/2024; plano a distância sem prazo também; dose ajustada por IA ou sem registro da decisão tira o controle do profissional; outra profissão lendo o acompanhamento é quebra de sigilo.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar EducacaoFisicaAcompanhamentoContratoTest."
related_us: [US-EF-001, US-EF-002, US-EF-003, US-EF-004, US-EF-005]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-EFA-09; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Acompanhamento de educação física (`/educacao-fisica/planos/{id}`)

> **Âncora:** ADR 0461 D4/D5, Res. CONFEF 542/2024, TRF-1 2026 (pilates também da fisio) e SPEC US-EF-001, US-EF-002 e US-EF-003. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-EFA-01 | só o profissional do plano abre; nutricionista da equipe, carteira do LinhaCuidado e 99 → 404, inclusive ao gravar | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-02 | passagem guarda resumo de alta, restrições e o encaminhamento; sem anexo recusa; resumo pré-preenchido da fisio; arquivo só para quem acompanha | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-03 | sem passagem não há prescrição; plano assinado com o CREF e o termo aceito; a distância vale 30 dias; plano novo substitui o anterior | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-04 | CREFITO só prescreve pilates; sem número no conselho lê, mas recebe 403 ao gravar | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-05 | motor de dose: prévia sem gravar; aprovar sobe 10%; piorou volta um nível; recusa registrada e dose mantida | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-06 | a dor do app do Fisio (hoje ou ontem) é sugerida como dor de 24 h; check-in velho não | should | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EFA-07 | bateria TC6, sentar-levantar 30 s, TUG, Borg e dor antes/depois; dor de 24 h do check-in do app; gráfico por teste; reavaliação em 6 e 12 semanas | must | `EducacaoFisicaBateriaContratoTest` |
| UC-EFA-08 | turma com vagas e espera por chegada; quem sai libera a vaga ao primeiro da espera; QR assinado só na janela; check-in pelo token e PIN do portal só para quem está ativo; duas faltas seguidas marcam retomar | must | `EducacaoFisicaTurmasContratoTest` |

---

## UC-EFA-01 · Só quem prescreve o exercício abre · `must`
- **Aceite:** Dado um plano com educador físico, fisioterapeuta e nutricionista na equipe · Quando o educador físico abre · Então vê o acompanhamento e pode prescrever. O nutricionista (mesmo com `educacaofisica.access`), quem tem a carteira do LinhaCuidado e o educador físico da 99 recebem 404, inclusive ao registrar passagem ou plano; nada é gravado.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-01`.
- **Status: 🧪**

## UC-EFA-02 · Passagem da fisio com o encaminhamento · `must`
- **Aceite:** Dado a última avaliação assinada da fisio com diagnóstico e CREFITO 1234-F · Quando o educador físico abre · Então o resumo vem pré-preenchido com o diagnóstico e o CREFITO, lido pelo Model do Fisio. Sem o anexo · Então recusado. Com resumo, duas restrições e o PDF · Então a passagem fica com as restrições, o paciente e a empresa do plano, a data da avaliação da fisio e o hash do arquivo; o arquivo abre para quem acompanha e dá 404 para a 99.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-02`.
- **Status: 🧪**

## UC-EFA-03 · Plano assinado e termo da Res. CONFEF 542/2024 · `must`
- **Aceite:** Dado nenhuma passagem · Quando o educador físico assina o plano · Então recusado ("sem encaminhamento guardado não há prescrição"). Com passagem · termo não aceito e Borg máximo abaixo do mínimo são recusados; o plano presencial grava CREF 012345-G/SC, a versão do termo e o hash que confere. O plano a distância assinado em 01/12/2026 vale até 31/12/2026, substitui o anterior e aparece vencido em 01/01/2027.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-03`.
- **Status: 🧪**

## UC-EFA-04 · Conselho certo para a modalidade · `must`
- **Persona:** fisioterapeuta que dá pilates; educador físico recém-incluído, sem o número do CREF.
- **Aceite:** Dado a fisioterapeuta com CREFITO · Quando abre · Então só o pilates é oferecido; caminhada é recusada e pilates é assinado com CREFITO. O educador físico sem número · lê com `pode_prescrever` falso e recebe 403 ao registrar passagem, plano ou ajuste.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-04`.
- **Status: 🧪**

## UC-EFA-05 · Dose por regra explícita · `must`
- **Aceite:** Dado o plano com 20 min, nível 1, dor de base 4 e Borg alvo 3 a 5 · Quando o profissional informa dor 24 h 5 e Borg 4 · Então a prévia sugere +10% (20 → 22 min) sem gravar nada. Aprovada · a dose vai a 22 min, nível 2. Recusada com nota · fica registrada e a dose continua 22. Dor 24 h 8 (acima de 6) aprovada · volta um nível (22 → 20 min, nível 1), com a versão da regra e o CREF gravados.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-05` (e os limites da regra em `EducacaoFisicaEsquemaContratoTest`).
- **Status: 🧪**

## UC-EFA-06 · Dor do app como ponto de partida · `should`
- **Aceite:** Dado o paciente sem check-in recente · Então nenhuma dor é sugerida. Com check-in de 25/11 (velho) · nada. Com check-in de 30/11 com dor 6, olhando em 01/12 · Então a dor 6 de 30/11 é sugerida para o profissional confirmar.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EFA-06`.
- **Status: 🧪**

## UC-EFA-07 · Bateria de testes com reavaliação · `must`
- **Âncora:** SPEC US-EF-004 (DoD: aviso de reavaliação a cada 6 a 12 semanas; dor antes, depois e em 24 h).
- **Aceite:** Dado o educador físico com CREF · Quando abre o acompanhamento sem bateria · Então a situação é "sem bateria". Bateria sem nenhum teste físico, com data futura ou com TUG fora da faixa é recusada. Gravadas duas baterias (01/09 e 10/10) e um check-in do app com dor 3 em 11/10 · Então a tela mostra as duas em ordem com os valores de TC6 e TUG, a dor de 24 h da segunda vem do app (3) e a da primeira fica vazia; em 01/12 a reavaliação está em "alerta" (mais de 6 semanas), até 6 semanas fica "em dia" e depois de 12, "vencida". A bateria não se altera nem se apaga. Sem CREF lê e recebe 403 ao gravar; a nutricionista da equipe e o educador da 99 recebem 404.
- **Teste:** `EducacaoFisicaBateriaContratoTest` — `UC-EFA-07`.
- **Status: 🧪**

## UC-EFA-08 · Turma, lista de espera e check-in por QR Code · `must`
- **Aceite:** Dado uma turma de terça às 9h com 1 vaga · Quando A e B se matriculam · Então A entra e B fica na espera na posição 1; quando A sai, B entra. Dado 8h50 de terça (janela de 15 min antes até o fim) · Então o educador gera o QR (URL assinada que vence no fim da aula); a 99 recebe 404. O check-in sem assinatura ou com token de portal inválido é recusado (403); com o token e o PIN do portal de B grava a presença (201) uma vez só (repetir = 200); o portal de A, que saiu, recebe 404. Fora da janela não há QR (422). Duas aulas seguintes sem presença · Então a matrícula mostra 2 faltas seguidas e retomar. A presença não se apaga.
- **Teste:** `EducacaoFisicaTurmasContratoTest` — `UC-EFA-08`.
- **Status: 🧪**

## UC-EFA-09 · Depois das 21h, a bateria é registrada com a data de hoje `[must]`
- **Persona:** o profissional que lança os testes à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando registro a bateria · Então a data sugerida e enviada é 20/12 (21/12 seria recusada por ser futura).
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-EFA-09` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** FIQR na tela da bateria, lido do LinhaCuidado quando os instrumentos comuns existirem (US-EF-004 · depende da US-LC-003).
- **[BACKLOG]** Leitura do QR pela câmera no app do Fisio e envio da retomada pelo WhatsApp depois de faltas — a tela já marca quem retomar (US-EF-005, depende do portal do Fisio e do módulo Whatsapp).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-EF-001/002/003 (lote 7 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-08 · [CC] UC-EFA-07 bateria de testes com reavaliação (US-EF-004).
- 2026-12-08 · [CC] UC-EFA-08 com a US-EF-005 (turmas, espera e check-in por QR). Refs: ADR 0461 · ADR 0358.
