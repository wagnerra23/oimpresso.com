# CR-DFIB-0002 — componente regulado de confirmação item a item

> Registro de mudança do sistema de qualidade (ADR 0458 D5; modelo em
> [06-envelope-de-mudancas.md §3](../06-envelope-de-mudancas.md)). US-DFIB-010 e US-DFIB-013.

## Identificação

| Campo | Valor |
| --- | --- |
| Número | CR-DFIB-0002 |
| Data | 2026-11-28 |
| Autor | [W] (com Claude) |
| PR | a preencher na abertura do PR |
| Commit | a preencher no merge |
| Tipo | T2 |
| Versão do núcleo | antes `0.1.0` → depois `0.1.0` (o `Core/` não muda) |

## O que muda

Nasce `Modules/DiagnosticoFibro/Resources/js/Regulado/ConfirmacaoItens.tsx`: a lista dos 26 itens com a
resposta do paciente, o valor que o médico confirma ou corrige e a caixa de confirmação por item; o
envio só com todos confirmados; a conta devolvida pelo núcleo; e a conclusão do médico (diferenciais e
concordância, com motivo ao discordar). Nenhum arquivo de `Core/` muda.

Fora do núcleo (T0, mesmo PR): a página `Pages/DiagnosticoFibro/Confirmacao.tsx` (moldura, faixa e
registro em leitura), o adaptador `Services/DfibConfirmacao.php` (único chamador do núcleo) e as tabelas
só-inclusão `dfib_avaliacoes` e `dfib_registros` (D8).

## Justificativa

O uso pretendido (D2) inclui "a confirmação item a item pelo médico", e a lista de SOUP (05) já põe o
formulário e o envio da confirmação dentro do componente de exibição. Por isso os controles de
confirmação ficam em `Regulado/`, e não na página. É forma da exibição e fluxo de uso, sem item,
critério, limiar ou saída novos: T2, não T3. A versão do núcleo não sobe porque o cálculo não muda; o
componente é identificado por este registro e pelo commit gravado em cada uso. A conta exibida aqui é
mínima (somas, limiares e conclusão); a conta inteira, com as 19 regiões e os limites do critério, é a
US-DFIB-009, que amplia este componente com registro próprio.

## Classificação

- Tocou finalidade, população, critério ou quem decide? não — reforça que o médico decide (o núcleo só calcula com todos os itens confirmados)
- Resultado de `DfibCasosReferenciaTest`: idêntico (o `Core/` e o arquivo de casos não mudam; veredito do CI na lane `verticais-pest`)
- Tocou o fluxo de confirmação item a item? sim → usabilidade somativa: pendente — obrigatória antes de liberar a versão para produção (D5 T2; IEC 62366-1); em modo pesquisa, a avaliação de usabilidade entra no protocolo do estudo
- Base regulatória do tipo: não reportável (T2), a confirmar com a consultoria

## Verificação

- Run do CI com a suíte verde: a preencher após o CI do PR
- Casos novos acrescentados à suíte: nenhum na suíte de referência; casos de tela UC-DFC-01..12 (`DfibConfirmacaoTest`, `DfibRegistroAuditavelTest`)
- Cobertura revista: sim — o caso de referência dos testes de tela (WPI 7, SSS 6) e a correção do item 12 exercitam o caminho confirmado → núcleo

## Revisão de risco

- Algum perigo de `04-analise-de-risco.md` mudou? não — ganham implementação os controles do PERIGO-02 (confirmação item a item, sem "confirmar todos"), PERIGO-05 (conclusão de cada diferencial antes de registrar), PERIGO-06 (versão e commit em cada uso), PERIGO-07 (escopo por empresa) e PERIGO-11 (tabelas só-inclusão)
- Algum controle afetado? sim — os listados acima passam de previstos a implementados; a usabilidade somativa do PERIGO-02 segue pendente
- Risco residual: inalterado ([A AVALIAR], critério do plano de risco ainda a definir)

## SOUP

- Alguma dependência do núcleo ou do componente regulado mudou? sim — o componente passa a importar `@inertiajs/react`, `react` e os componentes próprios `@/Components/ui/{badge,button,checkbox,form-section,segmented,textarea}`; `05-lista-soup.md` atualizado (ToggleGroup do `Segmented` e a lista de componentes próprios). A lista de dependências congeladas (`Regulado/DEPENDENCIAS-CONGELADAS.txt`) nasce na US-DFIB-009; até lá o gate só confere `Core/` e `Regulado/`

## Aprovação

| Papel | Nome | Data |
| --- | --- | --- |
| Autor | | |
| Revisor | | |
| Aprovação ([W] ou responsável técnico) | | |
