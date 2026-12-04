/**
 * MEDIÇÃO (report-only) — usabilidade das telas do ASSOCIADO/PACIENTE no celular.
 *
 * NÃO é gate e não roda na suíte (não é *.spec.ts). Instrumento sob demanda, mesmo espírito do
 * e2e/alvo-de-toque-medicao.probe.ts: mede no DOM RENDERIZADO (getBoundingClientRect /
 * getComputedStyle), nunca por classe CSS.
 *
 * COMO RODAR:
 *   cd e2e/usabilidade-associado
 *   (cd .deps && npm ci)           # 1ª vez — deps isoladas, fora do node_modules da raiz
 *   node build.mjs                 # renderiza as páginas REAIS num HTML estático (dist/)
 *   node medir.mjs                 # Chrome headless (/usr/bin/google-chrome) em 360x740 e 390x844
 *
 * Saída: resultados/medidas.json + screenshots/<viewport>/<estado>.png
 * As chamadas ao servidor (PIN, consentimento, check-in) são respondidas aqui por page.route —
 * o que se mede é a TELA, não o backend.
 */
import path from 'node:path';
import fs from 'node:fs';
import http from 'node:http';
import { fileURLToPath } from 'node:url';

const aqui = path.dirname(fileURLToPath(import.meta.url));
const deps = path.join(aqui, '.deps/node_modules');
const { chromium } = await import(path.join(deps, 'playwright-core/index.mjs'));
const AXE = path.join(deps, 'axe-core/axe.min.js');
const dist = path.join(aqui, 'dist');
const SHOTS = path.join(aqui, 'screenshots');
const OUT = path.join(aqui, 'resultados');
fs.mkdirSync(OUT, { recursive: true });

// ── servidor estático do dist/ ────────────────────────────────────────────────────
const MIME = { '.js': 'text/javascript', '.css': 'text/css', '.html': 'text/html', '.woff2': 'font/woff2', '.woff': 'font/woff' };
const srv = http.createServer((q, r) => {
  let p = decodeURIComponent(new URL(q.url, 'http://x').pathname);
  if (p === '/') p = '/index.html';
  const f = path.join(dist, p);
  if (fs.existsSync(f) && fs.statSync(f).isFile()) { r.writeHead(200, { 'content-type': MIME[path.extname(f)] ?? 'application/octet-stream' }); return fs.createReadStream(f).pipe(r); }
  if (/\.(js|json|webmanifest|png)$/.test(p)) { r.writeHead(404); return r.end(); } // service worker do Fisio etc.
  r.writeHead(200, { 'content-type': 'text/html' }); fs.createReadStream(path.join(dist, 'index.html')).pipe(r);
});
await new Promise((ok) => srv.listen(4791, '127.0.0.1', ok));
const BASE = 'http://127.0.0.1:4791/';

