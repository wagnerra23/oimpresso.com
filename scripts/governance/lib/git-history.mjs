// @ts-check
/**
 * git-history.mjs — DONO ÚNICO do "dá pra confiar na history deste checkout?".
 *
 * ── POR QUE ESTE MÓDULO EXISTE ───────────────────────────────────────────────
 * `actions/checkout@v4` sem `fetch-depth` traz UM commit. Num clone assim,
 * `git log -1 --format=%cs -- <path>` só enxerga o commit da vez, então TODO
 * arquivo volta datado do dia da run — e o número sai sempre plausível, que é
 * exatamente o que torna a mentira invisível. Aconteceu duas vezes em prod:
 *
 *   · 2026-07-08→12  sdd-scorecard — o publish rodava com fetch-depth default.
 *   · 2026-08-12     service-scorecard.json publicou `last_commit: "2026-08-12"`
 *                    em bloco quando a verdade era 08-07 (Jana), 08-05
 *                    (Financeiro), 07-23… O sinal discriminante: em clone
 *                    completo são 13 datas DISTINTAS em 38 de 39 serviços;
 *                    raso daria UMA só. Consertado no PR #5727.
 *
 * A defesa nasceu no `sdd-scorecard` e ficou SÓ lá; o `service-scorecard`
 * passou a importar de lá (#5727) e o `anchor-lint` teve que ESPELHAR o
 * detector, porque o `sdd-scorecard` invoca o `anchor-lint` por `execSync` e o
 * import seria circular. Este módulo é FOLHA de propósito — não importa nada do
 * repo — para que todo mundo possa importar sem ciclo, e para que exista UM
 * detector em vez de seis. Segundo detector do mesmo fato drifta.
 *
 * ── A GRANULARIDADE IMPORTA (não use `--is-shallow-repository` cru) ──────────
 * Aquela flag é GROSSA DEMAIS: `git fetch origin governance/nightly-floor
 * --depth 1` — que o próprio ratchet manda rodar — marca o repo shallow SEM
 * truncar a history do HEAD. Quem usa a flag crua cega sozinho num repo que
 * está perfeitamente medível. Shallow só invalida a medição se algum boundary
 * do `.git/shallow` for ANCESTRAL do HEAD. Erro de git = não-confiável → true.
 *
 * ── O CONTRATO ──────────────────────────────────────────────────────────────
 * Em history truncada, todo derivador aqui devolve "não medido" — NUNCA um
 * valor inventado. Ausência de medição não é ausência de frescor, e dizer
 * "não sei" é honesto; dizer "hoje" é mentira com cara de dado.
 *
 * Refs: proibicoes §5 2026-07-24 (citar data de git log sem conferir se o clone
 *   é raso) · §5 2026-08-03 (consertar UM comprimento da família e não medir os
 *   irmãos) · LC-08 · PR #5727.
 */
import { execFileSync, execSync } from 'node:child_process';
import { existsSync, readFileSync, statSync } from 'node:fs';
import { relative, resolve, sep } from 'node:path';

/** @type {Map<string, boolean>} cwd → veredito (o detector custa 1-3 execSync) */
const _cache = new Map();

/**
 * Este checkout tem a history truncada a ponto de fabricar medidas?
 *
 * LAZY + memoizado de propósito: vários consumidores nunca chegam a derivar
 * data (o `knowledge-drift --check`, por exemplo, faz ZERO chamadas git — foi
 * medido). Rodar o detector no import cobraria git de quem não precisa.
 *
 * @param {{cwd?:string}} [opts]
 * @returns {boolean} `true` também quando o git falha (não-confiável ⇒ não mede)
 */
