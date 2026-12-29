#!/usr/bin/env node
// @ts-check
/**
 * design-diff.mjs — comparador DETERMINÍSTICO design(Cowork vivo) × produção, por MEDIÇÃO.
 *
 * POR QUE EXISTE (Wagner 2026-07-07, strike 2): a comparação design×prod vinha sendo feita
 * "no olho" (screenshot + eu declaro "estruturalmente igual") e ERROU — perdeu o alinhamento
 * dos KPI (center na prod × left no design) e o dark-mode invisível. Essa classe de erro
 * ("comparação rasa / no olho") já tinha acontecido em 06/07 (gerou o PROTOCOLO-COMPARACAO-
 * RUNTIME) — repeti em 07/07. Pela regra two-strikes (LICOES_CODE §two-strikes, LC-06), strike 2
 * = vira DEFESA MECÂNICA. Esta é a defesa: o veredito vem de um DIFF MEDIDO, não de olhar.
 * Realiza o `/design-diff` PREVISTO na ADR 0299. Espelha o split do `cowork-mirror-freshness.mjs`.
 *
 * ── O SPLIT (o node não fala MCP; computed-style precisa de browser) ──────────────
 *   1. PROBE (browser):  `--probe` imprime a sonda JS CANÔNICA. O agente injeta ela via
 *      Chrome MCP `javascript_tool` em CADA aba (prod + design render), passando o mapa de
 *      papéis daquele lado em `window.__DD_ROLES` (as CLASSES diferem — `.fin-stat` na prod,
 *      `.os-stat` no design — mas o PAPEL é o mesmo). A sonda devolve um snapshot medido.
 *   2. COMPARE (node puro): `--compare prod.json design.json [--check]` → veredito POR DIMENSÃO,
 *      determinístico + testável. `--check` sai 1 se houver DIVERGE(bug).
 *
 *   A mesma sonda nos dois lados = ninguém "compara no olho": a régua é idêntica e medida.
 *
 * ── DIMENSÕES (do PROTOCOLO-COMPARACAO-RUNTIME; D8 é a que faltava, o buraco de 07/07) ──
 *   D2 layout      — nº de linhas visuais da barra de filtro · contagem de KPI · overflow-x
 *   D4 tipografia  — font-size e font-weight do título · font-size do valor do KPI
 *   D6 cor         — bg do primary (accent) · cor do texto do KPI (contraste no tema)
 *   D8 ALINHAMENTO — text-align de label/valor do KPI + a TAG (button↔center-default × div↔left)
 *   D9 TEXTO       — CLASSE DE FORMATO por região [data-contract]: data ISO × dd/mm/aaaa,
 *                    valor cru com separador (hard_delete) impresso como rótulo. Não é diff de
 *                    string (mock × dado real seria ruído puro) — é a FORMA que se compara.
 *                    Adicionada em 2026-08-26: até então só computed-style era diffável, e a
 *                    classe de defeito que mais escapa na travessia é textual.
 *
 *   ── LINHA DA TABELA (2026-08-27) — não é dimensão nova ──────────────────────────
 *   D2/D4/D6/D8 SEMPRE declararam a célula de tabela no protocolo — a D4 lista "…valor do
 *   KPI, LINHA DA TABELA" e a D6 lista "accent, PILLS (radius/border/saturação), estados".
 *   A mecanização implementava MENOS que a dimensão declarava: media só título, KPI e
 *   primary. Resultado medido: link que virou texto morto, sub-linha em mono que sumiu e
 *   pílula sem cor nem dot passavam por baixo do comparador inteiro, com todos os gates
 *   verdes. Reportado por [W] em 2026-08-27 nas colunas "Vinculado a" e "Classificação"
 *   da Arquivos/Index. Agora a sonda mede a linha (papel `tableRow`) e cada sinal sai
 *   rotulado com a dimensão CANÔNICA dele — mono/peso→D4, cor/pílula→D6, tag→D8,
 *   nº de blocos→D2. Compara por ÍNDICE de coluna: a ordem já é lei do contrato-de-tela.
 *
 *   (D1 comportamento/rede, D3 ícones, D5 footer, D7 densidade ficam no protocolo como passos
 *    do agente. Honesto: o tool NÃO substitui o protocolo, MECANIZA a parte medível dele.
 *    E o que a D9 NÃO cobre está declarado nela: copy em inglês — que a ADR 0271 onda 2 deixou
 *    no juiz manual ao deletar o pr-ui-judge.yml — e valor cru de UMA palavra, indistinguível
 *    de palavra legítima por forma. §"não-goals".)
 *
 *   ── SHELL / SIDEBAR (2026-08-28) — escopo NOVO, não dimensão nova ──────────────
 *   Tudo acima mede a TELA. O SHELL (sidebar) ficava fora de TODA máquina de comparação,
 *   e não por esquecimento: o `style-fingerprint.mjs` o EXCLUI de propósito (`window.__ROOT__`,
 *   "mata o ruído de shell/sidebar ~600 miss/célula na Unificado"). Resultado medido em
 *   2026-08-28: o sidebar divergia do design em 19 propriedades e nenhuma máquina disse nada —
 *   3 foram achadas por amostragem no olho, as outras 16 só apareceram quando alguém ENUMEROU.
 *   O valor desta parte é ENUMERAR; amostrar já se sabia fazer.
 *
 *   Config em `window.__SB_ROLES` = { <papel>: '<seletor CSS DESTE lado>' } — mesma premissa
 *   do resto: o SELETOR difere por lado, o PAPEL é o mesmo. `--shell-roles` imprime o mapa
 *   medido pra colar nos dois lados.
 *
 *   ⚠️ O QUE ESTE ESCOPO NÃO FAZ, E É DE PROPÓSITO: ele NÃO diz de quem é a culpa. Diferença
 *   de shell tem três causas e nenhuma é decidível por medição —
 *      DECIDIDA      alguém escolheu (ex.: a prod ter um atalho que o design não tem)
 *      DERIVA        ninguém escolheu; foi acontecendo
 *      DESIGN-ANDOU  o design mudou e a prod ficou na versão anterior
 *   Por isso o veredito é `DIVERGE (a classificar)`, nunca `(bug)`: a máquina REPORTA,
 *   o humano CLASSIFICA. O que já foi classificado como DECIDIDA entra por `--declarado
 *   <arquivo.json>` (allowlist por ENTRADA, com motivo obrigatório — nunca embutida aqui,
 *   senão a régua fica vermelha permanente e vira ruído que se aprende a ignorar).
 *
 *   Enforcement não se declara aqui em tempo presente (apodrece): quem manda em "isto
 *   bloqueia merge?" é a branch protection, e o dono é `governance/required-checks-baseline.json`.
 *   O que este arquivo oferece é a flag `--check-shell`, que existe para quem quiser exit≠0.
 *   O `--check` histórico segue olhando SÓ `DIVERGE (bug)` — shell não avermelha o que já existia.
 *
 * ── TOLERÂNCIA (chip G8, 2026-08-14) ─────────────────────────────────────────────
 *   As bandas destas dimensões estavam inline (±2px de título, ±8° de matiz, ±0,1 de luminância).
 *   Agora vêm de `TOLERANCIAS` (style-fingerprint.mjs) — UM dono para os dois comparadores, senão
 *   os dois números drifam no primeiro ajuste. Cada eixo lá carrega a RAZÃO do valor, e a fronteira
 *   (um caso logo abaixo, um logo acima) está travada no `--selftest` dos dois lados.
 *   Importar o módulo é seguro: ele só roda CLI quando é o entrypoint (guard `ehEntrypoint`).
 *
 * Uso:
 *   node scripts/design/design-diff.mjs --probe                       # imprime a sonda pra injetar
 *   node scripts/design/design-diff.mjs --probe --min                 # a mesma sonda reduzida (~13 KB), pra colar à mão; exit 2 sem esbuild
 *   Papéis opcionais em __DD_ROLES: `cartao` (seletor do cartão de seção: margem e espaço dos
 *   cartões, além da do título) e `componentes` ({ nome: seletor } — pareia pelo NOME, não pela ordem).
 *   node scripts/design/design-diff.mjs --probe --salvar prod         # sonda que GRAVA prod.json (download) e devolve recibo
 *   node scripts/design/design-diff.mjs --recibo prod.json --esperado <fnv>      # confere o arquivo contra o recibo (0/1/2)
 *   node scripts/design/design-diff.mjs --probe --partes prod [--tam 6000]  # sonda que guarda o snapshot NA ABA e devolve recibo + nº de partes
 *   node scripts/design/design-diff.mjs --parte prod <i>              # JS que devolve a parte i (string JSON) — grave a saída como veio
 *   node scripts/design/design-diff.mjs --juntar prod.json p0 p1 ... --esperado <fnv> [--fnv-partes a,b,...]  # junta e confere (0/1/2)
 *   node scripts/design/design-diff.mjs --compare prod.json design.json          # relatório
 *   node scripts/design/design-diff.mjs --compare prod.json design.json --check  # exit 1 se DIVERGE(bug)
 *   node scripts/design/design-diff.mjs --compare prod.json design.json --json   # saída JSON
 *   node scripts/design/design-diff.mjs --compare prod.json design.json --contrato <c.json>
 *                                                                   # D0: prova que os 2 lados sao a MESMA tela
 *   node scripts/design/design-diff.mjs --shell-roles                 # mapa de papéis do SHELL, pra colar nos 2 lados
 *   node scripts/design/design-diff.mjs --compare p.json d.json --check-shell            # exit 1 se o SHELL divergir
 *   node scripts/design/design-diff.mjs --compare p.json d.json --check-drawer           # exit 1 se a GAVETA divergir, 2 se não mediu
 *   node scripts/design/design-diff.mjs --compare p.json d.json --declarado decl.json    # allowlist {campo,motivo}
 *   node scripts/design/design-diff.mjs --selftest                    # fixture hermético (reproduz 07/07)
 */

import { readFileSync, writeFileSync, rmSync, mkdirSync, copyFileSync, mkdtempSync, existsSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { TOLERANCIAS, diffCampo, parseCor } from './style-fingerprint.mjs';

/* ─────────────────────────────────────────────────────────────────────────────
 * A SONDA CANÔNICA (roda no browser via Chrome MCP javascript_tool).
 * Config por lado em window.__DD_ROLES = { kpi, title, primary, filterControls, tableRow }
 * (seletores CSS). `tableRow` = a PRIMEIRA linha de dados da tabela; as classes diferem
 * entre os lados (ex.: `.arq-lista tbody tr` no protótipo × `table tbody tr` na prod),
 * mas o papel é o mesmo — que é a premissa do split desde o início.
 * Devolve o snapshot medido — MESMA função nos dois lados.
 * Exportada como string pra `--probe` imprimir e o agente injetar igual nos dois.
 * ─────────────────────────────────────────────────────────────────────────── */
export const PROBE_SOURCE = /* js */ `(() => {
  const R = window.__DD_ROLES || {};
  const cs = (el) => el ? getComputedStyle(el) : null;
  const q = (sel) => sel ? document.querySelector(sel) : null;
  const qa = (sel) => sel ? [...document.querySelectorAll(sel)] : [];
  // VISIBILIDADE dos papéis principais (2026-11-27). Até aqui título, primary, KPI e a linha
  // da tabela saíam de querySelector cru: o PRIMEIRO no DOM, visível ou não. Medido no
  // protótipo da Devolução V3.2, a lista continua no DOM, escondida, quando se abre a etapa
  // "Nova devolução" — e 'table.tb tbody tr' mediu a tabela ESCONDIDA (DV-0232...) no lugar
  // da visível (V-1051...), com resultado plausível. Agora cada papel pega o primeiro elemento
  // com caixa (largura e altura > 0). Seletor que só casa elemento oculto deixa o papel NÃO
  // MEDIDO e conta em 'roles.ocultos' — nunca vira medida de algo que o usuário não vê.
  // O shell e a gaveta já usavam este filtro (papelInfo, abaixo).
  const visivelEl = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const ocultos = {};
  const primeiroVisivel = (nome, sel) => {
    const todos = qa(sel);
    const el = todos.find(visivelEl) || null;
    if (!el && todos.length) ocultos[nome] = todos.length;
    return el;
  };
  const visualRows = (els) => {
    // nº de linhas visuais = faixas verticais que NÃO se sobrepõem. Um controle entra na
    // linha corrente quando o seu centro vertical cai dentro dela.
    // Antes (até 2026-12-21) agrupava o topo arredondado a múltiplos de 6px, e um controle
    // mais baixo e centrado na mesma linha caía na faixa vizinha. Medido em /fiscal/nfe:
    // caixas em y=134 (faixa 132) e botões de densidade em y=137 (faixa 138) numa faixa
    // única de 30px davam "2 linhas", e o --compare acusou D2 bug sobre filtros numa linha.
    const caixas = els.map((e) => e.getBoundingClientRect()).filter((r) => r.top >= 0 && r.height > 0)
      .sort((a, b) => a.top - b.top);
    let linhas = 0, fundo = -Infinity;
    for (const r of caixas) {
      const centro = r.top + r.height / 2;
      if (centro <= fundo) { fundo = Math.max(fundo, r.bottom); continue; }
      linhas += 1; fundo = r.bottom;
    }
    return linhas;
  };
  // KPI
  const kpiTodos = qa(R.kpi);
  const kpiEls = kpiTodos.filter(visivelEl).slice(0, 8);
  if (!kpiEls.length && kpiTodos.length) ocultos.kpi = kpiTodos.length;
  const kpi = ocultos.kpi ? null : {
    count: kpiEls.length,
    tag: kpiEls[0] ? kpiEls[0].tagName : null,
    overflowX: (() => { const p = kpiEls[0] && kpiEls[0].parentElement; return p ? p.scrollWidth > p.clientWidth + 2 : null; })(),
    items: kpiEls.map((el) => {
      const c = cs(el); const small = el.querySelector('small,[class*="label"]');
      // O VALOR do KPI: tenta a marcação semântica e, se ela não existir, cai no
      // MAIOR texto-folha dentro do card. O fallback existe porque seletor de
      // classe é cego a utility-first: o KpiCard canon marca o valor com
      // 'text-2xl', sem "value" no nome, então [class*="value"] devolvia null e a
      // tipografia do VALOR saía NÃO-MEDIDA — ponto cego silencioso, que é pior
      // que divergência (o relatório fica igual ao de quem mediu e bateu).
      // "O valor é o maior texto do card" vale por construção nos dois lados.
      // Conservador: só roda quando o seletor falha — onde já funcionava, nada muda.
      let b = el.querySelector('b,[class*="value"]');
      if (!b) {
        b = [...el.querySelectorAll("*")]
          .filter((e) => (e.textContent || "").trim() && !e.children.length)
          .sort((x, y) => parseFloat(cs(y).fontSize) - parseFloat(cs(x).fontSize))[0] || null;
      }
      return {
        label: (el.textContent || '').replace(/\\s+/g, ' ').trim().slice(0, 14),
        textAlign: c.textAlign,
        alignItems: c.alignItems,
        textColor: c.color,
        smallAlign: small ? cs(small).textAlign : null,
        valueFontPx: b ? Math.round(parseFloat(cs(b).fontSize)) : null,
      };
    }),
  };
  // título
  const t = primeiroVisivel('title', R.title); const tc = cs(t);
  const title = t ? { fontPx: Math.round(parseFloat(tc.fontSize)), weight: tc.fontWeight, color: tc.color } : null;
  // primary (accent)
  const p = primeiroVisivel('primary', R.primary); const pc = cs(p);
  const primary = p ? { bg: pc.backgroundColor, color: pc.color, border: pc.borderTopColor } : null;
  // filtro (barra) — nº de linhas visuais dos controles
  const filterEls = R.filterControls ? qa(R.filterControls) : [];
  // LINHA DA TABELA — âncora que a D4 e a D6 do PROTOCOLO-COMPARACAO-RUNTIME JÁ declaram
  // ("título da página, título da lista, valor do KPI, LINHA DA TABELA" / "accent, PILLS
  // (radius/border/saturação), estados") e que a mecanização nunca implementou: as duas
  // dimensões mediam só título/KPI/primary. O resultado é que divergência de célula —
  // link que virou texto morto, sub-linha em mono que sumiu, pílula que perdeu cor e dot —
  // passava por baixo do comparador inteiro. Reportado por [W] em 2026-08-27 olhando as
  // colunas "Vinculado a" e "Classificação" da Arquivos/Index.
  //
  // Compara POR ÍNDICE de coluna, porque a ordem já é pinada pelo contrato-de-tela.
  // Mede só o que sobrevive à diferença de DOM e de tema entre os dois lados:
  //   · mono       — família monoespaçada é decisão de design, não de tema
  //   · corPropria — a célula pinta o texto, ou herda o da linha? (comparar a cor CRUA
  //                  entre lados seria ruído: temas diferentes, tokens diferentes)
  //   · tag        — BUTTON/A significa "é alcançável"; SPAN significa "virou texto morto"
  //   · pill       — presença + raio + borda + dot: é o vocabulário da D6 pra estado
  //   · blocos     — quantos textos a célula tem (a sub-linha existe ou sumiu?)
  // ⚠️ As duas heurísticas abaixo nasceram ERRADAS e foram consertadas por MEDIÇÃO no
  // protótipo vivo (2026-08-27), antes de qualquer veredito. Ficam registradas porque
  // quem for "simplificar" isto vai reintroduzir os dois:
  //
  //  1. TEXTO por folha (exigir que o elemento nao tenha filhos) perde todo elemento que
  //     tem texto E filho — o caso mais comum. A coluna Disco do protótipo reportava ZERO
  //     blocos tendo texto. Agora conta NÓS DE TEXTO por TreeWalker, como a D9 já fazia.
  //  2. PÍLULA por seletor de CLASSE (badge/pill/chip) é cega no protótipo, onde o
  //     StatusBadge é um span com estilo INLINE e nenhuma classe. Medido: 0 pílulas em 7
  //     colunas que visivelmente têm uma. Agora detecta por FORMA — raio maior ou igual a
  //     metade da altura — que atravessa tanto a classe utilitária do repo quanto o
  //     borderRadius inline do protótipo.
  // DEDUPLICA por elemento-pai. Contar NÓS de texto infla: interpolação JSX parte o texto
  // em vários nós dentro do MESMO elemento — medido em produção 2026-08-27, a célula
  // "Vinculado a" tem um único <span> com {dono_tipo} #{dono_id} e a sonda contava 3.
  // O efeito não era ruído: o veredito saía INVERTIDO (prod "com mais blocos" que o design,
  // quando na verdade ela tinha perdido a sub-linha). Bloco visual = elemento que carrega
  // texto, não nó de texto.
  const textosDe = (raiz) => {
    const w = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT, {
      acceptNode: (n) => ((n.nodeValue || '').trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT),
    });
    const vistos = new Set();
    for (let n = w.nextNode(); n; n = w.nextNode()) if (n.parentElement) vistos.add(n.parentElement);
    return [...vistos];
  };
  // COR DA CÉLULA SEM TEXTO (2026-10-14). Célula só-ícone (ações: <a>/<button> com svg)
  // tem ZERO blocos de texto, e o 'some' sobre lista vazia devolvia false — 'herda a da
  // linha' sem ter medido nada. Medido no staging da Arquivos/Index: linha
  // oklch(0.22 0.01 80), o <a> e o svg da col6 em oklch(0.55 0.012 90) — a célula PINTA,
  // e a régua acusava 'col6.cor' por não-medição. Sem texto, quem carrega a cor é o
  // controle (o svg herda via currentColor); sem texto E sem controle, a resposta é null
  // (não medido) — nunca false, que o comparador lia como 'herda'.
  const corDaCelula = (td, paisDeTexto, corDaLinha) => {
    if (paisDeTexto.length) return paisDeTexto.some((e) => cs(e).color !== corDaLinha);
    const controles = [...td.querySelectorAll('a,button,svg')];
    if (!controles.length) return null;
    return controles.some((e) => cs(e).color !== corDaLinha);
  };
  const celulaInfo = (td, corDaLinha) => {
    const paisDeTexto = textosDe(td);
    const alvo = paisDeTexto[0] || td;
    const ca = cs(alvo);
    const ca0 = cs(td); // a CÉLULA, não o filho que carrega o texto — ver 'align' abaixo
    const pill = [...td.querySelectorAll('*')].find((e) => {
      // Pílula é RÓTULO DE ESTADO, nunca controle. Sem este corte, botão só-ícone redondo
      // casa por forma: medido no protótipo em 2026-08-27, a coluna de ações reportava
      // pílula (1 FP em 7 colunas). O corte é semântico, não sintático — some o FP e as
      // duas pílulas reais (Classificação, Vence em) continuam sendo vistas.
      if (/^(BUTTON|A)$/.test(e.tagName) || e.closest('button,a')) return false;
      const r = e.getBoundingClientRect();
      const raio = parseFloat(cs(e).borderTopLeftRadius) || 0;
      const txt = (e.textContent || '').trim();
      return r.height > 0 && raio >= r.height / 2 - 1 && txt.length > 0 && txt.length <= 24;
    });
    const cp = pill ? cs(pill) : null;
    const dot = pill
      ? [...pill.querySelectorAll('*')].some((e) => {
          const r = e.getBoundingClientRect();
          return !(e.textContent || '').trim() && r.width > 0 && r.width <= 10 && Math.abs(r.width - r.height) <= 2;
        })
      : false;
    // GEOMETRIA (2026-08-27, 2ª leva). O que a 1ª leva desta sonda NÃO via — e por isso
    // atravessou o comparador inteiro: LARGURA, ALINHAMENTO e ESTADO DE LINHA. O protótipo
    // declara 'columns[] = {width, align, mono}' e 'rows[].state'; do trio, só o 'mono'
    // tinha medida aqui, e foi o único que chegou na produção. Reportado por [W].
    //
    // 'align' é medido no PRÓPRIO <td>, não num filho — e essa escolha É o achado: a prod
    // escrevia 'text-right' num <span> DENTRO da célula, o que não alinha a célula nem o
    // cabeçalho. Medir o filho teria dito "tem right" e passado verde.
    //
    // Largura em FRAÇÃO da linha, nunca em px: os dois lados renderizam em containers de
    // largura diferente, e px cru seria ruído garantido. Fração é comparável — mas fica
    // como DADO no relatório, sem veredito próprio: em 'table-layout:auto' a largura é
    // consequência do conteúdo, e emitir bug sobre ela seria acusar o dado. Quem manda é
    // o 'tableLayout' (abaixo), que é decisão de design e não depende de dado nenhum.
    const rTd = td.getBoundingClientRect();
    const rLinha = td.parentElement ? td.parentElement.getBoundingClientRect() : null;
    const alinha = (v) => (v === 'start' ? 'left' : v === 'end' ? 'right' : v);
    return {
      // Caixa de seleção é a MESMA coisa nos dois lados, seja o input checkbox nativo
      // (protótipo) ou o Checkbox do DS, que é um button role=checkbox (registry:
      // "input type=checkbox nativo" → Checkbox). Antes (até 2026-12-21) só button e a
      // contavam: o input nativo saía "sem elemento clicavel" e o D8 acusava a coluna de
      // seleção do Fiscal. Ela vem antes de button,a, porque o Checkbox do DS É um button.
      tag: td.querySelector('input[type="checkbox"],[role="checkbox"]') ? 'CHECKBOX'
        : ((td.querySelector('button,a') || {}).tagName || null),
      align: alinha(ca0.textAlign),
      larguraPct: rLinha && rLinha.width > 0 ? Math.round((rTd.width / rLinha.width) * 1000) / 10 : null,
      mono: paisDeTexto.some((e) => /mono/i.test(cs(e).fontFamily)),
      corPropria: corDaCelula(td, paisDeTexto, corDaLinha),
      // Sem Math.round (2026-11-30): o passo real de fontSize no corpus é 0,5px (ver
      // TOLERANCIAS.tipografia), e arredondar fazia 12,5 e 13 saírem iguais.
      fontPx: Math.round(parseFloat(ca.fontSize) * 100) / 100,
      weight: ca.fontWeight,
      blocos: paisDeTexto.length,
      selecao: !!td.querySelector('input[type="checkbox"]'),
      pill: pill
        ? { radius: cp.borderTopLeftRadius, borda: cp.borderTopWidth !== '0px', bg: cp.backgroundColor, dot }
        : null,
    };
  };
  const linhaEl = R.tableRow ? primeiroVisivel('tableRow', R.tableRow) : null;
  // CABEÇALHO DE CADA COLUNA (2026-11-27). O comparador pareava célula por ÍNDICE, e uma
  // coluna a mais de um lado desalinhava todas as seguintes. Medido na Nova devolução: a prod
  // tem a caixa de seleção como 1ª coluna e o protótipo não, então "Venda" da prod caía contra
  // "Cliente" do protótipo e assim por diante. Aqui sai o texto do cabeçalho de cada coluna
  // (a última linha visível do thead, expandindo colspan) para o comparador alinhar por ele.
  // Sem thead (grade de div, tabela sem cabeçalho), o campo fica null e o pareamento segue
  // por índice, como antes.
  // TEXTO VISÍVEL do cabeçalho (2026-11-30). textContent lê também o rótulo só para leitor de
  // tela (sr-only): na Nova devolução a prod tem "Ações" escondido na coluna do botão e o
  // protótipo deixa o th vazio, e o comparador acusava cabeçalho diferente onde os dois lados
  // mostram a mesma coisa (nada). Aqui só entra texto cujo elemento tem caixa maior que 1x1 px
  // (o textoVisivel dos contratos, mais abaixo, filtra display/visibility e não pega sr-only).
  const textoNaTela = (el) => {
    let s = '';
    for (const n of el.childNodes) {
      if (n.nodeType === 3) s += n.textContent;
      else if (n.nodeType === 1) {
        const r = n.getBoundingClientRect();
        if (r.width <= 1 && r.height <= 1) continue;
        s += textoNaTela(n);
      }
    }
    return s;
  };
  // TIPOGRAFIA DO CABEÇALHO (2026-11-30). O texto do <th> já saía (pareamento), mas o
  // estilo dele não: na Nova devolução o cabeçalho 10,5px/600/maiúsculas/0,42px só foi
  // conferido por getComputedStyle à mão. Mede o elemento que carrega o texto (o <th> ou um
  // filho dele). Cabeçalho sem texto, ou só para leitor de tela (caixa de 1px), fica null:
  // ninguém vê essa tipografia, e compará-la seria acusar o que não aparece.
  const cabecalhosTipo = [];
  const tipoDoCabecalho = (th) => {
    const alvo = [th, ...th.querySelectorAll('*')].find((e) => [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()));
    if (!alvo) return null;
    const r = alvo.getBoundingClientRect();
    if (r.width <= 1 || r.height <= 1) return null;
    const c = cs(alvo);
    const ls = c.letterSpacing === 'normal' ? 0 : parseFloat(c.letterSpacing);
    return {
      fontPx: Math.round(parseFloat(c.fontSize) * 100) / 100,
      weight: c.fontWeight,
      transform: c.textTransform || null,
      letterSpacing: Number.isFinite(ls) ? Math.round(ls * 100) / 100 : null,
    };
  };
  // TABELA DENTRO DE TABELA (2026-12-01). querySelectorAll('thead tr') desce nas tabelas
  // aninhadas: na Nova devolução › Usar esta venda (protótipo), a tabela de tributos mora numa
  // célula da tabela de itens, e a sonda ficava com a última linha do thead INTERNO (CST/Base/
  // Valor, 10px/0,5) no lugar de ITEM/SALDO/RESOLUÇÃO (10,5px/0,42). Cabeçalho, corpo e colgroup
  // saem só das seções que são filhas diretas da tabela da linha, e as linhas são filhas diretas
  // dessas seções.
  const filhosDaTabela = (tb, tag) => [...tb.children].filter((c) => c.tagName === tag).flatMap((s) => [...s.children]);
  const cabecalhos = (() => {
    const tb = linhaEl ? linhaEl.closest('table') : null;
    const trs = tb ? filhosDaTabela(tb, 'THEAD').filter(visivelEl) : [];
    const tr = trs[trs.length - 1];
    if (!tr) return null;
    const out = [];
    for (const th of tr.children) {
      const n = Math.max(1, parseInt(th.getAttribute('colspan') || '1', 10) || 1);
      const txt = textoNaTela(th).replace(/\\s+/g, ' ').trim();
      const tipo = tipoDoCabecalho(th);
      for (let k = 0; k < n; k++) { out.push(txt); cabecalhosTipo.push(tipo); }
    }
    return out;
  })();
  const celulas = linhaEl
    ? [...linhaEl.children].map((td, i) => ({ col: i, cabecalho: cabecalhos ? (cabecalhos[i] ?? null) : null, cabecalhoTipo: cabecalhos ? (cabecalhosTipo[i] ?? null) : null, ...celulaInfo(td, cs(linhaEl).color) }))
    : null;
  // TABELA — o nível acima da célula, e é dele que sai o único sinal de geometria que NÃO
  // depende de dado. 'table-layout' é decisão de design pura: 'fixed' significa "as larguras
  // são declaradas e mandam"; 'auto' significa "o conteúdo decide". Quando o design declara
  // largura por coluna e a prod está em 'auto', TODA divergência de largura é consequência
  // deste único fato — reportá-lo é apontar a causa, não o sintoma.
  //
  // 'colunasDeclaradas' conta <col> com largura: é a forma canônica de declarar geometria em
  // tabela HTML, e a ausência dela do lado da prod é o que se conserta.
  //
  // 'linhasComEstado' é o 'rows[].state' do protótipo medido por CONSEQUÊNCIA (trilha =
  // box-shadow; apagado = opacity < 1), nunca por nome de classe — classe é cega ao estilo
  // inline do protótipo, que foi o erro já consertado na detecção de pílula. Veredito dele é
  // sempre SINAL, nunca bug: a contagem depende do DADO (o mock vence em 2031, a prod não),
  // e um sinal que não distingue "capacidade ausente" de "nenhuma linha nesse estado hoje"
  // não pode reprovar ninguém. Mesma regra do 'blocos'.
  const tabelaEl = linhaEl ? linhaEl.closest('table') : null;
  const corpo = tabelaEl ? filhosDaTabela(tabelaEl, 'TBODY') : [];
  const tabela = tabelaEl
    ? {
        tableLayout: cs(tabelaEl).tableLayout,
        colunasDeclaradas: filhosDaTabela(tabelaEl, 'COLGROUP').filter((c) => {
          const w = cs(c).width;
          return w && w !== 'auto' && w !== '0px';
        }).length,
        linhas: corpo.length,
        linhasComEstado: corpo.filter((tr) => {
          const c = cs(tr);
          const daCelula = [...tr.children].some((td) => cs(td).boxShadow !== 'none');
          return c.boxShadow !== 'none' || daCelula || parseFloat(c.opacity) < 1;
        }).length,
      }
    : null;
  // D9 — CLASSE DE FORMATO do texto visível, por região [data-contract].
  // NAO e diff de string: o prototipo tem mock e a prod tem dado real, entao comparar
  // texto cru seria 100% ruido. O que se compara e a FORMA — "22/08/2031" e "2026-09-07"
  // sao o mesmo dado em classes diferentes, e e a classe que denuncia.
  // Exclui code/pre/kbd pela MESMA fronteira do ds/no-db-jargon-in-ui: ali nome de coluna
  // ou rota e doc tecnica intencional, nao jargao vazando. O atributo title tambem fica
  // fora por construcao (textContent nao o le) — e onde o canon manda por o tecnico.
  const CLASSES = [
    ['dataIso', /\\b\\d{4}-\\d{2}-\\d{2}\\b/g],
    ['dataBr', /\\b\\d{2}\\/\\d{2}\\/\\d{4}\\b/g],
    ['snakeCru', /\\b[a-z][a-z0-9]*(?:_[a-z0-9]+)+\\b/g],
  ];
  const textoVisivel = (raiz) => {
    const w = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT, {
      acceptNode: (n) => {
        if (!(n.nodeValue || '').trim()) return NodeFilter.FILTER_REJECT;
        for (let e = n.parentElement; e && e !== raiz.parentElement; e = e.parentElement) {
          if (/^(CODE|PRE|KBD|SCRIPT|STYLE)$/.test(e.tagName)) return NodeFilter.FILTER_REJECT;
          const c2 = getComputedStyle(e);
          if (c2.display === 'none' || c2.visibility === 'hidden') return NodeFilter.FILTER_REJECT;
        }
        return NodeFilter.FILTER_ACCEPT;
      },
    });
    const partes = [];
    for (let n = w.nextNode(); n; n = w.nextNode()) partes.push(n.nodeValue);
    return partes.join(' ').replace(/\\s+/g, ' ').trim();
  };
  const contratos = qa('[data-contract]').map((el) => {
    const t = textoVisivel(el);
    const classes = {}; const exemplos = {};
    for (const par of CLASSES) {
      par[1].lastIndex = 0;
      const m = t.match(par[1]) || [];
      classes[par[0]] = m.length;
      if (m.length) exemplos[par[0]] = [...new Set(m)].slice(0, 3);
    }
    return { nome: el.getAttribute('data-contract'), classes, exemplos };
  });
  // ── SHELL (sidebar) — 2026-08-28 ──────────────────────────────────────────────
  // Config em 'window.__SB_ROLES' = { <papel>: '<seletor CSS DESTE lado>' }. Aceita também
  // '__DD_ROLES.shell' pra quem preferir passar um objeto só. Ausente ⇒ 'shell: null' ⇒ o
  // comparador diz SEM-DADO — nunca "igual" por omissão (§5 2026-07-29).
  //
  // Mede o PRIMEIRO elemento VISÍVEL de cada papel (rect > 0). Item de sidebar é população
  // homogênea por construção: o que diverge do design diverge no conjunto, e medir o primeiro
  // visível evita que um item colapsado (rail fechado, grupo recolhido) dite a medida.
  const S = window.__SB_ROLES || R.shell || null;
  const CSS_SHELL = ['height', 'minHeight', 'padding', 'margin', 'gap', 'display', 'alignItems',
    'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform',
    'color', 'backgroundColor', 'borderRadius', 'borderWidth', 'borderColor', 'opacity', 'width',
    'boxShadow', 'textDecorationLine'];
  const normFam = (v) => String(v || '').replace(/["']/g, '').replace(/,\\s*/g, ',');
  const px1 = (n) => Math.round(n * 10) / 10;
  // 'base' restringe a busca a uma raiz (a GAVETA usa: '.mfg-ing' não pode casar a lista da
  // página atrás dela). 'ocultos' conta o que casou mas tem caixa 0 — a divisória sem borda
  // do painel da ordem (2026-10-19) existia e não desenhava, e sem a contagem isso virava
  // "seletor não casou", que é outra coisa.
  // (visivelEl é definido no topo da sonda: os papéis principais usam o mesmo filtro.)
  const papelInfo = (sel, base) => {
    let todos;
    try { todos = base ? [...base.querySelectorAll(sel)] : qa(sel); }
    catch (e) { return { seletor: sel, n: 0, ocultos: 0, css: null, caixa: null, icone: null, erro: 'seletor inválido' }; }
    const els = todos.filter(visivelEl);
    if (!els.length) return { seletor: sel, n: 0, ocultos: todos.length, css: null, caixa: null, icone: null };
    const el = els[0], c = cs(el), r = el.getBoundingClientRect();
    const css = {};
    for (const k of CSS_SHELL) {
      // borderColor: o lado TOPO é o representativo — mesma escolha que o 'primary.border'
      // acima. Shorthand de 4 lados vira string irregular entre engines e forkaria a
      // comparação por NOTAÇÃO, não por design.
      // fontFamily: aspas e espaço depois da vírgula são notação, não decisão — normalizados.
      css[k] = k === 'borderColor' ? c.borderTopColor : k === 'fontFamily' ? normFam(c.fontFamily) : c[k];
    }
    const svg = el.querySelector('svg');
    const rs = svg ? svg.getBoundingClientRect() : null;
    return {
      seletor: sel, n: els.length, ocultos: todos.length - els.length, css,
      caixa: { w: px1(r.width), h: px1(r.height) },
      icone: svg ? { w: px1(rs.width), h: px1(rs.height), strokeWidth: cs(svg).strokeWidth } : null,
      // CONTEÚDO do elemento medido. A gaveta usa isto pra separar geometria de design de
      // geometria de DADO: a seção com 1 ingrediente é mais baixa que a com 3, e isso não é
      // divergência. Mesma regra de 'blocos' na linha da tabela.
      blocos: textosDe(el).length,
      texto: (el.textContent || '').replace(/\\s+/g, ' ').trim().slice(0, 80),
      textoProprio: [...el.childNodes].some((n) => n.nodeType === 3 && (n.nodeValue || '').trim()),
    };
  };
  const shell = S ? (() => {
    const papeis = {};
    for (const nome of Object.keys(S)) papeis[nome] = papelInfo(S[nome]);
    // SEQUÊNCIA dos atalhos de topo. Ordem de navegação é CONTRATO, não estética — e é a
    // única parte do shell que computed-style nenhum alcança: dois sidebars podem ter cada
    // pixel idêntico e a ordem trocada. Rótulo vem do aria-label quando existe (ícone-only
    // não tem texto), senão do textContent.
    const atalhos = S.atalhoTopo
      ? qa(S.atalhoTopo).map((el, i) => {
          const marcado = el.getAttribute('aria-current') || (el.closest('[aria-current]') ? el.closest('[aria-current]').getAttribute('aria-current') : null);
          return {
            i,
            rotulo: (el.getAttribute('aria-label') || el.textContent || '').replace(/\\s+/g, ' ').trim().slice(0, 32),
            atual: marcado || null,
          };
        })
      : null;
    return { papeis, atalhos };
  })() : null;
  // COMPONENTES POR PAPEL (2026-12-01). '__DD_ROLES.componentes' = { <nome>: '<seletor DESTE
  // lado>' } pareia elemento com elemento pelo NOME que quem mede escolheu ('campoForm',
  // 'qtdTabela', 'botaoPrincipal'), não pela ordem no DOM. Medido na devolução: o 1º input de
  // cada lado era outra coisa (a quantidade da tabela no protótipo, o número da devolução na
  // prod), e a comparação por ordem pareou um com o outro. Mesma medida do shell (papelInfo).
  const componentes = R.componentes ? Object.fromEntries(Object.keys(R.componentes).map((k) => [k, papelInfo(R.componentes[k])])) : null;
  // ── GAVETA (drawer/Sheet) — 2026-10-19 ────────────────────────────────────────
  // Config em '__DD_ROLES.drawer' = { raiz: '<seletor da gaveta>', <papel>: '<seletor>' }, no
  // molde do SHELL: o seletor difere por lado, o papel é o mesmo, e cada papel é medido pela
  // MESMA lista fixa de propriedades (CSS_SHELL). Os papéis são buscados DENTRO da raiz.
  // A gaveta só existe depois do clique — quem abre é o passo 'abrir' do lote, ou o agente,
  // ANTES de injetar a sonda. Raiz ausente ⇒ 'presente: false' ⇒ SEM-DADO, nunca IGUAL.
  //
  // TOKENS NO PORTAL — o defeito que nenhuma máquina viu: o Sheet do Radix monta no <body>,
  // fora do '.cockpit', e ali --border/--bg-2/--surface/--text-* chegavam VAZIOS e as fontes
  // caíam na pilha do sistema (painel da ordem da Fabricação, 2026-10-19). A 'saude' acima
  // lê os tokens só na raiz do documento, que estava sã. Aqui eles são lidos NO elemento da
  // gaveta e comparados com os da página — o mesmo valor nos dois é o esperado.
  const DW = R.drawer || null;
  const TOKENS_GAVETA = ['--border', '--bg-2', '--surface', '--text', '--text-dim', '--text-mute', '--accent', '--font-sans', '--font-mono'];
  const normTok = (v) => String(v || '').trim().replace(/["']/g, '').replace(/,\\s*/g, ',');
  const drawer = DW ? (() => {
    const raizSel = DW.raiz || null;
    let raiz = null;
    try { raiz = raizSel ? qa(raizSel).find(visivelEl) || null : null; } catch (e) { raiz = null; }
    if (!raiz) return { raiz: raizSel, presente: false, papeis: {}, tokens: null };
    const papeis = { raiz: papelInfo(raizSel) };
    for (const nome of Object.keys(DW)) if (nome !== 'raiz') papeis[nome] = papelInfo(DW[nome], raiz);
    // Referência = um elemento da PÁGINA, fora da gaveta: o título, senão o main.
    let ref = null;
    for (const s of [R.title, 'main', '[role=main]']) {
      if (!s) continue;
      try { ref = qa(s).find((e) => !raiz.contains(e) && visivelEl(e)) || null; } catch (e) { ref = null; }
      if (ref) break;
    }
    if (!ref) ref = document.body;
    const cg = cs(raiz), cp2 = cs(ref);
    const naGaveta = {}, naPagina = {};
    for (const t of TOKENS_GAVETA) { naGaveta[t] = normTok(cg.getPropertyValue(t)); naPagina[t] = normTok(cp2.getPropertyValue(t)); }
    return {
      raiz: raizSel, presente: true, papeis,
      tokens: {
        referencia: ref.tagName.toLowerCase(),
        naGaveta, naPagina,
        vazios: TOKENS_GAVETA.filter((t) => !naGaveta[t]),
        difereDaPagina: TOKENS_GAVETA.filter((t) => naGaveta[t] !== naPagina[t]),
      },
    };
  })() : null;
  // GRÁFICO — papel que faltava, e a ausência tinha sintoma: quando alguém precisou medir
  // gráfico, nasceu um gate POR TELA (fiscal-cockpit-sparklines, patrimonio-painel) em vez
  // de uma régua. Este é o terceiro caso; medido em 2026-09-21 no Painel da Jana, onde a
  // produção desenhava poligonal roxa sem área contra uma curva Bézier verde com gradiente.
  //
  // 'anisotropia' é o sinal caro e o menos óbvio: com preserveAspectRatio='none' e SEM
  // vector-effect, o traço é deformado pela escala do viewBox. Medido lá: escala x=8.97,
  // y=1 — espessura de 13.46px na horizontal contra 1.5px na vertical. Não salta aos olhos
  // quando a série é plana (linha horizontal não exibe deformação), e por isso escapa de
  // print e de olho: só aparece quando o dado varia.
  //
  // ATENÇÃO ao medir isto fora daqui: getBoundingClientRect de <polyline> devolve a caixa
  // GEOMÉTRICA escalada, SEM o stroke — medir espessura por ali dá idêntico com e sem
  // vector-effect. A API que responde é isPointInStroke.
  const chartRaiz = R.chart ? q(R.chart) : null;
  const chart = chartRaiz ? (() => {
    const svg = chartRaiz.tagName.toLowerCase() === 'svg' ? chartRaiz : chartRaiz.querySelector('svg');
    const cx = chartRaiz.getBoundingClientRect();
    // barras: filho com altura OU largura declarada em % (a forma das duas famílias do DS)
    const barras = [...chartRaiz.querySelectorAll('*')].filter((b) => b.style && /%$/.test(b.style.height || b.style.width || ''));
    if (!svg) {
      const cc = cs(chartRaiz);
      return {
        kind: 'barras', alturaPx: Math.round(cx.height * 100) / 100,
        gap: cc.gap === 'normal' ? 0 : Math.round(parseFloat(cc.gap) * 100) / 100,
        nBarras: barras.length,
        radius: barras.length ? cs(barras[0]).borderRadius : null,
        preenche: barras.length ? (cs(barras[0]).backgroundImage !== 'none' ? 'gradiente' : cs(barras[0]).backgroundColor) : null,
      };
    }
    const vb = (svg.getAttribute('viewBox') || '').trim().split(/\\s+/).map(Number);
    const r = svg.getBoundingClientRect();
    const ex = (vb.length === 4 && vb[2]) ? r.width / vb[2] : null;
    const ey = (vb.length === 4 && vb[3]) ? r.height / vb[3] : null;
    const tracos = [...svg.querySelectorAll('path,polyline,polygon,line')].map((n) => {
      const c = cs(n);
      const d = n.getAttribute('d') || '';
      const pts = n.getAttribute('points') || '';
      return {
        tag: n.tagName.toLowerCase(),
        curvas: (d.match(/[QTCS]/g) || []).length,
        pontos: pts ? pts.trim().split(/\\s+/).length : (d.match(/[MLQTCS]/g) || []).length,
        temArea: c.fill !== 'none' && c.fill !== 'rgba(0, 0, 0, 0)',
        gradiente: /url\\(/.test(c.fill),
        stroke: c.stroke,
        strokeWidth: Math.round(parseFloat(c.strokeWidth) * 100) / 100,
        naoEscala: (n.getAttribute('vector-effect') || c.vectorEffect || '') === 'non-scaling-stroke',
      };
    });
    return {
      kind: 'svg', alturaPx: Math.round(r.height * 100) / 100,
      viewBox: svg.getAttribute('viewBox') || null,
      preserveAspectRatio: svg.getAttribute('preserveAspectRatio') || 'xMidYMid meet',
      escalaX: ex == null ? null : Math.round(ex * 1000) / 1000,
      anisotropia: (ex == null || ey == null || !ey) ? null : Math.round((ex / ey) * 1000) / 1000,
      nTracos: tracos.length, tracos,
      nGradientes: svg.querySelectorAll('linearGradient,radialGradient').length,
      nBarras: barras.length,
    };
  })() : null;
  // SAÚDE DO RENDER — o lado que se mede pode estar quebrado, e o modo de falha é o pior:
  // não dá erro, dá NÚMERO PLAUSÍVEL. Medido em 2026-09-21: o shell do espelho resolve a
  // base do Design System por location.pathname; servindo a raiz de dentro de
  // prototipo-ui/cowork o pathname não casa, o CSS do DS volta 404 e TODA cor cai em preto
  // num tema dark. Duas sessões no mesmo dia mediram assim — uma descartou a rodada, a
  // outra quase registrou "o design diverge em cor" quando era o servidor dela.
  //
  // Folha com href e ZERO regras = 404 ou bloqueio. CORS não conta (cssRules lança, e isso
  // é legítimo em fonte de terceiro). Token de cor que não resolve = cascata incompleta.
  const saude = (() => {
    const vazias = [...document.styleSheets].filter((s) => {
      if (!s.href) return false;
      try { return s.cssRules.length === 0; } catch (e) { return false; }
    }).map((s) => String(s.href).split('/').pop().split('?')[0]);
    // ESCOPO DOS TOKENS (2026-11-27). Lia só o :root, mas a aplicação declara os tokens em
    // .cockpit (resources/css/tokens/_generated-cockpit-*.css) e não no html: na produção TODO
    // token saía "morto" por construção. Agora lê no elemento do título — onde a página desenha,
    // herdando de .cockpit e de qualquer wrapper local —, com fallback para o 1º .cockpit e
    // depois o html. '--sunken' saiu da lista: não existe nos tokens da aplicação nem no DS do
    // repo (nenhum ':' de definição em resources/css), e acusava o protótipo da Devolução V3.2,
    // que está são. No lugar, '--bg-2', que os dois definem.
    const elTokens = t || document.querySelector('.cockpit') || document.documentElement;
    const escopoTokens = t ? 'título' : (elTokens === document.documentElement ? 'html' : '.cockpit');
    const raiz = getComputedStyle(elTokens);
    const mortos = ['--accent', '--pos', '--neg', '--warn', '--text-dim', '--bg-2', '--border']
      .filter((tk) => !raiz.getPropertyValue(tk).trim());
    // FONTE QUE NÃO CARREGOU (2026-11-27). Medido no protótipo da Devolução V3.2: as IBM Plex vêm
    // por arroba-font-face com url relativa; servido da pasta errada, o arquivo deu 404, a tela
    // desenhou na fonte reserva do sistema e a saúde dizia OK — folha e tokens estavam sãos.
    // A pergunta é sobre a família que a tela USA (a 1ª do font-family do body e do título),
    // não sobre toda face declarada: face não usada fica 'unloaded' por desenho (o browser só
    // baixa o que desenha). Acusa: usada + declarada + nenhuma face 'loaded' + alguma em 'error'.
    // Face só em 'loading' NÃO acusa (ainda pode chegar). Família usada SEM declaração não entra:
    // pode ser fonte do sistema, e isso não se mede aqui.
    // Sem document.fonts (jsdom, browser antigo) o campo sai null = não medi fonte, nunca OK.
    // 'carregando' é só informativo: medido no shell Wagner/oimpresso.com.html servido certo,
    // document.fonts segue em 'loading' depois do ready, sem fonte nenhuma faltando.
    const fontes = (() => {
      const fset = document.fonts;
      if (!fset || typeof fset.forEach !== 'function') return null;
      const nomeFam = (s) => String(s || '').split(',')[0].replace(/["']/g, '').trim().toLowerCase();
      const faces = []; fset.forEach((f) => faces.push(f));
      const usadas = [...new Set([document.body, t].filter(Boolean).map((el) => nomeFam(cs(el).fontFamily)).filter(Boolean))];
      const naoCarregadas = usadas.filter((u) => {
        const daFamilia = faces.filter((f) => nomeFam(f.family) === u);
        return daFamilia.length > 0 && !daFamilia.some((f) => f.status === 'loaded') && daFamilia.some((f) => f.status === 'error');
      });
      return { usadas, naoCarregadas, comErro: [...new Set(faces.filter((f) => f.status === 'error').map((f) => nomeFam(f.family)))], carregando: fset.status === 'loading' };
    })();
    // ESTADO EM VOO (2026-12-01). Medido logo depois de trocar para o escuro, o snapshot trouxe
    // cor no meio da transição (oklab, texto escuro sobre fundo escuro, body ainda branco), e
    // nada dizia que o estado era instável. A aplicação e o protótipo têm transition em color e
    // background (cockpit.css e o protótipo da Devolução), então a troca de tema passa por estados
    // intermediários. Transição CSS ainda não terminada = snapshot instável. Só transição conta:
    // animação (spinner infinito) não para nunca e não diz nada sobre o tema. Sem a API (jsdom,
    // browser antigo) sai null = não medi, nunca "estável".
    const transicoes = (() => {
      if (typeof document.getAnimations !== 'function') return null;
      const emVoo = document.getAnimations().filter((a) => a && typeof a.transitionProperty === 'string' && a.playState !== 'finished' && a.playState !== 'idle');
      return { n: emVoo.length, props: [...new Set(emVoo.map((a) => a.transitionProperty))].slice(0, 12) };
    })();
    // TELA AINDA MONTANDO (2026-12-01). Lista que chega por prop adiada, gaveta que abre em
    // etapas: medida no meio da montagem, o snapshot traz a tela pela metade. A sonda guarda a
    // contagem de elementos na janela e, na injeção seguinte (mesma URL, 500ms ou mais depois),
    // compara: contagem diferente = ainda montando. Primeira leitura (ou intervalo curto) sai
    // estavel null = não medi, nunca "estável". O lote já faz as duas leituras antes de injetar.
    const dom = (() => {
      const n = document.querySelectorAll('*').length;
      const agora = Date.now();
      const ant = window.__DD_DOM_LEITURA;
      window.__DD_DOM_LEITURA = { n: n, t: agora, url: location.href };
      if (!ant || ant.url !== location.href) return { n: n, anterior: null, intervaloMs: null, leituras: 1, estavel: null };
      const intervaloMs = agora - ant.t;
      return { n: n, anterior: ant.n, intervaloMs: intervaloMs, leituras: 2, estavel: intervaloMs >= 500 ? n === ant.n : null };
    })();
    // JANELA E ZOOM (2026-12-01). Largura de janela diferente muda quebra de linha, colunas e
    // respiro; zoom diferente muda innerWidth e devicePixelRatio. O comparador exige os dois iguais.
    const janela = { largura: window.innerWidth, dpr: typeof window.devicePixelRatio === 'number' ? window.devicePixelRatio : null };
    return { folhasVazias: vazias, tokensMortos: mortos, escopoTokens, nFolhas: document.styleSheets.length, fontes, transicoes, instavel: transicoes ? transicoes.n > 0 : null, dom, janela };
  })();
  // TEMA VERIFICÁVEL (2026-11-27). O campo 'theme' lê só o html, e nesta aplicação o escuro só
  // fica completo com TRÊS marcas (classe dark no html, data-theme no html, data-theme no
  // .cockpit — useTheme.ts applyClass). Caso real: só o data-theme do html em dark, o fundo
  // escureceu (L 0.26) e o título ficou na cor do claro (L 0.22): escuro sobre escuro, e a sonda
  // dizia "dark". Aqui vão as marcas cruas e as cores do título e da cadeia de fundo atrás dele;
  // quem julga é o comparador (temaIncoerente), em node, onde dá pra testar.
  // MARGEM DA PÁGINA (2026-11-27). Nenhuma parte da sonda media o respiro entre a área de
  // conteúdo e a tela: a Nova devolução podia ter 12px de lateral na prod e 24px no protótipo
  // sem nenhuma linha no relatório. Mede do título até a área da página — window.__DD_ROLES.pagina,
  // ou o main / [role=main] que contém o título, ou o body:
  //   · paddingEsq / paddingDir — soma de padding + borda de cada ancestral do título até a área
  //     (inclusive). Não depende da largura da janela.
  //   · maxWidth — o 1º max-width do caminho (container centralizado).
  //   · respiroEsq / respiroTopo — distância geométrica do título à borda da área. Depende da
  //     largura quando há max-width centralizado; o comparador só usa com áreas de mesma largura.
  const pagina = (() => {
    if (!t) return null;
    const area = (R.pagina ? q(R.pagina) : null) || t.closest('main,[role="main"]') || document.body;
    if (!area.contains(t)) return null;
    const meio = (n) => Math.round(n * 2) / 2;
    let padE = 0, padD = 0, maxW = null;
    for (let e = t.parentElement; e; e = e.parentElement) {
      const c = cs(e);
      padE += (parseFloat(c.paddingLeft) || 0) + (parseFloat(c.borderLeftWidth) || 0);
      padD += (parseFloat(c.paddingRight) || 0) + (parseFloat(c.borderRightWidth) || 0);
      if (!maxW && c.maxWidth && c.maxWidth !== 'none') maxW = c.maxWidth;
      if (e === area) break;
    }
    const ra = area.getBoundingClientRect(), rt = t.getBoundingClientRect();
    // CARTÕES (2026-12-01). A margem acima é medida a partir do TÍTULO, e o título pode ter
    // recuo próprio enquanto os cartões encostam na borda: na Nova devolução › Usar esta venda a
    // prod tinha 24px no título e 0px nos cartões (o menu e a barra de rolagem colavam neles), e
    // a sonda dizia margem 24. Com '__DD_ROLES.cartao' (seletor do cartão de seção DESTE lado)
    // sai a margem dos cartões e o espaço entre eles; sem o papel, 'cartoes' fica null.
    const cartoes = (() => {
      if (!R.cartao) return null;
      const els = qa(R.cartao).filter(visivelEl);
      if (!els.length) return { n: 0, esq: null, dir: null, espaco: null };
      const rs = els.map((e) => e.getBoundingClientRect());
      const esq = Math.min(...rs.map((r) => r.left)), dir = Math.max(...rs.map((r) => r.right));
      // Espaço vertical entre cartões da MESMA coluna (mesma borda esquerda), em ordem de altura.
      const col = rs.filter((r) => Math.abs(r.left - rs[0].left) <= 2).sort((x, y) => x.top - y.top);
      let espaco = null;
      for (let i = 1; i < col.length; i++) { const g = col[i].top - col[i - 1].bottom; if (g >= 0) { espaco = meio(g); break; } }
      return { n: els.length, esq: meio(esq - ra.left), dir: meio(ra.right - dir), espaco };
    })();
    return {
      cartoes,
      area: area.tagName.toLowerCase() + (area.className && typeof area.className === 'string' ? '.' + area.className.trim().split(/\\s+/)[0] : ''),
      areaLargura: meio(ra.width), janela: window.innerWidth,
      paddingEsq: meio(padE), paddingDir: meio(padD), maxWidth: maxW,
      respiroEsq: meio(rt.left - ra.left), respiroTopo: meio(rt.top - ra.top),
    };
  })();
  const tema = (() => {
    const h = document.documentElement;
    const ck = document.querySelector('.cockpit');
    const fundos = [];
    for (let e = t; e && fundos.length < 40; e = e.parentElement) fundos.push(cs(e).backgroundColor || '');
    return {
      htmlDark: h.classList.contains('dark'),
      htmlDataTheme: h.getAttribute('data-theme'),
      cockpit: ck ? (ck === h ? 'html' : 'interno') : null,
      cockpitDataTheme: ck && ck !== h ? ck.getAttribute('data-theme') : null,
      tituloCor: t ? tc.color : null,
      fundos: t ? fundos : null,
    };
  })();
  return {
    url: location.href,
    saude,
    tema,
    theme: document.documentElement.getAttribute('data-theme') || (document.documentElement.classList.contains('dark') ? 'dark' : 'light'),
    // D0 — ASSINATURA da view. (Sem crase neste bloco: ele vive DENTRO do template
    // string do PROBE_SOURCE, e uma crase aqui fecha a string no meio — foi o que
    // quebrou o --probe em 2026-08-28.)
    // Existe porque ancora.mjs responde QUAL ARQUIVO, nunca QUAL VIEW dentro dele:
    // medido, 38 telas apontam pra uma âncora compartilhada (ponto-telas.jsx serve
    // 17). Num shell que carrega vários protótipos juntos, comparar sem provar a
    // view mede a TELA ERRADA e devolve veredito plausível — o pior tipo de erro.
    assinatura: textoVisivel(document.body).slice(0, 20000),
    pagina,
    roles: { kpi, title, primary, filterRows: filterEls.length ? visualRows(filterEls) : null, contratos, celulas, tabela, shell, componentes, chart, drawer, ocultos },
  };
})()`;

/* ─────────────────────────────────────────────────────────────────────────────
 * COMPARADOR (node puro, determinístico). Cada dimensão é uma função pura que
 * recebe (prod.roles, design.roles) e devolve linhas de veredito.
 *   IGUAL            — medida idêntica
 *   DIVERGE (bug)    — medida difere E o design é a referência → prod está errada
 *   DIVERGE (tema)   — difere só por cor de texto que acompanha o tema (não é bug estrutural)
 *   DIVERGE (dado?)  — a medida difere mas o sinal NÃO distingue design de dado (ex.: nº de
 *                      blocos muda com render condicional). Sinal pro humano, nunca bug.
 *   SEM-DADO         — um dos lados não trouxe a medida (não mente por omissão)
 * ─────────────────────────────────────────────────────────────────────────── */

/** @param {any} prod @param {any} design */
function dimAlinhamento(prod, design) { // D8
  const rows = [];
  const pk = prod.kpi, dk = design.kpi;
  if (!pk || !dk) return [{ dim: 'D8', campo: 'kpi', prod: '—', design: '—', veredito: 'SEM-DADO' }];
  // a TAG explica a causa (button=center-default × div=left)
  if (pk.tag !== dk.tag) rows.push({ dim: 'D8', campo: 'kpi.tag', prod: pk.tag, design: dk.tag, veredito: pk.tag === 'BUTTON' && dk.tag !== 'BUTTON' ? 'DIVERGE (bug)' : 'DIVERGE (bug)' });
  const n = Math.max(pk.items.length, dk.items.length);
  let mismatch = 0;
  for (let i = 0; i < n; i++) {
    const a = pk.items[i], b = dk.items[i];
    if (!a || !b) continue;
    const pa = a.textAlign === 'start' ? 'left' : a.textAlign;
    const da = b.textAlign === 'start' ? 'left' : b.textAlign;
    if (pa !== da) mismatch++;
  }
  if (mismatch > 0) rows.push({ dim: 'D8', campo: 'kpi.text-align', prod: (pk.items[0] || {}).textAlign, design: (dk.items[0] || {}).textAlign, veredito: 'DIVERGE (bug)', detalhe: mismatch + '/' + n + ' KPIs desalinhados' });
  if (!rows.length) rows.push({ dim: 'D8', campo: 'kpi align', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/** @param {any} prod @param {any} design */
function dimLayout(prod, design) { // D2
  const rows = [];
  const pk = prod.kpi, dk = design.kpi;
  if (pk && dk && pk.count !== dk.count) rows.push({ dim: 'D2', campo: 'kpi.count', prod: pk.count, design: dk.count, veredito: 'DIVERGE (bug)' });
  if (pk && pk.overflowX === true) rows.push({ dim: 'D2', campo: 'kpi.overflowX', prod: 'estoura viewport', design: 'cabe', veredito: 'DIVERGE (bug)' });
  if (prod.filterRows != null && design.filterRows != null && prod.filterRows !== design.filterRows)
    rows.push({ dim: 'D2', campo: 'filtro linhas', prod: prod.filterRows, design: design.filterRows, veredito: 'DIVERGE (bug)' });
  if (!rows.length) rows.push({ dim: 'D2', campo: 'layout', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/** computed fontWeight → número; 'bold'/'normal' viram 700/400; o resto que não for número é não-medido. */
function pesoNum(w) {
  if (w == null || w === '') return null;
  if (w === 'bold') return 700;
  if (w === 'normal') return 400;
  const n = Number(w);
  return Number.isFinite(n) ? n : null;
}

/** @param {any} prod @param {any} design */
function dimTipografia(prod, design) { // D4
  const rows = [];
  const a = prod.title, b = design.title;
  if (!a || !b) return [{ dim: 'D4', campo: 'título', prod: '—', design: '—', veredito: 'SEM-DADO' }];
  // banda declarada (TOLERANCIAS.tituloPx): 1px = o artefato máximo do Math.round da própria sonda.
  const dT = Math.abs(a.fontPx - b.fontPx);
  if (dT > TOLERANCIAS.tituloPx.valor) rows.push({ dim: 'D4', campo: 'título font-size', prod: a.fontPx + 'px', design: b.fontPx + 'px', veredito: 'DIVERGE (bug)', detalhe: `Δ ${dT}px · banda tituloPx ±${TOLERANCIAS.tituloPx.valor}px` });
  // PESO do título — a sonda coleta `title.weight` e, até 2026-11-04, nenhum consumidor lia.
  // Medido nesse dia na Sells/Caixa: prod 400 × protótipo 700 saía D4 IGUAL. Sem banda: o
  // computed fontWeight é o valor DECLARADO (passos de 100, sem arredondamento da sonda), logo
  // qualquer diferença é decisão divergente, não ruído. Medido nos 79 pares de
  // governance/design/targets/medidas (2026-11-04): 47 de 67 comparáveis divergem; 7 viraram
  // vermelho só por isto, todos prod 700 × design 600 — e 600 é o h1 do DS canon
  // (colors_and_type.css), então são divergências reais, não falso-positivo.
  const pa = pesoNum(a.weight), pb = pesoNum(b.weight);
  if (pa == null || pb == null) rows.push({ dim: 'D4', campo: 'título font-weight', prod: pa == null ? 'não medido' : pa, design: pb == null ? 'não medido' : pb, veredito: 'SEM-DADO' });
  else if (pa !== pb) rows.push({ dim: 'D4', campo: 'título font-weight', prod: pa, design: pb, veredito: 'DIVERGE (bug)', detalhe: `Δ ${Math.abs(pa - pb)} · sem banda (peso declarado)` });
  // O VALOR do KPI — o texto que o usuário de fato lê no card.
  //
  // Este bloco faltava, e a ausência era SILENCIOSA: a sonda MEDIA valueFontPx
  // desde sempre (linha ~96) e o comparador nunca lia o campo. Dado coletado que
  // nenhum consumidor consome não é neutro — é a mesma doutrina do CLAUDE.md
  // ("máquina que existe e ninguém invoca é bug, não neutralidade"), aqui no eixo
  // do CAMPO. Pior que divergir: o relatório saía com a mesma cara de quem mediu
  // e bateu, e a dimensão D4 se apresentava como "tipografia" medindo só o título.
  //
  // Medido em 2026-08-21 no Painel da Jana: prod 24px × design 22px. Sem este
  // bloco, os dois lados apareciam como IGUAL na linha de tipografia.
  const pv = ((prod.kpi && prod.kpi.items) || []).map((i) => i.valueFontPx).filter((x) => x != null);
  const dv = ((design.kpi && design.kpi.items) || []).map((i) => i.valueFontPx).filter((x) => x != null);
  if (pv.length && dv.length) {
    const dV = Math.abs(pv[0] - dv[0]);
    if (dV > TOLERANCIAS.tipografia.valor) {
      rows.push({ dim: 'D4', campo: 'kpi valor font-size', prod: pv[0] + 'px', design: dv[0] + 'px', veredito: 'DIVERGE (bug)', detalhe: 'Δ ' + dV + 'px · banda tipografia ±' + TOLERANCIAS.tipografia.valor + 'px' });
    }
  } else if (pv.length !== dv.length) {
    // Um lado mediu e o outro não: NÃO é igual, é NÃO-MEDIDO. Dizer "IGUAL" aqui
    // seria afirmar sobre o que não se conseguiu ler (§5 2026-07-29).
    rows.push({ dim: 'D4', campo: 'kpi valor font-size', prod: pv.length ? pv[0] + 'px' : 'não medido', design: dv.length ? dv[0] + 'px' : 'não medido', veredito: 'SEM-DADO' });
  }
  if (!rows.length) rows.push({ dim: 'D4', campo: 'tipografia', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/* TEMA PELA METADE (2026-11-27). Duas provas independentes, cada uma suficiente:
 *  1. MARCAS DIVERGENTES — entre as marcas EXPLÍCITAS (classe dark no html, data-theme do html,
 *     data-theme de um .cockpit interno), duas dizem temas diferentes. AUSÊNCIA não é marca:
 *     o protótipo (devolucao-v3-2.html) usa html.cockpit[data-theme] sem a classe dark, e isso é
 *     coerente; e um .cockpit interno sem data-theme fica com a prova 2.
 *  2. CONTRASTE — L (OKLab) da cor do título contra o 1º fundo opaco atrás dele: os dois do mesmo
 *     lado da escala (< 0.5 ou ≥ 0.5) e |ΔL| abaixo do limiar = texto do tema A num fundo do tema B.
 *     O caso real deu 0.22 × 0.26 (Δ0.04); título legível nos dois temas fica acima de Δ0.5.
 * Devolve null quando o snapshot não traz 'tema' (formato antigo: não medi, sem alarme) e a lista
 * de problemas quando traz — vazia = coerente. Cor que não se parseia (color-mix, color(srgb …))
 * encerra a busca do fundo sem veredito de contraste: não inventa. */
export const LIMIAR_CONTRASTE_TEMA = 0.25;
export function temaIncoerente(tema) {
  if (!tema || typeof tema !== 'object') return null;
  const probs = [];
  const marcas = [];
  if (tema.htmlDark) marcas.push(['classe dark no html', 'dark']);
  if (tema.htmlDataTheme) marcas.push(['data-theme do html', String(tema.htmlDataTheme)]);
  if (tema.cockpit === 'interno' && tema.cockpitDataTheme) marcas.push(['data-theme do .cockpit', String(tema.cockpitDataTheme)]);
  if (new Set(marcas.map((m) => m[1])).size > 1) probs.push('marcas divergentes: ' + marcas.map((m) => `${m[0]}=${m[1]}`).join(' · '));
  const ct = parseCor(tema.tituloCor);
  let cf = null;
  for (const f of tema.fundos || []) {
    if (!f || f === 'transparent') continue;
    const p = parseCor(f);
    if (!p) break;
    if (p.alfa === 0) continue;
    cf = p; break;
  }
  if (ct && cf) {
    const lt = ct.lab[0], lb = cf.lab[0];
    if ((lt < 0.5) === (lb < 0.5) && Math.abs(lt - lb) < LIMIAR_CONTRASTE_TEMA) {
      probs.push(`título sem contraste com o fundo: L ${lt.toFixed(2)} sobre L ${lb.toFixed(2)} (|ΔL| ${Math.abs(lt - lb).toFixed(2)} < ${LIMIAR_CONTRASTE_TEMA}, mesmo lado da escala)`);
    }
  }
  return probs;
}

/** oklch/oklab → lightness (1º número) pra comparar sem falso-positivo de tema */
function lightnessOf(color) {
  const m = /ok(?:lch|lab)\(\s*([0-9.]+)/.exec(color || '');
  return m ? parseFloat(m[1]) : null;
}

/** @param {any} prod @param {any} design */
function dimCor(prod, design) { // D6
  const rows = [];
  const a = prod.primary, b = design.primary;
  if (a && b) {
    // compara HUE do accent (o "roxinho"): 3º número do oklch
    const hue = (c) => { const m = /ok(?:lch|lab)\([0-9.]+ [0-9.-]+ ([0-9.]+)/.exec(c || ''); return m ? Math.round(parseFloat(m[1])) : null; };
    const ph = hue(a.bg), dh = hue(b.bg);
    if (ph != null && dh != null && Math.abs(ph - dh) > TOLERANCIAS.matiz.valor) rows.push({ dim: 'D6', campo: 'primary hue', prod: a.bg, design: b.bg, veredito: 'DIVERGE (bug)', detalhe: `Δ ${Math.abs(ph - dh)}° · banda matiz ±${TOLERANCIAS.matiz.valor}°` });
    // lightness do accent (roxo escuro travado × roxinho que clareia no dark)
    const pl = lightnessOf(a.bg), dl = lightnessOf(b.bg);
    const dL = pl != null && dl != null ? Math.abs(pl - dl) : null;
    if (dL != null && dL > TOLERANCIAS.luminancia.valor) rows.push({ dim: 'D6', campo: 'primary lightness', prod: pl, design: dl, veredito: prod.__theme === design.__theme ? 'DIVERGE (bug)' : 'DIVERGE (tema)', detalhe: `Δ ${Number(dL.toFixed(5))} · banda luminancia ±${TOLERANCIAS.luminancia.valor}` });
  }
  // contraste do texto do KPI: lightness do texto vs (heurística) fundo do tema
  const pk = prod.kpi;
  if (pk && pk.items[0]) {
    const tl = lightnessOf(pk.items[0].textColor);
    if (prod.__theme === 'dark' && tl != null && tl < 0.5) rows.push({ dim: 'D6', campo: 'kpi texto (dark)', prod: 'lightness ' + tl + ' (escuro no escuro)', design: '≥0.6', veredito: 'DIVERGE (bug)' });
  }
  if (!rows.length) rows.push({ dim: 'D6', campo: 'cor', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/**
 * D9 — TEXTO, por CLASSE DE FORMATO, região a região ([data-contract]).
 *
 * POR QUE EXISTE (2026-08-26): as 4 dimensões acima são computed-style puro, e o próprio
 * docblock deste arquivo declarava que texto ficava de fora. Só que a classe de defeito que
 * mais escapa na travessia protótipo→tela é TEXTUAL: data em ISO onde o design desenha
 * dd/mm/aaaa, e valor cru de enum/config impresso como rótulo. Dez refinos levantados na
 * `Arquivos/Index` em 2026-08-26 eram disso, com TODOS os gates verdes — porque nenhum
 * media texto. Esta dimensão é o buraco fechado no dono que já existe, não régua nova.
 *
 * NÃO é diff de string, e a distinção é o que torna a dimensão utilizável: o protótipo roda
 * com mock e a produção com dado real, então comparar o texto literal daria ~100% de ruído.
 * O que se compara é a CLASSE DE FORMATO — "22/08/2031" e "2026-09-07" são o mesmo dado em
 * classes diferentes, e é a classe que denuncia, não o valor.
 *
 * VEREDITOS (a direção importa, e não é simétrica):
 *   · prod tem classe crua que o design NÃO tem  → DIVERGE (bug)   — a travessia introduziu
 *   · design tem classe crua que a prod NÃO tem  → DIVERGE (fonte) — o protótipo é que está
 *     errado; a tela não regrediu. NÃO é bug da prod, e chamar de bug mandaria consertar
 *     o lado certo (foi assim que `hard_delete` chegou à tela: veio desenhado).
 *
 * LIMITES DECLARADOS (medidos, não supostos):
 *   · valor cru de UMA palavra (o disco `arquivos`, o bucket `active`) NÃO casa — por forma
 *     ele é indistinguível de palavra legítima. `snakeCru` só vê o que tem separador.
 *   · copy em inglês NÃO casa. É a AP8/R8, que a ADR 0271 onda 2 deixou explicitamente no
 *     juiz manual ao deletar o `pr-ui-judge.yml` por dormência. Fingir cobrir aqui seria
 *     inventar um segundo dono pra uma decisão já tomada.
 *   · code/pre/kbd e o atributo `title` ficam FORA — mesma fronteira do `ds/no-db-jargon-in-ui`:
 *     ali o técnico é intencional, e é onde o canon desta casa manda pô-lo.
 *
 * FP MEDIDO ANTES DE LIGAR (2026-08-26, sonda injetada no protótipo vivo em localhost):
 *   11 regiões em 2 vistas de uma fonte sabidamente correta → 0 falso-positivo, 1 verdadeiro
 *   (`hard_delete` no card Estratégia — defeito real, e do próprio protótipo).
 *
 * @param {any} prod @param {any} design
 */
function dimTexto(prod, design) { // D9
  const rows = [];
  const pc = prod.contratos, dc = design.contratos;
  if (!Array.isArray(pc) || !Array.isArray(dc)) {
    // Snapshot antigo (sonda anterior a esta dimensão). Não mente por omissão.
    return [{ dim: 'D9', campo: 'contratos', prod: Array.isArray(pc) ? 'ok' : 'ausente', design: Array.isArray(dc) ? 'ok' : 'ausente', veredito: 'SEM-DADO', detalhe: 're-injete a sonda atual (--probe) nos DOIS lados' }];
  }
  const idx = (arr) => Object.fromEntries(arr.map((c) => [c.nome, c]));
  const P = idx(pc), D = idx(dc);
  const CRUAS = ['dataIso', 'snakeCru'];
  const nomes = [...new Set([...Object.keys(P), ...Object.keys(D)])].sort();
  for (const nome of nomes) {
    const a = P[nome], b = D[nome];
    if (!a || !b) {
      rows.push({ dim: 'D9', campo: nome, prod: a ? 'presente' : 'ausente', design: b ? 'presente' : 'ausente', veredito: 'SEM-DADO', detalhe: 'região só existe de um lado' });
      continue;
    }
    for (const k of CRUAS) {
      const np = a.classes[k] || 0, nd = b.classes[k] || 0;
      const amostra = (c) => (c.exemplos && c.exemplos[k] ? ' — ' + c.exemplos[k].join(', ') : '');
      if (np > 0 && nd === 0) rows.push({ dim: 'D9', campo: nome + '.' + k, prod: np + '×' + amostra(a), design: '0', veredito: 'DIVERGE (bug)', detalhe: 'a travessia introduziu forma crua que o design não tem' });
      else if (nd > 0 && np === 0) rows.push({ dim: 'D9', campo: nome + '.' + k, prod: '0', design: nd + '×' + amostra(b), veredito: 'DIVERGE (fonte)', detalhe: 'o PROTÓTIPO carrega a forma crua — consertar a fonte, não a tela' });
    }
    // Data: o par (ISO na prod, BR no design) na MESMA região é o caso canônico.
    if ((a.classes.dataIso || 0) > 0 && (b.classes.dataBr || 0) > 0) {
      rows.push({ dim: 'D9', campo: nome + '.formato-de-data', prod: 'ISO', design: 'dd/mm/aaaa', veredito: 'DIVERGE (bug)', detalhe: 'mesma região, formatos opostos' });
    }
  }
  if (!rows.length) rows.push({ dim: 'D9', campo: 'texto', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/**
 * CÉLULA DA TABELA — não é dimensão nova. É a parte de D2/D4/D6/D8 que o PROTOCOLO já
 * declarava e a mecanização nunca implementou:
 *
 *   D4 tipografia — "…valor do KPI, LINHA DA TABELA"    → media só título e valor do KPI
 *   D6 cor/token  — "accent, PILLS (radius/border/…)"   → media só o bg do primary
 *   D8 alinhamento— "comparar tagName (a tag explica)"  → só no KPI
 *   D2 layout     — "nº de LINHAS visuais de cada zona" → só na barra de filtro
 *
 * Por isso as linhas saem rotuladas com a dimensão CANÔNICA de cada sinal, e não com um
 * número novo: quem lê o relatório continua vendo D4/D6/D8/D2, que é o vocabulário do
 * protocolo. Uma função só porque o PAREAMENTO (coluna a coluna) é o mesmo pros quatro.
 *
 * O que fez isso existir: [W], 2026-08-27, olhando "Vinculado a" e "Classificação" da
 * `Arquivos/Index` — link colorido virou texto morto, sub-linha em mono sumiu, pílula
 * perdeu cor e dot. Quatro gates verdes, e nenhum olhava célula de tabela.
 *
 * @param {any} prod @param {any} design
 */
/* PAREAMENTO DE COLUNAS PELO CABEÇALHO (2026-11-27). Por índice, uma coluna a mais de um
 * lado desloca todas as seguintes e cada célula é comparada com a vizinha errada — medido na
 * Nova devolução (caixa de seleção só na prod). Agora:
 *  1. âncoras = maior subsequência comum dos cabeçalhos normalizados (sem acento, caixa e
 *     pontuação). Cabeçalho VAZIO nunca ancora: duas colunas sem título podem ser coisas
 *     diferentes.
 *  2. entre âncoras, os trechos que sobram de cada lado: com o mesmo tamanho, pareiam por
 *     posição (e a diferença de cabeçalho vira linha própria); com tamanhos diferentes, ficam
 *     sem par ("só na prod" / "só no design"). Não adivinha.
 * Sem cabeçalho em algum lado (snapshot antigo, tabela sem thead), volta ao índice — o
 * comportamento de antes, para não mudar veredito de quem não tem como alinhar.
 * ALINHA_POR_CABECALHO existe para o controle de mutação do --selftest. */
const ALINHA_POR_CABECALHO = true;
const chaveCab = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
export function parearColunas(P, D) {
  const temCab = (L) => L.some((c) => c && chaveCab(c.cabecalho));
  if (!ALINHA_POR_CABECALHO || !temCab(P) || !temCab(D)) {
    const n = Math.min(P.length, D.length);
    return { modo: 'posicao', pares: Array.from({ length: n }, (_, i) => ({ p: i, d: i, porPosicao: true })), soProd: [], soDesign: [] };
  }
  const kp = P.map((c) => chaveCab(c && c.cabecalho)), kd = D.map((c) => chaveCab(c && c.cabecalho));
  const L = Array.from({ length: kp.length + 1 }, () => new Array(kd.length + 1).fill(0));
  for (let i = kp.length - 1; i >= 0; i--) for (let j = kd.length - 1; j >= 0; j--) {
    L[i][j] = kp[i] && kp[i] === kd[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]);
  }
  const ancoras = [];
  for (let i = 0, j = 0; i < kp.length && j < kd.length;) {
    if (kp[i] && kp[i] === kd[j]) { ancoras.push([i, j]); i++; j++; }
    else if (L[i + 1][j] >= L[i][j + 1]) i++; else j++;
  }
  const pares = [], soProd = [], soDesign = [];
  let ip = 0, id = 0;
  for (const [ap, ad] of [...ancoras, [kp.length, kd.length]]) {
    const gp = [], gd = [];
    for (; ip < ap; ip++) gp.push(ip);
    for (; id < ad; id++) gd.push(id);
    if (gp.length === gd.length) gp.forEach((p, k) => pares.push({ p, d: gd[k], porPosicao: true }));
    else { soProd.push(...gp); soDesign.push(...gd); }
    if (ap < kp.length) { pares.push({ p: ap, d: ad, porPosicao: false }); ip = ap + 1; id = ad + 1; }
  }
  return { modo: 'cabecalho', pares, soProd, soDesign };
}
const rotuloCol = (c) => (c && c.cabecalho ? '"' + c.cabecalho + '"' : (c && c.selecao ? '(sem título · caixa de seleção)' : '(sem título)'));

function dimCelulas(prod, design) {
  const rows = [];
  const P = prod.celulas, D = design.celulas;
  if (!Array.isArray(P) || !Array.isArray(D)) {
    return [{ dim: 'D4', campo: 'linha da tabela', prod: Array.isArray(P) ? 'ok' : 'não medido', design: Array.isArray(D) ? 'ok' : 'não medido', veredito: 'SEM-DADO', detalhe: 'passe `tableRow` em __DD_ROLES nos DOIS lados' }];
  }
  const al = parearColunas(P, D);
  if (P.length !== D.length) {
    rows.push({ dim: 'D2', campo: 'nº de colunas', prod: P.length, design: D.length, veredito: 'DIVERGE (bug)', detalhe: al.modo === 'cabecalho' ? 'colunas alinhadas pelo cabeçalho' : 'sem cabeçalho nos dois lados: comparando as ' + al.pares.length + ' primeiras por posição' });
  }
  // Sem par: aviso, nunca bug. A contagem acima já reprova; isto diz QUAL coluna sobrou.
  for (const p of al.soProd) rows.push({ dim: 'D2', campo: 'col' + p + '.só na prod', prod: rotuloCol(P[p]), design: '—', veredito: 'DIVERGE (a classificar)', detalhe: 'coluna sem par no design (pareamento pelo cabeçalho)' });
  for (const d of al.soDesign) rows.push({ dim: 'D2', campo: 'd' + d + '.só no design', prod: '—', design: rotuloCol(D[d]), veredito: 'DIVERGE (a classificar)', detalhe: 'coluna do design sem par na prod (pareamento pelo cabeçalho)' });

  // D2 — GEOMETRIA DA TABELA. Vem antes das colunas de propósito: quando o modo de layout
  // difere, cada largura divergente é sintoma deste fato, e ler a causa primeiro evita
  // tratar sete sintomas como sete achados.
  const PT = prod.tabela, DT = design.tabela;
  if (!PT || !DT) {
    rows.push({ dim: 'D2', campo: 'geometria da tabela', prod: PT ? 'ok' : 'não medido', design: DT ? 'ok' : 'não medido', veredito: 'SEM-DADO', detalhe: 're-injete a sonda atual (--probe) nos DOIS lados' });
  } else {
    if (PT.tableLayout !== DT.tableLayout) {
      rows.push({ dim: 'D2', campo: 'table-layout', prod: PT.tableLayout, design: DT.tableLayout, veredito: DT.tableLayout === 'fixed' ? 'DIVERGE (bug)' : 'DIVERGE (fonte)', detalhe: DT.tableLayout === 'fixed' ? 'o design declara larguras e elas mandam; a prod deixa o conteúdo decidir — é a causa de toda largura divergente abaixo' : undefined });
    }
    if (PT.colunasDeclaradas !== DT.colunasDeclaradas) {
      rows.push({ dim: 'D2', campo: 'colunas com largura declarada', prod: PT.colunasDeclaradas, design: DT.colunasDeclaradas, veredito: DT.colunasDeclaradas > PT.colunasDeclaradas ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
    }
    // SINAL, nunca bug — a contagem depende do dado dos dois lados. Ver o comentário da sonda.
    if ((PT.linhasComEstado > 0) !== (DT.linhasComEstado > 0)) {
      rows.push({ dim: 'D6', campo: 'estado de linha', prod: PT.linhasComEstado + '/' + PT.linhas, design: DT.linhasComEstado + '/' + DT.linhas, veredito: 'DIVERGE (dado?)', detalhe: 'um lado distingue linha por estado (trilha/apagado) e o outro não — pode ser capacidade ausente OU nenhuma linha nesse estado hoje; confira antes de tratar como defeito' });
    }
  }
  // D4 — TIPOGRAFIA DO CABEÇALHO (2026-11-30). O estilo do cabeçalho costuma ser UMA regra
  // para todas as colunas; comparar por coluna daria a mesma divergência N vezes. Agrupa por
  // (campo, prod, design) e diz em quais colunas aconteceu. Sem banda além da tipografia
  // (zero): tamanho, peso, caixa e espaçamento do cabeçalho são declarados, não dependem de dado.
  const difCab = new Map();
  for (const par of al.pares) {
    const a = P[par.p], b = D[par.d], col = par.p === par.d ? 'col' + par.p : 'col' + par.p + '~d' + par.d;
    const ta = a && a.cabecalhoTipo, tb = b && b.cabecalhoTipo;
    if (ta && tb) {
      const num = (x, y) => Number.isFinite(x) && Number.isFinite(y) && Math.abs(x - y) > TOLERANCIAS.tipografia.valor;
      const campos = [
        ['font-size', ta.fontPx, tb.fontPx, num, (v) => v + 'px'],
        ['peso', pesoNum(ta.weight), pesoNum(tb.weight), (x, y) => x != null && y != null && x !== y, (v) => String(v)],
        ['caixa', ta.transform, tb.transform, (x, y) => !!x && !!y && x !== y, (v) => String(v)],
        ['espaçamento', ta.letterSpacing, tb.letterSpacing, num, (v) => v + 'px'],
      ];
      for (const [nome, x, y, diverge, fmt] of campos) {
        if (!diverge(x, y)) continue;
        const k = nome + '|' + fmt(x) + '|' + fmt(y);
        if (!difCab.has(k)) difCab.set(k, { nome, prod: fmt(x), design: fmt(y), cols: [] });
        difCab.get(k).cols.push(col);
      }
    }
    // Pareadas por posição num trecho entre âncoras: o cabeçalho pode diferir (ex.: "Ações" ×
    // sem título). Copy, não estrutura: aviso.
    if (al.modo === 'cabecalho' && par.porPosicao && chaveCab(a.cabecalho) !== chaveCab(b.cabecalho)) {
      rows.push({ dim: 'D9', campo: col + '.cabeçalho', prod: rotuloCol(a), design: rotuloCol(b), veredito: 'DIVERGE (a classificar)', detalhe: 'mesma posição entre colunas alinhadas, cabeçalho diferente' });
    }
    // D4 — família monoespaçada é decisão de design, não de tema.
    if (a.mono !== b.mono) {
      rows.push({ dim: 'D4', campo: col + '.mono', prod: a.mono ? 'mono' : 'sem mono', design: b.mono ? 'mono' : 'sem mono', veredito: b.mono ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
    }
    // D4 — PESO do texto da célula (2026-11-30). A sonda coleta 'weight' desde 2026-08-27 e o
    // docblock promete 'mono/peso→D4' na linha da tabela, mas nenhuma linha deste laço o lia:
    // medido na Nova devolução, Cliente 700 × 600 e 'Usar esta venda' 500 × 600 passavam
    // calados com o D4 dizendo IGUAL. Só compara quando os DOIS lados têm texto na célula —
    // sem texto o peso é o do <td>, que ninguém vê. Peso é declarado, não depende de dado:
    // sem banda, igual ao peso do título.
    const pwa = a.blocos > 0 ? pesoNum(a.weight) : null, pwb = b.blocos > 0 ? pesoNum(b.weight) : null;
    if (pwa != null && pwb != null && pwa !== pwb) {
      rows.push({ dim: 'D4', campo: col + '.peso', prod: pwa, design: pwb, veredito: 'DIVERGE (bug)', detalhe: `Δ ${Math.abs(pwa - pwb)} · sem banda (peso declarado)` });
    }
    // D6 — a célula PINTA o texto ou herda o da linha? (cor crua entre lados = ruído de tema)
    // null = não medido (célula sem texto e sem controle). Não compara: false ali era
    // ausência de medida lida como 'herda a da linha' (§5 2026-07-29).
    if (a.corPropria != null && b.corPropria != null && a.corPropria !== b.corPropria) {
      rows.push({ dim: 'D6', campo: col + '.cor', prod: a.corPropria ? 'cor própria' : 'herda a da linha', design: b.corPropria ? 'cor própria' : 'herda a da linha', veredito: b.corPropria ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
    }
    // D8 — a TAG explica a causa: BUTTON/A é alcançável, SPAN virou texto morto.
    // O que importa e ALCANCAVEL ou nao. Link real (a href) e navegacao SPA (button onClick)
    // sao as DUAS formas legitimas, e tratar a diferenca de tag como divergencia e falso-positivo.
    // Medido em 2026-08-27: depois do #6345 a prod passou a usar A onde o prototipo usa BUTTON,
    // e a regua acusou 'a prod imprime texto morto' sobre um link que funciona. A tag continua
    // no relatorio como DETALHE — ela explica alinhamento, porque BUTTON herda text-align:center
    // — mas nao emite veredito duro sozinha.
    if (!!a.tag !== !!b.tag) {
      rows.push({ dim: 'D8', campo: col + '.alcancavel', prod: a.tag || 'sem elemento clicavel', design: b.tag || 'sem elemento clicavel', veredito: b.tag ? 'DIVERGE (bug)' : 'DIVERGE (fonte)', detalhe: b.tag ? 'o design alcanca o destino; a prod imprime texto morto' : undefined });
    } else if (a.tag && b.tag && a.tag !== b.tag) {
      rows.push({ dim: 'D8', campo: col + '.tag', prod: a.tag, design: b.tag, veredito: 'DIVERGE (impl)', detalhe: 'os dois sao alcancaveis — formas diferentes. BUTTON herda text-align:center; confira o alinhamento da celula' });
    }

    // D8 — ALINHAMENTO DA CÉLULA. Medido no <td>, e é por isso que morde: a prod escrevia
    // `text-right` num <span> dentro da célula. Visualmente o texto até encosta à direita
    // quando o span ocupa a célula inteira, mas o <td> segue `left` — e o <th> junto, que é
    // o que denuncia (cabeçalho à esquerda sobre número à direita). Alinhamento é decisão de
    // design pura: não depende de dado, então emite veredito duro.
    if (a.align && b.align && a.align !== b.align) {
      rows.push({ dim: 'D8', campo: col + '.align', prod: a.align, design: b.align, veredito: 'DIVERGE (bug)', detalhe: 'o alinhamento é da CÉLULA — classe num filho não alinha o <td> nem o cabeçalho' });
    }
    // D4 — TAMANHO do texto da célula (2026-11-30). A sonda coletava 'fontPx' arredondado
    // e nenhum consumidor o lia: medido na Nova devolução, a célula de 12,5px saía 13 nos
    // dois lados, e a troca 13 → 12,5 do #11625 não tinha como aparecer no --compare.
    // Banda = TOLERANCIAS.tipografia (zero: 0,5px é passo de design). Só com texto nos dois
    // lados; snapshot antigo (inteiro arredondado) ainda compara, com a mesma imprecisão de antes.
    const fpa = a.blocos > 0 && Number.isFinite(a.fontPx) ? a.fontPx : null, fpb = b.blocos > 0 && Number.isFinite(b.fontPx) ? b.fontPx : null;
    if (fpa != null && fpb != null && Math.abs(fpa - fpb) > TOLERANCIAS.tipografia.valor) {
      rows.push({ dim: 'D4', campo: col + '.font-size', prod: fpa + 'px', design: fpb + 'px', veredito: 'DIVERGE (bug)', detalhe: `Δ ${Number(Math.abs(fpa - fpb).toFixed(2))}px · banda tipografia ±${TOLERANCIAS.tipografia.valor}px` });
    }
    // D2 — a sub-linha existe ou sumiu?
    if (a.blocos !== b.blocos) {
      // NUNCA `DIVERGE (bug)`. O nº de blocos depende do DADO, não só do design: a célula
      // "Vence em" da prod mostra o contador "11d" porque aquele arquivo vence em 11 dias,
      // e a do protótipo não mostra porque o mock vence em 2031 — o contador só renderiza
      // a ≤90 dias. Medido em 2026-08-27, e foi o que fez este sinal acusar divergência
      // onde havia só data diferente. Um sinal que não distingue "conteúdo perdido" de
      // "dado diferente" não pode emitir veredito duro: vira sinal pro humano ler.
      // Continua valendo a pena existir — foi ele que apontou a sub-linha sumida.
      rows.push({ dim: 'D2', campo: col + '.blocos de texto', prod: a.blocos, design: b.blocos, veredito: 'DIVERGE (dado?)', detalhe: 'pode ser render condicional dirigido por dado — confira a célula antes de tratar como defeito' });
    }
    // D6 — pílula: presença, e depois raio/borda/dot (o vocabulário da D6 pra estado).
    const pa = a.pill, pb = b.pill;
    if (!!pa !== !!pb) {
      rows.push({ dim: 'D6', campo: col + '.pílula', prod: pa ? 'presente' : 'ausente', design: pb ? 'presente' : 'ausente', veredito: pb ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
    } else if (pa && pb) {
      if (pa.dot !== pb.dot) rows.push({ dim: 'D6', campo: col + '.pílula.dot', prod: pa.dot ? 'com dot' : 'sem dot', design: pb.dot ? 'com dot' : 'sem dot', veredito: pb.dot ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
      if (pa.borda !== pb.borda) rows.push({ dim: 'D6', campo: col + '.pílula.borda', prod: pa.borda ? 'com borda' : 'sem borda', design: pb.borda ? 'com borda' : 'sem borda', veredito: pb.borda ? 'DIVERGE (bug)' : 'DIVERGE (fonte)' });
    }
  }
  for (const g of difCab.values()) {
    rows.push({ dim: 'D4', campo: 'cabeçalho.' + g.nome, prod: g.prod, design: g.design, veredito: 'DIVERGE (bug)', detalhe: 'em ' + g.cols.length + ' coluna(s): ' + g.cols.join(', ') + ' · banda tipografia ±' + TOLERANCIAS.tipografia.valor });
  }
  if (!rows.length) rows.push({ dim: 'D4', campo: 'linha da tabela', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/* ─────────────────────────────────────────────────────────────────────────────
 * SHELL (sidebar) — escopo novo, 2026-08-28.
 *
 * As dimensões acima medem a TELA. O shell não era medido por máquina nenhuma — e o
 * `style-fingerprint.mjs` o exclui DE PROPÓSITO (`window.__ROOT__`: "mata o ruído de
 * shell/sidebar"). Custo medido: 19 propriedades divergentes que nenhum gate viu; 3 saíram
 * por amostragem no olho, 16 só por enumeração.
 *
 * O veredito aqui é `DIVERGE (a classificar)`, NUNCA `(bug)`. Não é timidez: as três causas
 * possíveis — DECIDIDA · DERIVA · DESIGN-ANDOU — não são distinguíveis por medição, e chamar
 * de bug mandaria consertar o lado errado (foi assim que `hard_delete` chegou à tela na D9:
 * veio desenhado). A máquina REPORTA; o humano CLASSIFICA. O que já foi classificado como
 * DECIDIDA entra por `--declarado`, nunca embutido aqui.
 * ─────────────────────────────────────────────────────────────────────────── */

/**
 * Mapa CAMPO DO SHELL → CAMPO CANÔNICO do dono das bandas (`TOLERANCIAS`, style-fingerprint).
 *
 * Por que mapear em vez de escolher bandas próprias: banda duplicada drifa no primeiro ajuste,
 * e o §5 desta casa já enterrou "abrir régua paralela ao dono do tema". Aqui o eixo é do
 * `style-fingerprint` — se a banda de cor mudar lá, muda aqui junto, de graça.
 *
 * Duas escolhas que merecem estar escritas:
 *  · `borderWidth` → eixo `padding` (listaPx, ±0,5px) e não `borderW` (px simples): o computed
 *    de borda pode voltar com 4 lados ("1px 0px 0px 0px") e o eixo px lê só o primeiro número,
 *    ficando cego pros outros três. A banda numérica é a MESMA (0,5) — muda a leitura, não o rigor.
 *  · `backgroundColor` → `bgProprio` (não `bgEfetivo`): aqui interessa o fundo DECLARADO no
 *    elemento. Fundo herdado é do container, e atribuí-lo ao item mentiria sobre quem pinta.
 *  · `icone.strokeWidth` → eixo `tipografia` (banda 0) e NÃO `borda` (±0,5px). Medido ao
 *    escrever o selftest: o passo real do traço no lucide é 0,5 (1,5px → 2px), então a banda
 *    de `borda` engoliria o passo INTEIRO e o eixo nasceria MUDO — exatamente o defeito que a
 *    lápide do próprio eixo `borda` descreve no style-fingerprint ("o TOL_PX herdado engolia
 *    |0-1|=1 → o eixo era mudo"). Traço de ícone é valor DECLARADO, não medida de rect: não
 *    tem ruído sub-pixel pra absorver, e a régua honesta é igualdade numérica. O detalhe vai
 *    imprimir "banda tipografia ±0" — leia como "banda 0"; o eixo emprestado é o do valor 0.
 */
export const EIXO_SHELL = {
  height: 'h', minHeight: 'h', width: 'w', 'caixa.w': 'w', 'caixa.h': 'h',
  'icone.w': 'w', 'icone.h': 'h', 'icone.strokeWidth': 'fontSize',
  padding: 'padding', margin: 'padding', gap: 'padding',
  borderRadius: 'radius', borderWidth: 'padding',
  fontSize: 'fontSize', lineHeight: 'lineHeight', letterSpacing: 'letterSpacing',
  color: 'color', backgroundColor: 'bgProprio', borderColor: 'borderColor',
  opacity: 'opacity',
  display: 'display', alignItems: 'display', textDecorationLine: 'display',
  fontFamily: 'fontFamily', fontWeight: 'fontWeight', textTransform: 'textTransform',
  boxShadow: 'boxShadow',
};

/**
 * Diverge? Devolve a linha de detalhe (com Δ e banda), ou `null` se está dentro da banda.
 * A CONTA é do `diffCampo` (dono único); aqui só se troca o RÓTULO impresso, pro relatório
 * falar o vocabulário do shell (`minHeight`) e não o do fingerprint (`h`).
 */
export function divergenciaShell(nome, a, b) {
  const canonico = EIXO_SHELL[nome] || nome;
  const linha = diffCampo(canonico, a, b);
  if (!linha) return null;
  return linha.startsWith(canonico + ':') ? nome + linha.slice(canonico.length) : linha;
}

/**
 * Allowlist de divergência DECLARADA — por ENTRADA, nunca embutida no código.
 *
 * Sem isto a régua fica vermelha permanente (a prod tem `Forja` no topo e o design não; isso é
 * DECIDIDO, não deriva) e vermelho permanente é ruído que se aprende a ignorar — o mesmo defeito
 * que este projeto já catalogou em gate que nunca pode ficar verde.
 *
 * `motivo` é OBRIGATÓRIO e a ausência dele REJEITA o arquivo inteiro: allowlist sem razão escrita
 * é silenciamento cego, que é o que ela deveria impedir. Aceita `{ itens: [...] }` ou o array cru.
 */
export function validarDeclaracao(obj) {
  const itens = Array.isArray(obj) ? obj : (obj && Array.isArray(obj.itens) ? obj.itens : null);
  if (!itens) throw new Error('declaração: esperado { "itens": [ { "campo": "...", "motivo": "..." } ] } (ou o array direto)');
  itens.forEach((it, i) => {
    if (!it || typeof it.campo !== 'string' || !it.campo.trim()) throw new Error(`declaração[${i}]: "campo" ausente ou vazio`);
    if (typeof it.motivo !== 'string' || !it.motivo.trim()) {
      throw new Error(`declaração[${i}] (${it.campo}): "motivo" ausente — declarar divergência sem dizer POR QUE é exatamente o vetor que esta exigência fecha`);
    }
  });
  return itens.map((it) => ({ campo: it.campo.trim(), motivo: it.motivo.trim() }));
}

/**
 * Aplica a declaração — SÓ nos escopos SHELL e DRAWER (os que reportam `a classificar`), e
 * isso é fail-closed de propósito: silenciar
 * `DIVERGE (bug)` de tela é outra decisão, e não se toma por arquivo de allowlist deste modo.
 * Item que aponta pra fora do shell simplesmente não casa e sai reportado como SEM EFEITO.
 *
 * Casa por igualdade exata, ou por prefixo quando o campo termina em `*`. O relatório imprime
 * QUANTAS linhas cada entrada silenciou — assim declaração ampla demais fica VISÍVEL em vez de
 * virar um cobertor mudo.
 */
export const ESCOPOS_DECLARAVEIS = new Set(['SHELL', 'DRAWER']);
export function aplicarDeclaracao(rows, itens = []) {
  const usos = itens.map(() => 0);
  const out = rows.map((r) => {
    if (!ESCOPOS_DECLARAVEIS.has(r.dim) || !String(r.veredito).startsWith('DIVERGE')) return r;
    for (let i = 0; i < itens.length; i++) {
      const alvo = String(itens[i].campo);
      const casa = alvo.endsWith('*') ? String(r.campo).startsWith(alvo.slice(0, -1)) : String(r.campo) === alvo;
      if (casa) { usos[i] += 1; return { ...r, veredito: 'DIVERGE (declarada)', detalhe: itens[i].motivo }; }
    }
    return r;
  });
  return {
    rows: out,
    declaradas: usos.reduce((a, b) => a + b, 0),
    porItem: itens.map((it, i) => ({ campo: it.campo, motivo: it.motivo, silenciou: usos[i] })),
    semEfeito: itens.filter((_, i) => usos[i] === 0).map((it) => it.campo),
  };
}

/**
 * Mapa de papéis MEDIDO e validado em 2026-08-28 (fato datado — não é lei).
 *
 * O seletor difere por lado; o PAPEL é o mesmo. Isto é ponto de partida pra colar, não verdade
 * perene: seletor muda com o DOM. Antes de ler qualquer veredito, confira que o papel casou
 * elemento visível dos DOIS lados — a sonda reporta `presenca` como SEM-DADO quando não casa,
 * justamente pra "0 divergências" não poder significar "0 elementos medidos".
 */
export const SB_ROLES_SUGERIDO = {
  design: {
    atalhoTopo: '.sb-menu > .sb-item',
    itemGrupo: '.sb-group .sb-item, .sb-group-body .sb-item',
    grupoHeader: '.sb-group-h',
    containerMenu: '.sb-menu',
  },
  prod: {
    atalhoTopo: '.sb-shortcuts .sb-shortcut',
    itemGrupo: '.sb-item',
    grupoHeader: '.sb-group-h',
    containerMenu: '.sb-menu-grouped',
  },
};

const SEM_DADO_SHELL = (campo, prod, design, detalhe) => ({ dim: 'SHELL', campo, prod, design, veredito: 'SEM-DADO', detalhe });
const A_CLASSIFICAR = (campo, prod, design, detalhe) => ({ dim: 'SHELL', campo, prod, design, veredito: 'DIVERGE (a classificar)', detalhe });

/** @param {any} prod @param {any} design */
function dimShell(prod, design) {
  const P = prod.shell, D = design.shell;
  if (!P || !D) {
    return [SEM_DADO_SHELL('shell', P ? 'ok' : 'não medido', D ? 'ok' : 'não medido',
      'declare window.__SB_ROLES nos DOIS lados — node scripts/design/design-diff.mjs --shell-roles imprime o mapa')];
  }
  const rows = [];
  const pp = P.papeis || {}, dp = D.papeis || {};
  const papeis = [...new Set([...Object.keys(pp), ...Object.keys(dp)])].sort();
  if (!papeis.length) rows.push(SEM_DADO_SHELL('shell.papeis', 'vazio', 'vazio', '__SB_ROLES não declarou papel nenhum'));

  for (const papel of papeis) {
    const a = pp[papel], b = dp[papel];
    const cp = 'shell.' + papel;
    if (!a || !b) {
      rows.push(SEM_DADO_SHELL(cp, a ? 'presente' : 'ausente', b ? 'presente' : 'ausente', 'papel declarado só de um lado'));
      continue;
    }
    // Seletor que não casa elemento visível NÃO pode virar "igual": zero medido lido como zero
    // divergente é o mesmo defeito de "0 failed" numa suíte que não rodou.
    if (!a.n || !b.n) {
      rows.push(SEM_DADO_SHELL(cp + '.presenca', `${a.n} el (${a.seletor})`, `${b.n} el (${b.seletor})`,
        'o seletor não casou elemento VISÍVEL deste lado — conserte o mapa de papéis antes de ler o resto'));
      continue;
    }
    if (a.n !== b.n) {
      rows.push(A_CLASSIFICAR(cp + '.n', a.n, b.n, 'quantidade de elementos do papel'));
    }
    const chaves = [...new Set([...Object.keys(a.css || {}), ...Object.keys(b.css || {})])];
    for (const k of chaves) {
      const va = (a.css || {})[k], vb = (b.css || {})[k];
      if (va === undefined || vb === undefined) {
        rows.push(SEM_DADO_SHELL(`${cp}.${k}`, va === undefined ? 'não medido' : va, vb === undefined ? 'não medido' : vb,
          'campo só existe num dos snapshots — re-injete a sonda atual (--probe) nos DOIS lados'));
        continue;
      }
      const det = divergenciaShell(k, va, vb);
      if (det) rows.push(A_CLASSIFICAR(`${cp}.${k}`, va, vb, det));
    }
    // Snapshot é DADO EXTERNO: `caixa` pode vir null (papel sem elemento, sonda antiga, JSON
    // editado à mão). Ler `a.caixa[eixo]` direto derrubava o comparador inteiro com TypeError —
    // pego pelo teste de mutação de 2026-08-28, não por revisão. Instrumento não morre lendo
    // dado incompleto: ele diz que não mediu.
    for (const eixo of ['w', 'h']) {
      const va = a.caixa ? a.caixa[eixo] : undefined;
      const vb = b.caixa ? b.caixa[eixo] : undefined;
      const det = divergenciaShell('caixa.' + eixo, va, vb);
      if (det) rows.push(A_CLASSIFICAR(`${cp}.caixa.${eixo}`, va === undefined ? 'não medido' : va, vb === undefined ? 'não medido' : vb, det));
    }
    if (!!a.icone !== !!b.icone) {
      rows.push(A_CLASSIFICAR(cp + '.icone', a.icone ? 'com svg' : 'sem svg', b.icone ? 'com svg' : 'sem svg', 'presença do ícone'));
    } else if (a.icone && b.icone) {
      for (const eixo of ['w', 'h', 'strokeWidth']) {
        const det = divergenciaShell('icone.' + eixo, a.icone[eixo], b.icone[eixo]);
        if (det) rows.push(A_CLASSIFICAR(`${cp}.icone.${eixo}`, a.icone[eixo], b.icone[eixo], det));
      }
    }
  }

  // SEQUÊNCIA dos atalhos de topo. Ordem de navegação é contrato — e é o único sinal do shell
  // que computed-style nenhum alcança: dois sidebars com cada pixel idêntico podem ter a ordem
  // trocada, e o diff de estilo diria IGUAL.
  const pa = P.atalhos, da = D.atalhos;
  if (!Array.isArray(pa) || !Array.isArray(da)) {
    rows.push(SEM_DADO_SHELL('shell.atalhoTopo.sequencia', Array.isArray(pa) ? 'ok' : 'não medido', Array.isArray(da) ? 'ok' : 'não medido',
      'declare o papel `atalhoTopo` nos dois lados pra medir a ordem'));
  } else {
    const rp = pa.map((x) => x.rotulo), rd = da.map((x) => x.rotulo);
    if (rp.join('|') !== rd.join('|')) {
      rows.push(A_CLASSIFICAR('shell.atalhoTopo.sequencia', '[' + rp.join(', ') + ']', '[' + rd.join(', ') + ']',
        'ordem de navegação é contrato — classifique (DECIDIDA/DERIVA/DESIGN-ANDOU) antes de mexer'));
      const soProd = rp.filter((x) => !rd.includes(x));
      const soDesign = rd.filter((x) => !rp.includes(x));
      if (soProd.length) rows.push(A_CLASSIFICAR('shell.atalhoTopo.so-na-prod', soProd.join(', '), '—', 'candidato típico a DECIDIDA — se for, declare em --declarado'));
      if (soDesign.length) rows.push(A_CLASSIFICAR('shell.atalhoTopo.so-no-design', '—', soDesign.join(', '), 'candidato típico a DESIGN-ANDOU — confira a data das duas fontes'));
      if (!soProd.length && !soDesign.length) rows.push(A_CLASSIFICAR('shell.atalhoTopo.ordem', rp.join(' > '), rd.join(' > '), 'mesmo conjunto, ordem diferente'));
    }
    // `aria-current` depende de QUAL tela está aberta em cada lado — é dado, não design.
    // Sinal pro humano, nunca veredito duro (mesma regra de `blocos` e `estado de linha`).
    const atual = (l) => (l.find((x) => x.atual) || {}).rotulo || null;
    if (atual(pa) !== atual(da)) {
      rows.push({ dim: 'SHELL', campo: 'shell.atalhoTopo.aria-current', prod: atual(pa) || 'nenhum', design: atual(da) || 'nenhum',
        veredito: 'DIVERGE (dado?)', detalhe: 'depende de qual tela está aberta em cada lado — confira antes de tratar como defeito' });
    }
  }
  if (!rows.length) rows.push({ dim: 'SHELL', campo: 'shell', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

/**
 * GAVETA (drawer/Sheet) — escopo novo (2026-10-19), no molde do SHELL.
 *
 * Existe porque a gaveta ficava fora de toda máquina: a sonda fotografa o DOM no instante da
 * injeção e nos dois lados ela só existe depois do clique. Custo medido no painel da ordem da
 * Fabricação: perdia todos os tokens de cor e fonte por ser portal fora do `.cockpit`, e quem
 * achou foi uma sonda ad-hoc de 34 elementos, que morreu com a sessão.
 *
 * Mesmas três regras do shell: banda do dono (`divergenciaShell` → `TOLERANCIAS`), veredito
 * `DIVERGE (a classificar)` e nunca `(bug)`, e `--declarado` para o que já foi decidido.
 * Uma regra a mais, porque a gaveta MOSTRA DADO e o menu não: quantidade de elementos e a
 * geometria que acompanha o conteúdo (altura de seção com 1 × 3 ingredientes, largura de texto
 * diferente) saem como `DIVERGE (dado?)`. Medida só vira "a classificar" quando o conteúdo
 * dos dois lados é o mesmo — senão a régua acusa o dado, que é o falso-positivo de sempre.
 * ─────────────────────────────────────────────────────────────────────────── */
const SEM_DADO_DW = (campo, prod, design, detalhe) => ({ dim: 'DRAWER', campo, prod, design, veredito: 'SEM-DADO', detalhe });
const A_CLASSIFICAR_DW = (campo, prod, design, detalhe) => ({ dim: 'DRAWER', campo, prod, design, veredito: 'DIVERGE (a classificar)', detalhe });
const DADO_DW = (campo, prod, design, detalhe) => ({ dim: 'DRAWER', campo, prod, design, veredito: 'DIVERGE (dado?)', detalhe });
const ALTURA = new Set(['height', 'minHeight', 'caixa.h']);
const LARGURA = new Set(['width', 'caixa.w']);
// Três cortes de RUÍDO, medidos no painel da ordem (2026-10-19) — cada um gerava linhas
// verdadeiras pelo computed style e invisíveis na tela:
//  · cor de borda, quando a borda de CIMA não desenha em algum dos lados: a sonda lê o de cima
//    (mesma escolha do shell), e sem borda ali o computed devolve a cor do texto. A gaveta
//    tem borda embaixo (cabeçalho, linha do item) e à esquerda (raiz) — comparar a cor de cima
//    acusava cor de borda que ninguém vê. A diferença de LARGURA segue reportada;
//  · propriedade HERDADA (fonte, cor do texto) e ícone num CONTÊINER — sem texto próprio e
//    com 2+ blocos de texto dentro. A herança já é medida no elemento que desenha o texto;
//    repetir em cada contêiner multiplicava uma causa só por sete;
//    Elemento SEM texto nenhum (a divisória) também não mostra fonte nem cor do texto;
//  · `min-height: auto` e `gap: normal`, que valem 0 onde a medida é tomada;
//  · a pilha RESERVA de fonte: compara-se a família que desenha (a primeira). O resto só
//    aparece se ela não carregar — foi 1 dos 3 resíduos da medição manual, e virava 8 linhas.
// E uma regra de DADO a mais: lista com 1 item contra lista com vários — o item único é o
// primeiro E o último, então borda e margem por posição (`:last-child`) não se comparam.
const HERDADAS = new Set(['fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'color']);
const POSICAO = new Set(['borderWidth', 'margin']);
const semBordaEmCima = (x) => !(parseFloat(String((x.css || {}).borderWidth || '').split(/\s+/)[0]) > 0);
const ehConteiner = (x) => !x.textoProprio && Number(x.blocos) >= 2;
const semTexto = (x) => x.blocos === 0 && !x.icone;
// Sombra: o Tailwind 4 emite quatro camadas `rgba(0, 0, 0, 0) 0px 0px 0px 0px` (ring/inset)
// antes da sombra real. Transparente e de tamanho zero não desenha — medido no painel em
// produção, era a única diferença de `box-shadow` contra a sombra única do protótipo.
const camadasDeSombra = (v) => String(v).split(/,(?![^(]*\))/).map((s) => s.trim())
  .filter((s) => s && !/^rgba\(0, 0, 0, 0\) 0px 0px 0px 0px$/.test(s));
const normDw = (k, v) => ((k === 'minHeight' && v === 'auto') || (k === 'gap' && v === 'normal') ? '0px'
  : k === 'fontFamily' ? String(v).split(',')[0].trim()
  : k === 'boxShadow' ? (camadasDeSombra(v).join(', ') || 'none') : v);

/** @param {any} prod @param {any} design */
function dimGaveta(prod, design) {
  const P = prod.drawer, D = design.drawer;
  // Escopo OPCIONAL: tela sem gaveta declarada nos dois lados não ganha linha. Não é "igual":
  // a coluna fica vazia, e `--check-drawer` sai 2 (não medi).
  if (P == null && D == null) return [];
  if (!P || !D) {
    return [SEM_DADO_DW('drawer', P ? 'ok' : 'não medido', D ? 'ok' : 'não medido',
      'declare `drawer` em __DD_ROLES nos DOIS lados (no lote: `roles.<lado>.drawer` do override)')];
  }
  if (!P.presente || !D.presente) {
    return [SEM_DADO_DW('drawer.presenca', P.presente ? 'aberta' : `fechada (${P.raiz})`, D.presente ? 'aberta' : `fechada (${D.raiz})`,
      'a gaveta não estava aberta e visível — no lote, declare o passo `abrir` no override; à mão, abra antes de injetar a sonda')];
  }
  const rows = [];
  let comparadas = 0, iguais = 0;
  // TOKENS — sinal POR LADO, não entre lados: a gaveta tem de resolver o mesmo valor que a
  // página resolve. Diferença ali é portal montado fora do escopo dos tokens.
  for (const [lado, s] of [['prod', P], ['design', D]]) {
    const t = s.tokens;
    if (!t) { rows.push(SEM_DADO_DW(`drawer.tokens.${lado}`, lado === 'prod' ? 'não medido' : '—', lado === 'design' ? 'não medido' : '—', 're-injete a sonda atual (--probe)')); continue; }
    const dif = t.difereDaPagina || [];
    if (!dif.length) continue;
    const vaz = (t.vazios || []).filter((x) => dif.includes(x));
    const lista = dif.join(' ');
    rows.push(A_CLASSIFICAR_DW(`drawer.tokens.${lado}`, lado === 'prod' ? lista : '—', lado === 'design' ? lista : '—',
      `${dif.length} token(s) resolvem na página (${t.referencia}) e NÃO na gaveta${vaz.length ? ` — vazios: ${vaz.join(' ')}` : ''}. Portal montado fora do escopo dos tokens (.cockpit)?`));
  }
  const pp = P.papeis || {}, dp = D.papeis || {};
  for (const papel of [...new Set([...Object.keys(pp), ...Object.keys(dp)])].sort()) {
    const a = pp[papel], b = dp[papel];
    const cp = 'drawer.' + papel;
    if (!a || !b) { rows.push(SEM_DADO_DW(cp, a ? 'presente' : 'ausente', b ? 'presente' : 'ausente', 'papel declarado só de um lado')); continue; }
    if (!a.n || !b.n) {
      // Casou mas não desenha, contra um lado que desenha: é DIVERGÊNCIA (a divisória de borda
      // 0px), não ausência de medida. Zero dos dois lados segue SEM-DADO.
      const naoDesenha = (x, y) => !x.n && x.ocultos > 0 && y.n > 0;
      const desc = (x) => (x.n ? `${x.n} el` : x.ocultos ? `${x.ocultos} el sem caixa` : `0 el (${x.seletor})`);
      if (naoDesenha(a, b) || naoDesenha(b, a)) rows.push(A_CLASSIFICAR_DW(cp + '.presenca', desc(a), desc(b), 'o elemento existe mas não desenha (caixa 0) de um lado'));
      else rows.push(SEM_DADO_DW(cp + '.presenca', desc(a), desc(b), 'o seletor não casou elemento VISÍVEL — conserte o mapa de papéis antes de ler o resto'));
      continue;
    }
    if (a.n !== b.n) rows.push(DADO_DW(cp + '.n', a.n, b.n, 'quantidade acompanha o dado (nº de itens da ordem)'));
    const itemUnico = (a.n === 1) !== (b.n === 1);
    const conteudo = (k) => (ALTURA.has(k) ? a.blocos !== b.blocos ? `${a.blocos} × ${b.blocos} blocos de texto` : null
      : LARGURA.has(k) ? a.texto !== b.texto ? 'texto diferente nos dois lados' : null
      : POSICAO.has(k) && itemUnico ? `lista de ${a.n} × ${b.n} — o item único é o primeiro e o último` : null);
    const registra = (campo, k, va, vb) => {
      if (va === undefined && vb === undefined) return;
      comparadas++;
      const det = divergenciaShell(k, va, vb);
      if (!det) { iguais++; return; }
      const c = conteudo(k);
      rows.push(c ? DADO_DW(campo, va, vb, `acompanha o conteúdo (${c}) — ${det}`) : A_CLASSIFICAR_DW(campo, va, vb, det));
    };
    const conteiner = ehConteiner(a) && ehConteiner(b);
    const semHeranca = conteiner || (semTexto(a) && semTexto(b));
    for (const k of [...new Set([...Object.keys(a.css || {}), ...Object.keys(b.css || {})])]) {
      const va = (a.css || {})[k], vb = (b.css || {})[k];
      if (va === undefined || vb === undefined) { rows.push(SEM_DADO_DW(`${cp}.${k}`, va ?? 'não medido', vb ?? 'não medido', 'campo só existe num dos snapshots — re-injete a sonda atual')); continue; }
      if (k === 'borderColor' && (semBordaEmCima(a) || semBordaEmCima(b))) continue;
      if (semHeranca && HERDADAS.has(k)) continue;
      registra(`${cp}.${k}`, k, normDw(k, va), normDw(k, vb));
    }
    for (const eixo of ['w', 'h']) registra(`${cp}.caixa.${eixo}`, 'caixa.' + eixo, a.caixa ? a.caixa[eixo] : undefined, b.caixa ? b.caixa[eixo] : undefined);
    if (conteiner) continue;
    if (!!a.icone !== !!b.icone) { comparadas++; rows.push(A_CLASSIFICAR_DW(cp + '.icone', a.icone ? 'com svg' : 'sem svg', b.icone ? 'com svg' : 'sem svg', 'presença do ícone')); }
    else if (a.icone && b.icone) for (const eixo of ['w', 'h', 'strokeWidth']) registra(`${cp}.icone.${eixo}`, 'icone.' + eixo, a.icone[eixo], b.icone[eixo]);
  }
  // Denominador SEMPRE no relatório — o formato da medição manual ("90 de 93 iguais"). Sem ele,
  // "3 divergências" não diz se a régua olhou 4 propriedades ou 400.
  rows.push({ dim: 'DRAWER', campo: 'drawer.iguais', prod: `${iguais} de ${comparadas}`, design: `${iguais} de ${comparadas}`, veredito: 'IGUAL',
    detalhe: 'propriedades comparadas que bateram (as linhas acima são as que não bateram)' });
  return rows;
}

/**
 * GRÁFICO — curva, série e barra. Papel novo (2026-09-21), não dimensão nova: cada sinal
 * sai rotulado com a dimensão CANÔNICA dele, como a linha de tabela já faz.
 *
 * Existe porque medir gráfico não tinha régua, e a ausência tinha sintoma: dois gates POR
 * TELA (`fiscal-cockpit-sparklines-gate`, `patrimonio-painel-gate`) nasceram para cobrir
 * casos pontuais. O terceiro caso — o Painel da Jana — foi medido com sonda ad-hoc que
 * morreu com a sessão. Estender aqui é o que evita o quarto gate-por-tela.
 *
 * O que NÃO se compara aqui, de propósito: número de pontos e valores. Eles dependem do
 * DADO (mock do protótipo × banco real), e um sinal que não distingue "capacidade ausente"
 * de "série mais curta hoje" não pode reprovar ninguém — é a mesma regra de `linhasComEstado`.
 */
function dimGrafico(prod, design) {
  const rows = [];
  const p = prod.chart, d = design.chart;

  if (!p || !d) {
    if (p || d) {
      rows.push({ dim: 'D2', campo: 'gráfico', prod: p ? p.kind : 'ausente', design: d ? d.kind : 'ausente',
        veredito: 'SEM-DADO', detalhe: 'passe `chart` em __DD_ROLES nos DOIS lados' });
    }
    return rows;
  }

  if (p.kind !== d.kind) {
    rows.push({ dim: 'D2', campo: 'gráfico.tipo', prod: p.kind, design: d.kind, veredito: 'DIVERGE (bug)' });
    return rows; // svg × barras: comparar o resto seria comparar coisas diferentes
  }

  if (p.kind === 'barras') {
    if (p.alturaPx !== d.alturaPx) rows.push({ dim: 'D2', campo: 'barra.altura', prod: p.alturaPx + 'px', design: d.alturaPx + 'px', veredito: 'DIVERGE (bug)' });
    if (p.gap !== d.gap) rows.push({ dim: 'D2', campo: 'barra.gap', prod: p.gap + 'px', design: d.gap + 'px', veredito: 'DIVERGE (bug)' });
    const pg = p.preenche === 'gradiente', dg = d.preenche === 'gradiente';
    if (pg !== dg) rows.push({ dim: 'D6', campo: 'barra.preenchimento', prod: pg ? 'gradiente' : 'sólido', design: dg ? 'gradiente' : 'sólido', veredito: 'DIVERGE (bug)' });
    if (!rows.length) rows.push({ dim: 'D2', campo: 'gráfico (barras)', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
    return rows;
  }

  // ── svg ──
  const pt = p.tracos.find((t) => !t.temArea) || p.tracos[0];
  const dt = d.tracos.find((t) => !t.temArea) || d.tracos[0];

  if (p.nTracos !== d.nTracos) {
    rows.push({ dim: 'D2', campo: 'gráfico.desenhos', prod: p.nTracos, design: d.nTracos, veredito: 'DIVERGE (bug)',
      detalhe: 'área preenchida sob a curva costuma ser o desenho que falta' });
  }
  if (p.nGradientes !== d.nGradientes) {
    rows.push({ dim: 'D6', campo: 'gráfico.gradientes', prod: p.nGradientes, design: d.nGradientes, veredito: 'DIVERGE (bug)' });
  }
  if (p.alturaPx !== d.alturaPx) {
    rows.push({ dim: 'D2', campo: 'gráfico.altura', prod: p.alturaPx + 'px', design: d.alturaPx + 'px', veredito: 'DIVERGE (bug)' });
  }
  if (pt && dt) {
    const pCurvo = pt.curvas > 0, dCurvo = dt.curvas > 0;
    if (pCurvo !== dCurvo) {
      rows.push({ dim: 'D2', campo: 'gráfico.forma do traço', prod: pCurvo ? 'curva' : 'reta', design: dCurvo ? 'curva' : 'reta', veredito: 'DIVERGE (bug)' });
    }
    if (pt.temArea !== dt.temArea || p.tracos.some((t) => t.temArea) !== d.tracos.some((t) => t.temArea)) {
      rows.push({ dim: 'D2', campo: 'gráfico.área', prod: p.tracos.some((t) => t.temArea) ? 'preenchida' : 'sem área', design: d.tracos.some((t) => t.temArea) ? 'preenchida' : 'sem área', veredito: 'DIVERGE (bug)' });
    }
    if (pt.strokeWidth !== dt.strokeWidth) {
      rows.push({ dim: 'D4', campo: 'gráfico.stroke-width', prod: pt.strokeWidth, design: dt.strokeWidth, veredito: 'DIVERGE (bug)' });
    }
    if (pt.stroke !== dt.stroke) {
      rows.push({ dim: 'D6', campo: 'gráfico.cor do traço', prod: pt.stroke, design: dt.stroke,
        veredito: prod.__theme === design.__theme ? 'DIVERGE (bug)' : 'DIVERGE (tema)' });
    }
    // O sinal caro: traço que DEFORMA. Só vale acusar quando o próprio lado do design
    // resolveu o problema — se os dois deformam, é decisão de desenho, não bug da prod.
    const deforma = (s, t) => s.preserveAspectRatio === 'none' && !t.naoEscala && s.anisotropia != null && Math.abs(s.anisotropia - 1) > 0.15;
    if (deforma(p, pt) && !deforma(d, dt)) {
      rows.push({ dim: 'D2', campo: 'gráfico.traço deforma', prod: 'anisotropia ' + p.anisotropia + '×', design: dt.naoEscala ? 'non-scaling-stroke' : 'proporcional',
        veredito: 'DIVERGE (bug)', detalhe: 'preserveAspectRatio=none sem vector-effect: a espessura escala com o viewBox. Invisível enquanto a série for plana' });
    }
  }
  if (!rows.length) rows.push({ dim: 'D2', campo: 'gráfico', prod: 'ok', design: 'ok', veredito: 'IGUAL' });

  return rows;
}

/* MARGEM DA PÁGINA (2026-11-27) — ver a sonda. Aviso, nunca bug: nasce sem falso-positivo
 * medido. Os dois lados sem o campo (snapshot antigo) não geram linha; um lado só, SEM-DADO.
 * O respiro geométrico só se compara com áreas de mesma largura (±LIMIAR_MARGEM_PX): com
 * max-width centralizado ele muda com a janela, e acusar isso seria medir a janela. */
export const LIMIAR_MARGEM_PX = 1;
function dimPagina(prod, design) {
  const a = prod.__pagina, b = design.__pagina;
  if (a === undefined && b === undefined) return [];
  if (!a || !b) return [{ dim: 'D7', campo: 'pagina', prod: a ? 'ok' : 'não medido', design: b ? 'ok' : 'não medido', veredito: 'SEM-DADO', detalhe: 'passe `title` em __DD_ROLES nos DOIS lados (a margem é medida a partir do título)' }];
  const rows = [];
  const num = (campo) => {
    if (Math.abs(a[campo] - b[campo]) > LIMIAR_MARGEM_PX) rows.push({ dim: 'D7', campo: 'pagina.' + campo, prod: a[campo] + 'px', design: b[campo] + 'px', veredito: 'DIVERGE (a classificar)', detalhe: `Δ ${Math.abs(a[campo] - b[campo])}px · área ${a.area} × ${b.area}` });
  };
  num('paddingEsq'); num('paddingDir');
  if ((a.maxWidth || 'none') !== (b.maxWidth || 'none')) rows.push({ dim: 'D7', campo: 'pagina.maxWidth', prod: a.maxWidth || 'none', design: b.maxWidth || 'none', veredito: 'DIVERGE (a classificar)' });
  if (Math.abs(a.areaLargura - b.areaLargura) <= LIMIAR_MARGEM_PX) { num('respiroEsq'); num('respiroTopo'); }
  else rows.push({ dim: 'D7', campo: 'pagina.respiro', prod: a.areaLargura + 'px de área', design: b.areaLargura + 'px de área', veredito: 'SEM-DADO', detalhe: 'áreas de largura diferente: o respiro geométrico não se compara. Meça os dois lados na mesma largura de janela' });
  // Cartões: só quando alguém declarou o papel. Um lado só, ou papel sem elemento visível, é
  // SEM-DADO — nunca IGUAL por omissão.
  const ca = a.cartoes, cb = b.cartoes;
  if (ca || cb) {
    if (!ca || !cb || !ca.n || !cb.n) {
      rows.push({ dim: 'D7', campo: 'pagina.cartoes', prod: ca ? `${ca.n} cartão(ões)` : 'não medido', design: cb ? `${cb.n} cartão(ões)` : 'não medido', veredito: 'SEM-DADO', detalhe: 'declare `cartao` em __DD_ROLES nos DOIS lados, com seletor que case cartão visível' });
    } else {
      for (const k of ['esq', 'dir', 'espaco']) {
        if (ca[k] === null || cb[k] === null) {
          if (ca[k] !== cb[k]) rows.push({ dim: 'D7', campo: 'pagina.cartoes.' + k, prod: ca[k] === null ? 'não medido' : ca[k] + 'px', design: cb[k] === null ? 'não medido' : cb[k] + 'px', veredito: 'SEM-DADO', detalhe: k === 'espaco' ? 'um dos lados tem um cartão só na coluna' : '' });
          continue;
        }
        if ((k === 'esq' || k === 'dir') && Math.abs(a.areaLargura - b.areaLargura) > LIMIAR_MARGEM_PX) continue;
        if (Math.abs(ca[k] - cb[k]) > LIMIAR_MARGEM_PX) rows.push({ dim: 'D7', campo: 'pagina.cartoes.' + k, prod: ca[k] + 'px', design: cb[k] + 'px', veredito: 'DIVERGE (a classificar)', detalhe: `Δ ${Math.abs(ca[k] - cb[k])}px` });
      }
    }
  }
  if (!rows.length) rows.push({ dim: 'D7', campo: 'pagina', prod: 'ok', design: 'ok', veredito: 'IGUAL' });
  return rows;
}

// COMPONENTES POR PAPEL — a mesma régua do shell (dimShell), aplicada a '__DD_ROLES.componentes'.
// Opt-in: sem o papel nos dois lados, nenhuma linha. Num lado só, SEM-DADO.
function dimComponentes(prod, design) {
  const P = prod.componentes, D = design.componentes;
  if (!P && !D) return [];
  if (!P || !D) return [{ dim: 'COMPONENTE', campo: 'componentes', prod: P ? 'ok' : 'não medido', design: D ? 'ok' : 'não medido', veredito: 'SEM-DADO', detalhe: 'declare `componentes` em __DD_ROLES nos DOIS lados, com os MESMOS nomes' }];
  return dimShell({ shell: { papeis: P, atalhos: [] } }, { shell: { papeis: D, atalhos: [] } })
    .map((r) => ({ ...r, dim: 'COMPONENTE', campo: r.campo === 'shell' ? 'componentes' : r.campo.replace(/^shell\./, 'comp.') }));
}
const DIMENSIONS = [dimLayout, dimTipografia, dimCor, dimAlinhamento, dimTexto, dimCelulas, dimShell, dimComponentes, dimGaveta, dimGrafico, dimPagina];

/**
 * @param {any} prodSnap @param {any} designSnap
 * @param {{declarado?: {campo:string,motivo:string}[]}} [opts]
 *
 * `bugs` conta SÓ `DIVERGE (bug)` — o shell NÃO entra ali de propósito: escopo novo não
 * avermelha o que já existia (`--check` histórico segue com o mesmo significado). A contagem
 * do shell sai separada, em `shell`, e quem quiser exit≠0 nela usa `--check-shell`.
 */
export function compare(prodSnap, designSnap, opts = {}) {
  const prod = { ...prodSnap.roles, __theme: prodSnap.theme, __pagina: prodSnap.pagina };
  const design = { ...designSnap.roles, __theme: designSnap.theme, __pagina: designSnap.pagina };
  const brutas = DIMENSIONS.flatMap((fn) => fn(prod, design));
  // RENDER QUEBRADO -> NÃO MEDI, antes de qualquer veredito. Render com CSS faltando produz
  // medida plausível e errada, e "não consegui medir" NÃO é um estado do objeto medido.
  for (const [lado, snap] of [['prod', prodSnap], ['design', designSnap]]) {
    const s = snap && snap.saude;
    if (!s) continue;
    if (s.folhasVazias && s.folhasVazias.length) {
      brutas.push({ dim: 'SAÚDE', campo: `render.${lado}`, prod: lado === 'prod' ? s.folhasVazias.join(', ') : '—', design: lado === 'design' ? s.folhasVazias.join(', ') : '—',
        veredito: 'NÃO MEDI', detalhe: `${s.folhasVazias.length} folha(s) CSS com href e ZERO regras: 404 ou bloqueio. Cor e espaçamento deste lado NÃO são confiáveis` });
    }
    if (s.tokensMortos && s.tokensMortos.length) {
      brutas.push({ dim: 'SAÚDE', campo: `tokens.${lado}`, prod: lado === 'prod' ? s.tokensMortos.join(' ') : '—', design: lado === 'design' ? s.tokensMortos.join(' ') : '—',
        veredito: 'NÃO MEDI', detalhe: `token de cor não resolve no escopo da página (${s.escopoTokens || 'raiz, snapshot antigo'}) — a cascata está incompleta e toda cor cai em fallback` });
    }
    const fo = s.fontes;
    if (fo && fo.naoCarregadas && fo.naoCarregadas.length) {
      const q = fo.naoCarregadas.join(', ');
      brutas.push({ dim: 'SAÚDE', campo: `fontes.${lado}`, prod: lado === 'prod' ? q : '—', design: lado === 'design' ? q : '—',
        veredito: 'NÃO MEDI', detalhe: 'família declarada e usada que NÃO carregou (face em erro: 404 ou caminho errado): a tela desenhou na fonte reserva, e tipografia e largura deste lado NÃO são confiáveis' });
    }
    if (s.instavel === true) {
      const q = `${s.transicoes.n} transição(ões): ${(s.transicoes.props || []).join(', ')}`;
      brutas.push({ dim: 'SAÚDE', campo: `estavel.${lado}`, prod: lado === 'prod' ? q : '—', design: lado === 'design' ? q : '—',
        veredito: 'NÃO MEDI', detalhe: 'snapshot tirado com transição CSS ainda correndo (troca de tema, hover): cor e tamanho deste lado são um quadro do meio do caminho. Espere a transição terminar e meça de novo' });
    }
    const dm = s.dom;
    if (dm && dm.estavel === false) {
      const q = `${dm.anterior} → ${dm.n} elementos em ${dm.intervaloMs}ms`;
      brutas.push({ dim: 'SAÚDE', campo: `dom.${lado}`, prod: lado === 'prod' ? q : '—', design: lado === 'design' ? q : '—',
        veredito: 'NÃO MEDI', detalhe: 'a contagem de elementos mudou entre duas leituras: a tela ainda estava montando e este lado é um retrato do meio do caminho. Espere a tela parar e injete a sonda de novo' });
    }
  }
  // JANELA OU ZOOM DIFERENTE ENTRE OS LADOS -> NÃO MEDI (2026-12-01). Quebra de linha, colunas e
  // respiro dependem da largura; zoom muda a largura e o devicePixelRatio. Sem os dois iguais, a
  // divergência pode ser da janela e não da tela. Snapshot antigo traz só pagina.janela.
  {
    const jan = (snap) => {
      const j = snap && snap.saude && snap.saude.janela;
      return { largura: j && typeof j.largura === 'number' ? j.largura : (snap && snap.pagina && typeof snap.pagina.janela === 'number' ? snap.pagina.janela : null),
        dpr: j && typeof j.dpr === 'number' ? j.dpr : null };
    };
    const jp = jan(prodSnap), jd = jan(designSnap);
    const difL = jp.largura != null && jd.largura != null && jp.largura !== jd.largura;
    const difZ = jp.dpr != null && jd.dpr != null && jp.dpr !== jd.dpr;
    if (difL || difZ) {
      const q = (j) => `${j.largura == null ? '?' : j.largura}px · zoom ${j.dpr == null ? '?' : j.dpr}`;
      brutas.push({ dim: 'SAÚDE', campo: 'janela.lados', prod: q(jp), design: q(jd),
        veredito: 'NÃO MEDI', detalhe: `${difL ? 'largura da janela' : ''}${difL && difZ ? ' e ' : ''}${difZ ? 'zoom (devicePixelRatio)' : ''} diferente(s) entre os lados: largura e zoom precisam ser iguais nos dois lados. Ajuste a janela e meça de novo` });
    }
  }
  // TEMAS DIFERENTES ENTRE OS LADOS -> NÃO MEDI (2026-12-01). Era aviso de console e as linhas de
  // cor saíam 'DIVERGE (tema)': o protocolo exige o mesmo tema e o PROTOCOLO-COMPARACAO-RUNTIME
  // pedia estender ao tema o tratamento do shell (1 = medi e divergiu · 2 = não medi).
  if (prodSnap.theme && designSnap.theme && prodSnap.theme !== designSnap.theme) {
    brutas.push({ dim: 'SAÚDE', campo: 'tema.lados', prod: prodSnap.theme, design: designSnap.theme,
      veredito: 'NÃO MEDI', detalhe: 'lados em temas diferentes: cor e contraste não se comparam. Ponha os dois no mesmo tema e meça de novo' });
  }
  // TEMA PELA METADE -> NÃO MEDI. Fora do 'if (!s)' acima de propósito: 'tema' é campo irmão de
  // 'saude' no snapshot. Temas DIFERENTES entre os lados, cada um coerente, NÃO entram aqui:
  // saem na linha 'tema.lados' acima (NÃO MEDI desde 2026-12-01).
  for (const [lado, snap] of [['prod', prodSnap], ['design', designSnap]]) {
    const probs = temaIncoerente(snap && snap.tema);
    if (!probs || !probs.length) continue;
    const q = probs.join(' | ');
    brutas.push({ dim: 'SAÚDE', campo: `tema.${lado}`, prod: lado === 'prod' ? q : '—', design: lado === 'design' ? q : '—',
      veredito: 'NÃO MEDI', detalhe: `tema aplicado pela metade (o 'theme' deste lado diz "${snap.theme}"): cor e contraste deste lado NÃO são confiáveis. Aplique as três marcas (useTheme.ts) e meça de novo` });
  }
  // PAPEL SÓ OCULTO -> NÃO MEDI. O seletor casou, mas só elementos sem caixa (lista escondida
  // atrás de uma etapa, aba fechada). Medir o escondido dá número plausível de outra coisa;
  // a sonda deixa o papel vazio e diz aqui por quê, em vez de um SEM-DADO genérico.
  for (const [lado, snap] of [['prod', prodSnap], ['design', designSnap]]) {
    const oc = snap && snap.roles && snap.roles.ocultos;
    if (!oc) continue;
    for (const [papel, n] of Object.entries(oc)) {
      brutas.push({ dim: 'SONDA', campo: `${papel}.${lado}`, prod: lado === 'prod' ? `${n} oculto(s)` : '—', design: lado === 'design' ? `${n} oculto(s)` : '—',
        veredito: 'NÃO MEDI', detalhe: `o seletor de '${papel}' casou só elemento(s) sem caixa (escondidos). Abra a vista certa ou aponte um seletor que pegue o visível` });
    }
  }
  const decl = aplicarDeclaracao(brutas, opts.declarado || []);
  const rows = decl.rows;
  const bugs = rows.filter((r) => r.veredito === 'DIVERGE (bug)');
  const shell = rows.filter((r) => r.dim === 'SHELL' && r.veredito === 'DIVERGE (a classificar)');
  const drawer = rows.filter((r) => r.dim === 'DRAWER' && r.veredito === 'DIVERGE (a classificar)');
  return {
    rows,
    bugs: bugs.length,
    shell: shell.length,
    drawer: drawer.length,
    declaradas: decl.declaradas,
    porDeclaracao: decl.porItem,
    declaracoesSemEfeito: decl.semEfeito,
    sameTheme: prodSnap.theme === designSnap.theme,
  };
}

/* ─────────────────────────────────────────────────────────────────────────────
 * CLI
 * ─────────────────────────────────────────────────────────────────────────── */
function fmt(rows) {
  return rows.map((r) => {
    // `a classificar` tem marca PRÓPRIA (▲) e não reusa a de bug (✗): o relatório não pode
    // sugerir culpa que a medição não estabelece. `declarada` (▫) é divergência já classificada
    // por humano — some do contador, mas continua VISÍVEL na listagem, nunca apagada.
    const mark = r.veredito === 'IGUAL' ? '✓'
      : r.veredito === 'SEM-DADO' ? '⬜'
      : r.veredito === 'DIVERGE (a classificar)' ? '▲'
      : r.veredito === 'DIVERGE (declarada)' ? '▫'
      : /tema|dado?|impl/.test(r.veredito) ? '🟡' : '✗';
    return `  ${mark} [${r.dim}] ${r.campo}: prod=${r.prod} · design=${r.design} → ${r.veredito}${r.detalhe ? ' (' + r.detalhe + ')' : ''}`;
  }).join('\n');
}

/**
 * O lado "design" veio de um render do ESPELHO LOCAL?
 *
 * O probe grava `url: location.href`. Espelho local roda por `file:` ou por um
 * http server em localhost; prod é https num domínio real. Só o caso local
 * depende da fidelidade do espelho — comparar prod×prod (dois ambientes) não
 * depende, e por isso não é gateado.
 */
export function ehEspelhoLocal(url) {
  return /^(?:file:|https?:\/\/(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:[/?#]|$))/i.test(String(url || ''));
}

/**
 * Os dois snapshots chegaram na ordem que ESTE script espera?
 *
 * `design-diff --compare` recebe `(prod, design)`; o irmão `style-fingerprint --compare`
 * recebe `(proto, prod)` — ordem INVERTIDA entre os dois, e trocar por engano produz um
 * relatório plausível com os lados espelhados. É o pior tipo de erro: parece certo.
 *
 * A checagem é DERIVADA, não declarada: a sonda já grava `url: location.href`, e o
 * espelho local roda por `file:`/localhost enquanto prod é https num domínio real.
 * Campo auto-declarado (`"lado": "design"`) seria a forma que o §5 já enterrou —
 * catraca sobre o que o autor digita, não sobre o que a máquina mede.
 *
 * LIMITE HONESTO, e por isso o terceiro estado: quando os dois lados são remotos
 * (prod×prod, ou design servido em domínio real) a URL não discrimina e este guarda
 * NÃO CONSEGUE MEDIR — devolve `indeterminado` e não morde. Instrumento que não mediu
 * não afirma nada (§5 2026-07-29).
 */
export function ladosTrocados(prodUrl, designUrl) {
  const p = ehEspelhoLocal(prodUrl);
  const d = ehEspelhoLocal(designUrl);
  if (p && !d) return { trocados: true, motivo: `o 1º arquivo é espelho local (${prodUrl}) e o 2º é remoto (${designUrl})` };
  if (!p && !d) return { trocados: false, indeterminado: true, motivo: 'os dois lados são remotos — a URL não discrimina' };
  if (p && d) return { trocados: false, indeterminado: true, motivo: 'os dois lados são locais — a URL não discrimina' };
  return { trocados: false };
}

/* ─────────────────────────────────────────────────────────────────────────────
 * D0 — IDENTIDADE DA VIEW (pré-condição, não dimensão)
 *
 * POR QUE EXISTE. `ancora.mjs` responde QUAL ARQUIVO é a âncora — nunca QUAL VIEW
 * dentro dele. Medido em 2026-08-28: 38 telas apontam pra uma âncora que desenha
 * várias telas (ponto-telas.jsx sozinho serve 17; jana-merge.jsx, 3). O shell do
 * Cowork carrega os protótipos JUNTOS, então "abrir a âncora" não diz em que tela
 * você está. Sem esta trava, comparar mede a TELA ERRADA e devolve um veredito
 * PLAUSÍVEL — o pior tipo de erro, porque nada nele denuncia o engano.
 *
 * Aconteceu comigo na mesma data: medi "3 KPIs no protótipo × 4 na prod" e ia
 * reportar divergência, olhando a view do cockpit de cobrança em vez do Painel.
 *
 * COMO DECIDE. A copy pinada no `contrato/<tela>.contract.json` é a assinatura da
 * tela — ela já é lei ([W] aprova copy) e já existe. Casamos as copies contra o
 * texto visível de cada lado, case-insensitive e com espaço normalizado.
 *
 * O QUE NÃO É. Não mede fidelidade nem conta como dimensão: só responde "os dois
 * lados são a MESMA tela?". Estado alternativo (vazio, sem-histórico, plano
 * Grátis) legitimamente não aparece num render com dados — por isso o critério é
 * PISO (≥1 casamento), não igualdade.
 * ──────────────────────────────────────────────────────────────────────────── */
const normalizar = (t) => String(t || '').replace(/\s+/g, ' ').trim().toLowerCase();

export function copiesDoContrato(contrato) {
  const secs = contrato?.secoes || contrato?.sections || [];
  const out = [];
  for (const s of secs) {
    for (const c of (s.copy || s.copies || s.textos || [])) {
      if (typeof c === 'string' && c.trim()) out.push({ secao: s.id || '?', copy: c });
    }
  }
  return out;
}

export function verificarIdentidade(snap, contrato) {
  const copies = copiesDoContrato(contrato);
  if (!copies.length) return { estado: 'SEM-DADO', motivo: 'contrato sem copy pinada', achadas: 0, total: 0 };
  if (typeof snap?.assinatura !== 'string') {
    // Snapshot de sonda ANTERIOR ao D0. Não mente por omissão (mesma regra do D9).
    return { estado: 'SEM-DADO', motivo: 'snapshot sem `assinatura` — re-injete a sonda atual (--probe)', achadas: 0, total: copies.length };
  }
  const corpo = normalizar(snap.assinatura);
  const achadas = copies.filter((c) => corpo.includes(normalizar(c.copy)));
  const faltando = copies.filter((c) => !corpo.includes(normalizar(c.copy)));
  return {
    // NÃO crava veredito sozinho: um lado isolado não responde "é a MESMA tela?".
    // Medido ao vivo em 2026-08-28: a view Conversa casou 1/9 só por "plano Pro",
    // copy do HEADER compartilhado — passaria num piso de >=1. O veredito é
    // RELACIONAL e mora em `identidadeRelacional`.
    estado: achadas.length >= 1 ? 'CASOU' : 'ZERO',
    achadas: achadas.length,
    total: copies.length,
    quais: achadas.map((c) => c.copy),
    faltando: faltando.map((c) => c.copy),
  };
}

/**
 * O veredito RELACIONAL — os dois lados são a MESMA tela?
 *
 * Copy de shell (header, sidebar, selo de plano) aparece em TODA view, então
 * contagem absoluta não distingue. O que distingue é a ASSIMETRIA: se um lado
 * casa as copies de seção e o outro só as do shell, eles não são a mesma tela.
 *
 * Critério (medido no caso real Painel×Conversa: 3 × 1):
 *   · qualquer lado com ZERO           -> OUTRA-TELA
 *   · menor < metade do maior E dif>=2 -> OUTRA-TELA  (assimetria estrutural)
 *   · senão                            -> OK
 * O `dif>=2` evita acusar 2×1 e 1×0.5, onde a diferença cabe em ruído de estado.
 */
export function identidadeRelacional(vProd, vDesign) {
  if (vProd.estado === 'SEM-DADO' || vDesign.estado === 'SEM-DADO') {
    return { estado: 'SEM-DADO', motivo: vProd.motivo || vDesign.motivo };
  }
  const a = vProd.achadas, b = vDesign.achadas;
  if (a === 0 || b === 0) {
    return { estado: 'OUTRA-TELA', motivo: 'um dos lados nao casou NENHUMA copy do contrato' };
  }
  const menor = Math.min(a, b), maior = Math.max(a, b);
  if (menor * 2 < maior && (maior - menor) >= 2) {
    return { estado: 'OUTRA-TELA', motivo: 'assimetria estrutural: ' + a + ' x ' + b + ' copies — um lado so casou copy de shell' };
  }
  return { estado: 'OK', motivo: a + ' x ' + b + ' copies' };
}

/**
 * `--declarado <arquivo>` — o valor NÃO começa com `--`, então cairia no filtro de arquivos
 * posicionais e seria lido como snapshot. Extrai-se o par antes de qualquer outra leitura.
 */
function extrairDeclarado(argv) {
  const i = argv.indexOf('--declarado');
  if (i < 0) return { itens: [], argvLimpo: argv };
  const caminho = argv[i + 1];
  if (!caminho || caminho.startsWith('--')) { console.error('uso: --declarado <arquivo.json>'); process.exit(2); }
  let itens;
  try {
    itens = validarDeclaracao(JSON.parse(readFileSync(caminho, 'utf8')));
  } catch (e) {
    console.error(`\n  ⛔ declaração inválida (${caminho}): ${e.message}\n`);
    process.exit(2);
  }
  return { itens, argvLimpo: argv.filter((_, k) => k !== i && k !== i + 1) };
}

function runCompare(argvBruto) {
  const { itens: declarado, argvLimpo: argv } = extrairDeclarado(argvBruto);
  const files = argv.filter((a) => !a.startsWith('--'));
  if (files.length < 2) { console.error('uso: --compare <prod.json> <design.json>'); process.exit(2); }
  const prodSnap = JSON.parse(readFileSync(files[0], 'utf8'));
  const designSnap = JSON.parse(readFileSync(files[1], 'utf8'));

  // ── DUAS GUARDAS ANTES DE COMPARAR, E A ORDEM ENTRE ELAS IMPORTA ──────────
  // Elas respondem perguntas DIFERENTES e ambas ficam (merge 2026-08-31, #6480 × #6490):
  //   ORDEM (esta)  os lados estão na POSIÇÃO certa?  → (prod, design)
  //   D0 (abaixo)   os dois lados são a MESMA TELA?
  // ORDEM roda PRIMEIRO de propósito: se os argumentos vierem trocados, o D0 ainda
  // funciona (o veredito dele é relacional) mas IMPRIME os rótulos `prod`/`design`
  // invertidos — diagnostica certo e reporta mentindo. Provar a posição antes faz o
  // resto do relatório nomear cada lado pelo que ele é.
  // ORDEM DOS LADOS (2026-08-31) — este script recebe (prod, design); o irmão
  // style-fingerprint recebe (proto, prod). Invertido entre os dois, e o relatório
  // espelhado sai plausível. Morde ANTES de comparar, senão o número já saiu errado.
  const ordem = ladosTrocados(prodSnap.url, designSnap.url);
  if (ordem.trocados) {
    console.error(
      `\n  ⛔ LADOS TROCADOS — ${ordem.motivo}.` +
      '\n     `design-diff --compare` recebe <prod.json> <design.json>, NESTA ordem.' +
      '\n     (o irmão `style-fingerprint --compare` recebe <proto.json> <prod.json> — invertido; é a pegadinha)' +
      '\n     Inverta os dois arquivos e rode de novo.\n',
    );
    process.exit(2);
  }

  // ── D0 · IDENTIDADE — os dois lados são a MESMA tela? ─────────────────────
  // Roda ANTES de qualquer dimensão: comparar telas diferentes produz veredito
  // plausível e errado. Opt-in por --contrato (não quebra uso existente), mas
  // quando passado é FAIL-CLOSED — mesmo vocabulário da guarda de proveniência
  // logo abaixo: exit 2 = NÃO MEDI, nunca 0.
  const iContrato = argv.indexOf('--contrato');
  if (iContrato !== -1) {
    const arq = argv[iContrato + 1];
    if (!arq || arq.startsWith('--')) { console.error('uso: --contrato <arquivo.contract.json>'); process.exit(2); }
    const contrato = JSON.parse(readFileSync(arq, 'utf8'));
    const lados = [['prod', prodSnap], ['design', designSnap]];
    const vereditos = lados.map(([nome, snap]) => [nome, verificarIdentidade(snap, contrato)]);
    console.log('');
    console.log('  D0 · IDENTIDADE DA VIEW  (contrato: ' + arq + ')');
    for (const [nome, v] of vereditos) {
      console.log('    ' + nome.padEnd(7) + v.estado.padEnd(11) + v.achadas + '/' + v.total + ' copies'
        + (v.motivo ? '  — ' + v.motivo : '')
        + (v.quais && v.quais.length ? '  ✓ ' + v.quais.slice(0, 2).join(' · ') : ''));
    }
    const rel = identidadeRelacional(vereditos[0][1], vereditos[1][1]);
    console.log('    veredito ' + rel.estado + '  — ' + (rel.motivo || ''));
    const ruins = rel.estado === 'OK' ? [] : [['identidade', rel]];
    if (ruins.length) {
      console.error('');
      console.error('  ⛔ NÃO MEDI — identidade da view não provada: ' + (rel.motivo || rel.estado));
      console.error('     Nenhuma copy pinada do contrato apareceu no render, ou a sonda é anterior ao D0.');
      console.error('');
      console.error('  Isto NÃO é divergência de fidelidade: é sinal de que o render pode ser OUTRA TELA.');
      console.error('  O shell do Cowork carrega vários protótipos juntos, e 38 telas compartilham âncora.');
      console.error('  Navegue até a view certa (ou re-injete a sonda atual) e rode de novo.');
      process.exit(2);
    }
  }

  const res = compare(prodSnap, designSnap, { declarado });
  if (argv.includes('--json')) { console.log(JSON.stringify(res, null, 2)); }
  else {
    console.log(`\n  DESIGN-DIFF — prod(${prodSnap.theme}) × design(${designSnap.theme})${res.sameTheme ? '' : '  ⚠ TEMAS DIFERENTES — compare no mesmo tema (regra do protocolo)'}\n`);
    console.log(fmt(res.rows));
    console.log(`\n  ✗ DIVERGE(bug): ${res.bugs}`);
    console.log(`  ▲ SHELL a classificar: ${res.shell}${res.declaradas ? `   ▫ declaradas: ${res.declaradas}` : ''}`);
    if (res.rows.some((r) => r.dim === 'DRAWER')) console.log(`  ▲ GAVETA a classificar: ${res.drawer}`);
    if (res.shell > 0 || res.drawer > 0) {
      console.log(
        '\n  As 3 categorias de divergência de SHELL e GAVETA — a máquina NÃO as distingue, quem classifica é humano:' +
        '\n    DECIDIDA      alguém escolheu (ex.: a prod ter um atalho que o design não tem)' +
        '\n    DERIVA        ninguém escolheu — foi acontecendo' +
        '\n    DESIGN-ANDOU  o design mudou e a prod ficou na versão anterior' +
        '\n  O que for DECIDIDA vira entrada em --declarado <arquivo.json>: { "itens": [ { "campo": "...", "motivo": "..." } ] }',
      );
    }
    for (const d of res.porDeclaracao) {
      if (d.silenciou > 0) console.log(`  ▫ declarado ${d.campo} → silenciou ${d.silenciou} linha(s): ${d.motivo}`);
    }
    if (res.declaracoesSemEfeito.length) {
      console.log(`\n  ⚠ declaração SEM EFEITO (não casou nada — campo errado, ou a divergência já sumiu): ${res.declaracoesSemEfeito.join(', ')}`);
    }
    console.log('');
  }
  // FONTE QUE NÃO CARREGOU SAI 2, ANTES DO 1 (2026-11-27). As linhas SAÚDE aparecem no relatório,
  // mas o processo saía 0 — ou 1 com --check, acusando como bug a medida de um render na fonte
  // reserva. Vem antes do --check de propósito: com um lado sem fonte, o "DIVERGE(bug)" não vale.
  // Folha vazia e token morto seguem só no relatório. O token passou a ser lido no escopo da página
  // (correção 5), mas ligá-lo aqui ainda derruba 2 casos do --selftest-sonda do lote (medido em
  // 2026-11-27: a fixture da gaveta não declara --pos/--neg/--warn) e o falso-positivo na tela
  // real não foi medido. Fica como aviso até essa medição.
  const semFonte = res.rows.filter((r) => r.dim === 'SAÚDE' && /^fontes\./.test(r.campo) && r.veredito === 'NÃO MEDI');
  if (semFonte.length) {
    console.error(`\n  ⛔ NÃO MEDI — fonte não carregou em: ${semFonte.map((r) => `${r.campo} (${r.prod !== '—' ? r.prod : r.design})`).join('; ')}. A tela desenhou na fonte reserva. Conserte o servidor (caminho do arroba-font-face) e meça de novo.\n`);
    process.exit(2);
  }
  // TEMA PELA METADE SAI 2 PELO MESMO MOTIVO (2026-11-27): com marcas divergentes ou título sem
  // contraste com o fundo, o "DIVERGE(bug)" de cor deste lado não vale.
  const temaMeio = res.rows.filter((r) => r.dim === 'SAÚDE' && /^tema\./.test(r.campo) && r.veredito === 'NÃO MEDI');
  if (temaMeio.length) {
    console.error(`\n  ⛔ NÃO MEDI — tema pela metade em: ${temaMeio.map((r) => `${r.campo} (${r.prod !== '—' ? r.prod : r.design})`).join('; ')}.\n`);
    process.exit(2);
  }
  // ESTADO EM VOO SAI 2 PELO MESMO MOTIVO (2026-12-01): cor de quadro intermediário não é bug.
  const emVoo = res.rows.filter((r) => r.dim === 'SAÚDE' && /^estavel\./.test(r.campo) && r.veredito === 'NÃO MEDI');
  if (emVoo.length) {
    console.error(`\n  ⛔ NÃO MEDI — snapshot instável (transição em curso) em: ${emVoo.map((r) => `${r.campo} (${r.prod !== '—' ? r.prod : r.design})`).join('; ')}. Espere a transição terminar e rode a sonda de novo.\n`);
    process.exit(2);
  }
  // TELA MONTANDO, JANELA/ZOOM E TEMAS DIFERENTES SAEM 2 PELO MESMO MOTIVO (2026-12-01).
  const preCond = res.rows.filter((r) => r.dim === 'SAÚDE' && /^(dom\.|janela\.lados$|tema\.lados$)/.test(r.campo) && r.veredito === 'NÃO MEDI');
  if (preCond.length) {
    console.error(`\n  ⛔ NÃO MEDI — ${preCond.map((r) => `${r.campo} (${r.prod} × ${r.design})`).join('; ')}. ${preCond.map((r) => r.detalhe).join(' · ')}.\n`);
    process.exit(2);
  }
  // UMA LEITURA SÓ: a estabilidade da montagem não foi medida. Aviso no relatório humano; o lote
  // (--json) já lê a contagem duas vezes antes de injetar a sonda.
  if (!argv.includes('--json')) {
    for (const [lado, snap] of [['prod', prodSnap], ['design', designSnap]]) {
      const dm = snap && snap.saude && snap.saude.dom;
      if (dm && dm.estavel == null) console.log(`  ℹ dom.${lado}: ${dm.leituras === 1 ? '1 leitura só' : `2ª leitura ${dm.intervaloMs}ms depois (mínimo 500)`} — a montagem da tela não foi conferida. Injete a sonda de novo depois de 1s e salve a 2ª.`);
    }
  }
  if (argv.includes('--check') && res.bugs > 0) process.exit(1);

  // ── NÃO MEDI ≠ MEDI E BATEU (auditoria adversarial 2026-08-28) ────────────
  // `res.shell` conta só `DIVERGE (a classificar)`; `SEM-DADO` não entrava em
  // contador nenhum, então shell ausente saía **exit 0** — o código que um
  // script lê como "pode seguir". E esse era o caminho DEFAULT: nenhum dos três
  // donos do processo (skill `comparar-design-prod`, PROTOCOLO-COMPARACAO-RUNTIME,
  // hook `design-compare-protocol`) ensinava a declarar `__SB_ROLES`, então quem
  // seguisse o protocolo injetava a sonda sem ele → `shell: null` → verde tendo
  // medido NADA. Zero medido lido como zero divergente é o mesmo defeito de
  // "0 failed" numa suíte que não rodou.
  // Sai 2 (não 1) pelo mesmo vocabulário do guarda de proveniência logo abaixo:
  // 1 = medi e divergiu · 2 = não consegui medir.
  if (argv.includes('--check-shell')) {
    const semDadoShell = res.rows.filter((r) => r.dim === 'SHELL' && r.veredito === 'SEM-DADO');
    if (semDadoShell.length) {
      console.error(
        `\n  ⛔ NÃO MEDI — ${semDadoShell.length} linha(s) de shell sem dado. "0 divergências" aqui NÃO significa "igual".` +
        `\n     Declare window.__SB_ROLES nos DOIS lados antes de injetar a sonda:` +
        `\n       node scripts/design/design-diff.mjs --shell-roles\n`);
      process.exit(2);
    }
    if (res.shell > 0) process.exit(1);
  }

  // Mesma regra para a GAVETA: 1 = medi e divergiu · 2 = não medi. Sem linha de DRAWER
  // nenhuma é "não medi" também — a gaveta não foi declarada, ou não estava aberta.
  if (argv.includes('--check-drawer')) {
    const linhas = res.rows.filter((r) => r.dim === 'DRAWER');
    const semDado = linhas.filter((r) => r.veredito === 'SEM-DADO');
    if (!linhas.length || semDado.length) {
      console.error(
        `\n  ⛔ NÃO MEDI — ${linhas.length ? `${semDado.length} linha(s) de gaveta sem dado` : 'nenhuma gaveta nos snapshots'}. "0 divergências" aqui NÃO significa "igual".` +
        '\n     Declare `drawer` em window.__DD_ROLES nos DOIS lados e abra a gaveta ANTES de injetar a sonda.\n');
      process.exit(2);
    }
    if (res.drawer > 0) process.exit(1);
  }
}

function selftest() {
  // FIXTURE HERMÉTICO — reproduz o incidente 2026-07-07 (center×left) + dark-mode.
  const prod = { theme: 'dark', roles: {
    kpi: { count: 5, tag: 'BUTTON', overflowX: true, items: Array(5).fill(0).map((_, i) => ({ label: 'kpi' + i, textAlign: 'center', alignItems: 'normal', textColor: 'oklch(0.374 0.01 67)', smallAlign: 'center', valueFontPx: 26 })) },
    title: { fontPx: 22, weight: '600', color: 'oklch(0.984 0 0)' },
    primary: { bg: 'oklch(0.55 0.15 295)', color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' },
    filterRows: 1,
  } };
  const design = { theme: 'dark', roles: {
    kpi: { count: 5, tag: 'DIV', overflowX: false, items: Array(5).fill(0).map((_, i) => ({ label: 'kpi' + i, textAlign: 'start', alignItems: 'normal', textColor: 'oklch(0.965 0 0)', smallAlign: 'start', valueFontPx: 22 })) },
    title: { fontPx: 22, weight: '600', color: 'oklch(0.965 0 0)' },
    primary: { bg: 'oklch(0.72 0.15 295)', color: 'oklch(0.99 0 0)', border: 'oklch(0.62 0.15 295)' },
    filterRows: 2,
  } };
  const res = compare(prod, design);
  const has = (dim, campo) => res.rows.some((r) => r.dim === dim && r.campo.includes(campo) && r.veredito.startsWith('DIVERGE'));
  const checks = [
    ['D8 pega center×left (o erro de 07/07)', has('D8', 'text-align')],
    ['D8 pega button×div (a causa)', has('D8', 'tag')],
    ['D2 pega overflow-x (A PAGAR cortado)', has('D2', 'overflowX')],
    ['D2 pega filtro 1×2 linhas', has('D2', 'filtro')],
    ['D6 pega roxo escuro×roxinho (lightness)', has('D6', 'lightness')],
    ['D6 pega texto KPI escuro no dark', has('D6', 'kpi texto')],
    ['D4 pega VALOR do KPI (campo que a sonda media e o compare ignorava)', has('D4', 'kpi valor')],
    ['--check sairia 1 (tem bug)', res.bugs > 0],

    // ── D0 · IDENTIDADE — bite-test: MORDE na view errada, PASSA na certa.
    // Gate que só sabe passar é carimbo; por isso o caso negativo vem junto.
    ...(() => {
      const contrato = { secoes: [
        { id: 'painel-metas-header', copy: ['Metas ativas', 'Acompanhamento contínuo'] },
        { id: 'painel-meta-apurando', copy: ['Aguardando apuração…'] },
      ] };
      // BOA: a view certa. Só UMA copy casa — é o PISO, de propósito: estado
      // alternativo (vazio, sem-histórico) legitimamente não renderiza com dados.
      const boa = { assinatura: 'METAS ATIVAS mai/2026 Faturamento mensal Aguardando apuração…' };
      // RUIM: outra tela do MESMO shell — foi exatamente o engano de 2026-08-28.
      const ruim = { assinatura: 'RECEITA MÊS R$ 47k A RECEBER VENCIDO TICKET MÉDIO' };
      // ANTIGA: sonda anterior ao D0 — não pode virar OK por omissão.
      const antiga = { roles: {} };
      const vB = verificarIdentidade(boa, contrato);
      const vR = verificarIdentidade(ruim, contrato);
      const vA = verificarIdentidade(antiga, contrato);
      return [
        ['D0 PASSA quando os dois lados sao a mesma tela', identidadeRelacional(vB, vB).estado === 'OK'],
        ['D0 MORDE view errada que casa ZERO copy', identidadeRelacional(vB, vR).estado === 'OUTRA-TELA'],
        ['D0 nao mente com sonda antiga (SEM-DADO, nao OK)', identidadeRelacional(vB, vA).estado === 'SEM-DADO'],
        ['D0 e case/espaco-insensivel (METAS ATIVAS = Metas ativas)', vB.quais.includes('Metas ativas')],
        // O CASO QUE ME PEGOU AO VIVO em 2026-08-28: a view errada casou 1 copy —
        // "plano Pro", do HEADER compartilhado — e passaria num piso de >=1.
        // Só a ASSIMETRIA (3 x 1) a denuncia. Sem este caso o gate seria carimbo.
        ['D0 MORDE view errada que casa so copy de SHELL (3 x 1)',
          identidadeRelacional({ estado: 'CASOU', achadas: 3 }, { estado: 'CASOU', achadas: 1 }).estado === 'OUTRA-TELA'],
        ['D0 NAO acusa diferenca pequena (3 x 2, ruido de estado)',
          identidadeRelacional({ estado: 'CASOU', achadas: 3 }, { estado: 'CASOU', achadas: 2 }).estado === 'OK'],
      ];
    })(),
  ];
  // controle: dois lados IGUAIS não acusam bug
  const eq = compare(design, design);
  checks.push(['design×design = 0 bug (não mente)', eq.bugs === 0]);

  // ── D9 TEXTO (2026-08-26) — fixture do caso Arquivos/Index ───────────────────
  // Números do fixture = os MEDIDOS na sonda injetada no protótipo vivo naquele dia
  // (acervo: dataBr 10 · dataIso 0 · snakeCru 0 · retencao-regras: snakeCru 1 hard_delete).
  // Fixture próprio (NÃO reusa `base()`, que só é declarado adiante — const em TDZ).
  // As outras 4 dimensões ficam idênticas nos dois lados de propósito: assim qualquer
  // bug que o selftest acusar aqui é da D9, não contaminação de outra dimensão.
  const comTexto = (contratos) => ({ theme: 'dark', roles: {
    kpi: { count: 1, tag: 'DIV', overflowX: false, items: [{ label: 'k', textAlign: 'start', alignItems: 'normal', textColor: 'oklch(0.965 0 0)', smallAlign: 'start', valueFontPx: 22 }] },
    title: { fontPx: 22, weight: '600', color: 'oklch(0.965 0 0)' },
    primary: { bg: 'oklch(0.55 0.15 295)', color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' },
    filterRows: 1,
    contratos,
  } });
  const d9prod = comTexto([
    { nome: 'acervo', classes: { dataIso: 10, dataBr: 0, snakeCru: 0 }, exemplos: { dataIso: ['2026-09-07'] } },
    { nome: 'retencao-regras', classes: { dataIso: 0, dataBr: 0, snakeCru: 1 }, exemplos: { snakeCru: ['hard_delete'] } },
    { nome: 'trilha', classes: { dataIso: 4, dataBr: 0, snakeCru: 0 }, exemplos: { dataIso: ['2026-06-09'] } },
  ]);
  const d9design = comTexto([
    { nome: 'acervo', classes: { dataIso: 0, dataBr: 10, snakeCru: 0 }, exemplos: { dataBr: ['22/08/2031'] } },
    { nome: 'retencao-regras', classes: { dataIso: 0, dataBr: 0, snakeCru: 1 }, exemplos: { snakeCru: ['hard_delete'] } },
    { nome: 'trilha', classes: { dataIso: 0, dataBr: 4, snakeCru: 0 }, exemplos: { dataBr: ['09/06/2026'] } },
  ]);
  const r9 = compare(d9prod, d9design);
  const tem9 = (campo, ver) => r9.rows.some((r) => r.dim === 'D9' && r.campo.includes(campo) && r.veredito === ver);
  checks.push(['D9 pega data ISO na prod onde o design tem dd/mm/aaaa', tem9('acervo.dataIso', 'DIVERGE (bug)')]);
  checks.push(['D9 pega o mesmo par pela regra formato-de-data', tem9('acervo.formato-de-data', 'DIVERGE (bug)')]);
  checks.push(['D9 pega a Trilha (o segundo ISO do relatório)', tem9('trilha.dataIso', 'DIVERGE (bug)')]);
  // O `hard_delete` está nos DOIS lados → não é regressão da travessia. Acusar como bug
  // mandaria consertar a tela, quando quem carrega a forma crua é o protótipo.
  checks.push(['D9 NÃO chama de bug o que os dois lados têm', !tem9('retencao-regras.snakeCru', 'DIVERGE (bug)')]);
  checks.push(['D9 controle: prod×prod não acusa nada', compare(d9prod, d9prod).rows.filter((r) => r.dim === 'D9' && r.veredito.startsWith('DIVERGE')).length === 0]);
  // direção: crua SÓ no design = defeito da FONTE, e o veredito tem que dizer isso.
  const soNaFonte = compare(
    comTexto([{ nome: 'x', classes: { dataIso: 0, dataBr: 0, snakeCru: 0 }, exemplos: {} }]),
    comTexto([{ nome: 'x', classes: { dataIso: 0, dataBr: 0, snakeCru: 2 }, exemplos: { snakeCru: ['hard_delete'] } }]),
  );
  checks.push(['D9 separa "fonte errada" de "prod errada"', soNaFonte.rows.some((r) => r.veredito === 'DIVERGE (fonte)') && soNaFonte.bugs === 0]);
  // snapshot velho (sem a sonda nova) → SEM-DADO, nunca verde por omissão.
  const semSonda = comTexto([]);
  delete semSonda.roles.contratos;
  const velho = compare(semSonda, semSonda);
  checks.push(['D9 com sonda antiga sai SEM-DADO, não IGUAL', velho.rows.some((r) => r.dim === 'D9' && r.veredito === 'SEM-DADO')]);

  // ── CÉLULA DA TABELA (2026-08-27) — o caso que [W] viu na Arquivos/Index ────────
  // O lado DESIGN são os valores MEDIDOS na sonda injetada no protótipo vivo naquele dia
  // (7 colunas; FP 0/7 depois de trocar a detecção de pílula por classe pela detecção por
  // forma + corte de controle). O lado PROD reproduz o que a tela renderiza — é FIXTURE,
  // construído, e não uma medição de produção: o objetivo aqui é pinar a LÓGICA do
  // comparador, não afirmar o estado da prod.
  const comCelulas = (celulas) => ({ theme: 'dark', roles: { ...comTexto([]).roles, celulas } });
  const designCel = comCelulas([
    { col: 0, tag: null, mono: true, corPropria: true, blocos: 5, pill: null },
    { col: 1, tag: 'BUTTON', mono: true, corPropria: true, blocos: 2, pill: null },
    { col: 2, tag: null, mono: true, corPropria: true, blocos: 2, pill: { borda: true, dot: true } },
  ]);
  const prodCel = comCelulas([
    { col: 0, tag: null, mono: true, corPropria: true, blocos: 5, pill: null },
    // "Vinculado a": virou <span> cru — sem link, sem mono, sem cor, sem sub-linha.
    { col: 1, tag: null, mono: false, corPropria: false, blocos: 1, pill: null },
    // "Classificação": tem pílula, mas sem dot e com a sub-linha fora de mono.
    { col: 2, tag: null, mono: false, corPropria: true, blocos: 2, pill: { borda: true, dot: false } },
  ]);
  const rc = compare(prodCel, designCel);
  const temC = (campo, dim) => rc.rows.some((r) => r.dim === dim && r.campo.includes(campo) && r.veredito === 'DIVERGE (bug)');
  checks.push(['célula: pega o link que virou texto morto (D8)', temC('col1.alcancavel', 'D8')]);
  // A e BUTTON sao as duas formas legitimas de alcancar: diferenca de tag NAO e bug.
  const doisAlcancaveis = compare(
    comCelulas([{ col: 0, tag: 'A', mono: true, corPropria: true, blocos: 2, pill: null }]),
    comCelulas([{ col: 0, tag: 'BUTTON', mono: true, corPropria: true, blocos: 2, pill: null }]),
  );
  checks.push(['célula: A x BUTTON (os dois alcançáveis) NÃO é bug', doisAlcancaveis.bugs === 0 && doisAlcancaveis.rows.some((r) => r.veredito === 'DIVERGE (impl)')]);
  // TAMANHO da célula (2026-11-30): bite + controles. Fixture, não medição.
  const comPxCel = (fontPx, blocos) => comCelulas([{ col: 0, tag: null, mono: false, corPropria: true, blocos, fontPx, pill: null }]);
  checks.push(['célula: pega o tamanho divergente (D4 col0.font-size, 13 × 12,5)', compare(comPxCel(13, 2), comPxCel(12.5, 2)).rows.some((r) => r.dim === 'D4' && r.campo === 'col0.font-size' && r.veredito === 'DIVERGE (bug)')]);
  checks.push(['célula: CONTROLE tamanho igual (12,5 × 12,5) não acusa', !compare(comPxCel(12.5, 2), comPxCel(12.5, 2)).rows.some((r) => r.campo === 'col0.font-size')]);
  checks.push(['célula: CONTROLE célula sem texto num lado não compara tamanho', !compare(comPxCel(13, 0), comPxCel(12.5, 1)).rows.some((r) => r.campo === 'col0.font-size')]);
  checks.push(['célula: CONTROLE tamanho ausente não acusa', !compare(comPxCel(undefined, 2), comPxCel(12.5, 2)).rows.some((r) => r.campo === 'col0.font-size')]);
  checks.push(['célula: pega a sub-linha em mono que sumiu (D4)', temC('col1.mono', 'D4')]);
  checks.push(['célula: pega a cor que a prod deixou de pintar (D6)', temC('col1.cor', 'D6')]);
  // PESO da célula (2026-11-30): bite + controles. Fixture, não medição.
  const comPesoCel = (weight, blocos) => comCelulas([{ col: 0, tag: null, mono: false, corPropria: true, blocos, weight, pill: null }]);
  const rPeso = compare(comPesoCel('700', 2), comPesoCel('600', 2));
  checks.push(['célula: pega o peso divergente (D4 col0.peso, 700 × 600)', rPeso.rows.some((r) => r.dim === 'D4' && r.campo === 'col0.peso' && r.veredito === 'DIVERGE (bug)')]);
  checks.push(['célula: CONTROLE peso igual (600 × 600) não acusa', !compare(comPesoCel('600', 2), comPesoCel('600', 2)).rows.some((r) => r.campo === 'col0.peso')]);
  checks.push(['célula: CONTROLE "bold" × 700 normaliza e não acusa', !compare(comPesoCel('bold', 1), comPesoCel('700', 1)).rows.some((r) => r.campo === 'col0.peso')]);
  checks.push(['célula: CONTROLE célula sem texto num lado não compara peso', !compare(comPesoCel('700', 0), comPesoCel('400', 1)).rows.some((r) => r.campo === 'col0.peso')]);
  checks.push(['célula: CONTROLE peso ausente (snapshot antigo) não acusa', !compare(comPesoCel(undefined, 2), comPesoCel('600', 2)).rows.some((r) => r.campo === 'col0.peso')]);
  // TIPOGRAFIA DO CABEÇALHO (2026-11-30): bite + controles. Fixture, não medição.
  const thT = (w, extra) => ({ fontPx: 10.5, weight: w, transform: 'uppercase', letterSpacing: 0.42, ...(extra || {}) });
  const comCab = (t0, t1) => comCelulas([
    { col: 0, cabecalho: 'Venda', cabecalhoTipo: t0, tag: null, mono: false, corPropria: true, blocos: 1, pill: null },
    { col: 1, cabecalho: 'Cliente', cabecalhoTipo: t1, tag: null, mono: false, corPropria: true, blocos: 1, pill: null },
  ]);
  const rCabTh = compare(comCab(thT('500'), thT('500')), comCab(thT('600'), thT('600'))).rows.filter((r) => r.campo.startsWith('cabeçalho.'));
  checks.push(['cabeçalho: peso 500 × 600 nas 2 colunas vira UMA linha D4 que nomeia as 2', rCabTh.length === 1 && rCabTh[0].dim === 'D4' && rCabTh[0].campo === 'cabeçalho.peso' && rCabTh[0].veredito === 'DIVERGE (bug)' && /em 2 coluna/.test(rCabTh[0].detalhe)]);
  checks.push(['cabeçalho: pega caixa e espaçamento divergentes', (() => { const r = compare(comCab(thT('600', { transform: 'none', letterSpacing: 0 }), null), comCab(thT('600'), null)).rows; return r.some((x) => x.campo === 'cabeçalho.caixa') && r.some((x) => x.campo === 'cabeçalho.espaçamento'); })()]);
  checks.push(['cabeçalho: pega tamanho 11 × 10,5', compare(comCab(thT('600', { fontPx: 11 }), null), comCab(thT('600'), null)).rows.some((x) => x.campo === 'cabeçalho.font-size')]);
  checks.push(['cabeçalho: CONTROLE iguais não acusam', !compare(comCab(thT('600'), thT('600')), comCab(thT('600'), thT('600'))).rows.some((r) => r.campo.startsWith('cabeçalho.'))]);
  checks.push(['cabeçalho: CONTROLE sem medida num lado (sr-only / snapshot antigo) não acusa', !compare(comCab(null, undefined), comCab(thT('600'), thT('700'))).rows.some((r) => r.campo.startsWith('cabeçalho.'))]);
  // Célula só-ícone (2026-10-14, Arquivos/Index col6): sem texto a sonda devolve a cor do
  // CONTROLE, ou null. null nunca pode virar divergência — era o FP 'herda a da linha'.
  const soIcone = (corPropria) => comCelulas([{ col: 0, tag: 'A', mono: false, corPropria, blocos: 0, pill: null }]);
  const comTextoPintado = comCelulas([{ col: 0, tag: 'BUTTON', mono: false, corPropria: true, blocos: 3, pill: null }]);
  checks.push(['célula só-ícone medida (cor do controle) NÃO acusa .cor', !compare(soIcone(true), comTextoPintado).rows.some((r) => r.campo === 'col0.cor')]);
  checks.push(['célula sem texto nem controle (null) NÃO acusa .cor', !compare(soIcone(null), comTextoPintado).rows.some((r) => r.campo === 'col0.cor')]);
  checks.push(['célula só-ícone que de fato herda AINDA acusa .cor (D6)', compare(soIcone(false), comTextoPintado).rows.some((r) => r.campo === 'col0.cor' && r.veredito === 'DIVERGE (bug)')]);
  const temV = (campo, ver) => rc.rows.some((r) => r.campo.includes(campo) && r.veredito === ver);
  checks.push(['célula: aponta a sub-linha sumida como SINAL, não como bug', temV('col1.blocos', 'DIVERGE (dado?)')]);
  // O blocos NAO pode emitir veredito duro: ele nao distingue conteudo perdido de dado diferente.
  checks.push(['célula: blocos NUNCA vira DIVERGE (bug)', !rc.rows.some((r) => r.campo.includes('blocos') && r.veredito === 'DIVERGE (bug)')]);
  checks.push(['célula: pega a pílula que perdeu o dot (D6)', temC('col2.pílula.dot', 'D6')]);
  // Rotula com a dimensão CANÔNICA do protocolo — nada de número novo.
  // (O escopo SHELL fica FORA deste universo de propósito: ele não é dimensão do protocolo,
  //  é outro objeto medido — o shell, não a tela. A intenção do check é intacta: as linhas de
  //  CÉLULA continuam obrigadas a falar D2/D4/D6/D8/D9.)
  checks.push(['célula: usa D2/D4/D6/D8, não inventa dimensão', rc.rows.filter((r) => r.dim !== 'SHELL').every((r) => ['D2', 'D4', 'D6', 'D8', 'D9'].includes(r.dim))]);
  // Controles negativos: iguais não acusam, e coluna intocada (col0) fica fora do relatório.
  checks.push(['célula CONTROLE: design×design = 0 divergência', compare(designCel, designCel).rows.filter((r) => /^col/.test(r.campo) && r.veredito.startsWith('DIVERGE')).length === 0]);
  checks.push(['célula CONTROLE: prod×prod = 0 divergência', compare(prodCel, prodCel).rows.filter((r) => /^col/.test(r.campo) && r.veredito.startsWith('DIVERGE')).length === 0]);
  checks.push(['célula CONTROLE: coluna idêntica (col0) não vira linha', !rc.rows.some((r) => r.campo.startsWith('col0'))]);
  // Sem `tableRow` nos dois lados → SEM-DADO, nunca IGUAL por omissão.
  const semCel = comTexto([]);
  checks.push(['célula sem tableRow sai SEM-DADO, não IGUAL', compare(semCel, semCel).rows.some((r) => r.campo === 'linha da tabela' && r.veredito === 'SEM-DADO')]);

  // ── GEOMETRIA (2026-08-27, 2ª leva) — largura, alinhamento e estado de linha ────
  // O caso: o protótipo da Arquivos declara 6 larguras fixas + `align:"right"` + `mono` na
  // coluna Tamanho e `rows[].state` (urgent/archived). Do trio, a sonda só via `mono` — e foi
  // o único que chegou na produção. Estes fixtures pinam que os outros dois agora mordem.
  const comGeo = (celulas, tabela) => ({ theme: 'dark', roles: { ...comTexto([]).roles, celulas, tabela } });
  const geoDesign = comGeo(
    [
      { col: 0, tag: null, align: 'left', larguraPct: 38.5, mono: false, corPropria: true, blocos: 2, pill: null },
      { col: 1, tag: null, align: 'right', larguraPct: 8.2, mono: true, corPropria: false, blocos: 1, pill: null },
    ],
    { tableLayout: 'fixed', colunasDeclaradas: 6, linhas: 8, linhasComEstado: 3 },
  );
  const geoProd = comGeo(
    [
      { col: 0, tag: null, align: 'left', larguraPct: 52.1, mono: false, corPropria: true, blocos: 2, pill: null },
      // Tamanho: `text-right` foi parar num <span> DENTRO da célula — o <td> segue `left`.
      { col: 1, tag: null, align: 'left', larguraPct: 6.0, mono: true, corPropria: false, blocos: 1, pill: null },
    ],
    { tableLayout: 'auto', colunasDeclaradas: 0, linhas: 8, linhasComEstado: 0 },
  );
  const rg = compare(geoProd, geoDesign);
  const temG = (campo, ver) => rg.rows.some((r) => r.campo.includes(campo) && r.veredito === ver);
  checks.push(['geometria: pega o table-layout auto contra fixed (D2)', temG('table-layout', 'DIVERGE (bug)')]);
  checks.push(['geometria: pega as larguras que ninguém declarou (D2)', temG('colunas com largura declarada', 'DIVERGE (bug)')]);
  checks.push(['geometria: pega o align que ficou no filho, não na célula (D8)', temG('col1.align', 'DIVERGE (bug)')]);
  checks.push(['geometria: estado de linha sai como SINAL, nunca bug', temG('estado de linha', 'DIVERGE (dado?)') && !rg.rows.some((r) => r.campo.includes('estado de linha') && r.veredito === 'DIVERGE (bug)')]);
  // A largura em si NÃO emite veredito: em `auto` ela é consequência do conteúdo, e acusá-la
  // seria acusar o dado. Ela viaja no payload como número pro humano ler. Se alguém "melhorar"
  // isto emitindo bug por largura, este check cai — de propósito.
  // (o campo "colunas com largura declarada" É de tabela e TEM veredito — o que não pode ter
  //  é a largura POR COLUNA, `colN.largura*`, que é onde o dado mandaria no resultado.)
  checks.push(['geometria: largura por coluna viaja como dado, sem veredito próprio', !rg.rows.some((r) => /^col\d+\.largura/i.test(r.campo))]);
  // CONTROLES NEGATIVOS — sem estímulo, silêncio. Senão a régua mede ruído.
  checks.push(['geometria CONTROLE: design×design = 0 divergência', compare(geoDesign, geoDesign).rows.filter((r) => r.veredito.startsWith('DIVERGE')).length === 0]);
  checks.push(['geometria CONTROLE: prod×prod = 0 divergência', compare(geoProd, geoProd).rows.filter((r) => r.veredito.startsWith('DIVERGE')).length === 0]);
  // Snapshot velho (sonda da 1ª leva, sem `tabela`) → SEM-DADO, nunca verde por omissão.
  checks.push(['geometria com sonda antiga sai SEM-DADO, não IGUAL', compare(prodCel, designCel).rows.some((r) => r.campo === 'geometria da tabela' && r.veredito === 'SEM-DADO')]);

  // ── FRONTEIRA das bandas declaradas (chip G8, 2026-08-14) ────────────────────
  // As bandas destas dimensões vêm de TOLERANCIAS (style-fingerprint.mjs). Sem um par
  // abaixo/acima, o número é decorativo: aqui cada eixo prova que absorve o que deve absorver
  // e morde no primeiro passo além. Fixture MÍNIMO (1 KPI alinhado, mesmo tema) pra isolar o eixo.
  const base = (over = {}) => ({ theme: 'dark', roles: {
    kpi: { count: 1, tag: 'DIV', overflowX: false, items: [{ label: 'k', textAlign: 'start', alignItems: 'normal', textColor: 'oklch(0.965 0 0)', smallAlign: 'start', valueFontPx: 22 }] },
    title: { fontPx: 22, weight: '600', color: 'oklch(0.965 0 0)' },
    primary: { bg: 'oklch(0.55 0.15 295)', color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' },
    filterRows: 1,
    ...over,
  } });
  const titulo = (px) => base({ title: { fontPx: px, weight: '600', color: 'oklch(0.965 0 0)' } });
  const accent = (bg) => base({ primary: { bg, color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' } });
  const acusa = (a, b, campo) => compare(a, b).rows.some((r) => r.campo.includes(campo) && r.veredito.startsWith('DIVERGE'));
  const T = TOLERANCIAS;
  checks.push(
    // controle NEGATIVO do fixture mínimo: sem estímulo, zero bug (senão a fronteira mediria ruído)
    ['fronteira: fixture mínimo × ele mesmo = 0 bug', compare(base(), base()).bugs === 0],
    // D4 título — banda 1px (o artefato máximo do Math.round da própria sonda)
    [`fronteira D4: título Δ${T.tituloPx.valor}px (na banda) → não acusa`, !acusa(titulo(22), titulo(22 + T.tituloPx.valor), 'título')],
    ['fronteira D4: título Δ2px → acusa', acusa(titulo(22), titulo(24), 'título')],
    // D6 matiz — banda 8°
    [`fronteira D6: matiz Δ${T.matiz.valor}° (na banda) → não acusa`, !acusa(accent('oklch(0.55 0.15 295)'), accent(`oklch(0.55 0.15 ${295 + T.matiz.valor})`), 'hue')],
    ['fronteira D6: matiz Δ9° → acusa', acusa(accent('oklch(0.55 0.15 295)'), accent('oklch(0.55 0.15 304)'), 'hue')],
    // D6 luminância — banda 0.1 (sondada em 0.09/0.11: a fronteira nominal cai no binário)
    ['fronteira D6: luminância Δ0.09 (na banda) → não acusa', !acusa(accent('oklch(0.55 0.15 295)'), accent('oklch(0.64 0.15 295)'), 'lightness')],
    ['fronteira D6: luminância Δ0.11 → acusa', acusa(accent('oklch(0.55 0.15 295)'), accent('oklch(0.66 0.15 295)'), 'lightness')],
  );

  // ── PROVENIÊNCIA (2026-08-24) — o guarda tem de MORDER e de LIBERAR ────────
  // Guarda que nunca reprova é carimbo; guarda que reprova sempre trava o certo.
  // Os dois lados abaixo são o bite-test.
  const L = (url) => ehEspelhoLocal(url);

  // ── ORDEM DOS LADOS (2026-08-31) — morde na troca, LIBERA no uso correto ──────
  // Sem o controle negativo o guarda seria carimbo às avessas: reprovaria o caso normal.
  const PROD_URL = 'https://oimpresso.com/financeiro';
  const DESIGN_URL = 'http://localhost:5500/cowork/financeiro.html';
  checks.push(
    ['ordem: (prod remoto, design local) → LIBERA (é o uso correto)',
      ladosTrocados(PROD_URL, DESIGN_URL).trocados === false],
    ['ordem: (local, remoto) → MORDE (argumentos invertidos)',
      ladosTrocados(DESIGN_URL, PROD_URL).trocados === true],
    ['ordem: file:// no 1º arg também morde',
      ladosTrocados('file:///D:/espelho/x.html', PROD_URL).trocados === true],
    ['ordem: dois remotos → indeterminado, NÃO morde (não medi ≠ está errado)',
      ladosTrocados(PROD_URL, 'https://staging.oimpresso.com/financeiro').indeterminado === true],
    ['ordem: dois locais → indeterminado, NÃO morde',
      ladosTrocados(DESIGN_URL, 'file:///D:/espelho/y.html').indeterminado === true],
    ['ordem: url ausente nos dois → indeterminado, nunca acusa',
      ladosTrocados(undefined, undefined).trocados === false],
  );

  let seqLedger = 0; // contador de tmp compartilhado com o bloco SHELL abaixo
  checks.push(
    // QUEM é espelho local (usado pela ORDEM DOS LADOS acima). O guarda de frescor que também
    // dependia disto saiu em 2026-10-23 (ADR 0438): a fonte do protótipo é o git.
    ['proveniência: file: é espelho local', L('file:///C:/x/oimpresso.com.html')],
    ['proveniência: localhost:5588 é espelho local', L('http://localhost:5588/oimpresso.com.html')],
    ['proveniência: 127.0.0.1 é espelho local', L('http://127.0.0.1:8080/x.html')],
    ['CONTROLE: prod https NÃO é espelho local (prod×prod segue livre)', !L('https://oimpresso.com/ponto')],
    ['CONTROLE: domínio que só CONTÉM "localhost" não conta', !L('https://localhost.evil.com/x')],
  );

  // ── SHELL / SIDEBAR (2026-08-28) — o escopo que nenhuma máquina media ────────
  // O caso real: o sidebar divergia do design em 19 propriedades e nenhum gate falou. Três
  // saíram por amostragem no olho; as outras 16 só apareceram quando alguém ENUMEROU. O
  // fixture reproduz a FORMA disso — divergência espalhada por muitos eixos ao mesmo tempo,
  // que é exatamente o que a amostragem perde. Os valores são FIXTURE (construídos pra pinar
  // a lógica do comparador), não medição de produção: aqui não se afirma o estado da prod.
  const papelBase = (over = {}) => ({
    seletor: '.x',
    n: over.n != null ? over.n : 1,
    css: {
      height: '36px', minHeight: '0px', padding: '0px 10px', margin: '0px', gap: '10px',
      display: 'flex', alignItems: 'center', fontFamily: 'Inter,sans-serif', fontSize: '13px',
      fontWeight: '500', lineHeight: '20px', letterSpacing: 'normal', textTransform: 'none',
      color: 'rgb(226, 232, 240)', backgroundColor: 'rgba(0, 0, 0, 0)', borderRadius: '8px',
      borderWidth: '0px', borderColor: 'rgb(30, 41, 59)', opacity: '1', width: '220px',
      boxShadow: 'none', textDecorationLine: 'none', ...(over.css || {}),
    },
    caixa: { w: 220, h: 36, ...(over.caixa || {}) },
    icone: over.icone === null ? null : { w: 16, h: 16, strokeWidth: '1.5px', ...(over.icone || {}) },
  });
  const comShell = (shell) => ({ theme: 'dark', roles: { ...comTexto([]).roles, shell } });
  const shellDesign = {
    papeis: {
      atalhoTopo: papelBase(),
      itemGrupo: papelBase(),
      grupoHeader: papelBase({ css: { fontSize: '11px', textTransform: 'uppercase' }, icone: null }),
      containerMenu: papelBase({ icone: null }),
    },
    atalhos: [{ i: 0, rotulo: 'Início', atual: 'page' }, { i: 1, rotulo: 'Jana', atual: null }],
  };
  const shellProd = {
    papeis: {
      atalhoTopo: papelBase({
        css: {
          height: '32px', padding: '0px 8px', gap: '8px', fontSize: '12px', fontWeight: '400',
          color: 'rgb(148, 163, 184)', borderRadius: '6px', letterSpacing: '0.2px',
          textTransform: 'uppercase', boxShadow: '0 1px 2px rgba(0,0,0,.4)', textDecorationLine: 'underline',
        },
        caixa: { w: 200, h: 32 },
        icone: { w: 14, h: 14, strokeWidth: '2px' },
      }),
      itemGrupo: papelBase(),
      grupoHeader: papelBase({ css: { fontSize: '11px', textTransform: 'uppercase' }, icone: null }),
      containerMenu: papelBase({ icone: null }),
    },
    atalhos: [{ i: 0, rotulo: 'Início', atual: 'page' }, { i: 1, rotulo: 'Jana', atual: null }, { i: 2, rotulo: 'Forja', atual: null }],
  };
  const rsh = compare(comShell(shellProd), comShell(shellDesign));
  const linhasShell = (r) => r.rows.filter((x) => x.dim === 'SHELL' && x.veredito === 'DIVERGE (a classificar)');
  const temS = (campo) => linhasShell(rsh).some((r) => r.campo === campo);
  checks.push(
    ['shell: ENUMERA — ≥12 divergências onde a amostragem enxergou 3', linhasShell(rsh).length >= 12],
    ['shell: pega a altura do item', temS('shell.atalhoTopo.height')],
    ['shell: pega a cor do texto', temS('shell.atalhoTopo.color')],
    ['shell: pega tipografia (size + weight + tracking + caixa-alta)',
      temS('shell.atalhoTopo.fontSize') && temS('shell.atalhoTopo.fontWeight')
      && temS('shell.atalhoTopo.letterSpacing') && temS('shell.atalhoTopo.textTransform')],
    ['shell: pega raio, sombra e sublinhado',
      temS('shell.atalhoTopo.borderRadius') && temS('shell.atalhoTopo.boxShadow') && temS('shell.atalhoTopo.textDecorationLine')],
    ['shell: pega espaçamento (padding + gap)', temS('shell.atalhoTopo.padding') && temS('shell.atalhoTopo.gap')],
    ['shell: pega a CAIXA medida (w/h), não só o CSS declarado', temS('shell.atalhoTopo.caixa.w') && temS('shell.atalhoTopo.caixa.h')],
    ['shell: pega o ÍCONE (tamanho + espessura do traço)', temS('shell.atalhoTopo.icone.w') && temS('shell.atalhoTopo.icone.strokeWidth')],
    ['shell: pega a SEQUÊNCIA dos atalhos de topo (ordem é contrato)',
      temS('shell.atalhoTopo.sequencia') && temS('shell.atalhoTopo.so-na-prod')],
    // Sem estímulo, silêncio — senão a régua mede ruído e o relatório vira parede.
    ['shell CONTROLE: papel idêntico (itemGrupo) não vira linha', !linhasShell(rsh).some((r) => r.campo.startsWith('shell.itemGrupo'))],
    ['shell CONTROLE: design×design = 0 divergência', linhasShell(compare(comShell(shellDesign), comShell(shellDesign))).length === 0],
    ['shell CONTROLE: prod×prod = 0 divergência', linhasShell(compare(comShell(shellProd), comShell(shellProd))).length === 0],
    // A máquina REPORTA; quem classifica é humano. Se alguém "promover" isto a bug, cai aqui.
    ['shell: NUNCA emite DIVERGE (bug) — classificar é humano, não medição',
      !rsh.rows.some((r) => r.dim === 'SHELL' && r.veredito === 'DIVERGE (bug)')],
    ['shell: não avermelha o --check histórico (bugs segue contando só a TELA)', rsh.bugs === 0],
    ['shell ausente nos dois lados sai SEM-DADO, não IGUAL',
      compare(comTexto([]), comTexto([])).rows.some((r) => r.dim === 'SHELL' && r.veredito === 'SEM-DADO')],
  );

  // Seletor que não casa elemento: ZERO MEDIDO não pode ser lido como ZERO DIVERGENTE — é o
  // mesmo defeito de "0 failed" numa suíte que não rodou.
  const shellVazio = { papeis: { atalhoTopo: { seletor: '.nao-existe', n: 0, css: null, caixa: null, icone: null } }, atalhos: [] };
  const rvazio = compare(comShell(shellVazio), comShell(shellDesign));
  checks.push(
    ['shell: seletor que não casa sai SEM-DADO (zero medido ≠ zero divergente)',
      rvazio.rows.some((r) => r.campo === 'shell.atalhoTopo.presenca' && r.veredito === 'SEM-DADO')],
    ['shell: papel sem elemento NÃO gera linha de estilo (não compara o que não mediu)',
      !rvazio.rows.some((r) => /^shell\.atalhoTopo\.(height|color|fontSize)$/.test(r.campo))],
    ['shell: papel declarado só de um lado sai SEM-DADO',
      compare(comShell({ papeis: {}, atalhos: [] }), comShell(shellDesign)).rows.some((r) => r.campo === 'shell.atalhoTopo' && r.veredito === 'SEM-DADO')],
  );

  // `aria-current` depende de QUAL tela está aberta em cada lado — é dado, não design.
  const shellOutraPagina = { ...shellDesign, atalhos: [{ i: 0, rotulo: 'Início', atual: null }, { i: 1, rotulo: 'Jana', atual: 'page' }] };
  checks.push(
    ['shell: aria-current sai como SINAL (dado?), nunca "a classificar"',
      compare(comShell(shellOutraPagina), comShell(shellDesign)).rows.some((r) => r.campo === 'shell.atalhoTopo.aria-current' && r.veredito === 'DIVERGE (dado?)')],
    ['shell: mesmo conjunto em ordem diferente é acusado como ordem, não como falta',
      compare(
        comShell({ ...shellDesign, atalhos: [{ i: 0, rotulo: 'Jana', atual: null }, { i: 1, rotulo: 'Início', atual: 'page' }] }),
        comShell(shellDesign),
      ).rows.some((r) => r.campo === 'shell.atalhoTopo.ordem')],
  );

  // BANDA — o dono é `TOLERANCIAS` (style-fingerprint). Aqui só se troca o RÓTULO; se alguém
  // criar banda própria neste arquivo, estes pares caem.
  const dS = divergenciaShell;
  checks.push(
    ['shell banda: 36px × 36.4px (dentro de caixa ±1.5) → não acusa', dS('height', '36px', '36.4px') === null],
    ['shell banda: 36px × 40px → acusa', dS('height', '36px', '40px') !== null],
    ['shell banda: cor igual em NOTAÇÃO diferente não acusa (ΔEOK, não string)',
      dS('color', 'rgb(255,255,255)', 'rgb(255, 255, 255)') === null],
    ['shell banda: cor de fato diferente acusa', dS('color', 'rgb(226, 232, 240)', 'rgb(148, 163, 184)') !== null],
    ['shell: o rótulo impresso é o do SHELL e a banda é a do dono',
      /^minHeight:/.test(String(dS('minHeight', '40px', '48px'))) && /banda caixa/.test(String(dS('minHeight', '40px', '48px')))],
    ['shell: borderWidth de 4 lados é comparado como LISTA (não lê só o 1º número)',
      dS('borderWidth', '0px 0px 0px 0px', '0px 0px 1px 0px') !== null],
    ['shell: valor não-mensurável não é absorvido em silêncio (cai em texto)',
      dS('gap', 'normal', '8px') !== null && dS('gap', 'normal', 'normal') === null],
    // FRONTEIRA do traço de ícone: 1,5px → 2px é o MENOR passo real do lucide. Se alguém
    // remapear este campo pro eixo `borda` (±0,5px), o passo inteiro é engolido e este par cai.
    ['shell: traço de ícone 1.5px → 2px ACUSA (banda de borda engoliria o passo real)',
      dS('icone.strokeWidth', '1.5px', '2px') !== null],
    ['shell CONTROLE: traço de ícone idêntico não acusa', dS('icone.strokeWidth', '1.5px', '1.5px') === null],
  );

  // ── ALLOWLIST DECLARADA ─────────────────────────────────────────────────────
  // Sem ela a régua fica vermelha permanente (a prod TEM `Forja` e isso foi decidido) e
  // vermelho permanente é ruído que se aprende a ignorar.
  const declForja = [{ campo: 'shell.atalhoTopo.so-na-prod', motivo: 'DECIDIDA: Forja é atalho da prod; o design ainda não tem' }];
  const rdecl = compare(comShell(shellProd), comShell(shellDesign), { declarado: declForja });
  checks.push(
    ['allowlist: declarada sai do contador mas CONTINUA visível na listagem',
      rdecl.shell === rsh.shell - 1 && rdecl.rows.some((r) => r.campo === 'shell.atalhoTopo.so-na-prod' && r.veredito === 'DIVERGE (declarada)')],
    ['allowlist: o MOTIVO chega ao relatório (declarar sem razão é o vetor)',
      rdecl.rows.some((r) => r.veredito === 'DIVERGE (declarada)' && /Forja/.test(String(r.detalhe)))],
    ['allowlist: conta quantas linhas cada entrada silenciou (ampla demais fica VISÍVEL)',
      rdecl.porDeclaracao.length === 1 && rdecl.porDeclaracao[0].silenciou === 1],
    ['allowlist: entrada que não casa nada é reportada como SEM EFEITO (allowlist podre)',
      compare(comShell(shellProd), comShell(shellDesign), { declarado: [{ campo: 'shell.inexistente', motivo: 'x' }] }).declaracoesSemEfeito.length === 1],
    ['allowlist: wildcard cobre o papel inteiro',
      compare(comShell(shellProd), comShell(shellDesign), { declarado: [{ campo: 'shell.atalhoTopo.*', motivo: 'tudo decidido' }] }).shell === 0],
    // FAIL-CLOSED: a declaração NÃO alcança a TELA. Silenciar `DIVERGE (bug)` é outra decisão.
    ['allowlist NÃO silencia bug de TELA (escopo travado no shell)',
      compare(prodCel, designCel, { declarado: [{ campo: 'col1.mono', motivo: 'tentativa de silenciar bug de tela' }] }).bugs
      === compare(prodCel, designCel).bugs],
    ['allowlist: item SEM motivo é REJEITADO', (() => { try { validarDeclaracao([{ campo: 'x' }]); return false; } catch { return true; } })()],
    ['allowlist: motivo só de espaço é REJEITADO', (() => { try { validarDeclaracao([{ campo: 'x', motivo: '   ' }]); return false; } catch { return true; } })()],
    ['allowlist: forma válida é aceita (objeto ou array cru)',
      validarDeclaracao({ itens: [{ campo: 'x', motivo: 'y' }] }).length === 1 && validarDeclaracao([{ campo: 'x', motivo: 'y' }]).length === 1],
  );

  // ── BITE-TEST DO CLI ────────────────────────────────────────────────────────
  // §5 2026-07-30: assert sobre helper exportado NÃO prova contrato de pipeline — o CLI tem de
  // ser exercitado DE FORA. É a prova que importa pra quem for ligar isto em algum lugar:
  // fixture BOA → exit 0, fixture RUIM → exit ≠ 0. URLs https de propósito: o guarda de
  // proveniência só morde espelho local, e aqui o alvo do teste é outro.
  const EU = fileURLToPath(import.meta.url);
  const comUrl = (s) => ({ ...s, url: 'https://oimpresso.com/x' });
  const tmpJson = (obj) => { const p = join(tmpdir(), `dd-shell-${process.pid}-${++seqLedger}.json`); writeFileSync(p, JSON.stringify(obj)); return p; };
  const fBoa = tmpJson(comUrl(comShell(shellDesign)));
  const fRuim = tmpJson(comUrl(comShell(shellProd)));
  const fDecl = tmpJson({ itens: [{ campo: 'shell.atalhoTopo.*', motivo: 'DECIDIDA: o atalho Forja e o visual dele são escolha da prod' }] });
  const fSemMotivo = tmpJson({ itens: [{ campo: 'shell.atalhoTopo.*' }] });
  const cli = (args) => spawnSync(process.execPath, [EU, ...args], { encoding: 'utf8' });
  const rBoa = cli(['--compare', fBoa, fBoa, '--check-shell']);
  const rRuim = cli(['--compare', fRuim, fBoa, '--check-shell']);
  const rDeclarada = cli(['--compare', fRuim, fBoa, '--check-shell', '--declarado', fDecl]);
  const rSemMotivo = cli(['--compare', fRuim, fBoa, '--check-shell', '--declarado', fSemMotivo]);
  const rSemFlag = cli(['--compare', fRuim, fBoa]);
  checks.push(
    ['BITE CLI: fixture BOA (shell idêntico) + --check-shell → exit 0', rBoa.status === 0],
    ['BITE CLI: fixture RUIM (shell divergente) + --check-shell → exit ≠ 0', rRuim.status !== 0],
    ['BITE CLI: RUIM com tudo DECLARADO → volta a exit 0', rDeclarada.status === 0],
    ['BITE CLI: declaração SEM motivo é RECUSADA (exit 2) em vez de silenciar', rSemMotivo.status === 2 && /motivo/i.test(String(rSemMotivo.stderr))],
    ['BITE CLI: sem --check-shell, shell divergente NÃO derruba', rSemFlag.status === 0],
    ['BITE CLI: o relatório NOMEIA as 3 categorias pro humano classificar',
      /DECIDIDA/.test(String(rRuim.stdout)) && /DERIVA/.test(String(rRuim.stdout)) && /DESIGN-ANDOU/.test(String(rRuim.stdout))],
    ['BITE CLI: --declarado não é lido como snapshot posicional', !/ENOENT|Unexpected/.test(String(rDeclarada.stderr))],
    ['BITE CLI: a listagem mostra o que foi declarado e por quê', /silenciou/.test(String(rDeclarada.stdout))],
  );
  for (const p of [fBoa, fRuim, fDecl, fSemMotivo]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // -- D4 PESO DO TÍTULO — bite-test pelo CLI, com mutante ----------------------------------
  // Fixture mínimo (base) só com o peso variando. O mutante é uma cópia do script com a
  // comparação de peso trocada por `false`: se o assert do 400×700 não cair nela, ele não
  // estava medindo a comparação.
  const comPeso = (w) => comUrl(base({ title: { fontPx: 22, weight: w, color: 'oklch(0.965 0 0)' } }));
  const fP400 = tmpJson(comPeso('400')), fP700 = tmpJson(comPeso('700')), fPBold = tmpJson(comPeso('bold'));
  const fPSem = tmpJson(comUrl(base({ title: { fontPx: 22, color: 'oklch(0.965 0 0)' } })));
  const sbPeso = mkdtempSync(join(tmpdir(), 'dd-peso-'));
  const fonte = readFileSync(EU, 'utf8');
  const ALVO = 'else if (pa !== pb) ' + 'rows.push'; // concatenado: o literal inteiro só pode existir no comparador
  const mutavel = fonte.split(ALVO).length === 2;
  writeFileSync(join(sbPeso, 'design-diff.mjs'), fonte.replace(ALVO, 'else if (false) rows.push'));
  copyFileSync(join(dirname(EU), 'style-fingerprint.mjs'), join(sbPeso, 'style-fingerprint.mjs'));
  const pesoAcusa = (r) => r.status === 1 && /título font-weight/.test(String(r.stdout));
  const r400x700 = cli(['--compare', fP400, fP700, '--check']);
  const rMutante = spawnSync(process.execPath, [join(sbPeso, 'design-diff.mjs'), '--compare', fP400, fP700, '--check'], { encoding: 'utf8' });
  checks.push(
    ['BITE CLI D4 peso: título 400 × 700 → acusa (exit 1, campo nomeado)', pesoAcusa(r400x700)],
    ['CONTROLE CLI D4 peso: 700 × 700 → exit 0', cli(['--compare', fP700, fP700, '--check']).status === 0],
    ['CONTROLE CLI D4 peso: "bold" × 700 → exit 0 (normaliza antes de comparar)', cli(['--compare', fPBold, fP700, '--check']).status === 0],
    ['CLI D4 peso: ausente num lado → SEM-DADO, nunca IGUAL', (() => { const o = String(cli(['--compare', fPSem, fP700]).stdout); return /título font-weight.*SEM-DADO/.test(o) && !/\[D4\] tipografia: .*IGUAL/.test(o); })()],
    ['MUTANTE D4 peso: o alvo da mutação existe UMA vez no fonte', mutavel],
    ['MUTANTE D4 peso: sem a comparação, o 400 × 700 deixa de acusar (o assert cai)', mutavel && !pesoAcusa(rMutante) && rMutante.status === 0],
  );
  for (const p of [fP400, fP700, fPBold, fPSem]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }
  try { rmSync(sbPeso, { recursive: true, force: true }); } catch { /* best-effort */ }

  // -- O GUARDA DE FRESCOR SAIU (ADR 0438, 2026-10-23) -- prova invertida pelo CLI --------
  // Até 2026-10-23, design vindo do espelho local + rodada de frescor contra o Cowork
  // incompleta (ou sem ledger) saía 2 = NÃO MEDI. Com a fonte no git, o espelho É a fonte, e
  // aquilo só bloqueava comparação legítima. A prova é discriminante: sandbox SEM ledger —
  // com o guarda de volta, o caso local sai 2; sem ele, 0. O remoto é o controle (sempre 0).
  // Sandbox porque o script resolve o ledger pela raiz do próprio arquivo.
  const sandbox = mkdtempSync(join(tmpdir(), 'dd-sem-frescor-'));
  const sbDesign = join(sandbox, 'scripts', 'design');
  mkdirSync(sbDesign, { recursive: true });
  copyFileSync(EU, join(sbDesign, 'design-diff.mjs'));
  copyFileSync(join(dirname(EU), 'style-fingerprint.mjs'), join(sbDesign, 'style-fingerprint.mjs'));
  const snapLocal = join(sandbox, 'local.json');
  const snapRemoto = join(sandbox, 'remoto.json');
  const vazio = { kpi: { count: 0, items: [] }, title: null, primary: null, filterRows: null, contratos: null, celulas: null, tabela: null, shell: null };
  writeFileSync(snapLocal, JSON.stringify({ url: 'http://localhost:5631/prototipo-ui/cowork/Wagner/oimpresso.com.html', theme: 'dark', assinatura: 'x', roles: vazio }));
  writeFileSync(snapRemoto, JSON.stringify({ url: 'https://oimpresso.com/x', theme: 'dark', assinatura: 'x', roles: vazio }));
  const cliSb = (a, b) => spawnSync(process.execPath, [join(sbDesign, 'design-diff.mjs'), '--compare', a, b, '--check'], { encoding: 'utf8' });
  const rLocal = cliSb(snapLocal, snapLocal);
  const rRemoto = cliSb(snapRemoto, snapRemoto);
  checks.push(
    ['BITE CLI sem frescor: design LOCAL sem ledger + 0 divergências -> exit 0 (o guarda saiu)', rLocal.status === 0],
    ['BITE CLI sem frescor: e não fala mais em NÃO MEDI por frescor', !/frescor desconhecido/.test(String(rLocal.stderr))],
    ['CONTROLE CLI: design REMOTO sem ledger -> exit 0', rRemoto.status === 0],
  );
  try { rmSync(sandbox, { recursive: true, force: true }); } catch { /* best-effort */ }

  // -- CANARIO DA SONDA -------------------------------------------------------
  // O canario existe pra separar "tudo verde" de "eu nao estou medindo nada".
  // Um canario que ele proprio nao morde seria a versao recursiva do problema,
  // entao aqui tem CONTROLE POSITIVO primeiro e, so depois, os dois modos.
  const snapCom = (roles) => ({ url: 'http://localhost:1/x', theme: 'dark', assinatura: 'x', roles });
  const rolesBase = { kpi: { count: 0, items: [] }, title: null, primary: null, filterRows: null, contratos: null, celulas: null, tabela: null, shell: null };
  const canBom = canarioDaSonda(snapCom({ ...rolesBase, title: { fontPx: 22, weight: '700', color: 'rgb(1,1,1)' } }));
  const canVazio = canarioDaSonda(snapCom({ ...rolesBase }));
  const canKpi = canarioDaSonda(snapCom({ ...rolesBase, kpi: { count: 1, items: [{ label: 'x', textAlign: 'left', alignItems: 'start', textColor: 'rgb(1,1,1)', smallAlign: null, valueFontPx: 18 }] } }));
  // CONTROLE do proprio canario: o campo que o comparador NAO le nao pode ser eleito
  // alvo -- senao o canario acusaria cegueira onde nao ha (medido 2026-09-17).
  const canSoValueFont = canarioDaSonda(snapCom({ ...rolesBase, kpi: { count: 1, items: [{ label: 'x', textAlign: '', alignItems: 'start', textColor: 'rgb(1,1,1)', smallAlign: null, valueFontPx: 18 }] } }));
  // comparador CEGO simulado por injecao -- e o unico jeito de exercitar F3 sem
  // quebrar o comparador de verdade.
  const canCego = canarioDaSonda(snapCom({ ...rolesBase, title: { fontPx: 22, weight: '700', color: 'rgb(1,1,1)' } }), () => ({ bugs: 0 }));
  const fCanBom = tmpJson(snapCom({ ...rolesBase, title: { fontPx: 22, weight: '700', color: 'rgb(1,1,1)' } }));
  const fCanVazio = tmpJson(snapCom({ ...rolesBase }));
  const rCanBom = cli(['--canario', fCanBom]);
  const rCanVazio = cli(['--canario', fCanVazio]);
  checks.push(
    // (a) CONTROLE POSITIVO -- regua sa passa, e diz QUAL campo usou
    ['canario: CONTROLE POSITIVO -- snapshot medido -> ok, com bug acusado', canBom.ok === true && canBom.bugs > 0],
    ['canario: nomeia o campo que mutou (veredito mudo nao serve a ninguem)', canBom.campo === 'title.fontPx'],
    // (b) o delta sai da BANDA declarada, nunca de numero escolhido a mao --
    //     senao afrouxar a tolerancia um dia vira falso-negativo silencioso
    ['canario: delta DERIVADO de TOLERANCIAS.tituloPx (nao hardcode)', canBom.campo === 'title.fontPx' && canBom.para - canBom.de === TOLERANCIAS.tituloPx.valor + 10],
    // (c) F2 -- a sonda rodou e nao mediu nada
    ['canario: F2 sonda sem campo medido -> codigo 2 (nao-medi), nunca 0', canVazio.ok === false && canVazio.codigo === 2],
    ['canario: F2 diz o que conferir (os roles), nao so que falhou', /__DD_ROLES/.test(canVazio.motivo)],
    // (d) F3 -- comparador cego, simulado por injecao
    ['canario: F3 comparador que nao acusa -> codigo 1, com o alvo no motivo', canCego.ok === false && canCego.codigo === 1 && /NAO acusou/.test(canCego.motivo)],
    // (e) fallback -- tela sem titulo semantico ainda tem canario
    ['canario: cai no ALINHAMENTO do KPI quando nao ha titulo (campo que a D8 le)', canKpi.ok === true && canKpi.campo === 'kpi.items[0].textAlign'],
    ['canario: CONTROLE -- campo que o comparador nao le NAO vira alvo (seria FP)', canSoValueFont.codigo === 2],
    // (f) BITE CLI de fora -- assert em funcao exportada nao prova o pipeline
    ['BITE CLI canario: snapshot medido -> exit 0', rCanBom.status === 0],
    ['BITE CLI canario: snapshot vazio -> exit 2 e a mensagem chega', rCanVazio.status === 2 && /F2/.test(String(rCanVazio.stdout))],
  );

  // (g) GRAFICO -- papel novo (2026-09-21). Papel sem bite-test e papel decorativo:
  //     cada assert abaixo corresponde a UM defeito real medido no Painel da Jana.
  const svgBase = (o = {}) => ({
    kind: 'svg', alturaPx: 60, viewBox: '0 0 280 60', preserveAspectRatio: 'none',
    escalaX: 0.74, anisotropia: 0.74, nTracos: 2, nGradientes: 1, nBarras: 0,
    tracos: [
      { tag: 'path', curvas: 46, pontos: 49, temArea: true, gradiente: true, stroke: 'none', strokeWidth: 1, naoEscala: false },
      { tag: 'path', curvas: 46, pontos: 47, temArea: false, gradiente: false, stroke: 'oklch(0.76 0.18 150)', strokeWidth: 2, naoEscala: true },
    ], ...o,
  });
  // A prod que o Painel tinha: polilinha reta, roxa, sem area, sem gradiente, e deformando.
  const svgProdRuim = svgBase({
    nTracos: 1, nGradientes: 0, alturaPx: 40, viewBox: '0 0 120 40', escalaX: 8.971, anisotropia: 8.971,
    tracos: [{ tag: 'polyline', curvas: 0, pontos: 30, temArea: false, gradiente: false, stroke: 'oklch(0.7 0.15 295)', strokeWidth: 1.5, naoEscala: false }],
  });
  const comChart = (c, theme = 'dark') => ({ theme, roles: { chart: c } });
  // `barra.*` e `gráfico.*` — o filtro pega as duas famílias de campo que a dimensão emite.
  const campos = (a, b) => compare(comChart(a), comChart(b)).rows.filter((r) => /gráfico|barra\./.test(r.campo)).map((r) => r.campo + ':' + r.veredito);

  const gRuim = campos(svgProdRuim, svgBase());
  const gIgual = campos(svgBase(), svgBase());
  // Os DOIS deformando = decisao de desenho, nao bug da prod. Este e o controle que impede
  // o sinal mais caro de virar falso-positivo universal.
  const ambosDeformam = campos(
    svgBase({ anisotropia: 8.9, tracos: [{ tag: 'path', curvas: 40, pontos: 40, temArea: false, gradiente: false, stroke: 'x', strokeWidth: 2, naoEscala: false }] }),
    svgBase({ anisotropia: 8.9, tracos: [{ tag: 'path', curvas: 40, pontos: 40, temArea: false, gradiente: false, stroke: 'x', strokeWidth: 2, naoEscala: false }] }),
  );
  const soUmLado = compare(comChart(svgBase()), comChart(null)).rows.filter((r) => /gráfico/.test(r.campo));
  const barrasDif = campos(
    { kind: 'barras', alturaPx: 6, gap: 0, nBarras: 1, radius: '999px', preenche: 'oklch(0.7 0.15 295)' },
    { kind: 'barras', alturaPx: 7, gap: 0, nBarras: 1, radius: '999px', preenche: 'gradiente' },
  );

  checks.push(
    ['grafico: curva x reta e acusada', gRuim.includes('gráfico.forma do traço:DIVERGE (bug)')],
    ['grafico: area ausente e acusada', gRuim.includes('gráfico.área:DIVERGE (bug)')],
    ['grafico: gradiente ausente e acusado', gRuim.includes('gráfico.gradientes:DIVERGE (bug)')],
    ['grafico: cor do traco e acusada (mesmo tema)', gRuim.includes('gráfico.cor do traço:DIVERGE (bug)')],
    ['grafico: traco que DEFORMA e acusado', gRuim.includes('gráfico.traço deforma:DIVERGE (bug)')],
    ['grafico: CONTROLE -- lados iguais nao acusam nada', gIgual.length === 1 && gIgual[0] === 'gráfico:IGUAL'],
    ['grafico: CONTROLE -- se os DOIS deformam, nao e bug da prod', !ambosDeformam.some((c) => /deforma/.test(c))],
    ['grafico: CONTROLE -- papel so de um lado vira SEM-DADO, nao bug', soUmLado.length === 1 && soUmLado[0].veredito === 'SEM-DADO'],
    ['grafico: barras -- altura e preenchimento sao comparados', barrasDif.includes('barra.altura:DIVERGE (bug)') && barrasDif.includes('barra.preenchimento:DIVERGE (bug)')],
  );

  // (h) SAUDE DO RENDER -- o lado medido pode estar quebrado, e um render sem CSS devolve
  //     NUMERO PLAUSIVEL, nao erro. A regua tem que RECUSAR veredito, nao opinar.
  const comSaude = (s) => ({ theme: 'dark', saude: s, roles: { chart: svgBase() } });
  const renderSao = { folhasVazias: [], tokensMortos: [], nFolhas: 12 };
  const renderQuebrado = { folhasVazias: ['colors_and_type.css'], tokensMortos: ['--text-dim', '--sunken'], nFolhas: 12 };
  const rSaudavel = compare(comSaude(renderSao), comSaude(renderSao)).rows.filter((r) => r.dim === 'SAÚDE');
  const rQuebrado = compare(comSaude(renderQuebrado), comSaude(renderSao)).rows.filter((r) => r.dim === 'SAÚDE');
  // Sem o campo `saude` no snapshot (formato antigo) nao pode explodir nem inventar alarme.
  const rAntigo = compare({ theme: 'dark', roles: { chart: svgBase() } }, { theme: 'dark', roles: { chart: svgBase() } }).rows.filter((r) => r.dim === 'SAÚDE');

  checks.push(
    ['saude: folha CSS vazia vira NAO MEDI', rQuebrado.some((r) => r.campo === 'render.prod' && r.veredito === 'NÃO MEDI')],
    ['saude: token de cor morto vira NAO MEDI', rQuebrado.some((r) => r.campo === 'tokens.prod' && r.veredito === 'NÃO MEDI')],
    ['saude: o lado SAO nao e acusado junto', !rQuebrado.some((r) => /\.design$/.test(r.campo))],
    ['saude: CONTROLE -- render saudavel nao gera linha nenhuma', rSaudavel.length === 0],
    ['saude: CONTROLE -- snapshot sem o campo saude nao explode nem alarma', rAntigo.length === 0],
  );
  for (const f of [fCanBom, fCanVazio]) { try { rmSync(f, { force: true }); } catch { /* best-effort */ } }

  // (i) GAVETA (drawer) — fixtures no formato MEDIDO no painel da ordem da Fabricação
  //     (2026-10-19): o lado design são, e o "antes" da produção com o portal no <body>.
  const tokOk = { '--border': 'oklch(.34 .008 240)', '--bg-2': 'oklch(.23 .006 240)', '--surface': 'oklch(.3 .008 240)', '--text': 'oklch(.94 .005 90)', '--font-sans': 'IBM Plex Sans,ui-sans-serif' };
  const tokensDe = (naGaveta) => ({ referencia: 'h1', naGaveta, naPagina: tokOk,
    vazios: Object.keys(tokOk).filter((t) => !naGaveta[t]), difereDaPagina: Object.keys(tokOk).filter((t) => naGaveta[t] !== tokOk[t]) });
  const papelDw = ({ extra = {}, ...over } = {}) => ({ ...papelBase({ icone: null, ...over }), ocultos: 0, blocos: 1, texto: 'Fechar', textoProprio: true, ...extra });
  const SOMBRA_TW = 'rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0.3) -16px 0px 40px -12px';
  const gavetaDesign = () => ({ raiz: 'aside[role=dialog]', presente: true, tokens: tokensDe(tokOk), papeis: {
    raiz: papelDw({ css: { borderWidth: '0px 0px 0px 1px', boxShadow: 'rgba(0, 0, 0, 0.3) -16px 0px 40px -12px', fontFamily: 'IBM Plex Sans,ui-sans-serif' }, extra: { blocos: 12, textoProprio: false, texto: 'MFG' } }),
    rodape: papelDw({ css: { height: '55px', padding: '12px 18px' }, caixa: { h: 55 }, extra: { blocos: 2, textoProprio: false, texto: 'Fechar Editar' } }),
    botao: papelDw({ css: { height: '30px', fontFamily: 'IBM Plex Sans,ui-sans-serif,system-ui,sans-serif', fontSize: '12.5px', borderRadius: '8px' }, caixa: { h: 30 } }),
    divisoria: papelDw({ css: { height: '1px', borderWidth: '1px 0px 0px' }, caixa: { h: 1 }, extra: { blocos: 0, texto: '', textoProprio: false } }),
    secao: papelDw({ css: { height: '202px' }, caixa: { h: 202 }, extra: { blocos: 16, textoProprio: false, texto: 'Ingredientes (3)' } }),
    linhaItem: papelDw({ n: 3, css: { borderWidth: '0px 0px 1px' }, extra: { blocos: 5, textoProprio: false, texto: 'item' } }),
  } });
  const gavetaAntes = () => {
    const g = gavetaDesign();
    g.raiz = '[data-contract=drawer]';
    g.tokens = tokensDe({ '--border': '', '--bg-2': '', '--surface': '', '--text': '', '--font-sans': 'ui-sans-serif,system-ui' });
    g.papeis.raiz.css.fontFamily = 'ui-sans-serif,system-ui';
    Object.assign(g.papeis.rodape.css, { height: '69px', padding: '16px' }); g.papeis.rodape.caixa.h = 69;
    Object.assign(g.papeis.botao.css, { height: '36px', fontFamily: 'ui-sans-serif,system-ui', fontSize: '14px', borderRadius: '6px' }); g.papeis.botao.caixa.h = 36;
    g.papeis.divisoria = { seletor: 'dl hr', n: 0, ocultos: 1, css: null, caixa: null, icone: null };
    Object.assign(g.papeis.secao.css, { height: '100px' }); g.papeis.secao.caixa.h = 100; g.papeis.secao.blocos = 6; g.papeis.secao.texto = 'Ingredientes (1)';
    Object.assign(g.papeis.linhaItem, { n: 1 }); g.papeis.linhaItem.css.borderWidth = '0px';
    return g;
  };
  const comGaveta = (drawer) => ({ theme: 'dark', url: 'https://oimpresso.com/x', roles: { ...comTexto([]).roles, drawer } });
  const linhasDw = (r) => r.rows.filter((x) => x.dim === 'DRAWER');
  const aClassificar = (r, campo) => linhasDw(r).some((x) => x.campo === campo && x.veredito === 'DIVERGE (a classificar)');
  const comoDado = (r, campo) => linhasDw(r).some((x) => x.campo === campo && x.veredito === 'DIVERGE (dado?)');
  const rAntes = compare(comGaveta(gavetaAntes()), comGaveta(gavetaDesign()));
  const rDepois = compare(comGaveta(gavetaDesign()), comGaveta(gavetaDesign()));
  const semGaveta = compare(comTexto([]), comTexto([]));
  checks.push(
    ['gaveta RUIM: token que a página resolve e a gaveta não vira linha (o portal fora do .cockpit)', aClassificar(rAntes, 'drawer.tokens.prod')],
    ['gaveta RUIM: o lado são NÃO é acusado de token', !linhasDw(rAntes).some((x) => x.campo === 'drawer.tokens.design')],
    ['gaveta RUIM: enumera rodapé (69×55) e botão (fonte, tamanho, raio, altura)',
      aClassificar(rAntes, 'drawer.rodape.height') && aClassificar(rAntes, 'drawer.botao.fontFamily')
      && aClassificar(rAntes, 'drawer.botao.fontSize') && aClassificar(rAntes, 'drawer.botao.borderRadius') && aClassificar(rAntes, 'drawer.botao.caixa.h')],
    ['gaveta RUIM: divisória que existe e não desenha é DIVERGÊNCIA, não SEM-DADO', aClassificar(rAntes, 'drawer.divisoria.presenca')],
    ['gaveta: altura de seção com 1 × 3 itens é DADO, não divergência', comoDado(rAntes, 'drawer.secao.height') && !aClassificar(rAntes, 'drawer.secao.height')],
    ['gaveta: borda de item único contra lista é DADO (o único é o último)', comoDado(rAntes, 'drawer.linhaItem.borderWidth')],
    ['gaveta: NUNCA emite DIVERGE (bug) — classificar é humano', !linhasDw(rAntes).some((x) => x.veredito === 'DIVERGE (bug)') && rAntes.bugs === 0],
    ['gaveta: herança em CONTÊINER não multiplica a fonte (a raiz não repete o botão)', !linhasDw(rAntes).some((x) => x.campo === 'drawer.raiz.fontFamily')],
    ['gaveta: o relatório traz o denominador (N de M iguais)', linhasDw(rAntes).some((x) => x.campo === 'drawer.iguais' && /^\d+ de \d+$/.test(String(x.prod)))],
    ['gaveta BOA: gaveta idêntica = 0 a classificar, M de M iguais',
      rDepois.drawer === 0 && linhasDw(rDepois).some((x) => x.campo === 'drawer.iguais' && /^(\d+) de \1$/.test(String(x.prod)))],
    ['gaveta CONTROLE NEGATIVO: tela sem gaveta não ganha linha DRAWER nenhuma', linhasDw(semGaveta).length === 0 && semGaveta.drawer === 0],
    ['gaveta: declarada só de um lado sai SEM-DADO', linhasDw(compare(comGaveta(gavetaDesign()), comTexto([]))).some((x) => x.campo === 'drawer' && x.veredito === 'SEM-DADO')],
    ['gaveta: fechada (presente:false) sai SEM-DADO, nunca IGUAL',
      (() => { const r = linhasDw(compare(comGaveta({ raiz: '[role=dialog]', presente: false, papeis: {}, tokens: null }), comGaveta(gavetaDesign()))); return r.length === 1 && r[0].veredito === 'SEM-DADO'; })()],
    ['gaveta RUÍDO: camadas de sombra transparentes do Tailwind não divergem da sombra única',
      (() => { const g = gavetaDesign(); g.papeis.raiz.css.boxShadow = SOMBRA_TW; return !linhasDw(compare(comGaveta(g), comGaveta(gavetaDesign()))).some((x) => /boxShadow/.test(x.campo)); })()],
    ['gaveta RUÍDO: cor de borda sem borda em cima não é comparada',
      (() => { const g = gavetaDesign(); g.papeis.rodape.css.borderColor = 'rgb(255, 0, 0)'; return !linhasDw(compare(comGaveta(g), comGaveta(gavetaDesign()))).some((x) => /borderColor/.test(x.campo)); })()],
    ['gaveta: declaração silencia DRAWER (escopo estendido) e conta o que silenciou',
      (() => { const r = compare(comGaveta(gavetaAntes()), comGaveta(gavetaDesign()), { declarado: [{ campo: 'drawer.*', motivo: 'teste' }] }); return r.drawer === 0 && r.declaradas > 0; })()],
    ['gaveta: a sonda carrega o papel drawer e segue parseável',
      PROBE_SOURCE.includes('R.drawer') && PROBE_SOURCE.includes('difereDaPagina') && (() => { try { new Function('return ' + PROBE_SOURCE); return true; } catch { return false; } })()],
  );
  // BITE-TEST pelo CLI de fora (§5 2026-07-30): --check-drawer morde, libera e diz "não medi".
  const fDwBoa = tmpJson(comGaveta(gavetaDesign()));
  const fDwRuim = tmpJson(comGaveta(gavetaAntes()));
  const fDwSem = tmpJson({ ...comTexto([]), url: 'https://oimpresso.com/x' });
  const fDwFechada = tmpJson(comGaveta({ raiz: '[role=dialog]', presente: false, papeis: {}, tokens: null }));
  const fDwDecl = tmpJson({ itens: [{ campo: 'drawer.*', motivo: 'DECIDIDA: teste de allowlist' }] });
  const cDwBoa = cli(['--compare', fDwBoa, fDwBoa, '--check-drawer']);
  const cDwRuim = cli(['--compare', fDwRuim, fDwBoa, '--check-drawer']);
  checks.push(
    ['BITE CLI gaveta: BOA + --check-drawer → exit 0', cDwBoa.status === 0],
    ['BITE CLI gaveta: RUIM + --check-drawer → exit 1', cDwRuim.status === 1],
    ['BITE CLI gaveta: o relatório nomeia o token vazio no portal', /drawer\.tokens\.prod/.test(String(cDwRuim.stdout)) && /GAVETA a classificar/.test(String(cDwRuim.stdout))],
    ['BITE CLI gaveta: sem gaveta nos snapshots + --check-drawer → exit 2 (não medi)', cli(['--compare', fDwSem, fDwSem, '--check-drawer']).status === 2],
    ['BITE CLI gaveta: gaveta fechada + --check-drawer → exit 2 (não medi)', cli(['--compare', fDwFechada, fDwBoa, '--check-drawer']).status === 2],
    ['BITE CLI gaveta: RUIM com tudo declarado → exit 0', cli(['--compare', fDwRuim, fDwBoa, '--check-drawer', '--declarado', fDwDecl]).status === 0],
    ['BITE CLI gaveta: sem a flag, gaveta divergente NÃO derruba o --check histórico', cli(['--compare', fDwRuim, fDwBoa, '--check']).status === 0],
  );
  for (const p of [fDwBoa, fDwRuim, fDwSem, fDwFechada, fDwDecl]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // SONDA REAL NUM DOM — papel escondido (2026-11-27). Todos os casos acima testam o COMPARADOR
  // com snapshot montado à mão; a sonda em si nunca rodava no selftest. Aqui ela roda inteira
  // (a mesma string do --probe) num DOM de jsdom em que a lista ESCONDIDA vem antes da visível,
  // como no protótipo da Devolução V3.2. O jsdom não tem layout: getBoundingClientRect é trocado
  // por um que devolve caixa 0 dentro de [hidden] e 100x20 fora. jsdom é dependência de dev; a
  // lane do CI o instala antes deste step. Sem ele, o caso FALHA dizendo isso — nunca pula.
  const FILTRO_VISIVEL = 'const visivelEl = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; };';
  const sondaNoDom = (fonte, roles, prep) => {
    let JSDOM;
    try { ({ JSDOM } = createRequire(import.meta.url)('jsdom')); } catch { return { erro: 'jsdom ausente — rode npm install --no-save jsdom@^25' }; }
    const html = '<html><body><main>'
      + '<section hidden><h1 class="tt" style="font-size:30px">Devoluções</h1>'
      + '<button class="bp" style="background-color:rgb(200, 0, 0)">Nova</button>'
      + '<div class="k">A</div><div class="k">B</div>'
      + '<table class="tb"><tbody><tr><td>DV-0232</td><td>Cliente</td><td>R</td></tr></tbody></table></section>'
      + '<section><h1 class="tt" style="font-size:22px">Nova devolução</h1>'
      + '<button class="bp" style="background-color:rgb(0, 120, 0)">Salvar</button>'
      + '<div class="k">C</div>'
      + '<table class="tb"><tbody><tr><td><a href="#">V-1051</a></td></tr></tbody></table></section>'
      + '<div class="so-oculto" hidden>x</div></main></body></html>';
    const dom = new JSDOM(html, { runScripts: 'outside-only', pretendToBeVisual: true });
    const w = dom.window;
    const escondido = (el) => { for (let e = el; e; e = e.parentElement) if (e.hasAttribute('hidden')) return true; return false; };
    w.Element.prototype.getBoundingClientRect = function () {
      const v = escondido(this) ? 0 : 1;
      return { x: 0, y: 0, top: 0, left: 0, right: 100 * v, bottom: 20 * v, width: 100 * v, height: 20 * v };
    };
    w.__DD_ROLES = roles;
    if (prep) prep(w);
    try { return w.eval(fonte); } catch (e) { return { erro: String((e && e.message) || e) }; } finally { w.close(); }
  };
  const ROLES_DV = { title: '.tt', primary: '.bp', kpi: '.k', tableRow: 'table.tb tbody tr' };
  const mediuAVisivel = (snap) => {
    const r = (snap && snap.roles) || {};
    return !!(r.title && r.title.fontPx === 22 && r.primary && /0, 120, 0/.test(r.primary.bg)
      && r.kpi && r.kpi.count === 1 && Array.isArray(r.celulas) && r.celulas.length === 1 && r.celulas[0].tag === 'A');
  };
  const sNova = sondaNoDom(PROBE_SOURCE, ROLES_DV);
  const sSoOculto = sondaNoDom(PROBE_SOURCE, { title: '.so-oculto', primary: '.so-oculto', kpi: '.so-oculto', tableRow: '.so-oculto' });
  // CONTROLE DE MUTAÇÃO: a mesma sonda com o filtro trocado por "tudo é visível" (o
  // comportamento antigo) TEM que medir a lista escondida. Se não medir, o fixture não
  // discrimina e o assert de cima seria decorativo.
  const fonteSemFiltro = PROBE_SOURCE.replace(FILTRO_VISIVEL, 'const visivelEl = () => true;');
  const sMutante = fonteSemFiltro !== PROBE_SOURCE ? sondaNoDom(fonteSemFiltro, ROLES_DV) : { erro: 'filtro não encontrado na sonda — o controle de mutação não pôde rodar' };
  const rSoOculto = sSoOculto.roles ? compare(sSoOculto, sSoOculto).rows : [];
  checks.push(
    ['SONDA NO DOM: roda inteira no jsdom' + (sNova.erro ? ' — ' + sNova.erro : ''), !sNova.erro && !!sNova.roles],
    ['SONDA NO DOM: lista escondida antes da visível → título, primary, KPI e linha medem a VISÍVEL', mediuAVisivel(sNova)],
    ['SONDA NO DOM: seletor que só casa oculto → papel vazio + ocultos contado, nunca medida do escondido',
      !!sSoOculto.roles && sSoOculto.roles.title === null && sSoOculto.roles.primary === null && sSoOculto.roles.kpi === null && sSoOculto.roles.celulas === null
      && sSoOculto.roles.ocultos.title === 1 && sSoOculto.roles.ocultos.tableRow === 1],
    ['SONDA NO DOM: o comparador diz NÃO MEDI pro papel só oculto', rSoOculto.some((x) => x.dim === 'SONDA' && x.campo === 'title.prod' && x.veredito === 'NÃO MEDI')],
    ['SONDA NO DOM controle de mutação: sem o filtro, a sonda mede a lista ESCONDIDA' + (sMutante.erro ? ' — ' + sMutante.erro : ''),
      !sMutante.erro && !mediuAVisivel(sMutante) && Array.isArray(sMutante.roles.celulas) && sMutante.roles.celulas.length === 3],
  );

  // TIPOGRAFIA DO CABEÇALHO NO DOM (2026-11-30): a sonda inteira mede o <th>. O cabeçalho
  // só-para-leitor-de-tela (caixa 1px) tem que sair null. Mutante: a sonda com o push do tipo
  // trocado por null TEM que perder a medida — senão o assert não mede a sonda.
  const prepCab = (w) => {
    w.document.body.innerHTML = '<table class="tc"><thead><tr>'
      + '<th style="font-size:10.5px;font-weight:600;text-transform:uppercase;letter-spacing:0.42px">Venda</th>'
      + '<th><span class="sr">Ações</span></th></tr></thead>'
      + '<tbody><tr><td>V-1</td><td>x</td></tr></tbody></table>';
    const orig = w.Element.prototype.getBoundingClientRect;
    w.Element.prototype.getBoundingClientRect = function () {
      if (this.classList && this.classList.contains('sr')) return { x: 0, y: 0, top: 0, left: 0, right: 1, bottom: 1, width: 1, height: 1 };
      return orig.call(this);
    };
  };
  const ROLES_CAB = { tableRow: 'table.tc tbody tr' };
  const cabOk = (snap) => {
    const c = snap && snap.roles && snap.roles.celulas;
    const t = c && c[0] && c[0].cabecalhoTipo;
    return !!(t && t.fontPx === 10.5 && String(t.weight) === '600' && t.transform === 'uppercase' && t.letterSpacing === 0.42);
  };
  const sCabTh = sondaNoDom(PROBE_SOURCE, ROLES_CAB, prepCab);
  const PUSH_TIPO = 'cabecalhosTipo.push(tipo)';
  const fonteCabMut = PROBE_SOURCE.split(PUSH_TIPO).length === 2 ? PROBE_SOURCE.replace(PUSH_TIPO, 'cabecalhosTipo.push(null)') : null;
  const sCabThMut = fonteCabMut ? sondaNoDom(fonteCabMut, ROLES_CAB, prepCab) : { erro: 'push do tipo não encontrado na sonda (ou duplicado)' };
  checks.push(
    ['SONDA NO DOM cabeçalho: mede tamanho, peso, caixa e espaçamento do <th>' + (sCabTh.erro ? ' — ' + sCabTh.erro : ''), cabOk(sCabTh)],
    ['SONDA NO DOM cabeçalho: só para leitor de tela (1px) sai null', !!(sCabTh.roles && sCabTh.roles.celulas && sCabTh.roles.celulas[1] && sCabTh.roles.celulas[1].cabecalhoTipo === null)],
    ['SONDA NO DOM cabeçalho mutante: sem o push do tipo, a medida some' + (sCabThMut.erro ? ' — ' + sCabThMut.erro : ''), !sCabThMut.erro && !cabOk(sCabThMut)],
  );
  // LINHAS DE FILTRO E CAIXA DE SELEÇÃO NO DOM (2026-12-21). Caixas com o topo e a altura
  // medidos em /fiscal/nfe: duas caixas de 30px em y=134 e três botões de 26px em y=137, na
  // mesma linha. A sonda antiga dava 2. Uma segunda linha de verdade (y=170) tem que contar.
  // Na tabela, a coluna de seleção nativa e a do DS saem 'CHECKBOX' e o comparador fica calado.
  const prepLinhas = (segunda, checkbox) => (w) => {
    const ctl = (t, h) => '<button class="fc" data-t="' + t + '" data-h="' + h + '">x</button>';
    w.document.body.innerHTML = '<div class="fl">' + ctl(134, 30) + ctl(134, 30) + ctl(137, 26) + ctl(137, 26) + ctl(137, 26)
      + (segunda ? ctl(170, 30) : '') + '</div>'
      + '<table class="tl"><tbody><tr><td>' + checkbox + '</td><td>V-1</td></tr></tbody></table>';
    const orig = w.Element.prototype.getBoundingClientRect;
    w.Element.prototype.getBoundingClientRect = function () {
      if (this.classList && this.classList.contains('fc')) {
        const t = Number(this.dataset.t), h = Number(this.dataset.h);
        return { x: 0, y: t, top: t, left: 0, right: 100, bottom: t + h, width: 100, height: h };
      }
      return orig.call(this);
    };
  };
  const ROLES_FL = { filterControls: '.fl .fc', tableRow: 'table.tl tbody tr' };
  const sUma = sondaNoDom(PROBE_SOURCE, ROLES_FL, prepLinhas(false, '<input type="checkbox" aria-label="s">'));
  const sDuas = sondaNoDom(PROBE_SOURCE, ROLES_FL, prepLinhas(true, '<button role="checkbox" aria-label="s"></button>'));
  const sLink = sondaNoDom(PROBE_SOURCE, ROLES_FL, prepLinhas(false, '<a href="#">V-1</a>'));
  const tag0 = (sn) => sn && sn.roles && sn.roles.celulas && sn.roles.celulas[0] && sn.roles.celulas[0].tag;
  const rUmaDuas = sUma.roles && sDuas.roles ? compare(sUma, sDuas).rows : [];
  checks.push(
    ['SONDA NO DOM filtros: caixas de 30px e botões de 26px centrados na mesma faixa contam 1 linha' + (sUma.erro ? ' — ' + sUma.erro : ''), !!(sUma.roles && sUma.roles.filterRows === 1)],
    ['SONDA NO DOM filtros: controle numa segunda faixa conta 2 linhas', !!(sDuas.roles && sDuas.roles.filterRows === 2)],
    ['SONDA NO DOM célula: input checkbox nativo sai CHECKBOX', tag0(sUma) === 'CHECKBOX'],
    ['SONDA NO DOM célula: button role=checkbox do DS sai CHECKBOX', tag0(sDuas) === 'CHECKBOX'],
    ['SONDA NO DOM célula: link segue A', tag0(sLink) === 'A'],
    ['COMPARE: checkbox nativo × DS não emite D8 na coluna 0', !rUmaDuas.some((x) => x.dim === 'D8' && /^col0\./.test(x.campo))],
    ['COMPARE: 1 × 2 linhas de filtro segue DIVERGE (bug)', rUmaDuas.some((x) => x.dim === 'D2' && x.campo === 'filtro linhas' && x.veredito === 'DIVERGE (bug)')],
  );
  // CLI de fora + mutante do comparador: o --check tem que cair pelo cabeçalho, e cair só por ele.
  {
    const EU_CAB = fileURLToPath(import.meta.url);
    const urlCab = (x) => ({ ...x, url: 'https://oimpresso.com/x' });
    const tmpCab = (obj, n) => { const p = join(tmpdir(), 'dd-cab-' + process.pid + '-' + n + '.json'); writeFileSync(p, JSON.stringify(obj)); return p; };
    const fC500 = tmpCab(urlCab(comCab(thT('500'), thT('500'))), 'a'), fC600 = tmpCab(urlCab(comCab(thT('600'), thT('600'))), 'b');
    const sbCab = mkdtempSync(join(tmpdir(), 'dd-cab-'));
    const fonteCab = readFileSync(EU_CAB, 'utf8');
    const ALVO_CAB = 'difCab.get(k).cols' + '.push(col)';
    const cabMutavel = fonteCab.split(ALVO_CAB).length === 2;
    writeFileSync(join(sbCab, 'design-diff.mjs'), fonteCab.replace(ALVO_CAB, 'difCab.delete(k)'));
    copyFileSync(join(dirname(EU_CAB), 'style-fingerprint.mjs'), join(sbCab, 'style-fingerprint.mjs'));
    const runCab = (script, a, b) => spawnSync(process.execPath, [script, '--compare', a, b, '--check'], { encoding: 'utf8' });
    const rCabCli = runCab(EU_CAB, fC500, fC600);
    const rCabMut = runCab(join(sbCab, 'design-diff.mjs'), fC500, fC600);
    checks.push(
      ['BITE CLI cabeçalho: peso 500 × 600 → exit 1 nomeando cabeçalho.peso', rCabCli.status === 1 && /cabeçalho\.peso/.test(String(rCabCli.stdout))],
      ['CONTROLE CLI cabeçalho: 600 × 600 → exit 0', runCab(EU_CAB, fC600, fC600).status === 0],
      ['MUTANTE CLI cabeçalho: o alvo existe UMA vez e, removido, o --check volta a exit 0', cabMutavel && rCabMut.status === 0],
    );
    for (const f of [fC500, fC600]) { try { rmSync(f, { force: true }); } catch { /* best-effort */ } }
    try { rmSync(sbCab, { recursive: true, force: true }); } catch { /* best-effort */ }
  }

  // FONTE QUE NÃO CARREGOU (2026-11-27) — a sonda inteira no jsdom, com um document.fonts
  // falso no formato da API (forEach + status de cada face). Caso real: Devolução V3.2 servida
  // da pasta errada, IBM Plex em 404, tela na fonte reserva e saúde OK. O jsdom não tem
  // document.fonts: o stub é o que permite medir aqui; sem stub, o campo tem que sair null.
  const comFontes = (faces, status) => (w) => {
    w.document.body.style.fontFamily = '"IBM Plex Sans", system-ui, sans-serif';
    Object.defineProperty(w.document, 'fonts', { configurable: true, value: { status: status || 'loaded', forEach: (fn) => faces.forEach(fn) } });
  };
  const PLEX_404 = [{ family: '"IBM Plex Sans"', status: 'error' }, { family: '"IBM Plex Mono"', status: 'unloaded' }];
  const PLEX_OK = [{ family: '"IBM Plex Sans"', status: 'loaded' }, { family: '"IBM Plex Mono"', status: 'unloaded' }];
  const fQuebrada = sondaNoDom(PROBE_SOURCE, ROLES_DV, comFontes(PLEX_404));
  const fSa = sondaNoDom(PROBE_SOURCE, ROLES_DV, comFontes(PLEX_OK));
  const fCarregando = sondaNoDom(PROBE_SOURCE, ROLES_DV, comFontes(PLEX_OK, 'loading'));
  const fEmVoo = sondaNoDom(PROBE_SOURCE, ROLES_DV, comFontes([{ family: '"IBM Plex Sans"', status: 'loading' }], 'loading'));
  const fSemApi = sNova; // a sonda acima rodou sem stub: o jsdom não tem document.fonts
  // CONTROLE DE MUTAÇÃO: sem a checagem de 'loaded', a face em 404 tem que passar despercebida.
  const CHECA_LOADED = "!daFamilia.some((f) => f.status === 'loaded')";
  const fonteSemChecagem = PROBE_SOURCE.replace(CHECA_LOADED, 'false');
  const fMutante = fonteSemChecagem !== PROBE_SOURCE ? sondaNoDom(fonteSemChecagem, ROLES_DV, comFontes(PLEX_404)) : { erro: 'checagem de loaded não encontrada na sonda' };
  const naoCarr = (snap) => (snap && snap.saude && snap.saude.fontes && snap.saude.fontes.naoCarregadas) || null;
  const comFonteSaude = (fontes) => ({ theme: 'dark', saude: { folhasVazias: [], tokensMortos: [], nFolhas: 3, fontes }, roles: { chart: svgBase() } });
  const sadio = comFonteSaude({ usadas: ['ibm plex sans'], naoCarregadas: [], comErro: [], carregando: false });
  const rFonte = fQuebrada.saude ? compare(comFonteSaude(fQuebrada.saude.fontes), sadio).rows.filter((r) => r.dim === 'SAÚDE') : [];
  const rFonteSa = fSa.saude ? compare(comFonteSaude(fSa.saude.fontes), sadio).rows.filter((r) => r.dim === 'SAÚDE') : [];
  const fCliRuim = tmpJson(comFonteSaude(fQuebrada.saude ? fQuebrada.saude.fontes : null));
  const fCliBom = tmpJson(sadio);
  const rcFonteRuim = cli(['--compare', fCliRuim, fCliBom]).status;
  const rcFonteRuimCheck = cli(['--compare', fCliRuim, fCliBom, '--check']).status;
  const rcFonteBoa = cli(['--compare', fCliBom, fCliBom, '--check']).status;
  checks.push(
    ['FONTE: família usada com face em 404 → naoCarregadas' + (fQuebrada.erro ? ' — ' + fQuebrada.erro : ''), JSON.stringify(naoCarr(fQuebrada)) === '["ibm plex sans"]'],
    ['FONTE: face não usada (Mono "unloaded") NÃO é acusada', !(naoCarr(fQuebrada) || []).includes('ibm plex mono')],
    ['FONTE: CONTROLE -- família carregada → naoCarregadas vazio, sem linha SAÚDE', Array.isArray(naoCarr(fSa)) && naoCarr(fSa).length === 0 && rFonteSa.length === 0],
    ['FONTE: CONTROLE -- document.fonts em loading com a família carregada NÃO acusa (FP medido no shell)', !!(fCarregando.saude && fCarregando.saude.fontes && fCarregando.saude.fontes.carregando)
      && !compare(comFonteSaude(fCarregando.saude.fontes), sadio).rows.some((r) => r.dim === 'SAÚDE')],
    ['FONTE: CONTROLE -- face da família usada só em loading (sem erro) NÃO acusa', Array.isArray(naoCarr(fEmVoo)) && naoCarr(fEmVoo).length === 0],
    ['FONTE: sem document.fonts o campo sai null (não medi), nunca lista vazia', !!sNova.saude && fSemApi.saude.fontes === null],
    ['FONTE: o comparador diz NÃO MEDI no lado quebrado e só nele', rFonte.some((r) => r.campo === 'fontes.prod' && r.veredito === 'NÃO MEDI') && !rFonte.some((r) => /\.design$/.test(r.campo))],
    ['BITE CLI fonte: --compare com fonte em 404 sai 2 (não 0)', rcFonteRuim === 2],
    ['BITE CLI fonte: com --check sai 2, não 1 — render quebrado não vira bug', rcFonteRuimCheck === 2],
    ['BITE CLI fonte: CONTROLE -- render são com --check sai 0', rcFonteBoa === 0],
    ['FONTE controle de mutação: sem a checagem de loaded, a face em 404 passa despercebida' + (fMutante.erro ? ' — ' + fMutante.erro : ''),
      !fMutante.erro && Array.isArray(naoCarr(fMutante)) && naoCarr(fMutante).length === 0],
  );
  for (const p of [fCliRuim, fCliBom]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // TEMA PELA METADE (2026-11-27) — a sonda inteira no jsdom, com as marcas e as cores postas
  // no DOM. Caso real: só o data-theme do html em dark, fundo L 0.26, título L 0.22 e a sonda
  // dizendo "dark". jsdom aceita rgb no style inline; o oklch do caso real vai direto na função.
  const comTema = ({ html = {}, cockpit, titulo, fundo }) => (w) => {
    const d = w.document, h = d.documentElement;
    if (html.dark) h.classList.add('dark');
    if (html.dataTheme) h.setAttribute('data-theme', html.dataTheme);
    if (html.cockpit) h.classList.add('cockpit');
    if (cockpit) { const m = d.querySelector('main'); m.classList.add('cockpit'); if (cockpit.dataTheme) m.setAttribute('data-theme', cockpit.dataTheme); }
    d.querySelectorAll('.tt')[1].style.color = titulo;
    d.querySelectorAll('section')[1].style.backgroundColor = fundo;
  };
  const ESCURO_TXT = 'rgb(245, 245, 245)', ESCURO_BG = 'rgb(38, 38, 43)', CLARO_TXT = 'rgb(30, 30, 33)', CLARO_BG = 'rgb(250, 250, 250)';
  const T_MEIO = { html: { dataTheme: 'dark' }, cockpit: {}, titulo: 'rgb(27, 27, 31)', fundo: ESCURO_BG };
  const T_MARCAS = { html: { dark: true, dataTheme: 'dark' }, cockpit: { dataTheme: 'light' }, titulo: ESCURO_TXT, fundo: ESCURO_BG };
  const T_CLARO = { html: { dataTheme: 'light' }, cockpit: { dataTheme: 'light' }, titulo: CLARO_TXT, fundo: CLARO_BG };
  const T_ESCURO = { html: { dark: true, dataTheme: 'dark' }, cockpit: { dataTheme: 'dark' }, titulo: ESCURO_TXT, fundo: ESCURO_BG };
  const T_PROTO = { html: { cockpit: true, dataTheme: 'dark' }, titulo: ESCURO_TXT, fundo: ESCURO_BG };
  const T_PROTO_CLARO = { html: { cockpit: true, dataTheme: 'light' }, titulo: CLARO_TXT, fundo: CLARO_BG };
  const sondaTema = (fonte, cfg) => sondaNoDom(fonte, ROLES_DV, comTema(cfg));
  const probsDe = (snap) => (snap && snap.tema ? temaIncoerente(snap.tema) : null);
  const tMeio = sondaTema(PROBE_SOURCE, T_MEIO), tMarcas = sondaTema(PROBE_SOURCE, T_MARCAS);
  const tClaro = sondaTema(PROBE_SOURCE, T_CLARO), tEscuro = sondaTema(PROBE_SOURCE, T_ESCURO);
  const tProto = sondaTema(PROBE_SOURCE, T_PROTO), tProtoClaro = sondaTema(PROBE_SOURCE, T_PROTO_CLARO);
  // CONTROLES DE MUTAÇÃO: sem a cadeia de fundo, o meio-tema por contraste passa; sem ler o
  // data-theme do .cockpit, as marcas divergentes passam. Se passarem igual, o assert é decorativo.
  const COLETA_FUNDO = 'fundos: t ? fundos : null,', LE_COCKPIT = "cockpitDataTheme: ck && ck !== h ? ck.getAttribute('data-theme') : null,";
  const semFundo = PROBE_SOURCE.replace(COLETA_FUNDO, 'fundos: null,'), semCockpit = PROBE_SOURCE.replace(LE_COCKPIT, 'cockpitDataTheme: null,');
  const mFundo = semFundo !== PROBE_SOURCE ? sondaTema(semFundo, T_MEIO) : { erro: 'coleta de fundo não encontrada na sonda' };
  const mCockpit = semCockpit !== PROBE_SOURCE ? sondaTema(semCockpit, T_MARCAS) : { erro: 'leitura do .cockpit não encontrada na sonda' };
  const temaSnap = (theme, tema, bg) => ({ theme, tema, roles: { primary: { bg, color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' } } });
  const rowsTema = (a, b) => compare(a, b).rows.filter((r) => r.dim === 'SAÚDE' && /^tema\./.test(r.campo));
  const sMeio = temaSnap('dark', tMeio.tema, 'oklch(0.72 0.15 295)'), sEsc = temaSnap('dark', tEscuro.tema, 'oklch(0.72 0.15 295)');
  const sClaro = temaSnap('light', tClaro.tema, 'oklch(0.55 0.15 295)');
  const rDifTema = compare(sEsc, sClaro).rows;
  const tCliMeio = tmpJson(sMeio), tCliEsc = tmpJson(sEsc);
  const rcTemaMeio = cli(['--compare', tCliMeio, tCliEsc]).status;
  const rcTemaMeioCheck = cli(['--compare', tCliMeio, tCliEsc, '--check']).status;
  const rcTemaOk = cli(['--compare', tCliEsc, tCliEsc, '--check']).status;
  const vazioOk = (snap) => Array.isArray(probsDe(snap)) && probsDe(snap).length === 0;
  checks.push(
    ['TEMA: a sonda devolve as marcas e as cores' + (tMeio.erro ? ' — ' + tMeio.erro : ''), !!tMeio.tema && tMeio.tema.htmlDataTheme === 'dark' && tMeio.tema.cockpit === 'interno' && Array.isArray(tMeio.tema.fundos)],
    ['TEMA morde: só data-theme=dark no html, título escuro no fundo escuro → contraste acusado', (probsDe(tMeio) || []).some((x) => /contraste/.test(x))],
    ['TEMA morde: o caso real em oklch (título 0.22 × fundo 0.26) → acusado', (temaIncoerente({ tituloCor: 'oklch(0.22 0.01 80)', fundos: ['', 'oklch(0.26 0.01 80)'] }) || []).length === 1],
    ['TEMA morde: classe dark + html dark × .cockpit light → marcas divergentes', (probsDe(tMarcas) || []).some((x) => /marcas divergentes/.test(x))],
    ['TEMA: CONTROLE -- claro coerente não acusa', vazioOk(tClaro)],
    ['TEMA: CONTROLE -- escuro coerente (três marcas) não acusa', vazioOk(tEscuro)],
    ['TEMA: CONTROLE -- padrão do protótipo (html.cockpit[data-theme=dark], sem classe dark) não acusa', vazioOk(tProto) && tProto.tema.cockpit === 'html'],
    ['TEMA: CONTROLE -- protótipo no claro não acusa', vazioOk(tProtoClaro)],
    ['TEMA: CONTROLE -- snapshot sem o campo tema não gera linha', temaIncoerente(undefined) === null && rowsTema({ theme: 'dark', roles: {} }, { theme: 'dark', roles: {} }).length === 0],
    ['TEMA: o comparador diz NÃO MEDI no lado pela metade e só nele', rowsTema(sMeio, sEsc).some((r) => r.campo === 'tema.prod' && r.veredito === 'NÃO MEDI') && !rowsTema(sMeio, sEsc).some((r) => /\.design$/.test(r.campo))],
    // Este controle esperava 'DIVERGE (tema)' sem SAÚDE (#11571): guardava que temas diferentes e
    // coerentes não fossem lidos como tema PELA METADE. Essa parte segue; desde 2026-12-01 os temas
    // diferentes saem NÃO MEDI na linha própria 'tema.lados' (bite logo abaixo).
    ['TEMA: CONTROLE -- lados em temas DIFERENTES e coerentes não acusam tema pela metade', !rDifTema.some((r) => /^tema\.(prod|design)$/.test(r.campo))],
    ['TEMAS DIFERENTES morde: dark × light coerentes → NÃO MEDI em tema.lados', rDifTema.some((r) => r.dim === 'SAÚDE' && r.campo === 'tema.lados' && r.veredito === 'NÃO MEDI')],
    ['TEMAS DIFERENTES: CONTROLE -- mesmo tema não gera tema.lados', !compare(sEsc, sEsc).rows.some((r) => r.campo === 'tema.lados')],
    ['BITE CLI temas diferentes: --check sai 2, não 1', cli(['--compare', tCliEsc, tmpJson(sClaro), '--check']).status === 2],
    ['BITE CLI tema: --compare com tema pela metade sai 2', rcTemaMeio === 2],
    ['BITE CLI tema: com --check sai 2, não 1', rcTemaMeioCheck === 2],
    ['BITE CLI tema: CONTROLE -- escuro coerente com --check sai 0', rcTemaOk === 0],
    ['TEMA controle de mutação: sem a cadeia de fundo, o meio-tema passa' + (mFundo.erro ? ' — ' + mFundo.erro : ''), !mFundo.erro && vazioOk(mFundo)],
    ['TEMA controle de mutação: sem ler o .cockpit, as marcas divergentes passam' + (mCockpit.erro ? ' — ' + mCockpit.erro : ''), !mCockpit.erro && vazioOk(mCockpit)],
  );
  for (const p of [tCliMeio, tCliEsc]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // JANELA E ZOOM (2026-12-01) — largura de janela ou devicePixelRatio diferente entre os lados
  // é NÃO MEDI. Snapshot antigo traz só pagina.janela e também conta.
  const snapJ = (largura, dpr) => ({ theme: 'dark', saude: { folhasVazias: [], tokensMortos: [], nFolhas: 3, janela: { largura, dpr } }, roles: { chart: svgBase() } });
  const rowsJan = (a, b) => compare(a, b).rows.filter((r) => r.campo === 'janela.lados');
  const jIgual = rowsJan(snapJ(1440, 1), snapJ(1440, 1)), jLarg = rowsJan(snapJ(1440, 1), snapJ(1280, 1)), jZoom = rowsJan(snapJ(1440, 1), snapJ(1440, 1.25));
  const jAntigo = rowsJan({ theme: 'dark', pagina: { janela: 1440 }, roles: {} }, { theme: 'dark', pagina: { janela: 1280 }, roles: {} });
  const jUmLado = rowsJan(snapJ(1440, 1), { theme: 'dark', roles: {} });
  const fJ1 = tmpJson(snapJ(1440, 1)), fJ2 = tmpJson(snapJ(1280, 1));
  checks.push(
    ['JANELA: a sonda grava largura e zoom' + (sNova.erro ? ' — ' + sNova.erro : ''), !!sNova.saude && !!sNova.saude.janela && typeof sNova.saude.janela.largura === 'number' && typeof sNova.saude.janela.dpr === 'number'],
    ['JANELA morde: 1440 × 1280 → NÃO MEDI', jLarg.length === 1 && jLarg[0].veredito === 'NÃO MEDI' && /largura/.test(jLarg[0].detalhe)],
    ['JANELA morde: zoom 1 × 1.25 na mesma largura → NÃO MEDI', jZoom.length === 1 && jZoom[0].veredito === 'NÃO MEDI' && /zoom/.test(jZoom[0].detalhe)],
    ['JANELA morde: snapshot antigo (só pagina.janela) com larguras diferentes → NÃO MEDI', jAntigo.length === 1],
    ['JANELA: CONTROLE -- mesma largura e zoom não geram linha', jIgual.length === 0],
    ['JANELA: CONTROLE -- um lado sem a medida não acusa', jUmLado.length === 0],
    ['BITE CLI janela: larguras diferentes com --check sai 2', cli(['--compare', fJ1, fJ2, '--check']).status === 2],
    ['BITE CLI janela: CONTROLE -- mesma largura com --check sai 0', cli(['--compare', fJ1, fJ1, '--check']).status === 0],
  );
  for (const p of [fJ1, fJ2]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // TELA AINDA MONTANDO (2026-12-01) — a sonda guarda a contagem de elementos na janela; a
  // injeção seguinte (500ms ou mais depois, mesma URL) compara. Contagem diferente = NÃO MEDI.
  const leituraAnterior = (delta, idadeMs, url) => (w) => {
    w.__DD_DOM_LEITURA = { n: w.document.querySelectorAll('*').length + delta, t: Date.now() - idadeMs, url: url || w.location.href };
  };
  // Fluxo real: a 1ª injeção grava a leitura; a tela cresce; a 2ª injeção (1s depois) acusa.
  const duasInjecoes = (w) => {
    w.eval(PROBE_SOURCE);
    w.__DD_DOM_LEITURA.t -= 1000;
    w.document.querySelector('main').appendChild(w.document.createElement('div'));
  };
  const dMontando = sondaNoDom(PROBE_SOURCE, ROLES_DV, leituraAnterior(5, 1000));
  const dParada = sondaNoDom(PROBE_SOURCE, ROLES_DV, leituraAnterior(0, 1000));
  const dCurto = sondaNoDom(PROBE_SOURCE, ROLES_DV, leituraAnterior(5, 100));
  const dOutraUrl = sondaNoDom(PROBE_SOURCE, ROLES_DV, leituraAnterior(5, 1000, 'http://outra/tela'));
  const dReal = sondaNoDom(PROBE_SOURCE, ROLES_DV, duasInjecoes);
  const ESTAVEL_SONDA = 'estavel: intervaloMs >= 500 ? n === ant.n : null';
  const fonteSemDom = PROBE_SOURCE.split(ESTAVEL_SONDA).length === 2 ? PROBE_SOURCE.replace(ESTAVEL_SONDA, 'estavel: true') : null;
  const dMut = fonteSemDom ? sondaNoDom(fonteSemDom, ROLES_DV, leituraAnterior(5, 1000)) : { erro: 'conferência da contagem não encontrada na sonda' };
  const domDe = (snap) => (snap && snap.saude ? snap.saude.dom : undefined);
  const snapD = (saude) => ({ theme: 'dark', saude, roles: { chart: svgBase() } });
  const rowsDom = (a, b) => compare(a, b).rows.filter((r) => r.dim === 'SAÚDE' && /^dom\./.test(r.campo));
  const fDm = dMontando.saude ? tmpJson(snapD(dMontando.saude)) : null, fDp = dParada.saude ? tmpJson(snapD(dParada.saude)) : null;
  checks.push(
    ['MONTANDO: 1ª leitura sai estavel null (não medi), nunca "estável"' + (sNova.erro ? ' — ' + sNova.erro : ''), !!domDe(sNova) && domDe(sNova).leituras === 1 && domDe(sNova).estavel === null && domDe(sNova).n > 0],
    ['MONTANDO morde: contagem mudou entre leituras → estavel false', !!domDe(dMontando) && domDe(dMontando).estavel === false && domDe(dMontando).anterior === domDe(dMontando).n + 5],
    ['MONTANDO morde: fluxo real de duas injeções com a tela crescendo → estavel false', !!domDe(dReal) && domDe(dReal).estavel === false && domDe(dReal).n === domDe(dReal).anterior + 1],
    ['MONTANDO: CONTROLE -- contagem igual com intervalo → estavel true', !!domDe(dParada) && domDe(dParada).estavel === true],
    ['MONTANDO: intervalo curto (100ms) não vale como 2ª leitura → null', !!domDe(dCurto) && domDe(dCurto).estavel === null],
    ['MONTANDO: leitura de outra URL não vale → 1 leitura, null', !!domDe(dOutraUrl) && domDe(dOutraUrl).leituras === 1 && domDe(dOutraUrl).estavel === null],
    ['MONTANDO: o comparador diz NÃO MEDI no lado montando e só nele', !!dMontando.saude && rowsDom(snapD(dMontando.saude), snapD(dParada.saude)).some((r) => r.campo === 'dom.prod' && r.veredito === 'NÃO MEDI') && !rowsDom(snapD(dMontando.saude), snapD(dParada.saude)).some((r) => /\.design$/.test(r.campo))],
    ['MONTANDO: CONTROLE -- lados estáveis e 1ª leitura não geram linha', !!dParada.saude && rowsDom(snapD(dParada.saude), snapD(sNova.saude)).length === 0],
    ['BITE CLI montando: com --check sai 2', !!fDm && cli(['--compare', fDm, fDp, '--check']).status === 2],
    ['BITE CLI montando: CONTROLE -- estáveis com --check sai 0', !!fDp && cli(['--compare', fDp, fDp, '--check']).status === 0],
    ['MONTANDO controle de mutação: sem conferir a contagem, a tela montando passa' + (dMut.erro ? ' — ' + dMut.erro : ''), !dMut.erro && !!domDe(dMut) && domDe(dMut).estavel === true],
  );
  for (const p of [fDm, fDp]) { if (p) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } } }

  // TABELA DENTRO DE TABELA (2026-12-01). Caso real: Nova devolução › Usar esta venda no
  // protótipo — a tabela de itens tem a tabela de tributos dentro de uma célula. A sonda lia
  // 'thead tr' em profundidade, pegava a última linha (a do thead INTERNO) e reportava
  // CST/Base/Valor no lugar de ITEM/SALDO/RESOLUÇÃO, com a tipografia do cabeçalho interno.
  // O cabeçalho só pode vir do thead filho direto da tabela da linha.
  const prepAninhada = (w) => {
    const TH_EXT = 'font-size:10.5px;font-weight:600;text-transform:uppercase;letter-spacing:0.42px';
    const TH_INT = 'font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px';
    w.document.querySelectorAll('table.tb')[1].innerHTML = '<colgroup><col style="width:40%"></colgroup>'
      + '<thead><tr><th style="' + TH_EXT + '">Item</th><th style="' + TH_EXT + '">Saldo</th><th style="' + TH_EXT + '">Resolução</th></tr></thead>'
      + '<tbody><tr><td>Camiseta</td><td>2</td><td><table class="trib"><colgroup><col style="width:30%"><col style="width:30%"></colgroup>'
      + '<thead><tr><th style="' + TH_INT + '">CST</th><th style="' + TH_INT + '">Base</th><th style="' + TH_INT + '">Valor</th></tr></thead>'
      + '<tbody><tr><td>00</td><td>10</td><td>1</td></tr><tr><td>20</td><td>5</td><td>1</td></tr></tbody></table></td></tr></tbody>';
  };
  const aninhadaOk = (snap) => {
    const c = snap && snap.roles && snap.roles.celulas;
    const t = c && c[0] && c[0].cabecalhoTipo;
    return !!(c && JSON.stringify(c.map((x) => x.cabecalho)) === '["Item","Saldo","Resolução"]'
      && t && t.fontPx === 10.5 && t.letterSpacing === 0.42);
  };
  const sAninh = sondaNoDom(PROBE_SOURCE, ROLES_DV, prepAninhada);
  const TABELA_DIRETA = 'const filhosDaTabela = ';
  const fonteProfunda = PROBE_SOURCE.split(TABELA_DIRETA).length === 2
    ? PROBE_SOURCE.replace(TABELA_DIRETA, 'const filhosDaTabela = (tb, tag) => [...tb.querySelectorAll(tag.toLowerCase() + " > *")]; const filhosDaTabelaDireto = ')
    : null;
  const sAninhMut = fonteProfunda ? sondaNoDom(fonteProfunda, ROLES_DV, prepAninhada) : { erro: 'leitura dos filhos diretos da tabela não encontrada na sonda' };
  checks.push(
    ['TABELA ANINHADA: cabeçalho e tipografia vêm do thead da tabela da linha, não do interno' + (sAninh.erro ? ' — ' + sAninh.erro : ''), aninhadaOk(sAninh)],
    ['TABELA ANINHADA: linhas e colunas declaradas contam só a tabela da linha', !!(sAninh.roles && sAninh.roles.tabela && sAninh.roles.tabela.linhas === 1 && sAninh.roles.tabela.colunasDeclaradas === 1)],
    ['TABELA ANINHADA controle de mutação: lendo em profundidade, o cabeçalho interno volta' + (sAninhMut.erro ? ' — ' + sAninhMut.erro : ''),
      !sAninhMut.erro && !aninhadaOk(sAninhMut) && JSON.stringify(((sAninhMut.roles && sAninhMut.roles.celulas) || []).map((x) => x.cabecalho)) === '["CST","Base","Valor"]'],
  );

  // CARTÕES NA MOLDURA (2026-12-01). Na devolução a prod tinha 24px no título e 0px nos cartões,
  // e a margem medida pelo título escondia isso. O papel 'cartao' mede a margem e o espaço dos
  // cartões; sem o papel nos dois lados, nada muda (opt-in).
  const pgC = (cartoes) => ({ area: 'main', areaLargura: 1180, janela: 1440, paddingEsq: 24, paddingDir: 24, maxWidth: 'none', respiroEsq: 24, respiroTopo: 16, cartoes });
  const linhasC = (a, b) => compare({ theme: 'light', pagina: a, roles: {} }, { theme: 'light', pagina: b, roles: {} }).rows.filter((r) => /^pagina/.test(r.campo));
  const CART_PROD = { n: 4, esq: 0, dir: 15, espaco: 16 }, CART_PROTO = { n: 5, esq: 28, dir: 28, espaco: 12 };
  const rCMorde = linhasC(pgC(CART_PROD), pgC(CART_PROTO));
  const rCIgual = linhasC(pgC(CART_PROTO), pgC(CART_PROTO));
  const rCUm = linhasC(pgC(CART_PROD), pgC(undefined));
  const rCVazio = linhasC(pgC({ n: 0, esq: null, dir: null, espaco: null }), pgC(CART_PROTO));
  // Sonda no jsdom: dois cartões visíveis um sobre o outro (0-20 e 40-60) e um escondido.
  const prepCart = (w) => {
    const sec = w.document.querySelectorAll('section')[1];
    sec.insertAdjacentHTML('beforeend', '<div class="card" data-r="0,0,100,20">a</div><div class="card" data-r="0,40,100,60">b</div>');
    w.document.querySelector('section').insertAdjacentHTML('beforeend', '<div class="card">oculto</div>');
    const orig = w.Element.prototype.getBoundingClientRect;
    w.Element.prototype.getBoundingClientRect = function () {
      const d = this.getAttribute && this.getAttribute('data-r');
      if (!d) return orig.call(this);
      const [l, t, r, b] = d.split(',').map(Number);
      return { x: l, y: t, left: l, top: t, right: r, bottom: b, width: r - l, height: b - t };
    };
  };
  const cartOk = (snap) => { const c = snap && snap.pagina && snap.pagina.cartoes; return !!(c && c.n === 2 && c.esq === 0 && c.dir === 0 && c.espaco === 20); };
  const sCart = sondaNoDom(PROBE_SOURCE, { ...ROLES_DV, cartao: '.card' }, prepCart);
  const sCartSem = sondaNoDom(PROBE_SOURCE, ROLES_DV, prepCart);
  const FILTRO_CART = 'qa(R.cartao).filter(visivelEl)';
  const fonteCartTodos = PROBE_SOURCE.split(FILTRO_CART).length === 2 ? PROBE_SOURCE.replace(FILTRO_CART, 'qa(R.cartao)') : null;
  const sCartMut = fonteCartTodos ? sondaNoDom(fonteCartTodos, { ...ROLES_DV, cartao: '.card' }, prepCart) : { erro: 'filtro de visibilidade dos cartões não encontrado na sonda' };
  checks.push(
    ['CARTÕES morde: margem 0×28, direita 15×28 e espaço 16×12 viram aviso', ['pagina.cartoes.esq', 'pagina.cartoes.dir', 'pagina.cartoes.espaco'].every((c) => rCMorde.some((r) => r.campo === c && r.veredito === 'DIVERGE (a classificar)'))],
    ['CARTÕES: aviso, nunca bug', compare({ theme: 'light', pagina: pgC(CART_PROD), roles: {} }, { theme: 'light', pagina: pgC(CART_PROTO), roles: {} }).bugs === 0],
    ['CARTÕES: CONTROLE -- iguais geram só a linha IGUAL da página', rCIgual.length === 1 && rCIgual[0].veredito === 'IGUAL'],
    ['CARTÕES: papel só num lado sai SEM-DADO, nunca IGUAL', rCUm.some((r) => r.campo === 'pagina.cartoes' && r.veredito === 'SEM-DADO')],
    ['CARTÕES: seletor que não casa cartão visível sai SEM-DADO', rCVazio.some((r) => r.campo === 'pagina.cartoes' && r.veredito === 'SEM-DADO')],
    ['CARTÕES na sonda: margem e espaço dos visíveis' + (sCart.erro ? ' — ' + sCart.erro : ''), cartOk(sCart)],
    ['CARTÕES na sonda: CONTROLE -- sem o papel, cartoes fica null', !!sCartSem.pagina && sCartSem.pagina.cartoes === null],
    ['CARTÕES controle de mutação: sem o filtro de visibilidade, o escondido entra e a medida muda' + (sCartMut.erro ? ' — ' + sCartMut.erro : ''), !sCartMut.erro && !cartOk(sCartMut)],
  );

  // COMPONENTES POR PAPEL (2026-12-01). Na devolução o 1º input de cada lado era outra coisa, e o
  // pareamento por ordem comparou a quantidade da tabela com o número da devolução. O papel nomeia.
  const compo = (h, fs) => ({ seletor: '#x', n: 1, ocultos: 0, css: { height: h + 'px', fontSize: fs + 'px', borderRadius: '6px' }, caixa: { w: 200, h }, icone: null });
  const linhasK = (a, b) => compare({ theme: 'light', roles: { componentes: a } }, { theme: 'light', roles: { componentes: b } }).rows.filter((r) => r.dim === 'COMPONENTE');
  const rKMorde = linhasK({ campoForm: compo(30, 12.5) }, { campoForm: compo(35, 13) });
  const rKIgual = linhasK({ campoForm: compo(35, 13) }, { campoForm: compo(35, 13) });
  const rKUm = linhasK({ campoForm: compo(35, 13) }, undefined);
  const rKNenhum = compare({ theme: 'light', roles: {} }, { theme: 'light', roles: {} }).rows.filter((r) => r.dim === 'COMPONENTE');
  const sComp = sondaNoDom(PROBE_SOURCE, { ...ROLES_DV, componentes: { botaoPrincipal: '.bp' } });
  checks.push(
    ['COMPONENTES morde: o MESMO nome com altura e fonte diferentes vira aviso', rKMorde.some((r) => r.campo === 'comp.campoForm.height') && rKMorde.some((r) => r.campo === 'comp.campoForm.fontSize') && rKMorde.every((r) => r.veredito !== 'IGUAL')],
    ['COMPONENTES: CONTROLE -- iguais geram uma linha IGUAL', rKIgual.length === 1 && rKIgual[0].campo === 'componentes' && rKIgual[0].veredito === 'IGUAL'],
    ['COMPONENTES: papel só num lado sai SEM-DADO', rKUm.length === 1 && rKUm[0].veredito === 'SEM-DADO'],
    ['COMPONENTES: CONTROLE -- sem o papel nos dois lados, nenhuma linha', rKNenhum.length === 0],
    ['COMPONENTES na sonda: mede pelo nome, só o elemento visível' + (sComp.erro ? ' — ' + sComp.erro : ''), !!(sComp.roles && sComp.roles.componentes && sComp.roles.componentes.botaoPrincipal && sComp.roles.componentes.botaoPrincipal.n === 1)],
  );

  // --min (2026-12-01): sonda reduzida para colar à mão. Com esbuild, compila e fica menor;
  // sem esbuild, sai 2 em vez de entregar a sonda inteira calada.
  const rMin = cli(['--probe', '--min']);
  let temEsbuild = true;
  try { createRequire(import.meta.url)('esbuild'); } catch { temEsbuild = false; }
  const minCompila = (() => { try { new Function(rMin.stdout); return true; } catch { return false; } })();
  checks.push(
    temEsbuild
      ? ['--min: compila e é menor que a sonda inteira (' + String(rMin.stdout).length + ' de ' + PROBE_SOURCE.length + ' caracteres)', rMin.status === 0 && minCompila && String(rMin.stdout).length < PROBE_SOURCE.length * 0.6]
      : ['--min sem esbuild: sai 2 e não entrega a sonda inteira', rMin.status === 2 && !String(rMin.stdout).trim()],
  );

  // TROCA DE TEMA EM VOO (2026-12-01). Medido logo depois de trocar para o escuro, o snapshot
  // trouxe cor no meio da transição (oklab, texto escuro sobre fundo escuro, body ainda branco)
  // e nada dizia que o estado era instável. A sonda lê document.getAnimations(): transição CSS
  // ainda correndo = snapshot instável, e o comparador diz NÃO MEDI. Animação infinita (spinner)
  // e transição já terminada não contam. jsdom não tem getAnimations: o teste a injeta.
  const anim = (playState, transitionProperty) => (transitionProperty ? { playState, transitionProperty } : { playState, animationName: 'spin' });
  const comAnimacoes = (lista) => (w) => { w.document.getAnimations = () => lista; };
  const vEmVoo = sondaNoDom(PROBE_SOURCE, ROLES_DV, comAnimacoes([anim('running', 'color'), anim('running', 'background-color'), anim('running', 'color')]));
  const vSpinner = sondaNoDom(PROBE_SOURCE, ROLES_DV, comAnimacoes([anim('running')]));
  const vTerminada = sondaNoDom(PROBE_SOURCE, ROLES_DV, comAnimacoes([anim('finished', 'color')]));
  const instavelDe = (snap) => (snap && snap.saude ? snap.saude.instavel : undefined);
  const LE_ANIM = 'document.getAnimations()';
  const fonteSemAnim = PROBE_SOURCE.split(LE_ANIM).length === 2 ? PROBE_SOURCE.replace(LE_ANIM, '[]') : null;
  const vMut = fonteSemAnim ? sondaNoDom(fonteSemAnim, ROLES_DV, comAnimacoes([anim('running', 'color')])) : { erro: 'leitura de document.getAnimations() não encontrada na sonda (ou duplicada)' };
  const snapV = (saude) => ({ theme: 'dark', saude, roles: { primary: { bg: 'oklch(0.72 0.15 295)', color: 'oklch(0.99 0 0)', border: 'oklch(0.45 0.15 295)' } } });
  const rowsEst = (a, b) => compare(a, b).rows.filter((r) => r.dim === 'SAÚDE' && /^estavel\./.test(r.campo));
  const fVoo = tmpJson(snapV(vEmVoo.saude)), fParado = tmpJson(snapV(vTerminada.saude));
  const rcVoo = cli(['--compare', fVoo, fParado]).status, rcVooCheck = cli(['--compare', fVoo, fParado, '--check']).status;
  const rcParado = cli(['--compare', fParado, fParado, '--check']).status;
  checks.push(
    ['TEMA EM VOO morde: transição de cor correndo → snapshot instável, com as propriedades' + (vEmVoo.erro ? ' — ' + vEmVoo.erro : ''),
      instavelDe(vEmVoo) === true && !!vEmVoo.saude.transicoes && vEmVoo.saude.transicoes.n === 3 && JSON.stringify(vEmVoo.saude.transicoes.props) === '["color","background-color"]'],
    ['TEMA EM VOO: CONTROLE -- animação infinita (spinner) não marca instável', instavelDe(vSpinner) === false],
    ['TEMA EM VOO: CONTROLE -- transição terminada não marca instável', instavelDe(vTerminada) === false],
    ['TEMA EM VOO: sem getAnimations (jsdom) sai null = não medi, nunca "estável"', !!sNova.saude && sNova.saude.instavel === null && sNova.saude.transicoes === null],
    ['TEMA EM VOO: o comparador diz NÃO MEDI no lado instável e só nele', rowsEst(snapV(vEmVoo.saude), snapV(vTerminada.saude)).some((r) => r.campo === 'estavel.prod' && r.veredito === 'NÃO MEDI') && !rowsEst(snapV(vEmVoo.saude), snapV(vTerminada.saude)).some((r) => /\.design$/.test(r.campo))],
    ['TEMA EM VOO: CONTROLE -- snapshot sem o campo não gera linha', rowsEst({ theme: 'dark', roles: {} }, { theme: 'dark', roles: {} }).length === 0],
    ['BITE CLI tema em voo: --compare sai 2', rcVoo === 2],
    ['BITE CLI tema em voo: com --check sai 2, não 1 nem 0', rcVooCheck === 2],
    ['BITE CLI tema em voo: CONTROLE -- estável com --check sai 0', rcParado === 0],
    ['TEMA EM VOO controle de mutação: sem ler as animações, a transição passa despercebida' + (vMut.erro ? ' — ' + vMut.erro : ''), !vMut.erro && instavelDe(vMut) === false],
  );
  for (const p of [fVoo, fParado]) { try { rmSync(p, { force: true }); } catch { /* best-effort */ } }

  // COLUNAS PELO CABEÇALHO (2026-11-27). Caso real: Nova devolução, prod com a caixa de seleção
  // como 1ª coluna e "Ações" titulada; protótipo sem a caixa e com a coluna de ações sem título.
  // Por índice, "Venda" (mono) da prod caía contra "Cliente" do design e cada coluna acusava
  // mono/align/tag de vizinha.
  const cel = (cabecalho, o = {}) => ({ cabecalho, tag: null, mono: false, corPropria: false, blocos: 1, pill: null, align: 'left', selecao: false, ...o });
  const DV_PROD = [cel('', { selecao: true, blocos: 0, corPropria: null }), cel('Venda', { mono: true }), cel('Cliente'), cel('Valor', { mono: true, align: 'right' }), cel('Ações', { tag: 'BUTTON', blocos: 1 })];
  const DV_DESIGN = [cel('Venda', { mono: true }), cel('Cliente'), cel('Valor', { mono: true, align: 'right' }), cel('', { tag: 'BUTTON', blocos: 1 })];
  const comCol = (celulas) => ({ theme: 'light', roles: { ...comTexto([]).roles, celulas } });
  const rCab = compare(comCol(DV_PROD), comCol(DV_DESIGN)).rows;
  const semCab = (L) => L.map((c) => ({ ...c, cabecalho: null }));
  const rSemCab = compare(comCol(semCab(DV_PROD)), comCol(DV_DESIGN)).rows;
  const deVizinha = (rows) => rows.filter((r) => /\.(mono|align|alcancavel|tag)$/.test(r.campo));
  const al = parearColunas(DV_PROD, DV_DESIGN);
  const alDesigual = parearColunas([cel('A'), cel('X'), cel('Y'), cel('B')], [cel('A'), cel('Z'), cel('B')]);
  const rIguais = compare(comCol(DV_DESIGN), comCol(DV_DESIGN)).rows;
  // CONTROLE DE MUTAÇÃO: uma cópia do script com ALINHA_POR_CABECALHO=false tem que voltar a
  // comparar vizinhas. Se não voltar, os asserts de cima não dependem do alinhamento.
  let rMutCab = null, erroMutCab = null;
  try {
    const dirMut = mkdtempSync(join(tmpdir(), 'dd-mut-cab-'));
    const src = readFileSync(EU, 'utf8');
    const mut = src.replace('const ALINHA_POR_CABECALHO = true;', 'const ALINHA_POR_CABECALHO = false;');
    if (mut === src) throw new Error('flag ALINHA_POR_CABECALHO não encontrada');
    writeFileSync(join(dirMut, 'design-diff.mjs'), mut);
    copyFileSync(join(dirname(EU), 'style-fingerprint.mjs'), join(dirMut, 'style-fingerprint.mjs'));
    const fp = tmpJson(comCol(DV_PROD)), fd = tmpJson(comCol(DV_DESIGN));
    const out = spawnSync(process.execPath, [join(dirMut, 'design-diff.mjs'), '--compare', fp, fd, '--json'], { encoding: 'utf8' });
    rMutCab = JSON.parse(out.stdout).rows;
    for (const x of [fp, fd]) rmSync(x, { force: true });
    rmSync(dirMut, { recursive: true, force: true });
  } catch (e) { erroMutCab = String((e && e.message) || e); }
  // A SONDA lê o thead: última linha visível, colspan expandido, caixa de seleção marcada.
  const sCab = sondaNoDom(PROBE_SOURCE, ROLES_DV, (w) => {
    w.document.querySelectorAll('table.tb')[1].innerHTML = '<thead><tr><th></th><th colspan="2">Venda</th><th>Valor</th></tr></thead>'
      + '<tbody><tr><td><input type="checkbox"></td><td>V-1</td><td>x</td><td>10</td></tr></tbody>';
  });
  const cabs = sCab.roles && Array.isArray(sCab.roles.celulas) ? sCab.roles.celulas.map((c) => c.cabecalho) : null;
  // O rótulo só para leitor de tela (sr-only, caixa 1x1) não entra no cabeçalho; o visível entra.
  const comSrOnly = (fonte) => sondaNoDom(fonte, ROLES_DV, (w) => {
    const orig = w.Element.prototype.getBoundingClientRect;
    w.Element.prototype.getBoundingClientRect = function () {
      if (this.classList && this.classList.contains('sr-only')) return { x: 0, y: 0, top: 0, left: 0, right: 1, bottom: 1, width: 1, height: 1 };
      return orig.call(this);
    };
    w.document.querySelectorAll('table.tb')[1].innerHTML = '<thead><tr><th><span>Venda</span></th><th><span class="sr-only">Ações</span></th></tr></thead>'
      + '<tbody><tr><td>V-1</td><td><a href="#">Usar</a></td></tr></tbody>';
  });
  const sSr = comSrOnly(PROBE_SOURCE);
  const cabsSr = sSr.roles && Array.isArray(sSr.roles.celulas) ? sSr.roles.celulas.map((c) => c.cabecalho) : null;
  const fonteTextContent = PROBE_SOURCE.replace('const txt = textoNaTela(th).replace(', "const txt = (th.textContent || '').replace(");
  const sSrMut = fonteTextContent !== PROBE_SOURCE ? comSrOnly(fonteTextContent) : { erro: 'leitura do cabeçalho não encontrada na sonda' };
  const cabsSrMut = sSrMut.roles && Array.isArray(sSrMut.roles.celulas) ? sSrMut.roles.celulas.map((c) => c.cabecalho) : null;
  checks.push(
    ['COLUNAS morde: caixa só na prod não desloca as outras — nenhuma mono/align/tag de vizinha', deVizinha(rCab).length === 0],
    ['COLUNAS morde: a caixa sai como "só na prod" (aviso), com o rótulo', rCab.some((r) => r.campo === 'col0.só na prod' && /caixa de seleção/.test(r.prod) && r.veredito === 'DIVERGE (a classificar)')],
    ['COLUNAS morde: "Ações" × sem título pareiam por posição e a diferença de cabeçalho sai como aviso', rCab.some((r) => r.campo === 'col4~d3.cabeçalho' && r.veredito === 'DIVERGE (a classificar)')],
    ['COLUNAS: a contagem de colunas segue reprovando (1 bug, o nº de colunas)', compare(comCol(DV_PROD), comCol(DV_DESIGN)).bugs === 1],
    ['COLUNAS: mapa Venda→Venda, Cliente→Cliente, Valor→Valor', JSON.stringify(al.pares.filter((x) => !x.porPosicao).map((x) => [x.p, x.d])) === '[[1,0],[2,1],[3,2]]'],
    ['COLUNAS: trecho de tamanhos diferentes entre âncoras fica sem par (não adivinha)', JSON.stringify(alDesigual.soProd) === '[1,2]' && JSON.stringify(alDesigual.soDesign) === '[1]'],
    ['COLUNAS: CONTROLE -- mesmos cabeçalhos na mesma ordem não geram linha nova', !rIguais.some((r) => /só n|cabeçalho/.test(r.campo))],
    ['COLUNAS: CONTROLE -- sem cabeçalho num lado volta ao índice (comportamento antigo)', deVizinha(rSemCab).length > 0 && !rSemCab.some((r) => /só n/.test(r.campo))],
    ['COLUNAS controle de mutação: sem o alinhamento, a vizinha volta a ser acusada' + (erroMutCab ? ' — ' + erroMutCab : ''), !erroMutCab && Array.isArray(rMutCab) && deVizinha(rMutCab).length > 0],
    ['SONDA lê o thead: colspan expandido e caixa de seleção marcada' + (sCab.erro ? ' — ' + sCab.erro : ''), JSON.stringify(cabs) === '["","Venda","Venda","Valor"]' && sCab.roles.celulas[0].selecao === true && sCab.roles.celulas[1].selecao === false],
    ['SONDA: rótulo sr-only fica fora do cabeçalho, texto visível entra' + (sSr.erro ? ' — ' + sSr.erro : ''), JSON.stringify(cabsSr) === '["Venda",""]'],
    ['SONDA controle de mutação: lendo textContent, o sr-only volta a aparecer' + (sSrMut.erro ? ' — ' + sSrMut.erro : ''), JSON.stringify(cabsSrMut) === '["Venda","Ações"]'],
    ['SONDA: CONTROLE -- tabela sem thead deixa cabecalho null', Array.isArray(sNova.roles.celulas) && sNova.roles.celulas.every((c) => c.cabecalho === null)],
  );

  // TOKENS NO ESCOPO DA PÁGINA (2026-11-27). A aplicação declara os tokens em .cockpit, não no
  // :root, e a sonda lia o :root — na produção todo token saía "morto". O jsdom NÃO herda custom
  // property (o navegador herda), então aqui a regra mira direto o elemento lido: o título, ou o
  // .cockpit quando não há título. A herança real foi conferida num Chromium (ver o PR).
  const TOKS = ['--accent', '--pos', '--neg', '--warn', '--text-dim', '--bg-2', '--border'];
  const regraTokens = (sel, sem = []) => sel + '{' + TOKS.filter((x) => !sem.includes(x)).map((x) => x + ':oklch(0.5 0 0)').join(';') + '}';
  const comTokens = (css, cockpit = true) => (w) => {
    const st = w.document.createElement('style'); st.textContent = css; w.document.head.appendChild(st);
    if (cockpit) w.document.querySelector('main').classList.add('cockpit');
  };
  const ROLES_SEM_TITULO = { primary: '.bp', kpi: '.k', tableRow: 'table.tb tbody tr' };
  const tkCockpit = sondaNoDom(PROBE_SOURCE, ROLES_SEM_TITULO, comTokens(regraTokens('.cockpit')));
  const tkTitulo = sondaNoDom(PROBE_SOURCE, ROLES_DV, comTokens(regraTokens('.tt')));
  const tkFalta = sondaNoDom(PROBE_SOURCE, ROLES_DV, comTokens(regraTokens('.tt', ['--accent'])));
  // CONTROLE DE MUTAÇÃO: lendo o html (o comportamento antigo), os tokens do .cockpit somem.
  const LE_ESCOPO = "const elTokens = t || document.querySelector('.cockpit') || document.documentElement;";
  const fonteRaiz = PROBE_SOURCE.replace(LE_ESCOPO, 'const elTokens = document.documentElement;');
  const tkMut = fonteRaiz !== PROBE_SOURCE ? sondaNoDom(fonteRaiz, ROLES_SEM_TITULO, comTokens(regraTokens('.cockpit'))) : { erro: 'leitura do escopo não encontrada na sonda' };
  const mortosDe = (snap) => (snap && snap.saude ? snap.saude.tokensMortos : null);
  const rTk = tkFalta.saude ? compare({ theme: 'dark', saude: tkFalta.saude, roles: {} }, { theme: 'dark', roles: {} }).rows.filter((r) => r.campo === 'tokens.prod') : [];
  checks.push(
    ['TOKENS morde: declarados só no .cockpit → nenhum morto, escopo .cockpit' + (tkCockpit.erro ? ' — ' + tkCockpit.erro : ''), JSON.stringify(mortosDe(tkCockpit)) === '[]' && tkCockpit.saude.escopoTokens === '.cockpit'],
    ['TOKENS: com título, lê no elemento do título', JSON.stringify(mortosDe(tkTitulo)) === '[]' && tkTitulo.saude.escopoTokens === 'título'],
    ['TOKENS: CONTROLE -- token que falta no escopo continua acusado', JSON.stringify(mortosDe(tkFalta)) === '["--accent"]'],
    ['TOKENS: o relatório diz em que escopo leu', rTk.some((r) => r.veredito === 'NÃO MEDI' && /escopo da página \(título\)/.test(r.detalhe))],
    ['TOKENS: a lista é a da aplicação (--bg-2, sem --sunken)', PROBE_SOURCE.includes("['--accent', '--pos', '--neg', '--warn', '--text-dim', '--bg-2', '--border']")],
    ['TOKENS controle de mutação: lendo o html, os tokens do .cockpit saem mortos' + (tkMut.erro ? ' — ' + tkMut.erro : ''), !tkMut.erro && Array.isArray(mortosDe(tkMut)) && mortosDe(tkMut).length === 7],
  );

  // MARGEM DA PÁGINA (2026-11-27). Caso: lateral de 12px na prod × 24px no protótipo, sem
  // nenhuma linha no relatório até aqui.
  const pg = (o = {}) => ({ area: 'main.main-body', areaLargura: 1180, janela: 1440, paddingEsq: 24, paddingDir: 24, maxWidth: 'none', respiroEsq: 24, respiroTopo: 16, ...o });
  const comPg = (pagina) => ({ theme: 'light', pagina, roles: {} });
  const linhasPg = (a, b) => compare(comPg(a), comPg(b)).rows.filter((r) => /^pagina/.test(r.campo));
  const rPgMorde = linhasPg(pg({ paddingEsq: 12, paddingDir: 12, respiroEsq: 12 }), pg());
  const rPgIgual = linhasPg(pg(), pg());
  const rPgLarg = linhasPg(pg({ areaLargura: 1600, respiroEsq: 224 }), pg());
  const rPgMeio = linhasPg(pg({ paddingEsq: 24.5 }), pg());
  const rPgDois = linhasPg(pg({ paddingEsq: 26 }), pg());
  const rPgMax = linhasPg(pg({ maxWidth: '1200px' }), pg());
  const rPgSem = compare({ theme: 'light', roles: {} }, { theme: 'light', roles: {} }).rows.filter((r) => /^pagina/.test(r.campo));
  const rPgUm = linhasPg(undefined, pg());
  // Sonda no jsdom: paddings por regra de CSS nos ancestrais; o body tem padding que NÃO pode
  // entrar (a soma para na área).
  const CSS_PG = 'body{padding-left:5px}main{padding:0 24px}section{padding-left:8px;max-width:1200px}';
  const prepPg = (w) => { const st = w.document.createElement('style'); st.textContent = CSS_PG; w.document.head.appendChild(st); };
  const sPg = sondaNoDom(PROBE_SOURCE, ROLES_DV, prepPg);
  const sPgSec = sondaNoDom(PROBE_SOURCE, { ...ROLES_DV, pagina: 'section:not([hidden])' }, prepPg);
  const PARA_NA_AREA = 'if (e === area) break;';
  const fonteSemParada = PROBE_SOURCE.replace(PARA_NA_AREA, '');
  const sPgMut = fonteSemParada !== PROBE_SOURCE ? sondaNoDom(fonteSemParada, ROLES_DV, prepPg) : { erro: 'parada na área não encontrada na sonda' };
  checks.push(
    ['MARGEM morde: lateral 12px × 24px vira aviso em paddingEsq, paddingDir e respiroEsq', ['pagina.paddingEsq', 'pagina.paddingDir', 'pagina.respiroEsq'].every((c) => rPgMorde.some((r) => r.campo === c && r.veredito === 'DIVERGE (a classificar)'))],
    ['MARGEM: aviso, nunca bug', compare(comPg(pg({ paddingEsq: 12 })), comPg(pg())).bugs === 0],
    ['MARGEM morde: max-width diferente vira aviso', rPgMax.some((r) => r.campo === 'pagina.maxWidth')],
    ['MARGEM fronteira: Δ2px acusa', rPgDois.some((r) => r.campo === 'pagina.paddingEsq')],
    ['MARGEM: CONTROLE -- Δ0,5px (na banda) não acusa', !rPgMeio.some((r) => r.veredito !== 'IGUAL')],
    ['MARGEM: CONTROLE -- mesma margem gera só uma linha IGUAL', rPgIgual.length === 1 && rPgIgual[0].veredito === 'IGUAL'],
    ['MARGEM: CONTROLE -- áreas de largura diferente: respiro não se compara (SEM-DADO), padding igual não acusa', rPgLarg.length === 1 && rPgLarg[0].campo === 'pagina.respiro' && rPgLarg[0].veredito === 'SEM-DADO'],
    ['MARGEM: CONTROLE -- snapshots antigos sem o campo não geram linha', rPgSem.length === 0],
    ['MARGEM: um lado só medido → SEM-DADO', rPgUm.length === 1 && rPgUm[0].veredito === 'SEM-DADO'],
    ['SONDA mede a margem: soma de padding até o main, sem o body; 1º max-width' + (sPg.erro ? ' — ' + sPg.erro : ''), !!sPg.pagina && sPg.pagina.paddingEsq === 32 && sPg.pagina.paddingDir === 24 && sPg.pagina.maxWidth === '1200px' && sPg.pagina.area === 'main'],
    ['SONDA: __DD_ROLES.pagina escolhe a área', !!sPgSec.pagina && sPgSec.pagina.paddingEsq === 8],
    ['MARGEM controle de mutação: sem parar na área, o padding do body entra' + (sPgMut.erro ? ' — ' + sPgMut.erro : ''), !sPgMut.erro && !!sPgMut.pagina && sPgMut.pagina.paddingEsq === 37],
  );

  // SNAPSHOT PARA DISCO (correção 7). A sonda embrulhada roda inteira no jsdom; o download é
  // interceptado (Blob, createObjectURL e o click do <a>), o texto capturado vai para um arquivo
  // e o --recibo confere esse arquivo contra o recibo que a sonda devolveu.
  const capt = {};
  const prepDownload = (w) => {
    w.Blob = class { constructor(partes) { capt.texto = partes.join(''); } };
    w.URL.createObjectURL = () => 'blob:teste';
    w.HTMLAnchorElement.prototype.click = function () { capt.nome = this.download; capt.href = this.href; };
  };
  const recibo = sondaNoDom(probeSalvar('prod da devolução'), ROLES_DV, prepDownload);
  const dirRec = mkdtempSync(join(tmpdir(), 'dd-recibo-'));
  const fRec = join(dirRec, 'prod.json');
  if (typeof capt.texto === 'string') writeFileSync(fRec, capt.texto);
  const rcRecOk = cli(['--recibo', fRec, '--esperado', String(recibo.fnv)]).status;
  const fRecVelho = join(dirRec, 'prod (1).json');
  writeFileSync(fRecVelho, (capt.texto || '{}').replace('"theme":', '"theme" :'));
  const rcRecVelho = cli(['--recibo', fRecVelho, '--esperado', String(recibo.fnv)]).status;
  const fRecLixo = join(dirRec, 'lixo.json'); writeFileSync(fRecLixo, '{ isto não é json');
  const rcRecLixo = cli(['--recibo', fRecLixo, '--esperado', String(recibo.fnv)]).status;
  const rcRecSemArq = cli(['--recibo', join(dirRec, 'nao-existe.json')]).status;
  const snapGravado = (() => { try { return JSON.parse(capt.texto); } catch { return null; } })();
  checks.push(
    ['DISCO: a sonda embrulhada mede e devolve só o recibo (nome, caracteres, fnv)' + (recibo.erro ? ' — ' + recibo.erro : ''), !recibo.erro && recibo.salvo === 'prod-da-devolu--o.json' && typeof recibo.caracteres === 'number' && /^[0-9a-f]{8}$/.test(recibo.fnv)],
    ['DISCO: o arquivo gravado é o snapshot inteiro (roles + saude + tema), não o recibo', !!snapGravado && !!snapGravado.roles && !!snapGravado.saude && 'tema' in snapGravado && capt.nome === recibo.salvo],
    ['DISCO: o fnv do navegador bate com o do node sobre o mesmo texto', typeof capt.texto === 'string' && fnv1a(capt.texto) === recibo.fnv && capt.texto.length === recibo.caracteres],
    ['BITE CLI recibo: arquivo gravado + --esperado do recibo → exit 0', rcRecOk === 0],
    ['BITE CLI recibo morde: arquivo diferente (download antigo, "(1).json") → exit 1', rcRecVelho === 1],
    ['BITE CLI recibo: arquivo que não é JSON → exit 2 (não medi)', rcRecLixo === 2],
    ['BITE CLI recibo: arquivo que não existe → exit 2', rcRecSemArq === 2],
    ['DISCO: o snapshot gravado passa no --compare como qualquer outro', !!snapGravado && Array.isArray(compare(snapGravado, snapGravado).rows)],
  );
  try { rmSync(dirRec, { recursive: true, force: true }); } catch { /* best-effort */ }

  // SNAPSHOT EM PARTES (2026-11-30). A sonda embrulhada e as N chamadas de --parte rodam na MESMA
  // janela do jsdom (como as chamadas seguidas do javascript_tool na mesma aba). Cada parte é
  // gravada como a ferramenta a devolve — JSON.stringify da string — e o --juntar é chamado de fora.
  const NOME_P = 'prod da devolução';
  const fonteP = '[' + probePartes(NOME_P, 500) + ',' + Array.from({ length: 80 }, (_, i) => probeParte(NOME_P, i)).join(',') + ']';
  const saidaP = sondaNoDom(fonteP, ROLES_DV);
  const recP = Array.isArray(saidaP) ? saidaP[0] : null;
  const partesP = recP ? saidaP.slice(1, 1 + recP.partes) : [];
  const depoisP = recP ? saidaP[1 + recP.partes] : null;
  const dirP = mkdtempSync(join(tmpdir(), 'dd-partes-'));
  const arqsP = partesP.map((t, i) => { const f = join(dirP, 'p' + i + '.txt'); writeFileSync(f, JSON.stringify(t) + '\n'); return f; });
  const fpP = recP ? recP.fnvPartes.join(',') : '';
  const juntar = (saida, arqs, extra) => cli(['--juntar', join(dirP, saida), ...arqs, '--esperado', String(recP && recP.fnv), ...(extra || [])]);
  const jOk = juntar('ok.json', arqsP, ['--fnv-partes', fpP]);
  const textoOk = (() => { try { return readFileSync(join(dirP, 'ok.json'), 'utf8'); } catch { return null; } })();
  // Corrompe a parte 0 SEM quebrar o JSON (um espaço depois do primeiro '{'): só o fnv pega.
  const fCorr = join(dirP, 'p0-corr.txt');
  if (partesP.length) writeFileSync(fCorr, JSON.stringify(partesP[0].replace('{', '{ ')));
  const arqsCorr = [fCorr, ...arqsP.slice(1)];
  const jCorrParte = juntar('corr1.json', arqsCorr, ['--fnv-partes', fpP]);
  const jCorrTodo = juntar('corr2.json', arqsCorr);
  const jFalta = juntar('falta.json', arqsP.slice(0, -1));
  const fObj = join(dirP, 'obj.txt'); writeFileSync(fObj, JSON.stringify({ erro: 'nada guardado' }));
  const jObj = juntar('obj.json', [fObj, ...arqsP.slice(1)]);
  const jSemEsp = cli(['--juntar', join(dirP, 'sem.json'), ...arqsP]);
  // MUTANTE: a conferência do TODO trocada por false. A parte corrompida, sem --fnv-partes, tem
  // que passar no mutante — senão o assert de cima não estava medindo essa conferência.
  const ALVO_J = 'if (total.fnv !== esp' + ') {';
  const fonteJ = readFileSync(EU, 'utf8');
  const sbJ = mkdtempSync(join(tmpdir(), 'dd-juntar-'));
  writeFileSync(join(sbJ, 'design-diff.mjs'), fonteJ.replace(ALVO_J, 'if (false) {'));
  copyFileSync(join(dirname(EU), 'style-fingerprint.mjs'), join(sbJ, 'style-fingerprint.mjs'));
  const jMut = spawnSync(process.execPath, [join(sbJ, 'design-diff.mjs'), '--juntar', join(dirP, 'mut.json'), ...arqsCorr, '--esperado', String(recP && recP.fnv)], { encoding: 'utf8' });
  checks.push(
    ['PARTES: a sonda guarda na aba e devolve recibo com fnv do todo e de cada parte' + (saidaP && saidaP.erro ? ' — ' + saidaP.erro : ''), !!recP && recP.partes >= 2 && recP.fnvPartes.length === recP.partes && /^[0-9a-f]{8}$/.test(recP.fnv) && recP.nome === 'prod-da-devolu--o'],
    ['PARTES: cada --parte devolve string e a seguinte à última devolve erro', partesP.length > 0 && partesP.every((t) => typeof t === 'string') && !!depoisP && typeof depoisP.erro === 'string'],
    ['PARTES: as partes juntas são o snapshot inteiro (fnv do navegador = fnv do node)', partesP.join('').length === (recP && recP.caracteres) && fnv1a(partesP.join('')) === (recP && recP.fnv)],
    ['BITE CLI juntar: partes como a ferramenta devolve + recibo → exit 0 e arquivo = snapshot', jOk.status === 0 && textoOk != null && fnv1a(textoOk) === (recP && recP.fnv) && !!JSON.parse(textoOk).roles],
    ['BITE CLI juntar morde: parte alterada (JSON ainda válido) → exit 1 nomeando a parte 0', jCorrParte.status === 1 && /parte 0/.test(String(jCorrParte.stderr)) && !existsSync(join(dirP, 'corr1.json'))],
    ['BITE CLI juntar morde: sem --fnv-partes, o fnv do todo pega a parte alterada → exit 1', jCorrTodo.status === 1 && !existsSync(join(dirP, 'corr2.json'))],
    ['BITE CLI juntar morde: parte faltando → exit 1', jFalta.status === 1],
    ['BITE CLI juntar: parte que é o objeto de erro, não string → exit 2 (não medi)', jObj.status === 2],
    ['BITE CLI juntar: sem --esperado → exit 2 (sem prova não grava)', jSemEsp.status === 2 && !existsSync(join(dirP, 'sem.json'))],
    ['MUTANTE CLI juntar: o alvo existe UMA vez e, sem a conferência do todo, a parte alterada passa', fonteJ.split(ALVO_J).length === 2 && jMut.status === 0],
  );
  try { rmSync(dirP, { recursive: true, force: true }); rmSync(sbJ, { recursive: true, force: true }); } catch { /* best-effort */ }



  let ok = true;
  for (const [label, pass] of checks) { console.log(`  [${pass ? 'PASS' : 'FAIL'}] ${label}`); if (!pass) ok = false; }
  console.log(ok ? '\nSELFTEST OK — mede o que o olho perdeu em 07/07 (D8 align + D2 overflow + D6 dark), enumera o SHELL que máquina nenhuma media.' : '\nSELFTEST FALHOU');
  process.exit(ok ? 0 : 1);
}

/* --- CANARIO DA SONDA -------------------------------------------------------
 * "Tudo verde" e indistinguivel de "eu nao estou medindo nada". Este comando
 * separa os dois, e existe porque a separacao custava um SEGUNDO SERVIDOR: pra
 * provar que a regua morde, a sessao subia um render propositalmente quebrado.
 * Caro e desnecessario -- a diferenca conhecida pode ser INJETADA no snapshot.
 *
 * COBRE DOIS MODOS DE FALHA, e os dois ja aconteceram aqui:
 *   F2 a sonda RODOU e nao mediu nada (roles que nao casam o DOM). O snapshot sai
 *      com os campos nulos, o comparador diz SEM-DADO em tudo e o veredito e
 *      exit 0 -- verde que so prova que os dois lados estao igualmente vazios.
 *   F3 o comparador ficou CEGO a diferenca real (banda larga demais, campo que
 *      deixou de ser lido, dimensao que parou de ser emitida).
 *
 * NAO cobre F1 (o comparador quebrado no caminho verde, o defeito de #7224): ali
 * o esperado do canario JA e exit 1, e o crash se esconde dentro. Quem cobre F1 e
 * o --selftest, que nomeia os asserts que caem. Os dois sao complementares e e por
 * isso que a receita tem dois comandos, nao um.
 *
 * O DELTA sai da banda declarada (TOLERANCIAS), nunca de um numero escolhido a mao:
 * se a banda de titulo for afrouxada um dia, o canario continua garantindo
 * divergencia em vez de virar falso-negativo silencioso.
 *
 * `cmp` e injetavel SO pro selftest conseguir simular um comparador cego; em
 * producao e sempre o `compare` deste modulo.
 */
export function canarioDaSonda(snap, cmp = compare) {
  const roles = (snap && snap.roles) || {};
  const banda = (TOLERANCIAS.tituloPx && TOLERANCIAS.tituloPx.valor) || 1;
  const delta = banda + 10;
  // Ordem de preferencia: o titulo e o campo que TODA tela tem. O valor do KPI e o
  // fallback pra tela sem titulo semantico.
  // Cada candidato traz o PROPRIO mutador, porque o alvo nem sempre e numero -- e
  // porque o campo tem de ser um que o comparador REALMENTE compare. Medido em
  // 2026-09-17: mutar `kpi.items[0].valueFontPx` de 18 pra 29 NAO produz divergencia
  // nenhuma (o comparador nao le esse campo), entao ele seria um canario que acusa
  // cegueira onde nao ha -- falso-positivo por construcao. O alinhamento do KPI, ao
  // contrario, cai na D8 -- e e o canario historico: foi center x left que o [W]
  // pegou no olho em 07/07, quando a comparacao era por screenshot.
  const candidatos = [
    { nome: 'title.fontPx', derivaDaBanda: true,
      ler: (r) => (r.title || {}).fontPx,
      vale: (v) => typeof v === 'number',
      mutar: (v) => v + delta,
      escrever: (r, v) => { r.title.fontPx = v; } },
    { nome: 'kpi.items[0].textAlign', derivaDaBanda: false,
      ler: (r) => (((r.kpi || {}).items || [])[0] || {}).textAlign,
      vale: (v) => typeof v === 'string' && v.length > 0,
      mutar: (v) => (v === 'center' ? 'left' : 'center'),
      escrever: (r, v) => { r.kpi.items[0].textAlign = v; } },
  ];
  const alvo = candidatos.find((c) => c.vale(c.ler(roles)));
  if (!alvo) {
    return { ok: false, codigo: 2, campo: null,
      motivo: 'F2 -- a sonda nao mediu NENHUM dos campos que servem de canario (' + candidatos.map((c) => c.nome).join(' nem ') + ').'
        + ' O snapshot nao serve de base: confira os seletores de window.__DD_ROLES contra o DOM real.' };
  }
  const de = alvo.ler(roles);
  const para = alvo.mutar(de);
  const mutado = JSON.parse(JSON.stringify(snap));
  alvo.escrever(mutado.roles, para);
  const r = cmp(snap, mutado);
  if (!r || !(r.bugs > 0)) {
    return { ok: false, codigo: 1, campo: alvo.nome, de, para, bugs: (r && r.bugs) || 0,
      motivo: 'F3 -- mutei ' + alvo.nome + ' de ' + de + ' para ' + para + ' e o comparador NAO acusou.'
        + ' A regua esta cega: qualquer "0 divergencias" medido com ela nao vale.' };
  }
  return { ok: true, codigo: 0, campo: alvo.nome, de, para, bugs: r.bugs,
    motivo: 'a regua morde: ' + alvo.nome + ' ' + de + ' -> ' + para + ' foi acusado (' + r.bugs + ' bug(s)).' };
}

function runCanario(argv) {
  const caminho = argv[argv.indexOf('--canario') + 1];
  if (!caminho || caminho.startsWith('--')) { console.error('uso: --canario <snapshot.json>'); process.exit(2); }
  let snap;
  try { snap = JSON.parse(readFileSync(caminho, 'utf8')); }
  catch (e) { console.error('  CANARIO: nao consegui ler ' + caminho + ' (' + e.message + ')'); process.exit(2); }
  const r = canarioDaSonda(snap);
  console.log('\n  CANARIO DA SONDA -- ' + caminho);
  console.log((r.ok ? '  OK -- ' : '  FALHOU -- ') + r.motivo + '\n');
  process.exit(r.codigo);
}

/* SNAPSHOT DA PRODUÇÃO PARA DISCO (correção 7, 2026-11-30 · ticket #11557).
 * A sonda roda via javascript_tool e devolvia o snapshot para a CONVERSA; para chegar ao
 * --compare ele tinha de ser transcrito para um arquivo — até 20 mil caracteres de assinatura,
 * fora o resto. Transcrever é proibido (§5 2026-08-11) e, aqui, também é onde o dado se perde.
 * Agora:
 *   1. `--probe --salvar <nome>` imprime a sonda embrulhada: ela mede, grava `<nome>.json` pelo
 *      download do próprio navegador e devolve só um RECIBO curto (nome, nº de caracteres e
 *      FNV-1a 32 bits do texto gravado).
 *   2. `--recibo <arquivo> --esperado <fnv>` confere o arquivo em disco contra o recibo: sai 0
 *      quando é o mesmo texto, 1 quando não é (download antigo, "nome (1).json", transcrição),
 *      2 quando nem é JSON legível.
 * FNV não é criptográfico e não precisa ser: a pergunta é "este arquivo é o que a sonda gravou?",
 * não "alguém forjou?". E o mesmo laço roda nos dois lados — o do navegador está no embrulho. */
export function fnv1a(s) {
  let h = 0x811c9dc5;
  for (let i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 0x01000193) >>> 0; }
  return h.toString(16).padStart(8, '0');
}
export function probeSalvar(nome) {
  const seguro = (String(nome || '').replace(/\.json$/i, '').replace(/[^A-Za-z0-9._-]/g, '-')) || 'snapshot';
  return `(() => {
  const snap = ${PROBE_SOURCE};
  const txt = JSON.stringify(snap);
  let h = 0x811c9dc5;
  for (let i = 0; i < txt.length; i++) { h ^= txt.charCodeAt(i); h = Math.imul(h, 0x01000193) >>> 0; }
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([txt], { type: 'application/json' }));
  a.download = ${JSON.stringify(seguro + '.json')};
  document.body.appendChild(a); a.click(); a.remove();
  return { salvo: a.download, caracteres: txt.length, fnv: h.toString(16).padStart(8, '0'), url: snap.url, theme: snap.theme };
})()`;
}
/* SNAPSHOT EM PARTES PELO RESULTADO DA FERRAMENTA (2026-11-30). O --salvar grava por DOWNLOAD,
 * e medido na sessão do ticket #11557 nenhum dos dois navegadores deixa o arquivo onde o node lê:
 * o Chrome conectado roda em OUTRO computador (o download cai lá, e ele não alcança o localhost
 * daqui), e o navegador do app não grava download em disco. O único canal que os DOIS têm de volta
 * para esta máquina é o próprio resultado do javascript_tool. Então:
 *   1. `--probe --partes <nome>` mede, guarda o texto do snapshot em window.__DD_PARTES[nome],
 *      fatiado, e devolve só o recibo (caracteres, fnv do todo e fnv de cada parte).
 *   2. `--parte <nome> <i>` devolve a parte i como STRING. A ferramenta a serializa como string
 *      JSON (com aspas e escapes): grave essa saída no arquivo EXATAMENTE como veio, sem desfazer
 *      escape nenhum — o --juntar faz o JSON.parse.
 *   3. `--juntar <saida.json> <partes...> --esperado <fnv>` confere cada parte (--fnv-partes) e o
 *      todo, e só então grava <saida.json>. Parte errada sai 1 dizendo QUAL — refaz só ela.
 * Isso continua sendo escrita pelo agente, e é por isso que tudo passa pelo fnv: o recibo é
 * calculado no navegador sobre o texto original, e nenhuma transcrição errada chega ao --compare.
 * Não exige servidor local, rede, CORS nem download. */
const nomeSeguro = (nome) => (String(nome || '').replace(/\.json$/i, '').replace(/[^A-Za-z0-9._-]/g, '-')) || 'snapshot';
export function probePartes(nome, tam) {
  const chave = JSON.stringify(nomeSeguro(nome));
  const t = Math.max(200, Math.min(20000, Math.floor(Number(tam)) || 6000));
  return `(() => {
  const snap = ${PROBE_SOURCE};
  const txt = JSON.stringify(snap);
  const fnv = (s) => { let h = 0x811c9dc5; for (let i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 0x01000193) >>> 0; } return h.toString(16).padStart(8, '0'); };
  const partes = [];
  for (let i = 0; i < txt.length; i += ${t}) partes.push(txt.slice(i, i + ${t}));
  window.__DD_PARTES = window.__DD_PARTES || {};
  window.__DD_PARTES[${chave}] = partes;
  return { nome: ${chave}, caracteres: txt.length, fnv: fnv(txt), partes: partes.length, fnvPartes: partes.map(fnv), url: snap.url, theme: snap.theme };
})()`;
}
export function probeParte(nome, i) {
  const chave = JSON.stringify(nomeSeguro(nome));
  const n = Math.floor(Number(i));
  return `(() => {
  const p = (window.__DD_PARTES || {})[${chave}];
  if (!p) return { erro: 'nada guardado para ' + ${chave} + ' nesta aba: rode --probe --partes de novo (a página foi recarregada?)' };
  if (!(${n} >= 0 && ${n} < p.length)) return { erro: 'parte ${n} não existe: são ' + p.length };
  return p[${n}];
})()`;
}
function runJuntar(argv) {
  const k = argv.indexOf('--juntar');
  const pos = [];
  for (let j = k + 1; j < argv.length && !argv[j].startsWith('--'); j++) pos.push(argv[j]);
  const [saida, ...arqs] = pos;
  const ie = argv.indexOf('--esperado');
  const esp = ie >= 0 ? String(argv[ie + 1] || '').toLowerCase() : '';
  if (!saida || !arqs.length) { console.error('uso: --juntar <saida.json> <parte0> <parte1> ... --esperado <fnv> [--fnv-partes a,b,...]'); process.exit(2); }
  if (!/^[0-9a-f]{8}$/.test(esp)) { console.error('  ⛔ NÃO MEDI — sem --esperado <fnv do recibo> não há como provar que o texto é o que a sonda mediu'); process.exit(2); }
  const ifp = argv.indexOf('--fnv-partes');
  const fnvPartes = ifp >= 0 ? String(argv[ifp + 1] || '').toLowerCase().split(',').filter(Boolean) : null;
  if (fnvPartes && fnvPartes.length !== arqs.length) {
    console.error(`  ⛔ o recibo tem ${fnvPartes.length} parte(s) e chegaram ${arqs.length} arquivo(s)`);
    process.exit(1);
  }
  const textos = [];
  for (const [j, arq] of arqs.entries()) {
    let v;
    try { v = JSON.parse(readFileSync(arq, 'utf8')); } catch (e) { console.error(`  ⛔ NÃO MEDI — parte ${j} (${arq}) não é a string JSON que a ferramenta devolveu (${e.message})`); process.exit(2); }
    if (typeof v !== 'string') { console.error(`  ⛔ NÃO MEDI — parte ${j} (${arq}) não é string${v && v.erro ? ': ' + v.erro : ''}`); process.exit(2); }
    if (fnvPartes && fnv1a(v) !== fnvPartes[j]) { console.error(`  ⛔ parte ${j} (${arq}) NÃO confere com o recibo (fnv ${fnv1a(v)} ≠ ${fnvPartes[j]}): peça a parte ${j} de novo e regrave`); process.exit(1); }
    textos.push(v);
  }
  const txt = textos.join('');
  const total = { caracteres: txt.length, fnv: fnv1a(txt) };
  if (total.fnv !== esp) { console.error(`  ⛔ o texto juntado NÃO é o snapshot que a sonda mediu (fnv ${total.fnv} ≠ ${esp}): parte faltando, fora de ordem ou alterada. Use --fnv-partes para achar qual.`); process.exit(1); }
  try { JSON.parse(txt); } catch (e) { console.error(`  ⛔ o texto confere com o fnv mas não é JSON (${e.message})`); process.exit(1); }
  writeFileSync(saida, txt);
  console.log(JSON.stringify({ arquivo: saida, ...total }));
  console.log('  ✓ confere com o recibo da sonda — pronto para o --compare');
  process.exit(0);
}
function runRecibo(argv) {
  const arq = argv[argv.indexOf('--recibo') + 1];
  if (!arq || arq.startsWith('--')) { console.error('uso: --recibo <arquivo.json> [--esperado <fnv>]'); process.exit(2); }
  let txt;
  try { txt = readFileSync(arq, 'utf8'); } catch (e) { console.error(`  ⛔ NÃO MEDI — não consegui ler ${arq} (${e.message})`); process.exit(2); }
  try { JSON.parse(txt); } catch (e) { console.error(`  ⛔ NÃO MEDI — ${arq} não é JSON legível (${e.message})`); process.exit(2); }
  const r = { arquivo: arq, caracteres: txt.length, fnv: fnv1a(txt) };
  console.log(JSON.stringify(r));
  const i = argv.indexOf('--esperado');
  if (i >= 0) {
    const esp = String(argv[i + 1] || '').toLowerCase();
    if (r.fnv !== esp) {
      console.error(`  ⛔ o arquivo em disco NÃO é o snapshot que a sonda gravou (fnv ${r.fnv} ≠ ${esp}). Download antigo, "nome (1).json" ou transcrição: use o arquivo do recibo.`);
      process.exit(1);
    }
    console.log('  ✓ confere com o recibo da sonda');
  }
  process.exit(0);
}

/**
 * --min (2026-12-01): a sonda tem ~37 KB e era colada inteira em cada lado, duas vezes por
 * medição. Minificada pelo esbuild do projeto fica com ~12 KB e o MESMO comportamento. Sem
 * esbuild instalado, sai 2 ("não minifiquei") em vez de entregar a sonda inteira calada.
 */
export function minificarSonda(js) {
  let esbuild;
  try { esbuild = createRequire(import.meta.url)('esbuild'); } catch { return null; }
  return esbuild.transformSync(js, { minify: true }).code;
}

const argv = process.argv.slice(2);
if (argv.includes('--probe') && argv.includes('--min')) {
  const original = console.log;
  console.log = (txt) => {
    const m = minificarSonda(String(txt));
    if (m === null) { console.error('NÃO MINIFIQUEI: esbuild ausente — rode npm ci, ou use --probe sem --min'); process.exit(2); }
    original(m);
  };
}
if (argv.includes('--selftest')) selftest();
else if (argv.includes('--probe') && argv.includes('--salvar')) {
  const nome = argv[argv.indexOf('--salvar') + 1];
  if (!nome || nome.startsWith('--')) { console.error('uso: --probe --salvar <nome>   (ex.: --salvar prod)'); process.exit(2); }
  console.log(probeSalvar(nome));
}
else if (argv.includes('--probe') && argv.includes('--partes')) {
  const nome = argv[argv.indexOf('--partes') + 1];
  if (!nome || nome.startsWith('--')) { console.error('uso: --probe --partes <nome> [--tam 6000]'); process.exit(2); }
  const it = argv.indexOf('--tam');
  console.log(probePartes(nome, it >= 0 ? argv[it + 1] : undefined));
}
else if (argv.includes('--probe')) console.log(PROBE_SOURCE);
else if (argv.includes('--parte')) {
  const k = argv.indexOf('--parte'), nome = argv[k + 1], i = argv[k + 2];
  if (!nome || nome.startsWith('--') || !/^[0-9]+$/.test(String(i || ''))) { console.error('uso: --parte <nome> <i>'); process.exit(2); }
  console.log(probeParte(nome, i));
}
else if (argv.includes('--juntar')) runJuntar(argv);
else if (argv.includes('--recibo')) runRecibo(argv);
else if (argv.includes('--shell-roles')) {
  console.log('// cole no console de CADA lado ANTES de injetar a sonda (--probe).');
  console.log('// Mapa MEDIDO em 2026-08-28 — ponto de partida, não lei: seletor muda com o DOM.');
  console.log('// Confira `presenca` no relatório: papel que não casa elemento visível sai SEM-DADO.');
  for (const lado of ['prod', 'design']) {
    console.log(`\n/* ${lado.toUpperCase()} */`);
    console.log('window.__SB_ROLES = ' + JSON.stringify(SB_ROLES_SUGERIDO[lado], null, 2) + ';');
  }
}
else if (argv.includes('--canario')) runCanario(argv);
else if (argv.includes('--compare')) runCompare(argv);
else { console.error('uso: --probe [--salvar <nome> | --partes <nome> [--tam N]] | --parte <nome> <i> | --juntar <saida.json> <partes...> --esperado <fnv> [--fnv-partes a,b] | --recibo <arq.json> [--esperado <fnv>] | --shell-roles | --compare <prod.json> <design.json> [--check|--check-shell|--check-drawer|--json|--declarado <f.json>] | --canario <snap.json> | --selftest'); process.exit(2); }
