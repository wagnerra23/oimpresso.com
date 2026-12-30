#!/usr/bin/env node
// ─────────────────────────────────────────────────────────────────────────────
// Smoke visual REAL pós-deploy (ADR 0164 fase C) — roda em runner ubuntu do GitHub.
// Playwright headless navega prod, loga (form real), screenshota 1440+1280, coleta
// console errors + os 4 sinais de render determinísticos, e a OpenAI (vision, o
// OPENAI_API_KEY que já existe no repo) julga se a tela renderizou ou está QUEBRADA.
// Sem CT 100, sem claude-in-chrome MCP, sem secret novo. Wagner 2026-07-08: "use o openai".
//
// Escreve: screenshots em storage/screen-smoke/<label>/, <Tela>.review.md (append
// round N, ao lado do .tsx quando a rota tem `source`) e um smoke-log consolidado.
// Exit 1 se qualquer rota vier QUEBRADA (deploy quebrou algo) → job vermelho + review.
//
// Env: SMOKE_BASE_URL, SMOKE_PROD_USER, SMOKE_PROD_PASS (biz=99 FAKE), OPENAI_API_KEY,
//      SMOKE_VISION_MODEL (default gpt-4o-mini), SCREENS, GITHUB_RUN_ID.
// ─────────────────────────────────────────────────────────────────────────────
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { selectSmokeRoutes, clientesDa, alertasPorCliente } from './select-routes.mjs';
import { vereditoDaRota, segundosDeEspera, ehRecusaEsperada, motivoDaVisao, ehManutencao } from './veredito.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const cfg = JSON.parse(fs.readFileSync(path.join(HERE, 'routes.json'), 'utf8'));

const BASE = process.env.SMOKE_BASE_URL || cfg.base_url || 'https://oimpresso.com';
const USER = process.env.SMOKE_PROD_USER || '';
const PASS = process.env.SMOKE_PROD_PASS || '';
const OPENAI_KEY = process.env.OPENAI_API_KEY || '';
const MODEL = process.env.SMOKE_VISION_MODEL || 'gpt-4o-mini';
const OUT = process.env.SMOKE_OUT_DIR || 'storage/screen-smoke';
const SCREENS = process.env.SCREENS || '__NAV__';
const RUN_ID = process.env.GITHUB_RUN_ID || 'local';
const TS = new Date().toISOString();
// Modo clientes vivos (job smoke-clientes): roda em todo deploy, então NÃO escreve review.md
// (cada deploy abriria um PR de round) e, se falhar, imprime ALERT com cliente e tela.
const MODO_CLIENTES = SCREENS === '__CLIENTES__';
// Ritmo contra rate limit (run 47897395977: login OK e depois TODA tela http=429). Uma única
// sessão de login para todas as telas (um só context); espaço fixo entre telas; ao receber 429
// no documento, espera `Retry-After` (ou backoff 20/40/80 s, teto 120 s) e tenta de novo.
const INTERVALO_MS = Number(process.env.SMOKE_INTERVALO_MS || 5000);
const TENTATIVAS_429 = Math.max(1, Number(process.env.SMOKE_TENTATIVAS_429 || 3));
// Deploy que entra em manutenção com o smoke em andamento (run 52834099837: 16 de 47 rotas saíram
// QUEBRADO): espera acabar e reabre. O teto é do RUN inteiro, não por rota: cobre a maior manutenção
// medida (213 s em 149 deploys) e cabe nos 20 min do job. RUNBOOK-screen-smoke-ativacao.md §4f.
const TETO_MANUTENCAO_MS = Number(process.env.SMOKE_TETO_MANUTENCAO_MS || 240000);
const PAUSA_MANUTENCAO_MS = Number(process.env.SMOKE_PAUSA_MANUTENCAO_MS || 10000);
let esperaRestanteMs = TETO_MANUTENCAO_MS;
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * page.goto que espera a manutenção de um deploy acabar e reabre. Sem saldo de espera, devolve a
 * resposta de manutenção como está: quem chama trata como não medido.
 */
