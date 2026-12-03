#!/usr/bin/env node
// pr-preflight — roda ANTES do push o que mais derruba PR no CI, e conserta o que é gerado.
//
// Por que existe ([W] 2026-12-02: "calcule a melhor forma de agilizar os processos de commit"):
// num dia de 12 PRs, quase toda volta de CI perdida foi por coisa que dá pra pegar em segundos
// na máquina — projeção gerada desatualizada (BACKLOG, SUPERFICIE, catálogo, painel), conflito
// SÓ em arquivo gerado depois que outro PR entrou, raio > rounded-lg / input nativo (ESLint
// ratchet), flex/grid solto (layout-primitives), âncora de charter apontando arquivo inexistente.
// Cada volta custa ~30-60 min de fila. Este script não substitui gate nenhum: ele chama os
// MESMOS scripts que o CI chama (donos de cada régua), só que antes.
//
// Uso:
//   node scripts/governance/pr-preflight.mjs            # regenera projeções + roda as checagens
//   node scripts/governance/pr-preflight.mjs --rebase   # antes: rebase em origin/main; conflito
//                                                       # só em arquivo GERADO é resolvido
//                                                       # (main + regenera); conflito em código PARA.
//   node scripts/governance/pr-preflight.mjs --commit   # no fim, commita as projeções regeneradas
//
// Saída: exit 0 = pode subir · exit 1 = alguma checagem falhou (lista no fim).
import { execSync, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';

const args = new Set(process.argv.slice(2));
const sh = (cmd, opt = {}) => execSync(cmd, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], ...opt }).trim();
const run = (cmd) => spawnSync(cmd, { shell: true, encoding: 'utf8' });

/** Arquivos que são projeção derivada da árvore: em conflito, vale o da main + regerar. */
export const GERADOS = [
  /^memory\/requisitos\/_BACKLOG-GENERATED\.md$/,
  /^memory\/requisitos\/[^/]+\/SUPERFICIE\.md$/,
  /^memory\/governance\/catalog\.json$/,
  /^memory\/reference\/PAINEL-SISTEMA\.md$/,
  /^memory\/reference\/ONBOARDING-AGENTE-GERADO\.md$/,
  /^memory\/requisitos\/Jana\/ARCHITECTURE\.md$/,
  /^memory\/decisions\/_INDEX-GENERATED\.md$/,
];
export const ehGerado = (f) => GERADOS.some((r) => r.test(f));

/**
 * O casos-coverage do CI só cobra o que o PR tocou. Rodado na árvore inteira ele lista também
 * violação de tela de outro PR que já está na main — ruído. Fica só a linha 🆕 cujo arquivo (ou o
 * .tsx irmão do .casos.md) está no diff.
 */
export function violacoesDoPr(saida, alterados) {
  const tocados = new Set(alterados.flatMap((f) => [f, f.replace(/\.tsx$/, '.casos.md'), f.replace(/\.(casos|charter)\.md$/, '.tsx')]));
  return saida.split('\n').filter((l) => /🆕/.test(l)).filter((l) => {
    const m = l.match(/(?:[a-z-]+:)*((?:resources|Modules|memory)\/\S+)/);
    return m ? tocados.has(m[1]) : false;
  });
}

