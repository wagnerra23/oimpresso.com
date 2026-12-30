---
date: "2026-12-30"
hour: "08:10 BRT"
duration: "4h"
topic: "WhatsApp da empresa 1 nove dias fora por build vencida do daemon (Client outdated), segunda vez no ano"
authors: [W, C]
outcomes:
  - "Daemon atualizado no CT 100 (v1.0.9 para v1.1.3); os dois canais voltaram sem QR"
  - "186 mensagens do canal Suporte perdidas na reconexão; 178 recuperadas pareando de novo; 8 ficaram só no aparelho"
  - "Auditoria do módulo: 9 achados, o principal é alerta gravado que não chega a ninguém"
  - "Lição LC-37 aberta; runbook ganhou o procedimento de atualização com prazo; digest novo fixado no repositório"
prs: []
us: []
related_adrs: ["0204-whatsmeow-driver-substituto-baileys", "0062-separacao-runtime-hostinger-ct100"]
---

# Session log 2026-12-30 — WhatsApp nove dias fora por build vencida do daemon

## TL;DR

Os canais `Suporte` e `Jana` da empresa 1 pararam em 21/12 às 19:27 porque o WhatsApp passou a recusar a build do daemon (`Client outdated`). O sistema detectou em 8 minutos e gravou o alerta, mas o alerta não é entregue a ninguém: foram 9 dias até o [W] perguntar. É a segunda queda pela mesma causa (a primeira em 25/09), e a primeira não deixou registro que uma busca achasse. Na recuperação eu cometi um erro que custou mensagens; está descrito abaixo sem atenuante.

## Cronologia

| Quando | Evento |
|---|---|
| 21/12 19:27 | Log do daemon: `Client outdated`. Os dois canais caem. |
| 21/12 19:35 e 19:45 | `whatsapp_channel_down` gravado em `mcp_alertas_eventos` (canais 11 e 12). `notificado_em` fica vazio. |
| 21/12 a 30/12 | Snapshot de saúde grava `disconnected` a cada 5 min. Nenhum aviso sai. |
| 26/12 | Servidor reinicia, DNS falha na subida, daemon desiste de reconectar após 3 tentativas. |
| 30/12 08:10 | [W] pergunta se o WhatsApp parou. |
| 30/12 08:14 a 08:18 | Três cliques em Conectar: `500 failed to Connect`, sem motivo na tela. |
| 30/12 08:29 | Backup das sessões, imagem nova, 5 migrações no banco do daemon. Canais reconectam sem QR. |
| 30/12 08:30 a 08:32 | WhatsApp despeja o acumulado: 389 mensagens. O site está em deploy e responde 403. |
| 30/12 08:35 | **Erro meu:** leio o 403 como bloqueio de IP e paro o container. |
| 30/12 08:38 | Site volta. Subo o daemon; canais reconectam. A fila de retentativa se perdeu na parada. |
| 30/12 08:46 a 08:54 | 14 pedidos de histórico sob demanda ao WhatsApp. Nenhum respondido. |
| 30/12 08:59 | Canal Suporte é deslogado (`401: logged out from another device`). |
| 30/12 09:07 | [W] pareia o Suporte de novo por QR, com 14 dias de histórico. |
| 30/12 09:11 | 78 blocos de histórico processados, 0 erro. Faltantes: 186 para 8. |

## O que eu errei

1. **Parei o daemon por uma causa que não medi.** O 403 vinha do deploy do site (403, 503, 404, 200 em cerca de 10 minutos), não de bloqueio de IP. A retentativa do daemon é de 5 tentativas com base de 30 s e vive em memória; a quinta cairia com o site já de volta. Sem a parada, a maior parte das 186 mensagens teria entrado sozinha. Bastava um `curl` numa rota vizinha e olhar o horário do deploy. Registrado na LC-08.
2. **Os pedidos de histórico podem ter derrubado o Suporte.** O logout veio 5 minutos depois do último dos 14 pedidos. Não tenho como provar nem descartar; ninguém confirmou ter desvinculado o aparelho. Não repetir esse tipo de pedido em lote.
3. **Fechei a auditoria com pergunta** quando registrar o incidente era o ato. Registrado na LC-28.
4. **Meu primeiro palpite foi a biblioteca errada** (Baileys, aposentada em maio). Isso é consequência direta de o incidente de 25/09 não ter registro recuperável.

