---
id: modules-forja-pages-desenvolvimento-index-casos
casos: Forja · desenvolvimento da empresa de software · /forja/desenvolvimento/{aba}, /forja/trabalho, /novidades
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-31"
---

# Casos de uso — Desenvolvimento da empresa de software

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (escrito, aguarda run verde no CI) · ⬜ não verificado · ❌ quebrou.

> Os UC derivam do contrato: [`Index.charter.md`](Index.charter.md) e `US-FORJA-030` no [SPEC](../../../../../../../memory/requisitos/Forja/SPEC.md). Persona: o dono da empresa de software, a equipe dele e, nos casos do lado do cliente, quem usa o sistema. `mcp_tasks` é da plataforma, sem empresa; o que é do cliente é filtrado pela empresa da sessão.

# Defeitos consertados

## UC-DEV-01 — Com Versões ligada, código juntado não responde "Ficou pronto" ao cliente: o chamado espera a publicação
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-02 — Quem relata o mesmo texto de um colega recebe a mesma resposta
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-03 — Só o dono decide a tarefa que espera por ele, em qualquer tela
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-04 — O aviso de tarefa é só para gente da equipe, nunca para usuário de empresa cliente
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-05 — Nem usuário comum nem dono de empresa cliente abre tela interna da plataforma
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-06 — Reabrir apaga o término, e terminar de novo grava a data nova
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-07 — Mudar o prazo na linha do tempo grava a pessoa que mudou
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-08 — Um projeto tem um ciclo ativo só
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-09 — A tarefa principal só termina com as subtarefas terminadas
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-10 — Prioridade ou tipo que não existe é recusado e não apaga o que havia
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-11 — Regra nova nasce desligada, e cada uma liga e desliga sozinha
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# A tarefa na tela e as regras da equipe