async function abrirForaDaManutencao(page, url, opts, antesDeTentar) {
  const emManutencao = (r) => !!r && ehManutencao(r.status(), r.headers());
  antesDeTentar();
  let resp = await page.goto(url, opts);
  if (!emManutencao(resp)) return resp;
  log(`  · produção em manutenção ao abrir ${url} — espera até ${Math.round(esperaRestanteMs / 1000)} s`);
  while (emManutencao(resp) && esperaRestanteMs > 0) {
    const inicio = Date.now();
    // A página de manutenção se recarrega sozinha e atropelaria o próximo goto.
    await page.goto('about:blank');
    await dormir(Math.min(PAUSA_MANUTENCAO_MS, esperaRestanteMs));
    antesDeTentar();
    resp = await page.goto(url, opts);
    esperaRestanteMs -= Date.now() - inicio;
  }
  log(emManutencao(resp) ? '  · a manutenção não acabou no teto de espera' : '  · manutenção acabou — rota reaberta');
  return resp;
}

/**
 * Abre a página com retry para 429 (a manutenção é tratada em abrirForaDaManutencao). Loga quem
 * respondeu (header `server`) e o `Retry-After`, para a próxima leitura dizer se o limite é do LiteSpeed/Hostinger ou do Laravel.
 */
async function abrirComRetry(page, url, opts, antesDeTentar = () => {}) {
  let resp = null;
  for (let t = 1; t <= TENTATIVAS_429; t++) {
    resp = await abrirForaDaManutencao(page, url, opts, antesDeTentar);
    if (!resp || resp.status() !== 429) return { resp, tentativas: t };
    const h = resp.headers();
    const ra = h['retry-after'];
    const origem = `server=${h['server'] || '?'} retry-after=${ra ?? '–'}${h['x-ratelimit-limit'] ? ` x-ratelimit-limit=${h['x-ratelimit-limit']}` : ''}`;
    if (t === TENTATIVAS_429) { log(`  · 429 em ${url} (${origem}) — esgotou ${t} tentativa(s)`); return { resp, tentativas: t }; }
    const s = segundosDeEspera(ra, t);
    log(`  · 429 em ${url} (${origem}) — tentativa ${t}/${TENTATIVAS_429}, espera ${s} s`);
    await dormir(s * 1000);
  }
  return { resp, tentativas: TENTATIVAS_429 };
}

const VIEWPORTS = cfg.viewports || [{ tag: '1440', width: 1440, height: 900 }, { tag: '1280', width: 1280, height: 720 }];

const log = (...a) => console.log('[smoke]', ...a);

// ── quais rotas smokar ──────────────────────────────────────────────────────
// __MANUAL__ → todas · __NAV__ → só nav_critical · lista de .tsx → nav_critical + as
// rotas cujo `source` está na lista. Page sem rota declarada é NÃO MEDIDO e falha; abrir
// só as nav_critical não prova a tela que disparou o workflow.
// Diff misto (parte com rota, parte sem): as que têm rota SÃO abertas e o job segue vermelho
// pelas outras. Até 2026-12-30 uma tela sem rota impedia a medição de todas.

function erroNaoMedido(unmatched) {
  console.error(`[smoke] ::error::NAO MEDIDO: ${unmatched.length} arquivo(s) alterado(s) sem rota exata. O fallback nav_critical não prova essas telas: ${unmatched.join(', ')}`);
}

// true quando a última tentativa de login esbarrou na manutenção de um deploy.
let loginEmManutencao = false;

async function login(context) {
  if (!USER || !PASS) return false;
  if (await tentarLogin(context)) return true;
  // O formulário pode ter sido enviado já em manutenção: uma segunda tentativa, que espera acabar.
  return loginEmManutencao && esperaRestanteMs > 0 ? tentarLogin(context) : false;
}

