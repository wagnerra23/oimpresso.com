---
id: resources-js-pages-comunicacao-visual-materiais-casos
casos: Materiais e acabamentos · /comunicacao-visual/materiais
irmaos: Materiais.charter.md (lei) · Materiais.tsx (código)
tecnica: Caso de uso = narrativa do gerente da gráfica + critério de aceite verificável (Dado/Quando/Então)
por_que: sem catálogo a calculadora abre vazia e o balcão digita preço à mão em toda peça; e o catálogo padrão ia para a empresa de quem instalava o módulo, não para a do cliente.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-21 — UC-CVMAT-06 e UC-CVCAT-04 novos: vitest tests/js/cv-ordens-materiais.test.tsx passou; a parte de API ainda sem run. 2026-12-07 — revalidado depois de trocar o flex cru do formulário por <Stack asChild> (mesmo DOM); vitest tests/js/cv-ordens-materiais.test.tsx + cv-cliente-orcamento.test.tsx 9 passed. Os casos de API rodam na lane verticais-pest (CatalogoMateriaisContratoTest)."
---

# Casos de Uso & Aceite — Materiais e acabamentos (`/comunicacao-visual/materiais`)

> **Âncora:** SPEC [US-COMVIS-002](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) e a auditoria de uso
> de 2026-12-06 ([BRIEFING](../../../../memory/requisitos/ComunicacaoVisual/BRIEFING.md), lacuna B2): *"Não existe
> tela para materiais nem para acabamentos. O instalador do módulo semeia 5 materiais só na empresa da sessão de
> quem instala, que é a do superadmin: a empresa do cliente começa com o seletor vazio."*

> **Valor:** a tela grava o preço de catálogo que a empresa digita. A conta do orçamento por m² não muda.

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVMAT-01 | Cria material com preço, mínimo, perda e emenda; a lista só traz os da empresa | must `[T0]` | `CatalogoMateriaisContratoTest` · `cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVMAT-02 | Nome vazio ou repetido, preço negativo e perda acima de 100% são recusados sem gravar | must | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVMAT-03 | Desativar tira da calculadora sem apagar | must | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVMAT-04 | Acabamento: cria, edita, recusa tipo desconhecido; o da 99 é 404 | must `[T0]` | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVMAT-05 | Sem `comvis.material.manage` não abre nem grava | must | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVMAT-06 | Liga o material ao produto da venda; produto da 99 ou já ligado é recusado | must `[T0]` | `CatalogoMateriaisContratoTest` · `cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVCAT-01 | A empresa recebe os materiais padrão ao abrir o módulo pela 1ª vez, uma vez só | must `[T0]` | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVCAT-02 | Superadmin navegando não semeia; o catálogo pronto cria só na empresa da sessão | must `[T0]` | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVCAT-03 | Instalar o módulo não semeia empresa nenhuma | must | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVCAT-04 | Catálogo pronto: confere os preços numa lista e sai com materiais, acabamentos e produtos em m² ligados | must `[T0]` | `CatalogoMateriaisContratoTest` · `cv-ordens-materiais.test.tsx` · T22 da régua | 🧪 |
| UC-CVMAT-07 | Avisa que o material não controla estoque e liga ali mesmo | must `[T0]` | `CatalogoMateriaisContratoTest` · `tests/js/cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVMAT-08 | A função diz o que falta na empresa para ela servir | should | `CatalogoMateriaisContratoTest` · `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVMAT-09 | Na tela estreita, cada material é um cartão | should | `tests/js/cv-ordens-materiais.test.tsx` | 🧪 |
| UC-CVCAT-05 | O produto do catálogo pronto nasce com o custo do material | must `[V0]` | `CatalogoMateriaisContratoTest` | 🧪 |
| UC-CVREG-21 | Garantia em meses e atendimento em horas, não em dinheiro | must | `RegrasDePrecoContratoTest` · `tests/js/cv-regras-de-preco.test.tsx` | 🧪 |
| UC-CVREG-22 | Oferece as regras comuns que faltam, sem inventar preço | should | `tests/js/cv-regras-de-preco.test.tsx` | 🧪 |
| UC-CVMENU-03 | Abas que não cabem mostram que há mais | should | `tests/js/module-tabs.test.tsx` | 🧪 |

## UC-CVMAT-01 · Cria material com preço, mínimo, perda e emenda; a lista só traz os da empresa · `must` `[T0]`

