---
id: resources-js-pages-forja-motor-celular-casos
casos: Forja · motor de decisão · /forja/motor/celular
irmaos: Celular.charter.md (lei) · Celular.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-13"
---

# Casos de uso: /forja/motor/celular

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa**, no celular, com o aviso do dia na mão. Todos nascem 🧪: os testes rodam só no CI.

## UC-MOTOR-150 · Link válido abre a tela e aprova pelo texto visto
Dado o link do dono da empresa 1, ao abrir ele cai na tela do celular sem fazer login no sistema, vê só as propostas da empresa 1 com a mensagem exata e o celular mascarado, e aprovar com o hash mostrado deixa a tarefa aprovada pelo dono, com o recibo guardando o mesmo `preparado_hash` e a origem "celular".
Status: 🧪 (`Tests/Feature/Motor/MotorCelularTest.php`)

## UC-MOTOR-151 · Link vencido ou adulterado não entra
Link vencido, com a empresa ou o usuário trocados, com o prazo esticado ou sem assinatura dá 403, e depois disso a tela e as ações continuam em 403, sem recibo. Um link válido aberto vale até o fim do prazo: 12 horas depois a tela volta a dar 403.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-152 · Link de uma empresa não decide tarefa de outra
Com o link da empresa 1, aprovar ou recusar uma tarefa da empresa 2 dá 404, o lote devolve a falha no item, e a tarefa segue proposta. Mandar outra empresa no pedido não muda a empresa da tela.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-153 · O link não abre outras telas
Depois de abrir o link, o navegador não está logado: a tela Decisões do dia, a conferência e as ações da tela do computador não abrem (todas pedem login), e ligar o envio por lá não muda nada.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-154 · Quem deixou de ser dono perde o acesso
Se o usuário deixa de ser dono enquanto a tela está aberta, o próximo pedido dá 403, a aprovação não acontece e um link novo também não entra.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-155 · Aviso desligado não sai
Com a chave geral desligada (só para emergência; no config ela vem ligada) ou com "Avisos no meu WhatsApp" desligado na empresa (padrão), o aviso não é mandado nem registrado, e ligar na empresa 2 não liga na 1. O comando roda sem avisar a empresa desligada.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-156 · Aviso na hora do dono, uma vez por dia, só com pendência
Com as duas chaves ligadas e o resumo às 10:00: sem proposta, nada; fora dos dias configurados, antes das 10:00 ou depois da janela de 3 horas, nada. Na segunda às 10h, sai o resumo ao dono com "Você tem 2 cobranças para aprovar hoje, total R$ 3.700,00, e mais 1 decisão." e o link que abre a tela (controle não conta). Rodar de novo no mesmo dia não manda outro. O texto guardado não tem o link.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-157 · Sem canal para usuário, só log
Sem o módulo Whatsapp (que implementa o contrato desde a US-FORJA-014), o padrão só registra no log, sem o link, e a linha do dia fica com o resultado "so_log".
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-158 · Texto editado e "aprovar todas" pelo celular
Aprovar pelo celular com o texto editado grava o texto do dono, o hash do sistema e o hash final, com origem "celular". No lote, o item com o hash visto é aprovado com o mesmo hash no recibo e o item com hash diferente não passa. A aprovação pela tela do computador segue sem origem.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-159 · Recusa pelo celular, rotas e agendamento
Recusar com "outro" sem motivo não recusa; com "já falei com ele" recusa e guarda a origem "celular". A rota de entrada é assinada, nenhuma rota da tela usa o login do sistema, a chave geral vem ligada no config (quem decide é a empresa) e o agendamento existe. O interruptor "Aviso no celular" da tela do computador passa pela checagem de dono.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-220 · Aprovar no celular mostra o que dá para desfazer, só da própria empresa
Com a janela de 5 minutos, aprovar uma cobrança no celular grava `desfazer_ate` e a tela passa a trazer esse cartão em `desfazer` (com a hora em que a janela fecha), fora da lista de decisões. Aprovar em lote vira um grupo só, com o lote. A aprovação da empresa 2, feita no mesmo minuto, não aparece para a empresa 1, e o link da empresa 2 mostra só a dela. Passado o tempo, a janela sai da tela. Na tela, cada aprovação mostra "Aprovada: dá para desfazer até HH:MM" e um botão grande Desfazer (ou "Desfazer o lote") com o tempo que falta, contado no aparelho; quando o tempo acaba, o botão some e a linha diz que a ação segue na próxima rodada.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-221 · Desfazer pelo celular devolve o cartão para decidir na mesma tela
Dentro da janela, Desfazer no celular volta o cartão para proposta, marca o recibo como desfeito, guarda a volta com a origem "celular" e mostra "Desfeito. O cartão voltou para você decidir; nada saiu." O cartão reaparece na lista do celular e some do bloco de desfazer. "Desfazer o lote" devolve todos os cartões do lote, com a frase "Desfeito: 2 cartões voltaram para você decidir. Nada saiu."
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-222 · Desfazer fora da janela, já feita ou de outra empresa é recusado
Sem o link, desfazer dá 403. Com o link da empresa 1, desfazer tarefa da empresa 2 dá 404 e o lote dela responde "Não achei esse lote para desfazer.", sem mexer na aprovação dela. Ação já feita responde "Esta ação já foi feita: não dá mais para desfazer." no cartão certo. Depois do tempo, responde "O tempo para desfazer acabou. A ação segue na próxima rodada." e a aprovação fica. As duas rotas novas da tela do celular não usam o login do sistema e o lote só aceita UUID.
Status: 🧪 (`MotorCelularTest.php`)

