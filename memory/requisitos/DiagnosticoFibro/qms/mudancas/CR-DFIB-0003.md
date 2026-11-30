# CR-DFIB-0003 — conta inteira no componente regulado e dependências visuais congeladas

> Registro de mudança do sistema de qualidade (ADR 0458 D5; modelo em
> [06-envelope-de-mudancas.md §3](../06-envelope-de-mudancas.md)). US-DFIB-009.

## Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-0003 |
| Data | 2026-11-29 |
| Autor | [W] (com Claude) |
| PR | a preencher na abertura do PR |
| Commit | a preencher no merge |
| Tipo | T2 |
| Versão do núcleo | antes `0.1.0` → depois `0.1.0` (o `Core/` não muda) |

## O que muda

No `Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx`, a seção da conta passa a
mostrar a conta inteira: as 19 áreas do WPI com o item de origem, a região de cada uma e o valor
confirmado; as seis parcelas do SSS com o item e o valor; os dois caminhos do limiar com os valores
aplicados; as regiões com dor da dor generalizada; a duração (item 26); a conclusão do núcleo e a
versão. Antes de qualquer conta, a tela mostra os limites do critério medidos na literatura (qms/01
§6, D9). Os valores vêm da entrada que o núcleo recebeu; a tela não recalcula.

Na conclusão do médico, o campo de outros diferenciais ganha rótulo visível ligado ao campo (`id`/`htmlFor`,
acessibilidade); o texto é o mesmo que antes era só o placeholder.

Nasce `Regulado/DEPENDENCIAS-CONGELADAS.txt`: os arquivos do design system que o componente alcança
pelos imports, os tokens e estilos que eles usam e os pacotes npm com versão fixa. O gate
`dfib-dispositivo-gate` passa a tratar esses arquivos como núcleo.

Fora do núcleo (T0, mesmo PR): o controller devolve a entrada junto da conta (`entrada`), a página
troca o tipo da prop, a config ganha `termos_proibidos` e os testes `DfibLinguagemTest`,
`DfibDependenciasCongeladasTest` e `tests/js/dfib-conta-inteira.spec.tsx`.

## Justificativa

O uso pretendido (D2, qms/01 §5) manda a tela mostrar a conta inteira, os limites do critério e a
versão do cálculo, e o D3 manda congelar as dependências visuais do componente. É forma e texto da
exibição: nenhum item, critério, limiar ou saída novos, e o núcleo continua decidindo cada veredito.
Por isso T2, não T3. Os números de desempenho exibidos são os da literatura já listados no qms/01 §6;
não são alegação nova do produto (a consultoria confirma se exibi-los conta como alegação de
desempenho, o que levaria a T3). A versão do núcleo não sobe porque o cálculo não muda.

## Classificação

- Tocou finalidade, população, critério ou quem decide? não — a tela continua dizendo que a decisão é do médico e não calcula nada por conta própria
- Resultado de `DfibCasosReferenciaTest`: idêntico (o `Core/` e o arquivo de casos não mudam; veredito do CI na lane `verticais-pest`)
- Tocou o fluxo de confirmação item a item? não — os controles de confirmação e o envio não mudam; muda a exibição da conta depois de calcular e o rótulo do campo de outros diferenciais (mesmo texto, agora associado ao campo) → usabilidade somativa: não se aplica a esta mudança (a do CR-DFIB-0002 segue pendente)
- Base regulatória do tipo: não reportável (T2), a confirmar com a consultoria

## Verificação

- Run do CI com a suíte verde: a preencher após o CI do PR
- Casos novos acrescentados à suíte: nenhum na suíte de referência; casos de tela UC-DFC-17 e UC-DFC-18 (`tests/js/dfib-conta-inteira.spec.tsx`, com o caso de referência "FPS-41 mandíbulas, tórax e abdome não abrem região")
- Cobertura revista: sim — o caso escolhido tem limiar atendido e dor generalizada não atendida, e exercita as áreas que contam no WPI sem abrir região

## Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? não — ganham implementação os controles de exibição do PERIGO-05 (limites do critério na tela) e do PERIGO-09 (exibição errada: cada número com a origem, dependências visuais congeladas)
- Algum controle afetado? sim — os listados acima passam de previstos a implementados na tela; nas instruções de uso seguem pendentes
- Risco residual: inalterado ([A AVALIAR], critério do plano de risco ainda a definir)
- Limite conhecido desta mudança: a região de cada área na tabela é uma cópia, em TypeScript, de `Core/AreasAcr2016::AREAS`; o veredito da dor generalizada continua vindo do núcleo, mas a coluna pode divergir se o núcleo mudar sem a tela. Mudar `AREAS` é T3 e passa por este gate de qualquer forma.

## SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? não — o componente segue com as mesmas importações do CR-DFIB-0002. A lista congelada registra também o que elas puxam: `clsx` 2.1.1 (via `@/Lib/utils`) e os tokens de `resources/css/tokens/` e `resources/css/cowork-fields.css`; `05-lista-soup.md` atualizado

## Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |
