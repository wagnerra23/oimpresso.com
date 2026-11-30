# CR-DFIB-NNNN — título curto da mudança

> Modelo de registro de mudança (ADR 0458 D5). Copie este arquivo como `CR-DFIB-NNNN.md` com o próximo
> número livre e preencha. A partir de `## Identificação` o texto é o de
> [06-envelope-de-mudancas.md §3](../06-envelope-de-mudancas.md) com `###` trocado por `##`; o
> `DfibQmsEsqueletoTest` reprova se os dois divergirem. O gate `dfib-dispositivo-gate` não conta este
> arquivo como registro (o número não tem quatro dígitos).

## Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-NNNN |
| Data | AAAA-MM-DD |
| Autor | [sigla] |
| PR | #NNNN |
| Commit | sha |
| Tipo | T1 / T2 / T3 / T4 |
| Versão do núcleo | antes `x.y.z` → depois `x.y.z` |

## O que muda

Descrição curta e arquivos do núcleo tocados.

## Justificativa

Por que a mudança é necessária (defeito, segurança, desempenho, exibição, mudança clínica).

## Classificação

- Tocou finalidade, população, critério ou quem decide? sim / não
- Resultado de `DfibCasosReferenciaTest`: idêntico / diferente (listar casos e explicar)
- Tocou o fluxo de confirmação item a item? sim / não → usabilidade somativa: feita / não se aplica
- Base regulatória do tipo: [A DEFINIR COM A CONSULTORIA] para T3/T4

## Verificação

- Run do CI com a suíte verde: link
- Casos novos acrescentados à suíte: lista ou "nenhum"
- Cobertura revista: sim / não

## Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? sim / não — qual e por quê
- Algum controle afetado? sim / não
- Risco residual: inalterado / reavaliado

## SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? sim / não — atualizar `05-lista-soup.md`

## Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |

Para T3: número e data da petição. Para T4: número da nova notificação ou registro.
