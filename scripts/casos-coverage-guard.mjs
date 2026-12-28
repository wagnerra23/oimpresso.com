#!/usr/bin/env node
// scripts/casos-coverage-guard.mjs — Gate G-1 (trio-de-tela) + G-2 (rastreabilidade caso↔teste)
//                                    da Governança executável (ADR 0264).
//
// =====================================================================================
// POR QUE EXISTE
// =====================================================================================
// Wagner 2026-06-09: "se não tiver testes vai desandar… se isso ficar apenas em memória
// sem uma regra obrigando fazer vai morrer no tempo." As 4 camadas que seguram drift
// (charter/casos/teste/proibições) viram MÁQUINA, não disciplina (ADR 0264, lei da
// catraca ADR 0256). Censo @main 2026-06-09: 277 páginas roteadas, 138 charter, 1 casos.md.
//
// Este guard cobre 4 camadas:
//   G-1 TRIO-DE-TELA  : toda .tsx ROTEADA em resources/js/Pages/** (exclui _components/)
//                       DEVE ter, ao lado, <Nome>.charter.md E <Nome>.casos.md.
//   G-2 RASTREABILIDADE: todo UC-* declarado num *.casos.md DEVE ser citado por >=1 teste
//                       (string do ID em Tests/**, tests/**, ou spec Playwright e2e/**).
//                       UC órfão (caso no papel sem teste que o defenda) = violação.
//   G-5 METADATA VIVA : cada *.casos.md DEVE carregar `owner` (quem fez) + `last_run`
//                       (quando, data) + `Status:` por UC (se está ativa/passa). É o que
//                       faz a spec "saber de si" e não apodrecer. Trava PRESENÇA.
//   G-6 FRESCOR       : se o <Nome>.tsx tem commit MAIS NOVO que o `last_run`, os casos
//                       estão STALE (tela mudou sem revalidar). Sinal amarrado à mudança
//                       de CÓDIGO via git (melhor que wall-clock). Resolve "last_run mente".
//   G-7 STATUS DERIVADO (Salto #2): o `Status: ✅` declarado por UC tem que bater com o
//                       VEREDITO REAL do teste (manifesto scripts/casos-test-results.json,
//                       gerado por `casos:results` a partir do JUnit). ✅ + teste-falhou =
//                       lies; ✅ sem teste verde = unverified. Fecha "o Status pode mentir".
//
// =====================================================================================
// RATCHET / BASELINE — gêmeo de pageheader-migration-guard.mjs + no-mock-in-prod.mjs
// =====================================================================================
// O baseline (scripts/casos-coverage-baseline.json) fotografa as violações ATUAIS (o
// débito legado). O gate NÃO obriga limpar o legado de uma vez (quebraria o repo — são
// 276 telas sem casos.md). Só impede PIORAR: violação NOVA (não no baseline) → exit 1.
// Tela nova nasce com trio; UC novo nasce com teste. Encolher o débito é sempre OK
// (F3 ratchet: cada tela tocada fecha o trio dela → baseline cai até 0).
//
// MODOS (idioma dos guards existentes):
//   node scripts/casos-coverage-guard.mjs                  # valida vs baseline (exit 1 se piorou)
//   node scripts/casos-coverage-guard.mjs --write-baseline  # (re)grava baseline (uso consciente)
//   node scripts/casos-coverage-guard.mjs --check-baseline-shrink <ref.json>  # só-desce: baseline commitado não pode crescer vs referência (Onda Q2)
//   node scripts/casos-coverage-guard.mjs --report          # imprime o relatório de dívida (humano)
//   node scripts/casos-coverage-guard.mjs --json            # saída JSON pra CI
//
// Refs: ADR 0264 (governança executável G-1/G-2) · ADR 0261 (enforcement faseado) ·
//       ADR 0256 (catraca knowledge-survival) · ADR 0243 casos.md (Index.casos.md Oficina).

import { readFileSync, writeFileSync, existsSync, readdirSync } from 'node:fs';
import { resolve, join, dirname, basename, relative } from 'node:path';
import { execSync } from 'node:child_process';
import { indiceDeCitacao } from './governance/lib/indice-de-citacao.mjs';
import { ucsDeclaredInCasos, ucBlocksInCasos } from './lib/uc-regex.mjs';
import { isPageScreenPath, raizesDePages, pageNamespacePath } from './qa/page-path.mjs';

const ROOT = process.cwd();
const PAGES_DIR = resolve(ROOT, 'resources/js/Pages');
const BASELINE_PATH = resolve(ROOT, 'scripts/casos-coverage-baseline.json');
const MANIFEST_PATH = resolve(ROOT, 'scripts/casos-test-results.json'); // G-7: veredito por-UC (Salto #2)
const TEST_DIRS = ['Modules', 'tests', 'app', 'e2e']; // onde um UC-id pode ser referenciado por teste

const MODE_WRITE = process.argv.includes('--write-baseline');
// --check-baseline-shrink <old-baseline.json> — Onda Q2 (ratchet só-desce): o ARQUIVO
// de baseline commitado só pode ENCOLHER vs a referência (main). Crescimento consciente
// (refactor que move tela com dívida) = label `casos-baseline-grow-approved` no PR
// (o workflow pula este check). Git-free: o CI extrai a referência via `git show`.
const SHRINK_IDX = process.argv.indexOf('--check-baseline-shrink');
const SHRINK_REF_PATH = SHRINK_IDX >= 0 ? process.argv[SHRINK_IDX + 1] || null : null;
const MODE_REPORT = process.argv.includes('--report');
const MODE_JSON = process.argv.includes('--json');

const norm = (p) => relative(ROOT, p).replace(/\\/g, '/');

// ---------------------------------------------------------------------------
// Coleta de arquivos
// ---------------------------------------------------------------------------
function walk(dir, filter, acc = []) {
  if (!existsSync(dir)) return acc;
  for (const e of readdirSync(dir, { withFileTypes: true })) {
    const full = join(dir, e.name);
    if (e.isDirectory()) {
      if (e.name === 'node_modules' || e.name === 'vendor' || e.name === '.git') continue;
      walk(full, filter, acc);
    } else if (e.isFile() && filter(full, e.name)) {
      acc.push(full);
    }
  }
  return acc;
}

