import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário, terceira parte: o Ctrl+Enter na venda comum, no PDV e na edição, com dados fictícios (PreviaConsertosSeeder). Não vai ao main.
const PASTA = 'test-results/consertos';
const DONA = 98; const VENDEDORA = 98051;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));
const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[390, 844], [1366, 768], [1440, 900]] as const) {
  test(`atalho de gravar em ${larg}`, async ({ page }) => {
    let passo = 0;
    page.setDefaultTimeout(12_000); page.setDefaultNavigationTimeout(60_000);
    await page.setViewportSize({ width: larg, height: alt });
    const abrir = async (rota: string, quem = DONA) => {
      const r = await page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
      await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => undefined);
      const c = page.getByRole('button', { name: 'Só essenciais' });
      if (await c.isVisible().catch(() => false)) { await c.click(); await c.waitFor({ state: 'hidden' }).catch(() => undefined); }
      diz(`TELA ${larg} ${rota} -> ${new URL(page.url()).pathname} ${r?.status()}`);
    };
    const tira = async (nome: string, alvo?: ReturnType<Page['locator']>) => {
      passo += 1;
      if (alvo) await alvo.first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => undefined);
      await page.waitForTimeout(500);
      const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      diz(`FOTO ${larg} ${nome} sobra ${sobra}`);
      await page.screenshot({ path: `${PASTA}/${larg}-${String(passo).padStart(2, '0')}-${nome}.png` });
    };
    const tenta = async (nome: string, f: () => Promise<unknown>) => { await f().catch(async (e: Error) => { if (page.isClosed()) throw e; diz(`FALHOU ${larg} ${nome}: ${e.message.split('\n').slice(0, 4).join(' | ').slice(0, 500)}`); await tira(`falhou-${nome}`); }); };
    const item = async (sku: string, nome: RegExp) => {
      await page.getByPlaceholder(/Buscar por nome, SKU/i).fill(sku);
      await page.getByRole('option', { name: nome }).first().click({ timeout: 20_000 });
      await expect(page.getByLabel(/^Quantidade de /).first()).toBeVisible();
    };
    const quantidade = async (n: number, v: string) => { const q = page.getByLabel(/^Quantidade de /).nth(n); await q.fill(v); await page.keyboard.press('Tab'); return q; };

    const atalho = () => page.keyboard.press('Control+Enter');
    const vender = async (rota: string, nome: string) => {
      await page.evaluate(() => localStorage.clear()).catch(() => undefined);
      await abrir(rota); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '1'); await page.waitForTimeout(600);
      // Da 1 para a 3 sem sair do campo, e grava pelo teclado.
      await page.getByLabel(/^Quantidade de /).first().fill('3'); await page.waitForTimeout(300); await tira(`${nome}-antes`, page.getByLabel(/^Quantidade de /));
      await atalho(); await expect(page).not.toHaveURL(/\/(sells|pos)\/create/, { timeout: 30_000 }); await page.waitForTimeout(800);
      await tira(`${nome}-depois-de-gravar`); await page.reload(); await page.waitForTimeout(1500); await tira(`${nome}-na-lista`);
    };
    await tenta('abrir o caixa', async () => {
      await abrir('/vendas/caixa'); const b = page.getByRole('button', { name: 'Abrir caixa e vender' });
      if (await b.isVisible().catch(() => false)) { await page.getByLabel(/troco na gaveta/).fill('100,00'); await b.click(); await page.waitForTimeout(2500); }
      await tira('caixa-aberto');
    });
    await tenta('pdv', () => vender('/pos/create', 'pdv'));
    await tenta('venda em parte', async () => {
      await page.evaluate(() => localStorage.clear()).catch(() => undefined);
      await abrir('/sells/create'); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '2'); await tira('item-da-venda', page.getByLabel(/^Quantidade de /));
      const d = page.getByLabel(/^Desconto em /).first(); if (await d.isVisible().catch(() => false)) { await d.fill('10,00'); await page.keyboard.press('Tab'); }
      await page.waitForTimeout(400); await tira('item-com-desconto', page.getByLabel(/^Quantidade de /));
      const v = page.locator('#payment-0-amount'); await v.fill('50'); await page.keyboard.press('Tab'); await tira('venda-em-parte', v);
      await atalho(); await expect(page).not.toHaveURL(/\/create/, { timeout: 30_000 }); await page.waitForTimeout(800);
    });
    await tenta('fechamento do caixa', async () => {
      await abrir('/cash-register/register-details'); await page.waitForTimeout(1500); await tira('fechamento-topo');
      await tira('fechamento-a-prazo', page.getByText(/prazo/i)); await tira('fechamento-produtos', page.getByText(/Adesivo vinil impresso/));
      await page.screenshot({ path: `${PASTA}/${larg}-fechamento-inteiro.png`, fullPage: true });
    });
    await tenta('compra', async () => {
      await abrir('/purchases/create'); await page.getByRole('combobox').filter({ hasText: 'Selecione uma loja' }).first().click(); await page.getByRole('option', { name: /Loja Centro/ }).first().click();
      const b = page.getByPlaceholder('Buscar produto pelo nome ou código…'); await b.fill('Adesivo'); await page.waitForTimeout(1500); await tira('compra-busca', b);
      await page.getByText(/Vinil adesivo branco rolo/).first().click(); await page.waitForTimeout(800);
      await page.getByLabel(/^Quantidade de /).first().fill('12'); await page.getByLabel(/^Custo unitário de /).first().fill('1234.56'); await page.keyboard.press('Tab'); await tira('compra-item', page.getByLabel(/^Quantidade de /));
    });
    await tenta('cliente digitado e não escolhido', async () => {
      await page.evaluate(() => localStorage.clear()).catch(() => undefined);
      await abrir('/sells/create'); await item('ADES-01', /Adesivo vinil/i); await page.getByLabel('Buscar cliente').first().fill('Padaria'); await page.waitForTimeout(1200); await atalho(); await page.waitForTimeout(600); await tira('cliente-nao-escolhido');
    });
    await tenta('financeiro', async () => { await abrir('/financeiro/unificado'); await page.waitForTimeout(1500); await tira('financeiro-lista', page.getByRole('button', { name: /Recebi$/ }).nth(3)); });
  });
}