## UC-MOTOR-450 · O app das lojas recebe os cartões do dono, só da empresa dele
`GET /api/app/motor/cartoes`, com o token do app, devolve ao dono as propostas da empresa do usuário do token, na ordem da nota, com o mesmo cartão da tela do celular: a mensagem pronta (celular mascarado) e os registros ligados (cliente e títulos). Diz quantas são de hoje (aviso imediato ou no resumo) e o total. Nenhum cartão de outra empresa vem junto. O orçamento pedido pela conversa fica fora (o "sim" dele grava o orçamento e segue no computador).
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-451 · No app, quem não é dono não vê nem decide
Usuário que não é dono recebe 403 `sem_permissao` nas duas rotas do app, e a tarefa continua proposta. O app esconde o bloco da Jana nesse caso.
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-452 · Aprovar pelo app é a mesma decisão do celular
`POST /api/app/motor/{id}/decidir` com o hash do texto que o dono viu aprova pela mesma `DecisaoDoDono`: a tarefa fica aprovada pelo dono e o recibo guarda o texto, o hash e a origem "celular". A resposta traz a frase de sempre ("Aprovada. A mensagem sai…").
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-453 · Hash velho ou decisão inválida não aprovam pelo app
Hash diferente do texto montado agora volta 422 `decisao`; decisão fora de aprovar/parquear/recusar volta 422 `validacao`. Nos dois casos a tarefa segue proposta.
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-454 · Dono de outra empresa não decide pelo app
O dono da empresa 99 tentando decidir uma tarefa da 98 recebe 404 e a lista dele vem vazia; a tarefa da 98 segue proposta.
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-460 · O dono vê no app o histórico do que decidiu
`GET /api/app/motor/historico` traz as aprovadas, parqueadas e recusadas dos últimos 7 dias (`?dias=30` para o mês), as mais recentes primeiro, cada uma com o estado de agora (esperando o cliente, resolvido, parado e por quê, dá para desfazer até…). Proposta não entra; outra empresa não aparece.
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-461 · Desfazer pelo app nos primeiros minutos
`POST /api/app/motor/{id}/desfazer` dentro da janela volta o cartão a proposta e nada sai; fora dela 422 `decisao`. Tarefa de outra empresa é 404 e quem não é dono recebe 403.
Status: 🧪 (`MotorAppApiTest.php`)

## UC-MOTOR-455 · A Jana deixa o resumo da manhã para o dono, sem Firebase
Na hora do resumo, no fuso da empresa, uma vez por dia e só com decisão esperando, grava um aviso em `notifications` (sino da web e tela de notificações do app): "Bom dia! N coisas precisam de você hoje. Primeiro: …", sem valor em reais e com destino na conversa da Jana. Com o app fechado, quem toca o celular é a notificação local que o app agenda na mesma hora (ADR 0428).
Status: 🧪 (`MotorAvisoAppTest.php`)

## UC-MOTOR-456 · Decisão urgente nova vira aviso uma vez só
Cartão urgente que ainda não virou aviso gera "Nova decisão: … Toque para ver.", dentro da faixa 09h–22h. O que já foi no resumo ou num aviso anterior não repete.
Status: 🧪 (`MotorAvisoAppTest.php`)

## UC-MOTOR-457 · Motor desligado ou chave do sistema desligada, nada é gravado
Motor desligado na empresa ou chave `aviso_dono_app` desligada não geram aviso nem linha de controle.
Status: 🧪 (`MotorAvisoAppTest.php`)

## UC-MOTOR-458 · O aviso vai só ao dono da empresa do cartão
Cartão da empresa 99 não gera aviso para o dono da 98; o comando do agendador roda o aviso mesmo com o WhatsApp desligado na empresa.
Status: 🧪 (`MotorAvisoAppTest.php`)

## UC-MOTOR-459 · O sino mostra o aviso da Jana
A notificação vira "Jana: …" no sino da web, com link para a tela do motor; no app, chip IA e destino na conversa. Notificação de outro tipo não é traduzida pelo motor.
Status: 🧪 (`MotorAvisoAppTest.php`)

## UC-MOTOR-462 · Mandar depois: aprovar agora e marcar a hora de sair
No app, ao aprovar uma mensagem que sai, o dono escolhe "Mandar agora", "Amanhã às 9h" ou outro dia e hora (até 7 dias). A hora vira o fim da janela de desfazer: nada sai antes dela, e até lá ele pode desfazer. Sai pelo mesmo canal e com as mesmas travas (horário comercial, chaves de envio, 1 mensagem por cliente na janela). Hora passada, mais de 7 dias, ou parquear/recusar com hora → 422 e nada muda. A hora fica no recibo da aprovação.
Status: 🧪 (`MotorAppApiTest.php`)
