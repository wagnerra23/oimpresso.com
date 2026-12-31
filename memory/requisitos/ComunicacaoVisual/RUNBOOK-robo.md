---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-robo
title: "RUNBOOK — assistente virtual no WhatsApp"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/robo
component: resources/js/Pages/ComunicacaoVisual/Robo.tsx
status: rascunho
updated_at: 2026-12-30
version: 0.1
owner: W
---

# Runbook — assistente virtual no WhatsApp

> Tela `/comunicacao-visual/robo` · US-COMVIS-080 (o que ele diz) e US-WA-333 (quando ele pode falar).
> **Não fala com cliente enquanto os quatro itens abaixo não valerem. Ligar para clientes é decisão [W].**
> A função da empresa (item 2) já vem ligada em quem tem o pacote (US-COMVIS-089): sozinha, só abre a aba e a conversa de teste.

## 1. O que precisa estar ligado

O assistente só fala com um cliente quando os quatro estão valendo:

1. `WHATSAPP_ROBO_ENABLED=true` no servidor (padrão `false`);
2. a função `robo_whatsapp` da empresa;
3. o canal marcado na tela;
4. a trava de envio a cliente (`config/envio_cliente.php`) liberada para o número.

Com a função ligada e os outros desligados, a tela abre e a conversa de teste funciona, sem mandar nada.

## 2. O que ele responde

| O cliente quer | O que acontece |
|---|---|
| Preço de material liberado, com medida | A conta de `PedidoPelaInternet`, a mesma do orçamento. A IA só copia material e medida |
| Preço sem medida ou sem material | Ele pergunta |
| Andamento | Só pedidos do contato com o telefone de quem fala, e só se um cadastro tem esse número |
| Pedido atrasado ou parado | Diz a etapa, não promete data e chama uma pessoa |
| Desconto, reclamação, instalação, arte, dúvida, foto ou áudio | Chama uma pessoa |

Para chamar uma pessoa, a conversa vai para "aguardando atendente" e o assistente se cala nela.

## 3. Quando ele se cala

- alguém da equipe assumiu ou escreveu na conversa nas últimas 12 horas, também pelo celular;
- o atendente desligou o robô para o contato;
- o cliente escreveu PARAR: vale até ele escrever VOLTAR;
- passou de `WHATSAPP_ROBO_RESPOSTAS_POR_DIA` (20) na conversa ou o limite de IA do mês acabou: antes de se calar, chama uma pessoa.

## 4. Onde ver o que ele fez

A tela lista as últimas respostas e o motivo. No banco: `whatsapp_robo_registros` (o que entendeu e o desfecho) e
`messages` com `sender_kind = bot` (o texto). O gasto de IA entra como `comvis.robo` no limite da empresa.

## 5. Desligar

Na hora, para uma empresa: `php artisan comunicacao-visual:funcoes <empresa> --desligar=robo_whatsapp`. Para todas:
`WHATSAPP_ROBO_ENABLED=false`. O menu de opções (US-WA-324) volta a responder nos canais que o tinham.

## 6. Verificação

- Pest: `RoboDoWhatsappContratoTest` e `AssistenteVirtualContratoTest` (tenant 98 × 99, MySQL, IA e provedor simulados).
- vitest: `tests/js/cv-robo.test.tsx`.
