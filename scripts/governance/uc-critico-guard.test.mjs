// Teste de mordida do uc-critico-guard: repositório git temporário, um commit base e um PR por cenário.
// Roda: node --test scripts/governance/uc-critico-guard.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const SCRIPT = join(dirname(fileURLToPath(import.meta.url)), 'uc-critico-guard.mjs');
const CASOS = 'resources/js/Pages/Vendas/Show.casos.md';
const TESTE = 'tests/Feature/VendasContratoTest.php';

const caso = (id, tag, aceite) => `## ${id} · Título ${tag}\n- **Aceite:** ${aceite}\n- **Status: 🧪**\n`;
const BASE = {
  [CASOS]: '# Vendas\n\n' + caso('UC-VND-01', '`[T0]`', 'Outra empresa não vê.') + '\n' + caso('UC-VND-02', '`[must]`', 'Lista abre.') + '\n',
  [TESTE]: "<?php\nit('UC-VND-01 outra empresa não vê', function () {});\nit('UC-VND-02 lista abre', function () {});\n",
};

function repo(mudancas, baseExtra = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'uc-critico-'));
  const g = (...a) => {
    const r = spawnSync('git', a, { cwd: dir, encoding: 'utf8' });
    assert.equal(r.status, 0, r.stderr);
  };
  const escrever = (arqs) => {
    for (const [p, c] of Object.entries(arqs)) {
      mkdirSync(join(dir, dirname(p)), { recursive: true });
      if (c === null) rmSync(join(dir, p));
      else writeFileSync(join(dir, p), c);
    }
  };
  g('init', '-q', '-b', 'main');
  g('config', 'user.email', 't@t');
  g('config', 'user.name', 't');
  escrever({ ...BASE, ...baseExtra });
  g('add', '-A');
  g('commit', '-qm', 'base');
  g('checkout', '-qb', 'pr');
  escrever(mudancas);
  g('add', '-A');
  g('commit', '-qm', 'pr', '--allow-empty');
  const r = spawnSync(process.execPath, [SCRIPT, '--cwd', dir, '--base', 'main', '--head', 'HEAD', '--json'], { encoding: 'utf8' });
  rmSync(dir, { recursive: true, force: true });
  assert.equal(r.status, 0, r.stderr);
  return JSON.parse(r.stdout).map((a) => `${a.regra} ${a.uc}`);
}

const semUc01 = BASE[CASOS].replace(caso('UC-VND-01', '`[T0]`', 'Outra empresa não vê.') + '\n', '');

test('caso e teste novos não disparam', () => {
  assert.deepEqual(repo({
    [CASOS]: BASE[CASOS] + caso('UC-VND-03', '`[V0]`', 'Total bate.'),
    [TESTE]: BASE[TESTE] + "it('UC-VND-03 total bate', function () {});\n",
  }), []);
});

test('R1 caso crítico removido', () => {
  assert.deepEqual(repo({ [CASOS]: semUc01 }), ['R1 UC-VND-01']);
});

test('caso crítico movido para outro casos.md não dispara', () => {
  assert.deepEqual(repo({
    [CASOS]: semUc01,
    'resources/js/Pages/Vendas/Index.casos.md': caso('UC-VND-01', '`[T0]`', 'Outra empresa não vê.'),
  }), []);
});

test('R2 caso perdeu a marca crítica', () => {
  assert.deepEqual(repo({ [CASOS]: BASE[CASOS].replace('`[T0]`', '`[must]`') }), ['R2 UC-VND-01']);
});

test('R3 Aceite do caso crítico mudou; só espaço não dispara', () => {
  assert.deepEqual(repo({ [CASOS]: BASE[CASOS].replace('Outra empresa não vê.', 'Superadmin vê todas.') }), ['R3 UC-VND-01']);
  assert.deepEqual(repo({ [CASOS]: BASE[CASOS].replace('Outra empresa não vê.', 'Outra  empresa não vê. ') }), []);
});

test('caso NÃO crítico removido não dispara', () => {
  assert.deepEqual(repo({ [CASOS]: BASE[CASOS].replace(caso('UC-VND-02', '`[must]`', 'Lista abre.'), '') }), []);
});

test('R4 teste do caso crítico removido; renomeado com o id não dispara', () => {
  assert.deepEqual(repo({ [TESTE]: BASE[TESTE].replace("it('UC-VND-01 outra empresa não vê', function () {});\n", '') }), ['R4 UC-VND-01']);
  assert.deepEqual(repo({ [TESTE]: BASE[TESTE].replace('outra empresa não vê', 'empresa 99 não vê a 98') }), []);
});

test('R4 teste do caso crítico ganhou skip', () => {
  assert.deepEqual(repo({ [TESTE]: BASE[TESTE].replace("function () {});\nit('UC-VND-02", "function () {})->skip('depois');\nit('UC-VND-02") }), ['R4 UC-VND-01']);
});

test('prototipo-ui fica de fora', () => {
  const proto = 'prototipo-ui/cowork/x/Show.casos.md';
  // Caso crítico só no protótipo: removê-lo ou mudar o Aceite não dispara.
  const base = { [proto]: caso('UC-PRT-01', '`[T0]`', 'x') };
  assert.deepEqual(repo({ [proto]: caso('UC-PRT-01', '`[T0]`', 'y') }, base), []);
  assert.deepEqual(repo({ [proto]: null }, base), []);
});