## Auditoria do módulo: o que mais pode falhar igual

| # | Gravidade | Achado | Prova |
|---|---|---|---|
| 1 | crítico | Alerta de canal caído é gravado e não é entregue | Eventos 20355 e 20356 com `notificado_em` vazio; os 1.889 alertas desde 20/12 estão assim; nenhum código preenche o campo. Dispara uma vez por queda, sem repetir. |
| 2 | crítico | Repositório fixava a build recusada; servidor rodava `:latest` de um arquivo fora do git | Corrigido neste PR (digest novo). Falta o servidor passar a usar o digest. |
| 3 | crítico | Retentativa de webhook só em memória | Sem fila persistente configurada no daemon; reinício perde o pendente. |
| 4 | alto | Ninguém reconecta sozinho | A sonda só marca; o comando de reconciliação é do driver antigo e não está agendado. |
| 5 | alto | `Client outdated` não aparece em lugar nenhum | Evento não assinado; healthcheck do container testa só a porta; botão devolve 500 sem motivo. |
| 6 | alto | Sem canal reserva para a empresa 1 | Fallback configurado com a empresa 1 na lista de dispensa. |
| 7 | alto | Histórico local do daemon desligado | `history=0` nos dois usuários; o comando de importação não tem de onde ler. |
| 8 | médio | Segredo do webhook aparece no log do daemon | Em timeout, o daemon grava a URL inteira. Trocar o segredo. |
| 9 | médio | Backup só no mesmo servidor, restauração nunca testada | 18 arquivos em `/srv/backup/whatsmeow`, todos no CT 100. |

Não medido: por que este deploy respondeu 403 (os anteriores respondiam 503 e curtos); o limite de 600 entregas por minuto diante da rajada de reconexão, que passou de 900; se a tela de atendimento mostrou a faixa de canal fora do ar durante os 9 dias.

## Entregas

- **Runbook** `memory/requisitos/Whatsapp/runbooks/whatsmeow-daemon-deploy-ct100.md`: seção «Atualizar a build» com prazo, tabela das builds recusadas e as três regras da recuperação; duas linhas novas no diagnóstico.
- **Compose** `Modules/Whatsapp/daemon-go/docker-compose.yml`: digest da build de 28/12 e data-limite de revisão.
- **Lições** `memory/LICOES_CODE.md`: LC-37 nova; uma ocorrência na LC-08 e uma na LC-28.

## Pendências

- Entregar o alerta de canal caído no sino da equipe e repetir enquanto durar (achado 1). É a defesa que falta para a LC-37 sair de "sem gate".
- Servidor: feito em 30/12 10:59. O compose do CT 100 usa o digest do repositório (cópia do anterior em `docker-compose.yml.bak-20261230`); os dois canais reconectaram na recriação.
- Achados 3 a 9 viraram US-WA-336, 337 e 338 no SPEC.
- Teste `UC-CXU-52` falhou por acaso neste PR (relógio virando o segundo); conserto em PR próprio.
- [W]: trocar o segredo do webhook; decidir sobre as 8 mensagens que ficaram só no aparelho do Suporte; teste real de envio e recebimento no Suporte depois do pareamento.

## Aprendizados / pegadinhas

- Build do WuzAPI vence em cerca de 3 meses. Próxima revisão até 2027-02-28.
- Rajada de 403 ou 503 no webhook logo depois de reconectar: olhar o site antes do daemon.
- Não parar o daemon como contenção: a fila dele é em memória.
- Para recuperar mensagem perdida, o que funciona é parear de novo pedindo histórico; importação local e pedido sob demanda não funcionaram.
