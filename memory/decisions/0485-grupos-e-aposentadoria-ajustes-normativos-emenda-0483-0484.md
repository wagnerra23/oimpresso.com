---
slug: 0485-grupos-e-aposentadoria-ajustes-normativos-emenda-0483-0484
number: 485
title: "Ajustes normativos: aula de fisioterapia em grupo de até 6 com câmera para a fisioterapeuta, sigilo e urgência no grupo da psicóloga, aposentadoria como estimativa (emenda 0483 e 0484)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
accepted_via: "Wagner 2026-12-03, textual: 'Pode fazer', em resposta à proposta de aplicar os três ajustes que a pesquisa das normas pediu (aula com até 6 e câmera ligada só para a fisioterapeuta; termo de sigilo e caminho de urgência no grupo da psicóloga; data da deficiência e aviso de estimativa na aposentadoria)."
module: fisio
quarter: 2026-Q4
tags: [fisio, associacoes, teleconsulta, grupo, coffito, cfp, lc142, direitos, app-associado]
supersedes: []
supersedes_partially:
  - 0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446
  - 0484-app-associado-entender-a-dor-e-aviso-de-confianca
superseded_by: []
related:
  - 0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446
  - 0484-app-associado-entender-a-dor-e-aviso-de-confianca
  - 0446-fisio-teleconsulta-livekit-e-evolucao-ditada
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0461-direitos-modulo
pii: true
review_triggers:
  - "o COFFITO publicar parâmetro próprio para atendimento remoto em grupo (hoje só existe o presencial da 444/2014)"
  - "o texto oficial da Res. COFFITO 619/2025 ou da Res. CFP 9/2024, conferido no site do conselho, divergir do lido em fonte secundária"
  - "lei nova substituir a LC 142/2013 (EC 103/2019, art. 22)"
---

# ADR 0485 — Ajustes normativos nos grupos e na aposentadoria (emenda 0483 e 0484)

## Contexto

Em 2026-12-03, depois das ADRs 0483 (aula de fisioterapia em grupo) e 0484 ("Entender a dor" e aviso de
confiança), uma pesquisa das normas achou três pontos. As resoluções dos conselhos foram lidas em fonte
secundária (normasbrasil), porque os sites do COFFITO e do CFP não responderam; o Planalto foi lido direto.

1. **Fisioterapia.** A Res. COFFITO 619/2025 (DOU 09/07/2025, revogou a 516/2020) permite atendimento remoto
   síncrono, com consentimento e prontuário atualizado a cada atendimento, e pede que seja eficaz e seguro.
   Ela não trata de grupo. O parâmetro de grupo que existe é o da Res. COFFITO 444/2014: 6 pacientes por hora
   em atendimento ambulatorial em grupo, pensado para o presencial. A 0483 dizia até 10 e câmera desligada.
2. **Psicologia.** A Res. CFP 9/2024 revogou a 11/2018. Grupo on-line fica a critério da psicóloga, com
   contrato que diga a tecnologia e como o sigilo é garantido, e com caminho para urgência (risco à vida,
   violência). A Res. CFP 01/2009 pede, no grupo não eventual, documentação individual de cada participante,
   guardada por 5 anos.
3. **Aposentadoria (LC 142/2013).** A EC 103/2019, art. 22, mantém a LC 142 até lei nova. Os requisitos
   (20/24/28 e 25/29/33 anos; 55/60 de idade com 15 anos com deficiência) e os fatores do Decreto 3.048,
   art. 70-E, usados no `SimuladorLc142`, conferem com o Planalto. O CNIS não informa o grau nem desde quando
   a pessoa tem a deficiência.

## Decisão

### D1 · Aula de fisioterapia em grupo (emenda 0483 D1.2 e D2.1)

1. **Até 6 associados por aula** e 1 fisioterapeuta (no lugar de 10), pelo parâmetro da Res. COFFITO 444/2014.
2. **A câmera do associado fica ligada durante a aula e é vista só pela fisioterapeuta**, para ela ver o
   exercício (619/2025: eficaz e seguro). Os outros associados continuam sem se ver (0483 D2.2 segue).
   O microfone continua começando desligado.
3. **Avaliação individual antes da primeira aula** (presencial ou teleconsulta), registrada no prontuário.
   Sem ela, o associado não entra na lista da aula.
4. Segue da 0483: prontuário próprio por participante presente em cada aula, sem gravação, consentimento de
   teleatendimento antes da primeira aula.

### D2 · Grupo "Entender a dor" (emenda 0484 D1)

1. **Termo de sigilo do grupo**, aceito por cada participante antes do primeiro encontro: não gravar, não
   fotografar a tela, não contar fora o que outro participante disse.
2. **Caminho de urgência**: se a psicóloga perceber risco, ela fala com a pessoa em particular, depois do
   encontro, e indica o atendimento presencial ou a rede (CVV 188, SAMU 192, CAPS). Fica no registro dela.
3. **Registro individual de cada participante**, guardado por 5 anos, visto só pela psicóloga (a associação
   continua vendo só números somados, 0484 D1.4).
4. O contrato da psicóloga com o associado diz a plataforma usada e como o sigilo é garantido (CFP 9/2024).
5. A psicóloga precisa de CRP ativo. O cadastro e-Psi não aparece na 9/2024; a psicóloga confirma com o seu CRP.

### D3 · Minha aposentadoria

1. A tela **pergunta desde quando o associado tem a deficiência** (mês e ano). O tempo antes dessa data entra
   como "sem deficiência", convertido pelos fatores do art. 70-E.
2. O resultado é mostrado como **estimativa**, com o aviso de que o grau e as datas são definidos pela
   avaliação do INSS.
3. A via por idade conta **só o tempo com deficiência** (15 anos), sem conversão.
4. A conversão entre graus diferentes (grau preponderante, art. 70-E §1º) fica fora da tela do associado: é
   do advogado (módulo Jurídico).

## Consequências

- O protótipo do app do associado muda: aula com até 6 vagas e câmera para a fisioterapeuta; termo de sigilo
  no "Entender a dor"; data da deficiência e selo de estimativa na aposentadoria.
- O comentário "[a conferir]" do `SimuladorLc142` pode sair no PR de implementação: os fatores conferem.

## Pendências

- Conferir o texto da Res. COFFITO 619/2025 e da Res. CFP 9/2024 nos sites oficiais dos conselhos antes de
  abrir a aula e o grupo para associados.
