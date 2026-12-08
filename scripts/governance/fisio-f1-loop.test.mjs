#!/usr/bin/env node
// @covers-us US-FISIO-001
// @covers-us US-FISIO-012
// Fecha o loop da F1 do Fisio (feature `f1-constancia`).
//
// ÂNCORA EXTERNA (o DoD escrito no SPEC, não o código):
//   US-FISIO-001 — "trio requirements.md · plan.md · tasks.md em features/f1-constancia/ com as
//                   US-FISIO-001..012 ligadas, e `npm run feature:lint:check` sem erro."
//   US-FISIO-012 — "Âncoras `Implementado em:` com `verificado@sha7` (ADR 0273)" nas US da F1.
//
// Roda o feature-lint REAL sobre a pasta da F1 (comportamento do lint sobre esta feature, não
// presença de arquivo) e confere as âncoras do SPEC. Cada prova tem controle negativo: uma cópia
// do trio sem `tasks.md` tem de reprovar, e uma âncora `_pendente_` tem de ser vista como aberta —
// sem isso, um lint que não lesse nada passaria verde.
import { cpSync, mkdtempSync, readFileSync, rmSync, unlinkSync, writeFileSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { lintFeature } from './feature-lint.mjs';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const SPEC_PATH = join(ROOT, 'memory', 'requisitos', 'Fisio', 'SPEC.md');
const F1 = join(ROOT, 'memory', 'requisitos', 'Fisio', 'features', 'f1-constancia');
const F1_US = Array.from({ length: 12 }, (_, i) => `US-FISIO-${String(i + 1).padStart(3, '0')}`);

let fails = 0;
const ok = (nome, cond, extra = '') => {
  console.log(`  ${cond ? '[OK]' : '[FAIL]'} ${nome}${cond ? '' : ` — ${extra}`}`);
  if (!cond) fails++;
};

const spec = readFileSync(SPEC_PATH, 'utf8');

// ── US-FISIO-001: o trio passa no lint e liga as 12 US ─────────────────────────
const real = lintFeature(F1, { specText: spec });
const erros = real.issues.filter((i) => i.level === 'erro');
ok('F1: feature-lint sem erro', erros.length === 0, erros.map((e) => `${e.code}: ${e.msg}`).join(' | '));
ok('F1: requirements liga US-FISIO-001..012', F1_US.every((u) => real.us.includes(u)), `us=${real.us.join(',')}`);
ok('F1: tem critério de aceite e tarefas', real.acs > 0 && real.tasks > 0, `acs=${real.acs} tasks=${real.tasks}`);

// controle negativo: mesma pasta sem tasks.md reprova
const tmp = mkdtempSync(join(tmpdir(), 'fisio-f1-'));
try {
  const copia = join(tmp, 'memory', 'requisitos', 'Fisio', 'features', 'f1-constancia');
  mkdirSync(copia, { recursive: true });
  cpSync(F1, copia, { recursive: true });
  writeFileSync(join(tmp, 'memory', 'requisitos', 'Fisio', 'SPEC.md'), spec, 'utf8');
  unlinkSync(join(copia, 'tasks.md'));
  const quebrada = lintFeature(copia, { specText: spec });
  ok('controle: trio sem tasks.md reprova', quebrada.issues.some((i) => i.level === 'erro' && i.code === 'trio-incompleto'));
  const semSpec = lintFeature(join(ROOT, 'memory', 'requisitos', 'Fisio', 'features', 'f1-constancia'), { specText: spec.replaceAll('US-FISIO-007', 'US-FISIO-XXX') });
  ok('controle: US ausente do SPEC reprova', semSpec.issues.some((i) => i.code === 'us-fora-do-spec'));
} finally {
  rmSync(tmp, { recursive: true, force: true });
}

// ── US-FISIO-012: toda US da F1 tem âncora fechada no SPEC ───────────────────
function ancora(texto, us) {
  const ini = texto.indexOf(`### ${us} `);
  if (ini < 0) return null;
  const fim = texto.indexOf('\n### ', ini + 1);
  const bloco = texto.slice(ini, fim < 0 ? undefined : fim);
  const linha = bloco.split('\n').find((l) => l.startsWith('**Implementado em:**'));
  return linha ?? null;
}
// aberta = o VALOR da âncora é `_pendente_` (início da linha), não a palavra citada na prosa
const aberta = (linha) => !linha || /^\*\*Implementado em:\*\*\s*_pendente_/.test(linha);

for (const us of F1_US) {
  const linha = ancora(spec, us);
  ok(`${us}: âncora "Implementado em:" fechada`, !aberta(linha), linha ?? '(sem linha)');
}
ok('F1: ao menos uma âncora carrega verificado@sha7',
  F1_US.some((us) => /verificado@[0-9a-f]{7}/.test(ancora(spec, us) ?? '')));

// controle negativo: o leitor de âncora vê `_pendente_` como aberta
const falso = spec.replace(/(### US-FISIO-003 [^\n]*\n\n)\*\*Implementado em:\*\*[^\n]*/, '$1**Implementado em:** _pendente_');
ok('controle: âncora _pendente_ é lida como aberta', aberta(ancora(falso, 'US-FISIO-003')));

console.log(fails === 0 ? '\nfisio-f1-loop: OK' : `\nfisio-f1-loop: ${fails} falha(s)`);
process.exit(fails === 0 ? 0 : 1);
