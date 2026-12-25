import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// @covers-us US-CONN-021
// A aba Webhooks no celular e no computador, com fotos em test-results/connector-webhooks.
// Contrato: Modules/Connector/Resources/js/Pages/Api/Index.casos.md (UC-CONN-32, 35, 37 e 38).
// Dados fictícios do VisregConnectorWebhooksSeeder; superadmin fictício do VisregUsabilidadeU2Seeder.

const PASTA = 'test-results/connector-webhooks';
const FIXTURE = 'storage/app/e2e/usabilidade-u2.json';
const plataforma: number | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')).plataforma.user_id : null;
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];

// Sessão própria: entrar como a plataforma na sessão compartilhada trocaria o login dos testes seguintes.
test.use({ storageState: { cookies: [], origins: [] } });

test.beforeEach(({}, info) => { // eslint-disable-line no-empty-pattern
  test.skip(plataforma === null, `sem ${FIXTURE}: ${info.title}`);
  mkdirSync(PASTA, { recursive: true });
});

async function abrir(page: Page, t: (typeof TAMANHOS)[number]) {
  await page.setViewportSize({ width: t.width, height: t.height });
  await page.goto(`/_visreg-login/${plataforma}?to=${encodeURIComponent('/connector/client?aba=webhooks')}`);
  await expect(page.getByRole('heading', { level: 1, name: 'Conector — webhooks' })).toBeVisible();
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.isVisible().catch(() => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
}

for (const t of TAMANHOS) {
  test(`UC-CONN-38 · a aba Webhooks cabe no ${t.nome}`, async ({ page }) => {
    await abrir(page, t);
    await expect(page.getByText('https://erp.loja.example/avisos/venda').first()).toBeVisible();
    await expect(page.getByText('Venda 1042 finalizada').first()).toBeVisible();
    await page.screenshot({ path: `${PASTA}/lista-${t.nome}.png`, fullPage: true });
    const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);

    await page.getByRole('heading', { name: 'Últimos avisos' }).evaluate((h) => h.scrollIntoView({ block: 'start' }));
    await page.screenshot({ path: `${PASTA}/avisos-${t.nome}.png` });
    await page.evaluate(() => { document.documentElement.classList.add('dark'); document.documentElement.setAttribute('data-theme', 'dark'); });
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${PASTA}/escuro-${t.nome}.png` });
    await page.evaluate(() => { document.documentElement.classList.remove('dark'); document.documentElement.setAttribute('data-theme', 'light'); });

    await page.getByRole('button', { name: 'Cadastrar destino' }).first().click();
    await page.getByLabel('Endereço que recebe o aviso').fill('http://sem-seguranca.example');
    await page.getByRole('button', { name: 'Cadastrar', exact: true }).click();
    await expect(page.getByText('Use um endereço completo que comece com https://')).toBeVisible();
    await page.screenshot({ path: `${PASTA}/cadastro-${t.nome}.png` });
  });
}

for (const t of TAMANHOS) test(`UC-CONN-37 · o segredo aparece uma vez, e recarregar não o traz de volta (${t.nome})`, async ({ page }) => {
  await abrir(page, t);
  const url = `https://example.com/avisos/${Date.now()}`;
  await page.getByRole('button', { name: 'Cadastrar destino' }).first().click();
  await page.getByLabel('Endereço que recebe o aviso').fill(url);
  await page.getByRole('button', { name: 'Cadastrar', exact: true }).click();

  const segredo = page.locator('[data-contract="webhook-segredo"] code');
  await expect(segredo).toHaveText(/^[A-Za-z0-9]{40}$/);
  await page.screenshot({ path: `${PASTA}/segredo-${t.nome}.png` });
  await page.reload();
  await expect(page.getByText(url).first()).toBeVisible();
  await expect(segredo).toHaveCount(0);

  await page.getByRole('button', { name: `Ações do destino ${url}` }).click();
  await page.getByRole('menuitem', { name: 'Desativar destino' }).click();
  await page.screenshot({ path: `${PASTA}/desativar-${t.nome}.png` });
  await page.getByRole('alertdialog').getByRole('button', { name: 'Desativar destino' }).click();
  await expect(page.getByRole('button', { name: `Ações do destino ${url}` })).toHaveCount(0);
});
