---
name: doc-projeto-abas
description: "ATIVAR quando o Wagner pedir um documento de projeto no Claude Docs (plano, manual, análise, levantamento, 'o que falta', pedidos a órgãos) ou pedir para juntar, organizar, indexar ou dividir em lotes um documento que já existe."
tier: B
owner: wagner
trust_level: L1
parent_adr: 0095
---

# Documento de projeto em abas

Padrão decidido pelo Wagner em 2026-12-08, depois de juntar 4 documentos soltos no documento
"Fibromialgia — plano por profissional…" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn),
que é o exemplo vivo deste padrão. Carregue a skill `anthropic-skills:docs` antes de qualquer
chamada de docs.

## A estrutura

Um documento por projeto. Nunca abrir documento novo para um assunto que já tem documento:
o assunto vira aba (ou sub-aba) do documento do projeto.

| Ordem | Aba | O que tem |
|---|---|---|
| `a0` | **Índice** | Tabela "aba → o que tem", com menção (link) para cada aba; "Comece por aqui"; como as abas se ligam |
| `a1` | **Visão geral** | O resumo que responde ao pedido original |
| `a2` | **Manual** | O que é, regras que não mudam, módulos com critérios de aceite em checklist, decisões pendentes |
| `a3` | **O que ainda falta** | Lista única do que está aberto, separada por quem age (ver abaixo) |
| `a3` › `a0` | **Changelog** (sub-aba) | O que saiu da lista por estar resolvido, por versão, a mais recente primeiro |
| `b0`… | Uma aba por assunto | Sub-abas para o que é da mesma família (ex.: Módulos › cada profissão), com `order` numerado (`b01`, `b02`…) |

Nomes de aba em português com acento ("Nutrição", não "Nutricao").

### A aba "Módulos" (quando o projeto vira código no oimpresso)

- Entram só os módulos do oimpresso que são **deste** projeto. Os demais módulos do sistema ficam fora: o manual do sistema inteiro mora no git (`memory/GUIA-DO-SISTEMA.md`, rota `/documentacao`).
- No topo, uma tabela de mapa: **Parte do produto · Módulo do oimpresso (`Modules/<X>`) · Para quem · Estado · Aba**. Na coluna Estado vai o link do `memory/requisitos/<X>/BRIEFING.md` no GitHub, nunca número digitado à mão. Abaixo, uma linha com os módulos do núcleo que o projeto usa sem ser dono (ex.: cobrança, WhatsApp, CRM).
- Uma sub-aba por módulo, só com a visão de produto: o que faz para quem usa, regras de negócio e critérios de aceite em linguagem simples. Lista de US, rotas e tabelas ficam no SPEC; a sub-aba aponta com uma linha "Estado técnico:" e o link do BRIEFING.
- Decisão que muda código vai primeiro para o git (ADR ou SPEC). O documento só aponta para ela: ele fica fora do git e o time não o enxerga pelo MCP (ADR 0061).

### A aba "O que ainda falta"

- Um resumo no topo: tabela "quem age × quantos itens × onde começar" e uma frase sobre o que trava mais coisas.
- Seções por quem age: **Decisões do Wagner** · **Parceiros externos** · **Desenvolvimento** · **Site, marca e conteúdo**.
- Cada item é checkbox e termina com a menção da aba de origem; quando existir, cita a US ou o PR.
- A lista só tem o que está aberto. Item resolvido (decisão tomada, feito com prova, "não procede") sai da lista e entra no **Changelog**: uma linha com a data, o que foi resolvido e a prova (PR, US, teste). Na mesma edição, recontar o resumo. Assim quem lê "O que ainda falta" para escolher o próximo passo não paga a leitura do que já acabou.
- O Changelog agrupa por versão (app ou plataforma), a mais recente primeiro. O que foi resolvido antes de existir versão fica em "Sem versão — resolvidos até DD/MM/AAAA". O resolvido nunca é apagado: muda de lugar.
- Item de desenvolvimento só sai da lista com prova: US `done` no SPEC com âncora `**Implementado em:**` ou teste verde. O texto das abas envelhece; o código não. Antes de montar a lista, conte o status das US no `origin/main` (`git show origin/main:memory/requisitos/<Mod>/SPEC.md`).
- Recontar o resumo depois de mexer nas seções (a contagem já saiu errada uma vez).

## Regras para economizar tokens

1. **Nada de documento separado.** Copiar um documento para dentro de outro exige ler e redigitar tudo (a aba de marca custou cerca de 40 mil tokens). Não existe "mover" entre documentos.
2. **Se a cópia for inevitável:** `export` do documento em markdown (o resultado grande vai para arquivo), cortar por seção com Python e inserir seção a seção. Diagramas: `read` do widget (engine `widget`) e `create` de um widget novo com o mesmo código no documento de destino; depois o embed.
3. **Ler só o necessário:** `outline` para o mapa, `view` com `parentId` para um bloco, `sinceRev` para o que mudou. Leitura completa só de aba pequena.
4. **Varredura grande vai para um ajudante** (Agent read-only) que devolve só a conclusão, por exemplo "pendências de cada aba".
5. **Editar por `find` + `replace` "as text"** para trocar frases; `replace` de bloco inteiro só com `ifHash` + `ifRev` da última leitura.
6. **Apagar documento antigo** pede confirmação do Wagner na interface. A sessão não consegue: passar os links e pedir que ele apague pelo menu do documento (ou `/artifacts` + **d**), depois conferir com `Artifact list`.

## Lotes em sessões novas

Quando o documento vira trabalho de código:

- Um lote por módulo ou grupo de módulos que não compartilham arquivos. Cada lote é uma sessão nova (`start_session`, contexto `fresh`, worktree próprio) com resumo curto: o que fazer, onde, o que é "pronto" e a lista do que **não** pode tocar.
- O resumo manda começar com `git fetch origin && git rebase origin/main` (o worktree pode nascer de um `main` local atrasado).
- **Uma só sessão edita o documento** (o "lote 0", de reconciliação). As outras trabalham no código, abrem PRs sem mergear e devolvem a lista de PRs e de bloqueios.
- Trabalho só de documento roda com `effort: medium`.
- Decisões do Wagner chegam no chat ou no próprio documento: tirar o item da aba "O que ainda falta", registrar no Changelog e repassar à sessão do lote 0 (`SendMessage`), para ela espelhar nas outras abas sem desfazer as marcações.

## O que esta skill não faz

- Não substitui SPEC, charter, ADR nem BRIEFING: o documento aponta para eles, não os copia.
- Não leva PII de paciente para o documento (nome, CPF, nascimento) nem valores em R$ para o git.

## Quando usar (texto completo)

> Saiu da `description` em 2026-12-28 (ADR 0512): ela entra em toda sessão e tem teto.

ATIVAR quando o Wagner pedir um documento de projeto no Claude Docs (plano, manual, análise, levantamento, "o que falta", pedidos a órgãos) ou pedir para juntar, organizar, indexar ou dividir em lotes um documento que já existe. Define o padrão "um documento por projeto, em abas" — Índice, Visão geral, Manual, O que ainda falta e uma aba por assunto — e as regras que economizam tokens (nada de documento separado, leitura parcial, uma só sessão edita o documento, lotes em sessões novas). Não vale para documentação que mora no git (SPEC, charter, ADR, BRIEFING).
