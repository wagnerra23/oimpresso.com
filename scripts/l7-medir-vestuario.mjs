// Medição do lote 7 (Vestuário). Só vive na branch de medição, não vai para main.
// uso: node scripts/l7-medir-vestuario.mjs design|prod --out DIR [--base-url U --user-id N]
import { chromium } from 'playwright';
import { mkdirSync, writeFileSync, readFileSync } from 'node:fs';
import { sondaCanonica, servirEspelho, aplicarMarcasTema } from './design/design-diff-lote.mjs';
const lado = process.argv[2];
const arg = (n, d) => { const i = process.argv.indexOf(n); return i > 0 ? process.argv[i + 1] : d; };
const out = arg('--out', 'storage/l7'); mkdirSync(out, { recursive: true });
const base = arg('--base-url', 'http://127.0.0.1:8000'); const uid = arg('--user-id', '1');
const probe = sondaCanonica();
const ROLES = {
  etiquetas: {
    prod: { title: 'h1', primary: '[data-contract="lote"] button[data-slot="button"]:last-of-type', cartao: '[data-slot="card"]' },
    design: { title: 'h1', primary: '.vst-h-acts button:last-of-type', cartao: '.vst-lote' } },
  remarcacao: {
    prod: { title: 'h1', primary: '[data-contract="filtro"] button[data-variant="default"]', tableRow: '[data-contract="previa"] tbody tr', cartao: '[data-slot="card"]' },
    design: { title: 'h1', primary: '[data-contract="filtro"] .btn.primary', tableRow: '[data-contract="previa"] tbody tr', cartao: 'section.card' } },
};
// Leituras próprias por seção: complemento da sonda, mesma função nos dois lados.
const EXTRA = `(() => { const v = e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const s = e => { const c = getComputedStyle(e), r = e.getBoundingClientRect(); return { txt: (e.innerText || e.value || '').trim().slice(0, 60), w: Math.round(r.width), h: Math.round(r.height), font: c.fontSize + '/' + c.fontWeight, fam: c.fontFamily.split(',')[0], cor: c.color, bg: c.backgroundColor, raio: c.borderRadius, align: c.textAlign, deco: c.textDecorationLine }; };
  const all = q => [...document.querySelectorAll(q)].filter(v); const r = { vw: innerWidth, scrollW: document.documentElement.scrollWidth, secoes: {} };
  for (const k of ['cabecalho', 'config', 'filtro', 'lote', 'previa', 'historico']) { const e = all('[data-contract="' + k + '"]')[0]; r.secoes[k] = e ? { ...s(e), titulos: [...e.querySelectorAll('h1,h2,h3,[data-slot="card-title"]')].filter(v).map(s), botoes: [...e.querySelectorAll('button')].filter(v).map(s), campos: [...e.querySelectorAll('input,select')].filter(v).map(s), th: [...e.querySelectorAll('th')].filter(v).map(s), linha: [...(e.querySelector('tbody tr')?.children || [])].map(s) } : null; }
  r.dialogo = all('[role="alertdialog"],dialog[open]').map(s)[0] || null; r.h1 = all('h1').map(s); r.semRotulo = all('input,select,button').filter(e => !(e.labels?.length || e.getAttribute('aria-label') || e.getAttribute('aria-labelledby') || e.title || (e.tagName === 'BUTTON' && e.innerText.trim()))).length; return r; })()`;
const srv = lado === 'design' ? await servirEspelho() : null;
let html = null;
if (srv) { const w = {}; new Function('window', readFileSync('prototipo-ui/cowork/Wagner/vestuario-remarcacao-page.jsx', 'utf8'))(w); html = w.PROTO_HTML['vest-remarcacao']; }
const b = await chromium.launch(process.env.L7_CHROME ? { executablePath: process.env.L7_CHROME } : {}); const falhas = [];
const estavel = async (p) => { let a = -1; for (let i = 0; i < 40; i++) { const n = await p.evaluate(() => document.querySelectorAll('*').length); if (n === a) return; a = n; await p.waitForTimeout(250); } throw new Error('DOM não estabilizou'); };
async function foto(p, tela, estado, tema) {
  await p.mouse.move(1279, 450); await estavel(p);
  await p.evaluate(([src, t]) => (new Function('return ' + src)())(document, t), [aplicarMarcasTema.toString(), tema]);
  await p.waitForTimeout(600); await p.evaluate(() => document.fonts.ready.then(() => 1));
  await p.evaluate((r) => { window.__DD_ROLES = r; }, ROLES[tela][lado]);
  await p.evaluate(probe); await p.waitForTimeout(800); const snap = await p.evaluate(probe); const extra = await p.evaluate(EXTRA); const n = `${out}/${tela}.${estado}.${tema}.${lado}`;
  writeFileSync(n + '.json', JSON.stringify(typeof snap === 'string' ? JSON.parse(snap) : snap, null, 1)); writeFileSync(n + '.extra.json', JSON.stringify(extra, null, 1));
  if (lado === 'prod') { await p.addScriptTag({ path: 'node_modules/axe-core/axe.min.js' }); const v = await p.evaluate(async () => (await window.axe.run(document.querySelector('main') || document)).violations.map((x) => ({ id: x.id, impact: x.impact, nodes: x.nodes.map((n) => n.target.join(' ')).slice(0, 8) }))); writeFileSync(n + '.axe.json', JSON.stringify(v, null, 1)); }
  await p.screenshot({ path: n + '.png', fullPage: true }); console.log('ok', n, 'scrollW', extra.scrollW, 'h1', extra.h1[0]?.txt);
}
const ctxDe = (tema, extra = {}) => b.newContext({ viewport: { width: 1280, height: 900 }, colorScheme: tema, ...extra });
const abrir = async (ctx, rota) => { const p = await ctx.newPage(); p.on('console', (m) => m.type() === 'error' && console.log('  console', m.text().slice(0, 160)));
  await p.goto(`${base}/_visreg-login/${uid}?to=${encodeURIComponent(rota)}`); if (/\/login/.test(p.url())) throw new Error('login falhou ' + p.url()); return p; };