// ── sondas no navegador ───────────────────────────────────────────────────────────
const SONDA = () => {
  const SEL = 'a[href],button,input:not([type=hidden]),select,textarea,summary,[role=button],[role=link],[role=switch],[role=checkbox],[tabindex]:not([tabindex="-1"])';
  const vis = (el) => { const cs = getComputedStyle(el); if (cs.display === 'none' || cs.visibility === 'hidden') return false;
    if (el.closest('[aria-hidden="true"]')) return false; const r = el.getBoundingClientRect(); return r.width > 1 && r.height > 1; };
  const nome = (el) => String(el.getAttribute('aria-label') || el.innerText || el.value || el.title || el.id || '').replace(/\s+/g, ' ').trim().slice(0, 48);
  const alvos = [];
  document.querySelectorAll(SEL).forEach((el) => {
    if (el.disabled) return; if (!vis(el)) return;
    const cs = getComputedStyle(el); if (cs.position === 'absolute' && el.classList.contains('sr-only')) return;
    if (el.className && String(el.className).includes('sr-only')) return;
    const r = el.getBoundingClientRect();
    alvos.push({ nome: nome(el), tag: el.tagName.toLowerCase(), role: el.getAttribute('role') || '', w: Math.round(r.width), h: Math.round(r.height), x: Math.round(r.x), y: Math.round(r.y + scrollY) });
  });
  // vizinho mais próximo (espaço livre entre alvos)
  for (const a of alvos) {
    let g = Infinity;
    for (const b of alvos) { if (a === b) continue;
      const dx = Math.max(0, Math.max(b.x - (a.x + a.w), a.x - (b.x + b.w))); const dy = Math.max(0, Math.max(b.y - (a.y + a.h), a.y - (b.y + b.h)));
      g = Math.min(g, Math.hypot(dx, dy)); }
    a.vao = g === Infinity ? null : Math.round(g);
  }
  // fonte computada por nó de texto (ponderada por caracteres)
  const tw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const fontes = []; let n;
  while ((n = tw.nextNode())) {
    const t = n.textContent.replace(/\s+/g, ' ').trim(); if (t.length < 2) continue;
    const el = n.parentElement; if (!el || !vis(el)) continue;
    if (String(el.className).includes('sr-only') || el.closest('.sr-only')) continue;
    const cs = getComputedStyle(el);
    fontes.push({ px: parseFloat(cs.fontSize), peso: cs.fontWeight, cor: cs.color, chars: t.length, texto: t.slice(0, 60) });
  }
  const total = fontes.reduce((s, f) => s + f.chars, 0) || 1;
  const abaixo = (lim) => fontes.filter((f) => f.px < lim).reduce((s, f) => s + f.chars, 0);
  const pequenos = fontes.filter((f) => f.px < 16).map((f) => `${f.px}px · ${f.texto}`);
  return {
    vw: `${innerWidth}x${innerHeight}`,
    alturaPagina: document.scrollingElement.scrollHeight,
    telas: +(document.scrollingElement.scrollHeight / innerHeight).toFixed(2),
    alvos,
    alvosTotal: alvos.length,
    alvosAbaixo44: alvos.filter((a) => Math.min(a.w, a.h) < 44).map((a) => `${a.w}x${a.h} ${a.tag}${a.role ? '[' + a.role + ']' : ''} "${a.nome}"`),
    alvosAbaixo48: alvos.filter((a) => Math.min(a.w, a.h) < 48).length,
    alvosColados: alvos.filter((a) => a.vao !== null && a.vao < 8).map((a) => `vão ${a.vao}px "${a.nome}"`),
    fonteMin: Math.min(...fontes.map((f) => f.px)),
    pctTextoAbaixo16: +(100 * abaixo(16) / total).toFixed(1),
    pctTextoAbaixo14: +(100 * abaixo(14) / total).toFixed(1),
    textosPequenos: [...new Set(pequenos)].slice(0, 25),
    titulos: [...document.querySelectorAll('h1,h2,h3')].filter(vis).map((h) => `${h.tagName}: ${h.innerText.trim().slice(0, 40)}`),
    texto: document.body.innerText,
  };
};

// legibilidade (Flesch adaptado ao PT — Martins et al. 1996: 248,835 − 1,015·ASL − 84,6·ASW)
const silabas = (p) => Math.max(1, (p.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').match(/[aeiouy]+/g) || []).length);
function legibilidade(texto) {
  const frases = texto.split(/[.!?\n]+/).map((s) => s.trim()).filter((s) => s.split(/\s+/).length >= 3);
  const palavras = frases.join(' ').split(/\s+/).filter((w) => /[a-zà-ú]/i.test(w));
  if (palavras.length === 0) return null;
  const asl = palavras.length / frases.length; const asw = palavras.reduce((s, w) => s + silabas(w), 0) / palavras.length;
  const flesch = +(248.835 - 1.015 * asl - 84.6 * asw).toFixed(1);
  const longas = frases.filter((f) => f.split(/\s+/).length > 20).map((f) => f.slice(0, 90));
  return { palavras: palavras.length, frases: frases.length, palavrasPorFrase: +asl.toFixed(1), silabasPorPalavra: +asw.toFixed(2), flesch,
    faixa: flesch >= 75 ? 'muito fácil (≈ até 5º ano)' : flesch >= 50 ? 'fácil (6º–9º ano)' : flesch >= 25 ? 'difícil (ensino médio/superior)' : 'muito difícil', frasesLongas: longas };
}
const JARGAO = ['PIN', 'CID', 'CIPF', 'FCEE', 'LGPD', 'XP', 'QR', 'BPC', 'LOAS', 'biopsicossocial', 'teleatendimento', 'assembleia', 'ordinária', 'extraordinária', 'pauta', 'consentimento', 'revogar', 'Termo versão', '2ª via', 'IA', 'Defensoria', 'Nível', 'sequência', 'Dossiê', 'Situação', 'Desligada', 'Treino de IA', 'opcional'];
const jargao = (t) => JARGAO.filter((j) => new RegExp(`(^|[^\\p{L}])${j.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}([^\\p{L}]|$)`, 'iu').test(t));

async function axe(page) {
  await page.addScriptTag({ path: AXE });
  return page.evaluate(async () => {
    const r = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] } });
    return r.violations.map((v) => ({ id: v.id, impacto: v.impact, nos: v.nodes.length, exemplo: v.nodes.slice(0, 3).map((n) => `${n.target.join(' ')} — ${(n.any[0] || n.all[0] || n.none[0] || {}).message ?? ''}`.slice(0, 220)) }));
  });
}

