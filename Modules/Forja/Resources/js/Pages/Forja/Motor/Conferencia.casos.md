---
id: resources-js-pages-forja-motor-conferencia-casos
casos: Forja · motor de decisão · /forja/motor/conferencia
irmaos: Conferencia.charter.md (lei) · Conferencia.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-12"
---

# Casos de uso: /forja/motor/conferencia

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa** e quem cuida do financeiro. Todos nascem 🧪: os testes rodam só no CI.

## UC-MOTOR-100 · Título vencido há mais de um ano aparece na conferência
Dado um título a receber aberto que venceu há 400 dias e outro que venceu há 30, quando a conferência roda, só o de 400 dias aparece, com o motivo "Vencido há mais de um ano" e a frase com os dias de atraso. Título quitado ou de contas a pagar nunca entra.
Status: 🧪 (`Tests/Feature/Motor/ConferenciaTest.php`)

## UC-MOTOR-101 · Título repetido aparece nos dois lados
Dado dois títulos abertos do mesmo cliente, com o mesmo valor e vencimentos a 2 dias, os dois aparecem com "Pode estar repetido", cada um citando o número do outro. Mesmo valor a 10 dias, ou valor diferente, não acende.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-102 · Pagamentos que cobrem o valor e pagamento maior que o título
Dado um título de R$ 300 com baixas que somam R$ 300 e ainda aberto, ele aparece em "Pagamentos já cobrem o valor". Dado um título de R$ 100 com uma baixa de R$ 150, ele aparece em "Pagamento maior que o título". Baixa estornada não conta, nem na soma nem como a maior.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-103 · Cliente sem celular não pode ser cobrado por mensagem
Dado um título de cliente com celular vazio, um título sem cliente cadastrado e um de cliente com celular válido, os dois primeiros aparecem em "Cliente sem celular" e o terceiro não.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-104 · Valor zero e vencimento fora do normal
Dado um título de valor zero, um que vence daqui a 3 anos, um que vence antes da emissão e um de venda que vence antes da data da venda, cada um aparece no motivo certo com a data na frase.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-105 · Totais por motivo e total geral
Dado títulos suspeitos em vários motivos, cada motivo traz a quantidade e a soma do aberto, e o total geral conta cada título uma vez só, mesmo com dois motivos.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-106 · "Está certo" tira só aquele motivo daquele título
Dado um título com dois motivos, quando o dono marca um deles como certo com uma nota, aquele motivo some, o outro continua, a nota e quem conferiu ficam gravados, e a conta de conferidos sobe. Motivo que não acende no título é recusado.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-107 · Outra empresa nunca vê nem mexe na conferência
Dado títulos suspeitos na empresa 2 (inclusive com o mesmo id de cliente da empresa 1), a conferência da empresa 1 só mostra os próprios. Marcar pela empresa 1 um título da empresa 2 é recusado, e uma marcação da empresa 2 não esconde nada na empresa 1.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-108 · O motor não cobra título suspeito
Dado um cliente com um título vencido normal e um título vencido duplicado, a cobrança do motor só leva o título normal, com total refeito; cliente com todos os títulos suspeitos não recebe cartão. O lembrete antes do vencimento também pula o título suspeito. Depois que o dono marca como certo, o título volta para a cobrança.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-109 · Tela e rotas só para o dono
As rotas `forja.motor.conferencia` e `forja.motor.conferencia.marcar` existem no grupo do motor e apontam para o `ConferenciaController`, que checa o dono da empresa da sessão. Sem nada suspeito, a conferência devolve lista vazia (estado vazio da tela).
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-130 · Recusa "valor errado" põe o título na conferência
Dado que o dono recusou uma cobrança com o motivo "valor errado", os títulos daquela cobrança aparecem na conferência com o motivo "O dono disse que o valor está errado" e a data da recusa, e o motor não os cobra. Vale por 180 dias, só na empresa do dono; recusa com outro motivo não marca nada. Marcar como certo tira o título da conferência.
Status: 🧪 (`ConferenciaTest.php`)
