---
id: pages-medicina-prontuario-casos
casos: Medicina · /medicina/planos/{id}
irmaos: Prontuario.charter.md (lei) · Prontuario.tsx (tela)
tecnica: Caso de uso = narrativa da clínica + critério de aceite verificável (Dado/Quando/Então)
por_que: prontuário médico lido por quem não pode é quebra do sigilo do CFM; registro apagado ou alterado fere a CFM 1.821/2007; escore apresentado como diagnóstico fere a RDC 657/2022; somar o ACR 2016 fora do módulo regulado fere a ADR 0458 D7.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "_pendente_ — o trio nasce com a suíte de contrato; o veredito entra quando a lane verticais-pest (MySQL) rodar MedicinaProntuarioContratoTest, MedicinaEsquemaContratoTest e MedicinaQuestionariosTest."
related_us: [US-MED-001, US-MED-003, US-MED-005, US-MED-014, US-MED-004, US-MED-006, US-MED-007, US-MED-002]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-MEDP-20; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Prontuário médico (`/medicina/planos/{id}`)

> **Âncora:** ADR 0461 D4 (sigilo por conselho e log), D5 (Model do dono), D6 (receita só via Memed) e D8 (escore, nunca diagnóstico); ADR 0458 D7 (ACR 2016 só no núcleo regulado); CFM 1.821/2007; SPEC US-MED-001, US-MED-003 e US-MED-005. Padrão de tela PT-03. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-MEDP-01 | consulta SOAP com CID-10; CID inválido e SOAP vazio recusados; guarda de 20 anos | must | `MedicinaProntuarioContratoTest` |
| UC-MEDP-02 | registro só inclusão (model e banco); correção é adendo | must | `MedicinaProntuarioContratoTest` · `MedicinaEsquemaContratoTest` |
| UC-MEDP-03 | só o médico da equipe com CRM ativo escreve; a 99 recebe 404 | must | `MedicinaProntuarioContratoTest` |
| UC-MEDP-04 | nota de psiquiatria e item de atenção do PHQ-9 só para médico | must | `MedicinaProntuarioContratoTest` |
| UC-MEDP-05 | alergias e medicamentos: incluir, inativar, suspender; nada se apaga | must | `MedicinaProntuarioContratoTest` · `MedicinaEsquemaContratoTest` |
| UC-MEDP-06 | escore calculado pelo servidor; tela sem "diagnóstico" | must | `MedicinaProntuarioContratoTest` · `MedicinaQuestionariosTest` |
| UC-MEDP-07 | WPI/SSS só da avaliação assinada, pelo contrato do núcleo | must | `MedicinaProntuarioContratoTest` |
| UC-MEDP-08 | todo acesso no log, sem conteúdo clínico | must | `MedicinaProntuarioContratoTest` · `MedicinaEsquemaContratoTest` |
| UC-MEDP-09 | sem consentimento nada se publica; o médico publica resumo e só os escores que marcou | must | `MedicinaPublicacaoNaEquipeContratoTest` |
| UC-MEDP-10 | escore de outro paciente recusado; fisioterapeuta não publica pela Medicina; 99 → 404 | must | `MedicinaPublicacaoNaEquipeContratoTest` |
| UC-MEDP-11 | laudo com CID, critérios, foto dos escores e limitações; não se altera nem se apaga; fisio 403, 99 404 | must | `MedicinaLaudoContratoTest` |
| UC-MEDP-12 | só o médico que emitiu assina; o prontuário mostra o laudo assinado | must | `MedicinaLaudoContratoTest` |
| UC-MEDP-13 | o ServicoSocial lê o laudo médico pelo contrato; nada de outra empresa | must | `MedicinaLaudoContratoTest` |
| UC-MEDP-14 | só itens do kit; o pedido se assina e não se altera; fisio 403, 99 404 | must | `MedicinaExamesEncaminhamentoContratoTest` |
| UC-MEDP-15 | o destino é profissional ativo da equipe deste plano; nada de outra empresa | must | `MedicinaExamesEncaminhamentoContratoTest` |
| UC-MEDP-16 | CID só com autorização do paciente; comparecimento sem dias; fisio 403, 99 404 | must | `MedicinaAtestadoVerificacaoContratoTest` |
| UC-MEDP-17 | a verificação pública mostra só metadados; código desconhecido 404 | must | `MedicinaAtestadoVerificacaoContratoTest` |
| UC-MEDP-18 | sem a flag ou sem adaptador, as rotas não existem e nada é gravado | must | `MedicinaReceitaMemedContratoTest` |
| UC-MEDP-19 | itens entram como memed, sem dose e sem duplicar; fisio 403, 99 404 | must | `MedicinaReceitaMemedContratoTest` |