// ── rotas falsas do servidor (o que o backend responderia) ─────────────────────────
const RESPOSTAS = { pin: 200, consent: 201, revogar: 200, checkin: 201 };
async function rotas(page, estado) {
  await page.route('**/paciente/**', (r) => {
    const u = r.request().url();
    if (u.endsWith('/pin')) return r.fulfill({ status: estado.pin ?? 200, contentType: 'application/json', body: JSON.stringify({ tentativas_restantes: 3 }) });
    return r.fulfill({ status: estado.consent ?? 201, contentType: 'application/json', body: '{}' });
  });
  await page.route('**/associacoes/m/**', (r) => {
    const u = r.request().url(); const m = r.request().method();
    if (u.endsWith('/pin')) return r.fulfill({ status: estado.pin ?? 200, contentType: 'application/json', body: JSON.stringify({ tentativas_restantes: 3 }) });
    if (m === 'DELETE') return r.fulfill({ status: estado.revogar ?? 200, contentType: 'application/json', body: JSON.stringify({ consentimentos: [
      { finalidade: 'associada', vigente: true, concedido_em: '2025-03-10', revogavel: false },
      { finalidade: 'whatsapp', vigente: false, concedido_em: null, revogavel: true },
      { finalidade: 'dossie_saude', vigente: true, concedido_em: '2025-04-02', revogavel: true }] }) });
    return r.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
  });
  await page.route('**/fisio/p/**', (r) => {
    const u = r.request().url();
    if (u.endsWith('/checkin')) return r.fulfill({ status: estado.checkin ?? 201, contentType: 'application/json', body: JSON.stringify({ modo: 'normal', xp_ganho: 10, jogo: { xp: 130, nivel: 2, xp_no_nivel: 30, xp_para_proximo: 70, sequencia: 4, em_pausa: false, dias_cumpridos: 7 } }) });
    return r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ consultas: [] }) });
  });
}

// ── tarefas cronometradas por toques ───────────────────────────────────────────────
/** Conta toques REAIS (page.click) e a rolagem exigida até cada alvo estar visível. */
function contador(page) {
  const log = [];
  return {
    log,
    async toque(loc, rotulo) {
      const el = typeof loc === 'string' ? page.locator(loc).first() : loc.first();
      await el.waitFor({ state: 'attached', timeout: 5000 });
      const antes = await page.evaluate(() => scrollY);
      const caixa = await el.boundingBox();
      const vh = page.viewportSize().height;
      const foraDaTela = caixa ? (caixa.y + caixa.height > vh || caixa.y < 0) : null;
      await el.scrollIntoViewIfNeeded(); const depois = await page.evaluate(() => scrollY);
      await el.click();
      log.push({ toque: log.length + 1, rotulo, precisouRolar: !!foraDaTela, rolagemPx: Math.round(Math.abs(depois - antes)), alvo: caixa ? `${Math.round(caixa.width)}x${Math.round(caixa.height)}` : '?' });
      await page.waitForTimeout(150);
    },
  };
}