// "Página roteada" = o que `isPageScreenPath` (scripts/qa/page-path.mjs) reconhece como
// Page Inertia executável. FONTE ÚNICA compartilhada com screen-coverage-map.mjs — as duas
// portas que contam tela agora enumeram o MESMO conjunto (ver ESCOPO_TELAS abaixo).
//
// Reconciliação 2026-07-27: este guard filtrava só a string literal `/_components/`, mas o
// repo usa outras convenções de dir auxiliar (`_show`, `_drawer`, `_shared`, `_form`, `_lib`,
// `components`). Resultado: 45 NÃO-telas contadas como página roteada — `Cliente/_form/Field.tsx`
// e `Fiscal/_lib/linkify.tsx` eram cobrados de charter+casos. Isso inflava o denominador
// (280 vs 235) e enchia 90 das 316 entradas do baseline com dívida-fantasma. O conjunto do
// screen-coverage era subconjunto ESTRITO deste (só-em-B = 0), o que prova filtro a menos aqui
// — não universos diferentes. Ver memory/sessions/2026-07-27-*.
//
// Delta consciente da adoção: `page-path.mjs` também exige >=1 subdiretório (um `.tsx` solto
// na RAIZ de Pages/ não é tela) e ignora `*.charter.tsx` / `*.test.tsx`. Hoje isso não muda
// nada (zero arquivos assim), e é a regra que o `screen-coverage-gate` (required) já aplica.
function listPages() {
  return raizesDePages(ROOT).flatMap((raiz) => walk(raiz, (full, name) => name.endsWith('.tsx') && !name.endsWith('.d.ts')))
    .map((f) => norm(f))
    .filter((rel) => isPageScreenPath(rel))
    .sort((a, b) => a.localeCompare(b));
}

// Declaração de escopo impressa na saída: o número sozinho é ambíguo (qual denominador?).
// Toda porcentagem de cobertura de tela do projeto se apoia neste conjunto — ele diz de si.
const ESCOPO_TELAS =
  'ESCOPO (fonte única scripts/qa/page-path.mjs · idêntico ao screen-coverage-map):\n' +
  '  inclui: resources/js/Pages/**/<Sub>/<Tela>.tsx (Page Inertia executável)\n' +
  '  exclui: dirs auxiliares (_*, components, partials, hooks, utils, lib, types,\n' +
  '          constants, schemas, stores, contexts) · .tsx na raiz de Pages/ · *.charter.tsx · *.test.tsx';

// ---------------------------------------------------------------------------
// G-1 — trio-de-tela
// ---------------------------------------------------------------------------
function trioViolations(pages) {
  const violations = [];
  for (const page of pages) {
    const dir = dirname(page);
    const base = basename(page, '.tsx');
    const charter = `${dir}/${base}.charter.md`;
    const casos = `${dir}/${base}.casos.md`;
    if (!existsSync(resolve(ROOT, charter))) violations.push(`trio:missing-charter:${page}`);
    if (!existsSync(resolve(ROOT, casos))) violations.push(`trio:missing-casos:${page}`);
  }
  return violations;
}

// ---------------------------------------------------------------------------
// G-2 — rastreabilidade caso↔teste
// ---------------------------------------------------------------------------
// O regex E o parser de UC vêm de scripts/lib/uc-regex.mjs (fonte ÚNICA — guard + coletor +
// head-parsers G-5/G-7 + sentinela Tier-0). Antes eram 4 cópias do REGEX que drifaram
// (2026-06-22): o guard foi pra {0,6}-? mas coletor/head-parsers ficaram em {0,3}. Depois,
// a cópia do USO (split por `## ` + `if (!head) continue`) drifou pela mesma porta
// (2026-07-27: a sentinela aplicava o regex na LINHA CRUA e media 4 telas cobertas onde
// havia 29). Este arquivo é o DONO do formato (ADR 0264) e sempre parseou certo — por isso
// a lib foi extraída daqui; agora ele CONSOME a lib, fechando o ciclo:
//   ucsDeclaredInCasos() → só os ids (G-2)
//   ucBlocksInCasos()    → {uc, block} pra quem precisa do corpo (G-5 Status:, G-7 verdict)

function listCasosFiles() {
  return raizesDePages(ROOT).flatMap((raiz) => walk(raiz, (full, name) => name.endsWith('.casos.md'))).map(norm).sort();
}

function ucsInCasos(casosFiles) {
  // Declarações de UC = SÓ o que está no HEADING "## UC-XX ..." (igual G-5/G-7). NÃO varre
  // o corpo — senão um "UC-11" citado em prosa/backlog vira UC 'declarado' fantasma, coberto
  // por teste alheio (bug 2026-06-22: Sells/Index#UC-11 contava coberto por e2e da Oficina).
  const out = [];
  for (const file of casosFiles) {
    const content = readFileSync(resolve(ROOT, file), 'utf8');
    // Set dedupe UC repetido no mesmo arquivo, preservando a ordem de 1ª declaração.
    for (const uc of new Set(ucsDeclaredInCasos(content))) out.push({ uc, file });
  }
  return out;
}

// Meta-tests do PRÓPRIO guard (casosGuard / casosResultsCollect) testam o guard — não
// assertam UC de produto. Excluí-los do corpus impede que um UC-id de FIXTURE conte como
// cobertura-fantasma (bug 2026-06-22: id real em fixture/comentário "cobria" o UC real).
const META_TEST_RE = /(?:casosGuard|casosResultsCollect)\.spec\.[tj]sx?$/;

function buildTestCorpus() {
  // Concatena conteúdo dos arquivos de teste/spec (string-search dos UC-ids).
  // Teste = *Test.php, *.test.*, *.spec.*  em Modules/**/Tests, tests/**, e2e/** —
  // EXCETO os meta-tests do guard (META_TEST_RE).
  let corpus = '';
  for (const d of TEST_DIRS) {
    const base = resolve(ROOT, d);
    const files = walk(base, (full, name) =>
      (/Test\.php$/.test(name) || /\.test\.[tj]sx?$/.test(name) || /\.spec\.[tj]sx?$/.test(name))
      && !META_TEST_RE.test(name),
    );
    for (const f of files) {
      try { corpus += '\n' + readFileSync(f, 'utf8'); } catch { /* ignore */ }
    }
  }
  return corpus;
}