---

## UC-MEDP-01 · Registrar a consulta em SOAP · `must`
- **Persona:** reumatologista da equipe atendendo a paciente com fibromialgia.
- **Aceite:** Dado o médico com CRM ativo na equipe do plano como médico · Quando registra S, A e P com CID " m79.7 " e secundário "g47.0" · Então o registro nasce na empresa 98, com CID "M79.7" e ["G47.0"], assinado pelo perfil dele e com guarda até hoje + 20 anos; a tela mostra "M79.7 · Fibromialgia" e M79.7 abre os favoritos. CID "FIBRO" é recusado; SOAP todo vazio é recusado.
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-01`.
- **Status: 🧪**

## UC-MEDP-02 · Corrigir é adendo · `must`
- **Aceite:** Dado uma consulta registrada · Quando o médico inclui um adendo · Então a consulta original não muda e o adendo aparece sob ela; adendo vazio é recusado. Alterar ou apagar registro, escore ou log é recusado pelo Model (LogicException) e pelo banco (trigger).
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-02`; `MedicinaEsquemaContratoTest` — `UC-MEDP-02`.
- **Status: 🧪**

## UC-MEDP-03 · Só o médico da equipe escreve · `must`
- **Aceite:** O fisioterapeuta da equipe não abre o prontuário (403) nem escreve (403). O médico com CRM que vê a carteira mas não está na equipe como médico lê, sem o botão de escrever, e recebe 403 ao registrar consulta ou alergia. O médico da equipe com o perfil desativado recebe 403. A empresa 99 recebe 404 ao abrir e ao escrever, e nada é gravado.
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-03`.
- **Status: 🧪**

## UC-MEDP-04 · Nota de psiquiatria só para médico · `must`
- **Aceite:** Dado uma nota clínica, uma nota de psiquiatria com adendo e um PHQ-9 com o item 9 pontuado · Quando um médico abre · Então vê as duas notas e o aviso do item 9. Quando a direção técnica (`medicina.ler`) abre · Então vê só a nota clínica, sem o adendo da psiquiatria e sem o aviso, e não escreve. O adendo herda o sigilo da consulta.
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-04`.
- **Status: 🧪**

## UC-MEDP-05 · Alergias e medicamentos em uso · `must`
- **Aceite:** O médico registra a alergia a Dipirona (moderada) e um medicamento em uso (origem "informado"); a mesma alergia ativa de novo é recusada. Inativar a alergia grava a data; suspender o medicamento grava a data. Apagar alergia ou medicamento é recusado pelo Model e pelo banco.
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-05`; `MedicinaEsquemaContratoTest` — `UC-MEDP-05`.
- **Status: 🧪**

## UC-MEDP-06 · Escore calculado, nunca diagnóstico · `must`
- **Aceite:** O PHQ-9 soma 9 itens de 0 a 3 (0 a 27), o GAD-7 7 itens de 0 a 3 (0 a 21) e o ISI 7 itens de 0 a 4 (0 a 28). O servidor recalcula a soma e ignora o que o front mandar como escore. Item faltando, fora da escala ou instrumento desconhecido é recusado. O item 9 do PHQ-9 pontuado marca atenção. WPI e SSS não são calculados no Medicina. A tela diz "Escore calculado" e não usa a palavra "diagnóstico".
- **Teste:** `MedicinaQuestionariosTest` (regra pura) e `MedicinaProntuarioContratoTest` — `UC-MEDP-06`.
- **Status: 🧪**

## UC-MEDP-07 · WPI e SSS da avaliação assinada · `must`
- **Aceite:** Sem implementação do contrato `ForneceAvaliacaoAssinada`, a prop deferida `acr` é nula ("Sem avaliação ACR 2016 assinada"). Com ela, o serviço que alimenta a prop (`AvaliacaoAcrAssinada`) traz só WPI, SSS, a data e quem assinou — o critério e a decisão do médico ficam no módulo dono; outra empresa recebe nada. A prop não vem no primeiro carregamento (`Inertia::defer`).
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-07`.
- **Status: 🧪**