async function caso(nome, f) { try { await f(); } catch (e) { falhas.push(nome); console.log('FALHA', nome, String(e.message).slice(0, 300)); } }
await Promise.all(['light', 'dark'].map(async (tema) => {
  await caso('etiquetas ' + tema, async () => {
    const ctx = await ctxDe(tema); let p;
    if (srv) { await ctx.addInitScript(() => localStorage.setItem('oimpresso.route', 'vest-etiquetas')); p = await ctx.newPage(); await p.goto(`http://127.0.0.1:${srv.porta}/oimpresso.com.html`); await p.waitForFunction(() => window.__oiLazyDone === true, null, { timeout: 45000 }); await p.waitForSelector('[data-contract="lote"]'); await foto(p, 'etiquetas', 'lote', tema); }
    else { p = await abrir(ctx, '/vestuario/etiquetas'); await p.waitForSelector('[data-contract="lote"]'); await foto(p, 'etiquetas', 'vazio', tema);
      await p.locator('[data-contract="lote"] input:not(#copies)').first().fill('Camiseta'); await p.waitForTimeout(1500);
      const op = p.locator('[role="option"], [data-contract="lote"] li button, [data-contract="lote"] li'); await op.first().click(); await p.waitForSelector('[data-contract="lote"] input[id^="nome-"]'); await foto(p, 'etiquetas', 'lote', tema);
      const g = await p.evaluate(async () => { const o = {}; const i = { product_id: 1, nome: 'Peça teste', tamanho: 'M', preco: 10, sku: 'CB-V-P' }; for (const f of ['zpl', 'pdf']) { const x = await fetch('/vestuario/etiquetas/lote/' + f, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ items: [i], copies: 1 }) }); const b = await x.text(); o[f] = [x.status, x.headers.get('content-type'), b.length, b.slice(0, 5)]; } return o; }); console.log('geracao', tema, JSON.stringify(g)); }
    await ctx.close(); });
  await caso('remarcacao ' + tema, async () => {
    const ctx = await ctxDe(tema); let p; const T = 'remarcacao';
    if (srv) { p = await ctx.newPage(); await p.route('**/oimpresso.com.html', (q) => q.fulfill({ contentType: 'text/html; charset=utf-8', body: html })); await p.goto(`http://127.0.0.1:${srv.porta}/oimpresso.com.html`); await foto(p, T, 'aberta', tema); await p.click('[data-contract="filtro"] .btn.primary'); await foto(p, T, 'previa', tema); await p.click('#previa .btn.primary'); await foto(p, T, 'confirma', tema); await p.click('dialog .btn.primary'); await foto(p, T, 'gravada', tema); }
    else { p = await abrir(ctx, '/vestuario/remarcacao'); await p.waitForFunction(() => { const h = document.querySelector('[data-contract="historico"]'); return h && !h.innerText.includes('Carregando'); }); await foto(p, T, 'aberta', tema);
      // cada tema mexe numa coleção própria, senão um grava enquanto o outro está na prévia
      await p.fill('#rem-nome', tema === 'light' ? 'Verão24' : 'Inverno24'); await p.getByRole('button', { name: 'Ver prévia' }).click(); await p.waitForSelector('[data-contract="previa"]'); await foto(p, T, 'previa', tema);
      await p.getByRole('button', { name: 'Gravar remarcação' }).click(); await p.fill('#rem-lote', 'Liquidação ' + tema); await foto(p, T, 'confirma', tema);
      await p.getByRole('button', { name: 'Gravar', exact: true }).click(); await p.waitForSelector('[role="status"]'); await p.waitForTimeout(500); await foto(p, T, 'gravada', tema);
      p.once('dialog', (d) => d.accept()); await p.getByRole('button', { name: 'Reverter' }).first().click(); await p.waitForSelector('[role="alert"]'); await foto(p, T, 'revertida', tema); }
    await ctx.close(); });
}));
await b.close(); await srv?.fechar(); if (falhas.length) { console.log('NÃO MEDI:', falhas.join(', ')); process.exitCode = 2; }
