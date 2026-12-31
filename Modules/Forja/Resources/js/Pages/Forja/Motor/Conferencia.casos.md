---
id: resources-js-pages-forja-motor-conferencia-casos
casos: Forja · motor de decisão · /forja/motor/conferencia
irmaos: Conferencia.charter.md (lei) · Conferencia.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-30"
---

# Casos de uso: /forja/motor/conferencia

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa** e **quem cuida do financeiro** (não dono, UC-MOTOR-390..394). Todos nascem 🧪: os testes rodam só no CI.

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

## UC-MOTOR-109 · Tela e rotas no grupo do motor, com a empresa da sessão
As rotas `forja.motor.conferencia` e `forja.motor.conferencia.marcar` existem no grupo do motor e apontam para o `ConferenciaController`, que lê a empresa da sessão e checa o dono dela (marcar é só do dono; a tela também abre para o financeiro, UC-MOTOR-390). Sem nada suspeito, a conferência devolve lista vazia (estado vazio da tela).
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-130 · Recusa "valor errado" põe o título na conferência
Dado que o dono recusou uma cobrança com o motivo "valor errado", os títulos daquela cobrança aparecem na conferência com o motivo "O dono disse que o valor está errado" e a data da recusa, e o motor não os cobra. Vale por 180 dias, só na empresa do dono; recusa com outro motivo não marca nada. Marcar como certo tira o título da conferência.
Status: 🧪 (`ConferenciaTest.php`)

## UC-MOTOR-390 · Quem cuida do financeiro abre a conferência e vê o que pode fazer
Dado um usuário que não é o dono, com a permissão que abre os títulos a receber (`financeiro.contas_receber.view` ou `financeiro.dashboard.view`), quando ele abre a conferência, a tela abre com os títulos e o aviso "O que você pode fazer aqui", sem o botão "Está certo" (que segue só do dono, e devolve 403 se chamado por ele). Sem permissão de editar cliente, a linha não mostra o campo de celular; sem permissão de editar lançamento, o link diz "Ver no financeiro". Usuário sem nenhuma das permissões do financeiro recebe 403.
Status: 🧪 (`Tests/Feature/Motor/ConferenciaFinanceiroSimulacaoTest.php` · `tests/js/forja-conferencia-celular.test.tsx`)

## UC-MOTOR-391 · Celular do cliente digitado na linha "Cliente sem celular"
Dado um título na conferência por "Cliente sem celular", com cliente cadastrado nesta empresa, quando o financeiro digita o celular com DDD e salva, o número fica gravado no cadastro do cliente (só dígitos, com o nono dígito) e o título sai da lista. Número curto, telefone fixo, título sem cliente cadastrado ou título que não está mais na conferência por esse motivo são recusados com a frase na linha, e nada muda.
Status: 🧪 (`ConferenciaFinanceiroSimulacaoTest.php` · `forja-conferencia-celular.test.tsx`)

## UC-MOTOR-392 · O link da linha cai no título na Visão Unificada
Dado um título suspeito, o link "Arrumar no financeiro" abre a Visão Unificada na aba A receber, com a busca pelo número e o dia do vencimento, e a lista dela traz aquele título e não o vizinho de outro dia. Título sem número também ganha link, pelo dia do vencimento.
Status: 🧪 (`ConferenciaFinanceiroSimulacaoTest.php`)

## UC-MOTOR-393 · Título arrumado sai da lista sozinho e o motor volta a cobrar
Dado na empresa 98 um título de valor zero, um com vencimento digitado três anos à frente, dois títulos repetidos e um de cliente sem celular, o motor não cobra nenhum. Quando o financeiro corrige o vencimento na gaveta da Visão Unificada, cancela um dos repetidos lá e grava o celular na linha, cada título sai da lista na hora. O valor que ele corrige espera o dono (decisão [W] 2026-12-14, UC-MOTOR-410): o título zerado segue na lista até o dono confirmar e sai em seguida. No fim nada fica bloqueado e a cobrança do motor do próximo ciclo leva os quatro clientes, com o valor confirmado.
Status: 🧪 (`ConferenciaFinanceiroSimulacaoTest.php`)

## UC-MOTOR-394 · Outra empresa não vê nem grava celular nos clientes desta
Dado títulos suspeitos nas empresas 98 e 99, inclusive um título da 99 com o mesmo id de cliente de um cliente da 98, o financeiro da 99 só vê os títulos da 99, não grava celular em título da 98 e não grava no cadastro da 98 pelo título dele. Gravar o celular de um cliente da 99 não muda nada na 98.
Status: 🧪 (`ConferenciaFinanceiroSimulacaoTest.php`)

## UC-MOTOR-395 · O financeiro acha a conferência no menu
Dado alguém do financeiro na empresa 98 (sem ser dono nem superadmin) com a permissão que já abre os títulos a receber, o menu traz "Conferir cobranças" no grupo Finanças, levando a `/forja/motor/conferencia`, e a tela abre. O menu e a tela são de quem vê todas as contas da empresa (US-FIN-102). "Decisões do dia" continua fora do menu dele, porque é do dono. Antes, o financeiro só chegava à conferência pela URL (simulação da semana da gráfica, 2026-12-14).
Status: 🧪 (`ForjaSidebarEntradaContratoTest.php`)
