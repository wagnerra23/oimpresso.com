---
slug: 0487-app-associado-remedios-receita-pela-foto-e-anvisa-exercicios
number: 487
title: "App do associado: Meus remédios só como lista, receita lida pela foto também pelo associado, 5ª permissão da equipe e exercícios dentro da notificação à Anvisa (emenda 0450 e 0484)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-04"
accepted_via: "Wagner 2026-12-04, textual, respondendo item a item às 15 decisões do protótipo 'App do associado': '1 Meus remédios só a lista. 2 Lembrete de remédio não precisa agora [depois: 'lembrete de remédio para quem decidir'] 3 Ler a receita pela foto para cliente tbm ... 6 pode colocar Remédios Diarios? só o nome deve ficar menor ... 8 o numero 8 eu vou querer registrar na anvisa, deixe isso registrado ... 12 acho que não, ainda não 13 ok modo premium nisso 14 mostre o que falta para ser completo e como pode ser util'."
module: fisio
quarter: 2026-Q4
tags: [fisio, associacoes, app-associado, remedios, receita, ocr, anvisa, samd, exercicios, equipe-de-cuidado]
supersedes: []
supersedes_partially:
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
superseded_by: []
related:
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0447-fisio-camera-conta-repeticoes-no-aparelho
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0483-aula-ao-vivo-em-grupo-paga-pela-associacao-emenda-0446
  - 0484-app-associado-entender-a-dor-e-aviso-de-confianca
  - 0486-grupos-e-aposentadoria-ajustes-normativos-emenda-0483-0484
pii: false
review_triggers:
  - "a consultoria regulatória disser que a leitura da receita pela foto para o próprio paciente entra no SaMD (hoje lida como fora, porque só transcreve)"
  - "a notificação do componente Fisio Clínico à Anvisa sair (libera câmera que corrige a forma e treino montado com ajuda da IA)"
---

# ADR 0487 — App do associado: remédios, receita pela foto e exercícios na Anvisa

## Contexto

Em 2026-12-04 Wagner respondeu, item a item, às 15 decisões listadas no protótipo "App do associado"
(artefato de revisão das 17 telas). Oito foram confirmadas como estavam (4, 5, 7, 9, 10, 11, 13 e 15). As
outras mudam ou completam o que estava escrito.

## Decisão

1. **Meus remédios é só a lista.** A lista é da própria pessoa, para levar ao médico. O app não opina sobre
   dose, não interpreta e não avisa sobre interação.
2. **Lembrete de remédio só para quem ligar.** Na primeira resposta Wagner disse "não precisa agora"; em
   seguida decidiu: "lembrete de remédio para quem decidir". Fica na Minha conta, **desligado por padrão**. Quem
   liga escolhe os horários e recebe pelo WhatsApp "Hora do remédio que você marcou", sem o nome do remédio nem a
   dose (a tela bloqueada do celular mostra a mensagem). "PARAR" desliga. O app não cobra nem conta quem não
   tomou.
3. **A receita é lida pela foto também no app do associado.** A IA só transcreve o que está escrito (nome,
   dose e como tomar). Cada item aparece para a pessoa conferir antes de entrar na lista, marcado "lido da
   foto, confira". A foto fica guardada junto. Não há interpretação, sugestão nem alerta. A ADR 0450 já lia a
   transcrição como fora do SaMD, por não interpretar. Antes de ligar para o associado, isso é confirmado com
   a consultoria regulatória (gatilho de revisão).
4. **Equipe de cuidado: 5ª permissão aprovada**, com o rótulo curto **"Diário e remédios"**. Fica desligada
   por padrão, como as outras só a pessoa liga.
5. **Exercícios entram na notificação à Anvisa.** Wagner vai buscar o registro do app de exercícios como
   dispositivo médico. A câmera que corrige a forma e o treino montado ou ajustado com ajuda da IA passam a
   fazer parte do componente "Fisio Clínico" da ADR 0450. **Até a notificação valer, nada muda no app**:
   quem monta o treino é o fisioterapeuta e a câmera só conta repetições.
6. **Os ajustes de normas da ADR 0486 valem no modo Premium**, onde a aula e o grupo já estão.
7. **"Avisar alguém de confiança" e "Entender a dor" (ADR 0484): ainda não entram no app real.** Wagner disse
   "acho que não, ainda não" e confirmou: "Not in the app yet". O desenho da ADR 0484 segue aprovado e no
   protótipo; só não entra no app real ainda, sem data.

## Consequências

- O protótipo mostra o botão "Ler a receita" em Documentos, a conferência item a item e o lembrete de remédio
  desligado na Minha conta.
- A ADR 0450 ganha mais uma parte no componente a notificar (treino com IA e correção da forma).
- O item 14 (Minha aposentadoria) pediu "o que falta para ser completo e como pode ser útil": a resposta fica
  no painel do protótipo, sem decisão nova aqui.
