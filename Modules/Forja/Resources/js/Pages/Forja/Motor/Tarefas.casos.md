---
id: resources-js-pages-forja-motor-tarefas-casos
casos: Forja · motor de decisão · /forja/motor/tarefas
irmaos: Tarefas.charter.md (lei) · Tarefas.tsx (tela)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-22"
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

## UC-MOTOR-260 · Pedido de trabalho longo vira tarefa na fila, com resposta de uma linha
Onda C, US-FORJA-017. O dono escreve na conversa do motor (ou pela Jana) algo que leva tempo: "levanta os clientes que pararam de comprar há 90 dias e prepara a reativação", "compara o que paguei de lona nos últimos 6 meses por fornecedor", "prepara a lista do que cobrar esta semana com o motivo de cada um", "vê quais OS estão atrasadas e por quê". O gerente cria uma tarefa do tipo trabalho longo, põe o job na fila `forja-motor` e responde numa linha o que faz primeiro ("Combinado: primeiro vou levantar os clientes sem comprar há mais de 90 dias..."). O mesmo pedido de novo não abre outro trabalho; as perguntas de sempre (cobrar alguém, recado, o que faço hoje, cobrar todos os vencidos) continuam com a intenção delas.
Status: 🧪 (`Tests/Feature/Motor/MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-261 · O job toca os passos e a tarefa mostra ✓ ✱ ○
Enquanto o job não roda, a tarefa está em "Trabalhando" com ✱ em "Planejar o levantamento". O job planeja (pela regra nos assuntos conhecidos), faz uma leitura por passo, escreve o resultado e termina em "Feito", com todos os passos ✓ e a resposta no resultado. Na página Tarefas o tipo aparece como "Trabalhos longos".
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-262 · Só dados da própria empresa
O trabalhador lê só pelas ferramentas de leitura do motor (clientes parados, vencidos, a vencer, OS atrasadas, compras por fornecedor, cartões do motor, caixa), sempre com o business_id do trabalho; ferramenta sem empresa não roda. O que chega ao modelo de IA é só da empresa do trabalho, e nada de uma empresa aparece no resultado da outra. Não há internet nem nada de fora no catálogo.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-263 · O resultado no cartão da tarefa: frase, tabela e origem de cada número
No detalhe da tarefa vem primeiro uma frase com a resposta, depois a tabela (fornecedor, total pago, quantidade, compras, preço médio, por exemplo) e, em "De onde veio cada número", a leitura que deu cada número, com os parâmetros usados. O custo da IA entra na conta do dia da empresa.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-264 · Número inventado pela IA é barrado
Todo número da frase escrita pela IA tem de aparecer no que as ferramentas leram (mesma conferência do resumo da manhã). Se a IA escreve um número que nenhuma ferramenta trouxe, a frase dela é descartada e fica a frase da regra, montada só com os números lidos; o relatório marca que a frase foi barrada.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-265 · Limite de passos e de tempo
Com mais leituras no plano que `trabalho_longo_max_passos`, o trabalhador faz as primeiras e para no passo "limite": a tarefa fica "Parado" com o motivo ("Bati no limite de 1 leitura por trabalho...") e o resultado parcial do que já leu, sem montar cartão. Trabalho que passa de `trabalho_longo_max_minutos` (10) para do mesmo jeito, também pela rodada do gerente, que serve de socorro para job que morreu.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-266 · Teto de custo de IA por empresa por dia
Antes de cada chamada à IA o trabalhador confere se o gasto do dia da empresa mais a estimativa cabe no teto (`trabalho_longo_teto_dia_usd`, padrão US$ 0,50). Não cabe: a tarefa fica "Parado" com o motivo e o que já conseguiu, sem chamar a IA. O teto é por empresa: a outra segue.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-267 · Ação sugerida vira cartão de proposta e não roda sozinha
Quando o dono pediu a ação no próprio pedido (reativar, cobrar, lembrar, avisar), as linhas da leitura viram cartões de proposta normais do motor (mesmas travas: não cobrar, já falei, cartão vivo), que passam pelo sim do dono, pelos degraus e pela chave de envio. Nada é executado. A tarefa vai para "Precisa de você" com "Aprovar ou recusar os cartões de proposta"; quando o dono decide todos, termina com a conta (aprovados, recusados, parqueados). Sem ação pedida, não há cartão e a tarefa vai direto para "Feito".
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-268 · Só o dono cria trabalho longo
Quem não é dono, o dono de outra empresa e o MCP de leitura (que não cria) são recusados; pela Jana, o dono cria (pela ferramenta do motor). Pedido livre, que só a IA saberia planejar, com a IA desligada: não cria e diz o que sabe fazer sozinho.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)

## UC-MOTOR-269 · Parar, retomar e cancelar um trabalho em andamento
O dono para (o job vê e não mexe mais), retoma (volta para a fila) ou cancela pelo botão "Cancelar este trabalho" no detalhe (`POST /forja/motor/gerente/trabalhos/{id}/cancelar`, com confirmação). Cancelado, o passo atual fica parado com "Você cancelou este trabalho.", sem Parar, Retomar nem Cancelar, e a rodada não repõe na fila; cartões já montados continuam na lista. Quem não é dono recebe 403.
Status: 🧪 (`MotorGerenteTrabalhoLongoTest.php`)
