---
id: resources-js-pages-fiscal-dfe-casos
casos: Manifesto DF-e · /fiscal/dfe
irmaos: Dfe.charter.md (lei) · memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "revalidado em 2026-12-06 (UX Fiscal): ações da linha passaram de ícones para botões com texto (ordem do protótipo); mesmas chamadas dispatchManifest/openModal; fiscal-dfe-prazo.test.tsx segue verde. Anterior: revalidado em 2026-11-24: título 'Manifesto DF-e', como no protótipo (era 'Manifestação do destinatário'). Nenhum UC cita o título; a âncora do visreg foi trocada junto. Anterior: 5 UC executados nesta corrida, em duas lanes diferentes — UC-FDFE-06 (vitest/jsdom: 4 casos verdes + 3 mutações provando que morde), UC-FDFE-07/08 (Pest no CT 100/MySQL: 3 passed / 9 assertions) e UC-FDFE-09/10 (Pest no CT 100/MySQL: 5 passed / 27 assertions). Os três blocos têm bite-test: mutar 1 das 4 chamadas → 1 failed nos 07/08; no 10, derrubar AS DUAS camadas de isolamento (o `where` explícito E o global scope) → 1 failed, porque cada uma segura sozinha. Os UC-FDFE-01..05 NÃO foram re-executados: são Pest e Pest não roda local (ADR 0062); o veredito deles segue pendente da lane Pest Fiscal (advisory) + suíte noturna CT 100, como já estava."
related_us: [US-FISCAL-008, US-FISCAL-012]
---

> ℹ️ **`last_run` → 2026-12-23 (G-6): só o ponto onde o menu é montado.** O #13277 trocou `<AppShellV2>` dentro do
> JSX por `Dfe.layout`; filtros, ações, rota e payload iguais. Reexecutados e verdes: `fiscal-dfe-prazo`,
> `fiscal-debitos-conhecidos` e `shell-layout-persistente` (vitest). Pest não foi reexecutado aqui: o veredito é o das
> lanes do PR. Nenhum Status de UC mudou.

> ℹ️ **`last_run` → 2026-12-22 (G-6): só cor.** A janela "Justificar manifestação" troca o fundo branco fixo pelo
> fundo do tema (`--surface`). Texto, motivo mínimo, rota e payload iguais; nenhum UC foi reexecutado.


# Casos de Uso & Aceite — Manifesto DF-e

> **Revalidação `last_run` 2026-11-24 (G-6):** depois de 2026-10-26 o `Dfe.tsx` teve um commit só, o #11197 (aba Histórico com as manifestações reais), que entrou junto com o UC-FDFE-17 e o teste dele. Nenhum outro caso desta tela mudou de comportamento; o UC-FDFE-18 entra agora e é do backend (montagem do Tools do NFePHP), não da tela.
>
> **Revalidação `last_run` 2026-10-26 (G-6):** depois de 2026-09-04 o `Dfe.tsx` teve um commit só,
> o #7224 (2026-09-11), que troca um caminho dentro de comentário (`prototipo-ui/cowork/fiscal-subpages.jsx`
> → `prototipo-ui/cowork/Wagner/fiscal-subpages.jsx`). Nenhum comportamento mudou, e os UCs seguem valendo.
> Os UC-FDFE-11..13 desta revisão são de backend (CNPJ da busca e alarme) e não tocam o `.tsx`.

> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** mudança de
> **apresentação apenas** — `fx-callout` → `<Alert>`, 5 `fx-chip` → `<Button>`, `fx-search` +
> `<input type="search">` → `<Input>`, `fx-filters` → `<Inline>`, 7 `fx-btn` → `<Button>`.
> Os 4 botões de ação da linha perderam o `style` inline (`padding` + `color: var(--bad)` /
> `var(--warn)`) para `size="icon-xs"` + token (`text-destructive-fg` / `text-warning-fg`), e
> **ganharam `aria-label`** — eram ícone puro, nomeados só pelo `title`.
> Conferi os 5 UC um a um: **todos assertam backend** — escopo cross-tenant (T0), a regra de
> "pendente inclui quem só teve ciência", a whitelist das 4 manifestações da SEFAZ, a exigência
> condicional de justificativa e o gate `fiscal.dfe.manage` (T0). **Nenhum toca o `.tsx`.**
> A âncora `data-contract="fiscal-dfe-filters"` sobreviveu à troca do `<div>` pelo `<Inline>`
> (`contrato-de-tela` rc=0, com as 4 copies literais). **Nenhum teste re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-dfe-filters"` no wrapper, âncora do mapa [`fiscal-dfe.map.json`](../../../../memory/requisitos/Fiscal/fiscal-dfe.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana [E] (contadora)** — manifesta as NF-e que terceiros emitiram **contra** o CNPJ, dentro do prazo legal.
>
> **Âncora:** `CU-FISC-07`, `CU-FISC-12` e `CU-FISC-13` do
> [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md). Os UC derivam do **CU**, nunca do `.tsx`.
>
> **Status:** ✅ provado por teste verde que cita o UC · 🧪 tem teste, **veredito pendente da lane** · ⬜ não verificado · ❌ quebrou.

## Força do veredito

