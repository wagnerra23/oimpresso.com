/**
 * Roda o smoke.mjs de verdade (processo filho), com `@playwright/test` trocado por um navegador
 * falso: sem rede, sem Chromium, sem dependência instalada. Trava as duas metades do contrato:
 *   • uma tela sem rota não impede medir as telas do mesmo deploy que têm rota;
 *   • tela sem rota continua reprovando (NÃO MEDIDO nunca vira verde, #7648).
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const COM_ROTA = 'resources/js/Pages/Sells/Create.tsx';
const SEM_ROTA = 'resources/js/Pages/TelaInventada/Index.tsx';

const FALSO = `
const campo = { or: () => campo, first: () => campo, fill: async () => {}, click: async () => {}, allInnerTexts: async () => [] };
const novaPagina = () => {
  let url = '';
  return {
    on() {}, close: async () => {}, getByLabel: () => campo, getByRole: () => campo, locator: () => campo,
    goto: async (u) => {
      url = u; console.log('FALSO abriu ' + new URL(u).pathname);
      const st = process.env.FALSO_500 && u.endsWith(process.env.FALSO_500) ? 500 : 200;
      return { status: () => st, headers: () => ({}) };
    },
    url: () => url, waitForURL: async () => {}, waitForLoadState: async () => {}, waitForFunction: async () => {},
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

function smoke(screens, extra = {}) {
  const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'smoke-misto-'));
  try {
    const reg = path.join(cwd, 'registro.mjs');
    fs.writeFileSync(reg, REGISTRO);
    const env = { ...process.env, SCREENS: screens, SMOKE_BASE_URL: 'https://smoke.invalid', SMOKE_PROD_USER: 'u', SMOKE_PROD_PASS: 'p', SMOKE_INTERVALO_MS: '0', OPENAI_API_KEY: '', GITHUB_STEP_SUMMARY: '', GITHUB_RUN_ID: 't', SMOKE_OUT_DIR: 'saida', ...extra };
    const r = spawnSync(process.execPath, ['--import', pathToFileURL(reg).href, path.join(HERE, 'smoke.mjs')], { cwd, env, encoding: 'utf8', timeout: 30000 });
    const ler = (p) => (fs.existsSync(path.join(cwd, p)) ? fs.readFileSync(path.join(cwd, p), 'utf8') : '');
    return { rc: r.status, log: r.stdout + r.stderr, resumo: ler('saida/smoke-t.md'), review: ler(COM_ROTA.replace('.tsx', '.review.md')) };
  } finally {
    fs.rmSync(cwd, { recursive: true, force: true });
  }
}

// Diff misto: abre a que tem rota, grava a review dela, e reprova pela outra.
let r = smoke(`${COM_ROTA},${SEM_ROTA}`);
assert.match(r.log, /FALSO abriu \/sells\/create/, `a tela com rota não foi aberta:\n${r.log}`);
assert.match(r.log, /sells-create: (OK|AVISO)/);
assert.match(r.review, /rota `\/sells\/create`/);
assert.match(r.log, /::error::NAO MEDIDO: 1 arquivo.*TelaInventada/);
assert.match(r.resumo, /NÃO MEDIDO: 1 arquivo/);
assert.ok(r.resumo.includes(SEM_ROTA), 'o resumo precisa nomear a tela não medida');
assert.equal(r.rc, 1, 'diff com tela sem rota não pode sair verde');

// Tela com rota quebrada no diff misto: as duas mensagens saem, nenhuma esconde a outra.
r = smoke(`${COM_ROTA},${SEM_ROTA}`, { FALSO_500: '/sells/create' });
assert.match(r.log, /sells-create: QUEBRADO/);
assert.match(r.log, /::error::Smoke QUEBRADO/);
assert.match(r.log, /::error::NAO MEDIDO/);
assert.equal(r.rc, 1);

// Só tela sem rota: nada a medir, não abre navegador.
r = smoke(SEM_ROTA);
assert.doesNotMatch(r.log, /FALSO abriu/);
assert.match(r.log, /::error::NAO MEDIDO/);
assert.equal(r.rc, 1);

// Só tela com rota: verde. Prova que o vermelho acima vem da tela sem rota.
r = smoke(COM_ROTA);
assert.match(r.log, /FALSO abriu \/sells\/create/);
assert.doesNotMatch(r.log, /NAO MEDIDO/);
assert.equal(r.rc, 0, r.log);

console.log('smoke-diff-misto.test: OK — tela com rota é medida; tela sem rota segue NÃO MEDIDO e reprova.');