async function tentarLogin(context) {
  loginEmManutencao = false;
  const page = await context.newPage();
  page.on('response', (r) => { if (ehManutencao(r.status(), r.headers())) loginEmManutencao = true; });
  try {
    const { resp: respLogin } = await abrirComRetry(page, `${BASE}/login`, { waitUntil: 'networkidle', timeout: 45000 });
    loginEmManutencao = !!respLogin && ehManutencao(respLogin.status(), respLogin.headers());
    if (loginEmManutencao) return false;
    if (respLogin && respLogin.status() === 429) log('login: /login segue 429 depois das tentativas — limite de taxa, não credencial');
    const userField = page.getByLabel(/usu[aá]rio|username|e-?mail/i)
      .or(page.locator('input[name="username"], input[name="email"]')).first();
    const passField = page.getByLabel(/senha|password/i)
      .or(page.locator('input[type="password"]')).first();
    await userField.fill(USER);
    await passField.fill(PASS);
    await page.getByRole('button', { name: /^entrar$|^login$|^sign in$/i }).click();
    // O POST do /login é Inertia: o sucesso volta 409 + X-Inertia-Location e só DEPOIS o browser
    // navega. `networkidle` podia resolver antes da navegação e acusar falha com login certo
    // (PR C1). Espera a URL sair de /login; sem isso em 20 s, lê o motivo que a TELA mostra.
    const ok = await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 })
      .then(() => true).catch(() => false);
    if (ok) {
      log('login OK');
    } else {
      // Motivo visível na tela (credencial inválida, empresa inativa, login não permitido…), sem
      // ecoar usuário nem senha. Diagnóstico do lado do servidor: `php artisan smoke:usuario-teste`.
      const motivo = (await page.locator('[role="alert"], .text-destructive').allInnerTexts().catch(() => []))
        .map((t) => t.trim()).filter(Boolean).join(' | ').slice(0, 200);
      log(`login FALHOU (ainda em /login)${motivo ? ` — a tela diz: ${motivo}` : ' — a tela não mostrou motivo'}`);
    }
    return ok;
  } catch (e) {
    log('login erro:', e.message);
    return false;
  } finally {
    await page.close();
  }
}

// ── 4 sinais determinísticos (feedback-deploy-smoke-browser-obrigatorio §1) ──
async function deterministicSignals(page) {
  return page.evaluate(() => {
    const titulo = !!(document.querySelector('h1')?.textContent?.trim()) || !!document.title?.trim();
    const texto = (document.body?.innerText || '').replace(/\s+/g, ' ').trim();
    const conteudo = texto.length > 40; // não é tela branca / skeleton vazio
    const shell = !!document.querySelector('nav, aside, [role="navigation"], [data-sidebar], header');
    return { titulo, conteudo, shell, textoLen: texto.length };
  });
}

// Conta sem crédito: a 1ª recusa já responde por todas. Guarda o código e não chama mais neste run.
let visaoSemCredito = null;

