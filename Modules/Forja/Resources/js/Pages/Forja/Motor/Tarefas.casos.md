---
id: resources-js-pages-forja-motor-tarefas-casos
casos: Forja · motor de decisão · /forja/motor/tarefas
irmaos: Tarefas.charter.md (lei) · Tarefas.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-13"
---

# Casos de uso: /forja/motor/tarefas

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (Pest escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Persona: **dono da empresa**. Todos nascem 🧪: os testes rodam só no CI.

## UC-MOTOR-211 · As tarefas em seções, com o que precisa do dono no topo
Dado uma tarefa em cada estado na empresa 1 (cobrança esperando os cartões, reposição andando, reposição parada pelo dono, cobrança que terminou sem ninguém para cobrar) e uma feita há 30 dias, a página traz as quatro seções na ordem "Precisa de você", "Trabalhando", "Parado" e "Feito", com o total de cada uma e o contador de quantas precisam do dono. Em "Feito" só entram as dos últimos 7 dias. Cada linha traz o título, a pergunta ao dono ou o próximo passo (o motivo, se parada; o resultado, se feita), o selo, quando mudou e o tipo da tarefa (cobrança de vencidos, reposição de estoque), que agrupa as linhas quando a seção tem mais de um tipo.
Status: 🧪 (`Tests/Feature/Motor/MotorGerenteTarefasTest.php`)

## UC-MOTOR-212 · O detalhe mostra os passos com marca e o que espera o dono
Tocar numa tarefa abre o detalhe com o resumo em uma ou duas frases (de onde veio e em que pé está) e os passos com ✓ feito (com o resultado e a data), ✱ em andamento e ○ por fazer. Quando a tarefa espera o dono, "Espera você" traz a pergunta e só os cartões que ainda faltam decidir, que levam ao cartão em /forja/motor; passo que espera cartões não tem "Já fiz". Na reposição, o passo do dono ("Conferir o rascunho em Compras...") tem "Já fiz". Parada pelo dono ou feita, nada espera o dono; a parada mostra "Retomar".
Status: 🧪 (`MotorGerenteTarefasTest.php`)

## UC-MOTOR-213 · "O que mudou" sai do que a tarefa já guarda
Sem tabela nova, o histórico mostra, do mais novo ao mais velho: quando passou a esperar o dono (ou parou, ou terminou, com o resultado), cada passo feito com o resultado e a data, e quando a tarefa nasceu (do pedido na conversa, do cartão aprovado ou do aviso). O passo que o dono marca como feito mais tarde aparece no topo, com a hora em que ele marcou.
Status: 🧪 (`MotorGerenteTarefasTest.php`)

## UC-MOTOR-214 · Só o dono, só a empresa da sessão; link direto para uma tarefa
Quem não é dono recebe 403. O dono da empresa 2 vê só as tarefas da 2, mesmo pedindo `?tarefa=` com o id de uma tarefa da 1. Na empresa certa, `?tarefa=ID` abre a página já no detalhe (é o link das 3 tarefas que aparecem em /forja/motor). A rota `forja.motor.gerente.tarefas` fica no grupo do motor, com login, e aponta para o controller do gerente.
Status: 🧪 (`MotorGerenteTarefasTest.php`)
