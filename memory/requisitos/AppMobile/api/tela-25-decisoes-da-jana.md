# App — Decisões da Jana (tela 25 e topo do Início)

> Parte do contrato da API do app ([API-CONTRATO-v1.md](../API-CONTRATO-v1.md): regras gerais §0, Início §6).
> Irmão do [chat com a Jana](tela-25-chat-com-a-jana.md). Pedido [W] 2026-12-15: os cartões de ação do
> chat web (`/ia/unica`) no chat do app, com aprovação pelo celular.

`GET /api/app/motor/cartoes` →
`200 { cartoes:[Cartao], hoje:int, total:int, envio_ligado:bool, hora_resumo:"HH:MM", motivos_recusa:[{ chave, rotulo }] }` (`hora_resumo`: o app agenda nela a notificação local do resumo, ADR 0428).

- `Cartao` é o mesmo da tela do motor (`MotorController::cartao`): `id`, `titulo`, `acao`, `cliente`,
  `cliente_id`, `rs_em_jogo`, `aviso` (`imediato`|`resumo`|`lista`), `mensagem` (`status`, `texto`, `hash`,
  `destinatario{ nome, celular mascarado }`, `valores`, `limite`), `ligadas[{ tipo, id, rotulo, valor }]`
  (`cliente`, `titulo`, `venda`, `os`, `produto`, `caixa`), `tela`, `detalhe`.
- Ordem: pela nota do motor, até 30. `hoje` = quantos têm aviso `imediato` ou `resumo` ("N coisas precisam de você hoje").
- O orçamento pedido pela conversa não vem (o "sim" dele grava o orçamento; segue no computador).

`POST /api/app/motor/{id}/decidir { decisao:"aprovar"|"parquear"|"recusar", preparado_hash?, mensagem?, motivo_tipo?, motivo? }` →
`200 { ok:true, status, mensagem, desfazer_ate }` (a frase de sempre: "Aprovada. A mensagem sai…"; `desfazer_ate` ISO enquanto dá para desfazer, senão null — o app mostra "Desfazer" na conversa).

- Aprovar exige o `hash` da mensagem que o dono viu; com texto editado, manda `mensagem` junto. Hash
  velho → `422 { erro:"decisao", mensagem }` e nada é aprovado. Recusar exige `motivo_tipo` (e `motivo` no "outro").
- É a mesma `DecisaoDoDono` da web e do link do celular: recibo em `jana_acao_aprovacoes` com origem
  `celular`, e o envio ao cliente segue só pelo `AcaoAoCliente`, com as chaves de sempre.
- Acesso: só o dono da empresa (`DonoDaEmpresa`, a regra do link do celular); os outros → `403 sem_permissao`
  e o app esconde o bloco. Tarefa de outra empresa → `404 nao_encontrado`. Limite de 60 decisões por minuto.
`GET /api/app/motor/historico?dias=7|30` → `{ decisoes:[mesmo cartão + status, decidida_em, estado{chave, rotulo, detalhe, proximo, precisa_de_voce}], dias }`
— o que o dono aprovou, parqueou ou recusou (padrão 7 dias, até 50), com o estado de agora; mesma lista "decididas" da tela do motor.

`POST /api/app/motor/{id}/desfazer` → `{ ok:true, mensagem }` · fora da janela `422 { erro:"decisao", mensagem }` · outra empresa 404.

- Casos: UC-MOTOR-450..454, 460..461 em `Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.casos.md`.

## Mandar depois (opções de postagem)

`POST /api/app/motor/{id}/decidir` aceita `enviar_em` (ISO 8601 com fuso) junto de `decisao: "aprovar"`: a mensagem
sai na hora marcada, até 7 dias, e o dono pode desfazer até lá. A hora vira o `desfazer_ate` (o executor não roda
nada na janela) e vai no recibo (`contexto.enviar_em`). O canal continua o WhatsApp da ADR 0497, com as mesmas
travas; e-mail e anexo não entram sem ADR própria. Hora passada, mais de 7 dias, ou parquear/recusar com hora → 422.
A resposta traz `"Aprovada. A mensagem sai amanhã às 09:00, no horário de envio (…). Dá para desfazer até lá."`
