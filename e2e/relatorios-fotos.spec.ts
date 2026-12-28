import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos dos oito relatórios com dado fictício (PreviaRelatoriosSeeder). Não vai ao main.
const PASTA = 'test-results/relatorios';
test.use({ locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(300_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const TELAS: Array<[string, string]> = [
  ['1-detalhado', 'product-sell-report'], ['2-com-compra', 'product-sell-report-with-purchase'], ['3-por-dia', 'product-sell-grouped-report'],
  ['4-categoria', 'product-sell-grouped-by?group_by=category'], ['5-marca', 'product-sell-grouped-by?group_by=brand'], ['6-vendedores', 'sales-representative-report'],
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
test('vendedor escolhido, as quatro listas', async ({ page }) => {
  for (const [onde, width, height] of [['pc', 1440, 1100], ['cel', 390, 1500]] as const) {
    await page.setViewportSize({ width, height });
    await abrir(page, '/reports/sales-representative-report');
    await page.getByRole('combobox', { name: 'Vendedor' }).click();
    await page.getByRole('option', { name: /Bruna/ }).click();
    for (const [n, aba] of [['a-vendas', 'Vendas adicionadas'], ['b-comissao', 'Vendas com comissão'], ['c-despesas', 'Despesas'], ['d-pagamentos', 'Pagamentos com comissão']] as const) {
      await page.getByRole('tab', { name: aba }).click();
      await page.waitForLoadState('networkidle').catch(() => undefined);
      await page.waitForTimeout(500);
      await page.locator('[data-contract="listas-do-vendedor"]').scrollIntoViewIfNeeded();
      await foto(page, `${onde}-7${n}`);
    }
  }
});
test('comprovante da venda impresso', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1100 });
  await abrir(page, '/reports/product-sell-report');
  const venda = await page.locator('a[href^="/sells/"]').first().getAttribute('href');
  await abrir(page, `/sells?open=${venda!.split('/').pop()}`);
  await page.getByRole('button', { name: /Resumo/ }).first().click();
  await page.waitForSelector('.vd-transcript-bd');
  await page.waitForTimeout(700);
  await foto(page, 'pc-8-resumo');
  await page.pdf({ path: `${PASTA}/imp-8-resumo.pdf`, preferCSSPageSize: true, printBackground: true });
});
test('escuro', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize({ width: 1440, height: 1100 });
  for (const [n, r] of [TELAS[0]!, TELAS[3]!, TELAS[5]!]) { await abrir(page, `/reports/${r}`); await foto(page, `escuro-${n}`); }
});
test('vazio', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, '/reports/product-sell-grouped-by?group_by=category&start_date=2020-01-01&end_date=2020-01-31');
  await foto(page, 'vazio-categoria');
});
