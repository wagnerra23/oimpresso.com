#!/usr/bin/env node
// uc-critico-guard.mjs — avisa quando um PR mexe num caso de uso crítico.
//
// POR QUE EXISTE: [W] 2026-12-11, sobre os casos `[T0]`/`[V0]`/`[E0]`: "não quero que ninguém
// quebre; para mudar tem que pedir minha autorização". O teste do caso já barra quem quebra o
// COMPORTAMENTO; o que passava calado era mudar o caso e o teste juntos, no mesmo PR.
//
// O QUE ACUSA (entre o merge-base e o head):
//   R1 caso crítico sumiu do repo (não existe em nenhum casos.md no head)
//   R2 caso continua, mas perdeu a marca crítica
//   R3 o texto do Aceite de um caso crítico mudou (espaços normalizados)
//   R4 o teste que cita o caso sumiu de todos os testes, ou ganhou ->skip()/->todo()
// Caso NOVO e teste NOVO passam livres. `prototipo-ui/` fica de fora (protótipo, não contrato).
//
// Nasceu como aviso (decisão [W] 2026-12-11, ADR 0314/0275): o script sai 0 quando mede; quem
// diz se algo bloqueia merge é a branch protection, nunca este arquivo (§5 2026-07-16). Liberação =
// rótulo `uc-critico-W` aplicado pelo próprio [W] (o workflow confere QUEM aplicou).
// FP medido ANTES de instalar, sobre 4.655 commits do main desde 2026-09-11: 33 disparariam,
// 3 só em prototipo-ui (excluído aqui) — memory/sessions/2026-12-11-auditoria-integridade-
// pontes-entre-modulos.md §Trava dos casos críticos.
//
// Uso: node scripts/governance/uc-critico-guard.mjs [--base <ref>] [--head <ref>] [--json]
import { spawnSync } from 'node:child_process';

const args = process.argv.slice(2);
const opt = (n, d) => (args.includes(n) ? args[args.indexOf(n) + 1] : d);
const CWD = opt('--cwd', process.cwd());
const HEAD = opt('--head', 'HEAD');
const BASE_REF = opt('--base', 'origin/main');
const JSON_OUT = args.includes('--json');

const HDR = /^## (UC-[A-Z0-9]+(?:-[A-Z0-9]+)*-\d+[a-z]?)\b(.*)$/;
const CRIT = /\[(T0|V0|E0)\]/;
const UC_ID = /UC-[A-Z0-9]+(?:-[A-Z0-9]+)*-\d+[a-z]?/g;
const TESTE = /(Test\.php|\.test\.[jt]sx?)$/;
const PS_CASOS = [':(glob)**/*.casos.md', ':(exclude,glob)prototipo-ui/**'];
const PS_TESTES = [':(glob)tests/**', ':(glob)Modules/*/Tests/**', ':(glob)resources/js/**/*.test.*'];