| Teste | Lane | Bloqueia merge? |
|---|---|---|
| `DfeControllerTest` · `AcoesControllerTest` · `GatesPermissaoFiscalTest` | `Pest Fiscal` (SQLite — os que tocam banco **pulam**) + suíte noturna CT 100 (MySQL) | ❌ **não** — `Pest Fiscal` não está no [baseline](../../../../governance/required-checks-baseline.json): reprova visível, **advisory** |

| `fiscal-debitos-conhecidos.test.tsx` (novo) | `Fiscal Débitos Gate` (vitest/jsdom) | ❌ **não** — advisory |

> Nenhum teste desta tela está na lane **required** (`PHP / Pest (NfeBrasil · MySQL)`). O ratchet-up é proposta ao [W] (SDD §8.3).
>
> **Atualização 2026-11-04 — a frase acima e a 1ª linha da tabela envelheceram.** Desde 2026-09-06 a
> lane `PHP / Pest (NfeBrasil · MySQL)` executa `DfeControllerTest`, `AcoesDfeLoteTest` e
> `AcoesDfeManifestacaoTest` (lista em [`nfebrasil-pest.yml`](../../../../.github/workflows/nfebrasil-pest.yml)),
> e o `fiscal-dfe-prazo.test.tsx` roda no passo de vitest do job `Frontend / Vite build`
> ([`ci.yml`](../../../../.github/workflows/ci.yml)). Se cada um bloqueia o merge, quem diz é o
> [baseline](../../../../governance/required-checks-baseline.json), não este arquivo.

## Rastreabilidade

| UC | O que defende | Prio | CU (SDD §6) | Teste que o cita | Status |
|---|---|---|---|---|---|
| UC-FDFE-01 | isolamento da listagem | `[must]` `[T0]` | CU-FISC-12 | `DfeControllerTest` | 🧪 |
| UC-FDFE-02 | o que conta como pendente | `[must]` | CU-FISC-07 | `DfeControllerTest` | 🧪 |
| UC-FDFE-03 | só as 4 ações SEFAZ | `[must]` | CU-FISC-07 | `AcoesControllerTest` | 🧪 |
| UC-FDFE-04 | quando a justificativa é exigida | `[must]` | CU-FISC-07 | `AcoesControllerTest` | 🧪 |
| UC-FDFE-05 | gate de permissão da tela | `[must]` `[T0]` | CU-FISC-13 | `GatesPermissaoFiscalTest` | 🧪 |
| UC-FDFE-06 | a tela avisa que depende de decisão [W] | `[should]` | **—** (ver nota) | `fiscal-debitos-conhecidos.test.tsx` | 🧪 |

> **Por que o `UC-FDFE-06` tem `—` na coluna CU:** os CU do SDD §6 descrevem o que a tela **faz
> pelo usuário fiscal** (listar DF-e, manifestar, filtrar). Este caso é de **transparência sobre a
> própria tela** — meta-comportamento que nenhum CU cobre, porque não existia quando o SDD foi
> escrito. Inventar um CU plausível aqui seria fabricar âncora, que é o oposto do que este bloco faz.
| UC-FDFE-07 | a manifestação chega ao motor | `[must]` | CU-FISC-07 | `AcoesDfeManifestacaoTest` | 🧪 |
| UC-FDFE-08 | isolamento **da ação**, não só da lista | `[must]` `[T0]` | CU-FISC-12 | `AcoesDfeManifestacaoTest` | 🧪 |
| UC-FDFE-09 | falha parcial do lote é **nomeada** | `[must]` | CU-FISC-07 | `AcoesDfeLoteTest` | 🧪 |
| UC-FDFE-10 | isolamento dentro do lote | `[must]` `[T0]` | CU-FISC-12 | `AcoesDfeLoteTest` | 🧪 |
| UC-FDFE-14 | o prazo vem da SEFAZ e tem três níveis | `[must]` | CU-FISC-07 | `DfeControllerTest` · `fiscal-dfe-prazo.test.tsx` | 🧪 |
| UC-FDFE-15 | cada chip devolve só o seu estado | `[must]` | CU-FISC-07 | `DfeControllerTest` | 🧪 |
| UC-FDFE-16 | a busca acha por chave, CNPJ e nome | `[must]` | CU-FISC-07 | `DfeControllerTest` | 🧪 |
| UC-FDFE-17 | a aba Histórico mostra as manifestações reais | `[must]` | CU-FISC-16 | `DfeControllerTest` | 🧪 |
| UC-FDFE-19 | o cartão do gerente abre as notas pelo prazo mais curto; `?nota=` realça só nota da empresa; prazo no dia é "hoje" | `[must]` `[T0]` | onda E (destino do cartão "nota de fornecedor sem manifestação") | `OndaETelasFiscaisTest` (2) · `fiscal-dfe-prazo.test.tsx` | 🧪 |
| UC-FDFE-20 | o cancelamento feito pelo fornecedor aparece na nota recebida | `[must]` `[T0]` | US-NFE-050 | `NotaDoFornecedorTest` | 🧪 |
| UC-FDFE-21 | a nota completa que chega depois do resumo grava os itens | `[must]` `[T0]` | US-NFE-050 | `NotaDoFornecedorTest` | 🧪 |
| UC-FDFE-22 | A nota do fornecedor é conferida com o pedido de compra | `[must]` `[T0]` | função `nota_com_pedido` | `GuiaEPedidoTest` | 🧪 |
| UC-FDFE-23 | A diferença de ICMS da compra de outro estado, conferida à mão | `[must]` `[T0]` | função `difal_compra` | `DifalDaCompraTest` | 🧪 |
| UC-FDFE-24 | A conta nasce desligada e é só da própria empresa | `[must]` `[T0]` | função `difal_compra` | `DifalDaCompraTest` | 🧪 |
| UC-FDFE-25 | a manifestação sai assinada para a SEFAZ, a nota muda de estado, e a recusa aparece como recusa | `[must]` | CU-FISC-07 | `AcoesDfeManifestacaoTest` | 🧪 |

