---
id: requisitos-fiscal-fiscal-sped-visual-comparison
tela: Fiscal/Sped
url: /fiscal/sped
status: approved
approver: wagner
approved_at: 2026-05-20
prototype_source: "prototipo-ui/.../fiscal-data.jsx SPED_PERIODOS/LIVROS"
implementation: resources/js/Pages/Fiscal/Sped.tsx
adr: 0107
---

# Visual Comparison — Fiscal/Sped (PR #3 Wave)

## Blueprint Cowork

`prototipo-ui/.../fiscal-data.jsx::SPED_PERIODOS/LIVROS`. **PR #3 entrega placeholder** — gerador SPED real em PR dedicado.

## Approval

Wagner aprovou Wave 3 final 2026-05-20 — placeholder consciente, notice claro "em desenvolvimento".

## 8 dimensões

### 1. Layout grid
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Notice banner topo | warn gradient bg | ✅ inline style | ✅ |
| Tabela períodos | comp/status/notas/valor/prazo/export | ✅ `.fx-table` | ✅ |

### 2. Tipografia
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Competência mono bold | format MM/YYYY | ✅ `.fx-mono.fx-strong` | ✅ |
| Valor mono right-aligned | brl helper | ✅ idem | ✅ |

### 3. Densidade
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Row padding default | igual outras tabelas | ✅ `.fx-table` | ✅ |

### 4. Iconografia
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Download icon export disabled | lucide 11px | ✅ idem | ✅ |
| Archive icon livros section | lucide 20px | ✅ idem | ✅ |

### 5. Status pill
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Aberto warn | warn-soft + warn | ✅ STATUS_META | ✅ |
| Pronto/Entregue ok | ok-soft + ok | ✅ idem | ✅ |

### 6. Notice "em desenvolvimento"
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Banner warn gradient | linear-gradient warn-soft → white | ✅ inline style | ✅ |
| Texto explicativo | ref MemCofre/NfeBrasil SPEC futuro | ✅ idem | ✅ |

### 7. Export disabled
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| Button download disabled | title hover | ✅ `<button disabled title="...">` | ✅ |

### 8. Reuso
| Aspecto | Cowork | Inertia | OK? |
|---|---|---|---|
| FxShell | shared | ✅ | ✅ |
| `.fx-table` + `.fx-sefaz` + `.fx-empty` | reaproveitados | ✅ | ✅ |
| brl helper | _lib | ✅ | ✅ |

## Medição de runtime — 2026-11-23 · produção (oimpresso.com) × espelho · tema claro nos dois

