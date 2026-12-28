#!/usr/bin/env node
// @ts-check
/**
 * sec5-derive.mjs — o §5 do `memory/proibicoes.md` passa a ser DERIVADO.
 *
 * ── O PROBLEMA (medido 2026-08-11, não estimado) ────────────────────────────────────
 * `CLAUDE.md:76` faz `@memory/proibicoes.md` → o arquivo INTEIRO entra em TODA sessão.
 * Os corpos das lápides §5 somavam **349.215 chars = 83,9% do arquivo**, crescendo
 * **1,55 lápide/dia** há 67 dias, com `teto_declarado: null` (medida do `lapide-recheck`).
 * O próprio `lapide-recheck.mjs:209` já registrava "~106k tokens em TODA sessão".
 *
 * ── A SEPARAÇÃO (por que ESTA linha, e não outra) ───────────────────────────────────
 * Medido no corpus real: o campo **"O limite"** — a regra positiva, o que NÃO fazer — é
 * **22,5%** dos corpos (78.558 chars); o resto (o que foi tentado · por que caiu ·
 * evidência · recibos) é **77,5%** (270.657 chars). O limite é a parte que PREVINE; o
 * resto é arqueologia, valiosa quando alguém investiga e dispensável em toda sessão.
 * Extração é mecânica: 103 das 105 entradas têm o campo, em 3 formatos consistentes.
 *
 * ── POR QUE DERIVADO, E NÃO "DOIS LUGARES PRA ESCREVER" ─────────────────────────────
 * Espelhar à mão o limite em dois arquivos garante drift no primeiro esquecimento
 * (ADR 0256: *derivado+enforçado sobrevive; escrito+lembrado apodrece*). Então:
 *   FONTE   = memory/licoes-rejeitadas.md  (lápides COMPLETAS, append-only Tier 0)
 *   DERIVADO= região §5 de memory/proibicoes.md (headers + só o bloco "O limite")
 * Escreve-se num lugar só. `--check` no CI impede o derivado de drifar da fonte.
 *
 * ── O QUE ESTE SCRIPT NÃO É (as lápides §5 que ele poderia virar, e não vira) ────────
 *   • NÃO apaga lápide: `--migrate` MOVE o corpo integral pra fonte; nada é perdido, e
 *     o git preserva a origem. Append-only Tier 0 continua valendo NA FONTE.
 *   • NÃO é presence-gate: `--check` compara o TEXTO derivado byte a byte contra o que
 *     está no arquivo — não checa "campo presente / seção não-vazia" (§5 07-01/07-09/07-16).
 *   • NÃO é campo auto-declarado: nada de `verificado_em`/`gerado_em` que o agente escreve
 *     pra silenciar alarme (§5 07-01/07-09). Re-deriva da fonte a cada corrida.
 *   • NÃO agrega nota nem conta "cobertura": o §5 não tem métrica de qualidade aqui.
 *
 * ── O FLUXO NORMAL DE MERGE (leia antes de rodar --write) ───────────────────────────
 * Quem não souber do split vai escrever a lápide no §5 — o lugar que conhece. O merge
 * ACEITA sem conflito (os hunks não se tocam) e o `--write` seguinte APAGARIA a lápide
 * alheia, porque regenera da fonte. Aconteceu no 1º merge real (2026-08-11, #5615).
 * Por isso o `--check` nomeia as órfãs e PROÍBE o --write direto. Receita:
 *     --check      → acusa "existe no §5 e não na fonte"
 *     --absorver   → move as órfãs pra fonte, preservando a posição
 *     --write      → só então regenera
 *
 * USO (raiz do repo):
 *   node scripts/governance/sec5-derive.mjs --check     # CI: derivado == fonte? (exit 1 se drift)
 *   node scripts/governance/sec5-derive.mjs --absorver  # lápide escrita no §5 → move pra fonte
 *   node scripts/governance/sec5-derive.mjs --write     # regrava o §5 derivado
 *   node scripts/governance/sec5-derive.mjs --audit     # diagnóstico: bullets de limite != 1
 *   node scripts/governance/sec5-derive.mjs --migrate   # one-shot: extrai a fonte do §5 atual
 *   node scripts/governance/sec5-derive.mjs --secao <nome>  # imprime UMA seção do proibicoes.md
 *   node scripts/governance/sec5-derive.mjs --selftest
 *
 * ── REGRAS POR PASTA (ADR 0512) ─────────────────────────────────────────────────────
 * O `CLAUDE.md` deixou de importar o `proibicoes-essencial.md`. Cada seção do
 * `proibicoes.md` fora do §5 tem um destino em `SECOES`: ou vira `.claude/rules/
 * proibicoes-<nome>.md` (texto literal, abre ao tocar a pasta), ou fica sob demanda,
 * nomeada no índice do `CLAUDE.md`. Seção sem destino reprova o `--check`: é o que
 * impede uma regra nova de nascer sem ninguém a carregar.
 */
