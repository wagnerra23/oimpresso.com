---
tela: Compras/Index
modulo: Compras
tipo: LIST
generated_at: 2026-09-07
generated_by: "[C] design-diff medido no runtime (PROTOCOLO-COMPARACAO-RUNTIME D1-D9)"
status: medido
prod_url: https://oimpresso.com/compras
design_ancora: prototipo-ui/cowork/Wagner/compras-page.jsx
roles_override: governance/design/targets/roles/Compras--Index.json
contrato: governance/design/contracts/compras-cockpit.contract.json
---

# Visual Comparison — cockpit `Compras/Index`

> **Medido, não olhado.** Os dois lados foram renderizados e sondados com a MESMA sonda
> (`design-diff --probe`), no MESMO tema (dark) e no mesmo navegador, e o veredito saiu do
> `design-diff --compare`. Nenhum item abaixo veio de leitura de código ou de screenshot.

## Como foi medido (reprodutível)

| | |
|---|---|
| lado design | espelho `prototipo-ui/cowork` servido em `http://127.0.0.1:5599/oimpresso.com.html`, `localStorage['oimpresso.route']='compras'` |
| lado produção | `https://oimpresso.com/compras`, sessão logada |
| estabilidade | esperado `__oiLazyDone` + 3 leituras iguais de `querySelectorAll('*').length` (design 1199 nós; prod 779) |
| papéis | `governance/design/targets/roles/Compras--Index.json` — medidos no DOM dos dois lados |

**Por que o override de papéis existe:** os defaults heurísticos do `design-diff-lote`
produziram **dois falsos positivos** nesta tela. Ambos foram verificados e refutados **antes**
de virar trabalho — e é por isso que eles estão registrados aqui, não corrigidos no código.

## Achados

### ✅ REAL — faltam 2 colunas na produção

| | colunas |
|---|---|
| protótipo | Ação · Compra · Fornecedor · Data · Estágio · **Itens** · Total · A pagar · **NF-e** (9) |
| produção | Ação · Compra · Fornecedor · Data · Estágio · Total · A pagar (7) |