---

## UC-FDFE-01 — A lista nunca mostra nota recebida por outro business `[must]` `[T0]`

**Dado** notas recebidas do business ativo e de outro business
**Quando** a lista de DF-e carrega
**Então** só as do business ativo aparecem.

- **Regressão que defende:** vazamento cross-tenant Tier 0 ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)) — aqui expondo **fornecedor de terceiro**, que é PII de outra empresa.
- **Teste:** `Modules/Fiscal/Tests/Feature/DfeControllerTest.php` — `it('UC-FDFE-01 · NfeDfeRecebido HasBusinessScope esconde cross-tenant da listagem DF-e')`
- **Status:** 🧪 advisory + noturna.

## UC-FDFE-02 — "Pendente de manifestação" inclui a nota que só teve ciência dada `[must]`

**Dado** uma nota recebida
**Quando** o estado dela é *pendente* ou *ciência*
**Então** ela conta como pendente de manifestação; nota já confirmada, não.

- **Por que importa:** dar ciência **não** encerra a obrigação — só suspende o prazo. Tratar ciência como resolvida esconde nota que ainda precisa de confirmação e faz o valor pendente da tela mentir.
- **Teste:** `DfeControllerTest` — `it('UC-FDFE-02 · isPendenteManifestacao retorna true pra status PENDENTE e CIENCIA')` e `it('UC-FDFE-02 · STATUS constants estão definidas — Controller depende delas pra filtros')`
- **Status:** 🧪 advisory + noturna.

## UC-FDFE-03 — Só existem quatro manifestações, e elas são as da SEFAZ `[must]`

**Dado** uma nota recebida
**Quando** a contadora escolhe o que fazer
**Então** as únicas opções aceitas são dar ciência, confirmar a operação, desconhecer a operação e declarar que a operação não foi realizada. Qualquer outro verbo é recusado.

- **Regressão que defende:** inventar ação intermediária ("aprovar", "arquivar") que a SEFAZ não conhece — o evento sai errado e o prazo continua correndo. A whitelist é dupla: a rota restringe e o Controller re-checa.
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesContratoTest.php` — `it('UC-FNFE-07 · UC-FDFE-03 · manifestarDfe REJEITA ação fora da whitelist canon SEFAZ')`. _Reapontado em 2026-07-28: o teste anterior vivia no `AcoesControllerTest` e era tautológico — assertava um array literal escrito na própria linha acima, sem tocar o Controller. O atual invoca `AcoesController::manifestarDfe` e verifica o 404._
- **Status:** 🧪 advisory + noturna.

## UC-FDFE-04 — Desconhecer e "não realizada" exigem justificativa; ciência e confirmação não `[must]`

**Dado** a ação escolhida
**Quando** é desconhecer ou declarar operação não realizada
**Então** a justificativa é obrigatória (mínimo 15 caracteres); nas outras duas, não é pedida.

- **Por que importa:** as duas ações que **negam** a operação são as que geram disputa com o fornecedor — a justificativa é a defesa documental do business.
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesContratoTest.php` — `it('UC-FNFE-07 · UC-FDFE-04 · manifestarDfe EXIGE justificativa em desconhecer/nao_realizada')` + `it('UC-FNFE-07 · UC-FDFE-04 · manifestarDfe NÃO exige justificativa em cienciar/confirmar')`. _Reapontado em 2026-07-28: o anterior assertava `in_array($acao, ['desconhecer','nao_realizada'])` sobre arrays locais — nunca chamava o Controller. O atual dispara `ValidationException` no campo `justificativa` de verdade._
- **Status:** 🧪 advisory + noturna.

## UC-FDFE-05 — A tela exige `fiscal.dfe.manage` `[must]` `[T0]`

**Dado** um usuário sem `fiscal.dfe.manage` e sem `superadmin`
**Quando** abre `/fiscal/dfe`
**Então** recebe 403.

- **Âncora de contrato:** `R-FISCAL-003` do [SPEC.md](../../../../memory/requisitos/Fiscal/SPEC.md) §3 + guard em `DfeController@index`.
- **Regressão que defende:** a tela expõe razão social e CNPJ de **fornecedores** — quem não gerencia DF-e não precisa dessa lista.
- **Teste:** `Modules/Fiscal/Tests/Feature/GatesPermissaoFiscalTest.php` — `it('UC-FDFE-05 · GET /fiscal/dfe aborta 403 sem fiscal.dfe.manage nem superadmin')`
- **Status:** 🧪 teste nasce nesta corrida; veredito pendente.