function git(argv, { ok = false } = {}) {
  const r = spawnSync('git', argv, { cwd: CWD, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
  if (r.status !== 0) {
    if (ok) return null;
    // Falhar visível: gate mudo é pior que gate ausente (proibicoes §Sempre fazer, item 5).
    console.error(`uc-critico-guard: git ${argv.join(' ')} falhou: ${(r.stderr || '').slice(0, 300)}`);
    process.exit(2);
  }
  return r.stdout;
}

export function blocos(texto) {
  const out = new Map();
  let cur = null;
  for (const ln of (texto || '').split('\n')) {
    const m = ln.match(HDR);
    if (m) {
      cur = m[1];
      out.set(cur, { crit: CRIT.test(m[2]), aceite: [] });
    } else if (ln.startsWith('## ')) {
      cur = null;
    } else if (cur && ln.startsWith('- **Aceite')) {
      out.get(cur).aceite.push(ln.replace(/\s+/g, ' ').trim());
    }
  }
  return out;
}

const grepQ = (ref, fixed, pattern, ps) =>
  spawnSync('git', ['grep', '-q', fixed ? '-F' : '-E', pattern, ref, '--', ...ps], { cwd: CWD }).status === 0;
const escRe = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const casoExiste = (ref, uc) => grepQ(ref, false, `^## ${escRe(uc)}([^0-9a-z]|$)`, PS_CASOS);
const testeCita = (ref, uc) => grepQ(ref, true, uc, PS_TESTES);
function ehCritico(ref, uc) {
  const r = spawnSync('git', ['grep', '-h', '-E', `^## ${escRe(uc)}([^0-9a-z]|$)`, ref, '--', ...PS_CASOS], { cwd: CWD, encoding: 'utf8' });
  return CRIT.test(r.stdout || '');
}

export function analisar() {
  const base = git(['merge-base', BASE_REF, HEAD]).trim();
  const nomes = git(['diff', '--name-only', '--no-renames', base, HEAD]).split('\n').filter(Boolean);
  const achados = [];
  const add = (regra, uc, arq) => {
    if (!achados.some((a) => a.regra === regra && a.uc === uc)) achados.push({ regra, uc, arq });
  };

  for (const arq of nomes.filter((a) => a.endsWith('.casos.md') && !a.startsWith('prototipo-ui/'))) {
    const antes = blocos(git(['show', `${base}:${arq}`], { ok: true }));
    const depois = blocos(git(['show', `${HEAD}:${arq}`], { ok: true }));
    for (const [uc, b] of antes) {
      if (!b.crit) continue;
      const d = depois.get(uc);
      if (!d) {
        if (!casoExiste(HEAD, uc)) add('R1', uc, arq);
      } else if (!d.crit) add('R2', uc, arq);
      else if (JSON.stringify(d.aceite) !== JSON.stringify(b.aceite)) add('R3', uc, arq);
    }
  }

  for (const arq of nomes.filter((a) => TESTE.test(a))) {
    const diff = git(['diff', '-U0', base, HEAD, '--', arq]);
    for (const ln of diff.split('\n')) {
      if (!/^[-+]/.test(ln) || /^(---|\+\+\+)/.test(ln)) continue;
      for (const uc of new Set(ln.match(UC_ID) || [])) {
        if (!ehCritico(base, uc)) continue;
        if (ln.startsWith('-') && !testeCita(HEAD, uc)) add('R4', uc, arq);
        if (ln.startsWith('+') && /->\s*(skip|todo)\s*\(/.test(ln)) add('R4', uc, arq);
      }
    }
  }
  return achados;
}

const ROTULO = {
  R1: 'caso crítico removido',
  R2: 'caso perdeu a marca crítica',
  R3: 'Aceite de caso crítico mudou',
  R4: 'teste do caso crítico removido ou pulado',
};

export function relatorio(achados) {
  if (achados.length === 0) return '✅ Nenhum caso de uso crítico (`[T0]`/`[V0]`/`[E0]`) alterado neste PR.';
  const linhas = achados.map((a) => `| ${a.regra} · ${ROTULO[a.regra]} | \`${a.uc}\` | \`${a.arq}\` |`);
  return [
    `⚠️ **Este PR mexe em ${achados.length} caso(s) de uso crítico(s).** Mudança em caso crítico precisa da autorização do [W]: rótulo \`uc-critico-W\` aplicado por ele.`,
    '',
    '| O que mudou | Caso | Arquivo |',
    '|---|---|---|',
    ...linhas,
    '',
    'Caso e teste novos não disparam. Script: `scripts/governance/uc-critico-guard.mjs` (nasceu como aviso por decisão [W] 2026-12-11; se bloqueia merge é a branch protection quem diz).',
  ].join('\n');
}

if (import.meta.url === `file://${process.argv[1].replace(/\\/g, '/')}` || process.argv[1]?.endsWith('uc-critico-guard.mjs')) {
  const achados = analisar();
  console.log(JSON_OUT ? JSON.stringify(achados) : relatorio(achados));
}
