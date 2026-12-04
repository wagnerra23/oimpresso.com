---
slug: 0484-app-associado-entender-a-dor-e-aviso-de-confianca
number: 484
title: "App do associado: programa \"Entender a dor\" em grupo com psicóloga e \"Avisar alguém de confiança\" no dia de crise"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
accepted_via: "Wagner 2026-12-03, textual: 'Faça acho bacana aceito', em resposta às decisões abertas do protótipo do app do associado (barra com 'Carteira', 'Avisar alguém de confiança', programa 'Entender a dor', aba Plano em todas as telas da associação)."
module: fisio
quarter: 2026-Q4
tags: [associacoes, app-associado, uniafibro, vivafibro, grupo, psicologia, livekit, lgpd, premium, crise]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446
  - 0446-fisio-teleconsulta-livekit-e-evolucao-ditada
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0093-multi-tenant-isolation-tier-0
pii: true
review_triggers:
  - "as regras do CFP para atendimento psicológico on-line em grupo exigirem algo que o D1 não cobre"
  - "[W] quiser gravar o encontro, abrir o programa a quem não é associado ou cobrar do associado"
  - "o aviso de confiança precisar mandar mensagem sozinho (sem o associado tocar em enviar)"
---

# ADR 0484 — App do associado: "Entender a dor" e "Avisar alguém de confiança"

## Contexto

O protótipo do app do associado (PR #11914) trouxe duas ideias novas, sem decisão até aqui:

- **"Entender a dor"**: programa de 8 encontros em grupo com psicóloga, para lidar com a dor no dia a dia.
  Aparece na tela "Aulas e grupos" e no plano **Associação Premium** (pago pela associação, decisão de
  [W] em 2026-12-03; ADR 0457 D8 continua: grátis para o paciente).
- **"Avisar alguém de confiança"**: no dia de crise, depois do toque, um atalho que abre o WhatsApp com uma
  mensagem pronta para uma pessoa que o associado escolheu.

Em 2026-12-03 [W] aprovou as duas ("Faça acho bacana aceito"). Esta ADR registra o que cada uma pode e não
pode fazer. A aula de exercício em grupo é da ADR 0483 e não muda.

## Decisão

### D1 · Programa "Entender a dor" (grupo com psicóloga)

1. **Formato:** até 8 encontros, ao vivo, em grupo de até 10 associados e 1 psicóloga. Usa a mesma sala da
   ADR 0483 D1 (LiveKit, sem gravação, sem fornecedor novo).
2. **Privacidade entre participantes, mais forte que na aula de exercício:** câmera e microfone começam
   desligados; o associado entra só com o primeiro nome ou um apelido; sem chat de texto; sem lista de
   presença visível. Diferente da aula de exercício, **os participantes podem se ver e se ouvir se ligarem a
   câmera e o microfone**, porque a conversa entre eles é parte do grupo. Cada um decide.
3. **Conteúdo é psicoeducação sobre dor crônica**, conduzida pela psicóloga. O app não faz triagem, não
   aplica escala psicológica e não dá conselho; nenhuma IA participa do encontro.
4. **Registro:** o registro do atendimento é da psicóloga (ela é a controladora), no sistema dela. O app
   guarda só a inscrição e a presença. **A associação vê apenas números somados** (inscritos, presentes),
   como na ADR 0457 e na 0483 D3.3.
5. **Quem paga:** a associação, pelo plano **Associação Premium**. Sem Premium, o cartão do programa
   **não aparece** no app do associado (nunca "assine", nunca cadeado). Mensalidade em aberto não tira a
   vaga (mesma regra da 0483 D4.3).
6. **Consentimento próprio** antes do primeiro encontro: formato em grupo, câmera e microfone opcionais,
   outros associados podem ver quem liga a câmera, nada é gravado.

### D2 · "Avisar alguém de confiança" (dia de crise)

1. O associado escolhe **uma pessoa de confiança** (nome e WhatsApp) na Minha conta. Pode trocar ou tirar
   quando quiser. É dado de terceiro: guardado só para isso, apagado quando o associado tira a pessoa.
2. No dia de crise, o atalho **abre o WhatsApp do próprio associado com a mensagem pronta** (link
   `wa.me`). **Quem envia é o associado**, tocando em enviar. O app nunca manda mensagem sozinho.
3. A mensagem padrão não leva dado de saúde além do que o associado quiser: "Hoje estou num dia difícil
   de dor. Pode me ligar quando der?". O associado pode editar o texto.
4. A associação **não fica sabendo** que o aviso foi usado. O app não guarda se a mensagem foi enviada.
5. A tela diz que **não é serviço de emergência** e mostra SAMU 192 e CVV 188 em letra normal, sem alarme.

### D3 · Itens do protótipo aprovados junto

- Barra do app: letra de 15 px e "Carteira" no lugar de "Carteirinha".
- Aba **Plano** em todas as telas da associação.

## Consequências

- O plano Associação Premium passa a ter três itens para o associado: aula em grupo (0483), "Entender a dor"
  (esta ADR) e coleta de exames em grupo.
- O PR de implementação do programa precisa: token do LiveKit com permissão de "todos se veem" para o papel
  de participante só nesse tipo de sala, inscrição com limite de vagas, e o termo de consentimento do D1.6.
- O PR do aviso de confiança precisa de um campo de contato na Minha conta, com apagar.

## Pendências

- **CFP:** conferir as regras do Conselho Federal de Psicologia para atendimento on-line em grupo e para o
  registro documental, antes do PR de implementação do D1.
