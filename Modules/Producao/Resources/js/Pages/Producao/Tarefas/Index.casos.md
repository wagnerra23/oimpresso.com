---
id: modules-producao-pages-producao-tarefas-index-casos
casos: Produção · Tarefas · /producao/tarefas
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem coordena e de quem opera + critério de aceite verificável (Dado/Quando/Então)
por_que: tarefa de OS esquecida atrasa a entrega; mudar um campo e perder outro, ou mostrar a OS de outra empresa, é dano sem volta (Tier 0).
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Produção · Tarefas (`/producao/tarefas`)

> **Âncora:** UC-PCV-57, UC-PCV-60 e UC-PCV-61 do protótipo da Produção (PR #13841), aprovados por [W] em 2026-12-31. Os UCs
> não derivam do `.tsx`. Testes: `Modules/Producao/Tests/Feature/ProducaoTarefasContratoTest.php` e `tests/js/producao-tarefas.test.tsx`.

## UC-PCTAR-01 · Ver as tarefas por prazo ou por OS · `must`

**Então** a lista separa Atrasadas, Para hoje, Próximas e Sem prazo, com a urgente antes no mesmo dia · por OS, mostra "N de M
concluídas" contando a OS inteira, o prazo da OS e "Sem OS" no fim · a tarefa em aberto que vence depois do prazo da OS diz
"Vence depois do prazo da OS, dd/mm" · a busca acha por tarefa, OS e cliente, sem acento · concluídas dos últimos 14 dias ficam
recolhidas · lista cortada diz que foi cortada · tarefa antiga sem situação, prazo ou OS abre.

Status: 🧪 — o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCTAR-02 · Criar uma tarefa, solta ou de uma OS · `must`

**Dado** quem pode criar **Quando** preenche o que fazer e o prazo **Então** a tarefa nasce com a OS e a pessoa escolhidas, e a
pessoa é avisada · clique duplo ou reenvio cria uma só · sem responsável, fica para quem assumir · quem não pode criar → 403.

Status: 🧪

## UC-PCTAR-03 · Concluir e desfazer · `must`

**Quando** marca a tarefa **Então** ela é concluída e aparece "Desfazer" · desfazer volta à situação de antes, sem pedir motivo e
sem mudar mais nada · se a tarefa já não está concluída, desfazer é recusado.

Status: 🧪

## UC-PCTAR-04 · Dizer por que parou e comentar · `must`

**Quando** escolhe "Parada" **Então** o motivo é obrigatório e vira um comentário, junto com a mudança · repetir o pedido não
repete o comentário · comentário reenviado entra uma vez · quem está na tarefa é avisado.

Status: 🧪

## UC-PCTAR-05 · Prazo, prioridade e quem faz gravam sozinhos · `must`

**Quando** quem pode editar muda um deles **Então** só aquele campo muda na tarefa · digitar a data grava só o dia final · trocar
quem faz avisa quem entrou e mantém os outros · quem só executa → 403.

Status: 🧪

## UC-PCTAR-06 · Cada um vê o que é dele, e assume o que é de ninguém · `must`

**Dado** quem opera **Então** vê as tarefas em que está, as que criou e as sem responsável, que só pode assumir · dois assumindo a
mesma: a primeira pessoa fica e a outra lê "Outra pessoa já assumiu esta tarefa." · quem tem `producao.etapa.mover` vê também as
das OS que pode ver · a tarefa pessoal de um colega, sem OS, não aparece para ninguém além dele e do administrador.

Status: 🧪

## UC-PCTAR-07 · Nada de outra empresa, nem de OS que a pessoa não vê · `must`

**Então** tarefa, OS e pessoa de outra empresa → recusa na rota e nada é gravado · OS que a pessoa não pode ver, por permissão ou
por loja, não mostra número nem cliente, nem pode ser escolhida.

Status: 🧪

## UC-PCTAR-08 · Empresa sem o módulo de tarefas · `must`

**Dado** o pacote sem o Essentials **Então** a aba explica e nenhuma rota grava · sem `producao.access` ou sem o pacote da
Produção, a página não abre.

Status: 🧪

## Trilha do tempo
- 2026-12-31 · [W+C] A tela nasce (US-PCP-037).