async function visionJudge(imgPath, label) {
  if (visaoSemCredito) return { ok: null, naoMedido: visaoSemCredito, severidade: 'aviso', problemas: [`não chamada: conta OpenAI sem crédito (erro=${visaoSemCredito})`], resumo: 'juízo visual indisponível' };
  if (!OPENAI_KEY) return { ok: null, severidade: 'aviso', problemas: ['OPENAI_API_KEY ausente'], resumo: 'sem juízo visual' };
  const b64 = fs.readFileSync(imgPath).toString('base64');
  const body = {
    model: MODEL,
    temperature: 0,
    max_tokens: 400,
    messages: [{
      role: 'user',
      content: [
        { type: 'text', text: `Esta é a tela "${label}" de um ERP em produção logo após um deploy. Ela renderizou CORRETAMENTE ou está QUEBRADA (tela branca, mensagem de erro visível, layout destruído, componentes/dados faltando)? Responda SÓ com JSON, sem texto fora dele: {"ok": true|false, "severidade": "ok"|"aviso"|"quebrado", "problemas": ["..."], "resumo": "uma frase curta em pt-BR"}.` },
        { type: 'image_url', image_url: { url: `data:image/png;base64,${b64}` } },
      ],
    }],
  };
  try {
    const r = await fetch('https://api.openai.com/v1/chat/completions', {
      method: 'POST',
      headers: { Authorization: `Bearer ${OPENAI_KEY}`, 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    if (!r.ok) {
      const m = motivoDaVisao(r.status, await r.text().catch(() => ''));
      if (m.semCredito) visaoSemCredito = m.codigo;
      return { ok: null, naoMedido: m.codigo || `http-${r.status}`, severidade: 'aviso', problemas: [m.texto], resumo: 'juízo visual indisponível' };
    }
    const j = await r.json();
    let txt = (j.choices?.[0]?.message?.content || '').trim();
    txt = txt.replace(/^```json\s*/i, '').replace(/^```\s*/i, '').replace(/```$/i, '').trim();
    const parsed = JSON.parse(txt);
    return {
      ok: !!parsed.ok,
      severidade: ['ok', 'aviso', 'quebrado'].includes(parsed.severidade) ? parsed.severidade : 'aviso',
      problemas: Array.isArray(parsed.problemas) ? parsed.problemas : [],
      resumo: String(parsed.resumo || '').slice(0, 240),
    };
  } catch (e) {
    return { ok: null, severidade: 'aviso', problemas: [`parse/rede: ${e.message}`], resumo: 'juízo visual falhou' };
  }
}

function appendReview(source, label, res) {
  const reviewPath = source.replace(/\.tsx$/, '.review.md');
  let prev = fs.existsSync(reviewPath)
    ? fs.readFileSync(reviewPath, 'utf8')
    : `# Review visual — ${label}\n\n> Smoke visual pós-deploy automático (ADR 0164 fase C). Append-only por round. Wagner (Act): edite \`decisão:\` no round.\n`;
  const round = (prev.match(/^## Round /gm) || []).length + 1;
  const det = res.det ? `titulo=${res.det.titulo} conteudo=${res.det.conteudo} shell=${res.det.shell}` : 'n/d';
  const block = [
    ``,
    `## Round ${round} — ${TS}`,
    ``,
    `- **status:** pending-wagner`,
    `- **run:** ${RUN_ID} · rota \`${res.pathUrl}\``,
    `- **determinístico (4 sinais):** ${det} · console-errors=${res.consoleErrors.length}`,
    `- **openai (${MODEL}):** ${res.vision.severidade} — ${res.vision.resumo}${res.vision.problemas.length ? ' · ' + res.vision.problemas.join('; ') : ''}`,
    `- **veredito:** ${res.verdict}`,
    `- **screenshots:** 1440 + 1280 no artifact \`screen-smoke-${RUN_ID}\``,
    `- **decisão Wagner:** _aguardando — edite para \`approved\` | \`rejected\` | \`iterate\`_`,
    ``,
  ].join('\n');
  fs.mkdirSync(path.dirname(reviewPath), { recursive: true });
  fs.writeFileSync(reviewPath, prev + block);
  return reviewPath;
}

async function run() {
  const selection = selectSmokeRoutes(cfg.routes, SCREENS);
  const routes = selection.routes;
  log(`SCREENS=${SCREENS} → ${routes.length} rota(s):`, routes.map((r) => r.label).join(', '));
  fs.mkdirSync(OUT, { recursive: true });

  if (selection.unmatched.length && !selection.doDiff) {
    const summaryPath = path.join(OUT, `smoke-${RUN_ID}.md`);
    const lines = [
      `# Smoke visual pós-deploy — run ${RUN_ID}`,
      '',
      '- **veredito geral:** NÃO MEDIDO',
      '- **motivo:** Page/componente alterado sem rota exata em `scripts/screen-smoke/routes.json`',
      '',
      ...selection.unmatched.map((source) => `- \`${source}\``),
      '',
    ];
    fs.writeFileSync(summaryPath, lines.join('\n'));
    if (process.env.GITHUB_STEP_SUMMARY) fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY, lines.join('\n'));
    erroNaoMedido(selection.unmatched);
    process.exit(1);
  }
  if (selection.unmatched.length) log(`diff misto: ${selection.doDiff} rota(s) do diff serão medidas; ${selection.unmatched.length} arquivo(s) sem rota ficam NÃO MEDIDOS e reprovam o job no fim`);

  const browser = await chromium.launch();
  const context = await browser.newContext({ locale: 'pt-BR', ignoreHTTPSErrors: false });
  const loggedIn = await login(context);
  if (!loggedIn && routes.some((r) => r.auth)) {
    log('⚠️ sem login (SMOKE_PROD_USER/PASS ausentes ou inválidos) — rotas auth serão puladas.');
  }

  // Modo clientes: SÓ LEITURA, garantido por máquina. Depois do login, toda requisição que não
  // seja GET/HEAD é abortada e contada — o smoke abre telas de clientes pagantes e nunca pode
  // gravar (marcação de ponto, venda, baixa). Uma escrita tentada vira QUEBRADO da rota.
  // As rotas abrem uma de cada vez, então a lista é zerada no início de cada uma.
  let escritasDaRota = [];
  if (MODO_CLIENTES) {
    await context.route('**/*', (rota) => {
      const req = rota.request();
      if (['GET', 'HEAD'].includes(req.method())) return rota.continue();
      escritasDaRota.push(`${req.method()} ${req.url()}`);
      log(`⛔ escrita barrada: ${req.method()} ${req.url()}`);
      return rota.abort();
    });
  }

  const results = [];
  let primeira = true;
  let limitadasSeguidas = 0;
  for (const route of routes) {
    if (route.auth && !loggedIn) {
      results.push({ ...route, skipped: true });
      continue;
    }
    // Disjuntor: 2 telas seguidas LIMITADO = o limite está ativo para este robô. As restantes
    // saem LIMITADO sem nova requisição (insistir só prolonga o bloqueio e estoura o teto do job).
    if (limitadasSeguidas >= 2) {
      const motivos = ['não tentada: limite de taxa ativo (2 telas seguidas com 429)', 'tela não medida — não é tela quebrada'];
      results.push({ ...route, pathUrl: route.path, det: null, consoleErrors: [], vision: { ok: null, severidade: 'nao-medido', problemas: [], resumo: 'não tentada (limite ativo)' }, verdict: 'LIMITADO', loadErr: null, motivos, finalUrl: null, httpStatus: null });
      log(`${route.label}: LIMITADO · não tentada (limite ativo)`);
      continue;
    }
    // Espaço entre telas (a sessão de login é a mesma: o context é único).
    if (!primeira && INTERVALO_MS > 0) await dormir(INTERVALO_MS);
    primeira = false;
    const consoleErros = [];
    escritasDaRota = [];
    const page = await context.newPage();
    let recursosEmManutencao = [];
    page.on('response', (r) => { if (ehManutencao(r.status(), r.headers())) recursosEmManutencao.push(r.url()); });
    // Guarda o TEXTO e a ORIGEM de cada erro: o log da run passa a dizer qual foi, em vez de
    // só "console=1" (run 47835523992: 14 telas QUEBRADO sem nenhuma pista do erro).
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      consoleErros.push({ texto: m.text().slice(0, 400), origem: m.location()?.url || '' });
    });
    page.on('pageerror', (e) => consoleErros.push({ texto: `pageerror: ${e.message}`.slice(0, 400), origem: '' }));
    page.on('requestfailed', (r) => log(`  · request falhou: ${r.method()} ${r.url().slice(0, 200)} — ${r.failure()?.errorText || '?'}`));

    let det = null; const shots = {};
    let loadErr = null; let httpStatus = null; let finalUrl = null; let renderizou = false; let tentativas = 1; let docEmManutencao = false;
    const medir = async () => {
      // Erros de console de uma tentativa recusada não são da tela medida: zera a cada tentativa.
      const aberta = await abrirComRetry(page, `${BASE}${route.path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }, () => { consoleErros.length = 0; recursosEmManutencao = []; });
      const resp = aberta.resp; tentativas = aberta.tentativas;
      httpStatus = resp ? resp.status() : null;
      docEmManutencao = !!resp && ehManutencao(httpStatus, resp.headers());
      if (docEmManutencao) return;
      // Rede ociosa com teto: deferred props e chunks lazy chegam aqui. WebSocket não conta.
      await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => log('  · networkidle não veio em 20 s — segue para a espera de render'));
      // Render REAL da Page: o root do Inertia (#app) com filhos e texto visível. Página Blade
      // sem #app cai só no critério de texto. Teto de 20 s; não vir = tela não renderizou.
      renderizou = await page.waitForFunction(() => {
        const root = document.querySelector('#app');
        const texto = (document.body?.innerText || '').replace(/\s+/g, ' ').trim();
        return (root ? root.childElementCount > 0 : true) && texto.length > 40;
      }, null, { timeout: 20000 }).then(() => true).catch(() => false);
      finalUrl = page.url();
      for (const vp of VIEWPORTS) {
        await page.setViewportSize({ width: vp.width, height: vp.height });
        await page.waitForTimeout(600);
        const dir = path.join(OUT, route.label);
        fs.mkdirSync(dir, { recursive: true });
        const p = path.join(dir, `${vp.tag}.png`);
        await page.screenshot({ path: p });
        shots[vp.tag] = p;
      }
      det = await deterministicSignals(page);
    };
    try {
      await medir();
      // A manutenção começou com a tela já aberta: algum recurso dela levou o 503. Mede de novo, uma vez.
      if (!docEmManutencao && recursosEmManutencao.length) {
        log(`  · ${route.label}: recurso da tela respondeu manutenção — abre de novo`);
        await medir();
      }
    } catch (e) {
      loadErr = e.message;
      try { finalUrl = finalUrl || page.url(); } catch { /* página já fechada */ }
    } finally {
      await page.close();
    }

    // 429 ou recusa por falta de pacote: não gasta o juiz visual fotografando a página de recusa.
    const semPacote = route.sem_pacote;
    const recusaEsperada = ehRecusaEsperada({ semPacote, httpStatus, finalUrl, rotaPath: route.path });
    const vision = docEmManutencao ? { ok: null, severidade: 'nao-medido', problemas: [], resumo: 'produção em manutenção, tela não medida' }
      : httpStatus === 429 ? { ok: null, severidade: 'nao-medido', problemas: [], resumo: 'HTTP 429 — limite de taxa, tela não medida' }
      : recusaEsperada ? { ok: null, severidade: 'nao-medido', problemas: [], resumo: `HTTP ${httpStatus} — empresa do smoke sem o pacote, tela não medida` }
      : shots['1440'] ? await visionJudge(shots['1440'], route.label) : { ok: null, severidade: 'quebrado', problemas: [loadErr || 'sem screenshot'], resumo: 'falha ao carregar' };

    if (escritasDaRota.length) consoleErros.push({ texto: `escrita barrada no smoke só-leitura: ${escritasDaRota.join(' · ')}`.slice(0, 400), origem: 'smoke' });
    const v = vereditoDaRota({ rotaPath: route.path, auth: !!route.auth, finalUrl, httpStatus, loadErr, renderizou, det, consoleErros, vision, tentativas, semPacote, docEmManutencao, recursosEmManutencao });
    const verdict = v.verdict;
    const consoleErrors = v.reais.map((e) => `${e.texto}${e.origem ? ` [${e.origem}]` : ''}`);

    const res = { ...route, pathUrl: route.path, det, consoleErrors, vision, verdict, loadErr, motivos: v.motivos, finalUrl, httpStatus };
    // Tela não medida não abre round de review: não há foto dela para o [W] decidir.
    if (route.source && !MODO_CLIENTES && !['SEM-PACOTE', 'MANUTENCAO'].includes(verdict)) res.reviewPath = appendReview(route.source, route.label, res);
    results.push(res);
    limitadasSeguidas = verdict === 'LIMITADO' ? limitadasSeguidas + 1 : 0;
    log(`${route.label}: ${verdict}${loadErr ? ' (' + loadErr + ')' : ''} · console=${consoleErrors.length}${v.ignorados ? ` (+${v.ignorados} ruído conhecido)` : ''} · openai=${vision.severidade} · http=${httpStatus ?? '?'} · render=${renderizou ? 'sim' : 'não'} · url=${finalUrl ?? '?'}`);
    for (const motivo of v.motivos) log(`  · motivo: ${motivo}`);
    for (const e of consoleErros) log(`  · console${v.reais.includes(e) ? '' : verdict === 'SEM-PACOTE' ? ' (recusa esperada)' : ' (ruído conhecido)'}: ${e.texto}${e.origem ? ` [origem ${e.origem}]` : ''}`);
    if (verdict !== 'OK') log(`  · openai: ${vision.resumo}${vision.problemas.length ? ' · ' + vision.problemas.join('; ') : ''}`);
  }

  await browser.close();

  // smoke-log consolidado
  const worst = results.some((r) => r.verdict === 'QUEBRADO') ? 'QUEBRADO'
    : results.some((r) => r.verdict === 'SEM-SESSAO') ? 'SEM-SESSAO'
    : results.some((r) => r.verdict === 'MANUTENCAO') ? 'MANUTENCAO'
    : results.some((r) => r.verdict === 'LIMITADO') ? 'LIMITADO'
    : results.some((r) => r.verdict === 'SEM-PACOTE') ? 'SEM-PACOTE'
    : results.some((r) => r.verdict === 'AVISO') ? 'AVISO' : 'OK';
  const limitadas = results.filter((r) => r.verdict === 'LIMITADO');
  const emManutencao = results.filter((r) => r.verdict === 'MANUTENCAO');
  const semPacotes = results.filter((r) => r.verdict === 'SEM-PACOTE');
  const vencidas = results.filter((r) => r.sem_pacote && ['OK', 'AVISO'].includes(r.verdict));
  const semJuizo = results.filter((r) => r.vision?.naoMedido);
  const codigosJuizo = [...new Set(semJuizo.map((r) => r.vision.naoMedido))].join(', ');

  // CANARIO ANTI-"VERDE VAZIO": rota SELECIONADA que nao foi exercida nao pode sair verde.
  // Rota pulada e {...route, skipped:true} — sem `verdict` — entao nao entrava em nenhum
  // some() acima e 8 telas puladas davam geral=OK. Falso-negativo REAL: run 29496887149
  // (2026-07-16) passou verde tendo testado so /login, com o login quebrado.
  const skipped = results.filter((r) => r.skipped);
  const credsConfigured = Boolean(USER && PASS);
  const summaryPath = path.join(OUT, `smoke-${RUN_ID}.md`);
  const lines = [
    `# ${MODO_CLIENTES ? 'Smoke clientes vivos' : 'Smoke visual pós-deploy'} — run ${RUN_ID}`,
    ``,
    `- **quando:** ${TS}`,
    `- **base:** ${BASE} · **login:** ${loggedIn ? 'ok' : 'não'} · **modelo:** ${MODEL}`,
    `- **veredito geral:** ${worst === 'LIMITADO' ? '🟡 LIMITADO' : worst}${skipped.length ? ` · ⚠️ ${skipped.length} rota(s) NAO exercida(s) — canario` : ''}${selection.unmatched.length ? ` · NÃO MEDIDO: ${selection.unmatched.length} arquivo(s) sem rota` : ''}`,
    ...(limitadas.length ? [`- **🟡 LIMITADO (HTTP 429, não medidas — não são telas quebradas):** ${limitadas.length} de ${results.length}: ${limitadas.map((r) => r.label).join(', ')}`] : []),
    ...(emManutencao.length ? [`- **NÃO MEDIDO por manutenção de deploy (não são telas quebradas):** ${emManutencao.length} de ${results.length}: ${emManutencao.map((r) => r.label).join(', ')}`] : []),
    ...(semPacotes.length ? [`- **🟡 SEM-PACOTE (não medidas, isto não é verde):** ${semPacotes.length} de ${results.length}: ${semPacotes.map((r) => `${r.label} (${r.sem_pacote.pacotes.join(' + ')})`).join(', ')}`] : []),
    ...(semJuizo.length ? [`- **🟡 juízo visual NÃO MEDIDO:** ${semJuizo.length} de ${results.length} tela(s) · erro=${codigosJuizo}`] : []),
    ``,
    `| rota | cliente | veredito | console | openai | resumo |`,
    `|---|---|---|---:|---|---|`,
    ...results.map((r) => r.skipped
      ? `| ${r.label} | ${clientesDa(r).join(', ') || '–'} | PULADA (sem login) | – | – | rota auth sem credencial |`
      : `| ${r.label} | ${clientesDa(r).join(', ') || '–'} | ${r.verdict === 'LIMITADO' ? '🟡 LIMITADO' : r.verdict} | ${r.consoleErrors.length} | ${r.vision.severidade} | ${r.vision.resumo} |`),
    ``,
    `_Screenshots 1440+1280 no artifact \`screen-smoke-${RUN_ID}\`. review.md por tela (append round) ao lado do .tsx._`,
    ``,
    ...(selection.unmatched.length ? [
      `**NÃO MEDIDO** — alterados neste deploy, sem rota exata em \`scripts/screen-smoke/routes.json\`:`,
      ``,
      ...selection.unmatched.map((source) => `- \`${source}\``),
      ``,
    ] : []),
  ];
  fs.writeFileSync(summaryPath, lines.join('\n'));
  log(`resumo → ${summaryPath} · geral=${worst}`);

  // GitHub step summary (aparece no run)
  if (process.env.GITHUB_STEP_SUMMARY) fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY, lines.join('\n'));

  // Avisos do que não foi medido. Saem antes dos exits: um QUEBRADO não pode escondê-los.
  if (semPacotes.length) {
    console.log(`::warning title=Smoke SEM-PACOTE (tela não medida)::${semPacotes.length} de ${results.length} rota(s) recusadas porque a empresa do smoke não tem o pacote do módulo. Não é tela quebrada, e também não é verde. Rotas: ${semPacotes.map((r) => r.label).join(', ')}`);
  }
  if (vencidas.length) {
    console.log(`::warning title=Declaração sem_pacote vencida::a rota já abre para a empresa do smoke; apague o campo sem_pacote em scripts/screen-smoke/routes.json: ${vencidas.map((r) => r.label).join(', ')}`);
  }
  if (semJuizo.length) {
    console.log(`::warning title=Juízo visual NÃO MEDIDO::${semJuizo.length} de ${results.length} tela(s) sem juízo da OpenAI (erro=${codigosJuizo}).${visaoSemCredito ? ' A conta está sem crédito: só recarga resolve, esperar não.' : ''}`);
  }

  // ALERT por cliente (decisão [W] 2026-11-15: ALERT no log + job vermelho; sem canal externo
  // até a sessão de monitoramento propor um). Uma linha por cliente afetado, grep-ável.
  if (MODO_CLIENTES) {
    for (const linha of alertasPorCliente(results, RUN_ID)) console.error(linha);
  }

  // Antes de qualquer saída: o que ficou sem rota aparece sempre, haja ou não tela quebrada.
  if (selection.unmatched.length) erroNaoMedido(selection.unmatched);

  // Vem antes dos exits: um QUEBRADO não pode esconder o que a manutenção deixou sem medir.
  if (emManutencao.length) {
    console.error(`[smoke] ::error title=NÃO MEDIDO (manutenção)::${emManutencao.length} de ${results.length} rota(s) não medidas: um deploy pôs produção em manutenção e ela não acabou no teto de ${TETO_MANUTENCAO_MS / 1000} s de espera do run. Não é tela quebrada, e também não é verde. Rotas: ${emManutencao.map((r) => r.label).join(', ')}`);
  }

  // SEM-SESSAO não é tela quebrada: é a medição que não aconteceu. Falha igual (verde vazio é
  // proibido), mas com a mensagem certa para ninguém ir caçar defeito na tela.
  if (worst === 'SEM-SESSAO') {
    const semSessao = results.filter((r) => r.verdict === 'SEM-SESSAO').map((r) => r.label);
    console.error(`[smoke] ::error::NÃO MEDIDO: ${semSessao.length} rota(s) redirecionaram para /login depois do login OK — sessão perdida, não tela quebrada: ${semSessao.join(', ')}`);
    process.exit(1);
  }

  if (worst === 'QUEBRADO') {
    console.error('[smoke] ::error::Smoke QUEBRADO — ao menos uma tela não renderizou. Ver review.md + artifact.');
    process.exit(1);
  }

  // Fail-closed: cobertura prometida e nao entregue = falha, nao verde.
  // (Vem ANTES do LIMITADO: rota pulada por falta de login segue vermelha.)
  if (skipped.length) {
    const motivo = loginEmManutencao ? 'produção em manutenção na hora do login; não é credencial'
      : credsConfigured
      ? 'login FALHOU com SMOKE_PROD_USER/PASS configurados (segredo ou conta invalidos)'
      : 'SMOKE_PROD_USER/PASS ausentes';
    console.error(`[smoke] ::error::CANARIO: ${skipped.length} rota(s) auth NAO foram exercidas (${motivo}). O verde seria vazio. Rotas: ${skipped.map((r) => r.label).join(', ')}`);
    process.exit(1);
  }

  if (emManutencao.length) process.exit(1);

  // LIMITADO: amarelo. Nenhuma tela quebrada medida, mas parte (ou todas) não foi medida por 429.
  // Fica no annotation e no resumo; não acusa tela quebrada e não some.
  if (limitadas.length) {
    console.log(`::warning title=Smoke LIMITADO (HTTP 429)::${limitadas.length} de ${results.length} tela(s) não medidas: produção respondeu 429 depois de ${TENTATIVAS_429} tentativa(s). Não é tela quebrada. Telas: ${limitadas.map((r) => r.label).join(', ')}`);
  }

  // Fail-closed do #7648: medir as telas com rota não torna verde o diff que tem tela sem rota.
  if (selection.unmatched.length) process.exit(1);
}

run().catch((e) => { console.error('[smoke] fatal:', e); process.exit(1); });
