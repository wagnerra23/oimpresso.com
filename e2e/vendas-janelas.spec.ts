import { test, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';

// Temporário: as janelas mexidas no conserto do percurso, só para conferir a aparência.
const PASTA = 'test-results/vendas-grade';
const TAM = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];
test.use({ storageState: { cookies: [], origins: [] } });
const tira = async (page: Page, nome: string) => { mkdirSync(PASTA, { recursive: true }); await page.waitForTimeout(700); await page.screenshot({ path: `${PASTA}/janela-${nome}.png` }); };
const ir = (page: Page, rota: string) => page.goto(`/_visreg-login/90001?to=${encodeURIComponent(rota)}`);
const semCookies = async (page: Page) => { const c = page.getByRole('button', { name: 'Só essenciais' }); if (await c.isVisible().catch(() => false)) await c.click(); };

for (const t of TAM) {
  const passos: Array<[string, (p: Page) => Promise<void>]> = [
    ['novo-negocio', async (p) => { await ir(p, '/crm/funil'); await p.waitForTimeout(1500); await semCookies(p); await p.getByRole('button', { name: 'Novo negócio' }).first().click(); }],
    ['ganhar', async (p) => { await ir(p, '/crm/negocios/90103'); await p.waitForTimeout(1500); await semCookies(p); await p.getByRole('button', { name: 'Ganho', exact: true }).click(); }],
    ['aceite', async (p) => { await ir(p, '/crm/negocios/90103'); await p.waitForTimeout(1500); await semCookies(p); await p.getByRole('button', { name: 'Registrar aceite' }).first().click(); }],
    ['link', async (p) => { await ir(p, '/crm/negocios/90103'); await p.waitForTimeout(1500); await semCookies(p); await p.getByRole('button', { name: /Mandar ao cliente|Gerar outro link/ }).first().click(); const c = p.getByRole('dialog').getByRole('button', { name: 'Gerar outro link' }); if (await c.isVisible().catch(() => false)) { await tira(p, `outro-link-${t.nome}`); await c.click(); } await p.waitForTimeout(1500); }],
    ['ganhar-com-aceite', async (p) => {
      await ir(p, '/crm/negocios/90103'); await p.waitForTimeout(1500); await semCookies(p);
      if (t.nome === 'celular') {
        await p.getByRole('button', { name: 'Registrar aceite' }).first().click(); await p.getByLabel('Quem aceitou').fill('Rita Exemplo'); await p.getByRole('combobox', { name: 'Por onde' }).click(); await p.getByRole('option', { name: 'Por telefone' }).click();
        await p.getByRole('button', { name: 'Registrar', exact: true }).click(); await p.waitForTimeout(2500); await tira(p, 'depois-do-aceite');
      }
      await p.getByRole('button', { name: 'Ganho', exact: true }).click();
    }],
  ];
  for (const [nome, faz] of passos) test(`janela ${nome} ${t.nome}`, async ({ page }) => { await page.setViewportSize({ width: t.width, height: t.height }); await faz(page); await tira(page, `${nome}-${t.nome}`); });
}
