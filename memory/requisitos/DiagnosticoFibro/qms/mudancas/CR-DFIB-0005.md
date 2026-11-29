# CR-DFIB-0005 — limites do critério numa fonte única dentro do componente regulado

> Registro de mudança do sistema de qualidade (ADR 0458 D5; modelo em
> [06-envelope-de-mudancas.md §3](../06-envelope-de-mudancas.md)). US-DFIB-016.

## Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-0005 |
| Data | 2026-11-29 |
| Autor | [W] (com Claude) |
| PR | a preencher na abertura do PR |
| Commit | a preencher no merge |
| Tipo | T1 |
| Versão do núcleo | antes `0.1.0` → depois `0.1.0` (o `Core/` não muda) |

## O que muda

Os quatro textos de limites do critério (qms/01 §6, D9) saem da constante `LIMITES` escrita dentro de
`Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx` e passam para
`Modules/DiagnosticoFibro/Resources/js/Regulado/limites-criterio.json`, no mesmo diretório. O componente
importa o JSON; o texto, a ordem e a exibição são os mesmos, caractere por caractere.

Fora do núcleo (T0, mesmo PR): a config `limites_criterio` lê o mesmo JSON, e a ficha técnica em PDF
(US-DFIB-016, `DfibFichaTecnica` + `FichaTecnicaController`) usa a config. A config ganha também
`uso_pretendido` (a frase do D2) e `dados_entrada`.

## Justificativa

A ficha técnica para o comitê de IA (D12) precisa dos mesmos limites que a tela mostra. Duplicar o texto
deixaria a ficha e a tela divergirem na primeira revisão dos limites (o estudo de validação do D9 vai
substituir os números). O JSON fica dentro de `Regulado/`, então mudar um limite continua passando pelo
gate `dfib-dispositivo-gate` com registro de mudança, como antes. É refatoração sem mudança de exibição:
T1.

## Classificação

- Tocou finalidade, população, critério ou quem decide? não — mesmos textos, mesma tela
- Resultado de `DfibCasosReferenciaTest`: idêntico (o `Core/` e o arquivo de casos não mudam; veredito do CI na lane `verticais-pest`)
- Tocou o fluxo de confirmação item a item? não — só a origem do texto da seção de limites → usabilidade somativa: não se aplica (a do CR-DFIB-0002 segue pendente)
- Base regulatória do tipo: não reportável (T1), a confirmar com a consultoria

## Verificação

- Run do CI com a suíte verde: a preencher após o CI do PR
- Casos novos acrescentados à suíte: nenhum na suíte de referência; `DfibFichaTecnicaTest` confere que o componente importa o JSON, que não restou cópia literal dos limites no `.tsx` e que a config lê o mesmo JSON; `tests/js/dfib-conta-inteira.spec.tsx` (UC-DFC-18) segue conferindo os quatro limites na tela
- Cobertura revista: sim

## Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? não — o controle do PERIGO-05 (limites do critério na tela) continua implementado com os mesmos textos
- Algum controle afetado? não — o controle passa a valer também na ficha técnica, com a mesma fonte
- Risco residual: inalterado ([A AVALIAR], critério do plano de risco ainda a definir)

## SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? não — o import novo é um arquivo local do próprio `Regulado/`, sem pacote nem componente do design system novo; `DEPENDENCIAS-CONGELADAS.txt` e `05-lista-soup.md` não mudam

## Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |
