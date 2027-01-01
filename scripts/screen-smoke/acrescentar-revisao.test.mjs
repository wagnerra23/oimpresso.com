// Bite-test do passo que leva a revisão ao main: roda o `run:` REAL do YAML em bash, num repositório
// temporário, sem token (o passo para antes do push). Caso de origem: PR #13843, que só apagava.
import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repo = fileURLToPath(new URL('../../', import.meta.url));
const yaml = fs.readFileSync(path.join(repo, '.github/workflows/screen-smoke-after-merge.yml'), 'utf8').replaceAll('\r\n', '\n');
const passo = yaml.match(/- name: Aplicar review\.md no canon[^\n]*\n[\s\S]*?\n {8}run: \|\n((?: {10}[^\n]*\n|\n)+)/);
assert.ok(passo, 'passo "Aplicar review.md no canon" não encontrado');
const script = passo[1].replace(/^ {10}/gm, '');

const CABECALHO = '# Review visual — x\n\n> Append-only por round.\n';
const round = (n, run) => `\n## Round ${n} — 2026-12-31T00:00:00.000Z\n\n- **status:** pending-wagner\n- **run:** ${run} · rota \`/sells\`\n`;
const CORE = 'resources/js/Pages/Sells/Index.review.md';
const MODULO = 'Modules/Producao/Resources/js/Pages/Producao/Pessoas/Index.review.md';

/** main e artifact: {caminho: texto}. Devolve como o main ficou. */
function rodar(main, artifact, run = '300') {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'revisao-'));
  const gravar = (base, arquivos) => Object.entries(arquivos).forEach(([p, t]) => {
    fs.mkdirSync(path.dirname(path.join(dir, base, p)), { recursive: true });
    fs.writeFileSync(path.join(dir, base, p), t);
  });
  try {
    gravar('', { ...main, 'scripts/screen-smoke/acrescentar-revisao.mjs': fs.readFileSync(path.join(repo, 'scripts/screen-smoke/acrescentar-revisao.mjs'), 'utf8') });
    execFileSync('git', ['init', '-q'], { cwd: dir });
    gravar('_smoke_artifacts', { 'storage/screen-smoke/log.md': 'x', ...artifact });
    const r = spawnSync('bash', ['-e', '-c', script], { cwd: dir, encoding: 'utf8', env: { ...process.env, RUN_ID: run, BOT_PAT: '', SCREENS: 'x' } });
    const ler = (p) => (fs.existsSync(path.join(dir, p)) ? fs.readFileSync(path.join(dir, p), 'utf8') : null);
    return { status: r.status, saida: r.stdout + r.stderr, core: ler(CORE), modulo: ler(MODULO) };
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
}

// O #13843: o main ganhou o round do run 200 depois do commit testado, e este run não escreveu nada.
const main = CABECALHO + round(1, 100) + round(2, 200);
let r = rodar({ [CORE]: main }, { [CORE]: CABECALHO + round(1, 100) });
assert.equal(r.status, 0, r.saida);
assert.equal(r.core, main, 'a revisão que já estava no main sumiu');
assert.match(r.saida, /nenhum round novo/);

// Com round deste run: entra no fim, com o número seguinte, e o do meio do caminho fica.
r = rodar({ [CORE]: main }, { [CORE]: CABECALHO + round(1, 100) + round(2, 300) });
assert.equal(r.status, 0, r.saida);
assert.equal(r.core, main + round(3, 300));
assert.match(r.saida, /COWORK_BOT_PAT ausente/, 'com round novo o passo tem de seguir até o PR');

// Decisão já escrita no main não volta atrás.
const decidido = main.replace('pending-wagner', 'approved');
r = rodar({ [CORE]: decidido }, { [CORE]: CABECALHO + round(1, 100) + round(2, 300) });
assert.equal(r.core, decidido + round(3, 300));

// Primeira revisão da tela, em módulo; e o mesmo run repetido não duplica.
r = rodar({}, { [MODULO]: CABECALHO + round(1, 300) });
assert.equal(r.modulo, CABECALHO + round(1, 300));
r = rodar({ [CORE]: main + round(3, 300) }, { [CORE]: CABECALHO + round(1, 300) });
assert.equal(r.core, main + round(3, 300));

// Run 30 não é o run 300, e sem número de run o passo reprova em vez de dizer que não há nada.
r = rodar({ [CORE]: main }, { [CORE]: CABECALHO + round(1, 300) }, '30');
assert.equal(r.core, main);
r = rodar({ [CORE]: main }, { [CORE]: CABECALHO + round(1, 300) }, '');
assert.equal(r.status, 1, r.saida);

console.log('ok — acrescentar-revisao: 7 casos');