## UC-DEV-20 — Cria a tarefa pela tela, com tipo, prazo e quem faz; a pessoa escolhida é avisada
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-21 — Com a função desligada ou sem acesso à Equipe, nada responde
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-22 — Muda situação, prioridade e prazo pela tela, e o histórico diz quem mudou, de quê para quê
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-23 — Duas pessoas mudam campos diferentes ao mesmo tempo e nenhuma mudança se perde
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-24 — Comenta pela tela, e a pessoa chamada pelo nome é avisada
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-25 — Com a conferência ligada, só termina com o teste escrito e o olhar de outra pessoa
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-26 — Quem está no limite termina uma antes de começar outra
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-27 — A mudança sensível só termina com o sim de duas pessoas, e o mesmo sim não conta duas vezes
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-28 — Senha, chave ou cartão colado é recusado em tarefa e comentário; texto comum passa
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-29 — Com os papéis separados, quem só vê não muda, quem faz propõe e quem decide prioriza
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-30 — Muda várias de uma vez; a que não pode volta com o motivo e as outras mudam
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-31 — Depender de outra mostra a trava, e um laço entre duas é recusado
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-32 — A tarefa mostra quantos clientes esperam, e a fila põe na frente o que ajuda mais
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-33 — O valor do contrato pesa quando o dono liga o peso, e só ele vê que é o contrato
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-34 — Leva todas as tarefas para planilha, sem deixar texto virar fórmula
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-35 — Traz tarefas de outro sistema por planilha; de novo, não repete
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-36 — Com dez mil tarefas a lista abre, os números continuam certos e a fila responde
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-37 — Acha pedidos parecidos antes de criar outro, sem gastar IA
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-38 — Previsão de entrega sai do que a equipe entregou, com a data boa e a fraca
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-39 — Recusar pede o motivo, e a tarefa de quem saiu da equipe aparece sem dono
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-40 — Ninguém consegue mudar nem apagar o histórico da tarefa
Status: 🧪 (teste em [`DesenvolvimentoTarefasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Versões, novidades e o lado do cliente

## UC-DEV-50 — Publicar a versão termina o que estava em conferência e só aí responde a quem pediu
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-51 — A versão diz o que falta, e não sai com tarefa aberta, conferência pela metade ou em dia fechado
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-52 — A versão que deu problema é marcada como desfeita, com o motivo, e o registro fica
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-53 — A publicação se registra sozinha uma vez por código, só com o que terminou desde a anterior
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-54 — A versão pode sair para uma empresa primeiro; a resposta e a novidade só valem para as outras quando liberar
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-55 — A novidade nasce rascunho tirado das tarefas; só o dono publica, e antes disso o cliente não vê
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-56 — O cliente só recebe a novidade da parte que usa e com a chave ligada para a empresa dele
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-57 — A equipe sabe quantas empresas leram, e quem leu não conta duas vezes
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-58 — Manutenção marcada e problema no sistema ficam no alto da tela até acabar
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-59 — O cliente vê só o plano que o dono escolheu mostrar, sem nada interno, e apoia em vez de abrir outro
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-60 — Quem pediu vê o prazo prometido, é avisado quando muda, e diz se ficou bom
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-61 — A equipe sabe em que versão está cada cliente
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Horas e ciclos

## UC-DEV-70 — Lança horas da tarefa e vê o mês por cliente, separando o que se cobra
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-71 — Cada um corrige e apaga só o próprio lançamento
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-72 — Outra pessoa aprova as horas; devolvida e corrigida, volta para aprovar
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-73 — Mês fechado não aceita mudança nenhuma, e reabrir fica escrito com quem e por quê
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-74 — O pacote de horas do contrato mostra o saldo e avisa ao chegar a 80%
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-75 — Custo da hora e valor do contrato: só o dono vê e muda
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-76 — Leva as horas do cliente para planilha, em horas e com vírgula
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-77 — Compara o previsto com o feito
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-80 — Abre o ciclo com meta, escolhe o que entra e vê se cabe, com folga e fim de semana descontados
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-81 — Um ciclo ativo por equipe: o segundo espera, e começa quando o primeiro fecha levando o que sobrou
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-82 — Vê quanto falta no ciclo dia a dia, sem inventar os dias que não chegaram
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-83 — A meta do ciclo mostra o progresso das tarefas ligadas a ela
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-84 — Parte do ciclo fica para manutenção, e a tela diz quanto foi usado
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-85 — Cada equipe tem as próprias pessoas e o próprio ciclo
Status: 🧪 (teste em [`DesenvolvimentoHorasCiclosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Defeitos no ar

## UC-DEV-90 — O mesmo erro em várias empresas é um só, com quantas vezes e quantas empresas pegou
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-91 — O erro vira tarefa num clique, com prazo pela gravidade; o segundo clique leva à mesma
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-92 — O erro que volta depois do conserto reabre a tarefa e avisa quem fez e o dono, uma vez só
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-93 — O erro que aparece entre o conserto e a versão no ar ainda é o antigo
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-94 — O prazo estourado avisa uma vez, e mudar a gravidade refaz o prazo
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-95 — Guarda o que aconteceu, o que evita de novo e a versão que trouxe o defeito
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-96 — Hora útil pula noite, fim de semana e feriado do RH
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Contrato, medidas e semana

## UC-DEV-100 — O relatório do cliente mostra pedidos, entregas, horas e prazo cumprido, só dele
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-101 — Tempo até entregar conta do pedido do cliente, e as medidas de versão saem do registro
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-102 — A tarefa parada aparece, e a que alguém mexeu hoje não
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-103 — O resumo da semana diz o que saiu, o que atrasou e o que espera o dono, e avisa na segunda uma vez
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-104 — Depois da entrega, compara o resultado esperado com o que aconteceu
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Regras prontas, ajustes e IA

## UC-DEV-110 — A regra pronta avisa e passa adiante quando a tarefa muda, sem disparar em cadeia
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-111 — Só o dono liga as funções; a tela mostra só o que está ligado, e o cliente nunca entra
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-112 — Cada aba responde com os dados dela
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-113 — A IA sugere título, parte e prioridade a partir do relato, sem dado pessoal, e nada é gravado
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-114 — Quando o limite de IA do mês acaba, a IA não é chamada e a tela diz por quê
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-115 — Com tudo desligado, o comando da equipe não escreve nada
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-116 — A versão instalada de cada cliente vem do que os computadores informaram, a mais nova
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# Dados pessoais, moldura e equipes

## UC-DEV-120 — Quem relatou pede e some do chamado: o nome, o contato e o documento, também do texto
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-121 — A moldura só leva novidade, plano e aviso com a chave da empresa ligada
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-122 — A lista da Equipe só recebe o que muda tarefa com a função ligada
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-123 — Cada equipe vê a própria fila, os próprios números e o que espera da outra
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-124 — A ajuda no chamado é só para a equipe e com a chave ligada
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-125 — Acha a tarefa pelo número, por parte do título e por quem faz
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-126 — A nota de quem pediu aparece na tarefa entregue
Status: 🧪 (teste em [`DesenvolvimentoDefeitosMedidasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# As telas

## UC-DEV-130 — Cada aba abre com os dados dela, e quem só vê não recebe botão de mudar
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-131 — Cada aba pede a ação certa, e a recusa do servidor deixa o que foi escrito na janela
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-132 — Com tudo desligado a lista da Equipe é a de sempre; ligada, cria, abre, confere e ordena por resultado
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-133 — O cliente lê a novidade, apoia o plano, dá a nota e vê o aviso no alto
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

## UC-DEV-134 — No chamado, a tarefa parecida aparece antes de aceitar, e a IA só preenche
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa, com a função ligada e com ela desligada quando a tela muda.

# As regras por qualquer porta

## UC-DEV-140 — Quem só vê não muda nada pelo quadro, linha do tempo, mesa ou Claude, e a regra pronta segue valendo
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-141 — O código juntado não termina tarefa sensível sem as aprovações nem a principal com subtarefa aberta
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-142 — Uma pessoa sozinha não desmarca a mudança sensível, e reescrever a tarefa zera os sins
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-143 — A chave de programa segue o login da pessoa quando a regra está ligada
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-144 — Reconhece senha e chave nos formatos comuns, e deixa passar o texto comum
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-145 — Duas pessoas na mesma tarefa: a segunda é avisada, e nada do que foi escrito ou ligado se perde
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-146 — Quem fez não confere, nem sem nome na tarefa nem tirando o próprio nome
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-147 — O erro que volta reabre e avisa mesmo com a pessoa no limite
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-148 — A noite fecha o ciclo vencido levando toda a sobra para o próximo, e o próximo começa
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-149 — A planilha não traz a mesma tarefa duas vezes, nem a que saiu daqui, e respeita a pronta
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-150 — Passar tarefa em andamento para quem está no limite é recusado
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-151 — Endereço com lixo abre no mês de hoje, sem erro
Status: 🧪 (teste em [`DesenvolvimentoRegrasTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php).)
**Pronto quando:** o teste que cita este caso passa, com a regra ligada e com ela desligada quando muda o que hoje é aceito.

## UC-DEV-152 — A tarefa aberta conta os mesmos clientes da fila: quem pediu e quem apoiou
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-153 — O prazo novo avisa também quem relatou igual, e só nas empresas que veem o prazo
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-154 — O erro da rotina, sem empresa, não conta como uma empresa atingida
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-155 — Depois de uma regra mexer, a mudança seguinte de situação ainda dispara as outras
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-156 — Equipe sem projeto tem fila vazia, e o ritmo do ciclo é só o da equipe dele
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-157 — Quem está em qual versão: todas as empresas no online, contando as etapas, e o computador com a data dele
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-158 — A mudança escrita para esperar a versão chega primeiro às empresas escolhidas, depois a todas, e volta se der problema
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-159 — Antes de aceitar, acha o parecido também na Entrada, e a IA acha o escrito com outras palavras
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-160 — Quem pediu para sair some também da nota, do apoio e do que a equipe escreveu na tarefa
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-161 — O custo do mês fechado não muda quando a ficha da pessoa muda; reabrir volta a contar
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-162 — Com só o dono decidindo, a tarefa que outra pessoa cria nasce esperando
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-163 — A tarefa que a tela oferece para a versão é a que entra nela
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-164 — A conversa e o histórico mostram a hora daqui, também quando o banco está em outro fuso
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-165 — O aviso de prazo novo some depois de lido; a pergunta sem resposta continua
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-166 — No plano, pronto é o que chegou a esta empresa: versão desfeita ou só de outras ainda está em andamento
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-167 — O rascunho da versão vai para todos quando há tarefa sem módulo, e só para quem usa quando todas têm
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-168 — O ciclo fechado conta como terminou e guarda o que a equipe escreveu
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-169 — A planilha sai com as palavras da tela, e as mesmas palavras são entendidas na volta
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-170 — As telas da equipe e as do cliente abrem e cabem no celular e no computador
Status: 🧪 (teste em [`desenvolvimento-telas.spec.ts`](../../../../../../../e2e/desenvolvimento-telas.spec.ts), com a grade de fotos.)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-171 — Com Versões desligada, o código juntado termina o chamado e responde quem relatou
Status: 🧪 (teste em [`DesenvolvimentoDefeitosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-172 — A senha no motivo de cancelar é recusada nas duas telas, e o texto antigo não trava outra mudança
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-173 — A planilha baixada antes de renomear a tarefa não cria outra na volta
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-174 — A tela chama a pessoa pelo nome; o login fica só por dentro
Status: 🧪 (teste em [`DesenvolvimentoLadosTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php) e [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-175 — No celular, a aba aberta fica à vista e nada cobre o título da gaveta
Status: 🧪 (teste em [`forja-desenvolvimento.test.tsx`](../../../../../../../tests/js/forja-desenvolvimento.test.tsx) e nas fotos do UC-DEV-170.)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-176 — Na segunda, o que já está no ar e tem linha para o cliente vira um rascunho só
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-177 — O dono publica a novidade da semana com o texto dele, ou dispensa
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-178 — Quem pediu acha a novidade a partir do chamado
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-179 — A versão pega a correção pelo PR que está no ar, não pela data do sim
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-180 — O envio que está no ar entra nas novidades da semana pela linha do commit, com ou sem tarefa, uma vez só
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-181 — O PR que não diz o que o cliente vai ler ganha um aviso no GitHub, e nada é barrado
Status: 🧪 (teste em [`linha-do-cliente.test.mjs`](../../../../../../../scripts/governance/linha-do-cliente.test.mjs) e em [`linha-do-cliente-no-pr.test.ts`](../../../../../../../tests/js/linha-do-cliente-no-pr.test.ts).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-182 — O rascunho da semana cabe no que a tela publica, e nada se perde
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.

## UC-DEV-183 — Envio desfeito com o rascunho aberto sai dele antes de o dono publicar
Status: 🧪 (teste em [`DesenvolvimentoVersoesTest.php`](../../../../../../../Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php).)
**Pronto quando:** o teste que cita este caso passa.
