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
for (const tema of ['claro', 'escuro'] as const) for (const largura of [360, 390]) {
  test(`caixa do dia ${tema} ${largura}`, async ({ page }) => {
    if (tema === 'escuro') await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
    await page.setViewportSize({ width: largura, height: 780 });
    await abrir(page, '/vendas/caixa', GERENTE);
    await page.locator('.vc-pay-table tbody tr').first().waitFor();
    const nome = `caixa-do-dia-${largura}-${tema}`;
    await page.evaluate(() => { document.querySelector('.vc-grid')?.scrollIntoView(); }); await page.waitForTimeout(300);
    await page.screenshot({ path: `${PASTA}/${nome}.png` });
    await page.locator('.vc-card', { has: page.locator('.vc-pay-table') }).first().screenshot({ path: `${PASTA}/${nome}-tabela.png` });
    console.log(`TABELA ${nome} ${JSON.stringify(await page.evaluate(() => {
      const t = document.querySelector('.vc-pay-table')!; const caixa = t.closest('.vc-card')!.getBoundingClientRect();
      const texto = (c: Element) => { const r = document.createRange(); r.selectNodeContents(c); const b = r.getBoundingClientRect(); return [c.textContent?.trim(), Math.round(b.left * 10) / 10, Math.round(b.right * 10) / 10, Math.round(b.height)]; };
      return { letra: getComputedStyle(t.querySelector('th')!).fontSize, tabela: [t.scrollWidth, t.parentElement!.clientWidth], cartao: [caixa.left, caixa.right], sobra: document.documentElement.scrollWidth - window.innerWidth,
        linhas: [...t.querySelectorAll('tr')].map((l) => [Math.round(l.getBoundingClientRect().height), ...[...l.children].map(texto)]) };
    }))}`);
  });
}
