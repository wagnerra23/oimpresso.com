---
id: resources-js-pages-forja-motor-celular-casos
casos: Forja · motor de decisão · /forja/motor/celular
irmaos: Celular.charter.md (lei) · Celular.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-12"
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