async function tarefas(browser, vp) {
  const out = {};
  const nova = async (h, est = {}) => { const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 2, hasTouch: true, isMobile: true, locale: 'pt-BR' }); const p = await ctx.newPage(); await rotas(p, est); await p.goto(BASE + '?h=' + h); await p.waitForTimeout(400); return { ctx, p }; };
  const palavrasVisiveis = (p) => p.evaluate(() => document.body.innerText.split(/\s+/).filter((w) => /[a-zà-ú]/i.test(w)).length);

  // 1. Entrar com PIN — app do paciente (inclui o consentimento obrigatório da 1ª vez)
  { const { ctx, p } = await nova('np.pin'); const c = contador(p);
    await p.evaluate(() => { window.__aposReload = '?h=np.consentimento'; });
    for (const d of '2580') await c.toque(p.getByRole('button', { name: `Número ${d}` }), `tecla ${d}`);
    await c.toque(p.getByRole('button', { name: 'Entrar' }), 'Entrar');
    await p.waitForURL(/np\.consentimento/); await p.waitForTimeout(400);
    await p.evaluate(() => { window.__aposReload = '?h=np.inicio'; });
    await c.toque(p.getByRole('button', { name: /Concordo e começar/ }), 'Concordo e começar');
    await p.waitForURL(/np\.inicio/);
    out['np · entrar com PIN (1ª vez)'] = { toques: c.log.length, passos: c.log, chegou: 'início' }; await ctx.close(); }

  // 2. Entrar com PIN — área da associada
  { const { ctx, p } = await nova('assoc.pin'); const c = contador(p);
    await p.evaluate(() => { window.__aposReload = '?h=assoc.dados'; });
    for (const d of '2580') await c.toque(p.getByRole('button', { name: `Número ${d}` }), `tecla ${d}`);
    await c.toque(p.getByRole('button', { name: 'Entrar' }), 'Entrar');
    await p.waitForURL(/assoc\.dados/);
    out['assoc · entrar com PIN'] = { toques: c.log.length, passos: c.log, chegou: 'Hoje' }; await ctx.close(); }

  // 3. Check-in do dia — do início do app do paciente até "enviado" (caminho mínimo, sem dor/sinais)
  { const { ctx, p } = await nova('np.inicio'); const c = contador(p); const t0 = Date.now(); let palavras = 0;
    palavras += await palavrasVisiveis(p);
    await c.toque(p.locator('[data-contract="fisio-portal-extensao-fisio"]'), 'cartão Fisioterapia');
    await p.waitForURL(/fisio\.hoje/); await p.waitForTimeout(400); palavras += await palavrasVisiveis(p);
    await c.toque(p.locator('[data-contract="fisio-portal-abrir-checkin"]'), 'Como foi hoje?');
    await p.waitForTimeout(300); palavras += await palavrasVisiveis(p);
    const enviarDesligadoAntes = await p.locator('[data-contract="fisio-portal-checkin"] button[type=submit]').isDisabled();
    await c.toque(p.getByRole('button', { name: 'Fiz tudo' }), 'Fiz tudo');
    await c.toque(p.getByRole('button', { name: 'Não, tudo igual' }), 'Não, tudo igual');
    await c.toque(p.getByRole('button', { name: /Enviar para a minha fisio/ }), 'Enviar para a minha fisio');
    await p.locator('[data-contract="fisio-portal-enviado"]').waitFor({ timeout: 5000 });
    // estimativa KLM (não é cronômetro com gente): 1,5 s/toque (dor e motricidade fina) + 1,0 s por rolagem
    // + leitura das telas a 100 palavras/min (leitor lento, névoa mental) — só as palavras NOVAS de cada tela.
    const rolagens = c.log.filter((s) => s.precisouRolar).length;
    const estimativaS = Math.round(c.log.length * 1.5 + rolagens * 1.0 + (palavras / 100) * 60);
    out['np→fisio · registrar check-in do dia (mínimo)'] = { toques: c.log.length, toquesSoNaTelaDoCheckin: c.log.length - 2, rolagens, palavrasLidasNoCaminho: palavras, estimativaSegundosKLM: estimativaS,
      enviarDesabilitadoAteResponder: enviarDesligadoAntes, passos: c.log, ms_robo: Date.now() - t0 }; await ctx.close(); }

  // 3b. Check-in completo (com dor) — a ficha que a fisio espera
  { const { ctx, p } = await nova('fisio.hoje'); const c = contador(p);
    await c.toque(p.locator('[data-contract="fisio-portal-abrir-checkin"]'), 'Como foi hoje?');
    await c.toque(p.getByRole('button', { name: 'Fiz parte' }), 'Fiz parte');
    await c.toque(p.locator('label[for="ck-1"]'), 'marca exercício 1');
    await c.toque(p.getByRole('button', { name: /Dor 6/ }), 'dor 6');
    await c.toque(p.getByRole('button', { name: 'Não, tudo igual' }), 'Não, tudo igual');
    const alvoSub = await p.getByRole('button', { name: /Enviar para a minha fisio/ }).boundingBox();
    await c.toque(p.getByRole('button', { name: /Enviar para a minha fisio/ }), 'Enviar');
    out['fisio · check-in com dor e "fiz parte"'] = { toques: c.log.length, rolagens: c.log.filter((s) => s.precisouRolar).length, passos: c.log, botaoEnviar: alvoSub }; await ctx.close(); }

  // 4. Ver agenda — app do paciente: a seção "Minhas consultas" está visível sem rolar?
  for (const [h, sel, nome] of [['np.inicio', '[data-contract="np-app-consultas"]', 'np · ver agenda (Minhas consultas)'], ['assoc.dados', '[data-contract="assoc-membro-assembleia"]', 'assoc · ver agenda (próxima assembleia — única "agenda" da tela)']]) {
    const { ctx, p } = await nova(h); const b = await p.locator(sel).boundingBox(); const vh = vp.height;
    out[nome] = { toques: 0, topoDaSecaoPx: Math.round(b.y), visivelSemRolar: b.y < vh - 60, rolagemNecessariaPx: Math.max(0, Math.round(b.y - vh + 120)) }; await ctx.close(); }

  // 5. Abrir documento — associada: barra "Documentos" → lista. Há como ABRIR um documento?
  { const { ctx, p } = await nova('assoc.dados'); const c = contador(p);
    await c.toque(p.getByRole('navigation', { name: 'Seções do app' }).getByRole('link', { name: 'Documentos' }), 'barra › Documentos');
    await p.waitForTimeout(600);
    const lista = p.locator('[data-contract="assoc-membro-documentos"]');
    const links = await lista.locator('a[href],button').count();
    out['assoc · abrir documento'] = { toques: c.log.length, passos: c.log, linksParaAbrirDocumento: links, conclusao: links === 0 ? 'lista só mostra o status (Entregue / Falta entregar) — não há documento para abrir nem para enviar' : 'ok' }; await ctx.close(); }

  // 6. Revogar consentimento — associada (avatar → Minha conta → Retirar) e paciente (rolar → switch)
  { const { ctx, p } = await nova('assoc.dados'); const c = contador(p);
    await c.toque(p.locator('[data-contract="assoc-membro-avatar"]'), 'avatar (Minha conta)'); await p.waitForTimeout(600);
    await c.toque(p.locator('[data-finalidade="whatsapp"]').getByRole('button', { name: 'Retirar autorização' }), 'Retirar autorização (WhatsApp)');
    await p.waitForTimeout(300);
    const msg = await p.locator('[data-contract="assoc-membro-dados"] [role=status]').innerText();
    const confirmacao = await p.locator('[role=dialog],[role=alertdialog]').count();
    out['assoc · revogar consentimento'] = { toques: c.log.length, passos: c.log, mensagem: msg, pedeConfirmacao: confirmacao > 0, desfazerNaMesmaTela: await p.locator('[data-finalidade="whatsapp"]').getByRole('button', { name: 'Autorizar' }).count() > 0 }; await ctx.close(); }
  { const { ctx, p } = await nova('np.inicio'); const c = contador(p);
    await p.evaluate(() => { window.__aposReload = '?h=np.inicio'; });
    await c.toque(p.locator('#np-aut-whatsapp'), 'switch Lembretes no WhatsApp');
    const confirmacao = await p.locator('[role=dialog],[role=alertdialog]').count();
    out['np · revogar consentimento'] = { toques: c.log.length, passos: c.log, pedeConfirmacao: confirmacao > 0, avisoDeSucesso: 'nenhum (a página recarrega em silêncio)' }; await ctx.close(); }
  { const { ctx, p } = await nova('np.inicio'); const c = contador(p);
    await c.toque(p.locator('#np-aut-teleatendimento'), 'switch Meu tratamento (obrigatório)');
    const confirmacao = await p.locator('[role=dialog],[role=alertdialog]').count();
    out['np · desligar "Meu tratamento" (fecha o app)'] = { toques: c.log.length, pedeConfirmacao: confirmacao > 0, passos: c.log }; await ctx.close(); }
  return out;
}

