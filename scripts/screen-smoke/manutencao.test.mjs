/**
 * Deploy que entra em manutenção com o smoke em andamento (run 52834099837, 2026-12-30: 16 de 47
 * rotas com HTTP 503 saíram QUEBRADO). Roda o smoke.mjs de verdade, em processo filho, com
 * `@playwright/test` trocado por um navegador falso: sem rede, sem Chromium, sem dependência.
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { ehManutencao, vereditoDaRota } from './veredito.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const TELA = 'resources/js/Pages/Sells/Create.tsx';
const ROTA = '/sells/create';

// ── O que é manutenção. Cabeçalhos medidos em produção em 2026-08-26 (Retry-After: 60, Refresh: 15).
const deploy = { 'retry-after': '60', refresh: '15' };
assert.equal(ehManutencao(503, deploy), true);
assert.equal(ehManutencao(503, {}), false, 'abort(503) da aplicação não é manutenção');
assert.equal(ehManutencao(503, { 'retry-after': '60' }), false, 'servidor sobrecarregado pode mandar só Retry-After');
assert.equal(ehManutencao(503, { refresh: '15' }), false);
assert.equal(ehManutencao(200, deploy), false);
assert.equal(ehManutencao(503, undefined), false);
// O sinal só existe enquanto TODO `artisan down` do deploy passar os dois parâmetros.
const downs = ['.github/workflows/deploy.yml', 'scripts/deploy/janela-remota.sh']
  .map((f) => fs.readFileSync(path.join(HERE, '../..', f), 'utf8')).join('\n')
  .split('\n').filter((l) => !l.trim().startsWith('#')).flatMap((l) => l.match(/php artisan down [^|")]*/g) || []);
assert.ok(downs.length >= 6, `esperava os artisan down do deploy.yml e da troca, achei ${downs.length}`);
for (const d of downs) assert.ok(/--retry=\d+/.test(d) && /--refresh=\d+/.test(d), `artisan down sem --retry/--refresh: ${d}`);

// ── Veredito: a manutenção não esconde outro erro.
const url503 = 'https://oimpresso.com/sells/data';
const recurso = { rotaPath: '/sells', auth: true, finalUrl: 'https://oimpresso.com/sells', httpStatus: 200, loadErr: null, renderizou: false, det: null,
  consoleErros: [{ texto: 'Failed to load resource: the server responded with a status of 503 ()', origem: url503 }], vision: { severidade: 'aviso' }, recursosEmManutencao: [url503] };
assert.equal(vereditoDaRota(recurso).verdict, 'MANUTENCAO');
assert.equal(vereditoDaRota({ ...recurso, recursosEmManutencao: [] }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recurso, httpStatus: 500 }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recurso, loadErr: 'net::ERR_ABORTED' }).verdict, 'QUEBRADO');
assert.equal(vereditoDaRota({ ...recurso, consoleErros: [...recurso.consoleErros, { texto: 'pageerror: x', origem: '' }] }).verdict, 'QUEBRADO');

// ── O smoke inteiro. FALSO = { caminho: [respostas] }; a última se repete; sem entrada = 200.
//   manut = artisan down · 503 = outro 503 · recurso = tela 200 com recurso em manutenção
//   envio = /login abre, mas o POST pega a manutenção
const FALSO = `
const filas = JSON.parse(process.env.FALSO);
const DEPLOY = { 'retry-after': '60', refresh: '15' };
const campo = { or: () => campo, first: () => campo, fill: async () => {}, click: async () => {}, allInnerTexts: async () => [] };
const novaPagina = () => {
  let url = ''; let tipo = 'ok'; const ouvintes = {};
  const emitir = (ev, x) => (ouvintes[ev] || []).forEach((f) => f(x));
  const recusar = (u) => {
    emitir('response', { status: () => 503, headers: () => DEPLOY, url: () => u });
    emitir('console', { type: () => 'error', text: () => 'Failed to load resource: the server responded with a status of 503 ()', location: () => ({ url: u }) });
  };
  return {
    on: (ev, f) => { (ouvintes[ev] ||= []).push(f); }, close: async () => {}, getByLabel: () => campo, getByRole: () => campo, locator: () => campo,
    goto: async (u) => {
      url = u; if (u === 'about:blank') return null;
      const p = new URL(u).pathname; const fila = filas[p] || ['ok'];
      tipo = fila.length > 1 ? fila.shift() : fila[0];
      console.log('FALSO abriu ' + p + ' ' + tipo);
      if (tipo === 'manut') recusar(u);
      if (tipo === 'recurso') recusar(u + '/dados');
      const status = tipo === 'manut' ? 503 : /^\\d+$/.test(tipo) ? Number(tipo) : 200;
      return { status: () => status, headers: () => (tipo === 'manut' ? DEPLOY : {}) };
    },
    url: () => url, waitForLoadState: async () => {}, waitForFunction: async () => {},
    waitForURL: async () => { if (tipo === 'envio') { recusar(url); throw new Error('ficou em /login'); } },
    setViewportSize: async () => {}, waitForTimeout: async () => {}, screenshot: async () => {},
    evaluate: async () => ({ titulo: true, conteudo: true, shell: true, textoLen: 99 }),
  };
};
export const chromium = { launch: async () => ({ newContext: async () => ({ newPage: async () => novaPagina(), route: async () => {} }), close: async () => {} }) };
`;
const HOOKS = `export async function resolve(s, c, n) {
  return s === '@playwright/test' ? { url: ${JSON.stringify(`data:text/javascript,${encodeURIComponent(FALSO)}`)}, shortCircuit: true } : n(s, c);
}`;
const REGISTRO = `import { register } from 'node:module'; register(${JSON.stringify(`data:text/javascript,${encodeURIComponent(HOOKS)}`)});`;

