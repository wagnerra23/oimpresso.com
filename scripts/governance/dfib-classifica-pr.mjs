#!/usr/bin/env node
// dfib-classifica-pr.mjs — gate `dfib-dispositivo-gate` (ADR 0458 D5 · US-DFIB-002).
// @covers-us US-DFIB-002 (o --selftest deste arquivo é o teste que cobre a US)
//
// PERGUNTA: este PR toca o NÚCLEO REGULADO do DiagnosticoFibro? Se toca, traz um
// registro de mudança novo (`qms/mudancas/CR-DFIB-NNNN.md`) com tipo T1–T4,
// justificativa, resultado da suíte de referência e revisão de risco preenchidos?
//
// NÚCLEO (ADR 0458 D3):
//   - Modules/DiagnosticoFibro/Core/**
//   - Modules/DiagnosticoFibro/Resources/js/Regulado/**
//   - os paths listados em Regulado/DEPENDENCIAS-CONGELADAS.txt (um por linha, `#`
//     comenta). O arquivo mora DENTRO do núcleo: mexer na lista já é tocar o núcleo.
//     Se ele não existe, a saída DIZ isso — nunca passa calado (§Sempre fazer #5).
//
// EXIT: 0 = T0 (fora do núcleo) ou núcleo com CR válido · 1 = núcleo sem CR válido ·
//       2 = não consegui medir (base inexistente, git falhou). Nunca verde mudo.
//
// O que NÃO mede (declarado): se a suíte `DfibCasosReferenciaTest` está verde no CI —
// isso é o job Pest da suíte, que ainda não existe (D14). Aqui só se confere que o
// registro DECLARA o resultado. E não decide o tipo: confere que alguém o escolheu.
//
// BASE: passe a base viva (`origin/main` após fetch, ou `HEAD^1` no merge ref) — nunca
// `pull_request.base.sha` contra HEAD (proibicoes.md §5 2026-09-15, base congelada).
//
// USO:
//   node scripts/governance/dfib-classifica-pr.mjs --base origin/main
//   node scripts/governance/dfib-classifica-pr.mjs --selftest
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const NUCLEO = ['Modules/DiagnosticoFibro/Core/', 'Modules/DiagnosticoFibro/Resources/js/Regulado/'];
const LISTA_DEPS = 'Modules/DiagnosticoFibro/Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt';
const CR_RE = /^memory\/requisitos\/DiagnosticoFibro\/qms\/mudancas\/CR-DFIB-\d{4}\.md$/;

const git = (args, cwd) => execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });

function lerHead(path, cwd) {
  try { return git(['show', `HEAD:${path}`], cwd); } catch { return null; }
}

