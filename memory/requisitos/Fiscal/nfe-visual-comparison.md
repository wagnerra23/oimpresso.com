---
id: requisitos-fiscal-nfe-visual-comparison
tela: Fiscal/Nfe
url: /fiscal/nfe
status: approved
approver: wagner
approved_at: 2026-05-20
prototype_source: "prototipo-ui/Oimpresso ERP Conunicação Visual. Ultimotopo/fiscal-page.jsx §9 FiscalNFePage"
implementation: resources/js/Pages/Fiscal/Nfe.tsx
adr: 0107
---

# Visual Comparison — Fiscal/Nfe (PR #1 #1183)

## Blueprint Cowork

`prototipo-ui/Oimpresso ERP Conunicação Visual. Ultimotopo/fiscal-page.jsx §9 FiscalNFePage` + `fiscal-page.css` + `fiscal-data.jsx` (R#1 KB-9.75 — design Cowork export tarball)

## Approval status (ADR 0107 / ADR 0114)

- ✅ Escopo design aprovado por Wagner 2026-05-20 (escolha "NF-e (página 2) — substitui UI atual" no kickoff)
- ✅ Implementação Inertia/React fiel 1:1 ao protótipo Cowork (port direto de selectors `.fx-*`)
- ⏳ Screenshot pós-merge biz=1 pra confirmar render real — `/mwart-override` registrado pra baseline ausente em Page nova

## Não-portado intencional neste PR (Non-Goals — Charter)

- ⌘K palette completa (PR #3)
- Mini-sparklines nos KPIs (Cockpit sub-página 1 — PR #2)
- Pulse animation em rejeitadas críticas (entra com KPIs cockpit)
- Cross-link Linkify V-*/OS-*/CNPJ completo (só V-* manual no drawer; Linkify global em PR #2)
- Ações mutação (Cancelar/Retransmitir/CC-e/Inutilizar — botões desabilitados, PR #4)

## 8 dimensões mwart-comparative

### 1. Layout grid

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Container raiz | `.fx-page` padding 18px 24px | ✅ scoped CSS idêntico | OK |
| Hero header | flex row + crumb subline | ✅ `.fx-hero` | OK |
| Sub-nav horizontal | flex wrap chips + footer sticky | ✅ `FxShell` componente | OK |
| Body table | full width card border-radius 10px | ✅ `.fx-table` | OK |

### 2. Hierarquia tipográfica

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Font família | IBM Plex Sans 13.5px corpo + Mono pra números | ✅ Google Fonts importado via AppShell | OK |
| Hero h1 | 20px font-weight 700 letter-spacing -0.015em | ✅ `.fx-hero-l h1` | OK |
| Número nota | Mono 13.5px bold + small modelo abaixo | ✅ `.fx-mono` em `<td>` | OK |
| SEFAZ pill code | Mono 11px font-weight 700 | ✅ `.fx-sefaz .code` | OK |

### 3. Densidade

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Altura linha tabela | ~48px (9px padding + 12.5px font + 9px) | ✅ `.fx-table td { padding: 9px 12px }` | OK |
| Espaçamento entre chips filtro | 6px gap | ✅ `.fx-filters { gap: 6px }` | OK |
| Padding cards sub-nav | 4px gap entre chips | ✅ `.fx-subnav { gap: 4px; padding: 4px }` | OK |
| Drawer width desktop | 480px | ✅ `.fx-drawer { width: 480px }` | OK |

### 4. Iconografia

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Set base | lucide-flavored (Search, FileText, RefreshCw, Shield, etc) | ✅ lucide-react importado | OK |
| Tamanho ícone botão | 12-13px | ✅ `size={12-13}` em buttons | OK |
| Ícone na chip filtro | size 11 inline | ✅ `<RefreshCw size={11}/>` na Janela 24h | OK |
| Ícone no drawer header | X size 16 (close button) | ✅ `<X size={16}/>` | OK |

### 5. Estados visuais

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Linha cursor (J/K) | `.fx-row-focus` outline 2px solid fis + bg fis-soft | ✅ `.fx-row-focus` | OK |
| Chip filtro ativo | bg fis + color white | ✅ `.fx-chip.active` | OK |
| Botão hover | opacity .85 (não-disabled) | ✅ `.fx-btn:hover:not(:disabled)` | OK |
| Botão disabled | opacity .4 + cursor not-allowed | ✅ `.fx-btn:disabled` | OK |
| Hover tabela | bg fx-bg-2 | ✅ `.fx-table tbody tr:hover td` | OK |
| Empty state | card border-dashed + center text | ✅ `.fx-empty` | OK |

### 6. Atalhos teclado

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| 1-7 sub-páginas | `useEffect` listener com FX_PAGES.short | ✅ `FxShell` useEffect navega | OK |
| J/K navegação | cursor state + ArrowDown/ArrowUp | ✅ `Nfe.tsx` useEffect handler | OK |
| Enter abre drawer | `setOpened(dataRows[cursor])` | ✅ idem | OK |
| ESC fecha drawer | listener keydown ESC | ✅ `NotaDrawer` useEffect | OK |
| ⌘K placeholder | botão visível mas desabilitado neste PR | ✅ `disabled title="Em PR #3"` | OK |

### 7. Persistência / state

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Filtros URL | mockou via window state | ✅ Inertia `router.visit(data)` querystring | melhor (URL-shareable) |
| Cursor state | local useState | ✅ idem | OK |
| Drawer open | local useState `opened` | ✅ idem | OK |
| Partial reload | mockou via re-render | ✅ Inertia `only:['rows','counts','filters']` + `<Deferred>` | melhor (server-side scope automático) |

### 8. Componentes compartilhados

| Aspecto | Cowork | Inertia | Status |
|---|---|---|---|
| Shell envelope | `FxShell` wrapper 7 sub-páginas | ✅ `_components/FxShell.tsx` reusável | OK |
| Drawer slide-in | `NotaDrawer` reusável (qualquer cstat) | ✅ `_components/NotaDrawer.tsx` | OK |
| Helpers prazo | `prazoCancel`, `prazoCCe`, `brl`, `truncKey`, `formatDoc` | ✅ `_lib/fiscal-helpers.ts` | OK |
| SEFAZ codes map | `SEFAZ_CODES` 100/110/220/539/691/778/999 | ✅ Controller `sefazCodes()` + prop pra frontend | OK |
| Mapa "Jana sugere" | `SEFAZ_ACTIONS` receita por cstat | ✅ `_lib/jana-sugere.ts` + `_components/JanaSugere.tsx` (2026-12-18: texto da tabela oficial da SEFAZ, só botões com ação, aviso ao cliente na denegada; UC-FNFE-95) | OK |

## Medição de runtime — 2026-11-23 · produção (oimpresso.com) × espelho · tema claro nos dois

> A MESMA sonda (`design-diff.mjs --probe`, SHA-256 `358fd0f0…` conferido dentro da página da prod)
> nos dois lados, tema claro nos dois (o tema em que a prod abre; nada forçado). Espelho por
> `design-diff-lote.mjs --lado design --tema light`; papéis em
> `governance/design/targets/roles/Fiscal--Nfe.json`. O `--compare` do dono não rodou: a
> extensão do Chrome redige parte da saída da prod; os números abaixo são os campos que saíram inteiros.

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D4 | título | 22px · 700 | 22px · 600 | **DÍVIDA A FECHAR** (o mesmo `.fx-hero-l h1` das 7 telas; corrigido no Cockpit pelo #11363, que vale para todas) |
| D4 | texto do título | "NF-e · NFC-e" | "NF-e · NFC-e" | IGUAL |
| D6 | botão primário | "Emitir", presente (desabilitado nesta empresa) | "Emitir", presente | IGUAL na presença; cor não comparável (estado desabilitado) |
| D7 | filtros | 8 botões em 1 linha: Todas · Autorizadas · Rejeitadas · Janela 24h · Processando + 3 | 5 chips em 1 linha: Todas · Pra resolver hoje · Janela 24h aberta · Aguardando SEFAZ · Só balcão (NFC-e) | **DÍVIDA A FECHAR** — conjunto e rótulos diferentes |
| D8 | colunas | 5: Número · Chave / destinatário · Status SEFAZ · Valor · Emissão | 7: seleção · Tipo · Número · Cliente / chave · Status · Prazo · Valor | **DÍVIDA A FECHAR** — faltam seleção, Tipo e Prazo; a prod tem Emissão, que o protótipo não tem |
| D8 | Número | mono 14px 700, 2 blocos | mono 14px 700, 2 blocos | IGUAL |
| D8 | Status | texto 12px 700, **sem pílula** | pílula 999px com borda, 12px 600 | **DÍVIDA A FECHAR** |
| D8 | Valor | mono 13px 700, à direita | mono à direita, com as ações XML/PDF na mesma célula | **DÍVIDA A FECHAR** — ações por linha ausentes |

## Medição de runtime — 2026-11-30 · gaveta da nota · produção × protótipo · 1280px, tema claro

> Mesma sonda de inventário nos dois lados (rótulos e estilo computado, sem dado de cliente).
> Produção lida no Chrome logado, num quadro de 1280px. O #11550 ajustou a `NotaDrawerV2`, que só
> o Cockpit usa; esta tela importa a `NotaDrawer` (`Nfe.tsx:31`) e ficou de fora.

| campo | produção (antes desta correção) | protótipo (`FxNotaDrawer`) | correção |
|---|---|---|---|
| largura / título | 520px · 18px/600 | 520px · 18px/600 | já igual |
| título | "NFe 8427", tipo e série numa linha `small` acima | "NF-e 8427 · série 1" e "destinatário · data" abaixo | igualado |
| seções | Status SEFAZ · Destinatário · Operação | (status sem título) · Destinatário e operação | igualado, campos na ordem do protótipo |
| rodapé | Reconsultar SEFAZ · XML · DANFE (cinza) · CC-e (âmbar) · Cancelar (vermelho sólido) | Baixar XML · Baixar DANFE · Carta de correção · Cancelar nota (texto vermelho) · Retransmitir (roxo) | igualado; as ações de CC-e, cancelar e retransmitir continuam as mesmas |

~~⚠️ **Não medido ainda:** o resultado no runtime depois do deploy.~~ Medido no mesmo dia, abaixo.

### Depois do deploy do #11653 — 2026-11-30 · produção × protótipo · 1280px, tema claro

> Produção lida no Chrome logado (só leitura, quadro de 1280px, linha 1 da lista clicada); protótipo
> renderizado do espelho no mesmo tema. Estilo computado dos dois lados, sem dado de cliente.

| campo | produção | protótipo | veredito |
|---|---|---|---|
| largura | 520px | 520px | IGUAL |
| título | "NF-e N · série S", 18px/600 | igual | IGUAL |
| seção | "Destinatário e operação", 10.5px/600 maiúscula | igual | IGUAL |
| campos | Destinatário · Documento · UF · Venda · Modelo · Chave · Valor total | igual | IGUAL |
| Baixar XML / Baixar DANFE / Carta de correção | fundo branco, texto `oklch(0.5 0.01 80)`, borda `oklch(0.9 0.004 90)` | idem | IGUAL |
| Cancelar nota | texto `oklch(0.58 0.21 25)`, borda `oklch(0.788 0.076 67.25)`, fundo branco | idem | IGUAL |

Baixar XML e Baixar DANFE seguem desabilitados (Non-Goal do charter). Retransmitir não foi medido:
a primeira linha da lista era autorizada, e o botão só aparece em nota rejeitada.

### Seções da gaveta abaixo do destinatário — 2026-12-17 · código × protótipo

> A medição de 2026-11-30 comparou a forma das partes que existiam e não listou as que faltavam. Lido no
> `FxNotaDrawer` (`fiscal-page.jsx`) e no `NotaDrawer.tsx` do main, e conferido na gaveta de produção.

| seção do protótipo | produção antes | agora |
|---|---|---|
| Itens | ausente | **feito** (UC-FNFE-88): XML da nota, ou linhas da venda quando não há XML |
| Eventos SEFAZ | ausente | **feito** (UC-FNFE-88): sem autor, como na tela Eventos |
| Auditoria | ausente | **feito** (UC-FNFE-88): registro de alterações da nota |
| Etapa ("O que pode acontecer daqui") | ausente | **DÍVIDA A FECHAR**: a NF-e não tem etapas no sistema (ADR 0435) e o painel não existe em React |
| Cobrança | ausente | **DÍVIDA A FECHAR**: falta buscar o título no Financeiro · **feito em 2026-12-22** (UC-FNFE-97): título, vencimento, situação e valor da venda, pelo contrato `CobrancaDasVendas` |
| Arquivos · E-mails | ausente | **DÍVIDA A FECHAR**: não há registro de envio de e-mail por nota; download de XML/DANFE é Non-Goal do charter |

Produção mostra a mais os prazos "cancelar em" e "CC-e em" ao lado do selo; o protótipo não mostra.

### Paginação da lista — 2026-12-17 · código × protótipo

O `FxNotasPage` do protótipo termina a lista com "N–M de T · N por página · Anterior · página / total ·
Próxima". A produção não tinha rodapé: o servidor paginava de 50 em 50 e a tela não pedia a página
seguinte. **Fechado** (UC-FNFE-91) com o mesmo rodapé do Cockpit, pedindo a página ao servidor. O padrão
segue 50 por página, e não os 8 do protótipo, para não mudar o que o operador vê ao abrir a tela; 8 e 25
ficam na caixa. O hint "J/K navega · ↵ abre · N emite" do rodapé do protótipo fica de fora: a tela já tem o
rodapé de atalhos, e "N emite" não existe (emissão só pela venda).

## Histórico

- **2026-05-20** — Wagner aprovou escopo PR #1 = NF-e sub-página 2. Implementação fiel ao prototype Cowork (port direto). Screenshot baseline visual será criada em PR #2 quando Cockpit (sub-página 1) tiver dados reais agregados. Override `/mwart-override` registrado pra visual-regression CI.

## Referências

- [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — Processo MWART canônico único caminho
- [ADR 0107](../../decisions/0107-emendation-0104-visual-comparison-gate-f3.md) — Emenda 0104 visual-comparison gate F3
- [ADR 0114](../../decisions/0114-prototipo-ui-cowork-loop-formalizado.md) — prototipo-ui Cowork loop formalizado
- Charter: `resources/js/Pages/Fiscal/Nfe.charter.md`
- RUNBOOK: `memory/requisitos/Fiscal/RUNBOOK-nfe.md`
- SPEC: `memory/requisitos/Fiscal/SPEC.md`

## Medição de runtime — 2026-11-05 · veredito DIVERGE (bug) · 3

> Substitui, como estado atual, a rodada de 2026-09-08 logo abaixo. Aquela não chegou a comparar
> nada (staging com deploy defasado, temas diferentes) e caducou; fica como fato datado.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --incluir-comparadas --tema light --tela Fiscal/Nfe --base-url http://127.0.0.1:8000 --user-id <admin do biz seedado>` |
| onde | `design-smoke-ci.yml` por `workflow_dispatch` no branch de medição `claude/fiscal-lote5-medir-nao-mergear` (run [42085947187](https://github.com/wagnerra23/oimpresso.com/actions/runs/42085947187)), app efêmero buildado de `main` @ `7d997591d7`, seeds Visreg, login pelo `/_visreg-login` |
| tema | `light` forçado nos dois lados (`sameTheme: true`) |
| âncora | `node scripts/design/ancora.mjs Fiscal/Nfe` → `prototipo-ui/cowork/Wagner/fiscal-page.jsx` |
| veredito | **DIVERGE (bug) · 3** |

| dim | campo | produção | protótipo | veredito |
|---|---|---|---|---|
| D4 | título `font-weight` | 700 | 600 | **DÍVIDA A FECHAR** — Δ 100 |
| D6 | primary hue | `oklch(0.9 0.004 90)` | `oklch(0.55 0.15 295)` | DIVERGE (bug) — Δ 205° |
| D6 | primary lightness | 0.9 | 0.55 | DIVERGE (bug) — Δ 0.35 |
| D9 | subnav (fora da sonda, lido da assinatura de texto) | 7 abas | 9 abas (+ "MDF-e · CT-e", + "Tributação") | **ACHADO, decisão [W]** — o `fiscal-subnav.contract.json` e o `paginas-fiscais.tsx` têm 7; o `FX_TABS` do protótipo tem 9 |

- As regiões D9 (`data-contract`) quase não se casam por **nome**: a produção expõe `fiscal-subnav`, `debitos-conhecidos`, `sb-*` e as âncoras `fiscal-*`, o protótipo `procedencia`, `tabela-*`, `toolbar-*`. O comparador as registra como `SEM-DADO`, não como divergência.
- A produção mostrou o banner de consentimento de cookies por cima da tela; ele entra no texto medido, não nos estilos medidos.
- O par D6 bate com o que a rodada de 2026-09-08 já explicou (`governance/design/targets/roles/Fiscal--Nfe.json`): o primário medido é o botão "Emitir" desabilitado, porque o tenant do harness não tem certificado. Nesta rodada isso **não foi re-verificado no DOM**; fica como hipótese consistente, não como recibo.

## Medição de runtime — 2026-09-08 · veredito NÃO MEDI (Onda 7)

> ⚠️ **Caducou em 2026-11-05** — ver a medição acima. Preservado como fato datado.


> Registro do passo 3 do método da Onda 7. O `status: approved` do frontmatter é de
> **2026-05-20** e NÃO foi revisado aqui — auto-declarado não prova paridade de hoje, e
> esta medição não conseguiu substituí-lo. O que segue é o recibo do que foi medido.

| eixo | resultado |
|---|---|
| comando | `node scripts/design/design-diff-lote.mjs --tela Fiscal/Nfe --base-url https://staging.oimpresso.com` |
| veredito | **NÃO MEDI** (`rc=2`) — portão D0 recusou: identidade da view não provada |
| lado design | ✅ **renderizou** — 6/6 copies do contrato D0 presentes no render do espelho |
| lado prod | ❌ **não renderizou a tela** — o staging devolveu `RouteNotFoundException: Route [jana.acoes.index] not defined` (`Modules/Jana/Http/Controllers/DataController.php:295`) |
| causa | **deploy defasado do staging**, não divergência de fidelidade: a rota EXISTE no main (`Modules/Jana/Http/routes.php:157`). Quebra é geral — 4/4 telas de 3 módulos distintos (`/fiscal`, `/fiscal/nfe`, `/sells`, `/cliente`) devolvem a mesma exceção, porque o `MenuBuilder` do AppShell a consome |
| espelho (lado design) | fresco: bundle `2026-09-07T21:00Z` · `--preview-ds` COMPLETO · `ds-mirror-drift` 0 nos 4 temas · a âncora bate **sha256** com o manifesto do bundle |

⚠️ **Ao reabrir:** o D0 desta tela tem contrato (`governance/design/contracts/`), então a medição
volta a valer assim que o lado prod renderizar. Alinhar o tema com `--tema` — nesta rodada o
espelho veio `dark` e o alvo `light`, e comparar temas diferentes fabrica divergência falsa.

## Medição 2026-12-01 — grupo A (abas, fontes, checkbox, linhas) · tema claro

Mesma sonda (computed style) nos dois lados: protótipo `prototipo-ui/cowork/Wagner/fiscal-page.jsx`
(1568×900, tema claro) × `https://oimpresso.com/fiscal/nfe` (biz=1). Tema escuro **não medido** nesta rodada.

| Item | Protótipo | Produção | Veredito |
|---|---|---|---|
| Barra de abas do módulo (fonte, tamanho, padding, altura, sublinhado) | 13px/500 · ativo 600 · 36px · `0 14px` | idêntico | **igual** |
| Barra de abas do módulo — quantas | 9 (inclui MDF-e · CT-e e Tributação) | 7 | **diferente** — 2 telas não existem na produção |
| Fileira de filas NF-e (55) · NFC-e (65) · Entrada (XML) | não existe (o protótipo filtra por "Todos os tipos" + chips) | `.fx-subtabs` | **corrigido** — decidido em 2026-12-01: fileira removida, caixa "Todos os tipos · N / NF-e / NFC-e" no lugar, padrão = todos |
| Chips de filtro (Todas, Autorizadas…) | 28px · 12,5px/400 · ativo roxo-claro · tom só no contador mono 10,5/700 | 24px · 12px/500 · ativo roxo sólido · tom no chip inteiro · contador 10px/600 | **diferente** → corrigido em `_lib/chip-filtro.ts` (NF-e, NFS-e, Eventos, DF-e, SPED) |
| Blocos de aviso (Alert) | título 13/600 · texto 12,5 | 14 / 14 · `<small>` 10,8–11,2 | **diferente** → corrigido em `fiscal-cockpit.css`, escopo `.fx-page` (conferido injetando a regra na produção: 13 / 12,5 / 11,5) |
| Checkbox do grid | nativo 13×13 | DS 16×16, raio 6 | **diferente, aceito** — decidido em 2026-12-01: segue o DS (16px) por enquanto, apesar de visualmente pior; reabrir quando o DS revisar o Checkbox |
| Altura da linha do grid | padding `10px 14px`, line-height 18,125 | idêntico | **igual** no estilo; a altura varia só pelo conteúdo (motivo de rejeição em 2 linhas) |
| Fonte das células e do cabeçalho | IBM Plex Sans 12,5 / th 10,5/600 caixa-alta | idêntico | **igual** |
| Botões da aba Certificado | `fx-btn` 12,5px | `Button` 14px | **diferente** — não corrigido nesta rodada |

## Medição 2026-12-02 — grupo B (linha clicada e lupa da busca) · tema claro

| Item | Protótipo | Produção antes | Veredito |
|---|---|---|---|
| Linha sob o cursor (J/K) | `tr.cursor`: um contorno de 2px na linha inteira, sem fundo | `.fx-row-focus td`: fundo roxo-claro **e** contorno de 2px em cada célula (grade roxa) | **corrigido** — contorno único no `<tr>`; conferido injetando a regra na produção |
| Nota aberta (clicada) | `tr.sel`: só fundo `--accent-soft` | mesma classe do cursor (fundo + grade) | **corrigido** — NF-e e Cockpit ganham `.sel` na nota aberta (fundo `--fis-soft`) |
| Ícone do campo de busca | lupa (`search`) | `FileSearch` (documento com lupa) | **corrigido** — `Search` do lucide |
| Altura da linha | — | — | **igual** (medido no grupo A) |

**Conferido em produção em 2026-12-02** (`/fiscal/nfe`, biz=1, depois do deploy do #11770): nota aberta = `.sel`
com fundo `oklch(0.945 0.045 295)` e sem contorno; cursor = `.fx-row-focus` com contorno sólido de 2px no `<tr>`
e células sem fundo; ícone da busca = `lucide-search`. A caixa "Todos os tipos" ainda mede 2233px: a correção
dela (#11768) não estava mergeada no momento da conferência.

## Medição 2026-12-02 — tema escuro (as 7 abas)

Produção em dark (`.dark` + `data-theme` no `html` e no `.cockpit`), cada aba aberta de verdade e lida duas vezes
(só vale leitura estável: em iframe invisível a transição de cor não termina e a leitura sai errada).

- **Superfície clara no escuro:** zero nas 7 abas (Notas fiscais, NF-e · NFC-e, NFS-e, Eventos, Manifesto DF-e,
  Certificado, SPED e livros). Controle positivo: um bloco branco injetado na tela foi acusado.
- **Chip de filtro ativo:** no escuro ficava com o MESMO fundo do inativo (`oklab(0.34 … / 0.3)`), só o texto roxo
  marcava a seleção — a variante `outline` do Button escreve `dark:bg-input/30` e `dark:border-input`. O protótipo
  pinta o ativo com `--accent-soft` nos dois temas. **Corrigido** em `_lib/chip-filtro.ts` com variantes `dark:`;
  conferido com `tailwind-merge` que as classes de escuro do `outline` saem do chip ativo.
- **Protótipo no escuro: não medido.** O navegador do painel ficou oculto e o Chrome não alcança o servidor local;
  a comparação desta rodada é contra a regra do protótipo (`fiscal-page.css`), não contra o render dele.

## Medição 2026-12-02 — protótipo no escuro (painel visível) × produção

Agora com o protótipo renderizado no escuro, a mesma sonda nos dois lados mostrou que o roxo do Fiscal
**não clareava no escuro** (`--fis` ficava em `0.55`), enquanto o protótipo e o resto do sistema
(`--cw-accent` dark, [W] 2026-11-23) usam `0.70` com tinta escura por cima. E a barra de ações em lote
divergia nos dois temas.

| Escuro | Protótipo | Produção antes | Depois (injetado na produção, leitura estável) |
|---|---|---|---|
| Botão "Emitir" | fundo `0.70` · texto `0.14 0.02 295` | fundo `0.55` · texto branco | fundo `0.70` · texto `0.14 0.02 295` |
| Sublinhado da aba ativa | `0.70` | `0.55` | `0.70` |
| Texto do chip ativo | `0.70` | `0.55` | `0.70` |
| Barra de lote | fundo roxo suave `0.33 0.09 295`, texto `0.94` | fundo `0.94` com texto **branco** (ilegível) | fundo `0.32 0.06 295`, texto `0.94` |

No claro, a barra de lote também passa à forma do protótipo (`.fx-bulk`): fundo `--fis-soft`, borda roxa a 35%,
texto normal — antes era barra escura com texto branco.

Diferença que fica, declarada: o fundo suave usa `0.32 0.06 295` (o `--cw-accent-soft` do sistema) contra
`0.33 0.09 295` do protótipo. Igualar esse token é mudança do sistema inteiro, não do Fiscal.

## Medição 2026-12-02 — depois do deploy do #11801 · produção · claro × escuro

`/fiscal/nfe`, biz=1. Tema trocado em `.cockpit[data-theme]` (é onde o app liga o escuro; trocar só o
`<html>` deixa o tema pela metade e mede errado). Transições desligadas só durante a leitura, porque
com a aba em segundo plano a cor fica parada no meio da animação. Duas leituras iguais por tema.

| Item | claro | escuro |
|---|---|---|
| Botão "Emitir" (fundo · tinta · contraste) | `0.55` · branco · 5,17 | `0.70` · `0.14 0.02 295` · 7,08 |
| Sublinhado da aba ativa | `0.55` | `0.70` |
| Barra de lote: texto sobre o fundo | 14,48 | 10,89 |
| Barra de lote: botões | 5,95 | 5,56 |

### Texto claro sobre fundo colorido (pendência do tema escuro)

Das seis regras de `fiscal-cockpit.css` com texto branco, **quatro não têm uso**: nenhum `.tsx` monta
`.fx-btn.danger`, `.fx-btn.warn`, `.fx-chip.danger.active` nem `.fx-chip-action.primary` (os botões
viraram `<Button>` via `btnProps`, e os chips usam `--fis-soft`). `.fx-dfe-act:hover` não pinta fundo.
Medido o que aparece de fato:

| Elemento vivo | claro antes → depois | escuro antes → depois |
|---|---|---|
| `btnProps('warn')` (branco → `text-warning-foreground`) | 2,72 → 6,62 | 2,32 → 7,75 |
| `.fx-action-flash` (branco → `--fx-surface`) | 17,14 → 17,14 | 1,18 → 11,47 |
| `btnProps('danger')` (`destructive` do DS, sem mudança) | 4,74 | 8,60 |

Diferença de forma declarada, sem ação: no protótipo o botão de perigo é contornado (texto vermelho),
na produção é o `destructive` sólido do DS.

## Diferença declarada 2026-12-03 — sem "Emitir" no topo

O protótipo mantém o primário "Emitir". A produção tira o botão (que estava desabilitado à espera de um
EmitirSheet): NF-e e NFC-e são emitidas **só pelas vendas** (decisão do dono, a mesma da NFS-e). A linha
D6 acima ("presente, desabilitado") é fato datado. "Inutilizar faixa" continua no topo: não emite nota.

## Dívidas da lista de 2026-11-30, conferidas no código — 2026-12-17

> A tabela de 2026-11-30 (D4–D8) ficou com cinco "DÍVIDA A FECHAR". Conferido no `Nfe.tsx` e no
> `fiscal-cockpit.css` do `main` em 2026-12-17: quatro já estavam fechadas por PRs posteriores, e a quinta
> (filtros) fecha neste PR. As linhas antigas ficam como estavam, porque registram a medição daquela data.

| dim | item de 2026-11-30 | estado em 2026-12-17 |
|---|---|---|
| D4 | título 22px · 700 (protótipo 600) | **fechado**: `.fx-hero-l h1` com `font-weight: 600` |
| D8 | colunas | **fechado**: seleção · Tipo · Número · Cliente / chave · Status · Prazo · Valor, como no protótipo |
| D8 | Status sem pílula | **fechado**: `.fx-sefaz` com pílula e motivo abaixo na rejeitada |
| D8 | ações XML/PDF por linha | **fechado**: botões XML e PDF na célula de valor |
| D7 | filtros: conjunto e rótulos | **fechado neste PR** (UC-FNFE-90): visões salvas do protótipo (Todas · Pra resolver hoje · Janela 24h aberta · Aguardando SEFAZ · Só balcão (NFC-e)), caixa de situação com "Autorizadas", e "Filtro manual" quando nenhuma visão bate |

O chip "Janela 24h" da produção levava o ícone `RefreshCw`; a visão "Janela 24h aberta" do protótipo não
tem ícone, e ele saiu. "Só serviço (NFS-e)" fica de fora porque a NFS-e tem tela própria, como o protótipo
faz ao filtrar as visões pelo tipo da página.

**Defeito achado na conferência:** a situação "Janela 24h" não filtrava a lista no servidor
(`buildRowsPayload` não tinha o caso `cancelaveis`): o contador respeitava a janela e a lista vinha inteira.
Corrigido com a mesma regra do contador (UC-FNFE-89).

## Busca por cliente e CNPJ — 2026-12-17 · código × protótipo

O protótipo busca por "nº, cliente, CNPJ, chave" e mostra o cliente em cada linha. A produção lia o
cliente só de `metadata` da nota, que nenhuma emissão grava: medido em produção, 21 de 21 notas com
"Cliente / chave" em "—", 9 delas ligadas a uma venda com cliente. **Fechado** (UC-FNFE-92): a lista lê o
cliente da venda (razão social antes do nome, como o emissor, e o CPF/CNPJ do cadastro) e a busca acha por
nome, razão social ou dígitos do documento. Nota sem venda segue "—": não há de onde tirar o cliente sem
ler o XML de cada linha.

## Filtro pelo cliente da linha — 2026-12-18 · código × protótipo

No protótipo o nome do cliente é um botão: clicar filtra a lista por ele e mostra "Filtrando por cliente:
<nome> ×". O Cockpit já fazia isso no navegador; a lista de NF-e não fazia. **Fechado** (UC-FNFE-93), com o
filtro no servidor (`?cliente=`), porque a lista é paginada lá. Diferença declarada: no protótipo trocar a
situação ou a visão também limpa o cliente; aqui o filtro de cliente só sai pelo ×, para não mexer nos
filtros do topo, que o #12680 está reescrevendo.

## Botões "Eventos" e "Enviar p/ contabilidade" — 2026-12-18

O topo do protótipo (`FxNotasPage`) tem, antes do "Emitir", **Eventos** com o total e **Enviar p/
contabilidade**, que abre o `FxContabilDrawer`. A produção não tinha nenhum dos dois na lista (UC-FNFE-94).
Entram antes de "Inutilizar faixa", na mesma ordem, e a gaveta segue a forma do protótipo: título,
competência e destinatário; Pré-checagem do pacote; Conteúdo; Histórico de envios; rodapé com "Enviar por
e-mail" (primário) e "Baixar pacote (ZIP)"; cada saída com a confirmação do que vai junto e o aviso.

Diferenças declaradas, por o dado do protótipo não existir no pacote real:

| item | protótipo | produção | por quê |
|---|---|---|---|
| total do botão Eventos | todos os eventos da demonstração | eventos e faixas inutilizadas dos últimos 30 dias | é o total que a tela de Eventos abre (janela padrão 30 dias) |
| competência | fixa no cabeçalho | escolha entre o mês atual e os cinco anteriores, padrão o mês anterior | o pacote ao contador é do mês fechado, como no envio agendado |
| pré-checagem | inclui DF-e manifestadas e SPED pronto | notas que entram, notas de teste e rejeitadas fora (as de teste desde 2026-12-23, UC-FNFE-98), certificado, contador | DF-e e SPED não vão no pacote; mostrar seria prometer o que ele não leva |
| conteúdo | NF-e, NFS-e e eventos | NF-e, NFC-e e canceladas | o pacote (US-NFE-073) leva só XML de NF-e e NFC-e autorizadas e canceladas |
| histórico | e-mail e download | só e-mail | o download não é registrado; o histórico é o de `nfe_envios_contador` |
| confirmação | modal do protótipo | mesma forma do `LoteSaidaModal` (inline), com a data do envio anterior quando o mês já foi enviado | o reenvio é pedido explícito |

## 2026-12-21 — medição depois do #12853: /fiscal/nfe (NF-e · NFC-e)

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
| Tipografia (D4), cor (D6), KPIs (D8) | igual | escuro e claro |
| Filtros | igual: uma linha nos dois lados | conferido no DOM em produção, escuro, 2560: a faixa `fiscal-nfe-filters` tem 30 px de altura, e busca, as duas caixas e a densidade estão na mesma linha. O D2 `filtro linhas` deu 2 porque a sonda agrupa o topo dos controles em faixas de 6 px: as caixas começam em y=134 (faixa 132) e os botões de densidade, que são 4 px mais baixos e centrados, em y=137 (faixa 138). Os conjuntos medidos também não são os mesmos: em produção, caixas e densidade; no protótipo, os chips de situação (`.fx-chips > .fx-chip`), que a produção trocou pela caixa "Todos status" (decisão do dono, 2026-12-01) |
| Coluna 0 da linha | igual na função, diferente no tamanho (pelo mapa de componentes) | é a caixa de seleção nos dois lados, e as duas recebem foco pelo teclado. O protótipo usa `<input type="checkbox">` nativo (13 px); a produção usa o `Checkbox` do DS (16 px, um `<button role="checkbox">`), que é a tradução declarada em `governance/design/component-registry.json` ("input type=checkbox nativo" → `Checkbox`). O D8 `alcancavel` acusou só porque a sonda conta `<button>` como clicável e não conta `<input>`. Igualar os 13 px exigiria mudar o `Checkbox` do DS, que é decisão [W] |
| Coluna Prazo | não medida | sem nota com prazo aberto na empresa 1: as 21 notas mostram "—" na coluna, então não há pílula para comparar com a do protótipo (o `--compare` acusou mono, tamanho e pílula, mas comparando "—" com um prazo) |
| Botão primário do cabeçalho | diferente, intencional | decisão [W] de 2026-12-02 (NFS-e) e 2026-12-03 (NF-e e NFC-e): emissão só pelas vendas, `resources/js/Pages/Fiscal/Cockpit.charter.md:42`. Não se cria o botão. Medido: o protótipo tem "Emitir" primário; em produção o cabeçalho tem só "Inutilizar faixa" (outline) |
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
| Filtros | igual, e a sonda também diz igual | `filtro linhas` não diverge mais nos dois temas: a sonda conta linhas pela sobreposição vertical das caixas, e não por faixas de 6 px |
| Coluna 0 da linha | a sonda não acusa mais | as duas células saem como `CHECKBOX`; segue valendo a diferença de tamanho (13 px × 16 px) registrada acima, que é do `Checkbox` do DS |
| Coluna Prazo | ainda não medida | o `--compare` ainda acusa mono, tamanho e pílula, pelo mesmo motivo: as notas da empresa 1 mostram "—" no prazo |
| Tipografia, cor, KPIs | igual | claro e escuro |
| Margem da moldura (D7) | diferente, intencional | decisão [W] |
