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
| Segunda-feira sem rascunho das novidades | "Novidades" ligada? a tarefa está pronta, com a linha `entrega.novidade` e o PR em `entrega.link` no ar? o chamado dela já concluiu? há outro rascunho da semana aberto? |
| O cliente não vê a novidade | publicada? a chave dele está ligada? a parte do sistema está no menu dele? |

## As novidades da semana

`desenvolvimento:cuidar` monta o rascunho na segunda-feira, a partir das 7h: junta a linha `novidade` da entrega de cada tarefa pronta cujo PR está no ar, em "Novo" e "Corrigido", e avisa o dono. Ele acerta o texto e publica no canal Chamados da Jana, ou escolhe "Não publicar". Um rascunho por vez, e a mesma tarefa não é contada duas vezes (`forja_dev_novidade_tarefas`). O rascunho de uma versão segue valendo e deixa de fora o que a semana já contou.

## O que é daqui e o que é do atendimento

O chamado tem uma porta só, `AbrirChamado`: relato pela tela e conversa do atendimento caem na mesma Caixa. O contrato do atendimento guarda horas de suporte e prazo de resposta, por contato. Horas, aqui, guarda horas de desenvolvimento e prazo de entrega, por empresa. São números diferentes: um não soma no outro.

## Onde as regras são cobradas

Papel, limite, subtarefa, conferência e aprovação são cobrados em `RegrasDaTarefa`, na gravação: valem na gaveta, no quadro, na linha do tempo, na mesa, no Claude e no código juntado. O merge que esbarra numa regra deixa a tarefa em conferência e escreve no histórico o que falta. O que o sistema faz sozinho (regra pronta, defeito que voltou, ciclo que venceu, triagem do chamado) roda em `RegrasDaTarefa::comoSistema` e não cobra o papel de quem mexeu.

Antes de ligar "Acesso por programa segue o login", confira se algum programa usa a chave de alguém sem login.
