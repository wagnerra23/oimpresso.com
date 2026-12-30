// Bite-test da fila do screen-smoke-after-merge: run de deploy sem sucesso não pode tirar da fila
// o smoke do último deploy bom. Avalia a expressão REAL de `concurrency.group` (lida do YAML) e
// simula a regra do GitHub: um run rodando e um pendente por grupo; o novo troca o pendente.
// Limite: a simulação supõe essa regra, não a mede. Sem js-yaml: a lane não instala dependência.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const WF = new URL('../../.github/workflows/screen-smoke-after-merge.yml', import.meta.url);
const bloco = readFileSync(WF, 'utf8').match(/^concurrency:\r?\n  group: (.+?)\r?\n  cancel-in-progress: (\w+)/m);
assert.ok(bloco, 'bloco concurrency não encontrado no workflow');
assert.equal(bloco[2], 'false', 'o smoke em andamento não pode ser cancelado');

/** Avalia o valor de `group`. Os operadores usados (==, !=, &&, ||) valem igual em JS. */
function grupoDe(valor, github) {
  const m = valor.match(/^\$\{\{ (.+) \}\}$/);
  if (!m) return valor;
  const format = (f, ...a) => f.replace(/\{(\d+)\}/g, (_, i) => a[i]);
  return new Function('github', 'format', `return ${m[1]};`)(github, format);
}

const evento = (run_id, conclusion) => ({ run_id, event_name: 'workflow_run', event: { workflow_run: { conclusion } } });
const manual = (run_id) => ({ run_id, event_name: 'workflow_dispatch', event: { workflow_run: {} } });

/** O primeiro run ocupa o grupo enquanto os outros chegam. Devolve quem não foi descartado. */
function sobrevivem(valor, runs) {
  const grupos = new Map();
  for (const r of runs) {
    const g = grupoDe(valor, r);
    const f = grupos.get(g);
    if (!f) grupos.set(g, { rodando: r.run_id, pendente: null });
    else f.pendente = r.run_id;
  }
  return [...grupos.values()].flatMap((f) => [f.rodando, f.pendente]).filter(Boolean);
}

const atual = bloco[1];
const antigo = 'screen-smoke';

// Deploy bom e disparo manual dividem a fila: nunca dois smokes ao mesmo tempo.
assert.equal(grupoDe(atual, evento(1, 'success')), 'screen-smoke');
assert.equal(grupoDe(atual, manual(2)), 'screen-smoke');

// Qualquer outra conclusão sai da fila, cada run no próprio grupo.
for (const c of ['cancelled', 'failure', 'skipped', 'timed_out', 'startup_failure', 'action_required']) {
  assert.notEqual(grupoDe(atual, evento(3, c)), 'screen-smoke', c);
  assert.notEqual(grupoDe(atual, evento(3, c)), grupoDe(atual, evento(4, c)), c);
}

// O caso medido em 28 e 29/12/2026: smoke rodando, deploy bom pendente, deploy cancelado depois.
const caso = [evento(10, 'success'), evento(11, 'success'), evento(12, 'cancelled')];
assert.ok(sobrevivem(atual, caso).includes(11), 'o smoke do último deploy bom saiu da fila');
// Controle: com o grupo fixo de antes, a mesma sequência perde o run 11.
assert.ok(!sobrevivem(antigo, caso).includes(11), 'a simulação não reproduz o defeito antigo');

// Deploy bom mais novo continua trocando o pendente: a fila não cresce.
assert.deepEqual(sobrevivem(atual, [10, 11, 12, 13].map((n) => evento(n, 'success'))), [10, 13]);

console.log('fila-do-smoke.test: OK — deploy sem sucesso não ocupa a fila do smoke.');