function depsCongeladas(cwd) {
  const txt = lerHead(LISTA_DEPS, cwd);
  if (txt === null) return null;
  return txt.split('\n').map((l) => l.replace(/#.*/, '').trim()).filter(Boolean);
}

// Seção `## <titulo>` → corpo até a próxima `## `.
function secao(md, titulo) {
  const m = md.match(new RegExp(`^##\\s+${titulo}\\s*$([\\s\\S]*?)(?=^##\\s|(?![\\s\\S]))`, 'mi'));
  return m ? m[1].trim() : null;
}

// Devolve a lista de campos faltando/não preenchidos (vazia = válido).
export function validaCR(md) {
  const falta = [];
  const tipo = md.match(/^\|\s*Tipo\s*\|\s*\**\s*(T[0-9][^|]*?)\s*\**\s*\|/mi);
  if (!tipo || !/^T[1-4]$/.test(tipo[1].trim())) falta.push('tipo (T1–T4, um só)');
  const just = secao(md, 'Justificativa');
  if (!just || /^Por que a mudança é necessária/i.test(just)) falta.push('justificativa');
  const suite = md.match(/Resultado de `?DfibCasosReferenciaTest`?\s*:\s*(.+)/i);
  if (!suite || /idêntico\s*\/\s*diferente/i.test(suite[1])) falta.push('resultado da suíte de referência');
  const risco = secao(md, 'Revis[ãa]o de risco');
  if (!risco || /sim\s*\/\s*não/i.test(risco.split('\n')[0] || '')) falta.push('revisão de risco');
  return falta;
}

export function classifica({ base, cwd = process.cwd() }) {
  try { git(['rev-parse', '--verify', '--quiet', `${base}^{commit}`], cwd); } catch {
    return { exit: 2, linhas: [`não medi: base '${base}' não resolve para commit (fetch da base viva faltou?)`] };
  }
  let diff;
  try { diff = git(['diff', '--no-renames', '--name-status', `${base}...HEAD`], cwd); } catch (e) {
    return { exit: 2, linhas: [`não medi: git diff ${base}...HEAD falhou — ${String(e.stderr || e.message).trim()}`] };
  }
  const itens = diff.split('\n').filter(Boolean).map((l) => { const [st, p] = l.split('\t'); return { st, p }; });
  const deps = depsCongeladas(cwd);
  const noNucleo = (p) => NUCLEO.some((n) => p.startsWith(n)) || (deps || []).includes(p);
  const tocados = itens.filter((i) => noNucleo(i.p)).map((i) => i.p);
  const avisoDeps = deps === null
    ? `lista de dependências visuais congeladas ausente (${LISTA_DEPS}) — só Core/ e Regulado/ foram conferidos`
    : `dependências visuais congeladas conferidas: ${deps.length}`;
  if (!tocados.length) {
    return { exit: 0, linhas: [`T0 — fora do núcleo (${itens.length} arquivo(s) no diff).`, avisoDeps] };
  }
  const linhas = [`núcleo regulado tocado (${tocados.length}):`, ...tocados.map((p) => `  - ${p}`), avisoDeps];
  const crs = itens.filter((i) => CR_RE.test(i.p) && i.st === 'A').map((i) => i.p);
  if (!crs.length) {
    linhas.push('FALTA registro de mudança NOVO em memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-NNNN.md',
      '  (modelo em qms/06-envelope-de-mudancas.md §3; editar um CR antigo não conta).');
    return { exit: 1, linhas };
  }
  let ok = false;
  for (const cr of crs) {
    const falta = validaCR(lerHead(cr, cwd) || '');
    linhas.push(falta.length ? `${cr}: não preenchido — ${falta.join(', ')}` : `${cr}: tipo, justificativa, suíte e risco preenchidos`);
    if (!falta.length) ok = true;
  }
  return { exit: ok ? 0 : 1, linhas };
}

// ── --selftest: exercita o CLI DE FORA, num repo git temporário ──────────────
function selftest() {
  const SCRIPT = fileURLToPath(import.meta.url);
  const dir = mkdtempSync(join(tmpdir(), 'dfib-gate-'));
  const g = (...a) => git(a, dir);
  const put = (p, s) => { mkdirSync(dirname(join(dir, p)), { recursive: true }); writeFileSync(join(dir, p), s); };
  const commit = (m) => { g('add', '-A'); g('-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '-m', m); };
  const roda = (base) => spawnSync(process.execPath, [SCRIPT, '--base', base], { cwd: dir, encoding: 'utf8' });
  const CR_BOM = '| Campo | Valor |\n| --- | --- |\n| Tipo | T1 |\n\n## Justificativa\n\nCorrige arredondamento do SSS.\n\n'
    + '## Classificação\n\n- Resultado de `DfibCasosReferenciaTest`: idêntico\n\n## Revisão de risco\n\n- Algum perigo mudou? não\n';
  const CR_MODELO = '| Tipo | T1 / T2 / T3 / T4 |\n\n## Justificativa\n\nPor que a mudança é necessária (defeito).\n\n'
    + '- Resultado de `DfibCasosReferenciaTest`: idêntico / diferente (listar)\n\n## Revisão de risco\n\n- Algum perigo mudou? sim / não\n';
  let falhas = 0;
  const caso = (nome, base, esperado, prep) => {
    g('checkout', '-q', '-B', `c${Math.random().toString(36).slice(2, 8)}`, 'main');
    prep(); commit(nome);
    const r = roda(base);
    const ok = r.status === esperado;
    if (!ok) falhas++;
    console.log(`${ok ? 'ok  ' : 'FAIL'} ${nome}: exit ${r.status} (esperado ${esperado})${ok ? '' : `\n${r.stdout}${r.stderr}`}`);
  };
  try {
    g('init', '-q', '-b', 'main'); put('README.md', 'x\n');
    put('memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0009.md', CR_BOM); commit('base');
    caso('fora do núcleo → T0', 'main', 0, () => put('Modules/DiagnosticoFibro/Http/routes.php', '<?php\n'));
    caso('núcleo sem CR → 1', 'main', 1, () => put('Modules/DiagnosticoFibro/Core/Wpi.php', '<?php\n'));
    caso('núcleo com CR preenchido → 0', 'main', 0, () => {
      put('Modules/DiagnosticoFibro/Resources/js/Regulado/Conta.tsx', 'x\n');
      put('memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0001.md', CR_BOM);
    });
    caso('núcleo com CR copiado do modelo sem preencher → 1', 'main', 1, () => {
      put('Modules/DiagnosticoFibro/Core/Sss.php', '<?php\n');
      put('memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0002.md', CR_MODELO);
    });
    caso('núcleo + só EDITA um CR antigo → 1', 'main', 1, () => {
      put('Modules/DiagnosticoFibro/Core/Regioes.php', '<?php\n');
      put('memory/requisitos/DiagnosticoFibro/qms/mudancas/CR-DFIB-0009.md', `${CR_BOM}\nadendo\n`);
    });
    caso('base inválida → 2 (não medi)', 'nao-existe', 2, () => put('qualquer.txt', 'x\n'));
  } finally { rmSync(dir, { recursive: true, force: true }); }
  console.log(falhas ? `selftest: ${falhas} falha(s)` : 'selftest: 6/6 ok');
  process.exit(falhas ? 1 : 0);
}

const argv = process.argv.slice(2);
if (argv.includes('--selftest')) selftest();
else {
  const i = argv.indexOf('--base');
  const base = i >= 0 ? argv[i + 1] : null;
  if (!base) { console.error('uso: dfib-classifica-pr.mjs --base <ref> | --selftest'); process.exit(2); }
  const r = classifica({ base });
  console.log(`dfib-dispositivo-gate (ADR 0458 D5)\n${r.linhas.join('\n')}`);
  process.exit(r.exit);
}