// ── estados a fotografar e medir ──────────────────────────────────────────────────
/** [estado, rótulo, ação opcional antes da medida, respostas do servidor] */
const ESTADOS = [
  ['np.invalido', 'np-01-link-invalido'],
  ['np.pin', 'np-02-pin'],
  ['np.pin', 'np-03-pin-errado', async (p) => { for (const d of '1111') await p.getByRole('button', { name: `Número ${d}` }).click(); await p.getByRole('button', { name: 'Entrar' }).click(); await p.waitForTimeout(400); }, { pin: 422 }],
  ['np.travado', 'np-04-pin-travado'],
  ['np.consentimento', 'np-05-consentimento'],
  ['np.inicio', 'np-06-inicio'],
  ['np.inicio', 'np-07-autorizacao-erro', async (p) => { await p.locator('#np-aut-camera').click(); await p.waitForTimeout(500); }, { consent: 500 }],
  ['np.vazio', 'np-08-inicio-vazio'],
  ['assoc.invalido', 'assoc-01-link-invalido'],
  ['assoc.pin', 'assoc-02-pin'],
  ['assoc.pin', 'assoc-03-pin-errado', async (p) => { for (const d of '1111') await p.getByRole('button', { name: `Número ${d}` }).click(); await p.getByRole('button', { name: 'Entrar' }).click(); await p.waitForTimeout(400); }, { pin: 422 }],
  ['assoc.travado', 'assoc-04-pin-travado'],
  ['assoc.dados', 'assoc-05-hoje'],
  ['assoc.dados', 'assoc-06-revogado', async (p) => { await p.locator('[data-contract="assoc-membro-avatar"]').click(); await p.waitForTimeout(500); await p.locator('[data-finalidade="whatsapp"]').getByRole('button', { name: 'Retirar autorização' }).click(); await p.waitForTimeout(400); }],
  ['assoc.dados', 'assoc-07-revogar-erro', async (p) => { await p.locator('[data-contract="assoc-membro-avatar"]').click(); await p.waitForTimeout(500); await p.locator('[data-finalidade="whatsapp"]').getByRole('button', { name: 'Retirar autorização' }).click(); await p.waitForTimeout(400); }, { revogar: 500 }],
  ['assoc.vazio', 'assoc-08-tudo-vazio'],
  ['fisio.hoje', 'fisio-01-hoje'],
  ['fisio.hoje', 'fisio-02-checkin', async (p) => { await p.locator('[data-contract="fisio-portal-abrir-checkin"]').click(); await p.waitForTimeout(300); }],
  ['fisio.hoje', 'fisio-03-checkin-enviado', async (p) => { await p.locator('[data-contract="fisio-portal-abrir-checkin"]').click(); await p.getByRole('button', { name: 'Fiz tudo' }).click(); await p.getByRole('button', { name: 'Não, tudo igual' }).click(); await p.getByRole('button', { name: /Enviar para/ }).click(); await p.waitForTimeout(500); }],
  ['fisio.hoje', 'fisio-04-checkin-erro', async (p) => { await p.locator('[data-contract="fisio-portal-abrir-checkin"]').click(); await p.getByRole('button', { name: 'Fiz tudo' }).click(); await p.getByRole('button', { name: 'Não, tudo igual' }).click(); await p.getByRole('button', { name: /Enviar para/ }).click(); await p.waitForTimeout(500); }, { checkin: 500 }],
];

