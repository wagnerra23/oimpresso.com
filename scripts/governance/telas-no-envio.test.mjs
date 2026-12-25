#!/usr/bin/env node
/**
 * telas-no-envio.test — o reenvio só pula os testes de tela quando já passaram e nenhuma tela
 * do PR mudou. Cada caso de "pula" tem o par que obriga a rodar.
 *
 * Uso: node scripts/governance/telas-no-envio.test.mjs
 */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { decidir, ehArquivoDeTela, mudadosDoPr, ultimoTestado } from './telas-no-envio.mjs';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
let n = 0;
const caso = (nome, f) => { f(); n += 1; console.log(`ok ${nome}`); };
const SHA = 'a'.repeat(40);
const dep = (mudados, testado = { sha: SHA, run: 1 }) => ({
  buscarTestado: () => testado, arquivosMudados: () => mudados, conteudo: () => '',
});
const reenvio = { evento: 'pull_request', acao: 'synchronize' };

caso('abrir, reabrir, sair do rascunho e pedir por etiqueta rodam sem consultar nada', () => {
  const nada = { buscarTestado: () => assert.fail('não devia consultar') };
  for (const acao of ['opened', 'reopened', 'ready_for_review', 'labeled']) {
    assert.equal(decidir({ evento: 'pull_request', acao }, nada).rodar, true, acao);
  }
});
caso('agendado, push e manual rodam', () => {
  for (const evento of ['schedule', 'push', 'workflow_dispatch']) assert.equal(decidir({ evento }, {}).rodar, true, evento);
});
caso('reenvio sem tela mudada pula, com tela mudada roda', () => {
  assert.equal(decidir(reenvio, dep(['app/Utils/Util.php', 'memory/x.md'])).rodar, false);
  assert.equal(decidir(reenvio, dep([])).rodar, false);
  const r = decidir(reenvio, dep(['memory/x.md', 'Modules/Fiscal/Resources/js/Pages/Das/Index.tsx']));
  assert.equal(r.rodar, true);
  assert.match(r.motivo, /Das\/Index\.tsx/);
});
caso('suíte que ainda não passou neste PR roda, mesmo sem tela mudada', () => {
  assert.equal(decidir(reenvio, dep([], null)).rodar, true);
});
caso('erro na consulta ou na comparação roda', () => {
  const erro = () => { throw new Error('fora do ar'); };
  assert.equal(decidir(reenvio, { ...dep([]), buscarTestado: erro }).rodar, true);
  assert.equal(decidir(reenvio, { ...dep([]), arquivosMudados: erro }).rodar, true);
});
caso('o que conta como tela', () => {
  for (const f of ['resources/js/Components/Botao.tsx', 'resources/css/app.css', 'resources/views/home.blade.php',
    'e2e/portal.spec.ts', 'playwright.config.ts', 'database/seeders/VisregTenantSeeder.php',
    'tests/Browser/Fiscal/DasRenderTest.php', '.github/workflows/e2e-gate.yml', '.github/workflows/visual-regression.yml',
    'package-lock.json', 'composer.lock']) assert.equal(ehArquivoDeTela(f), true, f);
  for (const f of ['app/Utils/Util.php', 'tests/Feature/VendaTest.php', 'memory/requisitos/Fiscal/SPEC.md',
    'Modules/Fiscal/Resources/js/Pages/Das/Index.casos.md', 'database/migrations/2026_x.php']) assert.equal(ehArquivoDeTela(f), false, f);
  const c = 'app/Http/Controllers/VendaController.php';
  assert.equal(ehArquivoDeTela(c, () => "return Inertia::render('Venda/Index');"), true);
  assert.equal(ehArquivoDeTela(c, () => 'return response()->json([]);'), false);
});
caso('marca: vale a mais recente, do mesmo ramo e não vencida', () => {
  const a = (sha, created_at, head_branch = 'meu', expired = false) => ({ created_at, expired, workflow_run: { id: 7, head_sha: sha, head_branch } });
  assert.equal(ultimoTestado([a('velho', '2026-01-01'), a('novo', '2026-01-03'), a('outro', '2026-01-04', 'alheio'), a('vencido', '2026-01-05', 'meu', true)], 'meu').sha, 'novo');
  assert.equal(ultimoTestado([], 'meu'), null);
  assert.equal(ultimoTestado(undefined, 'meu'), null);
});

caso('git de verdade: trazer o main não conta, mexer na tela do PR conta', () => {
  const dir = mkdtempSync(join(tmpdir(), 'telas-no-envio-'));
  try {
    const g = (...a) => execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@t', '-c', 'commit.gpgsign=false', ...a], { cwd: dir, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
    const grava = (f, s) => { mkdirSync(dirname(join(dir, f)), { recursive: true }); writeFileSync(join(dir, f), s); g('add', '-A'); g('commit', '-qm', f); return g('rev-parse', 'HEAD'); };
    const mergeRef = () => { g('checkout', '-q', '--detach', 'main'); g('merge', '-q', '--no-ff', '-m', 'merge', 'pr'); };
    g('init', '-q', '-b', 'main');
    grava('resources/js/Pages/A/Index.tsx', '1'); grava('resources/js/Pages/B/Index.tsx', '1');
    g('checkout', '-qb', 'pr');
    const testado = grava('resources/js/Pages/A/Index.tsx', '2');
    g('checkout', '-q', 'main'); grava('resources/js/Pages/B/Index.tsx', '2');
    g('checkout', '-q', 'pr'); g('merge', '-q', '-m', 'traz main', 'main'); grava('app/Util.php', '1');
    mergeRef();
    assert.deepEqual(mudadosDoPr(testado, dir), ['app/Util.php']);
    g('checkout', '-q', 'pr'); grava('resources/js/Pages/A/com espaço.tsx', '1'); mergeRef();
    assert.deepEqual(mudadosDoPr(testado, dir).sort(), ['app/Util.php', 'resources/js/Pages/A/com espaço.tsx']);
    g('checkout', '-q', 'pr');
    assert.throws(() => mudadosDoPr(testado, dir), /não é o merge/);
    assert.throws(() => mudadosDoPr('--upload-pack=x', dir), /inválido/);
  } finally { rmSync(dir, { recursive: true, force: true }); }
});

caso('fiação: cada suíte decide, só marca quando passou, e roda todo dia no main', () => {
  const ler = (f) => readFileSync(join(ROOT, '.github/workflows', f), 'utf8');
  const visual = ler('visual-regression.yml'); const e2e = ler('e2e-gate.yml'); const pedido = ler('telas-a-pedido.yml');
  for (const [src, suites] of [[visual, ['navegador', 'tema-escuro']], [e2e, ['e2e']]]) {
    for (const s of suites) assert.ok(src.includes(`telas-no-envio.mjs --suite=${s}\n`), s);
    const marcas = src.match(/- name: Guardar a marca\n\s+if: success\(\) && /g) ?? [];
    assert.equal(marcas.length, suites.length);
    assert.match(src, /^ {2}schedule:\n/m);
    assert.match(src, /^ {2}workflow_call:/m);
    assert.doesNotMatch(src, /types: \[[^\]]*labeled/);
  }
  assert.match(pedido, /types: \[labeled\]/);
  assert.equal((pedido.match(/if: \$\{\{ github\.event\.label\.name == 'testar-telas' \}\}/g) ?? []).length, 2);
});

console.log(`telas-no-envio: ${n} casos passaram`);
