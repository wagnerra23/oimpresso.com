import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos das telas acertadas, com dado fictício (PreviaRelatoriosSeeder e PreviaMenuSeeder). Não vai ao main.
const PASTA = 'test-results/relatorios';
const GERENTE = 3031; const ESTOQUE = 3033;
test.use({ locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(300_000);
test.use({ actionTimeout: 15_000 });
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));
const TAMANHOS = [['pc', 1440, 900], ['pc1280', 1280, 800], ['cel', 390, 844], ['cmin', 360, 780]] as const;

async function abrir(page: Page, rota: string, quem = 1) {
  await page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
  await page.waitForLoadState('networkidle').catch(() => undefined);
  await page.waitForTimeout(700);
}
async function foto(page: Page, nome: string) {
  await page.screenshot({ path: `${PASTA}/${nome}.png` });
  const m = await page.evaluate(() => ({
    sobra: document.documentElement.scrollWidth - window.innerWidth,
    tabelas: [...document.querySelectorAll('table')].map(t => [t.scrollWidth, t.parentElement?.clientWidth]),
    fora: [...document.querySelectorAll('.main-body button, .main-body a')].filter(e => { const r = e.getBoundingClientRect(); return r.width > 0 && (r.right > window.innerWidth + 1 || r.left < -1); }).map(e => e.textContent?.trim().slice(0, 30)).slice(0, 6),
  }));
  console.log(`MEDIDA ${nome} ${page.url().replace(/^.*8000/, '')} ${JSON.stringify(m)}`);
}
async function passo(f: () => Promise<void>) { try { await f(); } catch (e) { console.log(`PULOU ${String(e).slice(0, 300)}`); } }
for (const [onde, width, height] of TAMANHOS) {
  test(`telas em ${onde}`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await abrir(page, '/sells', GERENTE); await foto(page, `${onde}-01-vendas`);
    await page.evaluate(() => localStorage.setItem('oimpresso.sells.b303.foco', 'faturamento')); await page.reload(); await page.waitForTimeout(2500);
    await page.evaluate(() => [...document.querySelectorAll('.vd-kpis .os-kpi')][3]?.scrollIntoView({ block: 'center' })); await foto(page, `${onde}-01b-vendas-notas`);
    console.log(`CARTOES ${onde} ${JSON.stringify(await page.evaluate(() => [...document.querySelectorAll('.vd-kpis .os-kpi')].map(c => c.textContent)))}`);
    await page.evaluate(() => localStorage.setItem('oimpresso.sells.b303.foco', 'caixa')); await abrir(page, '/sells', GERENTE);
    await page.getByRole('button', { name: /^Pendente/ }).click(); await page.waitForTimeout(900); await foto(page, `${onde}-02-vendas-pendente`);
    await page.locator('[data-contract="saved-tree"] .vd-views-btn').click(); await page.waitForTimeout(300);
    await page.locator('.vd-views-menu').scrollIntoViewIfNeeded(); await foto(page, `${onde}-03-visoes`);
    console.log(`VISOES ${onde} ${JSON.stringify(await page.evaluate(() => { const m = document.querySelector('.vd-views-menu')!; const r = m.getBoundingClientRect(); return { topo: r.top, base: r.bottom, esq: r.left, dir: r.right, conteudo: m.scrollHeight, janela: [window.innerWidth, window.innerHeight], linhas: [...m.querySelectorAll('.vd-tree-row')].map(l => Math.round(l.getBoundingClientRect().height)) }; }))}`);
    await passo(async () => { await abrir(page, '/sells/create', GERENTE); await foto(page, `${onde}-04-nova-venda`); });
    await passo(async () => { await abrir(page, '/vendas/caixa', GERENTE); await foto(page, `${onde}-05-caixa-do-dia`); });
    await passo(async () => { await page.evaluate(() => { document.querySelector('.vc-grid')?.scrollIntoView(); }); await page.waitForTimeout(200); await foto(page, `${onde}-05b-caixa-do-dia-quadros`); });
    await passo(async () => { await abrir(page, '/vestuario/etiquetas', GERENTE); await foto(page, `${onde}-06-etiquetas`); });
    await passo(async () => { await page.getByRole('button', { name: /PDF em folha/ }).scrollIntoViewIfNeeded(); await foto(page, `${onde}-06b-etiquetas-botoes`); });
    await passo(async () => { await abrir(page, '/home', ESTOQUE); await foto(page, `${onde}-07-visao-geral-sem-painel`); });
    await passo(async () => { await abrir(page, '/reports/items-report?sale_start=2026-11-01&sale_end=2027-01-31'); await foto(page, `${onde}-08-itens`); });
    await passo(async () => { await abrir(page, '/reports/service-staff-line-orders?start_date=2026-11-01&end_date=2027-01-31'); await foto(page, `${onde}-09-itens-dos-pedidos`); });
    await passo(async () => { await abrir(page, '/cash-register/register-details'); await foto(page, `${onde}-10-fechamento`); });
  });
}
test('impressão', async ({ page }) => {
  await page.setViewportSize({ width: 1050, height: 740 });
  await abrir(page, '/reports/items-report?sale_start=2026-11-01&sale_end=2027-01-31');
  await page.pdf({ path: `${PASTA}/imp-08-itens.pdf`, preferCSSPageSize: true, printBackground: true });
});
test('escuro', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, '/sells', GERENTE); await page.locator('[data-contract="saved-tree"] .vd-views-btn').click(); await page.waitForTimeout(300); await foto(page, 'escuro-03-visoes');
});