---

## UC-FDFE-06 — A tela avisa que depende de decisão [W] `[should]`

**Dado** que esta tela tem, em `## Backlog` abaixo, item cujo marcador diz `decisão [W]`
**Quando** a contadora abre `/fiscal/dfe`
**Então** ela lê "Decisão [W] pendente" com esse item — em vez de tomar o estado provisório
(a aba Histórico servida por dado de demonstração) pelo definitivo.

- **O que defende:** que o aviso saia da **mesma fonte** do bloco de dívida — os bullets
  `[BACKLOG]` cujo marcador contém literalmente `decisão [W]`, marcados `decisao: true` por
  [`fiscal-debitos-derive.mjs`](../../../../scripts/governance/fiscal-debitos-derive.mjs).
  Nada é escrito à mão. São **4** hoje, e três são exatamente as três instâncias que o
  protótipo desenha (DF-e Histórico · Config Séries · Config Ambiente); a quarta (as 4
  superfícies de demonstração do Cockpit) o protótipo ainda não pintou — a derivação a achou.
- **Um item, um bloco:** o `DebitosConhecidos` filtra `!decisao`, então nenhum item aparece nos
  dois. O caso do `Config` (5 débitos, 2 decisões → 3 + 2, interseção vazia, soma = 5) é o que
  guarda isso.
- **Estado vazio:** nó **ausente**. Tela sem decisão em aberto não desenha o lugar onde decisões
  apareceriam — isso leria como "nada pendente por ora", que é afirmação, não ausência.
- **Delta consciente vs o protótipo:** ali o bloco vive **dentro da aba** a que se refere; aqui
  resolve **por tela**, porque os `.casos.md` não carregam o vínculo com a aba e derivá-lo do
  texto seria adivinhação. E a copy perde o "no vivo" do protótipo — em produção esse dêitico
  não tem referente, o leitor já está no vivo.
- **Mordida provada** (3 mutações, restore byte-idêntico → working tree limpo): remover o render
  do `FxShell` → **3 vermelhos**; tirar o `!decisao` do bloco de dívida → item duplicado, **2
  vermelhos** (cai o caso da interseção vazia e o da soma dos dois blocos); trocar o nó ausente
  por contêiner vazio → **1 vermelho**.
- **Teste:** `tests/js/fiscal-debitos-conhecidos.test.tsx` — 4 casos citando `UC-FDFE-06`.
- **Status:** 🧪 lane **advisory**; veredito pendente.

---

## UC-FDFE-07 — Clicar em manifestar faz a manifestação chegar ao motor `[must]`

**Dado** uma DF-e pendente do próprio business
**Quando** a contadora aciona uma das 4 manifestações
**Então** o motor de manifestação recebe **aquela nota** e **aquela ação** — não um identificador solto —
**e** a justificativa, quando a ação exige uma, chega junto.

- **Âncora de contrato:** `CU-FISC-07` do [SDD §6](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md) — a manifestação é o ato que o CU descreve; um clique que não alcança o motor não cumpre o CU.
- **Regressão que defende:** entre a Wave 4 e 2026-09-04, as 4 ações da tela **não manifestavam nada**. O adaptador chamava `ManifestacaoService::cienciar($businessId, $recebido)` — dois `int` — num método cuja assinatura é `cienciar(NfeDfeRecebido $dfe)`. O `TypeError` caía no `catch (\Throwable)` do próprio método e virava a flash `"Manifestação falhou: …"`. Os UC-FDFE-03/04 seguiam verdes porque medem a camada de cima (whitelist e validação) e um `TypeError` engolido também não é `ValidationException`.
- **Por que o aceite para na fronteira do motor:** o efeito ponta-a-ponta (`status_manifestacao` virando `ciencia`) **não** é asserível hoje — os dois `buildConfig` do `NfeBrasil` leem `business.state`, coluna que não existe no schema canônico, no staging nem em produção (133 colunas nos três, medido 2026-09-04). Ver o backlog abaixo.
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesDfeManifestacaoTest.php` — `it('UC-FDFE-07 · manifestarDfe ENTREGA a DF-e carregada ao service (nao um id solto)')` e `it('UC-FDFE-07 · manifestarDfe repassa a justificativa de desconhecer ao service')`
- **Status:** 🧪 rodado VERDE no CT 100 (MySQL) em 2026-09-04 — `3 passed (9 assertions)`, com bite-test (repor **uma** das 4 chamadas antigas → `1 failed`). Fica 🧪 e não ✅ porque o G-7 lê o **manifesto commitado**, e o CT 100 não o alimenta: o ✅ chega quando a lane publicar (`casos-results-publish`).

---

## UC-FDFE-08 — Manifestar DF-e de outro business é 404, não erro genérico `[must]` `[T0]`

**Dado** uma DF-e que pertence a outro business
**Quando** alguém aciona a manifestação dela pelo endpoint
**Então** recebe 404, o motor **não é sequer invocado**, e o registro alheio fica intacto.

- **Âncora de contrato:** `CU-FISC-12` do SDD §6 + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o UC-FDFE-01 isola a **listagem**; nada isolava a **ação**. O adaptador nunca carregava o registro — passava o id adiante —, então não havia ponto onde o `business_id` fosse conferido. O isolamento dependia inteiramente do motor, que recebia o id por um caminho que nem chegava a executar.
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesDfeManifestacaoTest.php` — `it('UC-FDFE-08 · manifestarDfe NAO alcanca DF-e de outro business (Tier 0 · ADR 0093)')`
- **Status:** 🧪 rodado VERDE no CT 100 (MySQL) em 2026-09-04 — tenant fictício 98 × 99 ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)), nunca `biz=4`. 🧪 e não ✅ pelo mesmo motivo do UC-06: a prova do G-7 é o manifesto, não a prosa.

