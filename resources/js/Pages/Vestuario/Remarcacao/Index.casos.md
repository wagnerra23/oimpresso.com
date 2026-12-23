---
id: resources-js-pages-vestuario-remarcacao-index-casos
casos: Remarcação por coleção · /vestuario/remarcacao
irmaos: Index.charter.md (lei) · Index.tsx (código) · RUNBOOK-remarcacao.md (MWART F1) · memory/requisitos/Vestuario/_telas/remarcacao.casos.md (serviço)
tecnica: Caso de uso = narrativa de quem remarca + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela muda preço em massa; ela só pode existir para quem ligou e tem permissão, e as etiquetas e a reversão não podem vazar entre empresas.
owner: wagner
related_us: [US-VEST-032]
last_run: "2026-12-22"
last_run_ci: "2026-12-22: UC-VREM-07 e UC-VREM-08 rodados localmente em vestuario-remarcacao-valor.test.tsx; a parte Pest roda na lane verticais-pest do PR"
---

# Casos de Uso & Aceite — Remarcação por coleção (`/vestuario/remarcacao`)

> Deriva da US-VEST-032 (decisão [W] 2026-10-27), nunca do `Index.tsx`. A conta, a prévia e a
> reversão estão em [`_telas/remarcacao.casos.md`](../../../../../memory/requisitos/Vestuario/_telas/remarcacao.casos.md)
> (UC-VREM-01..04); aqui ficam os casos da tela e dos endpoints.
> Testes no tenant 98 × 99. Nunca biz=4 (ROTA LIVRE).

## Rastreabilidade

| UC | O que defende | Peso | Âncora | Teste |
|---|---|---|---|---|
| UC-VREM-05 | desligada por padrão: sem o setting a tela e os endpoints dão 404 | must | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-06 | ligada, a tela abre com categorias e marcas só da empresa; sem `vestuario.remarcacao.aplicar`, 403; o menu só mostra a tela com a permissão e o setting ligado | must `[T0]` | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-07 | prévia → gravar → etiquetas do lote; etiquetas de lote alheio dão 404 | must `[T0]` | US-VEST-032 | `RemarcacaoTelaContratoTest` |
| UC-VREM-08 | o número digitado chega ao servidor como foi digitado, com ponto ou vírgula; texto inválido não é enviado | must `[V0]` | US-VEST-032 · regra mestre de valor | `vestuario-remarcacao-valor.test.tsx` |

## UC-VREM-05 · Desligada por padrão
- **Persona:** empresa que ainda não ligou a remarcação.
- **Aceite:** Dado uma empresa sem `remarcacao.enabled` · Quando abre `/vestuario/remarcacao` ou
  chama a prévia · Então recebe 404 e nada é calculado.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php`
- **Regressão que defende:** tela ou endpoint de remarcação acessível com o setting desligado.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-06 · Ligada, só com permissão, só dados da empresa `[T0]`
- **Persona:** quem cuida dos preços da loja e recebeu a permissão de remarcar.
- **Aceite:** Dado o setting ligado · Quando quem tem `vestuario.remarcacao.aplicar` abre a tela · Então recebe a
  página com categorias e marcas da própria empresa (nenhuma de outra). Sem a permissão, 403, mesmo com
  `product.update` (decisão [W] 2026-11-09: a operação altera até 2.000 preços de uma vez). No menu, "Remarcação"
  só aparece para quem tem a permissão, na empresa com o setting ligado.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php`
- **Regressão que defende:** remarcação aberta a quem só edita produto, ou listando categoria/marca de outra empresa.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-07 · Do filtro às etiquetas `[T0]`
- **Persona:** quem remarca e precisa reimprimir as etiquetas das peças remarcadas.
- **Aceite:** Dado o setting ligado · Quando pede a prévia, grava com a assinatura dela e pede as
  etiquetas do lote · Então recebe os itens com o preço de hoje no formato de `lote/pdf`, e produto
  simples sai sem o tamanho interno. Lote revertido não imprime. Lote acima de 500 etiquetas sai em
  partes de 500, sem nenhuma de fora. Depois de reverter, some o atalho de imprimir daquele lote.
  Reverter pede confirmação com o nome do lote (cancelar não muda nada), e o histórico mostra quantas peças
  ficaram de fora por terem o preço mexido depois. Pedir
  as etiquetas (ou reverter) um lote de outra empresa dá 404/422 e não muda preço.
- **Teste:** `Modules/Vestuario/Tests/Feature/RemarcacaoTelaContratoTest.php` · `tests/js/vestuario-remarcacao-valor.test.tsx`
- **Regressão que defende:** etiqueta ou reversão de lote de outra empresa, etiqueta saindo com o preço antigo ou com "DUMMY", ou lote cortado em silêncio.
- **Status: ⬜** (não verificado — nasce neste PR; roda na lane `verticais-pest`)

## UC-VREM-08 · O valor digitado é o valor enviado `[V0]`
- **Persona:** quem remarca e digita o percentual ou o preço novo do jeito que sai no teclado.
- **Aceite:** Dado o campo de valor · Quando digita `-2.5`, `-2,5`, `39.90`, `39,90` ou `1.234,56` e
  pede a prévia ou grava · Então o servidor recebe -2,5, -2,5, 39,90, 39,90 e 1.234,56. Quando digita
  algo que não é número · Então a tela avisa e nada é enviado.
- **Teste:** `tests/js/vestuario-remarcacao-valor.test.tsx`
- **Regressão que defende:** ponto decimal lido como milhar, multiplicando o valor por 10 ou 100
  (`-2.5` virava -25% e passava na validação do servidor).
- **Status: ⬜** (não verificado — nasce neste PR; roda no job `Frontend / Vite build` do `ci.yml`)
