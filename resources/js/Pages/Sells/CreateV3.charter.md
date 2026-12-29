---
page: /sells/create-v3
component: resources/js/Pages/Sells/CreateV3.tsx
related_visual_comparison: memory/requisitos/Sells/CreateV3-visual-comparison.md
owner: luiz
status: draft
last_validated: "2026-08-27"
parent_module: Sells
related_us: [US-SELL-058]
related_adrs: [253, 104, 93, 62]
related_prototype: prototipo-ui/cowork/Wagner/venda-v3.jsx (VendaV3Create)
tier: C
charter_version: 2
---

# Page Charter — /sells/create-v3

> **Status:** draft — grava venda onde a flag `useV3SellsGravar` está ligada (sem ela, só mostra); `/sells/{id}/edit-v3` grava sem flag. Os trechos abaixo que dizem "não grava" são de 2026-08. Dono: **[L] Luiz**, que assumiu o cadastro de venda em 2026-08-06.
> Irmão: [`CreateV3.casos.md`](CreateV3.casos.md) (contrato) · RUNBOOK: [`RUNBOOK-create-v3.md`](../../../../memory/requisitos/Sells/RUNBOOK-create-v3.md) (F1 PLAN).

---

## Mission

Ensaiar o redesenho do cadastro de venda **sem tocar na tela que o cliente opera**.

> **Destino — decisão [W] 2026-10-30, textual: *"Sim, absorve as duas"*.** A V3 vai substituir a `Sells/Create.tsx` e a `Sells/Edit.tsx`. Primeiro o protótipo ganha o que a produção faz (FSM real, cabeçalho, itens, fechamento, edição); depois o código; a troca segue o MWART F5. Até lá, tudo abaixo continua valendo: a tela não toca a tela viva, e só grava com a flag `useV3SellsGravar` ligada, pelos stores de produção (ver o Non-Goal "Não grava").
>
> **Exceção, só com a flag `useV3SellsGravar` ligada (desligada por padrão; ligar é decisão [W]):** a tela grava venda nova pelo store que já existe (`POST /pos`, o mesmo do `Create.tsx`) — UC-V380/V382. Continua sem tocar a tela viva: nenhum arquivo do `Create.tsx` muda (UC-V303) e o controller da V3 segue sem rota de escrita (UC-V302). A declaração do [L] de 2026-08-31 (estoque e financeiro bloqueados, ligação depois) está levada ao [W] no PR que trouxe a flag.

A tela viva é `Sells/Create.tsx` (`/pos/create`), e quem a usa é a **ROTA LIVRE** (`business_id=4` — Larissa dona, Guilherme retaguarda), 99% do volume de vendas. Restrição de negócio declarada por [L] em 2026-08-06, textual:

> *"Tela do Guilherme e da Larissa não pode ser alterada de forma alguma, se não eles quebram contrato e perdemos dinheiro."*

**A feature flag não protege.** Medido em `origin/main`: `FeatureFlagService::$fallbackDefaults['useV2SellsCreate'] = true` desde 2026-05-27 (*"Wagner: ative para todos pronto"*). A V2 React está ligada por padrão pra todos — editar `Create.tsx` e deployar atinge o cliente direto. Daí **arquivo novo + rota nova**, e não branch de flag.

---

## Goals — o que a tela faz