---

## UC-FDFE-09 — Um lote que falha em parte diz **quais** notas falharam `[must]`

**Dado** um lote de DF-e selecionadas
**Quando** parte delas não pode ser manifestada
**Então** o relatório nomeia **cada** nota que ficou de fora — emitente, chave e motivo —
**e** as que deram certo seguem manifestadas,
**e** as que o envio não alcançou por tempo voltam como *não tentadas*, separadas das que falharam.

- **Âncora de contrato:** `CU-FISC-07` do SDD §6 + o protótipo (`prototipo-ui/cowork/Wagner/fiscal-subpages.jsx`, `data-contract="lote-dfe"`), que fixa três ações em massa e o aviso *"manifestação é definitiva por nota — não há desfazer em lote"*.
- **Regressão que defende:** o lote silencioso. Manifestação vai ao ambiente nacional da SEFAZ e é definitiva **por nota** — um relatório agregado ("3 de 10 falharam") não diz quais 3 refazer, e refazer as 10 devolve duplicidade nas 7 que passaram. É o mesmo vício do `ManifestacaoController::bulkConfirmar` do NfeBrasil, que conta sucessos e falhas sem identificar nenhuma.
- **Por que "não tentadas" é um estado próprio:** cada nota é uma ida à SEFAZ. Sem um teto de tempo, um lote grande estoura o `max_execution_time` do shared hosting e o relatório morre junto com o request — parte das notas já manifestada, e nenhum registro disso. O laço para dentro do orçamento e devolve o resto explicitamente.
- **Também defende:** o teto de notas por lote, a justificativa obrigatória em *desconhecer* (e a ausência dela em ciência/confirmação), e o fato de *não realizada* **não** existir em lote — é a decisão mais individual das quatro, e a fonte a mantém só na linha.
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesDfeLoteTest.php` — 4 casos citando `UC-FDFE-09`.
- **Status:** 🧪 rodado VERDE no CT 100 (MySQL) em 2026-09-04 — `5 passed (27 assertions)` junto com o UC-10. 🧪 e não ✅ porque o G-7 lê o **manifesto commitado**, e o CT 100 não o alimenta.

---

## UC-FDFE-10 — DF-e de outro business no lote não é manifestada, e não derruba o lote `[must]` `[T0]`

**Dado** um lote onde alguém incluiu o id de uma DF-e de outro business
**Quando** o lote é processado
**Então** o motor nunca vê aquele registro, ele fica intacto,
**e** o lote **não aborta**: a nota alheia vira uma linha do relatório e as legítimas seguem sendo manifestadas,
**e** o relatório não revela emitente nem chave da nota alheia.

- **Âncora de contrato:** `CU-FISC-12` do SDD §6 + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** duas, e a segunda é a sutil. A primeira é o vazamento. A segunda é o lote inteiro morrer numa exceção por causa de um id inválido — o que faria uma nota errada impedir as 49 certas, e sem relatório.
- **Não vaza de volta:** a linha da nota alheia sai com `emitente` e `chave` nulos. Nomear a falha não pode virar um canal de leitura do outro tenant.
- **Duas camadas, medidas:** o isolamento é sustentado pelo global scope `HasBusinessScope` **e** pelo `where('business_id')` do laço, e cada uma segura sozinha — mutação no CT 100: tirar só o `where` → verde; só o global scope → verde; **as duas** → vermelho. O bite-test está no docblock do teste, porque a linha explícita parece redundante e não é.
- **Teste:** `AcoesDfeLoteTest` — `it('UC-FDFE-10 · DF-e de outro business no lote não é manifestada, e não derruba o lote (Tier 0 · ADR 0093)')`
- **Status:** 🧪 verde no CT 100 (MySQL) em 2026-09-04, tenant fictício 98 × 99.

---

## UC-FDFE-11 — A busca das notas recebidas usa o CNPJ que a empresa tem `[must]`

**Dado** a empresa sem certificado com titular, com `tax_number_1` vazio e o CNPJ em `business.cnpj` (o caso do biz=1 em produção, medido no #9833)
**Quando** a busca de DF-e monta a configuração da SEFAZ
**Então** usa o CNPJ de `business.cnpj`; o valor padrão da coluna (só zeros) não conta e cai no `tax_number_1`; o titular do certificado, quando existe, vem primeiro.

- **Âncora:** R-NFE-041 do SPEC do NfeBrasil · US-NFE-051. Mesmo CNPJ para a manifestação.
- **Teste:** `DfeCnpjEAlarmeTest` — `UC-FDFE-11 · …` (2 casos) · **Status:** 🧪 verde no CT 100 (MySQL) em 2026-10-26, tenant 98 × 99.

## UC-FDFE-12 — Sem CNPJ a busca é recusada com a saída `[must]`

**Dado** a empresa sem CNPJ em nenhum dos três lugares **Quando** a busca vai começar **Então** é recusada com "CNPJ da empresa … não configurado — preencha em Fiscal › Configuração", em vez de ir à SEFAZ com CNPJ vazio.

- **Teste:** `DfeCnpjEAlarmeTest` — `UC-FDFE-12 · …` · **Status:** 🧪 verde no CT 100 em 2026-10-26.

## UC-FDFE-13 — Falha definitiva da busca vira alerta da empresa, um por dia `[must]` `[T0]`

**Dado** o job de busca falhando nas 3 tentativas **Quando** ele desiste **Então** grava em `mcp_alertas_eventos` um alerta `dfe_busca_falhou` aberto, severidade alta, com o último erro, só da empresa — duas falhas no mesmo dia são um alerta só.

- **Âncora:** R-NFE-042. Origem: 69 falhas seguidas em `failed_jobs` desde 2026-07-03 sem ninguém ver.
- **Teste:** `DfeCnpjEAlarmeTest` — `UC-FDFE-13 · …` · **Status:** 🧪 verde no CT 100 em 2026-10-26.

## UC-FDFE-14 — O prazo vem do que a SEFAZ calculou, em três níveis de urgência `[must]`

**Dado** uma nota recebida com `prazo_confirmacao_em` gravado **Quando** a contadora lê a linha
**Então** vê quantos dias restam até essa data, pintados como crítico (menos de 7), atenção (menos
de 30) ou tranquilo; prazo esgotado aparece como "vencido"; nota sem prazo gravado não ganha pílula.

- **Âncora:** charter §Goals 4 e §Anti-hooks (*"Prazo 90d hard-coded — fonte de verdade é
  `prazo_confirmacao_em`"*) · CU-FISC-07.
- **Teste:** duas metades, porque a regra mora em dois lugares.
  `DfeControllerTest` — `UC-FDFE-14 · prazoDias sai do prazo_confirmacao_em…`: duas notas com a
  mesma emissão e prazos de 5 e 45 dias voltam com 5 e 45 (com 90 dias fixos voltariam iguais).
  `fiscal-dfe-prazo.test.tsx` — monta a tela com uma linha em cada borda (6|7 e 29|30) e lê a
  classe que o CSS consome. Mordida provada em 2026-11-04: trocar `< 7` por `<= 7` no `Dfe.tsx`
  derruba 1 de 4 casos, exatamente o da borda de 7.
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FDFE-15 — Cada chip devolve só o seu estado `[must]`

**Dado** uma nota em cada estado de manifestação **Quando** a contadora escolhe um chip **Então**
"pendentes" traz a pendente e a que só teve ciência, "confirmadas", "desconhecidas" e "não
realizadas" trazem só a sua, e "todas" traz as cinco.

- **Âncora:** charter §Goals 2 · CU-FISC-07 (o que conta como pendente, mesmo critério do UC-FDFE-02).
- **Teste:** `DfeControllerTest` — `UC-FDFE-15 · cada chip devolve só o seu estado…`.
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FDFE-16 — A busca acha por chave, por CNPJ com pontuação e pelo nome do emitente `[must]`

**Dado** duas notas de emitentes diferentes **Quando** a contadora busca por um trecho da chave,
pelo CNPJ digitado com pontos e barra, ou pelo nome do emitente **Então** volta só a nota que
corresponde — buscar pelo nome de um emitente não traz a nota do outro.

- **Âncora:** charter §Goals 3 (*"Busca por chave 44d + CNPJ + nome emitente"*) · CU-FISC-07.
- **Teste:** `DfeControllerTest` — `UC-FDFE-16 · a busca acha pela chave, pelo CNPJ…`.
- **Achado (2026-11-04):** o teste nasceu vermelho na lane NfeBrasil (job 126830102081): buscar `LONAFICT` devolveu as duas notas. O Controller tirava os não-dígitos da busca, sobrava `''`, e `chave_44 like '%%'` casava tudo. Corrigido no mesmo PR: as condições de chave e CNPJ só entram quando a busca tem dígito.
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FDFE-17 — A aba Histórico mostra as manifestações reais `[must]`

**Dado** notas recebidas já manifestadas (com `manifestado_em`) e uma ainda pendente
**Quando** abro a aba Histórico
**Então** vejo só as manifestadas, a mais recente primeiro, com o tipo de manifestação e, quando houve, a justificativa do último evento autorizado; a pendente não aparece, e o dado de demonstração (emitentes e autores inventados) não existe mais.

- **Por que existe:** decisão [W] pendente desde a Onda 2, tomada em 2026-11-19 (lote 2 dos débitos do Fiscal): leitura real, mesma decisão das séries de Configurações.
- **Sem "quem manifestou":** `nfe_dfe_eventos` não guarda o usuário; a coluna "Por" saiu em vez de mostrar autor inventado.
- **Teste:** `DfeControllerTest` — `UC-FDFE-17 · a aba Histórico mostra as manifestações reais, com a justificativa do evento`.
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-FDFE-18 — A busca e a manifestação chegam a montar a conexão com a SEFAZ `[must]` `[T0]`

**Dado** uma empresa com CNPJ e certificado A1
**Quando** a busca diária de notas recebidas ou uma manifestação monta a conexão do NFePHP
**Então** a conexão sai com o modelo 55 e segue para a SEFAZ, sem erro de tipo.

- **Por que existe:** em 2026-11-24 o cockpit do biz=1 mostrava "A busca das notas recebidas na SEFAZ falhou" com `Tools::model(): Argument #1 ($model) must be of type ?int, string given`. Os dois services são `strict_types` e passavam `'55'`; os testes existentes injetavam um `toolsFactory` e nunca montavam o Tools real.
- **Teste:** `DfeCnpjEAlarmeTest` — `UC-FDFE-18 · a busca e a manifestação montam o Tools do NFePHP com o modelo 55, sem TypeError` (os dois services, Tools real, certificado autoassinado gerado no teste).
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## UC-FDFE-19 — O cartão do gerente abre as notas pelo prazo mais curto `[must]` `[T0]`