export function isShallowHistory({ cwd = process.cwd() } = {}) {
  const hit = _cache.get(cwd);
  if (hit !== undefined) return hit;

  const git = (cmd) => execSync(cmd, { cwd, stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim();
  let veredito;
  try {
    if (git('git rev-parse --is-shallow-repository') === 'false') {
      veredito = false;
    } else {
      const shallowFile = resolve(cwd, git('git rev-parse --git-path shallow'));
      // marcado shallow sem boundary legível → não dá pra provar que não trunca
      if (!existsSync(shallowFile)) {
        veredito = true;
      } else {
        veredito = false;
        const shas = readFileSync(shallowFile, 'utf8').split('\n').map((s) => s.trim()).filter(Boolean);
        for (const sha of shas) {
          try {
            execSync(`git merge-base --is-ancestor ${sha} HEAD`, { cwd, stdio: 'ignore' });
            veredito = true; // boundary corta a ancestry do HEAD → datas fabricáveis
            break;
          } catch { /* boundary fora da ancestry (órfã nightly-floor) — não trunca */ }
        }
      }
    }
  } catch {
    veredito = true; // git indisponível/erro → não-confiável
  }

  _cache.set(cwd, veredito);
  return veredito;
}

// ── LOTE: a mesma resposta do `git log -1 -- <path>`, com a history lida UMA vez ─────────
// Medido em 2026-12-24: o ratchet do sdd-scorecard levava 525 s por push, quase tudo em
// milhares de `git log -1 -- <path>`, cada um andando a history desde o HEAD. Depois de
// LOTE_A_PARTIR_DE perguntas no mesmo processo, lê-se a history inteira e anda-se em memória.
//
// A resposta é a mesma do git porque a caminhada segue a regra de simplificação dele:
// commit comum que toca o path responde; no merge, segue o primeiro pai em que o path é
// idêntico, e só responde o próprio merge quando ele difere de todos os pais.
// O que o lote não sabe responder (pasta, glob, nome com aspas, path nunca visto) volta
// para o `git log` individual. Prova: git-history.test.mjs, seção LOTE.
const LOTE_A_PARTIR_DE = 12;
/** @type {Map<string, number>} cwd → perguntas individuais já feitas */
const _perguntas = new Map();
/** @type {Map<string, ReturnType<typeof lerLote>|null>} cwd → lote (null = não deu pra ler) */
const _lotes = new Map();

function lerLote(cwd) {
  const git = (args, input) => execFileSync('git', ['-c', 'core.quotepath=off', ...args], {
    cwd, input, stdio: ['pipe', 'pipe', 'ignore'], maxBuffer: 1024 * 1024 * 1024,
  }).toString();
  const topo = git(['rev-parse', '--show-toplevel']).trim();
  const head = git(['rev-parse', 'HEAD']).trim();
  /** @type {Map<string, {pais:string[], data:string, paths:Set<string>}>} */
  const commits = new Map();
  const vistos = new Set();
  for (const bloco of git(['log', '--no-renames', '--name-only', '--format=%x00%H|%P|%cs', head]).split('\0').slice(1)) {
    const [cab, ...linhas] = bloco.split('\n');
    const [sha, pais, data] = cab.split('|');
    const paths = new Set(linhas.filter(Boolean));
    for (const p of paths) vistos.add(p);
    commits.set(sha, { pais: pais ? pais.split(' ') : [], data, paths });
  }
  // Merge não lista arquivo no `git log`; a diferença contra CADA pai vem do diff-tree.
  const pares = [...commits].filter(([, c]) => c.pais.length > 1).flatMap(([m, c]) => c.pais.map((p) => [m, p]));
  /** @type {Map<string, Set<string>[]>} */
  const difs = new Map();
  if (pares.length) {
    const eMerge = new Set(pares.map(([m]) => m));
    let atual = null;
    for (const l of git(['diff-tree', '--stdin', '--always', '-r', '--name-only', '--no-renames'], pares.map((x) => x.join(' ')).join('\n') + '\n').split('\n')) {
      if (eMerge.has(l)) { atual = new Set(); difs.set(l, [...(difs.get(l) ?? []), atual]); }
      else if (l && atual) atual.add(l);
    }
  }
  return { topo, head, commits, difs, vistos };
}

/** @returns {string|undefined} a data, ou `undefined` quando o lote não cobre este path */
function dataPeloLote(relPath, cwd) {
  if (/["\\*?[\]:\n\t]/.test(relPath)) return undefined;
  let lote = _lotes.get(cwd);
  if (lote === undefined) {
    try { lote = lerLote(cwd); } catch { lote = null; }
    _lotes.set(cwd, lote);
  }
  if (!lote) return undefined;
  const abs = resolve(cwd, relPath);
  const path = relative(lote.topo, abs).split(sep).join('/');
  if (!lote.vistos.has(path)) return undefined;
  if (existsSync(abs) && statSync(abs).isDirectory()) return undefined;
  for (let sha = lote.head; ;) {
    const c = lote.commits.get(sha);
    if (!c) return undefined;
    if (c.pais.length > 1) {
      const difs = lote.difs.get(sha);
      if (difs?.length !== c.pais.length) return undefined;
      const igual = difs.findIndex((d) => !d.has(path));
      if (igual < 0) return c.data;
      sha = c.pais[igual];
    } else {
      if (c.paths.has(path)) return c.data;
      if (!c.pais.length) return undefined;
      sha = c.pais[0];
    }
  }
}

/**
 * Data do último commit que tocou um path (`%cs`, ISO curta) — frescor REAL.
 *
 * @param {string} relPath
 * @param {{raso?:boolean, cwd?:string, ausente?:any, loteApartirDe?:number}} [opts]
 *   `raso` é injetável SÓ pro bite-test: guard que não pode ser exercitado é
 *   promessa, não defesa (LC-15). `ausente` é o valor de "não medido" — default
 *   `null`, mas o `memory-health` contrata `''`, e mudar o tipo de retorno dele
 *   por baixo seria trocar um bug por outro. `loteApartirDe` existe para o teste
 *   comparar os dois caminhos (0 = lote já na 1ª pergunta, Infinity = nunca).
 * @returns {any} a data, ou `ausente` quando não deu pra medir
 */
export function gitLastDate(relPath, { raso, cwd = process.cwd(), ausente = null, loteApartirDe = LOTE_A_PARTIR_DE } = {}) {
  if (raso ?? isShallowHistory({ cwd })) return ausente;
  const n = (_perguntas.get(cwd) ?? 0) + 1;
  _perguntas.set(cwd, n);
  if (n > loteApartirDe) {
    const data = dataPeloLote(relPath, cwd);
    if (data) return data;
  }
  try {
    const out = execSync(`git log -1 --format=%cs -- "${relPath}"`, {
      cwd, stdio: ['ignore', 'pipe', 'ignore'],
    }).toString().trim();
    return out || ausente;
  } catch { return ausente; }
}

/**
 * Saída crua de um `git log` arbitrário, guardada pela mesma regra.
 *
 * Existe porque a classe não é só "data de 1 arquivo": o `doc-freshness-score`
 * deriva o corpus inteiro de UMA passada `--name-only`, e o
 * `briefing-code-staleness` CONTA commits desde a porta. Em clone raso os dois
 * enxergam um commit só — o primeiro data tudo de hoje, o segundo devolve
 * "0 commits à frente", que lê como "está em dia". Guardar só o `gitLastDate`
 * fecharia meia porta (§5 2026-08-03: medir os irmãos da família).
 *
 * @param {string} cmd comando `git log …` completo
 * @param {{raso?:boolean, cwd?:string, maxBuffer?:number}} [opts]
 * @returns {string|null} stdout, ou `null` quando não deu pra medir
 */
export function gitLogRaw(cmd, { raso, cwd = process.cwd(), maxBuffer = 256 * 1024 * 1024 } = {}) {
  if (raso ?? isShallowHistory({ cwd })) return null;
  try {
    return execSync(cmd, { cwd, stdio: ['ignore', 'pipe', 'ignore'], maxBuffer }).toString();
  } catch { return null; }
}

/** Limpa o memo — só pro self-test; produção mede uma vez por processo. */
export function _resetCacheParaTeste() { _cache.clear(); _perguntas.clear(); _lotes.clear(); }