// ---------------------------------------------------------------------------
// TETO DE PROVA (advisory, irmã da métrica exec-backed logo abaixo dela)
// ---------------------------------------------------------------------------
// POR QUE EXISTE: o `exec_backed_pct` vinha sendo lido como "falta rodar teste". Não é só
// isso — parte dos UCs NÃO PODE ser carimbada, por construção. O manifesto G-7 é alimentado
// pelo `casos-results-collect.mjs`, que lê o UC-id do atributo `name` do <testcase> do JUnit
// — ou seja, do TÍTULO do teste. Um UC citado só em docblock/comentário satisfaz o G-2
// (string-match no arquivo) e NUNCA chega ao manifesto: método PHPUnit vira nome humanizado
// sem hífen (`test_match_api_...` → "Match api ...") e o regex canônico exige `UC-XXX-NN`.
//
// MEDIDO 2026-08-02, no JUnit real da lane Financeiro (run 30764392026): dos 82 UCs do
// manifesto, **82 vêm de título it()/test() e 0 de método test_**. Caso concreto: os 4 UCs
// de `Conciliacao` rodavam VERDES numa lane required e valiam 0 no painel — o conserto foi
// converter pra `it('UC-FCC-NN · …')` (#5177/#5180), não rodar mais teste.
//
// O QUE ISTO NÃO É: não é violação, não entra no baseline, não muda exit code — o bloco
// MODE_REPORT termina em `process.exit(0)` incondicional e o job do CI roda os OUTROS dois
// modos (G-1/G-2 e --check-baseline-shrink). É a mesma natureza da linha exec-backed.
// Não é gate novo (§5: não duplicar régua consolidada) — é o dono do tema informando o teto
// da métrica que ele já publica.
//
// SUITE-FOLDING, medido 2026-08-26 (por que `describe` conta, e só no vitest): o reporter
// JUnit do vitest DOBRA o caminho do suite no atributo `name` do <testcase> — um UC-id que
// vive só no `describe()` CHEGA ao coletor. Reprodução: `npx vitest run <2 arquivos>
// --reporter=junit` produziu names `UC-JCHAT-01 … &gt; …`, e o `casos-results-collect.mjs`
// rodado num cwd isolado colheu os 6 UCs, todos `verdict: pass`. Sem esta perna, esses UCs
// saíam na lista `⛓` com a instrução "converta pra it()" — trabalho que dissolveria o
// describe que agrupa os casos e não mudaria nada no painel, porque eles JÁ são colhidos.
// População medida no corpus inteiro (1537 arquivos): 10 UCs vêm só de describe, 10/10 em
// `tests/**` (vitest). Zero em PHP, zero em `e2e/`.
//
// POR QUE O ESCOPO É SÓ VITEST (fail-closed no que não foi medido): o folding é comportamento
// do reporter, não da sintaxe. Do vitest eu tenho reprodução; dos outros dois runners, NÃO —
// então eles ficam de fora e um `describe` deles segue sendo reportado como inalcançável.
// Errar pra esse lado só pede conversão pra `it()` (barato); errar pro outro esconderia buraco
// real. Pest: 93 arquivos .php usam `describe(`, ZERO com UC-id no título — e o vendor não
// existe neste worktree pra medir. Playwright: `e2e/**` tem 7 specs e ZERO `describe`.
// Quem for incluir um deles: MEÇA primeiro (rode o runner com --log-junit/--reporter=junit e
// olhe o `name`), não deduza da sintaxe.
const VITEST_SCOPE_RE = /\.(?:test|spec)\.tsx?$/; // espelha vitest.config.ts:29 `tests/**/*.{test,spec}.{ts,tsx}`
/** Corpus só dos TÍTULOS que o coletor do manifesto consegue enxergar (it/test + describe no vitest). */
function buildTestTitleCorpus() {
  let corpus = '';
  for (const d of TEST_DIRS) {
    const base = resolve(ROOT, d);
    const files = walk(base, (full, name) =>
      (/Test\.php$/.test(name) || /\.test\.[tj]sx?$/.test(name) || /\.spec\.[tj]sx?$/.test(name))
      && !META_TEST_RE.test(name),
    );
    for (const f of files) {
      let c; try { c = readFileSync(f, 'utf8'); } catch { continue; }
      // `describe` só entra no corpus do vitest (dir `tests/` + extensão do include dele).
      const vitest = d === 'tests' && VITEST_SCOPE_RE.test(f);
      const re = vitest
        ? /\b(?:it|test|describe)\s*\(\s*(['"`])([\s\S]*?)\1/g
        : /\b(?:it|test)\s*\(\s*(['"`])([\s\S]*?)\1/g;
      let m;
      while ((m = re.exec(c)) !== null) corpus += '\n' + m[2];
    }
  }
  return corpus;
}

/** {distintos, noTitulo, soDocblock} — quantos UCs declarados o manifesto CONSEGUE carimbar. */
function tetoDeProva(ucDecls, testCorpus) {
  const noTituloDe = indiceDeCitacao(buildTestTitleCorpus());
  const citado = indiceDeCitacao(testCorpus);
  const distintos = [...new Set(ucDecls.map((d) => d.uc))];
  const noTitulo = distintos.filter((uc) => noTituloDe(uc));
  // "preso" = citado em ALGUM teste (satisfaz G-2) mas NUNCA no título → inalcançável pelo G-7.
  // UC sem citação alguma não conta aqui: já é violação `uc-orphan`, outro problema.
  const soDocblock = distintos.filter((uc) => !noTituloDe(uc) && citado(uc));

  // POR QUE AGRUPAR (2026-08-04): o contador sozinho não é acionável — pra descobrir ONDE
  // estão os presos foi preciso escrever script ad-hoc replicando esta função. O dono do
  // tema já sabia a resposta e não a publicava. Agrupa pelo módulo do casos.md que declara.
  // O módulo vem do NAMESPACE, não da raiz — a tela pode morar no núcleo ou no módulo dono.
  const moduloDo = (f) => (pageNamespacePath(String(f).replace(/\\/g, '/')) || '?').split('/')[0];
  const presos = new Set(soDocblock);
  const porModulo = {};
  for (const { uc, file } of ucDecls) {
    if (!presos.has(uc)) continue;
    (porModulo[moduloDo(file)] ||= new Set()).add(uc);
  }
  const presosPorModulo = Object.entries(porModulo)
    .map(([modulo, set]) => ({ modulo, ucs: [...set].sort() }))
    .sort((a, b) => b.ucs.length - a.ucs.length || a.modulo.localeCompare(b.modulo));

  return {
    distintos: distintos.length,
    noTitulo: noTitulo.length,
    soDocblock: soDocblock.length,
    presosPorModulo,
  };
}

function orphanUcViolations(ucDecls, testCorpus) {
  const violations = [];
  const citado = indiceDeCitacao(testCorpus);
  for (const { uc, file } of ucDecls) {
    // UC referenciado = string do id aparece no corpus de testes.
    if (!citado(uc)) violations.push(`uc-orphan:${file}#${uc}`);
  }
  return violations;
}

// ---------------------------------------------------------------------------
// G-5 — metadata viva (quem fez · quando · status por UC)
// ---------------------------------------------------------------------------
// É o que [W] mais valoriza na estrutura de spec: cada casos.md "sabe de si" — owner
// (quem), last_run (quando) e Status por UC (se está ativa/passa). Sem isso a spec
// apodrece (vira convenção esquecível). Aqui isso vira LEI (ratchet).
//
// Trava PRESENÇA, não FRESCOR: last_run é manual e PODE MENTIR (uma data antiga não
// significa que rodou). Carimbar a data automaticamente quando o teste roda é evolução
// futura (precisa o runner escrever de volta no arquivo) — fora do escopo deste guard.
const DATE_RE = /^["']?\d{4}-\d{2}-\d{2}["']?$/;

function frontmatterBlock(content) {
  const m = content.match(/^---\s*\n([\s\S]*?)\n---/);
  return m ? m[1] : null;
}
function fmField(fm, key) {
  if (!fm) return null;
  const m = fm.match(new RegExp(`^${key}\\s*:\\s*(.+)$`, 'm'));
  return m ? m[1].trim() : null;
}

function metadataViolations(casosFiles) {
  const violations = [];
  for (const file of casosFiles) {
    const content = readFileSync(resolve(ROOT, file), 'utf8');
    const fm = frontmatterBlock(content);
    const owner = fmField(fm, 'owner');
    const lastRun = fmField(fm, 'last_run');
    if (!owner) violations.push(`meta:missing-owner:${file}`);
    if (!lastRun || !DATE_RE.test(lastRun)) violations.push(`meta:missing-last_run:${file}`);

    // Status por UC — cada heading "## UC-XX ..." precisa de um "Status:" no bloco
    // (até o próximo "## "). É o "se está ativa / passa" que [W] valoriza.
    for (const { uc, block } of ucBlocksInCasos(content)) {
      if (!/Status\s*[:：]/.test(block)) violations.push(`meta:uc-no-status:${file}#${uc}`);
    }
  }
  return violations;
}

// ---------------------------------------------------------------------------
// G-6 — FRESCOR (staleness) via git: a tela mudou DEPOIS dos casos serem validados?
// ---------------------------------------------------------------------------
// Resolve o "last_run pode mentir" (o limite honesto do G-5). Sinal de frescor amarrado
// à MUDANÇA DE CÓDIGO (não relógio de parede — melhor que o wall-clock à la Backstage):
// se o <Nome>.tsx tem commit MAIS NOVO que o `last_run` do <Nome>.casos.md, os casos estão
// STALE (o comportamento mudou sem revalidar). Força a regra de ouro do F3: "tocou a tela
// → bumpa o last_run (= revalidou os casos)".
//
// Degrada gracioso: sem git / histórico raso (shallow clone) / data ausente → PULA (zero
// falso-positivo). O CI roda com fetch-depth: 0 pro sinal funcionar (casos-gate.yml).
// UMA chamada devolve sha + data. Eram DUAS por tela (uma pro .tsx, outra pro .casos.md),
// e isto e gate always-run: medido 28,6s -> 39,3s (+37%) na versao de duas chamadas.
function gitCommitInfo(rel) {
  try {
    const out = execSync(`git log -1 --format="%H %cs" -- "${rel}"`, {
      cwd: ROOT,
      encoding: 'utf8',
      stdio: ['ignore', 'pipe', 'ignore'],
    }).trim();
    const [sha, date] = out.split(/\s+/);
    return /^\d{4}-\d{2}-\d{2}$/.test(date || '') ? { sha, date } : null;
  } catch {
    return null;
  }
}

/** Compat: G-7 (statusViolations) so precisa da data. */
function gitCommitDate(rel) {
  const i = gitCommitInfo(rel);
  return i ? i.date : null;
}

function isShallowRepo() {
  try {
    return execSync('git rev-parse --is-shallow-repository', { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim() === 'true';
  } catch {
    return true; // sem git → trata como "sem sinal" (pula tudo).
  }
}

function stalenessViolations(casosFiles) {
  // Histórico raso (shallow clone) faz `git log` devolver a data do HEAD pra TODO arquivo →
  // falso-positivo em massa. Nesse caso PULA (o CI deve usar fetch-depth: 0 pra enforçar).
  if (isShallowRepo()) return [];

  const violations = [];
  for (const file of casosFiles) {
    const lastRunRaw = fmField(frontmatterBlock(readFileSync(resolve(ROOT, file), 'utf8')), 'last_run');
    if (!lastRunRaw) continue; // sem last_run → G-5 já pega; frescor não se aplica.
    const lastRun = lastRunRaw.replace(/["']/g, '');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(lastRun)) continue;

    const tsx = file.replace(/\.casos\.md$/, '.tsx');
    if (!existsSync(resolve(ROOT, tsx))) continue; // trio incompleto → G-1 pega.

    const tsxInfo = gitCommitInfo(tsx);
    if (!tsxInfo) continue; // sem sinal git (shallow/sem histórico) → pula gracioso.

    // ISENÇÃO ESTREITA — só quando o ÚLTIMO commit do .tsx É o ÚLTIMO commit do .casos.md.
    //
    // POR QUE EXISTE: o `last_run` é declarado à mão e o squash-merge REESCREVE a data do
    // commit. Um PR que revalidou os casos no MESMO commit vira STALE no instante em que entra
    // no main, porque o `%cs` do .tsx passa a ser a hora do merge. Medido 2026-08-26: #6008,
    // #6269 e #6283 tiveram `Casos-coverage · ratchet` = pass no PR e o main foi a failure em
    // 6 runs seguidas (10:58→12:30); nos três, .tsx e .casos.md no MESMO sha. O #6008 é
    // falso-positivo puro: o autor bumpou o last_run de 08-19 pra 08-20 e o squash pôs o .tsx
    // em 08-26. O `%as` (data do autor) não salva — o squash reescreve os dois.
    //
    // POR QUE COMPARAR SHA E NÃO DATA: a variante por data (`revalidado = max(last_run,
    // data-git-do-casos)`) foi implementada, medida e REPROVADA por adversariedade em
    // 2026-08-26 — ela é satisfazível a custo zero: um commit contendo UMA LINHA EM BRANCO
    // no .casos.md apagava um staleness REAL (medido: antes do truque acusa 1, depois 0), e o
    // mesmo valia pra correção de typo. Num eixo cujo modo de falha é SILENCIOSO (falso-
    // negativo), largura satisfazível de graça é a família das lápides §5 2026-08-04
    // (isentar a população que a máquina sempre produz) e 2026-08-10 (universo vindo do lado
    // mutável). O mesmo-sha não tem essa fuga: pra silenciar seria preciso reescrever o
    // commit do .tsx, que é exatamente o ato que o gate quer vigiar.
    //
    // MONOTONIA: `gitCommitInfo` só devolve data válida ou null, e a isenção apenas PULA —
    // nunca acusa. Logo NEW ⊆ OLD por construção. Medido no corpus (118 casos.md, 117
    // elegíveis): regra antiga acusa 2, esta acusa 0, zero acusação nova.
    const casosInfo = gitCommitInfo(file);
    if (casosInfo && casosInfo.sha === tsxInfo.sha) continue;

    // Datas YYYY-MM-DD: comparação lexicográfica = cronológica.
    if (tsxInfo.date > lastRun) violations.push(`stale:${file}`);
  }
  return violations;
}

// ---------------------------------------------------------------------------
// G-7 — STATUS DERIVADO DO VERDE (Salto #2): o `Status: ✅` declarado tem que bater
//       com o veredito REAL do teste (manifesto scripts/casos-test-results.json).
// ---------------------------------------------------------------------------
// Fecha o limite honesto do G-5 (trava presença do Status, mas o valor pode MENTIR). O
// veredito por-UC vem de RODAR a suíte (reporter JUnit → coletor casos:results → manifesto);
// este gate só LÊ o manifesto commitado (offline, rápido, required-safe — não roda teste,
// não acopla ao job lento; evita o deadlock que o ADR 0261 proíbe).
//
//   status:lies:<file>#<uc>          declara ✅ mas o teste FALHOU (mentira — alto sinal)
//   status:unverified:<file>#<uc>    declara ✅ mas nenhum teste verde provou (skip/sem entrada)
//   status:stale-results:<file>#<uc> ✅ provado, mas a tela mudou DEPOIS do teste (revalidar)
//
// Só ✅ é uma AFIRMAÇÃO que exige prova. 🧪/⬜/❌ são não-afirmações honestas → sem violação.
// Sem manifesto (bootstrap) → G-7 dorme (gracioso). F1 não-bloqueante: baseline absorve.
function loadManifest() {
  if (!existsSync(MANIFEST_PATH)) return null;
  try { return JSON.parse(readFileSync(MANIFEST_PATH, 'utf8')); } catch { return null; }
}

function declaredStatus(block) {
  const m = block.match(/Status\s*[:：]\s*([^\n]*)/);
  if (!m) return null;
  // Lê só o PRIMEIRO glyph de status na linha (ordem de documento). A prosa explicativa
  // depois do glyph pode citar OUTROS glyphs ("…volta a ✅ quando o teste passar…") e NÃO
  // pode sobrescrever o status que o autor declarou. Antes checávamos ✅-primeiro: um 🧪
  // honesto com ✅ na nota virava 'green' e reativava G-7 contra um status rebaixado de boa-fé
  // (ADR 0264; repro PR #3234 commit 51a4a2b4ab → status:stale-results em UC-S10).
  // Flag `u` é obrigatória: 🧪 (U+1F9EA) é astral; sem ela a classe casaria meia surrogate.
  const first = m[1].match(/[✅❌🧪⬜]/u);
  if (!first) return 'other';
  return { '✅': 'green', '❌': 'broken', '🧪': 'testing', '⬜': 'unverified' }[first[0]];
}

function statusViolations(casosFiles, manifest) {
  if (!manifest) return []; // sem manifesto → gate dorme (gracioso, F1 bootstrap).
  const ucs = manifest.ucs || {};
  const shallow = isShallowRepo();
  const violations = [];
  for (const file of casosFiles) {
    const content = readFileSync(resolve(ROOT, file), 'utf8');
    const tsx = file.replace(/\.casos\.md$/, '.tsx');
    // RESÍDUO DECLARADO (2026-08-26) — aqui o `tsxDate` é a data CRUA do commit, e ela sofre
    // do MESMO artefato de squash-merge que o G-6 acima corrigiu: o merge reescreve o `%cs`
    // do .tsx pra hora do merge, então um `ran_at` legítimo pode ficar "anterior à tela" sem
    // que a tela tenha mudado depois do teste. Hoje é LATENTE (`status_stale: 0` no corpus)
    // e por isso NÃO foi consertado junto — o conserto do G-6 é por SHA e não transpõe
    // direto pra cá (lá se compara .tsx com .casos.md; aqui com um timestamp de execução de
    // teste, que não tem commit). Vai acender no primeiro ✅ com `verdict=pass` cujo PR
    // atravesse a virada do dia. Quando acender, o desenho tem que sair de "data do commit"
    // pra um sinal que o merge não reescreve.
    const tsxDate = (!shallow && existsSync(resolve(ROOT, tsx))) ? gitCommitDate(tsx) : null;
    for (const { uc, block } of ucBlocksInCasos(content)) {
      if (declaredStatus(block) !== 'green') continue; // só ✅ precisa de prova
      const entry = ucs[uc];
      if (!entry || !entry.verdict || entry.verdict === 'skip') {
        violations.push(`status:unverified:${file}#${uc}`);
      } else if (entry.verdict === 'fail') {
        violations.push(`status:lies:${file}#${uc}`);
      } else if (entry.verdict === 'pass' && tsxDate && entry.ran_at && entry.ran_at < tsxDate) {
        violations.push(`status:stale-results:${file}#${uc}`);
      }
    }
  }
  return violations;
}

// ---------------------------------------------------------------------------
// MÉTRICA ADVISORY — cobertura "mordida por EXECUÇÃO" (G-2 fase 1, US-GOV-031)
// ---------------------------------------------------------------------------
// O G-2 prova cobertura por `testCorpus.includes(uc)` — STRING-MATCH (o id aparece em
// ALGUM teste). É fraco: uma citação/comentário "cobre". O alvo final ("mordida por
// execução") é UC coberto = teste que EXECUTA e PASSA — sinal que JÁ existe no manifesto
// scripts/casos-test-results.json (verdict por-UC, derivado de JUnit; o G-7 já o usa).
//
// FASE 1 (esta): NÃO flipa o gate, NÃO mexe no baseline, NÃO adiciona violação. Só TORNA
// VISÍVEL o gap honesto: dos UCs DECLARADOS, quantos têm prova de EXECUÇÃO VERDE (manifesto
// verdict==='pass')? UC sem entrada no manifesto, ou skip/fail, NÃO conta. É telemetria —
// surface advisory. FASE 2 (futuro, gated) é exigir manifesto-pass; hoje seria destrutivo
// (a maioria dos ~50 UCs declarados ainda não está no manifesto → órfão em massa).
function execBackedMetric(ucDecls, manifest) {
  const ucs = (manifest && manifest.ucs) || {};
  // Conta UC-ids DISTINTOS (um mesmo UC pode aparecer em >1 casos.md; não dobra-contar).
  const declared = new Set(ucDecls.map((d) => d.uc));
  let backed = 0;
  for (const uc of declared) {
    if (ucs[uc] && ucs[uc].verdict === 'pass') backed += 1;
  }
  const total = declared.size;
  const pct = total > 0 ? Math.round((backed / total) * 100) : 0;
  return { backed, total, pct };
}

// ---------------------------------------------------------------------------
// Cálculo
// ---------------------------------------------------------------------------
function computeViolations() {
  const pages = listPages();
  const casosFiles = listCasosFiles();
  const ucDecls = ucsInCasos(casosFiles);
  const testCorpus = buildTestCorpus();

  const manifest = loadManifest();

  const trio = trioViolations(pages);
  const orphans = orphanUcViolations(ucDecls, testCorpus);
  const meta = metadataViolations(casosFiles);
  const stale = stalenessViolations(casosFiles);
  const status = statusViolations(casosFiles, manifest);

  // Advisory (NÃO entra em `violations`, NÃO afeta o baseline nem o exit code).
  const execBacked = execBackedMetric(ucDecls, manifest);
  const teto = tetoDeProva(ucDecls, testCorpus);

  const all = [...trio, ...orphans, ...meta, ...stale, ...status].sort((a, b) => a.localeCompare(b));
  return {
    violations: all,
    stats: {
      pages: pages.length,
      casos_files: casosFiles.length,
      ucs_declared: ucDecls.length,
      missing_charter: trio.filter((v) => v.startsWith('trio:missing-charter')).length,
      missing_casos: trio.filter((v) => v.startsWith('trio:missing-casos')).length,
      orphan_ucs: orphans.length,
      metadata_issues: meta.length,
      stale_cases: stale.length,
      status_lies: status.filter((v) => v.startsWith('status:lies')).length,
      status_unverified: status.filter((v) => v.startsWith('status:unverified')).length,
      status_stale: status.filter((v) => v.startsWith('status:stale-results')).length,
      // Métrica advisory (G-2 fase 1, US-GOV-031): UCs DECLARADOS com prova de execução
      // VERDE (manifesto verdict==='pass'). Telemetria honesta — torna visível o gap entre
      // "string-match cobre" (G-2 hoje) e "teste EXECUTA e PASSA" (alvo). NÃO é violação.
      exec_backed_ucs: execBacked.backed,
      exec_backed_declared: execBacked.total,
      exec_backed_pct: execBacked.pct,
      // TETO da métrica acima (advisory, mesma natureza): ver buildTestTitleCorpus().
      teto_no_titulo: teto.noTitulo,
      teto_so_docblock: teto.soDocblock,
      teto_distintos: teto.distintos,
      teto_presos_por_modulo: teto.presosPorModulo,
    },
  };
}

function loadBaseline() {
  if (!existsSync(BASELINE_PATH)) return null;
  return JSON.parse(readFileSync(BASELINE_PATH, 'utf8'));
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------
// ── DÍVIDA PRÓPRIA × DÍVIDA HERDADA (2026-08-20, [W]: "não pode reprovar por isso") ──
//
// O PROBLEMA, medido: o gate comparava o repo inteiro contra o baseline e reprovava
// QUALQUER violação nova — "nova" = *não está no baseline*, nunca *foi você quem causou*.
// Consequência real: a Maiara mudou `Produto/Unificado` nas 3 ondas do handoff V2 sem
// bumpar o `last_run` do `casos.md`; a violação entrou em `main`; e o PR do avatar da
// Jana (que toca ZERO arquivos do Produto) reprovou por ela. Quem paga é o próximo que
// abre PR, não quem criou a dívida — e o autor não tem como consertar, porque revalidar
// UC de tela alheia é declarar um teste que ele não rodou.
//
// O QUE **NÃO** MUDA (e é o ponto): o ratchet continua inteiro. Quem TOCA a tela
// continua obrigado a fechar o trio dela. O que deixa de acontecer é terceiro ser
// bloqueado por dívida que não é dele.
//
// A dívida herdada NÃO some do radar: sai no relatório com o nome de quem tocou a tela
// por último (`git log -1 --format=%an`), pra virar cobrança endereçada em vez de
// pedágio anônimo.
//
// EM PUSH/MAIN (sem base de PR) o comportamento é o ANTIGO — tudo bloqueia. Senão a
// dívida entraria em `main` sem nunca ser cobrada de ninguém, que é pior que o pedágio.

/** Arquivos que o PR tocou vs a base. Vazio (ou null) = não é PR → comportamento antigo. */
function arquivosTocados() {
  const base = process.env.CASOS_BASE_REF
    || (process.env.GITHUB_BASE_REF ? `origin/${process.env.GITHUB_BASE_REF}` : null);
  if (!base) return null;
  try {
    const out = execSync(`git diff --name-only ${base}...HEAD`, { cwd: ROOT, encoding: 'utf8', stdio: ['ignore','pipe','ignore'] });
    const arr = out.split(/\r?\n/).map((x) => x.trim()).filter(Boolean);
    return arr.length ? arr : [];
  } catch { return null; }
}

/** Extrai o path do artefato citado na violação (`stale:<path>` · `meta:<path>` · …).
 *  Pega o que vem depois do ÚLTIMO `:` que separa tipo de path — o path pode estar em
 *  `resources/js/Pages/**` OU em `Modules/<X>/Resources/js/Pages/**` (módulo nWidart).
 *  Medido em 2026-08-20: a 1ª versão só casava `resources/js/Pages/` minúsculo e deixava
 *  a violação do Officeimpresso cair no ramo conservador. */
function pathDaViolacao(v) {
  const m = String(v).match(/([A-Za-z0-9_@./-]+\.(?:casos|charter)\.md|[A-Za-z0-9_@./-]+\.tsx)/);
  return m ? m[1] : null;
}

/** A violação é DO PR? Sim se o PR tocou qualquer artefato do MESMO diretório de tela. */
function ehPropria(v, tocados) {
  const alvo = pathDaViolacao(v);
  if (!alvo) return true;                     // não sei localizar → conservador: trata como própria
  const dir = alvo.replace(/\/[^/]+$/, '');
  const base = alvo.replace(/\.(casos|charter)\.md$|\.tsx$/, '');
  return tocados.some((t) => t === alvo || t.startsWith(base) || t.replace(/\/[^/]+$/, '') === dir);
}

/** Quem mexeu na tela por último — pra cobrança endereçada, não anônima. */
function ultimoAutor(v) {
  const alvo = pathDaViolacao(v);
  if (!alvo) return null;
  const tsx = alvo.replace(/\.(casos|charter)\.md$/, '.tsx');
  try {
    const a = execSync(`git log -1 --format=%an -- "${tsx}"`, { cwd: ROOT, encoding: 'utf8', stdio: ['ignore','pipe','ignore'] }).trim();
    return a || null;
  } catch { return null; }
}

// ── SELFTEST da classificação própria × herdada (bite-test em fixture, sem tocar o repo) ──
// Prova que a separação MORDE e LIBERA. Sem isto, "não bloqueia terceiro" seria promessa.
if (process.argv.includes('--selftest-diff-aware')) {
  const CASOS = [
    // [violação, arquivos tocados pelo PR, esperado ehPropria]
    ['stale:resources/js/Pages/Produto/Unificado/Index.casos.md', ['resources/js/Pages/Jana/components/JanaAreaHeader.tsx'], false],
    ['stale:resources/js/Pages/Produto/Unificado/Index.casos.md', ['resources/js/Pages/Produto/Unificado/Index.tsx'], true],
    ['stale:resources/js/Pages/Produto/Unificado/Index.casos.md', ['resources/js/Pages/Produto/Unificado/Index.casos.md'], true],
    // módulo nWidart (o path que a 1ª versão do regex não casava — medido 2026-08-20)
    ['stale:Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.casos.md', ['resources/js/Pages/Jana/Chat.tsx'], false],
    ['stale:Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.casos.md', ['Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Logs/Index.tsx'], true],
    // violação sem path localizável → CONSERVADOR: trata como própria (nunca libera no escuro)
    ['meta:algo-que-nao-e-path', ['resources/js/Pages/Jana/Chat.tsx'], true],
  ];
  let bad = 0;
  for (const [v, tocados, esperado] of CASOS) {
    const r = ehPropria(v, tocados);
    if (r !== esperado) { bad++; console.error(`  X ${v.slice(0, 58)} | tocados=${tocados[0].slice(0, 40)} | esperado ${esperado}, veio ${r}`); }
  }
  console.log(`[casos-guard --selftest-diff-aware] ${CASOS.length - bad}/${CASOS.length} ok${bad ? ` · ${bad} FALHA(S)` : ''}`);
  process.exit(bad ? 1 : 0);
}

// NOTA — o bite-test do G-6 vive no DONO, não aqui.
// Em 2026-08-26 eu (agente) escrevi um `--selftest-frescor` neste arquivo antes de procurar
// dono. Já existia: `tests/casosGuard.spec.ts` → describe('casos:check — G-6 frescor via git
// (físico)'), com a MESMA técnica (CLI real + sandbox git). Um 3º dono duplicaria régua
// consolidada (§5 2026-07-09), e o agravante seria pior: o dono novo, escrito para o
// comportamento novo, passava 3/3 exatamente enquanto o dono antigo quebrava. Os casos foram
// PARA LÁ (SENSIBILIDADE consertada + CO-EDICAO + ANTI-FUGA). O `--selftest-diff-aware`
// abaixo fica — esse não tem dono nenhum (zero invocadores até 2026-08-26) e é medidor puro.

function main() {
  // Modo só-desce compara baseline ATUAL (commitado no PR) vs baseline de REFERÊNCIA
  // (main) — não varre o repo. Roda ANTES de computeViolations (barato, sem I/O de Pages).
  if (SHRINK_IDX >= 0) {
    if (!SHRINK_REF_PATH || !existsSync(SHRINK_REF_PATH)) {
      console.log('ℹ️ Baseline de referência ausente (bootstrap) — só-desce sem efeito. OK.');
      process.exit(0);
    }
    const cur = loadBaseline();
    if (!cur) {
      console.error(`❌ Baseline atual ausente (${norm(BASELINE_PATH)}). Rode: npm run casos:baseline:write`);
      process.exit(1);
    }
    const refSet = new Set(JSON.parse(readFileSync(SHRINK_REF_PATH, 'utf8')).violations || []);
    const grew = (cur.violations || []).filter((v) => !refSet.has(v));
    if (grew.length) {
      console.error(`\n❌ Baseline CRESCEU: ${grew.length} entrada(s) nova(s) vs referência (só-desce, Onda Q2):\n`);
      for (const v of grew.slice(0, 30)) console.error('  🆕 ' + v);
      if (grew.length > 30) console.error(`  … +${grew.length - 30}`);
      console.error(
        '\nO baseline de cobertura de casos é catraca: ENCOLHER é sempre OK, crescer não.' +
          '\nFeche o trio/teste da tela em vez de fotografar a dívida nova.' +
          '\nMudança consciente (refactor move tela com dívida legada): trailer `BASELINE-GROW: <motivo + ref da tela>`' +
          '\nno commit que toca o baseline (audit 2026-06-22 #4 — o label sozinho não basta mais).',
      );
      process.exit(1);
    }
    const shrunk = refSet.size - (cur.violations || []).length;
    console.log(`✅ Baseline só-desce OK (${shrunk > 0 ? `caiu −${shrunk}` : 'estável'} vs referência).`);
    process.exit(0);
  }

  const { violations, stats } = computeViolations();

  if (MODE_JSON) {
    const baseline = loadBaseline();
    const baseSet = new Set(baseline?.violations || []);
    const novos = violations.filter((v) => !baseSet.has(v));
    console.log(JSON.stringify({ escopo_telas: ESCOPO_TELAS, stats, total: violations.length, baseline: baseSet.size, novos, ok: novos.length === 0 }, null, 2));
    process.exit(novos.length === 0 ? 0 : 1);
  }

  if (MODE_REPORT) {
    console.log('# Relatório de dívida — casos:check (ADR 0264 G-1/G-2)\n');
    console.log(ESCOPO_TELAS + '\n');
    console.log(`Páginas roteadas: ${stats.pages}`);
    console.log(`Arquivos casos.md: ${stats.casos_files} · UCs declarados: ${stats.ucs_declared}\n`);
    console.log(`Telas SEM charter.md: ${stats.missing_charter}`);
    console.log(`Telas SEM casos.md:   ${stats.missing_casos}`);
    console.log(`UCs órfãos (sem teste): ${stats.orphan_ucs}`);
    console.log(`Metadata viva faltando (owner/last_run/Status por UC): ${stats.metadata_issues}`);
    console.log(`Casos STALE (tela mudou depois do last_run — frescor G-6): ${stats.stale_cases}`);
    console.log(`Status MENTE (✅ declarado vs teste FALHOU — G-7): ${stats.status_lies}`);
    console.log(`Status SEM PROVA (✅ declarado sem teste verde — G-7): ${stats.status_unverified}`);
    console.log(`Status com RESULTADO velho (✅ provado, tela mudou depois — G-7): ${stats.status_stale}`);
    console.log(`\nTOTAL de violações (débito): ${violations.length}`);
    // Métrica ADVISORY (G-2 fase 1, US-GOV-031) — "mordida por execução": o G-2 hoje prova
    // cobertura por string-match (id citado em algum teste). Esta linha mostra quantos UCs têm
    // prova de EXECUÇÃO VERDE (manifesto verdict==='pass'). NÃO é violação, NÃO entra no baseline.
    console.log(
      `\nUCs execução-backed (manifesto pass): ${stats.exec_backed_ucs} de ${stats.exec_backed_declared} declarados ` +
        `(${stats.exec_backed_pct}%) — o resto é string-match ou sem prova [advisory, G-2 fase 1]`,
    );
    // TETO da métrica acima: UC citado só em docblock/comentário satisfaz o G-2 e NUNCA
    // chega ao manifesto (o coletor lê o UC do `name` do <testcase> = TÍTULO do teste).
    console.log(
      `TETO de prova: ${stats.teto_no_titulo} de ${stats.teto_distintos} UCs têm o id no TÍTULO de um ` +
        `it()/test() — ou de um describe() do vitest, que o reporter dobra no name do <testcase> ` +
        `(alcançáveis pelo manifesto) · ${stats.teto_so_docblock} citados SÓ em ` +
        `docblock/comentário — esses NUNCA viram ✅ como estão [advisory, não é violação]`,
    );
    console.log(
      '  → conserto é converter o teste pra `it(\'UC-XXX-NN · …\')`, não rodar mais teste. ' +
        'Forward-only/oportunístico: varrer em lote acorda gate diff-aware sobre dívida alheia.',
    );
    // ONDE estão os presos — o contador sozinho não é acionável (quem quis saber teve de
    // escrever script ad-hoc replicando `tetoDeProva`). 1 módulo por PR, forward-only.
    for (const { modulo, ucs } of stats.teto_presos_por_modulo || []) {
      console.log(`     ⛓ ${String(ucs.length).padStart(3)} ${modulo}: ${ucs.join(' ')}`);
    }
    console.log('\n→ F1 fotografa isso no baseline (não-bloqueante). F3 ratchet zera tela-a-tela.');
    process.exit(0);
  }

  if (MODE_WRITE) {
    const out = {
      _meta: {
        generated_at: new Date().toISOString(),
        gate: 'casos:check (ADR 0264 G-1 trio + G-2 rastreabilidade + G-5 metadata + G-6 frescor + G-7 status derivado)',
        escopo_telas: ESCOPO_TELAS,
        stats,
        nota: 'Violações ATUAIS fotografadas (débito legado). Gate falha só em violação NOVA vs este baseline (ratchet). Encolher é sempre OK. Regravar conscientemente: npm run casos:baseline:write',
        refs: ['ADR 0264', 'ADR 0261', 'ADR 0256'],
      },
      violations,
    };
    writeFileSync(BASELINE_PATH, JSON.stringify(out, null, 2) + '\n');
    console.log(`✅ Baseline gravado: ${violations.length} violações (${stats.missing_casos} sem casos · ${stats.missing_charter} sem charter · ${stats.orphan_ucs} UC órfão) → ${norm(BASELINE_PATH)}`);
    process.exit(0);
  }

  // VALIDATE
  console.log(`casos:check · ${violations.length} violações (telas: ${stats.pages}, casos.md: ${stats.casos_files})`);
  console.log(ESCOPO_TELAS);
  const baseline = loadBaseline();
  if (!baseline) {
    console.error(`\n❌ Baseline ausente (${norm(BASELINE_PATH)}). Rode: npm run casos:baseline:write`);
    process.exit(1);
  }
  const baseSet = new Set(baseline.violations || []);
  const novos = violations.filter((v) => !baseSet.has(v));

  // Separa o que ESTE PR causou do que herdou de main. `tocados === null` = nao e PR
  // (push/main/local sem base) -> comportamento antigo, tudo bloqueia.
  const tocados = arquivosTocados();
  const proprias = tocados === null ? novos : novos.filter((v) => ehPropria(v, tocados));
  const herdadas = tocados === null ? [] : novos.filter((v) => !ehPropria(v, tocados));

  if (herdadas.length) {
    console.log(`
⚠️  ${herdadas.length} violação(ões) HERDADA(s) de main — este PR não tocou essas telas:
`);
    for (const v of herdadas.slice(0, 20)) {
      const autor = ultimoAutor(v);
      console.log('  ↪ ' + v + (autor ? `   (último a tocar a tela: ${autor})` : ''));
    }
    if (herdadas.length > 20) console.log(`  … +${herdadas.length - 20}`);
    console.log(
      `
  NÃO bloqueiam este PR: revalidar UC de tela alheia seria declarar um teste que` +
      `
  quem abre o PR não rodou. A cobrança é de quem tocou a tela — o nome está ao lado.` +
      `
  (Em push/main o gate segue bloqueando tudo: dívida não entra em main de graça.)`,
    );
  }

  if (proprias.length) {
    const novos = proprias;
    console.error(`\n❌ ${novos.length} violação(ões) NOVA(s) de trio/rastreabilidade (não no baseline):\n`);
    for (const v of novos.slice(0, 50)) console.error('  🆕 ' + v);
    if (novos.length > 50) console.error(`  … +${novos.length - 50}`);
    console.error(
      `\nTela NOVA precisa do trio: <Nome>.tsx + <Nome>.charter.md + <Nome>.casos.md (ADR 0264 G-1).` +
        `\nUC NOVO precisa de teste citando o id (ADR 0264 G-2).` +
        `\nmeta:* → o casos.md precisa de frontmatter \`owner:\` (quem) + \`last_run: "AAAA-MM-DD"\` (quando)` +
        `\n         e cada \`## UC-XX\` precisa de uma linha \`Status:\` (se está ativa/passa) — ADR 0264 G-5.` +
        `\nstale:* → a tela (.tsx) mudou DEPOIS do \`last_run\` — revalide os casos e bumpe o \`last_run\` (ADR 0264 G-6).` +
        `\nstatus:lies:* → o UC declara \`Status: ✅\` mas o teste FALHOU (manifesto). Conserte o teste ou seja honesto (❌). G-7.` +
        `\nstatus:unverified:* → \`Status: ✅\` sem teste verde que prove NO MANIFESTO. G-7.` +
        `\n         A lane já rodou VERDE no CI? Então o teste existe e o que falta é o manifesto ATERRISSAR:` +
        `\n         ele é publicado pelo workflow \`casos-results-publish\` (cron 07:30 BRT) via PR próprio.` +
        `\n         Pra não esperar o cron: \`gh workflow run casos-results-publish.yml\`. Colar o run id na prosa` +
        `\n         do casos.md NÃO conta — o G-7 lê o manifesto commitado, nunca o texto.` +
        `\n         A lane ainda não rodou? Rode a suíte (Pest = CT 100, nunca local) + \`npm run casos:results\`,` +
        `\n         ou seja honesto e baixe pra 🧪/⬜ até haver prova.` +
        `\nstatus:stale-results:* → ✅ provado, mas a tela mudou depois do teste — re-rode + \`npm run casos:results\`. G-7.` +
        `\nSe for legado movido/refatorado conscientemente: npm run casos:baseline:write`,
    );
    process.exit(1);
  }

  const delta = (baseline.violations?.length || 0) - violations.length;
  const sufixo = (typeof herdadas !== 'undefined' && herdadas.length) ? ` · ${herdadas.length} herdada(s) de main, não deste PR` : '';
  console.log(`✅ Sem violações novas DESTE PR (débito ${delta > 0 ? `caiu −${delta}` : 'estável'} vs baseline)${sufixo}.`);
  process.exit(0);
}

main();