## UC-MEDP-08 · Todo acesso fica no log · `must`
- **Aceite:** Abrir, registrar e abrir de novo (por outro usuário) gravam `prontuario_visto`, `registro_criado` e `prontuario_visto`, com cada usuário; o log não guarda o conteúdo da consulta. Ação fora da lista é recusada.
- **Teste:** `MedicinaProntuarioContratoTest` — `UC-MEDP-08`; `MedicinaEsquemaContratoTest` — `UC-MEDP-02`.
- **Status: 🧪**

## UC-MEDP-09 · Publicar no plano o que o médico liberar · `must`
- **Aceite:** Dado o médico da equipe e o plano sem consentimento · Quando abre o prontuário · Então o cartão sabe que não há consentimento e publicar é recusado. Com o consentimento registrado no plano · Quando publica um resumo com o PHQ-9 marcado · Então a evolução grava com origem "medicina", o texto escrito e só aquele escore (12), e o log da Medicina tem "publicado_na_linha".
- **Teste:** `MedicinaPublicacaoNaEquipeContratoTest` — `UC-MEDP-09`.
- **Status: 🧪**

## UC-MEDP-10 · Só o médico, só escores do paciente · `must`
- **Aceite:** Dado o consentimento vigente · Quando o médico marca o escore de outro paciente · Então é recusado. A fisioterapeuta da equipe recebe 403 e a empresa 99 recebe 404; nada grava.
- **Teste:** `MedicinaPublicacaoNaEquipeContratoTest` — `UC-MEDP-10`.
- **Status: 🧪**

## UC-MEDP-11 · Emitir o laudo médico · `must`
- **Aceite:** Dado dois PHQ-9 (18 há uma semana, 9 hoje) · Quando o médico da equipe emite o laudo com M79.7, critérios e limitações · Então o documento grava o tipo laudo, o CID, só o PHQ-9 mais recente (9/27) e um código de verificação de 32 caracteres; CID inválido e limitações vazias são recusados; alterar e apagar são recusados no Model e no banco; o log tem "documento_emitido". A fisioterapeuta recebe 403 e a empresa 99 recebe 404, inclusive na situação da assinatura.
- **Teste:** `MedicinaLaudoContratoTest` — `UC-MEDP-11`.
- **Status: 🧪**

## UC-MEDP-12 · Assinar o laudo com ICP-Brasil · `must`
- **Aceite:** Dado o laudo emitido · Quando o médico baixa o documento exato · Então ele traz o tipo e o código de verificação. Outro médico da equipe recebe 403 ao assinar; quem emitiu assina, e o prontuário lista o laudo como assinado e dele.
- **Teste:** `MedicinaLaudoContratoTest` — `UC-MEDP-12`.
- **Status: 🧪**

## UC-MEDP-13 · Seção do médico no laudo conjunto · `must`
- **Aceite:** Dado o paciente sem laudo · Então a seção do médico vem vazia. Emitido o laudo · Então a seção traz título, CID-10, "PHQ9 9/27" e as limitações. Pedida para a empresa 99, vem vazia.
- **Teste:** `MedicinaLaudoContratoTest` — `UC-MEDP-13`.
- **Status: 🧪**

## UC-MEDP-14 · Pedir exames do kit · `must`
- **Aceite:** Dado o médico da equipe · Quando pede TSH e vitamina D com uma indicação · Então o documento grava o tipo exames, os dois itens com o nome do kit e a indicação; lista vazia e item fora do kit são recusados; alterar é recusado; o médico assina e o prontuário lista o pedido como assinado. A fisioterapeuta recebe 403 e a empresa 99 recebe 404, sem documento novo na 98.
- **Teste:** `MedicinaExamesEncaminhamentoContratoTest` — `UC-MEDP-14`.
- **Status: 🧪**