O charter da tela declara as duas que faltam (§Goals: *"colunas Compra / Fornecedor / Data /
Estágio (pill colorida) / Itens / Total / A pagar / NF-e"*), então a produção diverge do
protótipo **e** do próprio charter.

**Não é preferência de coluna oculta:** medido no navegador, `localStorage` não tem chave de
visibilidade para esta tela (`storage: []`), e "Itens"/"NF-e" não aparecem em lugar nenhum do
texto renderizado.

⚠️ **Exige backend, não é onda de frontend:** a `interface Row` do `Index.tsx` não tem campo de
contagem de itens nem de nota fiscal. Fechar isto é adicionar dado ao payload do
`ComprasController`/`ComprasService` — onda própria, com decisão [W] sobre qual dado a coluna
NF-e mostra (número, chave, ou status de emissão).

### ❌ REFUTADO — título 16px × 22px NÃO é decisão de design

O comparador acusou `[D4] título font-size: prod=16px · design=22px → DIVERGE (bug)`.
**Verificado e refutado.** Os dois lados declaram a MESMA regra:

```
.compras-root .hd h1 { font-size: 16px }   ← idêntica em cowork-compras-bundle.css e compras-page.css
```

No protótipo o `<h1>` está **fora** do container `.hd` (medido: `closest('.hd')` = null, pai sem
classe), então a regra não o alcança e ele cai no padrão do agente de usuário — 22px por
acidente de markup, não por escolha. Aplicar 22px na produção seria **copiar um defeito do
protótipo**.

Classificação: **DERIVA do lado do design** (ninguém escolheu). Vai como achado de volta ao
Cowork, não como correção na produção.

### ❌ REFUTADO — "filtro em 3 linhas" é artefato de seletor

O comparador acusou `[D2] filtro linhas: prod=3 · design=1`. Medido no DOM: a zona
`[data-contract="compras-abas"]` da produção tem 6 filhos — as 4 abas (todas no mesmo `top`,
uma linha só), mais um espaçador `.sp` e o bloco `.filters`, que têm `top` diferente por
alinhamento vertical. O seletor do design (`.jm-tabs > *`) pegava **só as abas**.

Conjuntos diferentes, não quebra de linha. O override já corrige o seletor da produção para
`[data-contract="compras-abas"] > a`.

### 🟡 A INVESTIGAR — cor própria em células

`col1.cor: prod=herda a da linha · design=cor própria` (DIVERGE bug) e o inverso em col0/col6
(DIVERGE fonte, produção à frente). Não investigado nesta rodada; fica declarado em vez de
suposto.

### ⬜ SEM-DADO — as 4 regiões `data-contract`

`compras-cabecalho`, `compras-abas`, `compras-kpis`, `compras-tabela` existem **só na produção**
(instrumentadas no #6806). O protótipo não tem âncoras `data-contract`, então a dimensão D9
não compara. Não é defeito de nenhum dos lados; é instrumentação que só um lado tem.

## Placar

| | |
|---|---|
| divergências acusadas pela máquina | 4 |
| **reais após verificação** | **1** (colunas) |
| refutadas (artefato de seletor ou acidente do protótipo) | 2 |
| a investigar | 1 |
| shell "a classificar" | 36 — fora do escopo desta tela (é fundação, e o comparador não distingue DECIDIDA/DERIVA/DESIGN-ANDOU sozinho) |

**A lição que este placar carrega:** 3 de 4 acusações não sobreviveram à verificação. Comparação
medida é o começo do trabalho, não o veredito — cada divergência precisa da pergunta "o seletor
está medindo a mesma coisa dos dois lados?" antes de virar código.

---

## Atualização — 2026-09-07, mesmo dia (o achado das colunas foi atendido)

> **O corpo acima fica intacto de propósito.** Ele é o retrato do que foi MEDIDO às 20:00 de
> 2026-09-07, e continua verdadeiro como registro daquela hora. Esta seção diz o que aconteceu
> depois — quem for citar o achado das colunas como estado do mundo deve ler daqui.

| quando | o quê |
|---|---|
| 20:00 | esta medição ([#6951](https://github.com/wagnerra23/oimpresso.com/pull/6951)) |
| 21:24 | [#6955](https://github.com/wagnerra23/oimpresso.com/pull/6955) leva as 2 colunas ao cockpit — 84 min depois |
| depois | este PR corrige a **fonte** da coluna NF-e |

**A decisão [W] que o §Achados pedia não era necessária.** O texto acima diz *"com decisão [W]
sobre qual dado a coluna NF-e mostra (número, chave, ou status de emissão)"*. Estava respondido na
própria fonte de design, e eu não a tinha lido: `compras-page.jsx:508` renderiza
`{p.xmlChave ? "✓ XML" : "—"}` — **status de presença**, com a chave de 44 dígitos aparecendo só no
drawer (`:679`). Escalar o que a fonte já respondia é a classe LC-28. Registrado no #6955.

**O que este PR corrigiu.** O #6955 ligou a coluna a `transactions.document` porque *"já vinha na
query do core"* — critério de disponibilidade, não de significado. Medido depois:

| campo | o que é | de onde vem |
|---|---|---|
| `transactions.document` | anexo genérico de arquivo, baixável, podendo ser imagem | `PurchaseController` → `uploadFile($request, 'document', 'documents')` |
| `transactions.chave_entrada` | chave de acesso de 44 dígitos da NF-e de entrada | `PurchaseXmlController:341`, e nomeia o XML em `xml_entrada/<cnpj>/<chave>.xml` |

Lido como NF-e, `document` faz a tela afirmar **"✓ XML" para um JPEG anexado** e **"—" para uma
compra com nota de verdade**. O drawer já errava assim antes do #6955 — `Drawer.tsx:489` exibia o
nome do arquivo sob o rótulo *"chave de acesso"*, sustentado por um comentário que afirmava
*"UPos guarda chave NF-e em document quando há"*. Os dois passaram a ler `chave_entrada`.

**Ressalva honesta sobre o valor prático.** O único escritor de `chave_entrada` é o
`PurchaseXmlController`, que o canon do projeto já registrava como *"completo porém ÓRFÃO sem
rota"* ([`INDICE-INVISIVEIS-2026-07.md`](../../../reguas/INDICE-INVISIVEIS-2026-07.md)) —
confirmado aqui por varredura repo-inteiro com controle positivo: zero referência em `routes/`,
enquanto o mesmo padrão acha `PurchaseController::class` em `routes/web.php:783`. Ou seja: a
coluna nasce **honesta e quase sempre vazia**, e acende quando a bridge DF-e→compra
(**US-COM-003**, Wave 6) ligar `nfe_dfe_recebidos.chave_44` à transação. Não medi a base de
produção — se linhas migradas do legado carregam a chave, é pergunta de prod, não de repo.

**O placar acima NÃO foi recontado.** Recontar exige os dois renders com a mesma sonda
(`design-diff --probe` → `--compare`), e o lado produção só muda depois do deploy. Enquanto a
re-medição não roda, o número de divergências desta tela segue sendo o de 20:00.

---

## Medição de 2026-11-09 (lote 6 da auditoria de Compras)

> Retrato medido em 2026-11-09 contra o `main` em `d1826f8357`. Substitui a de 2026-09-07 como
> estado atual; o corpo acima fica como registro daquela data. Nada foi corrigido neste lote.

| | |
|---|---|
| lado design | `prototipo-ui/cowork/Wagner/compras-page.jsx`, servido pelo `design-diff-lote`, `oimpresso.route=compras` e `oimpresso.compras.aba=pedidos` |
| lado vivo | app efêmero do `design-smoke-ci` (`main` + seeds Visreg + `VisregComprasFlowSeeder`), biz=1 fictício, viewport 1280×900 |
| sonda | `design-diff --probe` nos dois lados, `--compare --check` com o contrato `compras-cockpit` |
| tema | escuro real nos dois lados: `data-theme="dark"` no `<html>` e no `.cockpit` |
| recibo | run [42621542024](https://github.com/wagnerra23/oimpresso.com/actions/runs/42621542024), artifact `paridade-lote-42621542024`, branch descartável `claude/compras-lote6-medir-nao-mergear` (não mergeada) |

**Por que não foi em produção:** o Chrome desta sessão não tinha sessão em `oimpresso.com` e o
staging (`8723405fbe`, 2026-10-14) está 26 dias atrás do `main`. O app efêmero do CI roda o código
atual, com dado fictício. Para repetir: `gh workflow run design-smoke-ci.yml --ref <branch>` com o
lote apontado para esta tela.

**Duas correções sobre a medição de setembro, que mudam a leitura:**
- O protótipo ganhou as abas Painel, Pedidos e Fornecedores em 2026-10-27 ([#10055](https://github.com/wagnerra23/oimpresso.com/pull/10055)) e passou a abrir em Painel. Sem forçar a aba Pedidos, a sonda mede o Painel contra a lista. O override de papéis agora declara a aba.
- `--tema dark` do `design-diff-lote` só troca o atributo do `<html>`, e `sameTheme` sai `true` com a tela clara. A primeira rodada acusou "KPI escuro no escuro" por isso, e o achado caiu ao aplicar o tema no `.cockpit`. Defeito do instrumento, a corrigir em pedido próprio.

### Matriz por item

| # | Item | Dim. | Vivo | Protótipo | Veredito | Data |
|---|---|---|---|---|---|---|
| T00 | Identidade da view | D0 | contrato casou | contrato casou | IGUAL (mesma tela) | 2026-11-09 |
| 1 | Layout e quebra de linha | D2 | igual | igual | IGUAL | 2026-11-09 |
| 2 | Cor e tokens do conteúdo | D6 | igual | igual | IGUAL | 2026-11-09 |
| 3 | KPIs (4 cartões, alinhamento) | D2/D8 | 4 | 4 | IGUAL | 2026-11-09 |
| 4 | Título da página | D4 | 16px, peso 600 | 22px, peso 600 | DÍVIDA A FECHAR | 2026-11-09 |
| 5 | Abas Painel, Pedidos, Fornecedores | D2 | ausentes (só Todas/A pagar/Rascunhos/Em trânsito) | presentes | DÍVIDA A FECHAR | 2026-11-09 |
| 6 | Ícones de Importar XML e Nova compra | D3 | caractere (`↓`, `+`) | SVG `JcIcon` | DÍVIDA A FECHAR | 2026-11-09 |
| 7 | Filtro e busca | D1 | parcial: 1 XHR com `only: rows,summary,filters`, sem recarregar documento | — | IGUAL (comportamento) | 2026-11-09 |
| 8 | Coluna Compra (cor e blocos) | D6/D2 | cor própria, 1 bloco | herda, 2 blocos | NÃO MEDIDO (a classificar: depende do dado) | 2026-11-09 |
| 9 | Rodapé e somatórios | D5 | — | — | NÃO MEDIDO (a sonda deste lote não cobriu) | 2026-11-09 |
| 10 | Gaveta da compra | D2/D4/D6 | — | — | NÃO MEDIDO (fora desta rodada) | 2026-11-09 |

O título de 22px é o do cabeçalho do módulo padrão (`MP.Header`), que o protótipo adotou depois de
setembro. A acusação de 16×22 que foi refutada em 2026-09-07 como acidente de markup agora é
divergência real.

As linhas `SAÚDE tokens.prod` ficam `NÃO MEDI` porque os tokens da produção resolvem no `.cockpit`,
não na raiz; a medida de cor sai do valor computado de cada elemento, então os itens acima valem. As
linhas `D9` (âncoras `data-contract`) e `SHELL` são instrumentação que só um lado tem.

**Canário:** a sonda pegou de novo a diferença conhecida do título (16×22), logo discrimina.

**Declaração:** PARCIALMENTE PUBLICADA. Pendências: itens 4 a 6 (dívida, ficam para pedido próprio) e
8 a 10 (sem medida).

## Medição de 2026-12-02 — lista e gaveta, temas claro e escuro

Medido em produção (empresa de teste do time, só leitura) e no protótipo `compras-page.jsx` com a
sonda `design-diff --probe`, nos temas claro e escuro, janela de 2560 px nos dois lados (a janela do
navegador não encolheu; **1280 px não foi medido**). As propriedades foram comparadas uma a uma, com a
mesma função de leitura nos dois lados; a sonda acusou o título 16 × 22 px, diferença já conhecida,
como controle.

| Vista do protótipo | Produção | Veredito |
|---|---|---|
| Aba Painel | não existe | diferente — falta em produção |
| Aba Pedidos (lista) | `/compras` | diferente — título 16 px (protótipo 22); botão "Ações" roxo cheio (protótipo neutro com borda, 11 px); cabeçalho sem a linha de contexto, "Suprimentos" e "Atualizado"; sem a aba "Cancelados"; filtros "Em breve"; cabeçalho "Itens" sem seta de ordenação. Cores da lista iguais nos dois temas |
| Aba Fornecedores | não existe | diferente — falta (no protótipo é só um aviso) |
| Gaveta: moldura | gaveta do `/compras` | diferente — largura 540 (560), título 14 px (18), cabeçalho 14/18 (18/20), fundo da gaveta superfície (página), rodapé 11/18 e fundo cinza (14/20 e superfície), botão com cantos de 4 px (6) |
| Gaveta: conteúdo do cabeçalho | idem | diferente — faltam número e NF-e, linha "data · itens · local · prazo", total e pílula do estágio |
| Gaveta: bloco de etapa | idem | diferente — só a trilha; faltam "Ações desta etapa" e "Regras das etapas" |
| Gaveta: abas Resumo, Documentos, Pagamentos, Histórico | idem | igual na tipografia medida |
| Gaveta: aba Itens | idem | diferente — falta a coluna "Venda" |
| Gaveta: aba Qualidade | não existe | diferente — falta em produção |
| Gaveta: modos "Regras das etapas" e "Recebimento" | — | não medida — não abri esses modos no protótipo |

**Corrigido no PR desta data** (só aparência, `cowork-compras-bundle.css`): título 22 px; gaveta 560 px
a partir de 1500 px de janela; fundo da gaveta na cor da página; cabeçalho 18/20 com fundo da superfície;
título da gaveta 18 px; rodapé 14/20 com fundo da superfície; botões com cantos de 6 px.

**Não fica igual neste PR, e por quê:**
- Largura da gaveta abaixo de 1500 px: produção divide a tela entre lista e gaveta, e a lista tem
  mínimo de 580 px; no protótipo a gaveta abre por cima da lista. Igualar exige trocar o comportamento.
- Cor do título da gaveta: no protótipo vem da regra padrão de `h2` do Design System (`--fg-1`,
  azul-escuro), enquanto o título da página usa o tom quente do texto. Mantido o tom quente.
- Botão "Ações": está em `Compras/components/AcoesDropdown.tsx`, e editar ali exige antes o RUNBOOK
  dos componentes (ADR 0104).
- O que depende de dado ou comportamento (cabeçalho completo, conteúdo da gaveta, etapa, aba
  Qualidade, coluna Venda, aba Cancelados, filtros) fica para PR próprio.

## Medição de 2026-12-04 — lista e gaveta depois do #11828, temas claro e escuro

Medido em produção (empresa de teste do time, só leitura) e no protótipo `compras-page.jsx`, aba
Pedidos, com a mesma função de leitura nos dois lados (elementos achados pelo texto e pela posição),
janela de 2560 px nos dois lados; **1280 px segue não medido** (o Chrome não encolhe a janela). A
sonda `design-diff --probe` não foi usada porque o Chrome corta a resposta longa dela. Controle: a
função pegou de novo as diferenças já conhecidas de 02/12 (botões 11,5 × 12,5 px, cor do título da
gaveta), logo discrimina. O #11828 está no ar: título 22 px e gaveta 560 px conferem.

| Item | Produção antes | Protótipo | Depois deste PR |
|---|---|---|---|
| Título da página: altura da linha e espaçamento | 31,9 px · −0,22 px | 28,6 px · −0,33 px | igual |
| Botões do cabeçalho | 11,5 px, 29 px de altura, "Importar XML" peso 400 e cor forte | 12,5 px, 30 px, peso 500 e cor apagada (Button padrão do DS) | igual nos dois temas |
| Cantos dos cartões de resumo, da tabela e do cartão da gaveta | 5 px | 8 px (`--radius`) | igual |
| Título da gaveta: altura da linha | 26 px | 22 px | igual |
| Número da compra no cabeçalho da gaveta | etiqueta cinza com cantos | texto em maiúsculas, espaçado, sem fundo | igual |
| Faixa da etapa na gaveta | fundo cinza | sem fundo | igual |
| Pílula "Aguardando", tema claro | âmbar do DS (`--warn` 0.56) | âmbar do protótipo (0.63) | mantido o do DS, a cor de atenção do sistema inteiro: decisão [W] 2026-12-04 |
| Botão do rodapé da gaveta | 29 px | 24 px (regra genérica `.btn` do mockup; o botão pequeno do DS tem 26 px) | 26 px, o botão pequeno do DS: decisão [W] 2026-12-04 |
| Altura da linha da tabela | 53 px | 55 px | não mudou: o protótipo tem 2 blocos na coluna Compra (dado) |
| Cabeçalho da tabela | 32 px | 31 px | não mudou: vem do glifo de ordenação |
| Rodapé da gaveta | 71 px, com o total | 53 px, total no cabeçalho | não mudou: comportamento, fica com os itens de 02/12 |
| Caixa de busca | 203 × 18 px | 173 × 20 px | não mudou: estrutura diferente do campo |

Verificação antes do PR: as regras novas foram injetadas na página de produção e medidas de novo nos
dois temas; todos os itens marcados "igual" bateram com o protótipo.

## Medição de 2026-12-07 — sonda `design-diff` em 1280 px, lista e gaveta, temas claro e escuro

Primeira medição desta tela com a sonda canônica (`design-diff.mjs --probe`, a mesma nos dois lados)
e na largura de 1280 × 800, que as rodadas de 02/12 e 04/12 não conseguiram. Os dois lados rodaram no
mesmo navegador: produção na empresa WR2 (só leitura), protótipo `compras-page.jsx` do `main` na aba
Pedidos. Papéis do `governance/design/targets/roles/Compras--Index.json`, com um ajuste no lado do
protótipo: o botão principal agora é `.jc-btn.dark` ("Nova compra"), porque o seletor antigo não acha
nada no protótipo atual. Gaveta medida na aba Resumo da primeira compra da lista.

**Igual nos dois temas:** as 9 colunas (mesmos nomes e ordem — a falta de "Itens" e "NF-e" registrada
antes não existe mais), título (22 px, peso 600, mesma cor), os 4 indicadores, cor do botão principal,
alinhamento e número de linhas da barra de abas.

| Item | Produção | Protótipo | Situação |
|---|---|---|---|
| Fonte da página e da gaveta | fonte do sistema (`ui-sans-serif`) | IBM Plex Sans / Mono (`--font-sans`, `--font-mono`) | **corrigido neste PR** |
| Coluna "Ação": tamanho do texto | 12,5 px | 11 px | aberto |
| Coluna "Compra": cor | herda a da linha | cor própria | aberto |
| Coluna "Ação": cor | cor própria | herda a da linha | aberto (comparador marca como fonte, não defeito) |
| Margem lateral da página | 20 px | 24 px | a classificar |
| Espaço acima do título | 12 px | 36 px | a classificar |
| Abas Painel · Pedidos · Fornecedores | não existem | existem | falta construir |
| Gaveta: forma | 480 px ao lado da lista, sem sombra | 560 px por cima da lista, com sombra | aberto (comportamento) |
| Gaveta: abas | 5, sem "Qualidade" | 6 | falta construir |
| Gaveta: seções do Resumo | 3, sem "Observações" | 4 | falta construir |
| Gaveta: botão fechar | 22 × 26 px, sem borda, ícone 15 px | 28 × 28 px, borda 1 px, cantos 6 px, ícone 13 px | aberto |
| Gaveta: título | quebra em 2 linhas (43 px) | 1 linha (22 px) | aberto |
| Gaveta: botão do rodapé | 26 px | 24 px | mantido: decisão [W] de 04/12 (botão pequeno do DS) |

**Causa da fonte:** `resources/css/cowork-compras-bundle.css` fixava
`font: 13px/1.45 ui-sans-serif, system-ui, …` e `--cmp-mono` com a fonte mono do sistema; o
protótipo usa os tokens do DS. Este PR troca as duas declarações pelos tokens.

**Verificação antes do PR:** a regra nova foi injetada na página de produção e medida de novo. O
título, a tabela e as abas da gaveta passaram a resolver IBM Plex Sans; o número da compra e o total,
IBM Plex Mono. O comparador caiu de 8 para 1 diferença de fonte por tema na gaveta, e a que sobrou é do
seletor (mede a caixa do total; o número dentro dela já é mono).

**Não coberto:** o menu lateral (papéis do shell não declarados), as abas Itens, Qualidade,
Documentos, Pagamentos e Histórico da gaveta, a largura 1366 e as diferenças de tamanho que acompanham
o dado (número de linhas, textos diferentes).
