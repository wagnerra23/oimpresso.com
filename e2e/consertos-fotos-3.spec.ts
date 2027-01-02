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

for (const [larg, alt] of [[390, 844], [1366, 768]] as const) {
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
    const ultimaVenda = () => page.evaluate(async (base) => {
      for (let id = base + 30; id > base; id--) { const r = await fetch(`/sells/${id}/edit`); if (r.ok && r.url.endsWith(`/sells/${id}/edit`)) return id; }
      return 0;
    }, Number(process.env.VENDA_ID));
    page.on('response', async (r) => { if (['PUT', 'POST'].includes(r.request().method()) && /\/(pos|sells)\//.test(r.url())) diz(`ENVIO ${larg} ${r.request().method()} ${new URL(r.url()).pathname} ${r.status()} -> ${r.headers()['location'] ?? ''}`); });
    await tenta('busca do menu', async () => {
      await page.goto(`/_visreg-login/98052?to=${encodeURIComponent('/sign-in-as-user/98?save_current=true')}`); await page.waitForTimeout(1500);
      await page.goto('/sells'); await page.waitForTimeout(1500); await page.locator('button[aria-label="Buscar tela ou ação"]:visible, button:visible:has-text("Buscar tela ou ação")').last().click(); await page.waitForTimeout(800); await tira('busca-do-menu-com-faixa');
    });
  });
}
