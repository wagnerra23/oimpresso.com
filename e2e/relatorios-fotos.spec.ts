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
const VENDEDORA = 3032; // a dona do turno aberto
for (const [tema, largura, altura] of [['claro', 360, 780], ['escuro', 360, 780], ['claro', 1440, 900]] as const) {
  test(`caixa do dia ${tema} ${largura}`, async ({ page }) => {
    if (tema === 'escuro') await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
    await page.setViewportSize({ width: largura, height: altura });
    await abrir(page, '/vendas/caixa', VENDEDORA);
    await page.getByRole('table', { name: 'Totais do turno por forma de pagamento' }).waitFor();
    const nome = `acerto-${largura}-${tema}`;
    await page.evaluate(() => { document.querySelector('.vc-grid')?.scrollIntoView(); }); await page.waitForTimeout(300);
    await page.screenshot({ path: `${PASTA}/${nome}-tela.png` });
    await page.setViewportSize({ width: largura, height: 3000 }); await page.waitForTimeout(300); // o quadro comprido sai inteiro
    const cartoes = page.locator('.vc-grid > .vc-card');
    for (let i = 0; i < await cartoes.count(); i++) await cartoes.nth(i).screenshot({ path: `${PASTA}/${nome}-quadro-${i + 1}.png` });
    console.log(`TABELA ${nome} ${JSON.stringify(await page.evaluate(() => ({
      sobra: document.documentElement.scrollWidth - window.innerWidth,
      cartoes: [...document.querySelectorAll('.vc-card')].map((c) => [c.querySelector('h3')?.textContent, c.scrollWidth, c.clientWidth]),
      tabelas: [...document.querySelectorAll('.vc-pay-table')].map((t) => [t.getAttribute('aria-label') ?? t.querySelector('th')?.textContent, t.scrollWidth, t.parentElement!.clientWidth]),
    })))}`);
  });
}