> Atualizado em 2026-08-10 com o porte do handoff `design_handoff_cadastro_venda`
> (a v1 descrevia o scaffold de 280 linhas que shipou no [#5356](https://github.com/wagnerra23/oimpresso.com/pull/5356)).

- `AppShellV2` como layout persistente (mesma convenção de `Sells/Create.tsx`).
- Faixa âmbar permanente no topo: quem abrir por engano sabe em 1 segundo que não é produção.
- **Topo = `PageHeader`** ("Nova venda" + subtítulo), sem selo "V3" e sem botão de voltar nesta rota (`/sells/create-v3` = rota `venda-v3` do protótipo, que não passa `onVoltar`) — UC-V410.
- **3 passos numerados, como a âncora:** 1 Cliente · 2 Itens · 3 Fechamento. "Entrega e frete" e "Observações e produção" são gavetas, sem número — UC-V410. _(Até 2026-11-24 esta linha dizia "4 passos numerados — 1 Cliente · 2 Itens · 3 Entrega e frete · 4 Observações e produção — espelhando a âncora"; a âncora `venda-v3.jsx` nunca numerou as gavetas.)_
- **Coluna direita de fechamento**: Tabela de preço · Fechamento (plate escuro com o total, único bloco de peso visual) · Pagamento · Comissão · Situação (FSM) · finalizador *sticky*.
- **Campos da busca de produto escolhidos pelo operador** (`@/Components/shared/CamposDaBusca`, pedido do [W] em 2026-12-29): nome, SKU, EAN, lote e os campos personalizados com o nome que a empresa deu, guardados no navegador e valendo também nas outras telas de venda — UC-V456.
- Grid de itens **editável** (quantidade, valor, desconto %, acréscimo %) com alerta de linha inválida e coluna de Ações fixa.
- **Colunas do grid configuráveis** (`_components/v3/ColunasModal.tsx` + `colunas-dominio.ts`, onda 6): o operador escolhe quais das 30 colunas do catálogo aparecem e em que ordem, e a preferência **chega no cabeçalho e nas células** — provado por render em `tests/js/colunas-grid.test.tsx` (UC-V367). Coluna cujo dado a linha ainda não carrega mostra travessão (UC-V368); são **18 das 30** hoje, e a dívida está declarada no `casos.md`. Colunas fixas (`produto`/`qtd`/`preco`/`total`) não desligam nem saem de lugar.
- **Lançamento do item por modal** (`_components/v3/LancarItem.tsx`, onda 1): escolher o produto na busca abre o lançamento, onde a **unidade do cadastro** decide o modo — `m²` pede peças+altura+largura, `m³` acrescenta espessura, `m` usa só a largura, e o resto pede a quantidade direto. A quantidade faturada é **derivada** (`peças × área`), nunca digitada, e o preview do total muda enquanto se digita. Alerta de preço abaixo da alçada (85% da tabela) e de saldo negativo de estoque — o segundo **avisa, não bloqueia**.
- Situação FSM **fail-secure**: papel ausente NEGA a ação e a tela **diz qual papel falta**; os efeitos colaterais da transição são declarados ANTES de executá-la.
- Recurso ainda não portado aparece como gatilho que **diz o que falta** (`AindaNao`) — botão que promete e não entrega é pior que botão ausente.
- Layout composto por primitivos (`Stack`/`Inline`/`Grid` de `@/Components/layout`) — [ADR 0253](../../../../memory/decisions/0253-primitivos-layout.md).

---

## Non-Goals — o que a tela NÃO faz

> ⚠️ Os dois primeiros são **declaração literal de [L]**, não inferência minha. O restante desta seção fica **pendente de [W]/[L]** — a skill `charter-write` é proibida de inferir Non-Goal, e anti-padrão inventado no charter é pior que ausente porque parece canon.

- ❌ **Não calcula.** Subtotal, desconto, imposto, acréscimo, frete e total chegam prontos do controller como dados de cena. Cálculo de valor/estoque é território `[V0]` (REGRA MESTRE, `memory/proibicoes.md`) e não entra em tela de preview — foi assim que nasceu o incidente `num_uf` de 2026-06-05 (`final_total` inflado ~×100.000 em 16 vendas do `biz=4`).

  > 🔴 **CONFLITO ABERTO — decisão de [L], não minha (2026-08-10).**
  > O porte do handoff **contradiz este Non-Goal**: a tela agora calcula subtotal,
  > desconto, imposto, frete e total no front, porque é o que a fonte de design
  > descreve (§9 — o número muda enquanto se digita, senão não há o que avaliar
  > no preview). **Não reescrevi o Non-Goal**: ele é declaração literal de [L], e
  > `charter-write` é proibida de inferir esta seção.
  >
  > O que foi feito para não repetir o `num_uf` enquanto o conflito não é decidido:
  > a tela **não é autoridade** (não grava, não tem `store()`, não tem POST), e o
  > parse pt-BR (`parseBR`) + arredondamento a 2 casas no submit (`submitSafe`)
  > vieram **literais** do handoff — são exatamente o guard daquele incidente.
  >
  > **[L] decide entre:** (a) manter o cálculo no preview e reescrever este
  > Non-Goal, ou (b) voltar aos valores prontos do controller e perder o feedback
  > ao digitar. Enquanto não decidir, o charter fica com os dois registrados.
  >
  > **Atualização 2026-08-10 (onda 1) — o conflito CRESCEU, e é honesto dizer.**
  > O lançamento do item calcula área, quantidade faturada, unitário líquido e
  > total (`_components/v3/calculo-item.ts`). Segue valendo que a tela **não é
  > autoridade** (não grava), e o guard do `num_uf` está **intacto** onde é dele:
  > preço unitário e total do item passam por `submitSafe`.
  > **Uma divergência consciente do handoff, com prova:** `submitSafe` é o guard de
  > **dinheiro** (2 casas) e o handoff o aplicava também na **medida** — o que
  > zerava item fino (tira de `0,50 × 0,004 m` → quantidade `0,00`, total
  > zerado, botão desabilitado, item fora da venda). Área não arredonda;
  > quantidade arredonda a 4 casas. Provado por dois caminhos e com controle de
  > que o caso normal não se move — detalhe em [`CreateV3.casos.md`](CreateV3.casos.md).

- ❌ **Não grava.** Sem `store()`, sem POST, sem rota de escrita, sem migration. _(Este segue intacto e é o que sustenta o item acima.)_

  > **Atualização 2026-10-30 — com a flag `useV3SellsGravar` ligada, grava.** A decisão [W] de
  > substituir Create e Edit pede isso. A gravação é pelo store de produção (`POST /pos`), nunca
  > por rota deste controller (UC-V302 segue verdadeiro), e o total postado vira autoridade — por
  > isso nasce com a prova dupla do UC-V380. Desligada (o padrão), este Non-Goal vale como antes.
  > Ligar é decisão [W]. Desde o grupo 3 (2026-10-30), com a flag ligada o cadastro mínimo de
  > cliente também grava, pelo store de contatos do Create (`POST /contacts`, UC-V394).
  >
  > **Atualização 2026-12-13 — núcleo da gráfica, F1 (US-SELL-081).** Com `useV3SellsGravar`
  > ligada, a gravação também manda `producao_linhas[]` (medidas e produção por linha), que o
  > ramo `origem_tela` do store grava na tabela nova `sell_line_producao` (migration
  > `2026_12_15_200000`). Sem flag (ligado para todas as empresas por [W] em 2026-12-13), o orçamento
  > reabre em `GET /sells/{id}/edit-v3` e grava pelo update de produção (`PUT /pos/{id}`, com
  > `origem_tela`), inclusive "Transformar em venda". A rota nova do controller é só de leitura
  > (UC-V302 segue verdadeiro); valor e estoque seguem os caminhos de produção (UC-V417..V420).
  >
  > **Atualização 2026-12-21 — rascunho na V3 (UC-V440..V442).** O rascunho (não só o orçamento)
  > reabre em `/sells/{id}/edit-v3`; a linha aceita desconto em R$ por unidade (`line_discount_type`
  > `fixed`, a conta que o servidor já faz); "Transformar em venda" grava o pagamento da tela pelo
  > mesmo `PUT /pos/{id}` (só com `sell.payments`, como no Blade). Nenhuma rota de escrita nova.
  >
  > **Atualização 2026-12-21 — preço pelo cadastro da gráfica (US-SELL-087, UC-V443..V447).** Produto
  > em m² ligado a um material usa o cadastro de `/comunicacao-visual/materiais`: a conta (mínimo,
  > perda, emenda, acabamentos) é a do servidor, conferida de novo ao gravar. A linha montada assim
  > trava quantidade e unitário. O orçamento salvo tem PDF (`GET /sells/{id}/orcamento.pdf`). A rota
  > de conta só calcula; a gravação segue por `POST /pos` e `PUT /pos/{id}` (UC-V302 segue verdadeiro).
  > Salvo, o orçamento fica aberto na V3 com o PDF, o WhatsApp do vendedor e o link público do PDF
  > (`GET /quote/{token}/orcamento.pdf`); a tela não envia nada sozinha (UC-V448).
- ❌ **Não substitui `/pos/create`.** Não há cutover previsto (RUNBOOK §F5).
- _pendente [W]/[L]_ — demais Non-Goals.

---

## Fronteira — o que este trabalho não pode tocar

| ⛔ Proibido | Por quê |
|---|---|
| Editar `Pages/Sells/Create.tsx` | é a tela deles |
| Editar `SellPosController@create` | serve a tela deles |
| Editar componente compartilhado que `Create.tsx` importa | a alteração vaza pra tela deles pelo import |
| Editar qualquer coisa de **estoque** | tem bloqueio de alteração — declaração de [L], 2026-08-31 |
| Editar qualquer coisa de **financeiro** (`Modules/Financeiro/**`) | idem — bloqueado |

Precisando de variação de um componente existente, **nasce cópia local** em `Pages/Sells/_components/v3/` — nunca edição do original. A subpasta `v3/` é deliberada: deixa óbvio, no path, que aquele arquivo nasceu para esta tela e **não** é consumido por `Create.tsx`.

### Por que o trabalho fica inteiro aqui dentro — e o que vem depois

Declaração literal de [L] em 2026-08-31, não inferência minha:

> *"O que é estoque e financeiro tem bloqueio de alteração. Por isso estamos
> limitados dentro do create v3, pois ele é meu e tenho liberdade de utilização.
> A ligação com os outros módulos é posterior eu terminar todo layout e
> funcionamento interno."*

Três coisas caem daí, e a terceira é a que mais engana:

1. **Estoque e financeiro estão travados** — não é "evite tocar", é bloqueio.
2. **Esta tela é do [L]**, e é por isso que ela é o espaço de trabalho.
3. **A ligação com os outros módulos é FASE POSTERIOR**, depois de layout e
   funcionamento internos prontos.

⚠️ **Corolário pro agente:** persistência, baixa de estoque e integração
financeira **não são lacunas desta tela** — são trabalho que ainda não chegou a
vez. A tela **não gravar** (UC-V302: sem `store()`, sem POST) é decisão, não
pendência. Lê-las como "o que falta" empurra o trabalho contra um bloqueio real,
e foi como eu li até [L] corrigir.

**Ler** dado de outro módulo segue permitido — a aba Preço puxa o preço de tabela
do catálogo (`porSku`, a mesma fonte do `LancarItem`) e isso é leitura, não
ligação. **Escrever** em outro módulo, não.

### Exceção pedida pelo [W] em 2026-12-28 · peça reservada (US-SELL-088)

O aviso de peça reservada vale para as duas telas de venda. Por isso o mesmo pedido tocou `Create.tsx`, `SellPosController` (`store`, `update`, conversão de orçamento) e a trava de peça guardada, que é de estoque. O componente e a consulta ficam em `resources/js/Components/shared/`, e não em `_components` de nenhuma das duas, então a fronteira do UC-V303 segue de pé. A V3 só lê (UC-V451).

---

## Automation Anti-hooks

> _pendente [W]_ — só [W] preenche esta seção (cada item vira Pest GUARD no CI). Não infiro.

---

## Contrato visual

> _pendente [W]/[L]_ — copy literal e ordem dos blocos. Enquanto vazio, a âncora de design abaixo é a referência.

**Âncora de design:** [`prototipo-ui/cowork/Wagner/venda-v3.jsx`](../../../../prototipo-ui/cowork/Wagner/venda-v3.jsx) (seção `sells-create.jsx`, `window.VendaV3Create`) _(repontado 2026-10-07 por decisão [W] para a cópia do [W]: ela recebeu o conteúdo da do Felipe — busca de cliente sem acento e por dígito, CST, parcelas — e mantém a placa do total escura no tema escuro; a referência anterior era `prototipo-ui/cowork/Felipe/venda-v3.jsx`)_ _(repontado 2026-09-21 — o espelho do Felipe passou a ser o pacote "Produto Unificado V2", onde a Venda V3 veio num arquivo só: `venda-v3.jsx`, seção `sells-create.jsx`, exporta `window.VendaV3Create`. A âncora anterior `venda-v3/sells-create.jsx` segue no histórico em [bdf6d07e3](https://github.com/wagnerra23/oimpresso.com/blob/bdf6d07e3/prototipo-ui/cowork/Felipe/venda-v3/sells-create.jsx); dono: `resources/js/Pages/Sells/CreateV3.charter.md`)_ — cockpit "Venda — Guia de Produção", do handoff `design_handoff_cadastro_venda` (projeto de design Oimpresso `019e2365`, 2026-08-06). Declarada em `related_prototype`, então `node scripts/design/ancora.mjs Sells/CreateV3` a resolve. Contexto do bundle: [`memory/reference/prototipo-ui/FONTE-DESIGN-venda-v3.md`](../../../../memory/reference/prototipo-ui/FONTE-DESIGN-venda-v3.md) — o doc mora no root porque `cowork/` é **build-only** e não aceita `.md` (regra R1 do `cowork-ssot-guard`).

> ⚠️ **Errata 2026-08-10 — esta linha apontava pro vazio, e o registro fica.**
> A redação anterior declarava a âncora em `prototipo-ui/design-oimpresso/04-modulos/vendas/sells-create.jsx`
> e prometia `http://localhost:5570` pela config `cockpit-vendas` do `.claude/launch.json`.
> **Nada disso existia.** Medido por quatro oráculos independentes: `ancora.mjs` respondia
> *"charter sem `related_prototype` nem `-page.jsx`"*; `git ls-files 'prototipo-ui/design-oimpresso/**'`
> devolvia **0 arquivos**; o diretório não existia no disco; e `grep cockpit-vendas .claude/launch.json`
> não achava entrada. Não era gitignore (`git check-ignore` limpo). As fontes viviam só dentro
> do zip do handoff, fora do repo — nenhum gate conseguia conferir fidelidade das ondas.
>
> Corrigido versionando as 12 fontes + 8 CSS em `prototipo-ui/cowork/Felipe/venda-v3/`, que é onde o
> gate **required** `Ancora de design nao-shell` resolve (`anchor-content-check.mjs` monta o path
> dentro de `prototipo-ui/cowork/Wagner/`; uma âncora fora daí vira `MISSING` e derruba o gate).
>
> **O `launch.json` segue sem entrada, de propósito:** a camada 0 do Design System não veio no
> handoff (`_ds/colors_and_type.css`, `styles.css`, `_ds_bundle.js` — ausentes, medido). Servido
> em `127.0.0.1:5599` e aberto no browser, o entry **não renderiza — tela em branco**: `#root`
> com 0 caracteres, `window.I` undefined, `TypeError: … reading 'Button'` e `reading 'Provider'`
> no `<App>`. Config que promete preview que não renderiza é afordância anunciada e não
> implementada. O estado está declarado em
> [`memory/reference/prototipo-ui/FONTE-DESIGN-venda-v3.md`](../../../../memory/reference/prototipo-ui/FONTE-DESIGN-venda-v3.md).

---

## Pest GUARD

`tests/Feature/Sells/SellsCreateV3ContratoTest.php` — UC-V301 (rota registrada) · UC-V302 (nenhuma rota de escrita) · UC-V303 (fronteira: o preview não encosta em `Create.tsx`/`SellPosController`/`_components` da tela viva).

Só isto está declarado porque só isto existe. **Esta seção não promete teste que não existe** — charter que promete GUARD inexistente é revogável (`how-trabalhar.md`, regra dura da perna Charter). O que ainda não tem prova está em `[BACKLOG]` no [`CreateV3.casos.md`](CreateV3.casos.md).
