---
id: requisitos-forja-runbook-desenvolvimento
title: "RUNBOOK — Desenvolvimento da empresa de software (`/forja/desenvolvimento`)"
module: Forja
tela: Forja/Desenvolvimento/Index
owner: W
status: ativo
last_validated: "2026-12-24"
preconditions:
  - "Usuário autenticado com permission `jana.mcp.usage.all`; Ajustes só com `superadmin`"
  - "Migration `create_desenvolvimento_tables` aplicada"
  - "Ao menos uma chave ligada em Ajustes"
---

# RUNBOOK — Desenvolvimento da empresa de software (`/forja/desenvolvimento`)

> US-FORJA-030 · lei em `Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/Index.charter.md`

## Ligar

1. Equipe › o botão de ajustes ao lado de "Nova tarefa" (só superadmin). O endereço é `/forja/desenvolvimento/ajustes`.
2. Comece por "Criar e mudar tarefa na tela" e "Fila por resultado": não mudam nenhuma regra.
3. As do grupo "Regras" mudam o que hoje é aceito. Ligue uma, avise a equipe, e só então a próxima.
4. As do grupo "O que o cliente vê" aceitam lista de empresas. Comece por uma.

Desligar volta ao que era: nenhum dado é apagado.

## O que roda sozinho

`desenvolvimento:cuidar`, a cada 10 minutos, faz só a parte ligada: registra a versão que subiu, lê a versão
instalada de cada cliente, confere os defeitos que voltaram ou passaram do prazo e, na segunda, avisa o dono
do resumo da semana. Com tudo desligado não escreve nada.

## Soltar uma mudança para uma empresa primeiro

1. Quem escreve a mudança a deixa esperando a versão, com o número da tarefa: `middleware('na_versao:DEV-12')` na rota, ou `app(LiberacaoPorEtapas::class)->chegou('DEV-12', $empresa)` no meio do código.
2. O código sobe e ninguém vê diferença.
3. Em Equipe › Versões, ponha a DEV-12 na versão e publique só para as empresas escolhidas: a mudança aparece para elas. "Liberar para todas" abre para o resto; "Deu problema" fecha de novo, na hora.

Mudança que não foi escrita para esperar aparece para todas quando o código sobe.

## Quando algo parece errado

| O que se vê | Onde olhar |
|---|---|
| A aba "Desenvolvimento" sumiu | todas as chaves da equipe estão desligadas |
| Aba responde 404 | a chave dela está desligada |
| A tarefa não termina | conferência, subtarefas ou segunda aprovação; a recusa diz qual |
| O código juntado parou em "Em conferência" | "Outra pessoa confere antes de terminar" está ligado: é o esperado |
| Nenhuma versão nova apareceu | o servidor não tem `.git` legível; planeje e publique à mão |
| Segunda-feira sem rascunho das novidades | "Novidades" ligada? algum envio no ar traz a linha no commit, ou alguma tarefa pronta traz `entrega.novidade` com o PR em `entrega.link` no ar? o chamado dela já concluiu? há outro rascunho da semana aberto? |
| O cliente não vê a novidade | publicada? a chave dele está ligada? a parte do sistema está no menu dele? |

## As novidades da semana

`desenvolvimento:cuidar` monta o rascunho na segunda-feira, a partir das 7h: junta, em "Novo" e "Corrigido", a linha de cada mudança que já está no ar, e avisa o dono. Ele acerta o texto e publica no canal Chamados da Jana, ou escolhe "Não publicar". Um rascunho por vez, com até 5.000 letras; o que não couber forma o seguinte assim que o dono resolver o primeiro.

A linha vem de um de dois lugares:

| Onde | Como |
|---|---|
| No envio, com ou sem tarefa | na mensagem de um commit, no começo da linha: `Novidade: ...` ou `Corrigido: ...`, uma por mudança, até 160 letras e 20 por envio |
| Na tarefa | `entrega.novidade`, com o PR em `entrega.link`. No commit, `Novidade: na tarefa` |

- **O cliente não percebe:** `Novidade: o cliente não percebe`. Os tipos docs, test, ci, chore, build, refactor e style não precisam dizer.
- **Conserto de segurança:** `Novidade: o cliente não percebe`, sem dizer o motivo. O repositório é público.
- **Entrou sem a linha:** o próximo envio fala por ele: `Novidade no #123: ...` ou `Corrigido no #123: ...`. Se o #123 já saiu pela tarefa, não sai de novo; se saiu pela linha dele, a nova entra como acréscimo.
- **Os dois trouxeram:** vale a do envio, e a tarefa não sai de novo. Quem pediu continua achando "Ver nas Novidades".
- **Chamado ainda aberto:** o envio dele espera quem pediu confirmar.
- **Envio desfeito** por "Revert" ou por `revert: ... desfaz #123` não conta. Ao refazer, repita a linha no envio novo. Se ele já estava no rascunho aberto, a conferência de 10 em 10 minutos tira as linhas dele, em qualquer dia, e avisa o dono; linha que o dono reescreveu fica, e o aviso pede para conferir. A tela aberta com o texto antigo não publica. Novidade já publicada não é mexida: quem tira é o dono.
- **Para quem aparece:** havendo linha de envio, a novidade da semana vai para todas as empresas com a chave ligada, porque o envio não diz o módulo. Por isso a linha diz o lugar: "na venda, ...".

O servidor lê a linha no `git log` do código que roda nele (`CorrecaoNoAr::novidades`), sem chave do GitHub. Por isso ela mora na mensagem do commit, que o merge leva para o main, e não no corpo do PR. Se o repositório passar a usar o corpo do PR na mensagem do merge, a linha tem de ir para lá. No GitHub, o PR sem a linha ganha a etiqueta `falta-linha-do-cliente`, que só avisa. O que já foi contado fica em `forja_dev_novidade_tarefas`: o número da tarefa, ou `#123` para o envio. O rascunho de uma versão segue valendo e deixa de fora o que a semana já contou.

## O que é daqui e o que é do atendimento

O chamado tem uma porta só, `AbrirChamado`: relato pela tela e conversa do atendimento caem na mesma Caixa. O contrato do atendimento guarda horas de suporte e prazo de resposta, por contato. Horas, aqui, guarda horas de desenvolvimento e prazo de entrega, por empresa. São números diferentes: um não soma no outro.

## Onde as regras são cobradas

Papel, limite, subtarefa, conferência e aprovação são cobrados em `RegrasDaTarefa`, na gravação: valem na gaveta, no quadro, na linha do tempo, na mesa, no Claude e no código juntado. O merge que esbarra numa regra deixa a tarefa em conferência e escreve no histórico o que falta. O que o sistema faz sozinho (regra pronta, defeito que voltou, ciclo que venceu, triagem do chamado) roda em `RegrasDaTarefa::comoSistema` e não cobra o papel de quem mexeu.

Antes de ligar "Acesso por programa segue o login", confira se algum programa usa a chave de alguém sem login.