- **Por quê:** a onda D criou o cartão "nota de fornecedor sem manifestação" (Forja,
  `NotaSemManifestacaoFonte`); faltava a tela onde se age. O cartão agora leva a
  `/fiscal/dfe?status=pendentes&ordem=prazo` (Forja, `TelaDoCartao`, UC-MOTOR-377).
- **Aceite:** **Dado** notas pendentes da empresa 98 com prazo vencido, perto, longe e sem prazo, e uma da 99
  **Quando** a lista vem com `ordem=prazo` **Então** a ordem é vencida, perto, longe, sem prazo (sem prazo vai
  para o fim) e a da 99 não aparece; sem `ordem`, segue a mais recente primeiro. O chip "Prazo mais curto
  primeiro" liga a ordem. `?nota={id}` realça e rola até a linha só se o id for da empresa (id da 99 volta
  `null`). No dia do prazo a pílula diz "hoje" (ainda dá para manifestar), não "vencido" — ajuste do UC-FDFE-14.
- **Teste:** `OndaETelasFiscaisTest` — `UC-FDFE-19 · ordem=prazo…` e `UC-FDFE-19 · ?nota= realça…`;
  `fiscal-dfe-prazo.test.tsx` — linha em foco e chip de ordem.
- **Status:** 🧪

