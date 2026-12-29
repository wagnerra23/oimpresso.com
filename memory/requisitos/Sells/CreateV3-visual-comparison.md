---
id: requisitos-sells-createv3-visual-comparison
title: "Comparacao design x producao — Sells/CreateV3"
module: Sells
tela: Sells/CreateV3
owner: W
status: rascunho
last_validated: "2026-12-17"
---

# Comparacao design x producao — `Sells/CreateV3`

> **Ancora computada, nao escolhida no olho** — `related_prototype` do
> [`CreateV3.charter.md`](../../../resources/js/Pages/Sells/CreateV3.charter.md) declara
> `prototipo-ui/cowork/Wagner/venda-v3.jsx` (seção `sells-create.jsx`) _(repontado 2026-10-07 por decisão [W] para a cópia do [W]: ela recebeu o conteúdo da do Felipe — busca de cliente sem acento e por dígito, CST, parcelas — e mantém a placa do total escura no tema escuro; a referência anterior era `prototipo-ui/cowork/Felipe/venda-v3.jsx`)_, e o drawer de item mora na seção
> `sells-item-detail.jsx` do mesmo arquivo. _(repontado 2026-09-21 — o espelho do Felipe passou a ser o pacote "Produto Unificado V2", onde a Venda V3 veio num arquivo só: `venda-v3.jsx`, seção `sells-create.jsx`, exporta `window.VendaV3Create`. A âncora anterior `venda-v3/sells-create.jsx` segue no histórico em [bdf6d07e3](https://github.com/wagnerra23/oimpresso.com/blob/bdf6d07e3/prototipo-ui/cowork/Felipe/venda-v3/sells-create.jsx); dono: `resources/js/Pages/Sells/CreateV3.charter.md`)_
>
> Primeiro registro desta tela. Medido em **2026-08-27**, depois de o [W] comparar a tela
> com o protótipo e apontar as diferenças aba a aba.

## O que este documento NAO e

Nao e veredito de pixel. A dimensao **D6 (CSS computado / render pareado)** do
[PROTOCOLO-COMPARACAO-RUNTIME](../_DesignSystem/PROTOCOLO-COMPARACAO-RUNTIME.md) **nao foi
medida**, e a razao e concreta e verificavel: **o prototipo nao renderiza**. A camada 0 do
Design System nao veio no handoff (`_ds/colors_and_type.css`, `styles.css`, `_ds_bundle.js`
ausentes — o charter ja registra isso na errata de 2026-08-10), e servido em `127.0.0.1` o
entry abre em **tela branca** (`#root` vazio, `window.I` undefined). Sem render do lado do
prototipo nao ha onde injetar a sonda `design-diff.mjs --probe`, e medir **um lado so nao e
comparar**.

Ate destravar isso, o que segue e **comparacao ESTRUTURAL**, campo a campo, contada dos dois
codigos-fonte. Dizer isso importa porque muda o que a prova vale.

## O que ja FECHOU (com PR e recibo)

| Item | Estado | PR |
|---|---|---|
| Colunas configuraveis chegam ao grid | ✅ em producao | [#6313](https://github.com/wagnerra23/oimpresso.com/pull/6313) |
| Fechamento MOSTRA as parcelas geradas | ✅ em producao | [#6349](https://github.com/wagnerra23/oimpresso.com/pull/6349) |
| Aba **Tributacao** igual a ancora | ✅ em producao | [#6351](https://github.com/wagnerra23/oimpresso.com/pull/6351) |

Dois achados colhidos no caminho, os dois **ja em producao antes de alguem ver**:

- **Vencimento exibido um dia antes** (`#6349`). `diaZero` fazia `new Date('2026-08-27')`, e a
  ES manda parsear data-only como **UTC** — em `America/Sao_Paulo` vira `2026-08-26 21:00` e o
  `setHours(0,0,0,0)` grampeia no dia 26. Controle por mutacao: `2026-01-01` exibia
  **31/12/2025** (mes E ano fiscal errados). Tres consumidores reais, todos no `ParcelasDrawer`.
  O CI roda em **UTC** e nunca veria.
- **A aba Tributacao afirmava** *"os valores por imposto sao calculados no servidor na emissao"*
  enquanto a ancora **mostra** os valores. A frase saiu junto com o calculo (`#6351`).

## O que FALTA, por aba

> Excluidas desta lista: **Tributacao** (fechada no `#6351`) e **Geral** (adiantada em relacao
> a ancora — decisao [W] 2026-08-27).

### 1. Observacao — **o mais grave**

| Ancora | Producao |
|---|---|
| **duas** textareas: *"Observacao geral do produto (sai no documento do cliente)"* e *"Observacao interna (nao sai no documento)"* | **uma** so, rotulada *"sai na OS e no documento"* |

A ancora separa as duas **de proposito** e diz por que: unificar foi o que gerou a reclamacao
de **vazamento de nota interna no documento do cliente (CU-SELL-12)**. Producao tem hoje
exatamente o campo unico que causou o problema — quem escrever *"cliente reclamou da cor na
ultima compra"* manda isso pro PDF/NF-e.

**E defeito com causa documentada, nao lacuna de porte.**

### 2. Preco — falta o controle de alcada inteiro

| Ancora | Producao |
|---|---|
| Preco de tabela (ro) · **Menor preco permitido** (ro) · Preco nesta venda (editavel) | Valor unitario · Desconto % · Acrescimo % · Base — todos **read-only** |
| **faixa de alcada**: pill `preco liberado` / `precisa liberacao` + quanto falta/sobra em R$ | — |
| **Desconto sobre a tabela** em % | — |
| nota: custo/markup/margem **nao aparecem pro vendedor** | — |

A aba nao sabe dizer se o preco esta dentro da alcada. E o mecanismo que impede fechar abaixo
do minimo sem supervisor. ⚠️ **Territorio Tier 0 — VALOR** (a REGRA MESTRE nomeia preco e
desconto): exige prova por dois caminhos + tabela antes→depois antes de mergear.

### 3. Producao — 10 campos viraram 3

| Ancora | Producao |
|---|---|
| Em producao · Tipo de impressao · **Acabamento (select, 5 opcoes)** · Local de aplicacao · **Equipamento/setor** · **Prioridade** · **Requisitar do estoque** · **Prazo da equipe** · **Prazo da etapa** | Local · Tipo de impressao · Acabamento **como texto livre** |
| textarea **"Observacao de producao (vai na OP, nao sai no documento do cliente)"** | — |
| secao **"Arquivo de arte"** (caminho na rede + botao Anexar) | — |

⚠️ O "Acabamento" de producao e `<Texto>` com `onChange={() => {}}` — **nao guarda o que se
digita**. Campo que aceita entrada e descarta e pior que campo ausente: parece funcionar.

### 4. Fluxo — read-only

| Ancora | Producao |
|---|---|
| tabela + **remover etapa** · **Adicionar etapa** (modal: etapa/setor/responsavel/previsao) · **Aplicar fluxo padrao do produto** | tabela **estatica** de 4 etapas fixas no codigo (`ETAPAS_PADRAO`) |
| **EmptyState** quando nao ha etapas | — |

### 5. Anexos

| Ancora | Producao |
|---|---|
| dropzone + **Escolher arquivo** + **tabela dos anexos** (arquivo · tipo · enviado · Baixar) | caixa vazia declarando que upload nao faz parte do porte |

## Ordem proposta

Do que doi mais pro que doi menos: **Observacao** (defeito com causa documentada) →
**Preco** (controle de alcada · Tier 0) → **Producao** (campos + arquivo de arte) →
**Fluxo** (edicao) → **Anexos**.

Observacao e Preco sao pequenos e independentes — cabem em dois PRs curtos. Producao e Fluxo
sao maiores.

## Residuo honesto

- **D6 segue nao medida** e vai seguir enquanto a camada 0 do DS nao existir no repo. Isso e
  conflito conhecido e ja registrado no charter; nao se resolve nesta tela.
- A comparacao acima e de **campo**, nao de layout: espacamento, tipografia e cor dos blocos
  novos nao foram comparados com a ancora, porque nao ha render dos dois lados.
- A tela **nao grava** (UC-V302). Nada do que falta aqui chega ao banco hoje — o que muda o
  risco de cada item, nao a sua existencia.

## Aplicado — 2026-08-27

Quatro das cinco divergencias foram fechadas em `_components/v3/ItemDetalhe.tsx` (+199 linhas):

| Aba | O que entrou |
|---|---|
| **Observacao** | as **duas** areas da ancora — geral (sai no documento) e interna (nao sai). Antes era uma so, e o rotulo dizia que ela saia no documento: a que sumia era a interna |
| **Producao** | as 2 secoes (`Instrucoes de producao` · `Arquivo de arte`) e os 7 campos que faltavam — em producao · acabamento · equipamento/setor · prioridade · requisitar do estoque · prazo da equipe · prazo da etapa — mais a observacao de producao |
| **Fluxo** | titulo de secao, **6a coluna** (remover etapa), `EmptyState` e `Aplicar fluxo padrao do produto` |
| **Anexos** | a tabela da ancora (arquivo · tipo · enviado · acao), sob o aviso que ja existia |

Mais os **contadores** no rotulo das abas (`Fluxo` = etapas, `Anexos` = 2), que a ancora tem e o
porte nao trouxe.

### O que ficou de fora, e por que

- **Preco** — nao entra nesta leva. E o controle de alcada (`menor preco permitido`), e mexer
  nele cai na REGRA MESTRE de valor: dois caminhos de prova e o antes→depois apresentado antes
  do merge. Decisao de [W]/[L], nao consequencia deste PR.
- **`Adicionar etapa`** (Fluxo) e **`Anexar arquivo`** (Producao) — a ancora tem os dois; o
  primeiro abre um modal de 4 campos, o segundo grava arquivo. Nenhum dos dois entra como botao
  inerte: botao que promete e nao entrega e pior que botao ausente (charter, Goals).
- **D6 / layout** — segue nao medida, pela mesma razao ja registrada acima: nao ha render dos
  dois lados. O que este PR fecha e **campo e secao**, nao espacamento nem cor.

## Medido em 2026-11-24 — gavetas, design e funções

Pedido do time em 2026-11-24: conferir todas as gavetas, o design e as funções da Nova venda
contra o protótipo, para a tela funcionar até 27/11.

**Como foi medido.** O protótipo agora renderiza. Servindo a raiz do repositório,
`prototipo-ui/cowork/Wagner/oimpresso.com.html` resolve as 335 referências locais e o Design
System por `../../design-system/`. A ressalva de 2026-08-27 acima ("o protótipo não renderiza")
era verdade naquele dia e caducou. Os dois lados foram lidos pelo DOM, com texto, rótulos e
botões de cada bloco e de cada gaveta: a produção em `oimpresso.com` (empresa 1, gravação ligada)
e o protótipo em `VendaV3Create`, os dois no tema escuro.

**D6 (CSS computado) segue não medida.** A sonda `design-diff.mjs --probe` precisa do mapa de
papéis desta tela (`__DD_ROLES`), que ainda não existe. O que segue é estrutura e texto, não
espaçamento nem cor.

### O que a gravação recusa hoje

Com a gravação ligada, a tela oferece estes quatro e o `gravacao-dominio.ts` recusa no "Gravar",
com motivo (UC-V381). É o que mais pesa para a tela funcionar:

| Oferecido na tela | O que a gravação responde |
|---|---|
| Parcelar… | "O plano de parcelas ainda não é gravado" |
| + PIX, + Boleto | "PIX ainda não é gravado — use Dinheiro ou Cartão" |
| Acréscimo | "Acréscimo ainda não é gravado" |
| Beneficiário na gaveta de comissão | "A comissão por beneficiário ainda não é gravada" |

Os quatro mexem em valor (REGRA MESTRE): dupla prova, antes→depois e aprovação [W] antes do merge.

Gravando, a comissão também tem duas portas: o seletor "Comissionado" do rodapé, que grava
(UC-V395), e a gaveta de comissão, que é recusada. Unificar as duas é decisão [W].

### Por bloco

| Bloco | O que o protótipo tem e a produção não | Veredito |
|---|---|---|
| Topo | botão "Voltar para Vendas · esc" | DÍVIDA A FECHAR |
| Numeração das seções | protótipo: 1 Cliente · 2 Itens · 3 Fechamento; produção: 1 Cliente · 2 Itens · 3 Entrega e frete · 4 Observações e produção, e o Fechamento sem número | DÍVIDA A FECHAR |
| Cliente | local da venda, data da venda, pedido de venda vinculado, campos personalizados, venda de reparo | BACKLOG (protótipo em #10207, #10215) |
| Itens | "Consultar produto… F3": consulta em tabela com SKU, EAN, código de fábrica, categoria, tipo, unidade, tabela e estoque | DÍVIDA A FECHAR |
| Entrega e frete | transportadora, veículo, volumes, remessa, entregador, previsão, rastreio e endereço de entrega | gravando, a tela avisa que não grava (UC-V405); gravar é BACKLOG (protótipo em #10209) |
| Fiscal do pedido | natureza da operação, esquema de numeração, nº da fatura, imposto do pedido, informações complementares da NF-e, venda para exportação | BACKLOG (protótipo em #10207 e "Permissões e configurações") |
| Observações e produção | "Abrir OS de produção" e "Documentos da venda · Anexar arquivo" | BACKLOG (protótipo em #10209) |
| Fechamento | cupom, resgatar pontos, despesas da venda, sinal %, + Maquininha, adiantamento | BACKLOG (protótipo em #10209, #10213, #10214; pontos em "Configurações do business") |
| Pagamento | a nota sobre `payment_status=due` (no protótipo, só no modo de anotação) | FECHADO no #11402 |
| Comissão · resumo | "Comissão da venda" com total e percentual, um selo por beneficiário, o gatilho e "Configurar comissão" | FECHADO no #11402 |
| Comissão · gaveta | título "Comissão desta venda"; bruto, líquido e margem no topo; beneficiário por tipo em 4 botões; liberação por parcela recebida; ciclo de apuração (provisionada · aprovada · paga); nota de estorno; rodapé só com "Fechar" (a produção tem "Confirmar comissão") | DÍVIDA A FECHAR na forma; gravar o beneficiário é BACKLOG |
| Parcelas | condição com código e nome ("18 — PIX") | FECHADO no #11402 |
| Parcelas | "Tipo de pagamento" no gerador; valor e tipo editáveis na própria linha; "Soma das parcelas" com "Jogar o resto na última" | DÍVIDA A FECHAR |
| Detalhe do item | 7 abas: Geral, Produção, Fluxo, Tributação, Preço, Anexos e Observação | gravando (medido em prod 2026-12-22): Geral, Produção e Observação (UC-V433) + Tributação só leitura do cadastro (UC-V407, a partir deste PR). Fluxo, Preço e Anexos: BACKLOG, sem onde gravar |
| Situação | gravando, a produção diz só "Não gravada"; o protótipo lista as 8 etapas do fluxo | DÍVIDA A FECHAR: mostrar as etapas do modelo de fluxo da empresa |
| Rodapé | "Descartar", "Salvar rascunho", "Tipo de documento" (Venda · Cotação · Proforma), "Bonificação", "Finalizar venda", "A venda nasce em …" e "Rascunho salvo às …"; a produção tem "Salvar como orçamento", "Comissionado" e "Gravar venda" | rótulos: DÍVIDA A FECHAR; rascunho, proforma e bonificação: BACKLOG (protótipo em #10206, #10213) |
| Colunas do grid | o catálogo do protótipo tem 31 colunas (Seq., Cód. produto, Tipo, Qtd. peças, Comprimento, Fórmula, R$ tabela, R$ desconto, R$ outros, CEST, Em produção, Obs. da produção, Local de estoque…); a produção tem 30, com nomes e grupos diferentes, reordena por ‹ › e confirma por "Aplicar" | DÍVIDA A FECHAR |
| Consulta de cliente | mesma estrutura; a produção pede 2 letras antes de listar | IGUAL na forma (a lista vem do cadastro) |

> **Errata 2026-11-26.** A tabela acima é a medição de 2026-11-24 e fica como estava. Sete linhas
> envelheceram no mesmo dia, com as levas de forma mergeadas depois da medição (conferido no código):
>
> | Linha | Fechado por | O que mudou |
> |---|---|---|
> | Topo | [#11425](https://github.com/wagnerra23/oimpresso.com/pull/11425) | `PageHeader` padrão. O "Voltar para Vendas · esc" **não se aplica** a `/sells/create-v3`: no protótipo ele só aparece na rota `venda-nova` (aberta por "Adicionar venda"); a medição usou a rota errada (UC-V410) |
> | Numeração das seções | [#11425](https://github.com/wagnerra23/oimpresso.com/pull/11425) | 1 Cliente · 2 Itens · 3 Fechamento; Entrega e Observações sem número (UC-V410) |
> | Itens | [#11433](https://github.com/wagnerra23/oimpresso.com/pull/11433) | "Consultar produto… F3" (`_components/v3/ConsultaProduto.tsx`, UC-V412). Gravando, EAN, código de fábrica e categoria saem com travessão (dívida declarada no UC-V412) |
> | Entrega e frete | [#11443](https://github.com/wagnerra23/oimpresso.com/pull/11443) | gravando, grava frete por conta, transportadora, placa/UF, volumes, remessa e endereço de entrega (UC-V413). Renavam, ANTT, modalidade, UF de destino, marca, coleta e previsão seguem sem coluna |
> | Comissão · gaveta | [#11431](https://github.com/wagnerra23/oimpresso.com/pull/11431) | título "Comissão desta venda", bruto/líquido/margem no topo, um botão por tipo de beneficiário, rodapé com o total e só "Fechar" (UC-V411). Liberação por parcela, ciclo de apuração e nota de estorno ficam fora (REGRA MESTRE); gravar o beneficiário segue BACKLOG |
> | Situação | [#11439](https://github.com/wagnerra23/oimpresso.com/pull/11439) | gravando, lista as etapas do processo `venda_com_producao` em que a V3 entra (`SellsV3Controller::etapasDaVenda`, UC-V414), não o modelo de `/fluxos`; fazer a V3 seguir o modelo é BACKLOG |
> | Colunas do grid | [#11444](https://github.com/wagnerra23/oimpresso.com/pull/11444) | as colunas presentes nos dois lados têm o nome e o grupo do protótipo. Colunas só do protótipo, as três de valor (R$ tabela, R$ desconto, R$ outros) e as só da produção seguem abertas |
>
> **Rodapé:** só o rótulo do botão da venda final mudou ("Gravar venda" → "Finalizar venda", #11425). Os
> demais rótulos e o rascunho, a proforma e a bonificação seguem como na tabela.

### O que este registro não cobre

- **D6** (espaçamento, tipografia e cor), pela razão acima.
- **D1** (rede): nenhuma ação desta tela foi medida por `read_network_requests`, além da busca de
  produto (`/products/list`, 200).
- Gravar de verdade em produção: nada foi gravado nesta medição.

## Medido em 2026-12-17 — CSS de tudo, temas escuro e claro

**Como foi medido.** Primeira medição de CSS (D6) desta tela inteira. Mesma sonda
(`design-diff.mjs --probe --min --partes`) nos dois lados, 1280×800, nos **dois temas** com as três
marcas, duas leituras com 1,2 s de intervalo e repetição enquanto houvesse transição. **12 vistas ×
2 temas = 24 pares**, todos com saúde ok (DOM estável, sem transição), cada arquivo conferido pelo
recibo `fnv` da sonda. Protótipo servido do `main` de 2026-12-17 (`0cea005eba`); produção em
`oimpresso.com`, empresa 1, com **1 item** lançado e parcelas e um beneficiário de comissão
montados só na tela. **Nada foi gravado.** Papéis pareados pelo **mesmo nome** e por **rótulo**
(campo "Largura" com "Largura"), nunca pelo primeiro elemento de cada lado.

Vistas medidas: a página com item na tabela · janela **Lançar** (produto em m²) · gaveta
**Detalhes do item** (o botão "Impostos" abre a mesma gaveta) · **Consulta de clientes** (F2) ·
**Consulta de produtos** (F3) · **Colunas do grid** · **Financeiro da venda — parcelas** ·
**Comissão desta venda** · **Situação** aberta · seções **Entrega e frete**, **Observações e
produção** e **Cliente** com "Detalhes do destinatário" abertos.

**D1 (rede):** busca de produto e de cliente fazem só `GET` parcial, sem recarregar. IGUAL.

### Causas comuns (um conserto resolve várias vistas)

| # | Causa | Produção | Protótipo | Onde aparece | Veredito |
|---|---|---|---|---|---|
| C1 | **Botão** (`Components/ui/button.tsx` × `design-system/components/Button`) | `sm` 32 px / 14 px / raio 6 / `0 12px`; `default` 36 px / 14 px / `8px 16px`; secundário com fundo translúcido e sombra; principal sem borda, peso 500 | `sm` 26 / 12 / raio 8 / `0 10px`; `default` 30 / 12,5 / `0 12px`; secundário com fundo `surface` sólido, sem sombra; principal com borda 1 px, peso 600 | página (F2, F3, Configurar comissão), Lançar, Detalhes do item, consultas, parcelas, comissão | DÍVIDA A FECHAR — decisão de DS (atinge o app inteiro) |
| C2 | **Casca de janela e gaveta** | `padding 24`, `gap 16` (grid), fundo = fundo da página (`L 0.26`), sombra `shadow-lg` | `padding 20`, sem `gap` (flex), fundo `surface` (`L 0.30`), sombra `0 24px 60px -12px` | as 8 janelas/gavetas | DÍVIDA A FECHAR |
| C3 | **Título de janela** | 15 a 18 px, sem espaçamento de letra, sem margem | 17 px, `letter-spacing -0.17px`, margem inferior 6 | as 8 janelas/gavetas | DÍVIDA A FECHAR |
| C4 | **Campos** | raio 6; campos de medida (Lançar) e "Frete por conta" **sem borda** dentro de uma caixa, 18 px de altura | raio 8; campo com borda própria, 34 px, prefixo dentro (`padding-left 30`) | página, Lançar, entrega, observações, parcelas, cliente | DÍVIDA A FECHAR |
| C5 | **Cor do texto secundário e de título** (tokens) | escuro: secundário `L0.74 h240`, título `L0.965 h240`; claro: secundário `L0.535 h90`, borda `L0.92` | escuro: `L0.72 h90` e `L0.94 h90`; claro: `L0.50 h80`, borda `L0.90` | quase todas as vistas | DÍVIDA A FECHAR |
| C6 | **Cabeçalho de tabela nas janelas** | 11 px / 500 / `0.275px`, sem fundo, sem borda inferior | 10 a 10,5 px / 600 / `0.5px`, fundo `L0.23` (claro `L0.965`), borda inferior | consultas F2 e F3, parcelas | DÍVIDA A FECHAR |

### Por vista

| Vista | O que difere (além das causas comuns) | Veredito |
|---|---|---|
| Página | **Finalizar venda** com contorno (escuro e claro) × primário violeta cheio | DÍVIDA A FECHAR |
| Página | **Colunas (6)…** link sublinhado × botão `sm` | DÍVIDA A FECHAR |
| Página | células numéricas da tabela (Quant., R$ valor, Desc. %, Acrésc. %) alinhadas à **esquerda** × à **direita** | DÍVIDA A FECHAR |
| Página | pílula "1 item": 20 px, mono 10,5 px/600 × texto 11,5 px/400 sem pílula | DÍVIDA A FECHAR |
| Página | **Parcelar…**: violeta × salmão (escuro `L0.85 h31`, claro `L0.35 h25`) | A DECIDIR — o salmão vem do `color-mix(in oklch, accent, text)` do protótipo |
| Página | "Detalhes do destinatário": link violeta sem ícone × rosado (`h354`) com ícone | DÍVIDA A FECHAR |
| Página | busca de produto 580 × 783 px | FECHADO em 2026-12-29 — o "Procurar na lista de produtos" (#11434) saiu, e a busca ocupa a linha toda como no protótipo |
| Situação | cabeçalho 45 px com borda inferior × 32 px sem borda, com ícone; etapas 12,5 × 12 px; o protótipo usa **Arial** no cabeçalho (`<button>` sem `font: inherit`) | dívida, exceto a Arial (defeito do protótipo) |
| Lançar | protótipo tem a seção **Garantia**; campos de medida e de valor (C4) | DÍVIDA A FECHAR |
| Detalhes do item | 2026-12-22: produção tem Geral, Produção, Tributação (só leitura, do cadastro) e Observação; protótipo tem as 7 abas e "Confirmar item". Faltam Fluxo, Preço e Anexos, e dentro das abas: espessura, tipo de preço, comissão por item, acabamento, prioridade, prazos, equipamento, requisição de estoque, observação de produção, arquivo de arte e observação interna | BACKLOG (sem onde gravar); Tributação editável fica fora por decisão [W] 2026-11-19 |
| Consulta de clientes | a linha da produção é **uma célula** (`colspan 6`) com um botão em grade; o protótipo tem 6 células; produção só lista após 2 letras | DÍVIDA A FECHAR (forma da linha) |
| Consulta de produtos | o protótipo tem **Novo cadastro**; pesos de coluna diferentes | DÍVIDA A FECHAR (2026-12-29: código de fábrica e categoria vêm do cadastro e o filtro por categoria entrou nos dois lados, UC-V454 a V456; o EAN segue com travessão) |
| Colunas do grid | produção: barra de ordem com ‹ › e "Restaurar padrão · Aplicar · Fechar", 900 px; protótipo: lista vertical com Subir/Descer/Tirar por coluna e "Fechar" principal, 860 px | DÍVIDA A FECHAR (estrutura) |
| Parcelas | campo com fundo `L0.19` × `L0.23`; o protótipo tem "Caixa / conta de destino" e "Tipo de pagamento" | dívida (forma); gravar os campos é BACKLOG |
| Comissão | 1000 × 880 px; beneficiário em **cartão** × em **tabela**; botões de tipo com "+" e sem ícone × com ícone | DÍVIDA A FECHAR |
| Entrega e frete | o protótipo tem Renavam, ANTT, Modalidade, UF de destino, Marca, Coleta, Entregador, Previsão e o bloco fiscal (natureza, numeração, nº da fatura, imposto, informações da NF-e, exportação) | BACKLOG (já registrado em 2026-11-24) |
| Observações | "Prazo de pagamento" é botão de lista na produção × campo no protótipo; o protótipo tem "Documentos da venda" | dívida (forma); documentos é BACKLOG |
| Cliente | o protótipo mostra mais dados no destinatário (inscrição municipal, marcadores fiscais, "Abrir cadastro completo"), local e data da venda | BACKLOG (já registrado) |
| Cartões de seção | 825 × 809 px de largura; sombra | DÍVIDA A FECHAR |

Ruído descartado pela agregação: pilha de fontes de reserva com a mesma primeira fonte; cor de
borda de elemento sem borda; raio de pílula (`3.35e+07px` × `999px`). Estado de **foco** no campo de
busca das consultas (a produção estava com foco) não conta como diferença.

### Complemento — os cinco pontos que tinham ficado de fora

Medidos no mesmo dia, com a mesma sonda, os dois temas e as duas janelas (**1280×800** e
**1366×657**): 12 vistas × 2 temas × 2 janelas = **48 pares**, todos com saúde ok e conferidos pelo
recibo. O botão de fechar agora é pareado por **posição** (canto superior direito × rodapé), os
rótulos por **texto**, e a área da página é o `<main>` dos dois lados.

| Ponto | Produção | Protótipo | Veredito |
|---|---|---|---|
| **Fechar no canto** (Item, Parcelas) | ícone de 44 px com SVG, opacidade 0,7, margem −14 | "×" de 28 px como caractere, em **Arial** (`<button>` sem `font: inherit`) | dívida no tamanho; a Arial é defeito do protótipo |
| **Fechar no canto** (Lançar, Consultas F2/F3, Colunas, Comissão) | tem | **não tem** | DÍVIDA A FECHAR (a produção sobra) |
| **Fechar no rodapé** (Lançar, Item, Consultas, Parcelas) | botão secundário 32–36 px, 14 px, raio 6, translúcido com sombra | 30 px, 12,5 px, raio 8, fundo sólido, sem sombra | DÍVIDA A FECHAR (causa C1) |
| **Fechar no rodapé** (Colunas) | **não tem** (só o do canto) | botão **principal** "Fechar" | DÍVIDA A FECHAR |
| **Fechar no rodapé** (Comissão) | botão principal, sem borda | principal com borda 1 px, peso 600 | DÍVIDA A FECHAR (C1) |
| **Rótulo "Código"** | 11 px / 500 / `0.44px`, margem inferior 4, cor `L0.72` | 10,5 px / 600 / `0.42px`, sem margem, cor `L0.67` | DÍVIDA A FECHAR |
| **Rótulos "Tipo de desconto", "Tabela aplicada"** | margem inferior 4, cor `L0.74 h240` | sem margem, cor `L0.67 h90` | DÍVIDA A FECHAR (C5) |
| **Gatilho das listas** (Tabela aplicada, Tipo de desconto, Frete por conta) | botão combobox com ícone SVG, raio 6, `padding 7px 10px` | `<select>` nativo sem ícone próprio, raio 8, `padding 7px 28px 7px 10px` | DÍVIDA A FECHAR |
| **Lista aberta** | janela própria (combobox) | lista nativa do navegador | estrutura diferente; a lista nativa é desenhada pelo sistema e não se mede por CSS |
| **Prazo de pagamento** (Observações) | texto fixo "À vista", sem controle | campo de escolha | DÍVIDA A FECHAR |
| **Margem da página** (D7) | título a 24 px da borda da área, **cartões a 16 px** (direita 383) | título e cartões a 24 px (direita 391) | DÍVIDA A FECHAR (título e cartões desalinhados 8 px) |
| **1366×657** | a barra lateral alarga (área 1106 px), os cartões ficam com 707 px; o rodapé fixo com "Finalizar venda" fica visível | mesmo comportamento (área 1106, cartões 691) | as diferenças são as mesmas de 1280; nada novo aparece |
| **Rolagem lateral** | 15 px de rolagem lateral (conteúdo 1366 em 1351 úteis) | igual | IGUAL nos dois, e é defeito dos dois |

Medido também: **Comissionado** só existe na produção (combobox), sem par no protótipo.

### O que ainda não cobre

- **Abas do Detalhes do item**: inventário de conteúdo feito em 2026-12-22 (tabela acima); a medida
  visual (sonda) das abas ainda não foi feita.
- **Lista nativa aberta** do protótipo: desenhada pelo sistema operacional, fora do alcance de CSS.
- **Outras empresas**: só a empresa 1 (a 4 é proibida em teste). **Ações que gravam**: nenhuma.

## Aplicado em 2026-12-17 — o que não mexe no Design System

Pedido do [L]: igualar na V3 o que se resolve dentro de `CreateV3.tsx` e `_components/v3/`, com os
componentes e variantes que já existem, e listar o que depende do DS. Conferido num preview local
(harness fora do git) e por 31 arquivos de teste de JS da V3, todos verdes.

| O que mudou | Antes | Agora (âncora) |
|---|---|---|
| Finalizar venda | contorno | principal; com a gravação ligada, "Salvar como orçamento" passa a contorno (um só principal) |
| Colunas | link sublinhado "Colunas (6)…", depois de Consultar produto | botão pequeno "Colunas (6)", antes de Consultar produto |
| Contagem de itens | pílula "1 item" à direita | número em mono 600 11,5 px ao lado de "Itens" |
| Margem da tela | cartões a 16 px, título a 24 px | os dois a 24 px |
| Situação | cabeçalho 45 px com borda, selo de estado | 32 px sem borda: ponto de tom · rótulo · etapa em negrito · posição · seta; etapas em 12 px |
| Detalhes do destinatário | seta como caractere "▾" | ícone `ChevronDown` 14 px |
| × no canto | Lançar, consultas F2/F3 e Comissão tinham | sem × (o rodapé tem Fechar/Cancelar) |
| Larguras | Comissão 1000 px, Colunas 900 px | 880 px e 860 px |
| Cabeçalho das tabelas das janelas | 11 px/500, fundo translúcido, sem borda | 10 px (consultas) e 10,5 px (parcelas, detalhe do item), 600, `.05em`, fundo `muted`, borda inferior; linhas das consultas em 12 px |

### Pendente por divergência com o Design System

Cada item exige mudar componente compartilhado ou token, o que o charter proíbe nesta tela
(o `Create.tsx` da ROTA LIVRE importa os mesmos componentes). Decisão de DS, não da V3.

| # | Onde | Produção (DS atual) | Protótipo |
|---|---|---|---|
| D1 | Botão (`Components/ui/button.tsx`) | `sm` 32 px/14 px, `default` 36 px, raio 6, principal peso 500 sem borda, secundário translúcido com sombra | `sm` 26/12, `default` 30/12,5, raio 8, principal 600 com borda 1 px, secundário sólido sem sombra |
| D2 | Casca de janela e gaveta (`dialog.tsx`, `sheet.tsx`) | `padding 24`, `gap 16`, fundo da página, `shadow-lg` | `padding 20`, sem `gap`, fundo `surface`, sombra `0 24px 60px -12px` |
| D3 | Título de janela (`DialogTitle`) | 15 a 18 px, sem espaçamento de letra | 17 px, `-0.17px`, margem inferior 6 |
| D4 | Campo (`Input`) | raio 6; campos compostos (medidas, "Frete por conta") sem borda própria; fundo do campo nas parcelas `L0.19` | raio 8; borda própria, 34 px; fundo `L0.23` |
| D5 | Tokens de texto e borda | secundário `L0.74 h240`, título `L0.965 h240`; claro `L0.535`, borda `L0.92` | `L0.72 h90`, `L0.94 h90`; claro `L0.50`, borda `L0.90` |
| D6 | Rótulo do campo do DS ("Código") | 11 px/500, `0.44px`, margem 4 | 10,5 px/600, `0.42px`, sem margem |
| D7 | Gatilho de lista (combobox do DS) | botão com ícone SVG, raio 6 | `<select>` nativo, raio 8, espaço da seta à direita |
| D8 | × do canto da gaveta (`Sheet`): Detalhes do item e Parcelas | ícone de 44 px, opacidade 0,7 | "×" de 28 px (em Arial no protótipo, defeito dele) |
| D9 | Sombra do cartão | `--shadow-soft` só existe no tema claro | o tema escuro também tem |
| D10 | Shell | 15 px de rolagem lateral em 1366 px | igual (defeito dos dois) |

**A decidir (cor vinda de `color-mix` no protótipo):** "Parcelar…" salmão e "Detalhes do
destinatário" rosado, em vez de violeta. Parecem efeito colateral da mistura de matiz, não intenção.

### Não é DS, mas não entrou nesta onda

| Item | Por quê |
|---|---|
| Colunas: lista vertical com Subir/Descer/Tirar por coluna e "Fechar" no rodapé | é troca de estrutura da janela (hoje: barra de ordem com ‹ › e lista de caixas). A escolha já vale na hora nos dois lados; o "Aplicar" da produção só fecha a janela. O × do canto fica enquanto não houver Fechar no rodapé |
| Comissão: botões de tipo com ícone `Plus` (sem o "+" no texto) e "Remover" como botão de texto | o nome acessível muda ("+ Funcionário" → "Funcionário") e os testes UC-V411 procuram o nome antigo. A tabela "Parcela · Vencimento · Valor · Comissão · Situação" do protótipo é a comissão por parcela, fora por ser valor (REGRA MESTRE, #11431) |
| Consulta de clientes: linha em 6 células | hoje a linha é um botão, que dá o acesso por teclado; a forma pode igualar mantendo o botão |
| Consulta de produtos: "Novo cadastro" | funcionalidade nova |
| Observações: "Prazo de pagamento" como campo | mexe no vencimento das parcelas (valor) |
| Lançar: Garantia · Parcelas: conta de destino e tipo de pagamento · Detalhes do item (7 abas) · campos de entrega e do cliente | backlog já registrado acima |
| Células numéricas da tabela | a diferença medida é só na célula; o campo dentro já está à direita, sem efeito visível |

> **Errata 2026-12-17.** Na tabela "Por vista" da medição de hoje, a linha da Comissão diz
> "beneficiário em **cartão** × em **tabela**". Está errado: no protótipo o beneficiário também é um
> cartão (Quem · Base de cálculo · Regra · Valor). A linha de tabela que a sonda pareou é a da
> comissão por parcela (Parcela · Vencimento · Valor · Comissão · Situação), que fica fora por ser
> valor. A linha medida fica como estava; vale esta correção.

### Aplicado — segunda leva (2026-12-17, decisão [L])

| O que | Antes | Agora (âncora) |
|---|---|---|
| Janela Colunas | barra de ordem com ‹ › e lista de caixas; rodapé "Restaurar padrão · Aplicar"; × no canto | "Colunas do grid de itens": à esquerda as colunas no grid, na ordem, com Subir · Descer · Tirar; à direita as disponíveis por grupo, com "usar"; rodapé com a contagem, "Restaurar padrão" e "Fechar"; nota de ações e impostos; sem × |
| Consulta de clientes | uma célula por linha, com um botão em grade de larguras fixas (não alinhava com o cabeçalho) | 6 células alinhadas ao cabeçalho, densidade do DataGrid do DS (`9px 10px`, nome 600/12,5 px, subtítulo 11 px); o código é um botão esticado sobre a linha, então clique e Tab + Enter seguem funcionando |
| Comissão · botões de tipo | "+ Funcionário" com o "+" escrito; remover era um "×" | ícone `Plus` + nome ("Funcionário"); "Remover" como botão de texto |

Prova: `tests/js/sells-v3-colunas-modal-forma.test.tsx` (novo, UC-V367) e os UC-V411 com os nomes
novos; 32 arquivos de teste de JS da V3 verdes; conferido no preview local (a linha inteira da
consulta cai no botão; a janela Colunas tem 860 px e nenhum × no canto).

A tabela "Liberação por parcela recebida" (Parcela · Vencimento · Valor · Comissão · Situação)
segue fora: no protótipo ela aparece na gaveta de Comissão quando o gatilho é "A cada parcela
recebida" e a venda tem parcelas (`venda-v3.jsx`, `ComissaoGaveta`, linha ~956), e rateia a
comissão por parcela — cálculo de valor (REGRA MESTRE).