## UC-MEDP-15 · Encaminhar dentro da equipe · `must`
- **Aceite:** Dado a equipe com três profissionais e um profissional de outra empresa · Então o prontuário oferece os três. Encaminhar para o profissional da outra empresa ou sem motivo é recusado e nada é gravado; encaminhar para a fisioterapeuta grava o tipo encaminhamento com papel, conselho e motivo, e o log tem "documento_emitido". A empresa 99 recebe 404.
- **Teste:** `MedicinaExamesEncaminhamentoContratoTest` — `UC-MEDP-15`.
- **Status: 🧪**

## UC-MEDP-16 · Emitir atestado · `must`
- **Aceite:** Dado o médico da equipe · Quando emite atestado de afastamento de 3 dias com CID sem a autorização · Então é recusado; sem dias e com CID inválido também. Com a autorização, grava finalidade, data, 3 dias e M79.7. Atestado de comparecimento grava sem dias e sem CID. A fisioterapeuta recebe 403 e a empresa 99 recebe 404, sem documento novo na 98.
- **Teste:** `MedicinaAtestadoVerificacaoContratoTest` — `UC-MEDP-16`.
- **Status: 🧪**

## UC-MEDP-17 · Verificar o documento pelo QR · `must`
- **Aceite:** Dado um atestado assinado · Quando alguém sem login abre a URL do QR · Então vê o tipo, a data, "CRM 12345/SC", a assinatura válida e o aviso de que o conteúdo clínico não aparece, sem o CID. Código que não existe devolve 404 com encontrado falso; código fora do formato devolve 404. O prontuário entrega a mesma URL do QR.
- **Teste:** `MedicinaAtestadoVerificacaoContratoTest` — `UC-MEDP-17`.
- **Status: 🧪**

## UC-MEDP-18 · Receita pela Memed desligada · `must`
- **Aceite:** Dado a flag desligada, mesmo com adaptador · Então iniciar e concluir a receita devolvem 404 e o prontuário mostra a Memed indisponível. Dado a flag ligada sem adaptador · Então iniciar devolve 404. Nenhum medicamento é gravado.
- **Teste:** `MedicinaReceitaMemedContratoTest` — `UC-MEDP-18`.
- **Status: 🧪**

## UC-MEDP-19 · Trazer a receita concluída · `must`
- **Aceite:** Dado a flag ligada e um adaptador · Quando o médico da equipe inicia a receita · Então recebe o token e o script do parceiro. Quando conclui a receita rx-1 duas vezes · Então há um medicamento em uso com origem memed, id rx-1, nome e posologia do parceiro e nenhum campo de dose; item sem nome é ignorado; o adaptador recebe sempre a empresa 98; o log registra as duas conclusões. A fisioterapeuta recebe 403 e a empresa 99 recebe 404, sem medicamento novo na 98.
- **Teste:** `MedicinaReceitaMemedContratoTest` — `UC-MEDP-19`.
- **Status: 🧪**

## UC-MEDP-20 · Depois das 21h, atestado e questionário usam a data de hoje `[must]`
- **Persona:** o médico que atende à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando emito um atestado ou aplico um questionário · Então a data sugerida é 20/12, e o atestado é enviado com ela.
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-MEDP-20` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)


## Trilha do tempo
- 2026-12-01 · [CC] trio criado com a US-MED-001/003/005 (lote 2 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-08 · [CC] UC-MEDP-09, UC-MEDP-10 da US-MED-014. Refs: ADR 0461.
- 2026-12-08 · [CC] UC-MEDP-11, UC-MEDP-12, UC-MEDP-13 da US-MED-004. Refs: ADR 0461.
- 2026-12-08 · [CC] UC-MEDP-14, UC-MEDP-15 da US-MED-006. Refs: ADR 0461.
- 2026-12-08 · [CC] UC-MEDP-16, UC-MEDP-17 da US-MED-007. Refs: ADR 0461.
- 2026-12-08 · [CC] UC-MEDP-18, UC-MEDP-19 da US-MED-002. Refs: ADR 0461.