/** Módulos tocados pelo diff (Modules/<X>/… e memory/requisitos/<X>/…). */
export function modulosTocados(arquivos) {
  const s = new Set();
  for (const f of arquivos) {
    const m = f.match(/^Modules\/([^/]+)\//)
      || f.match(/^memory\/requisitos\/([^/_][^/]*)\//)
      || f.match(/^resources\/js\/Pages\/([^/]+)\//);
    if (m) s.add(m[1]);
    if (/^resources\/js\/Components\//.test(f)) s.add('_Geral');
  }
  return [...s];
}

function conflitos() {
  return sh('git diff --name-only --diff-filter=U').split('\n').filter(Boolean);
}

function regenerar(modulos) {
  const passos = [
    ...modulos.filter((m) => existsSync(`Modules/${m}`) || m === '_Geral').map((m) => `node scripts/governance/module-surface.mjs ${m} --write`),
    'node scripts/governance/tasks-index-generate.mjs --write',
    'node scripts/governance/catalog-graph.mjs --write',
    'node scripts/governance/system-map.mjs --write',
    'node scripts/governance/adr-index-generate.mjs --write',
  ];
  for (const p of passos) {
    const r = run(p);
    if (r.status !== 0) console.log(`  ⚠ ${p} saiu ${r.status}`);
  }
}

function rebase() {
  run('git fetch -q origin main');
  let r = run('git -c core.editor=true rebase origin/main');
  for (let volta = 0; r.status !== 0 && volta < 30; volta++) {
    const c = conflitos();
    if (c.length === 0) break;
    const codigo = c.filter((f) => !ehGerado(f));
    if (codigo.length) {
      console.log(`✗ conflito em código — resolva à mão e rode de novo:\n  ${codigo.join('\n  ')}`);
      process.exit(1);
    }
    // Durante o rebase, "--ours" é a base (main); a projeção é refeita no fim.
    for (const f of c) run(`git checkout --ours -- "${f}"`), run(`git add -- "${f}"`);
    console.log(`  ↻ conflito só em gerado (${c.length}): fica o da main, regenero no fim`);
    r = run('git -c core.editor=true rebase --continue');
  }
  if (r.status !== 0 && conflitos().length === 0 && /rebase/.test(sh('git status'))) {
    console.log('✗ rebase parou por outro motivo:\n' + r.stderr);
    process.exit(1);
  }
}

function main() {
  if (args.has('--rebase')) rebase();
  run('git fetch -q origin main');
  const base = sh('git merge-base HEAD origin/main');
  const alterados = sh(`git diff --name-only ${base}...HEAD`).split('\n').filter(Boolean);
  const modulos = modulosTocados(alterados);
  console.log(`pr-preflight · ${alterados.length} arquivo(s) · módulos: ${modulos.join(', ') || '—'}`);

  regenerar(modulos);
  const regenerados = sh('git status --porcelain').split('\n').filter(Boolean).map((l) => l.slice(3)).filter(ehGerado);

  const tsx = alterados.filter((f) => /\.(tsx|ts)$/.test(f) && existsSync(f));
  const php = alterados.filter((f) => f.endsWith('.php') && existsSync(f));
  const checagens = [
    ['layout-primitives (flex/grid solto)', 'node scripts/layout-primitives-guard.mjs'],
    ['âncora de design dos charters', 'node scripts/governance/anchor-content-check.mjs --check'],
    ['casos-coverage (trio + UC citado em teste)', 'node scripts/casos-coverage-guard.mjs'],
    ['SUPERFICIE == árvore', 'node scripts/governance/module-surface.mjs --all --check'],
    ['índice de backlog', 'node scripts/governance/tasks-index-generate.mjs --check'],
    ...(tsx.length ? [['ESLint nos .tsx do PR', `npx eslint --max-warnings=0 ${tsx.map((f) => `"${f}"`).join(' ')}`]] : []),
    ...php.map((f) => [`php -l ${f}`, `php -l "${f}"`]),
  ];
  const falhas = [];
  for (const [nome, cmd] of checagens) {
    const r = run(cmd);
    if (cmd.includes('casos-coverage-guard') && r.status !== 0) {
      const minhas = violacoesDoPr(r.stdout + r.stderr, alterados);
      console.log(`${minhas.length ? '✗' : '✓'} ${nome}${minhas.length ? '' : ' (só violações de outros PRs na main — não são deste)'}`);
      if (minhas.length) falhas.push([nome, minhas.join('\n    ')]);
      continue;
    }
    console.log(`${r.status === 0 ? '✓' : '✗'} ${nome}`);
    if (r.status !== 0) falhas.push([nome, (r.stdout + r.stderr).trim().split('\n').slice(-6).join('\n    ')]);
  }

  if (regenerados.length) {
    console.log(`\n↻ projeções regeneradas (${regenerados.length}): ${regenerados.join(', ')}`);
    if (args.has('--commit')) {
      run(`git add -- ${regenerados.map((f) => `"${f}"`).join(' ')}`);
      run('git commit -q -m "chore(governance): projeções regeneradas (pr-preflight)"');
      console.log('  commitadas.');
    } else {
      console.log('  commite junto (ou rode com --commit).');
    }
  }
  if (falhas.length) {
    console.log(`\n✗ ${falhas.length} checagem(ns) falharam:`);
    for (const [n, o] of falhas) console.log(`  · ${n}\n    ${o}`);
    process.exit(1);
  }
  console.log('\n✓ pronto para subir.');
}

if (args.has('--selftest')) {
  const ok = [
    ehGerado('memory/requisitos/Fisio/SUPERFICIE.md') === true,
    ehGerado('memory/requisitos/_BACKLOG-GENERATED.md') === true,
    ehGerado('memory/requisitos/Fisio/SPEC.md') === false,
    ehGerado('Modules/Fisio/Config/config.php') === false,
    JSON.stringify(modulosTocados(['Modules/Fisio/a.php', 'memory/requisitos/Associacoes/SPEC.md', 'resources/js/Components/shared/X.tsx', 'resources/js/Pages/Medicina/P.tsx'])) === JSON.stringify(['Fisio', 'Associacoes', '_Geral', 'Medicina']),
    violacoesDoPr('  🆕 stale:resources/js/Pages/Outro/Index.casos.md\n  🆕 stale:resources/js/Pages/Medicina/P.casos.md', ['resources/js/Pages/Medicina/P.tsx']).length === 1,
    violacoesDoPr('  🆕 stale:resources/js/Pages/Outro/Index.casos.md', ['resources/js/Pages/Medicina/P.tsx']).length === 0,
  ];
  const bad = ok.filter((x) => !x).length;
  console.log(bad ? `✗ selftest: ${bad} falha(s)` : '✓ selftest 7/7');
  process.exit(bad ? 1 : 0);
} else {
  main();
}