**Dado** o gerente com `comvis.material.manage` **Quando** grava "Lona 440g" (categoria lona, venda e custo por
m², mínimo, perda %, largura da bobina e preço da emenda) **Então** volta 201 com os mesmos valores e o material
é da empresa dele; a lista da tela traz o novo e não traz o material da empresa 99. Na tela, o preço aceita
vírgula decimal e ponto de milhar (`1.234,56`); antes esse formato ia vazio, sem aviso.

Status: 🧪

## UC-CVMAT-02 · Nome vazio ou repetido, preço negativo e perda acima de 100% são recusados sem gravar · `must`

**Quando** o nome é vazio, repete outro da empresa (sem diferença de maiúscula), o preço é negativo ou a perda
passa de 100% **Então** 422 com a mensagem em português e nada é gravado.

Status: 🧪

## UC-CVMAT-03 · Desativar tira da calculadora sem apagar · `must`

**Quando** o gerente muda o preço e desativa um material **Então** ele sai do seletor da calculadora
(`Material::ativos`) e continua no cadastro, sem `deleted_at`.

Status: 🧪

## UC-CVMAT-04 · Acabamento: cria, edita, recusa tipo desconhecido; o da 99 é 404 · `must` `[T0]`

**Quando** o gerente grava um acabamento (nome, cobrança por metro linear, unidade, m² ou fixo, preço) **Então**
ele aparece na lista; cobrança fora das quatro é 422; editar o acabamento ou o material da empresa 99 é 404 e
não muda nada lá.

Status: 🧪

## UC-CVMAT-05 · Sem `comvis.material.manage` não abre nem grava · `must`

**Dado** um usuário só com `comvis.orcamento.view` **Então** a tela, gravar material e carregar o padrão dão 403.

Status: 🧪

## UC-CVMAT-06 · Liga o material ao produto da venda · `must` `[T0]`

**Quando** o gerente escolhe o "Produto da venda" no material (busca nos produtos da empresa) **Então** a Venda V3
passa a usar o preço, o mínimo, a perda e a emenda dele naquele produto (UC-V443) e a lista mostra a ligação.
Um produto só pode estar em um material; produto da empresa 99 é 422 e nada muda. Dá para desligar.

Status: 🧪

## UC-CVCAT-01 · A empresa recebe os materiais padrão ao abrir o módulo pela 1ª vez, uma vez só · `must` `[T0]`

**Dado** uma empresa com o pacote e que nunca teve material **Quando** um usuário dela abre o módulo (hub ou esta
tela) **Então** ela recebe os 5 materiais padrão e a empresa 99 não muda. Se depois ela apagar ou desativar
tudo, o padrão não volta sozinho.

Status: 🧪

## UC-CVCAT-02 · Superadmin navegando não semeia; o catálogo pronto cria só na empresa da sessão · `must` `[T0]`

**Dado** o superadmin (que passa no pacote de qualquer empresa) **Quando** abre a tela **Então** nada é semeado e
a tela oferece "Montar catálogo pronto" (UC-CVCAT-04); ele cria só na empresa da sessão e, repetido, não duplica.

Status: 🧪

## UC-CVCAT-03 · Instalar o módulo não semeia empresa nenhuma · `must`

**Quando** o superadmin instala o módulo **Então** só as migrations rodam: o `InstallController` não tem mais o
passo que semeava a empresa da sessão.

Status: 🧪

## UC-CVCAT-04 · Catálogo pronto: materiais, acabamentos e produtos em m² de uma vez · `must` `[T0]`

**Dado** a gráfica sem nenhum material ligado a produto **Quando** o gerente abre "Montar catálogo pronto", troca os
preços, desmarca o que não vende e confirma **Então** nascem os materiais (com mínimo, perda, bobina e emenda
sugeridos), os acabamentos e um produto em m² por material, já ligado e com o mesmo preço. Dali a Venda V3 orça.

- Só entra o que falta: material que já existe aparece com o preço dele e ganha só o produto; o desativado e o já ligado ficam como estão.
- Produto da empresa com o mesmo nome, em m² e livre, é reaproveitado. O produto novo não controla estoque, e NCM e CFOP ficam em branco para o contador.
- Preço zero é recusado. Nome fora da sugestão é ignorado. Repetir não duplica.
- Sem `product.create`, ou no limite de produtos do pacote, os materiais nascem sem produto e a tela diz o motivo.
- Os preços e as regras sugeridos são ponto de partida, não tabela de mercado. Nada muda na empresa 99.

Status: 🧪

