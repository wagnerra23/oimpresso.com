import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário, segunda parte: fotos das perguntas, da página de acesso negado e do menu, com dados fictícios (PreviaConsertosSeeder). Não vai ao main.
const PASTA = 'test-results/consertos';
const DONA = 98; const VENDEDORA = 98051;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));
const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[390, 844], [1366, 768]] as const) {
  test(`perguntas e acesso em ${larg}`, async ({ page }) => {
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

    const pergunta = async (nome: string) => { const d = page.getByRole('alertdialog'); await d.waitFor({ timeout: 20_000 }); await tira(nome); await d.getByRole('button', { name: /Cancelar|Voltar/i }).first().click(); };
    await tenta('venda de outro ano', async () => {
      await abrir('/sells/create'); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '2');
      await page.locator('#transaction_date').fill('2026-01-02T10:00');
      await page.getByRole('button', { name: /^Salvar venda/i }).first().click(); await pergunta('venda-data-de-outro-ano');
      await page.evaluate(() => localStorage.clear());
    });
    await tenta('compra de outro ano', async () => {
      await abrir('/purchases/create?v=2');
      await page.locator('#location_id').click(); await page.getByRole('option', { name: /Loja Centro/ }).first().click(); await page.waitForTimeout(1500);
      await page.getByPlaceholder('Buscar fornecedor pelo nome…').pressSequentially('Vinil', { delay: 40 });
      await page.getByRole('option', { name: /Distribuidora de Vinil/i }).first().click();
      await page.getByPlaceholder(/Buscar produto pelo nome ou código/i).pressSequentially('Vinil adesivo', { delay: 40 });
      await page.getByRole('option', { name: /Vinil adesivo branco/i }).first().click();
      await page.locator('#transaction_date').fill('2026-01-02T10:00');
      await page.getByRole('button', { name: /Salvar compra/i }).first().click(); await pergunta('compra-data-de-outro-ano');
    });
    await tenta('compra editada, outro ano', async () => {
      await abrir('/purchases/COMPRA/edit?v=2'.replace('COMPRA', process.env.COMPRA_ID ?? '0'));
      const d = page.locator('input[type="datetime-local"]').first(); await d.waitFor({ timeout: 20_000 }); await d.fill('2026-01-02T10:00');
      await page.locator('button[type="submit"]').first().click(); await pergunta('compra-editada-data-de-outro-ano');
    });
    await tenta('baixa de outro ano', async () => {
      await abrir('/financeiro/unificado?lente=receber');
      const linha = page.getByRole('row').filter({ hasText: 'Padaria Pão Quente Fictícia UX98' }).first(); await linha.waitFor({ timeout: 20_000 });
      const naLinha = linha.getByRole('button', { name: /^Recebi/i });
      if (await naLinha.isVisible().catch(() => false)) await naLinha.click();
      else { await page.getByText('Padaria Pão Quente Fictícia UX98').first().click(); await page.waitForTimeout(1200); await page.getByRole('dialog').getByRole('button', { name: /^(Recebi|Receber|Dar baixa)/i }).first().click(); }
      await page.locator('#bx-valor').waitFor(); await page.locator('#bx-data').fill('2026-01-02');
      await page.getByRole('button', { name: /Confirmar recebimento/i }).click(); await pergunta('baixa-data-de-outro-ano');
    });
    await tenta('medida fora do comum', async () => {
      await abrir('/comunicacao-visual');
      const novo = page.getByRole('button', { name: /Novo orçamento/i }).first(); if (await novo.isVisible().catch(() => false)) await novo.click();
      await page.getByLabel('Descrição da peça').first().fill('Banner'); await page.getByLabel('Largura em metros').first().fill('120'); await page.keyboard.press('Tab');
      await page.getByLabel('Altura em metros').first().fill('80'); await page.keyboard.press('Tab');
      const preco = page.getByLabel('Preço por metro quadrado').first(); await preco.fill('50'); await page.keyboard.press('Tab'); await page.waitForTimeout(1500);
      await tira('orcamento-medida', page.getByLabel('Largura em metros'));
      await page.getByRole('button', { name: 'Salvar orçamento' }).first().click(); await pergunta('orcamento-pergunta-a-medida');
    });
    await tenta('caixa de outro dia', async () => {
      await abrir('/sells/create', VENDEDORA); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '1');
      await page.getByRole('button', { name: /Restante em Dinheiro/i }).click();
      await page.getByRole('button', { name: /^Salvar venda/i }).first().click();
      await expect(page).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
      await page.getByText(/aberto desde/).first().waitFor({ timeout: 10_000 }); await tira('venda-caixa-de-outro-dia');
    });
    await tenta('menu da linha', async () => {
      await abrir('/sells', VENDEDORA); await page.getByRole('button', { name: 'Ações da venda' }).first().click(); await page.getByRole('menu').waitFor(); await tira('vendas-menu-da-vendedora');
      await abrir('/sells'); await page.getByRole('button', { name: 'Ações da venda' }).first().click(); await page.getByRole('menu').waitFor(); await tira('vendas-menu-da-dona');
    });
    await tenta('busca do menu', async () => {
      for (const [palavra, nome] of [['fiado', 'menu-busca-fiado'], ['xyzw', 'menu-busca-sem-resultado']] as const) {
        await abrir('/sells'); if (larg === 390) { await page.locator('header button, .sb-mobile-toggle').first().click(); await page.waitForTimeout(600); }
        await page.getByRole('button', { name: /Buscar tela ou ação/i }).first().click();
        await page.getByPlaceholder('Buscar tela ou ação').fill(palavra); await tira(nome);
      }
    });
    await tenta('modelo de função', async () => {
      await abrir('/roles'); await page.getByRole('button', { name: /Nova função|Criar função|Nova/i }).first().click();
      const m = page.getByRole('button', { name: 'Operador de caixa' }); await m.waitFor({ timeout: 20_000 }); await m.click(); await tira('funcao-operador-de-caixa');
    });
    await tenta('acesso negado', async () => { await abrir('/roles', VENDEDORA); await tira('acesso-negado'); });
    await tenta('link vencido', async () => { await page.context().clearCookies(); const r = await page.goto('/feedback?expires=1&signature=x'); diz(`TELA ${larg} link ${r?.status()}`); await tira('link-vencido'); });
  });
}
