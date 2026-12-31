import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos dos oito relatórios com dado fictício (PreviaRelatoriosSeeder). Não vai ao main.
const PASTA = 'test-results/relatorios';
test.use({ locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(300_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const D = 'start_date=2026-11-01&end_date=2027-01-31';
const TELAS: Array<[string, string]> = [
  ['01-fechamento', '/cash-register/9001'], ['02-contagem', '/cash-register/close-register'], ['03-itens', `/reports/items-report?sale_start=2026-11-01&sale_end=2027-01-31`],
  ['03b-itens-ajuste', '/reports/items-report?q=SA2026'],
  ['04-ajustes', '/reports/stock-adjustment-report'], ['05-validade', '/reports/stock-expiry'], ['06-lotes', '/reports/lot-report'], ['07-mesas', `/reports/table-report?${D}`],
  ['08-atendentes', `/reports/service-staff-report?${D}`], ['09-itens-atendente', `/reports/service-staff-line-orders?${D}`],
];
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
    tabelas: [...document.querySelectorAll('table')].map(t => [t.scrollWidth, t.parentElement?.clientWidth, t.querySelectorAll('tbody tr').length]),
    alvos: [...document.querySelectorAll('main button, main a')].filter(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height < 24; }).length,
  }));
  console.log(`MEDIDA ${nome} ${page.url().replace(/^.*8000/, '')} ${JSON.stringify(m)}`);
}
for (const [onde, width, height] of [['pc', 1440, 1100], ['cel', 390, 1500], ['cmin', 360, 1400]] as const) {
  test(`telas em ${onde}`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    for (const [n, r] of TELAS) { await abrir(page, r); await foto(page, `${onde}-${n}`); }
    // O resto da página, onde ela passa da dobra.
    for (const [n, r] of [TELAS[0]!, TELAS[1]!]) {
      await abrir(page, r);
      await page.getByText(n === '01-fechamento' ? 'Cédulas e moedas contadas' : 'Fechar o caixa com esta contagem').last().scrollIntoViewIfNeeded();
      await page.waitForTimeout(400);
      await foto(page, `${onde}-${n}-fim`);
    }
    await abrir(page, '/reports/sales-representative-report');
    await expect(page.locator('[data-contract="listas-do-vendedor"] tbody tr')).toHaveCount(25, { timeout: 20000 });
    await page.getByRole('tab', { name: 'Vendas adicionadas' }).click();
    await expect(page.getByText('Carregando a lista…')).toHaveCount(0, { timeout: 20000 });
    await page.locator('[data-contract="listas-do-vendedor"]').scrollIntoViewIfNeeded();
    await foto(page, `${onde}-10-vendedores-devolucao`);
    await abrir(page, '/reports/stock-adjustment-report');
    await page.getByRole('button', { name: /^SA2026/ }).first().click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.waitForTimeout(500);
    await foto(page, `${onde}-11-ajuste-aberto`);
  });
}
test('contagem com diferença', async ({ page }) => {
  for (const [onde, width, height] of [['pc', 1440, 1100], ['cel', 390, 1500], ['cmin', 360, 1400]] as const) {
    await page.setViewportSize({ width, height });
    await abrir(page, '/cash-register/close-register');
    await page.getByLabel(/^R\$\s?100,00$/).fill('20', { timeout: 15000 });
    await page.getByLabel(/^R\$\s?50,00$/).fill('7', { timeout: 15000 });
    await page.waitForTimeout(400);
    await page.getByTestId('fc-diferenca-contada').scrollIntoViewIfNeeded();
    await foto(page, `${onde}-02b-contagem-com-diferenca`);
  }
});
test('atendentes sem acesso às vendas', async ({ page }) => {
  for (const [onde, width, height] of [['pc', 1440, 1100], ['cel', 390, 1500], ['cmin', 360, 1400]] as const) {
    await page.setViewportSize({ width, height });
    await abrir(page, '/reports/service-staff-report', 9500);
    await foto(page, `${onde}-12-atendentes-sem-acesso`);
  }
});
test('impressão', async ({ page }) => {
  await page.setViewportSize({ width: 1050, height: 740 });
  for (const [n, r] of TELAS.filter(([n]) => n !== '02-contagem')) {
    await abrir(page, r);
    await page.waitForTimeout(300);
    await page.pdf({ path: `${PASTA}/imp-${n}.pdf`, preferCSSPageSize: true, printBackground: true });
  }
});
test('escuro', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize({ width: 1440, height: 1100 });
  for (const [n, r] of [TELAS[0]!, TELAS[2]!, TELAS[3]!, TELAS[5]!]) { await abrir(page, r); await foto(page, `escuro-${n}`); }
});
test('vazio', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, '/reports/items-report?sale_start=2020-01-01&sale_end=2020-01-31');
  await foto(page, 'vazio-itens');
});