## UC-FDFE-20 — O cancelamento feito pelo fornecedor aparece na nota recebida `[must]` `[T0]`

A SEFAZ manda o evento 110111 pela distribuição e ele era ignorado. Agora fica gravado uma vez na nota da empresa, e a linha avisa; se a nota já deu entrada, pede para conferir estoque e conta a pagar.

- **Teste:** `NotaDoFornecedorTest` — `UC-FDFE-20 · …`.
- **Status:** 🧪

## UC-FDFE-21 — A nota completa que chega depois do resumo grava os itens `[must]` `[T0]`

O resumo chega primeiro e, depois da ciência, vem a nota completa com a mesma chave. Ela era descartada como repetida e a nota ficava sem itens. Agora completa a mesma linha, sem duplicar.

- **Teste:** `NotaDoFornecedorTest` — `UC-FDFE-21 · …`.
- **Status:** 🧪

## UC-FDFE-22 — A nota do fornecedor é conferida com o pedido de compra `[must]` `[T0]`

**Dado** um pedido de compra aberto do mesmo fornecedor **Então** a tela mostra a quantidade e o preço diferentes, o que ninguém pediu e o que não veio. Só lê.

- **Contrato:** função `nota_com_pedido`
- **Teste:** `GuiaEPedidoTest` — `UC-FDFE-22 · …`.
- **Status:** 🧪

## UC-FDFE-23 — A diferença de ICMS da compra de outro estado `[must]` `[T0]`

**Dado** nota de fornecedor de outro estado **Então** cada item mostra quanto falta de ICMS para uso próprio ou imobilizado (LC 87/1996, art. 13, § 6º, com o imposto por dentro) e, no Simples, para revenda (LC 123/2006, art. 13, § 1º, XIII, `g`). Importado usa 4%; item com substituição não paga de novo. No estado que cobra só a diferença de alíquota, a Configuração muda a base.

- **Teste:** `DifalDaCompraTest` — `UC-FDFE-23 · …`.
- **Status:** 🧪

## UC-FDFE-24 — A conta nasce desligada e diz o que falta `[must]` `[T0]`

**Dado** a função desligada, ou nota de outra empresa **Então** 404. Fornecedor do mesmo estado, ou sem a alíquota interna cadastrada, volta com o motivo. A tela diz que é estimativa: não gera guia nem conta a pagar.

- **Teste:** `DifalDaCompraTest` — `UC-FDFE-24 · …`.
- **Status:** 🧪

## UC-FDFE-25 — A manifestação chega à SEFAZ, e a resposta dela é a que a tela mostra `[must]`

**Dado** uma nota recebida pendente, de empresa com CNPJ e certificado A1
**Quando** o operador manifesta (ciência, confirmação, desconhecimento ou não realizada)
**Então** sai um evento assinado para o ambiente nacional, com o CNPJ da empresa, a chave e o código certos; aceito (135/136), a nota muda de estado e um segundo clique não manda outro evento. **Se a SEFAZ recusar**, a tela diz que recusou, com o código, e a nota continua como estava, na linha e no lote.

- **Por que existe:** os UC-07/08 param no Controller e o UC-18 para na montagem da conexão; nenhum provava o caminho inteiro. Ao escrevê-lo apareceu um defeito: a recusa da SEFAZ volta como evento `rejeitado`, sem exceção, e a tela respondia "Operação confirmada". O mesmo valia para o lote e para `/nfe-brasil/manifestacao` (UC-NFMA-08).
- **Teste:** `Modules/Fiscal/Tests/Feature/AcoesDfeManifestacaoTest.php` — `UC-FDFE-25 · …` (as 4 ações, a recusa na linha e a recusa no lote). Controller, service, banco e NFePHP reais; só a rede é falsa.
- **O que não prova:** que a SEFAZ de verdade aceita. Isso só uma nota recebida real mostra.
- **Status:** 🧪 — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## Backlog de casos (sem id — viram UC quando ganharem contrato + teste)

- **[~~BACKLOG~~ · feito em 2027-01-01 → UC-FDFE-25] ~~Nenhuma manifestação chegava à SEFAZ, por nenhum caminho~~** — o motor lia `business.state`, coluna que não existe, e toda manifestação morria ali. Consertado no [#6748](https://github.com/wagnerra23/oimpresso.com/pull/6748) (2026-09-04); faltava o caso que prova o caminho inteiro, que é o UC-FDFE-25.

- [~~BACKLOG~~ · feito em 2026-11-19 → UC-FDFE-17] ~~A aba Histórico mostra manifestações reais~~ — hoje ela é servida por **dado de demonstração** com ator e observação inventados (`CU-FISC-16` do SDD §6.5 · §5.4.1). A consulta real está declarada como pendência no próprio código. **Precisa de decisão [W]** sobre marcar procedência, esconder atrás de flag ou declarar Non-Goal.

## Como rodar a suíte

1. **Advisory:** `Pest Fiscal` (matrix `modules-pest.yml`) roda `Modules/Fiscal/Tests` em SQLite — os testes que exigem schema MySQL **pulam**.
2. **Noturna CT 100:** `phpunit.xml` inclui `./Modules/Fiscal/Tests/Feature`; é onde eles realmente correm contra MySQL.
3. ⛔ **Nunca local** ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Trilha do tempo

- 2027-01-01 · [C] **+1 UC (25)**, a manifestação de ponta a ponta. Sai do quadro de débitos o último item desta tela, e a recusa da SEFAZ deixa de aparecer como sucesso.
- 2026-12-14 · [C] Onda E: **+1 UC (19)** — a tela vira o destino do cartão do gerente (ordem por prazo, linha
  em foco). O texto do aviso deixou de dizer "90 dias" (o prazo gravado é o da SEFAZ, coluna Prazo).

- 2026-09-04 · [C] Onda 5 Cowork (decisão pendente): **+1 UC** (`UC-FDFE-06`). O bloco é montado
  uma vez no `FxShell` e resolvido por `route` — as sete telas o herdam, e esta é a dona do
  contrato por ser o exemplo literal do protótipo. **Nenhum bullet de `## Backlog` virou UC**:
  eles seguem sendo a FONTE, e promovê-los mudaria o denominador que o gerador lê.

- 2026-07-15 · [CC] stub criado no Passo 3 do programa de ondas — **0 UC**.
- 2026-07-27 · [CC] `sdd-from-source` (Onda 1 / S2): **5 UC** derivados do §6 do SDD; 4 herdam testes existentes, 1 nasce com teste novo. Nota de escopo mantida: os testes de ação provam **contrato de entrada** (whitelist, regra de justificativa), não a persistência ponta-a-ponta.
- 2026-09-04 · [C] **+4 UC (07..10), os primeiros verdes desta tela** — os ids nasceram 06..09 e desceram na renumeração, quando o #6739 ocupou o 06 primeiro. O botão "Manifestar selecionadas" do header — `disabled`, com o title "Bulk manifestar (PR seguinte)" — saiu: o lote agora existe e mora onde a fonte o desenha (barra `fx-bulk` na seleção). A "nota de escopo" de 2026-07-27 delimitava exatamente o buraco por onde passou um defeito de produção: as 4 ações não manifestavam nada (`TypeError` engolido pelo `catch`). Fechado no adaptador, com bite-test. Descoberto no caminho, e **não** consertado por ser motor fiscal: `business.state` não existe em lugar nenhum — está no backlog acima como decisão [W].
- 2026-11-04 · [C] **+3 UC (14..16)**, os três bullets `[BACKLOG · ⬜ sem teste]` de prazo, chips e busca. Os ids 11..13 já eram da busca de DF-e por CNPJ (`DfeCnpjEAlarmeTest`). O prazo tem teste nas duas metades: o servidor devolve os dias até `prazo_confirmacao_em`, e a tela pinta o nível (render com as bordas 6/7 e 29/30, mordida provada).
