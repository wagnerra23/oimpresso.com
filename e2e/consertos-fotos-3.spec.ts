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
    const ultimaVenda = () => page.evaluate(async (base) => {
      for (let id = base + 30; id > base; id--) { const r = await fetch(`/sells/${id}/edit`); if (r.ok && r.url.endsWith(`/sells/${id}/edit`)) return id; }
      return 0;
    }, Number(process.env.VENDA_ID));
    page.on('response', async (r) => { if (['PUT', 'POST'].includes(r.request().method()) && /\/(pos|sells)\//.test(r.url())) diz(`ENVIO ${larg} ${r.request().method()} ${new URL(r.url()).pathname} ${r.status()} -> ${r.headers()['location'] ?? ''}`); });
    await tenta('abrir o caixa', async () => {
      await abrir('/vendas/caixa'); const b = page.getByRole('button', { name: 'Abrir caixa e vender' });
      if (await b.isVisible().catch(() => false)) { await page.getByLabel(/troco na gaveta/).fill('100,00'); await b.click(); await page.waitForTimeout(2500); }
      await tira('caixa-aberto');
    });
    await tenta('pdv', () => vender('/pos/create', 'pdv'));
    await tenta('editar', async () => {
      await abrir('/sells'); const id = await ultimaVenda(); diz(`VENDA PARA EDITAR ${id}`);
      await abrir(`/sells/${id}/edit`); const q = page.getByLabel(/^Quantidade de /).first(); await q.waitFor({ timeout: 20_000 });
      await q.fill('5'); await tira('edicao-antes', q); await atalho(); await page.waitForTimeout(1500); await tira('edicao-logo-depois'); diz(`AVISO ${larg} ${(await page.locator('[data-sonner-toast], [role=alert]').allInnerTexts()).join(' | ').slice(0, 400)}`); await expect(page).not.toHaveURL(/\/edit/, { timeout: 15_000 }); await page.waitForTimeout(800); await tira('edicao-depois-de-gravar');
      await abrir('/sells'); await tira('edicao-na-lista');
    });
    await tenta('venda em parte', async () => {
      await page.evaluate(() => localStorage.clear()).catch(() => undefined);
      await abrir('/sells/create'); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '2'); await tira('item-da-venda', page.getByLabel(/^Quantidade de /));
      const d = page.getByLabel(/^Desconto de /).first(); if (await d.isVisible().catch(() => false)) { await d.fill('10'); await page.keyboard.press('Tab'); }
      await page.waitForTimeout(400); await tira('item-com-desconto', page.getByLabel(/^Quantidade de /));
      const v = page.locator('#payment-0-amount'); await v.fill('50'); await page.keyboard.press('Tab'); await tira('venda-em-parte', v);
      await atalho(); await expect(page).not.toHaveURL(/\/create/, { timeout: 30_000 }); await page.waitForTimeout(800);
      await abrir('/sells'); await page.getByRole('tab', { name: /Pendente/ }).or(page.getByRole('button', { name: /Pendente/ })).first().click(); await page.waitForTimeout(1500); await tira('aba-pendente');
    });
    await tenta('fechamento', async () => { await abrir('/vendas/caixa'); await page.waitForTimeout(1500); await tira('caixa-do-dia'); await page.getByRole('button', { name: 'Fechar caixa' }).first().click(); await page.waitForTimeout(2500); await tira('fechar-caixa'); });
    await tenta('compra', async () => {
      await abrir('/purchases/create'); await page.getByRole('combobox').filter({ hasText: 'Selecione uma loja' }).first().click(); await page.getByRole('option', { name: /Loja Centro/ }).first().click();
      const b = page.getByPlaceholder('Buscar produto pelo nome ou código…'); await b.fill('Adesivo'); await page.waitForTimeout(1500); await tira('compra-busca', b);
      await page.getByText('Adesivo vinil impresso').first().click(); await page.waitForTimeout(800);
      await page.getByLabel(/^Quantidade de /).first().fill('12'); await page.getByLabel(/^Custo unitário de /).first().fill('1234.56'); await page.keyboard.press('Tab'); await tira('compra-item', page.getByLabel(/^Quantidade de /));
    });
    await tenta('orçamento por m2', async () => { await abrir(`/comunicacao-visual?orcamento=${process.env.ORC_ID}`); await page.waitForTimeout(1000); await tira('orcamento-salvo'); });
    await tenta('receber', async () => {
      await abrir('/financeiro/unificado'); await page.waitForTimeout(1500); const b = page.getByRole('button', { name: /Recebi$/ }).first(); await tira('financeiro-lista', b);
      await b.click(); const v = page.getByLabel(/^Valor/).first(); await v.waitFor(); await v.fill('99999,00'); await page.waitForTimeout(500); await tira('receber-a-mais');
    });
    await tenta('faixa do suporte', async () => {
      const r = await page.goto(`/_visreg-login/98052?to=${encodeURIComponent('/sign-in-as-user/98?save_current=true')}`); await page.waitForTimeout(1500); diz(`SUPORTE ${page.url()} ${r?.status()}`);
      await page.goto('/sells'); await page.waitForTimeout(1500); await tira('faixa-do-suporte');
      await page.keyboard.press('Control+k'); await page.waitForTimeout(800); await tira('busca-com-faixa'); await page.keyboard.press('Escape');
      await page.goto('/financeiro/unificado'); await page.waitForTimeout(1500); await page.getByRole('button', { name: /Recebi$/ }).first().click(); await page.waitForTimeout(800); await tira('gaveta-com-faixa');
    });
  });
}