const VIEWPORTS = [{ width: 360, height: 740 }, { width: 390, height: 844 }];
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
const resultado = { geradoEm: new Date().toISOString(), viewports: {}, tarefas: {} };
for (const vp of VIEWPORTS) {
  const chave = `${vp.width}x${vp.height}`; fs.mkdirSync(path.join(SHOTS, chave), { recursive: true });
  resultado.viewports[chave] = {};
  for (const [h, rotulo, acao, est] of ESTADOS) {
    const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 2, hasTouch: true, isMobile: true, locale: 'pt-BR' });
    const p = await ctx.newPage(); const erros = []; p.on('pageerror', (e) => erros.push(e.message));
    await rotas(p, est ?? {}); await p.goto(BASE + '?h=' + h); await p.waitForTimeout(500);
    if (acao) await acao(p);
    await p.evaluate(() => window.scrollTo(0, 0)); await p.waitForTimeout(150);
    await p.screenshot({ path: path.join(SHOTS, chave, `${rotulo}.png`) });
    await p.screenshot({ path: path.join(SHOTS, chave, `${rotulo}--inteira.png`), fullPage: true });
    const m = await p.evaluate(SONDA);
    const a = await axe(p);
    const texto = m.texto; delete m.texto; delete m.alvos;
    resultado.viewports[chave][rotulo] = { ...m, legibilidade: legibilidade(texto), jargao: jargao(texto), axe: a, errosJs: erros, textoVisivel: texto.replace(/\n+/g, ' | ').slice(0, 1500) };
    await ctx.close();
    process.stdout.write(`${chave} ${rotulo} ok\n`);
  }
  resultado.tarefas[chave] = await tarefas(browser, vp);
}
await browser.close(); srv.close();
fs.writeFileSync(path.join(OUT, 'medidas.json'), JSON.stringify(resultado, null, 2));
console.log('→', path.join(OUT, 'medidas.json'));