## UC-CVMUD-01 · Ligar e desligar as funções da gráfica · `must` `[T0]`

O cartão "Funções da gráfica" lista as funções da empresa; ligar ou desligar vale para a empresa inteira. Todas já vêm ligadas em quem tem o pacote e nunca escolheu: as que só acrescentam tela (UC-CVMUD-21 e 22) e as que agem sozinhas (UC-CVMUD-27). A venda da OS e a cobrança por loja, só o administrador liga ou desliga (UC-CVFEC-07 e 08). Contrato completo em [`Ordem.casos.md`](Ordem.casos.md).
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

## UC-CVMAT-07 · Avisa que o material não controla estoque e liga ali mesmo · `must` `[T0]`

**Dado** um material ligado a um produto sem controle de estoque **Quando** abro Materiais **Então** ele mostra "Não controla estoque"; com permissão de alterar produto, o botão liga o controle e abre a janela de estoque inicial (com a permissão dela), e a linha passa a mostrar o saldo. Material da empresa 99 é 404, material sem produto é 422, e sem permissão só o aviso aparece.
Teste: `CatalogoMateriaisContratoTest` · `tests/js/cv-ordens-materiais.test.tsx`.

Status: 🧪

## UC-CVMAT-08 · A função diz o que falta na empresa para ela servir · `should`

**Dado** materiais sem controle de estoque, ou só uma pessoa que pode aprovar orçamento **Quando** vejo as Funções da gráfica **Então** "baixa de estoque" diz quais materiais não vão sair do estoque, e "duas aprovações" diz que todo orçamento acima do valor ficaria parado, antes de alguém ligar.
Teste: `CatalogoMateriaisContratoTest` · `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-ordens-materiais.test.tsx`.

Status: 🧪

## UC-CVMAT-09 · Na tela estreita, cada material é um cartão · `should`

**Dado** uma tela com menos de 768 px **Quando** abro Materiais **Então** cada material e cada acabamento é um cartão com preço, regras, estoque e o botão Editar à vista, sem rolar de lado. Na tela larga continua a tabela.
Teste: `tests/js/cv-ordens-materiais.test.tsx`.

Status: 🧪

## UC-CVCAT-05 · O produto do catálogo pronto nasce com o custo do material · `must` `[V0]`

**Dado** lona com custo de 12,00 por m² **Quando** o catálogo pronto cria o produto a 42,90 **Então** o preço de compra dele é 12,00 e o lucro, 257,5%. Produto que já existia não tem preço nem custo mexido.
Teste: `CatalogoMateriaisContratoTest`.

Status: 🧪

## UC-CVREG-21 · Garantia em meses e atendimento em horas, não em dinheiro · `must`

**Dado** a regra "Garantia de cada parte" com 12 **Quando** abro as Regras de preço **Então** a lista diz "12 meses" e o campo pede "Garantia (meses)"; o prazo de atendimento é pedido em horas. Zero ou número quebrado é recusado com a mensagem.
Teste: `RegrasDePrecoContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

## UC-CVREG-22 · Oferece as regras comuns que faltam, sem inventar preço · `should`

**Dado** uma gráfica sem preço de letra caixa, estrutura metálica ou LED **Quando** abro as Regras de preço **Então** cada uma aparece como botão, que abre a regra com o nome preenchido e o valor vazio e obrigatório. A que já tem preço some da oferta.
Teste: `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

## UC-CVMENU-03 · Abas que não cabem mostram que há mais · `should`

**Dado** um módulo com mais abas do que a largura mostra **Quando** abro qualquer tela dele **Então** há uma seta em cada ponta, que corre a barra e se apaga quando chega ao fim, e a aba da tela aberta fica à vista. Cabendo todas, nada muda na barra.
Teste: `tests/js/module-tabs.test.tsx`.

Status: 🧪

## Backlog — prosa honesta, sem id

- `[BACKLOG]` **Importar materiais e preços do Delphi** (lacuna I4 da auditoria) — depende de decisão [W].

## Trilha do tempo
- 2026-12-21 · [CC] UC-CVCAT-04: catálogo pronto no lugar do botão "Carregar materiais padrão" (pedido [W]).
- 2026-12-21 · [CC] UC-CVMAT-06: material ligado ao produto da venda (US-SELL-087). Saiu do backlog o acabamento na calculadora, feito em 2026-12-11 (UC-CVACB-01).
- 2026-12-06 · [CC] carimbado por criar-tela.mjs e preenchido com os casos da auditoria de uso (B2).
