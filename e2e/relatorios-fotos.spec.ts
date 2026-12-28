import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos dos oito relatórios com dado fictício (PreviaRelatoriosSeeder). Não vai ao main.
const PASTA = 'test-results/relatorios';
test.use({ locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(300_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const TELAS: Array<[string, string]> = [
  ['1-lucro', 'profit-loss'], ['2-estoque', 'stock-report'], ['3-fiscal', 'tax-report'], ['4-contatos', 'customer-supplier'],
  ['5-compras-produto', 'product-purchase-report'], ['6-pagamentos-compra', 'purchase-payment-report'], ['7-pagamentos-venda', 'sell-payment-report'], ['8-caixa', 'register-report'],
];
async function abrir(page: Page, rota: string) {
  await page.goto(`/_visreg-login/1?to=${encodeURIComponent(rota)}`);
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
  await page.waitForLoadState('networkidle').catch(() => undefined);
  await page.waitForTimeout(700);
}
async function foto(page: Page, nome: string) {
  await page.screenshot({ path: `${PASTA}/${nome}.png` });
  const m = await page.evaluate(() => ({
    sobra: document.documentElement.scrollWidth - window.innerWidth,
    tabelas: [...document.querySelectorAll('table')].map(t => [t.scrollWidth, t.parentElement?.clientWidth, t.querySelectorAll('tbody tr').length]),
    alvos: [...document.querySelectorAll('main button, main a')].filter(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height < 24; }).length,
  }));
  console.log(`MEDIDA ${nome} ${page.url().replace(/^.*8000/, '')} ${JSON.stringify(m)}`);
}
test('computador', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1100 });
  for (const [n, r] of TELAS) { await abrir(page, `/reports/${r}`); await foto(page, `pc-${n}`); }
});
test('celular', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 1500 });
  for (const [n, r] of TELAS) { await abrir(page, `/reports/${r}`); await foto(page, `cel-${n}`); }
});
test('impressão', async ({ page }) => {
  await page.setViewportSize({ width: 1050, height: 740 });
  for (const [n, r] of TELAS) {
    await abrir(page, `/reports/${r}`);
    await page.pdf({ path: `${PASTA}/imp-${n}.pdf`, preferCSSPageSize: true, printBackground: true });
  }
});
test('escuro', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize({ width: 1440, height: 1100 });
  for (const [n, r] of [TELAS[0], TELAS[1], TELAS[7]]) { await abrir(page, `/reports/${r}`); await foto(page, `escuro-${n}`); if (n === '2-estoque') await page.pdf({ path: `${PASTA}/imp-9-escuro.pdf`, preferCSSPageSize: true, printBackground: true }); }
});
test('vazio', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, '/reports/sell-payment-report?start_date=2020-01-01&end_date=2020-01-31');
  await foto(page, 'vazio-pagamentos-venda');
});
