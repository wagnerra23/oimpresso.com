---
slug: 0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446
number: 483
title: "Aula ao vivo em grupo para o associado, pela teleconsulta do Fisio e paga pela mensalidade da associação (emenda 0446 D4)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
accepted_via: "Wagner 2026-12-03, textual: 'Association's fee' (quem paga o fisioterapeuta da aula em grupo) e 'pode fazer eu aprovo' (esta emenda); 'Yes, can join' (mensalidade em aberto não tira a vaga, D4.3)."
module: fisio
quarter: 2026-Q4
tags: [fisio, associacoes, teleconsulta, grupo, livekit, exercicio, lgpd, coffito, vivafibro, uniafibro]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0446-fisio-teleconsulta-livekit-e-evolucao-ditada
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0447-fisio-camera-conta-repeticoes-no-aparelho
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0093-multi-tenant-isolation-tier-0
pii: true
review_triggers:
  - "o texto integral da Res. COFFITO 619/2025 (pendência da ADR 0437 §12) limitar atendimento remoto coletivo"
  - "uma aula passar de 10 associados, ou o LiveKit passar de 150.000 min/mês (gatilho da 0446)"
  - "[W] quiser cobrar aula avulsa do associado, ou abrir a aula para quem não é associado"
  - "[W] quiser gravar a aula"
---

# ADR 0483 — Aula ao vivo em grupo para o associado, paga pela mensalidade da associação (emenda 0446 D4)

## Contexto

O protótipo do app do associado (PR #11914, tela `PortalAssociadaExercicios`) pôs o exercício no centro: o
programa montado pelo fisioterapeuta, a versão leve combinada para dia de dor alta e uma **aula ao vivo em
grupo** ("Pilates no solo, adaptado", até 10 vagas). Exercício é a única recomendação forte para fibromialgia
nas recomendações EULAR revisadas (2016), e fisioterapia cara é uma das principais queixas que [W] trouxe dos
associados. Uma aula com um fisioterapeuta e dez associados custa uma fração da sessão individual.

A ADR 0446 D4 deixa **"teleconsulta em grupo"** fora. Em 2026-12-03 [W] decidiu que o fisioterapeuta da aula é
**pago pela mensalidade da associação** e aprovou esta emenda. A 0446 não é editada (ADR é append-only).

## Decisão

### D1 · A aula em grupo entra (emenda 0446 D4)

1. Sai da lista de fora da 0446 D4 a **teleconsulta em grupo**, só no formato **aula de exercício**
   conduzida por fisioterapeuta, para associados. Sala de espera com triagem e app nativo seguem fora.
2. Usa o mesmo `TeleconsultaProvider` (LiveKit Cloud, região UE) da 0446 D1, sem fornecedor novo.
   Sala por aula, **até 10 associados e 1 profissional**.
3. **Sem gravação**: vale a 0446 D1.5 sem mudança.
4. A **câmera do associado é só para o profissional ver**: nenhuma análise de movimento na aula (0446 D1.7;
   a contagem de repetições é da ADR 0447 e só no programa individual).

### D2 · Privacidade entre os participantes

1. **Câmera e microfone do associado começam desligados**; ele liga se quiser.
2. **Cada associado vê e ouve só o profissional.** O vídeo e o áudio do associado vão só para o profissional
   (permissão de assinatura de trilhas no token do LiveKit, emitido pelo backend). Um associado não vê os
   outros.
3. Os outros associados não aparecem numa lista. O profissional vê o primeiro nome ou o apelido que o
   associado escolher.
4. Sem chat de texto entre os participantes.

### D3 · Prontuário e consentimento

1. **Cada participante ganha um registro próprio** no prontuário (`fisio_records`, modalidade síncrona,
   canal vídeo, marcado como aula em grupo), assinado pelo fisioterapeuta. A Res. COFFITO 619/2025 pede
   registro de cada atendimento remoto. Quem se inscreveu e não entrou não ganha registro.
2. Consentimento: a finalidade `teleatendimento` que já existe, com um aviso próprio da aula em grupo
   (formato, câmera e microfone opcionais, outros associados na mesma aula sem se verem).
3. **A associação não vê o conteúdo.** Ela vê só números somados (inscritos, presentes por aula), como o
   resto da plataforma (ADR 0457).
4. A clínica ou o fisioterapeuta que conduz a aula é o **controlador** do prontuário; o oimpresso é operador.
   A ligação entre o espaço da associação (inscrição) e o da clínica (agenda e prontuário) segue o
   compartilhamento por consentimento da ADR 0474 e o isolamento por `business_id` (ADR 0093). O caminho
   técnico exato sai no PR de implementação.

### D4 · Quem paga

1. **A mensalidade da associação paga o fisioterapeuta.** A associação contrata o profissional ou a clínica
   fora do app. O app **não cobra aula avulsa** do associado; a tela diz "já está incluída na sua
   mensalidade da associação".
2. A aula é **só para associado** da associação que a oferece.
3. **Mensalidade em aberto não tira a vaga.** O associado com mensalidade atrasada continua podendo se
   inscrever e entrar na aula; a cobrança segue pelo caminho normal da associação, fora da aula.
4. Custo de vídeo (preços da 0446, a reconferir): aula de 50 min com 11 pessoas = 550 participante-min.
   O plano grátis (5.000 min/mês) cobre cerca de 9 aulas por mês somando tudo; depois, cerca de
   US$ 0,28 por aula no excedente do plano Ship. O custo é do oimpresso até o preço do módulo dizer o
   contrário (mesma regra da 0446).

### D5 · O que continua fora

- Gravação da aula.
- Chat entre participantes, lista pública de presença, ranking.
- Análise de movimento ou correção de postura na aula (SaMD classe II, ADR 0437 §5).
- Aula cobrada à parte do associado e aula aberta para quem não é associado (gatilhos de revisão).

## Consequências

- O app do associado ganha a aula em grupo, a forma mais barata por pessoa de ter exercício acompanhado.
- O PR de implementação precisa: token do LiveKit com permissão de assinatura por papel (profissional vê
  todos; associado vê só o profissional), inscrição com limite de vagas, e um registro por participante
  presente.
- A associação passa a ter um custo novo (o fisioterapeuta), coberto pela mensalidade.

## Pendências

- **Res. COFFITO 619/2025:** conferir no texto integral (pendência já aberta na 0437 §12) se o atendimento
  remoto coletivo tem alguma regra própria.