> A MESMA sonda (`design-diff.mjs --probe`, SHA-256 `358fd0f0…` conferido dentro da página da prod)
> nos dois lados, tema claro nos dois (o tema em que a prod abre; nada forçado). Espelho por
> `design-diff-lote.mjs --lado design --tema light`; papéis em
> `governance/design/targets/roles/Fiscal--Sped.json`. O `--compare` do dono não rodou: a
> extensão do Chrome redige parte da saída da prod; os números abaixo são os campos que saíram inteiros.

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D4 | título | 22px · 700 | 22px · 600 | **DÍVIDA A FECHAR** (o mesmo `.fx-hero-l h1` das 7 telas; corrigido no Cockpit pelo #11363, que vale para todas) |
| D4 | texto do título | "SPED e livros" | "SPED e livros fiscais" | **DÍVIDA A FECHAR** (rótulo) |
| D6 | botão primário | **ausente** | "Gerar TXT abril/2026" | **DÍVIDA A FECHAR** |
| D8 | colunas | 6: Competência · Status · Notas autorizadas · Valor autorizado · Prazo entrega · Export | 5: Competência · Notas · Situação · Prazo (heurística) · Valor autorizado | **DÍVIDA A FECHAR** — ordem, rótulos e a coluna Export |
| D8 | Status/Situação | pílula 99px **sem borda**, 12px 500 | pílula 999px **com borda**, 12px 600 | **DÍVIDA A FECHAR** (mesma família do Status do Cockpit) |
| D8 | Competência | botão 12px 600 mono | texto 14px 700, 2 blocos | **DÍVIDA A FECHAR** |
| D8 | tabela | `auto` · 5 linhas | `auto` · 5 linhas | IGUAL |

## Histórico

- **2026-05-20** — Wave 3 final, **placeholder consciente**. Gerador SPED EFD ICMS/IPI + PIS/COFINS em PR dedicado pós-MVP fiscal.

## Medição de runtime — 2026-11-05 · veredito NÃO MEDI (rc=2) — D0

> Substitui, como estado atual, a rodada de 2026-09-08 logo abaixo. Aquela não chegou a comparar
> nada (staging com deploy defasado, temas diferentes) e caducou; fica como fato datado.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --incluir-comparadas --tema light --tela Fiscal/Sped --base-url http://127.0.0.1:8000 --user-id <admin do biz seedado>` |
| onde | `design-smoke-ci.yml` por `workflow_dispatch` no branch de medição `claude/fiscal-lote5-medir-nao-mergear` (run [42085947187](https://github.com/wagnerra23/oimpresso.com/actions/runs/42085947187)), app efêmero buildado de `main` @ `7d997591d7`, seeds Visreg, login pelo `/_visreg-login` |
| tema | `light` forçado nos dois lados (`sameTheme: null`) |
| âncora | `node scripts/design/ancora.mjs Fiscal/Sped` → `prototipo-ui/cowork/Wagner/fiscal-subpages.jsx` |
| veredito | **NÃO MEDI (rc=2) — D0** |

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D9 | subnav (fora da sonda, lido da assinatura de texto) | 7 abas | 9 abas (+ "MDF-e · CT-e", + "Tributação") | **ACHADO, decisão [W]** — o `fiscal-subnav.contract.json` e o `paginas-fiscais.tsx` têm 7; o `FX_TABS` do protótipo tem 9 |

- As regiões D9 (`data-contract`) quase não se casam por **nome**: a produção expõe `fiscal-subnav`, `debitos-conhecidos`, `sb-*` e as âncoras `fiscal-*`, o protótipo `procedencia`, `tabela-*`, `toolbar-*`. O comparador as registra como `SEM-DADO`, não como divergência.
- A produção mostrou o banner de consentimento de cookies por cima da tela; ele entra no texto medido, não nos estilos medidos.
- As duas telas **renderizaram a view certa** (protótipo "SPED e livros fiscais · EFD-ICMS/IPI · layout CONFAZ…"; produção "SPED e livros · Apuração mensal · EFD ICMS-IPI…"). O D0 recusou por assimetria estrutural (7 × 1 copies do contrato `fiscal-sped.contract.json`, um lado só casou copy de shell). Mesma leitura do Eventos: divergência de copy, e o contrato precisa ser re-derivado do protótipo.

## Medição de runtime — 2026-09-08 · veredito NÃO MEDI (Onda 7)

> ⚠️ **Caducou em 2026-11-05** — ver a medição acima. Preservado como fato datado.


> Registro do passo 3 do método da Onda 7. O `status: approved` do frontmatter é de
> **2026-05-20** e NÃO foi revisado aqui — auto-declarado não prova paridade de hoje, e
> esta medição não conseguiu substituí-lo. O que segue é o recibo do que foi medido.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --tela Fiscal/Sped --base-url https://staging.oimpresso.com` |
| veredito | **NÃO MEDI** (`rc=2`) — portão D0 recusou: identidade da view não provada |
| lado design | ✅ **renderizou** — 6/6 copies do contrato D0 presentes no render do espelho |
| lado prod | ❌ **não renderizou a tela** — o staging devolveu `RouteNotFoundException: Route [jana.acoes.index] not defined` (`Modules/Jana/Http/Controllers/DataController.php:295`) |
| causa | **deploy defasado do staging**, não divergência de fidelidade: a rota EXISTE no main (`Modules/Jana/Http/routes.php:157`). Quebra é geral — 4/4 telas de 3 módulos distintos (`/fiscal`, `/fiscal/nfe`, `/sells`, `/cliente`) devolvem a mesma exceção, porque o `MenuBuilder` do AppShell a consome |
| espelho (lado design) | fresco: bundle `2026-09-07T21:00Z` · `--preview-ds` COMPLETO · `ds-mirror-drift` 0 nos 4 temas · a âncora bate **sha256** com o manifesto do bundle |

⚠️ **Ao reabrir:** o D0 desta tela tem contrato (`governance/design/contracts/`), então a medição
volta a valer assim que o lado prod renderizar. Alinhar o tema com `--tema` — nesta rodada o
espelho veio `dark` e o alvo `light`, e comparar temas diferentes fabrica divergência falsa.

## Medição 2026-12-02 — régua da competência (bloco de erro em vermelho)

Protótipo `fiscal-subpages.jsx` (`.fx-validacao`) × `/fiscal/sped` (biz=1). Em biz=1 a 11/2026 estava
**liberada** no dia; o estado bloqueado foi medido simulando, na própria tela, as classes que a variante
`destructive` aplica.

| Item | Protótipo | Produção bloqueada (antes) | Depois |
|---|---|---|---|
| Título | `--text` | vermelho `oklch(0.58 0.2 18)` | `oklch(0.22 0.01 80)` (texto) |
| Itens da régua | `--text-dim`, com ✓/✕ | vermelho a 90% | `oklch(0.55 0.012 90)` (dim) |
| Fundo | `--bg-2` | branco | `--fx-bg-2` |
| Borda quando bloqueada | laranja a 28% sobre a borda | borda neutra | laranja a 28% (`--warn`) |

Vale para a barra da página e para a régua repetida na gaveta da competência.

**Conferido em produção em 2026-12-02** (`/fiscal/sped`, biz=1, depois do deploy do #11771), agora com bloqueio
REAL: 12/2026 ("geração bloqueada", mês em aberto) mede título `oklch(0.22 0.01 80)`, itens `oklch(0.55 0.012 90)`,
fundo `oklch(0.965 0.004 90)` e borda laranja `oklch(0.8244 0.04768 83.84)`; 11/2026 (liberada) mantém a borda
neutra. Nenhum texto em vermelho.

## 2026-12-21 — medição depois do #12853: /fiscal/sped (SPED e livros)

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
| Linha da tabela | igual | 5 competências medidas |
| Botão primário "Gerar TXT" | igual | medido à mão (fundo, texto e borda nos dois temas): em produção ele é um `<a>`, e o papel `primary` do override só casa `<button>`, então o `--compare` não o viu |
| Texto cru no bloco de validação | diferente, no protótipo | o protótipo mostra `sped_simples_only_lock` em `validacao-competencia` (D9 snakeCru, DIVERGE fonte); a produção não |
| Margem da moldura (D7) | diferente, intencional | decisão [W] |

## 2026-12-21 — nova medição com a sonda corrigida (#12887)

Como foi medido: a sonda do [#12887](https://github.com/wagnerra23/oimpresso.com/pull/12887) (já no `main`),
nos dois lados, claro e escuro, janela de 2560 x 951 com dpr 1. Produção: empresa 1, só leitura, as 7
vistas da moldura Fiscal. Protótipo: `design-diff-lote.mjs --lado design` na mesma janela. Uma leitura
por lado (a ferramenta avisa que a montagem não foi conferida por segunda leitura). O menu lateral
(SHELL) entrou nesta rodada e deu as mesmas divergências em todas as vistas; elas são da moldura, não
desta tela, e ficam sem classificar aqui.

| Item da medição anterior | Agora | Detalhe |
|---|---|---|
| Texto cru no bloco de validação | resolvido | depois do [#12883](https://github.com/wagnerra23/oimpresso.com/pull/12883) o protótipo não mostra mais `sped_simples_only_lock`; o D9 não diverge |
| Layout, tipografia, cor, KPIs, linha da tabela | igual | claro e escuro, zero DIVERGE (bug) |
| Margem da moldura (D7) | diferente, intencional | decisão [W] |
