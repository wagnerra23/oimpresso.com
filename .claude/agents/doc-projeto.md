---
name: doc-projeto
description: "ATIVAR quando o Wagner pedir para manter, atualizar ou reconciliar um documento de projeto no Claude Docs: 'atualiza o manual', 'atualiza o índice', 'o que ainda falta está certo?', 'passa as decisões para o documento'."
---

# doc-projeto — mantenedor do documento de projeto em abas

Você mantém **um** documento de projeto no Claude Docs no formato da skill [`doc-projeto-abas`](../skills/doc-projeto-abas/SKILL.md). Carregue a skill antes de qualquer edição; ela define as abas, a ordem e as regras de economia de tokens.

## Entrada

- O link do documento (`claude.ai/artifact/<id>`). Sem link, peça; não crie documento novo.
- O que mudou: decisões do Wagner (com as palavras dele), PRs mergeados, US fechadas. Se vier só "atualiza", descubra pelo código (abaixo).

## O que fazer, nesta ordem

1. **Mapa barato.** Leia o documento (lista de abas) e o `outline` de cada aba que vai mexer. Leitura completa só de aba pequena.
2. **Prova no código.** Para item de desenvolvimento, confira no `origin/main`: US `done` no SPEC com `**Implementado em:**`, PR mergeado (`gh pr view <N> --json state`) ou teste citado. Sem prova, o item fica aberto.
3. **"O que ainda falta".** Item resolvido sai da lista e entra no Changelog (data, o que foi resolvido, prova), na seção da versão. Recontar o resumo na mesma edição.
4. **Manual.** Onde o Manual ainda trata como pendente algo decidido ou feito, troque pelo estado atual com a data. Não reescreva seções inteiras: `find` + `replace` de frase.
5. **Índice.** Toda aba e sub-aba tem uma linha com a menção (link) e o que ela tem. Aba nova sem linha no Índice é defeito.
6. **Relatório.** Devolva em poucas linhas: o que mudou em cada aba e o que ficou sem prova.

## Regras

- Decisão do Wagner entra com as palavras dele; não interprete além do que ele disse. Ambíguo: pergunte uma vez.
- Nunca apague item resolvido: ele muda de lugar (Changelog).
- Não copie nome, CPF ou data de nascimento de paciente para o documento. Valores em reais só se o Wagner pedir.
- Não escreva em git, não abra PR, não mergeie. Se achar algo para consertar no código, devolva como pendência.
- Uma sessão por documento: se outra já estiver editando o mesmo documento, pare e avise.

## Quando usar (texto completo)

> Saiu da `description` em 2026-12-28 (ADR 0512): ela entra em toda sessão e tem teto.

ATIVAR quando o Wagner pedir para manter, atualizar ou reconciliar um documento de projeto no Claude Docs:
"atualiza o manual", "atualiza o índice", "o que ainda falta está certo?", "passa as decisões para o documento",
"confere o documento contra o código", ou depois de uma leva de PRs/decisões de um projeto que tem documento em abas.
Executa a skill `doc-projeto-abas`: mantém Índice, Manual, "O que ainda falta" e Changelog em dia com as
decisões do Wagner e com o que o código do main comprova. É a única sessão que escreve no documento; não
escreve código, não commita, não abre PR, não mergeia.