function smoke(filas, extra = {}) {
  const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'smoke-manut-'));
  try {
    const reg = path.join(cwd, 'registro.mjs');
    fs.writeFileSync(reg, REGISTRO);
    const env = { ...process.env, FALSO: JSON.stringify(filas), SCREENS: TELA, SMOKE_BASE_URL: 'https://smoke.invalid', SMOKE_PROD_USER: 'u', SMOKE_PROD_PASS: 'p', SMOKE_INTERVALO_MS: '0',
      SMOKE_TETO_MANUTENCAO_MS: '20000', SMOKE_PAUSA_MANUTENCAO_MS: '5', OPENAI_API_KEY: '', GITHUB_STEP_SUMMARY: '', GITHUB_RUN_ID: 't', SMOKE_OUT_DIR: 'saida', ...extra };
    const r = spawnSync(process.execPath, ['--import', pathToFileURL(reg).href, path.join(HERE, 'smoke.mjs')], { cwd, env, encoding: 'utf8', timeout: 60000 });
    const ler = (p) => (fs.existsSync(path.join(cwd, p)) ? fs.readFileSync(path.join(cwd, p), 'utf8') : '');
    return { rc: r.status, log: r.stdout + r.stderr, resumo: ler('saida/smoke-t.md'), review: ler(TELA.replace('.tsx', '.review.md')) };
  } finally {
    fs.rmSync(cwd, { recursive: true, force: true });
  }
}
const aberturas = (r, p) => r.log.split('\n').filter((l) => l.startsWith(`FALSO abriu ${p} `)).length;
const CURTO = { SMOKE_TETO_MANUTENCAO_MS: '60', SMOKE_PAUSA_MANUTENCAO_MS: '20' };

for (const SCREENS of [TELA, '__CLIENTES__']) {
  // A manutenção acaba: a rota é reaberta, medida, e o job sai verde.
  let r = smoke({ [ROTA]: ['manut', 'manut', 'ok'] }, { SCREENS });
  assert.match(r.log, /sells-create: (OK|AVISO)/, r.log);
  assert.equal(aberturas(r, ROTA), 3);
  assert.equal(r.rc, 0, r.log);

  // Não acaba no teto: não medida, sem acusar a tela, sem review, e o job não fica verde.
  r = smoke({ [ROTA]: ['manut'] }, { SCREENS, ...CURTO });
  assert.match(r.log, /sells-create: MANUTENCAO/, r.log);
  assert.doesNotMatch(r.log, /QUEBRADO/);
  assert.match(r.log, /::error title=NÃO MEDIDO \(manutenção\)::1 de/);
  assert.match(r.resumo, /NÃO MEDIDO por manutenção.*sells-create/);
  assert.equal(r.review, '');
  assert.equal(r.rc, 1, 'rota não medida não pode sair verde');
  if (SCREENS === '__CLIENTES__') assert.match(r.log, /ALERT smoke-clientes cliente=rota-livre .*sells-create=MANUTENCAO/);

  // 503 que não é manutenção: vermelho na primeira abertura, sem esperar.
  r = smoke({ [ROTA]: ['503', 'ok'] }, { SCREENS });
  assert.match(r.log, /sells-create: QUEBRADO/, r.log);
  assert.equal(aberturas(r, ROTA), 1);
  assert.equal(r.rc, 1);
}

// O teto é do run inteiro: gasto na primeira rota, as outras abrem uma vez só e são medidas se puderem.
let r = smoke({ '/home': ['manut'], '/sells': ['manut'] }, CURTO);
assert.ok(aberturas(r, '/home') > 1, r.log);
assert.equal(aberturas(r, '/sells'), 1, r.log);
assert.match(r.log, /sells-create: (OK|AVISO)/);
assert.equal(r.rc, 1);

// Uma tela quebrada e outra em manutenção: as duas mensagens saem.
r = smoke({ '/sells': ['manut'], [ROTA]: ['500'] }, CURTO);
assert.match(r.log, /::error title=NÃO MEDIDO \(manutenção\)/, r.log);
assert.match(r.log, /::error::Smoke QUEBRADO/);
assert.equal(r.rc, 1);

// A manutenção começa com a tela aberta: mede de novo.
r = smoke({ [ROTA]: ['recurso', 'manut', 'ok'] });
assert.match(r.log, /sells-create: (OK|AVISO)/, r.log);
assert.equal(r.rc, 0, r.log);

// Login em manutenção, na abertura e no envio do formulário: espera e entra.
for (const fila of [['manut', 'ok'], ['envio', 'manut', 'ok']]) {
  r = smoke({ '/login': fila });
  assert.match(r.log, /login OK/, r.log);
  assert.equal(r.rc, 0, r.log);
}
// Sem fim no teto: reprova sem culpar a credencial.
r = smoke({ '/login': ['manut'] }, CURTO);
assert.match(r.log, /CANARIO.*manutenção na hora do login/, r.log);
assert.doesNotMatch(r.log, /segredo ou conta invalidos/);
assert.equal(r.rc, 1);

console.log('manutencao.test: OK — espera a manutenção e reabre; no teto sai não medida e reprova; outro 503 segue QUEBRADO.');