import { readFileSync, writeFileSync, existsSync, readdirSync } from 'node:fs';
import { resolve, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const REPO_ROOT = process.env.SEC5_ROOT
  ? resolve(process.env.SEC5_ROOT)
  : resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');

const PROIBICOES = join(REPO_ROOT, 'memory', 'proibicoes.md');
const FONTE = join(REPO_ROOT, 'memory', 'licoes-rejeitadas.md');
const ESSENCIAL = join(REPO_ROOT, 'memory', 'proibicoes-essencial.md');
const RULES_DIR = join(REPO_ROOT, '.claude', 'rules');
const CLAUDE_MD = join(REPO_ROOT, 'CLAUDE.md');
const NL = String.fromCharCode(10);

const PHP = ['Modules/**/*.php', 'app/**/*.php'];
const TELA = ['resources/js/Pages/**', 'Modules/**/Resources/js/**'];

/**
 * Destino de cada seção `## ` do proibicoes.md fora do §5 (ADR 0512).
 *   paths  → gera `.claude/rules/proibicoes-<nome>.md`, que abre ao tocar esses arquivos.
 *   rule   → já existe rule escrita à mão com o essencial da seção; não duplica.
 *   nenhum → sob demanda: `--secao <nome>`.
 * Todo `nome` tem de aparecer no índice do CLAUDE.md.
 */
export const SECOES = [
  { nome: 'regra-zero', re: /^## REGRA ZERO/ },
  { nome: 'registra', re: /^## REGRA PRIMÁRIA/, paths: [...PHP, '**/Database/Migrations/*.php', 'database/migrations/**'] },
  { nome: 'valor-estoque', re: /^## REGRA MESTRE/, rule: 'calculo-valor-estoque.md' },
  { nome: 'precedencia', re: /^## REGRA DE PRECEDÊNCIA/, paths: [...TELA, '**/*.charter.md', '**/*.casos.md', 'memory/requisitos/**/SPEC.md'] },
  { nome: 'ambiente', re: /^## Ambiente/, paths: ['scripts/infra/**', '.github/workflows/**', 'composer.json', 'config/mcp.php', '**/*.ps1'] },
  { nome: 'codigo', re: /^## Código/, paths: [...PHP, 'database/migrations/**'] },
  { nome: 'gap-hostinger', re: /^## Tier 0 gaps/ },
  { nome: 'design-cowork', re: /^## Design System \/ Pacote Cowork/, paths: ['resources/css/**', 'prototipo-ui/**'] },
  { nome: 'memoria', re: /^## Memória\/governança/, paths: ['memory/**', '.claude/rules/**', '.claude/skills/**'] },
  { nome: 'comportamento', re: /^## Comportamento Claude/ },
  { nome: 'mwart', re: /^## Processo MWART/, paths: [...TELA, 'resources/views/**'] },
  { nome: 'multi-tenant', re: /^## Multi-tenant Tier 0/, paths: [...PHP, '**/Database/Migrations/*.php', 'database/migrations/**'] },
  { nome: 'fsm', re: /^## FSM Pipeline/, paths: ['app/Domain/Fsm/**', 'app/Transaction.php', 'database/seeders/Fsm*', 'Modules/{Repair,OficinaAuto,ComunicacaoVisual,NfeBrasil,Producao}/**/*.php', 'resources/js/Pages/Sells/**'] },
  { nome: 'claim', re: /^## Claim sem evidência/, paths: ['.htaccess', 'public/.htaccess', 'app/Http/Middleware/**', 'app/Http/Kernel.php', 'app/Providers/**', 'routes/**', 'Modules/**/Routes/**', 'bootstrap/app.php', ...TELA] },
  { nome: 'sempre', re: /^## Sempre fazer/, paths: [...PHP, 'scripts/governance/**', '.claude/hooks/**'] },
];

/** Seções `## ` do proibicoes.md, sem o §5. @returns {{ head: string, texto: string }[]} */
export function secoesForaDoSec5(proibicoesTexto) {
  const linhas = proibicoesTexto.split(NL);
  const out = [];
  for (let i = 0; i < linhas.length; i++) {
    if (!/^## /.test(linhas[i])) continue;
    let e = i + 1;
    while (e < linhas.length && !/^## /.test(linhas[e])) e++;
    if (!/^##\s+Ideias avaliadas e DESCARTADAS/i.test(linhas[i])) out.push({ head: linhas[i], texto: linhas.slice(i, e).join(NL).trim() });
    i = e - 1;
  }
  return out;
}

/** Link relativo a `memory/` → relativo a `.claude/rules/`. */
export function relinkar(texto) {
  return texto.replace(/\]\((?!https?:|#|\/)([^)\s]+)\)/g, (_, alvo) => {
    const raiz = join('memory', alvo).split('\\').join('/');
    return raiz.startsWith('.claude/rules/') ? `](${raiz.slice('.claude/rules/'.length)})`
      : raiz.startsWith('.claude/') ? `](../${raiz.slice('.claude/'.length)})` : `](../../${raiz})`;
  });
}

/**
 * Monta as rules por pasta e aponta o que ficou sem destino.
 * @returns {{ arquivos: Map<string, string>, erros: string[] }}
 */
export function regrasPorPasta(proibicoesTexto, claudeMd, secoes = SECOES) {
  const arquivos = new Map();
  const erros = [];
  const usadas = new Set();
  for (const s of secoesForaDoSec5(proibicoesTexto)) {
    const d = secoes.filter((x) => x.re.test(s.head));
    if (d.length !== 1) { erros.push(`seção com ${d.length} destinos em SECOES (tem de ser 1): "${s.head.slice(0, 80)}"`); continue; }
    usadas.add(d[0].nome);
    if (!claudeMd.includes('`' + d[0].nome + '`')) erros.push(`seção \`${d[0].nome}\` ausente do índice do CLAUDE.md`);
    if (!d[0].paths) continue;
    arquivos.set(`proibicoes-${d[0].nome}.md`, [
      '---', 'paths:', ...d[0].paths.map((p) => `  - ${JSON.stringify(p)}`), '---', '',
      `<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md (ADR 0512). -->`, '',
      relinkar(s.texto), '',
    ].join(NL));
  }
  for (const x of secoes) if (!usadas.has(x.nome)) erros.push(`destino \`${x.nome}\` não casa com nenhuma seção do proibicoes.md`);
  return { arquivos, erros };
}

const H_SEC5 = /^##\s+Ideias avaliadas e DESCARTADAS/i;
const H_LAPIDE = /^### 20\d\d-\d\d-\d\d/;
const H_LIMITE = /^- \*\*O limite/;
const BULLET_TOPO = /^- \*\*/;

/**
 * Bullet de AVISO do autor — `- **⚠️ …`. Desce junto com "O limite".
 *
 * ── POR QUE (dois defeitos medidos no MESMO dia, 2026-08-26) ──────────────────
 * O recorte original — só "O limite" — assume que toda regra preventiva mora nesse
 * campo. Não mora, e custou duas vezes num dia:
 *
 *  1. Uma sessão irmã declarou a linhagem de uma lápide num blockquote no topo. O
 *     derive não carrega blockquote, o `licoes-code-two-strikes` lê o DERIVADO, e o
 *     CI acusou "lápide sem marcador" sobre uma lápide que TINHA o marcador.
 *  2. O [W] pediu pra trancar duplicação de protótipo. A recusa existia — lápide de
 *     2026-08-17, bullet `⚠️ NÃO virar gate sintático`, com 24 hits e ~5 FP medidos.
 *     Ela não está no `proibicoes.md`: `grep duplicat` dá 2 hits, nenhum do tema.
 *     Nada me barrou, e gastei três adversários pra redescobrir uma decisão tomada.
 *
 * ── POR QUE ESTE PREDICADO, E NÃO "CARREGAR MAIS" ────────────────────────────
 * Carregar o corpo inteiro desfaria a decisão medida que criou este script: os corpos
 * somam 349.215 chars em TODA sessão. O `⚠️` no INÍCIO do bullet é o marcador que o
 * autor escreve quando a frase é uma proibição, não arqueologia — author-declared,
 * como os `RECUR_MARKERS`, e não inferência minha.
 *
 * Custo medido antes de escrever a regra: **41 bullets em 39 de 153 lápides = 26,8 KB
 * = +17,8%** no §5 derivado. Amostra do que passa a descer: *"NÃO vire presence-gate"*,
 * *"a resposta NÃO é índice novo"*, *"o que esta lápide NÃO autoriza"*.
 *
 * O predicado é ESTREITO de propósito: exige o `⚠️` abrindo o rótulo do bullet. Um
 * `⚠️` no meio da prosa não conta — medi as duas formas, e a larga (54 bullets) puxa
 * junto `**Por que caiu:**`, que é arqueologia e é justamente o que fica na fonte.
 */
const H_AVISO = /^- \*\*⚠/;

/**
 * Recorta a região §5 de um texto: [inicio, fim) em índices de linha.
 * Fim = próximo cabeçalho `## ` (nunca `###`), ou EOF.
 * @returns {{ start: number, end: number } | null}
 */
export function regiaoSec5(linhas) {
  const start = linhas.findIndex((l) => H_SEC5.test(l));
  if (start === -1) return null;
  let end = linhas.length;
  for (let i = start + 1; i < linhas.length; i++) {
    if (/^## /.test(linhas[i])) { end = i; break; }
  }
  return { start, end };
}

/**
 * Quebra um bloco de linhas em [preambulo, lapides[]].
 * Lápide = do `### <data>` até o próximo `### <data>` (ou fim).
 * @returns {{ preambulo: string[], lapides: {head: string, body: string[]}[] }}
 */
export function partir(linhas) {
  const preambulo = [];
  const lapides = [];
  let cur = null;
  for (const l of linhas) {
    if (H_LAPIDE.test(l)) { if (cur) lapides.push(cur); cur = { head: l, body: [] }; }
    else if (cur) cur.body.push(l);
    else preambulo.push(l);
  }
  if (cur) lapides.push(cur);
  return { preambulo, lapides };
}

/**
 * Extrai TODOS os blocos "O limite" do corpo: de cada bullet `- **O limite` até o
 * próximo bullet de topo `- **` (exclusivo) ou fim.
 *
 * ⚠️ PLURAL de propósito, e isto foi MEDIDO (2026-08-11, `--audit`): a lápide
 * `2026-08-03` tem DOIS eixos e portanto DOIS limites. A 1a versão deste extrator
 * pegava só o primeiro `findIndex` e comia o segundo — e o invariante de não-perda,
 * que conferia só a 1a linha por lápide, não via. Uma lápide pode ter N limites;
 * quem assume 1 perde regra em silêncio.
 *
 * Devolve [] quando a lápide não tem o campo — 3 casos reais (2 emendas + a tabela
 * de claims refutadas), que por isso caem inteiras no derivado (ver `derivar`).
 * @returns {string[]} linhas de todos os blocos, concatenadas na ordem original
 */
export function extrairLimite(body) {
  const blocos = [];
  for (let i = 0; i < body.length; i++) {
    // "O limite" E os bullets de AVISO do autor (ver H_AVISO). Os dois são regra
    // preventiva; o que fica na fonte é a arqueologia. A ORDEM ORIGINAL é preservada
    // porque o `i` avança linearmente — aviso antes do limite desce antes, e o autor
    // escreveu nessa ordem por alguma razão.
    if (!H_LIMITE.test(body[i]) && !H_AVISO.test(body[i])) continue;
    let e = body.length;
    for (let j = i + 1; j < body.length; j++) if (BULLET_TOPO.test(body[j])) { e = j; break; }
    const bloco = body.slice(i, e);
    while (bloco.length && bloco[bloco.length - 1].trim() === '') bloco.pop();
    blocos.push(bloco);
    i = e - 1;
  }
  return blocos.flatMap((b, i) => (i === 0 ? b : ['', ...b]));
}

/** Só as PRIMEIRAS linhas de cada bloco de limite — chaves do invariante de não-perda. */
export function chavesLimite(body) {
  return body.filter((l) => H_LIMITE.test(l));
}

const AVISO = [
  '',
  '> ⚠️ **Esta seção é DERIVADA — não edite aqui.** A fonte é',
  '> [`memory/licoes-rejeitadas.md`](licoes-rejeitadas.md) (append-only Tier 0), que carrega cada',
  '> lápide COMPLETA: *o que foi tentado · por que caiu · o limite · evidência*. Abaixo fica só o',
  '> **limite** de cada uma — a regra que previne. Mesma ordem, mesmos cabeçalhos: procure lá pelo',
  '> `### <data> — <título>` para o contexto inteiro (é o que você quer ao INVESTIGAR uma lápide;',
  '> o limite basta para NÃO reincidir).',
  '>',
  '> Regerar: `node scripts/governance/sec5-derive.mjs --write` · o CI roda `--check`.',
  '',
];

/** Monta o texto do §5 derivado a partir do texto da FONTE. */
export function derivar(fonteTexto) {
  const { preambulo, lapides } = partir(fonteTexto.split('\n'));
  // o preâmbulo da fonte já traz o cabeçalho `## Ideias avaliadas...` + a doutrina
  const out = [...trimBordas(preambulo), ...AVISO];
  for (const L of lapides) {
    const lim = extrairLimite(L.body);
    out.push(L.head, '');
    // sem campo "O limite" (emendas/tabela): preserva o corpo inteiro — encolher
    // uma entrada que não tem a parte que previne seria perder a própria regra.
    out.push(...(lim.length ? lim : trimBordas(L.body)), '');
  }
  return out.join('\n').replace(/\n{3,}/g, '\n\n').trimEnd() + '\n';
}

function trimBordas(arr) {
  const a = [...arr];
  while (a.length && a[0].trim() === '') a.shift();
  while (a.length && a[a.length - 1].trim() === '') a.pop();
  return a;
}

/**
 * Versão de BOOT do proibicoes.md (ADR 0492): o arquivo inteiro com a região §5
 * trocada pelo preâmbulo + um ÍNDICE de uma linha por lápide (data — título).
 * Desde a ADR 0512 o `CLAUDE.md` não importa mais este arquivo: manda procurar o tema nele; o §5 com os limites segue em proibicoes.md e as
 * lápides completas em licoes-rejeitadas.md. O índice usa bullets, nunca `### 20xx`,
 * pra nenhum parser de lápide enxergar entradas aqui.
 */
export function essencial(proibicoesTexto, fonteTexto) {
  const { preambulo, lapides } = partir(fonteTexto.split(NL));
  const linhas = proibicoesTexto.split(NL);
  const r = regiaoSec5(linhas);
  if (!r) throw new Error('região §5 não encontrada em proibicoes.md');
  const indice = lapides.map((L) => '- ' + L.head.replace(/^###[ \t]+/, ''));
  const sec = [
    ...trimBordas(preambulo),
    '',
    `> ⚠️ **Versão curta (ADR 0492), sob demanda desde a ADR 0512.** Aqui vai só o título de cada lápide (${lapides.length}).`,
    '> O LIMITE de cada uma (a regra que previne) está em [`memory/proibicoes.md`](proibicoes.md) §5,',
    '> e a lápide completa em [`memory/licoes-rejeitadas.md`](licoes-rejeitadas.md).',
    '> **Antes de propor gate, hook, script, lint ou mecanismo novo, procure o tema neste índice',
    '> e leia o limite da lápide que bater.** A rule path-scoped `licoes-rejeitadas.md` repete isso',
    '> ao tocar `scripts/governance/`, `.claude/hooks/` e workflows.',
    '',
    `#### Índice das lápides (${lapides.length})`,
    '',
    ...indice,
    '',
  ];
  const cab = [
    '<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md + memory/licoes-rejeitadas.md (ADR 0492). -->',
    '',
  ];
  const out = [...cab, ...linhas.slice(0, r.start), ...sec, ...linhas.slice(r.end)].join(NL);
  return out.split(NL + NL + NL).join(NL + NL);
}

/** Substitui a região §5 de `proibicoesTexto` pelo `novoSec5`. */
export function aplicar(proibicoesTexto, novoSec5) {
  const linhas = proibicoesTexto.split('\n');
  const r = regiaoSec5(linhas);
  if (!r) throw new Error('região §5 não encontrada em proibicoes.md');
  const antes = linhas.slice(0, r.start);
  const depois = linhas.slice(r.end);
  return [...antes, ...novoSec5.split('\n'), ...depois].join('\n');
}

/**
 * INVARIANTE DE NÃO-PERDA: todo bullet `- **O limite` da fonte tem que aparecer,
 * caractere a caractere, no derivado. É a garantia de que a separação não come a
 * parte que PREVINE — a única coisa que o derivado existe para carregar.
 * Sem isso o `--check` só provaria "o derivado é o que o gerador cospe", que é
 * tautológico (§5 2026-06-05: asserção derivada da implementação).
 * @returns {{ ok: boolean, faltando: string[], totalFonte: number }}
 */
export function conferirNaoPerda(fonteTexto, derivadoTexto) {
  const { lapides } = partir(fonteTexto.split('\n'));
  const faltando = [];
  let totalFonte = 0;
  const alvo = derivadoTexto.replace(/\s+/g, ' ');
  for (const L of lapides) {
    // TODAS as chaves — uma lápide pode ter N limites (ver `extrairLimite`)
    for (const chave of chavesLimite(L.body)) {
      totalFonte++;
      if (!alvo.includes(chave.replace(/\s+/g, ' ').trim())) {
        faltando.push(`${L.head.slice(0, 70)}  →  ${chave.slice(0, 60)}`);
      }
    }
  }
  return { ok: faltando.length === 0, faltando, totalFonte };
}

/** Diagnóstico: lápides cuja contagem de bullets `- **O limite` != 1. */
export function auditar(fonteTexto) {
  const { lapides } = partir(fonteTexto.split('\n'));
  return lapides
    .map((L) => ({ head: L.head, n: L.body.filter((x) => H_LIMITE.test(x)).length }))
    .filter((x) => x.n !== 1);
}

/**
 * Lápides que existem no §5 (derivado) e NÃO na fonte — por cabeçalho.
 * Caso real e recorrente: um PR paralelo escreve a lápide no §5 (o lugar que ele
 * conhece) e o `git merge` aceita SEM CONFLITO, porque os hunks não se tocam. Aí o
 * `--write` seguinte apagaria a lápide alheia. Aconteceu no merge de 2026-08-11 com
 * o #5615 — e é o motivo de `--absorver` existir em vez de "mova à mão".
 * @returns {{ head: string, bloco: string[], depoisDe: string | null }[]}
 */
export function orfasNoDerivado(sec5Texto, fonteTexto) {
  const der = partir(sec5Texto.split('\n')).lapides;
  const heads = new Set(partir(fonteTexto.split('\n')).lapides.map((L) => L.head.trim()));
  const out = [];
  for (let i = 0; i < der.length; i++) {
    if (heads.has(der[i].head.trim())) continue;
    out.push({
      head: der[i].head,
      bloco: [der[i].head, ...der[i].body],
      depoisDe: i > 0 ? der[i - 1].head.trim() : null, // âncora de posição
    });
  }
  return out;
}

/** Insere as órfãs na fonte, preservando a posição relativa que tinham no §5. */
export function absorver(fonteTexto, orfas) {
  let linhas = fonteTexto.split('\n');
  for (const o of orfas) {
    const bloco = [...trimBordas(o.bloco), ''];
    if (o.depoisDe === null) { linhas = [...bloco, ...linhas]; continue; }
    // insere logo ANTES da lápide que sucede a âncora (ou no fim, se ela é a última)
    const iAnc = linhas.findIndex((l) => l.trim() === o.depoisDe);
    if (iAnc === -1) { linhas = [...linhas, '', ...trimBordas(o.bloco)]; continue; }
    let iProx = linhas.length;
    for (let j = iAnc + 1; j < linhas.length; j++) if (H_LAPIDE.test(linhas[j])) { iProx = j; break; }
    linhas = [...linhas.slice(0, iProx), ...bloco, ...linhas.slice(iProx)];
  }
  return linhas.join('\n').replace(/\n{3,}/g, '\n\n').trimEnd() + '\n';
}

/** Recorta o §5 atual de proibicoes.md como texto (usado por --migrate e --check). */
export function sec5Atual(proibicoesTexto) {
  const linhas = proibicoesTexto.split('\n');
  const r = regiaoSec5(linhas);
  if (!r) throw new Error('região §5 não encontrada em proibicoes.md');
  return linhas.slice(r.start, r.end).join('\n').trimEnd() + '\n';
}

// ─────────────────────────────── CLI ───────────────────────────────
function selftest() {
  const FONTE_FIX = [
    '## Ideias avaliadas e DESCARTADAS — teste',
    '',
    '> doutrina do preâmbulo.',
    '',
    '### 2026-01-01 — Ideia A',
    '- **O que foi tentado:** blá longo de arqueologia.',
    '- **Por que caiu:** medido, com recibo enorme.',
    '- **O limite (variante também proibida):** não faça A nem A-linha.',
    '- **Nota extra:** rodapé.',
    '',
    '### 2026-01-02 — Emenda sem limite',
    '- **O que foi tentado:** só contexto, sem campo de limite.',
    '',
    // caso REAL (2026-08-03): lápide de DOIS eixos → DOIS limites. A 1a versão do
    // extrator comia o segundo, e o invariante de não-perda não via (conferia só a
    // 1a linha por lápide). Este par é o bite-test dessa regressão.
    '### 2026-01-03 — Lápide de dois eixos',
    '- **Eixo 1 — o que foi tentado:** arqueologia do eixo 1.',
    '- **O limite (variante também proibida):** não faça B (eixo um).',
    '- **Eixo 2 — o que foi tentado:** arqueologia do eixo 2.',
    '- **O limite (variante também proibida):** não faça C (eixo dois).',
    '',
  ].join('\n');

  const der = derivar(FONTE_FIX);
  const t = [];
  t.push(['preserva o cabeçalho da seção', der.includes('## Ideias avaliadas e DESCARTADAS — teste')]);
  t.push(['preserva o preâmbulo/doutrina', der.includes('doutrina do preâmbulo')]);
  t.push(['preserva TODOS os cabeçalhos de lápide', der.includes('### 2026-01-01 — Ideia A') && der.includes('### 2026-01-02 — Emenda sem limite')]);
  t.push(['MANTÉM o limite', der.includes('não faça A nem A-linha')]);
  t.push(['CORTA a arqueologia', !der.includes('blá longo de arqueologia') && !der.includes('recibo enorme')]);
  t.push(['CORTA rodapé fora do limite', !der.includes('rodapé')]);
  // CN: entrada SEM campo "O limite" não pode ser esvaziada — cairia fora a única regra dela
  t.push(['CN: sem campo "O limite" → corpo preservado', der.includes('só contexto, sem campo de limite')]);
  t.push(['aponta a fonte', der.includes('licoes-rejeitadas.md')]);
  t.push(['avisa que é derivado', /DERIVADA — não edite aqui/.test(der)]);
  // idempotência: derivar do derivado não pode encolher de novo o que já é limite
  t.push(['BITE: derivado é estável (idempotente)', derivar(der).includes('não faça A nem A-linha')]);
  // BITE da regressão real (2026-08-03): lápide com 2 limites — AMBOS têm que ir
  t.push(['BITE: lápide com DOIS limites leva os dois', der.includes('não faça B (eixo um)') && der.includes('não faça C (eixo dois)')]);
  t.push(['BITE: e ainda corta a arqueologia dos dois eixos', !der.includes('arqueologia do eixo 1') && !der.includes('arqueologia do eixo 2')]);
  // o invariante de não-perda tem que ENXERGAR os 2 (senão é carimbo)
  t.push(['não-perda conta TODOS os limites (3, não 2)', conferirNaoPerda(FONTE_FIX, der).totalFonte === 3]);
  // BITE do invariante: derivado mutilado (sem o 2o limite) tem que ser REPROVADO
  const mutilado = der.replace('não faça C (eixo dois)', 'sumiu');
  t.push(['BITE: não-perda REPROVA derivado sem um dos limites', conferirNaoPerda(FONTE_FIX, mutilado).ok === false]);
  t.push(['CN: não-perda APROVA derivado íntegro', conferirNaoPerda(FONTE_FIX, der).ok === true]);
  // órfã: PR paralelo escreve lápide no §5, merge não conflita, --write apagaria (caso real #5615)
  const derComOrfa = der + '\n### 2026-01-09 — Lápide de PR paralelo\n- **O limite (variante também proibida):** não perca a órfã.\n';
  const orf = orfasNoDerivado(derComOrfa, FONTE_FIX);
  t.push(['BITE: detecta lápide órfã no §5 (só no derivado)', orf.length === 1 && /PR paralelo/.test(orf[0].head)]);
  t.push(['CN: derivado fiel não acusa órfã', orfasNoDerivado(der, FONTE_FIX).length === 0]);
  const fonteAbs = absorver(FONTE_FIX, orf);
  t.push(['BITE: absorver leva a órfã pra fonte', fonteAbs.includes('### 2026-01-09 — Lápide de PR paralelo') && fonteAbs.includes('não perca a órfã')]);
  t.push(['BITE: absorver preserva as lápides que já existiam', fonteAbs.includes('### 2026-01-01 — Ideia A') && fonteAbs.includes('arqueologia do eixo 2')]);
  t.push(['BITE: depois de absorver, o derivado carrega a órfã', derivar(fonteAbs).includes('não perca a órfã')]);
  // aplicar() troca só a região
  const PROIB = ['# Proibições', '', '## Antes', 'x', '', '## Ideias avaliadas e DESCARTADAS — teste', 'velho', '', '## Depois', 'y', ''].join('\n');
  const ap = aplicar(PROIB, derivar(FONTE_FIX));
  t.push(['aplicar preserva seções vizinhas', ap.includes('## Antes') && ap.includes('## Depois') && ap.includes('\ny')]);
  t.push(['aplicar remove o §5 antigo', !ap.includes('\nvelho')]);
  // versão de boot (ADR 0492)
  const ess = essencial(ap, FONTE_FIX);
  const essLinhas = ess.split(NL);
  t.push(['essencial: índice traz TODO cabeçalho de lápide', essLinhas.includes('- 2026-01-01 — Ideia A') && essLinhas.includes('- 2026-01-02 — Emenda sem limite') && essLinhas.includes('- 2026-01-03 — Lápide de dois eixos')]);
  t.push(['essencial: NÃO carrega o corpo dos limites', !ess.includes('não faça A nem A-linha') && !ess.includes('não faça C (eixo dois)')]);
  t.push(['essencial: nenhuma linha vira cabeçalho de lápide (parsers)', !essLinhas.some((l) => H_LAPIDE.test(l))]);
  t.push(['essencial: seções vizinhas intactas', essLinhas.includes('## Antes') && essLinhas.includes('x') && essLinhas.includes('## Depois') && essLinhas.includes('y')]);
  t.push(['essencial: preserva a doutrina do preâmbulo', ess.includes('doutrina do preâmbulo')]);
  t.push(['essencial: aponta o §5 e a fonte', ess.includes('proibicoes.md') && ess.includes('licoes-rejeitadas.md')]);
  // regras por pasta (ADR 0512)
  const PR2 = ['# P', '', '## Alfa', '- ⛔ regra A ([x](decisions/1.md)) ([r](../.claude/rules/y.md))', '', '## Ideias avaliadas e DESCARTADAS — t', '- lápide', '', '## Beta', '- ⛔ regra B', ''].join('\n');
  const S2 = [{ nome: 'alfa', re: /^## Alfa/, paths: ['app/**'] }, { nome: 'beta', re: /^## Beta/ }];
  const rp = regrasPorPasta(PR2, 'ver `alfa` e `beta`', S2);
  const alfa = rp.arquivos.get('proibicoes-alfa.md') || '';
  t.push(['por pasta: seção com paths vira rule com o texto e o path', alfa.includes('regra A') && alfa.includes('  - "app/**"') && rp.erros.length === 0]);
  t.push(['por pasta: link é refeito a partir de .claude/rules/', alfa.includes('](../../memory/decisions/1.md)') && alfa.includes('](y.md)')]);
  t.push(['por pasta: §5 não vira rule', ![...rp.arquivos.values()].some((x) => x.includes('lápide'))]);
  t.push(['BITE: seção nova sem destino é acusada', regrasPorPasta(PR2 + '\n## Gama\n- ⛔ regra C\n', '`alfa` `beta`', S2).erros.length === 1]);
  t.push(['BITE: seção fora do índice do CLAUDE.md é acusada', regrasPorPasta(PR2, 'ver `alfa`', S2).erros.length === 1]);
  // BITE do --check: drift é detectado
  t.push(['BITE: --check detecta drift', sec5Atual(ap).trimEnd() !== derivar(FONTE_FIX).replace('não faça A', 'MUTADO').trimEnd()]);

  let ok = 0;
  for (const [nome, passou] of t) { console.log(`  ${passou ? '✓' : '✗'} ${nome}`); if (passou) ok++; }
  console.log(`\n${ok === t.length ? 'SELFTEST OK' : 'SELFTEST FALHOU'} — ${ok}/${t.length}`);
  return ok === t.length ? 0 : 1;
}

function main() {
  const arg = process.argv.slice(2);
  if (arg.includes('--selftest')) return selftest();

  if (arg.includes('--migrate')) {
    if (existsSync(FONTE)) { console.error(`✗ ${FONTE} já existe — migrate é one-shot.`); return 1; }
    const atual = sec5Atual(readFileSync(PROIBICOES, 'utf8'));
    writeFileSync(FONTE, atual, 'utf8');
    const n = partir(atual.split('\n')).lapides.length;
    console.log(`✓ fonte criada: memory/licoes-rejeitadas.md — ${n} lápides, ${atual.length} chars (íntegras).`);
    return 0;
  }

  if (arg.includes('--secao')) {
    const nome = arg[arg.indexOf('--secao') + 1];
    const d = SECOES.find((x) => x.nome === nome);
    const s = d && secoesForaDoSec5(readFileSync(PROIBICOES, 'utf8')).find((x) => d.re.test(x.head));
    if (!s) { console.error(`✗ seção "${nome ?? ''}" não existe. Use: ${SECOES.map((x) => x.nome).join(' · ')}`); return 1; }
    console.log(s.texto);
    return 0;
  }

  if (!existsSync(FONTE)) { console.error(`✗ fonte ausente: ${FONTE} — rode --migrate primeiro.`); return 1; }
  const fonteTxt = readFileSync(FONTE, 'utf8');
  const derivado = derivar(fonteTxt);
  const proibTxt = readFileSync(PROIBICOES, 'utf8');

  if (arg.includes('--absorver')) {
    const orfas = orfasNoDerivado(sec5Atual(proibTxt), fonteTxt);
    if (!orfas.length) { console.log('  OK — nenhuma lápide órfã no §5 (nada a absorver).'); return 0; }
    writeFileSync(FONTE, absorver(fonteTxt, orfas), 'utf8');
    console.log(`✓ ${orfas.length} lápide(s) movida(s) do §5 pra fonte:`);
    for (const o of orfas) console.log(`    ${o.head.slice(0, 88)}`);
    console.log('  Agora rode --write pra regenerar o §5.');
    return 0;
  }

  if (arg.includes('--audit')) {
    const odd = auditar(fonteTxt);
    console.log(`lápides com nº de bullets "- **O limite" != 1: ${odd.length}`);
    for (const x of odd) console.log(`  n=${x.n}  ${x.head.slice(0, 80)}`);
    const np = conferirNaoPerda(fonteTxt, derivado);
    console.log(`\nnão-perda: ${np.totalFonte} limites na fonte · faltando no derivado: ${np.faltando.length}`);
    for (const h of np.faltando) console.log(`  ✗ ${h}`);
    return 0;
  }

  if (arg.includes('--write')) {
    const novoProib = aplicar(proibTxt, derivado);
    writeFileSync(PROIBICOES, novoProib, 'utf8');
    const ess = essencial(novoProib, fonteTxt);
    writeFileSync(ESSENCIAL, ess, 'utf8');
    console.log(`✓ §5 derivado regravado — ${derivado.length} chars.`);
    console.log(`✓ proibicoes-essencial.md regravado — ${ess.length} chars (de ${novoProib.length}).`);
    const { arquivos, erros } = regrasPorPasta(novoProib, readFileSync(CLAUDE_MD, 'utf8'));
    for (const [nome, txt] of arquivos) writeFileSync(join(RULES_DIR, nome), txt, 'utf8');
    console.log(`✓ ${arquivos.size} rules por pasta regravadas em .claude/rules/.`);
    if (erros.length) { for (const e of erros) console.error(`  ✗ ${e}`); return 1; }
    return 0;
  }

  // --check (default): quatro pernas.
  // (1) não-perda — nenhum limite da fonte some no derivado (o que importa);
  // (2) sincronia — o §5 no disco é exatamente o que o gerador produz (anti-drift).
  const np = conferirNaoPerda(fonteTxt, derivado);
  if (!np.ok) {
    console.error(`  ✗ PERDA DE LIMITE — ${np.faltando.length} de ${np.totalFonte} não chegaram ao derivado:`);
    for (const h of np.faltando) console.error(`      ${h}`);
    console.error('    O derivado existe pra carregar os limites; se um some, a separação comeu a regra.');
    return 1;
  }

  const atual = sec5Atual(proibTxt).trimEnd();
  if (atual === derivado.trimEnd()) {
    console.log(`  OK — §5 derivado em dia com a fonte (${derivado.length} chars · ${np.totalFonte} limites, 0 perdidos).`);
    // (3) a versão de boot que o CLAUDE.md importa tem que ser a do proibicoes atual
    const esperado = essencial(proibTxt, fonteTxt);
    const noDisco = existsSync(ESSENCIAL) ? readFileSync(ESSENCIAL, 'utf8') : null;
    if (noDisco === esperado) {
      console.log(`  OK — proibicoes-essencial.md em dia (${esperado.length} chars).`);
      // (4) as rules por pasta são as do proibicoes atual, e toda seção tem destino (ADR 0512)
      const { arquivos, erros } = regrasPorPasta(proibTxt, readFileSync(CLAUDE_MD, 'utf8'));
      for (const [nome, txt] of arquivos) {
        const p = join(RULES_DIR, nome);
        if (!existsSync(p) || readFileSync(p, 'utf8') !== txt) erros.push(`.claude/rules/${nome} ausente ou drifado — rode --write`);
      }
      for (const f of readdirSync(RULES_DIR)) if (/^proibicoes-/.test(f) && !arquivos.has(f)) erros.push(`.claude/rules/${f} não é gerado por nenhuma seção — apague`);
      if (erros.length) { for (const e of erros) console.error(`  ✗ ${e}`); return 1; }
      console.log(`  OK — ${arquivos.size} rules por pasta em dia; toda seção tem destino.`);
      return 0;
    }
    console.error(noDisco === null
      ? '  ✗ memory/proibicoes-essencial.md AUSENTE — é o que o CLAUDE.md importa.'
      : '  ✗ memory/proibicoes-essencial.md DRIFOU do proibicoes.md (alguém editou um sem regenerar).');
    console.error('    Edite proibicoes.md (ou a fonte das lápides) e regenere:');
    console.error('      node scripts/governance/sec5-derive.mjs --write');
    return 1;
  }
  console.error('  ✗ §5 DRIFOU da fonte (memory/licoes-rejeitadas.md).');
  const orfas = orfasNoDerivado(atual, fonteTxt);
  if (orfas.length) {
    // ⚠️ o caminho PERIGOSO: rodar --write agora APAGA estas lápides.
    console.error(`\n    ${orfas.length} lápide(s) existem no §5 e NÃO na fonte — `);
    console.error('    provavelmente um PR paralelo escreveu no §5 e o merge não conflitou:');
    for (const o of orfas) console.error(`      ${o.head.slice(0, 88)}`);
    console.error('\n    ⚠️ NÃO rode --write direto: ele REGENERA da fonte e apagaria essas lápides.');
    console.error('    Absorva primeiro, depois regenere:');
    console.error('      node scripts/governance/sec5-derive.mjs --absorver');
    console.error('      node scripts/governance/sec5-derive.mjs --write');
    return 1;
  }
  console.error('    A fonte é licoes-rejeitadas.md; o §5 é gerado. Se você editou o §5 à mão,');
  console.error('    a edição vai ser PERDIDA — mova-a pra fonte e regenere:');
  console.error('      node scripts/governance/sec5-derive.mjs --write');
  return 1;
}

if (process.argv[1] && resolve(process.argv[1]) === resolve(fileURLToPath(import.meta.url))) {
  process.exit(main());
}
