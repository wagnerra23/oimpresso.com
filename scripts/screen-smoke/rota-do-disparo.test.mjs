// Bite-test do campo `rota` do disparo manual do screen-smoke-after-merge. Roda o `run:` REAL do
// passo "Filtrar paths" (tirado do YAML) em bash, como o GitHub roda (`bash -e`).
// Nasceu de 2026-12-30 (run 52830504267): a validação era `printf '%s' "$ROTA" | grep -qE '^[...]*$'`.
// Com rota vazia o grep não recebe linha nenhuma e sai 1, então "vazio = todas" sempre falhava.
// Sem js-yaml: a lane não instala dependência.
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';

const WF = new URL('../../.github/workflows/screen-smoke-after-merge.yml', import.meta.url);
const linhas = readFileSync(WF, 'utf8').split(/\r?\n/);
const id = linhas.findIndex((l) => l.trim() === 'id: filter');
const ini = linhas.findIndex((l, i) => i > id && l === '        run: |');
assert.ok(id > 0 && ini > id, 'passo `filter` não encontrado no workflow');
const corpo = [];
for (const l of linhas.slice(ini + 1)) {
  if (l.trim() && !l.startsWith('          ')) break;
  corpo.push(l.slice(10));
}
const atual = corpo.join('\n');

const dir = mkdtempSync(path.join(tmpdir(), 'rota-do-disparo-'));
function disparar(script, rota) {
  writeFileSync(path.join(dir, 'passo.sh'), script);
  writeFileSync(path.join(dir, 'saida'), '');
  // Caminhos relativos ao cwd: o mesmo literal serve ao bash do Windows e ao do Linux.
  const r = spawnSync('bash', ['-e', 'passo.sh'], {
    cwd: dir, encoding: 'utf8', timeout: 20000,
    env: { ...process.env, GITHUB_EVENT_NAME: 'workflow_dispatch', GITHUB_OUTPUT: 'saida', ROTA_INPUT: rota },
  });
  assert.equal(r.error, undefined, `bash não rodou: ${r.error}`);
  return { rc: r.status, log: r.stdout + r.stderr, saida: readFileSync(path.join(dir, 'saida'), 'utf8') };
}
const aceita = (screens) => `should_smoke=true\nscreens=${screens}\n`;

try {
  // Vazio abre a lista inteira, como a descrição do campo diz.
  const vazio = disparar(atual, '');
  assert.equal(vazio.rc, 0, vazio.log);
  assert.equal(vazio.saida, aceita('__MANUAL__'));

  for (const rota of ['__MANUAL__', '__CLIENTES__', 'resources/js/Pages/Sells/Create.tsx']) {
    const r = disparar(atual, rota);
    assert.equal(r.rc, 0, r.log);
    assert.equal(r.saida, aceita(rota));
  }

  // Fora da lista de caracteres: recusa e não grava saída nenhuma.
  for (const rota of ['a b', 'a;b', '$(id)', 'a,b', 'ação', 'Sells\nscreens=x', 'Sells\n']) {
    const r = disparar(atual, rota);
    assert.equal(r.rc, 1, `aceitou ${JSON.stringify(rota)}`);
    assert.match(r.log, /::error::input 'rota' inválido/);
    assert.equal(r.saida, '');
  }

  // Controle: com a validação antiga, o vazio volta a falhar e a quebra de linha passa.
  const antigo = atual.replace(/case "\$ROTA" in[\s\S]*?esac/, () =>
    `if ! printf '%s' "$ROTA" | grep -qE '^[A-Za-z0-9/_.-]*$'; then exit 1; fi`);
  assert.notEqual(antigo, atual, 'o mutante não trocou a validação');
  assert.equal(disparar(antigo, '').rc, 1, 'o mutante não reproduz o defeito do vazio');
  assert.equal(disparar(antigo, 'Sells\nscreens=x').rc, 0, 'o mutante não reproduz a quebra de linha');
} finally {
  rmSync(dir, { recursive: true, force: true });
}

console.log('rota-do-disparo.test: OK — rota vazia abre todas; caractere fora da lista é recusado.');
