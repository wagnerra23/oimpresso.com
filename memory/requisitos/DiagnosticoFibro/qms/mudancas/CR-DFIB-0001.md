# CR-DFIB-0001 — criação do núcleo regulado com o cálculo migrado do Fisio

> Registro de mudança do sistema de qualidade (ADR 0458 D5; modelo em
> [06-envelope-de-mudancas.md §3](../06-envelope-de-mudancas.md)). US-DFIB-006 e US-DFIB-007.

## Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-0001 |
| Data | 2026-11-28 |
| Autor | [W] (com Claude) |
| PR | a preencher na abertura do PR |
| Commit | a preencher no merge |
| Tipo | T1 |
| Versão do núcleo | antes `0.0.0` (marcador, sem núcleo) → depois `0.1.0` |

## O que muda

Nasce `Modules/DiagnosticoFibro/Core/`: `CalculoAcr2016.php` (WPI, SSS, regiões, duração e critério
ACR 2016), `AreasAcr2016.php` (19 áreas e 5 regiões), `ResultadoAcr2016.php` (saída do contrato),
`EntradaInvalida.php` (exceção de contrato), `VersaoNucleo.php` (versão única) e
`CASOS-REFERENCIA.sha256` (hash do arquivo de casos congelados).

## Justificativa

O cálculo já existia no Fisio (`PontuacaoQuestionario::acr2016()`, UC-FPS-41) e é SaMD pelo Q67 (ADR
0458 D7). Ele passa a morar no núcleo, isolado e versionado (D3), copiado sem reinterpretar a regra. É
refatoração de código existente, por isso T1 e não T3: nenhum item, critério, limiar ou saída novo. A
única diferença deliberada é o nome do campo na exceção (`itens.N` em vez de `respostas.itens.N`), que
não altera resultado. Versão `0.1.0` e não `1.0.0`: o núcleo ainda não foi liberado nem notificado;
`1.0.0` fica para a versão que for à notificação.

## Classificação

- Tocou finalidade, população, critério ou quem decide? não
- Resultado de `DfibCasosReferenciaTest`: idêntico ao cálculo legado do Fisio nos 15 casos válidos e recusa nos 8 inválidos (o teste compara núcleo e Fisio caso a caso); veredito a confirmar no CI do PR, lane `verticais-pest`
- Tocou o fluxo de confirmação item a item? não → usabilidade somativa: não se aplica
- Base regulatória do tipo: não se aplica (T1)

## Verificação

- Run do CI com a suíte verde: a preencher após o CI do PR
- Casos novos acrescentados à suíte: 15 válidos e 8 inválidos (primeira versão; 9 vieram do UC-FPS-41 do Fisio)
- Cobertura revista: sim — fronteiras dos dois caminhos de limiar (WPI 3/4/6/7, SSS 4/5/8/9), dor generalizada sem mandíbula, tórax e abdome, duração de 3 meses e entradas inválidas. O estudo de validação (D9) acrescenta casos depois.

## Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? não — o controle do PERIGO-01 passa a existir (suíte de referência); o código migrado segue legado, com análise de risco pendente justificada em `02-plano-de-desenvolvimento.md` §5
- Algum controle afetado? sim — PERIGO-01 (suíte com saída idêntica) e PERIGO-06 (versão única no núcleo) ganham implementação
- Risco residual: inalterado ([A AVALIAR], critério do plano de risco ainda a definir)

## SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? não — o núcleo usa só PHP, sem pacote

## Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |
