---
id: requisitos-fiscal-fiscal-eventos-visual-comparison
tela: Fiscal/Eventos
url: /fiscal/eventos
status: approved
approver: wagner
approved_at: 2026-05-20
prototype_source: "prototipo-ui/.../fiscal-page.jsx §11 FiscalEventosPage"
implementation: resources/js/Pages/Fiscal/Eventos.tsx
adr: 0107
---

# Visual Comparison — Fiscal/Eventos (PR #2 Wave)

## Blueprint Cowork

`prototipo-ui/.../fiscal-page.jsx §11 FiscalEventosPage` + `fiscal-data.jsx::EVENTOS` (R#1 KB-9.75).

## Approval

Wagner aprovou Wave consolidada 2026-05-20.

## 8 dimensões

### 1. Layout grid

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Timeline vertical | linha vertical + bullets coloridos | ✅ `.fx-timeline` + `::before` | ✅ |
| Item card row | padding 12px border-bottom | ✅ `.fx-tl-item` | ✅ |
| Hero + filtros + body | FxShell padrão | ✅ reusado | ✅ |

### 2. Tipografia

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Badge tipo evento | 10.5px font-weight 600 pill | ✅ `.fx-tl-badge` | ✅ |
| cstat mono | 11px mono cinza | ✅ `<b>` mono inline | ✅ |
| Justificativa 12px | dim color | ✅ `.fx-tl-desc` | ✅ |

### 3. Densidade

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Bullet 12px com borda 2px white | offset-x -14px | ✅ `::before` | ✅ |
| Gap entre items | border-bottom 1px | ✅ idem | ✅ |
| Filtros gap 6px | idem padrão | ✅ idem | ✅ |

### 4. Iconografia

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Activity icon empty | lucide Activity 20px | ✅ idem | ✅ |

### 5. Cores por tipo

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| CC-e verde | ok-soft bg + ok text | ✅ `.fx-tl-badge.cce` + `.fx-tl-item.cce::before` | ✅ |
| Cancelamento vermelho | bad-soft + bad | ✅ `.cancel` | ✅ |
| EPEC âmbar | warn-soft + warn | ✅ `.epec` | ✅ |
| Manifesto rosa fis | fis-soft + fis | ✅ `.manifest` | ✅ |
| Inutilização âmbar (2026-12-03, UC-FEVT-12) | ponto `--fx-warn` (`fiscal-page.css`:146) | ✅ `[data-kind="inutilizacao"]` com `--warn`, chip "Inutilização (102)" entre Cancelamento e EPEC | ⏳ medir no deploy |

### 6. Animações

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Sem animação específica timeline | apenas hover bg row | ✅ `.fx-alert:hover` reaproveitado | n/a |

### 7. Estados condicionais

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Empty state | sem eventos → Activity + msg | ✅ `.fx-empty` | ✅ |
| Link emissão opcional | só renderiza se evento.emissao | ✅ condicional | ✅ |
| Justificativa opcional | só se truthy | ✅ condicional | ✅ |
| Filter "dias" select | 7/30/90 default 30 | ✅ `<select>` no header | ✅ |

### 8. Componentes reutilizados

| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| FxShell | shared | ✅ reusado | ✅ |
| Inertia Deferred | rows lazy load | ✅ idem | ✅ |
| router.visit pra link cross-página | navegação pra Fiscal/Nfe?focus=N | ✅ idem | ✅ |

## Medição de runtime — 2026-11-23 · produção (oimpresso.com) × espelho · tema claro nos dois

> A MESMA sonda (`design-diff.mjs --probe`, SHA-256 `358fd0f0…` conferido dentro da página da prod)
> nos dois lados, tema claro nos dois (o tema em que a prod abre; nada forçado). Espelho por
> `design-diff-lote.mjs --lado design --tema light`; papéis em
> `governance/design/targets/roles/Fiscal--Eventos.json`. O `--compare` do dono não rodou: a
> extensão do Chrome redige parte da saída da prod; os números abaixo são os campos que saíram inteiros.

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D4 | título | 22px · 700 | 22px · 600 | **DÍVIDA A FECHAR** (o mesmo `.fx-hero-l h1` das 7 telas; corrigido no Cockpit pelo #11363, que vale para todas) |
| D6 | botão primário | ausente | ausente | IGUAL |
| D7 | filtros | nenhum controle medido (a tela abre no estado vazio "Nenhum evento no período") | 5 chips em 1 linha | NÃO MEDI — sem dado na prod; o filtro pode depender de haver eventos |
| D8 | lista | estado vazio | linha do tempo com 5 itens | NÃO MEDI |

## Histórico

- **2026-05-20** — Wave consolidada PR #2.

## Medição de runtime — 2026-11-05 · veredito NÃO MEDI (rc=2) — D0

> Substitui, como estado atual, a rodada de 2026-09-08 logo abaixo. Aquela não chegou a comparar
> nada (staging com deploy defasado, temas diferentes) e caducou; fica como fato datado.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --incluir-comparadas --tema light --tela Fiscal/Eventos --base-url http://127.0.0.1:8000 --user-id <admin do biz seedado>` |
| onde | `design-smoke-ci.yml` por `workflow_dispatch` no branch de medição `claude/fiscal-lote5-medir-nao-mergear` (run [42085947187](https://github.com/wagnerra23/oimpresso.com/actions/runs/42085947187)), app efêmero buildado de `main` @ `7d997591d7`, seeds Visreg, login pelo `/_visreg-login` |
| tema | `light` forçado nos dois lados (`sameTheme: null`) |
| âncora | `node scripts/design/ancora.mjs Fiscal/Eventos` → `prototipo-ui/cowork/Wagner/fiscal-subpages.jsx` |
| veredito | **NÃO MEDI (rc=2) — D0** |

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D9 | subnav (fora da sonda, lido da assinatura de texto) | 7 abas | 9 abas (+ "MDF-e · CT-e", + "Tributação") | **ACHADO, decisão [W]** — o `fiscal-subnav.contract.json` e o `paginas-fiscais.tsx` têm 7; o `FX_TABS` do protótipo tem 9 |

- As regiões D9 (`data-contract`) quase não se casam por **nome**: a produção expõe `fiscal-subnav`, `debitos-conhecidos`, `sb-*` e as âncoras `fiscal-*`, o protótipo `procedencia`, `tabela-*`, `toolbar-*`. O comparador as registra como `SEM-DADO`, não como divergência.
- A produção mostrou o banner de consentimento de cookies por cima da tela; ele entra no texto medido, não nos estilos medidos.
- As duas telas **renderizaram a view certa** (assinatura de texto: protótipo "Eventos fiscais · Timeline append-only · 7 dias 30 dias 90 dias…"; produção "Eventos fiscais · Últimos 30d · 0 eventos…"). O portão D0 recusou porque nenhuma copy pinada em `governance/design/contracts/fiscal-eventos.contract.json` aparece num dos lados. Isto é divergência de **copy** entre os dois lados, não de estilo: o contrato tem de ser re-derivado do protótipo antes de a comparação de estilo poder rodar.

## Medição de runtime — 2026-09-08 · veredito NÃO MEDI (Onda 7)

> ⚠️ **Caducou em 2026-11-05** — ver a medição acima. Preservado como fato datado.


> Registro do passo 3 do método da Onda 7. O `status: approved` do frontmatter é de
> **2026-05-20** e NÃO foi revisado aqui — auto-declarado não prova paridade de hoje, e
> esta medição não conseguiu substituí-lo. O que segue é o recibo do que foi medido.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --tela Fiscal/Eventos --base-url https://staging.oimpresso.com` |
| veredito | **NÃO MEDI** (`rc=2`) — portão D0 recusou: identidade da view não provada |
| lado design | ✅ **renderizou** — 6/6 copies do contrato D0 presentes no render do espelho |
| lado prod | ❌ **não renderizou a tela** — o staging devolveu `RouteNotFoundException: Route [jana.acoes.index] not defined` (`Modules/Jana/Http/Controllers/DataController.php:295`) |
| causa | **deploy defasado do staging**, não divergência de fidelidade: a rota EXISTE no main (`Modules/Jana/Http/routes.php:157`). Quebra é geral — 4/4 telas de 3 módulos distintos (`/fiscal`, `/fiscal/nfe`, `/sells`, `/cliente`) devolvem a mesma exceção, porque o `MenuBuilder` do AppShell a consome |
| espelho (lado design) | fresco: bundle `2026-09-07T21:00Z` · `--preview-ds` COMPLETO · `ds-mirror-drift` 0 nos 4 temas · a âncora bate **sha256** com o manifesto do bundle |

⚠️ **Ao reabrir:** o D0 desta tela tem contrato (`governance/design/contracts/`), então a medição
volta a valer assim que o lado prod renderizar. Alinhar o tema com `--tema` — nesta rodada o
espelho veio `dark` e o alvo `light`, e comparar temas diferentes fabrica divergência falsa.

## 2026-12-21 — medição depois do #12853: /fiscal/eventos

Como foi medido: `design-diff.mjs --compare`, a mesma sonda (`--probe`) nos dois lados, escuro e
claro, janela de 2560 px com dpr 1 (o Chrome usado não reduz a janela, então o protótipo foi medido na
mesma largura). Produção: empresa 1, só leitura, depois do deploy do
[#12853](https://github.com/wagnerra23/oimpresso.com/pull/12853). Protótipo: `design-diff-lote.mjs
--lado design` com os papéis de `governance/design/targets/roles/`. A assinatura de texto do lado
produção foi cortada no `main` sem o corpo da tabela, com sequências de 6+ dígitos mascaradas, para não
levar dado de cliente para o arquivo de medição. As margens de 20/14 px (D7) aparecem em todas as vistas
e são a decisão [W] registrada no `Cockpit.charter.md` §"Margem da moldura". O menu lateral (SHELL) não
foi medido nesta rodada.

| Vista / item | Veredito | Detalhe |
|---|---|---|
| Layout, tipografia, cor, KPIs | igual | escuro e claro |
| Linha da tabela | não medida | o papel `tableRow` não está nos papéis desta tela, e a empresa 1 não tem evento nos últimos 30 dias |
| Margem da moldura (D7) | diferente, intencional | decisão [W] |

## 2026-12-21 — nova medição com a sonda corrigida (#12887)

Como foi medido: a sonda do [#12887](https://github.com/wagnerra23/oimpresso.com/pull/12887) (já no `main`),
nos dois lados, claro e escuro, janela de 2560 x 951 com dpr 1. Produção: empresa 1, só leitura, as 7
vistas da moldura Fiscal. Protótipo: `design-diff-lote.mjs --lado design` na mesma janela. Uma leitura
por lado (a ferramenta avisa que a montagem não foi conferida por segunda leitura). O menu lateral
(SHELL) entrou nesta rodada e deu as mesmas divergências em todas as vistas; elas são da moldura, não
desta tela, e ficam sem classificar aqui.

Sem mudança em relação à medição anterior: zero DIVERGE (bug) nos dois temas; a única diferença da
tela é a margem da moldura (D7), intencional por decisão [W].
