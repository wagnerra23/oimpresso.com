import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos dos avisos e recusas novos, com dados fictícios (PreviaConsertosSeeder). Não vai ao main.
const PASTA = 'test-results/consertos';
const DONA = 98;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));
const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[390, 844], [1366, 768]] as const) {
  test(`avisos e recusas em ${larg}`, async ({ page }) => {
    let passo = 0;
    page.setDefaultTimeout(12_000); page.setDefaultNavigationTimeout(60_000);
    await page.setViewportSize({ width: larg, height: alt });
    const abrir = async (rota: string) => {
      const r = await page.goto(`/_visreg-login/${DONA}?to=${encodeURIComponent(rota)}`);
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

    await tenta('venda', async () => {
      await abrir('/sells/create');
      await item('ADES-01', /Adesivo vinil/i); await item('LONA-440', /Lona 440/i);
      let q = await quantidade(0, '0'); await tira('venda-quantidade-zero', q);
      q = await quantidade(0, '2,4'); await quantidade(1, '1,2'); await tira('venda-quantidade-quebrada', q);
      const desconto = page.locator('#discount_amount');
      await desconto.fill('150'); await page.keyboard.press('Tab'); await tira('venda-desconto-acima-de-100', desconto);
      await desconto.fill('0'); await page.keyboard.press('Tab');
      const noItem = page.getByLabel(/^Desconto em /).first(); await noItem.fill('9999'); await page.keyboard.press('Tab'); await tira('venda-desconto-do-item-maior', noItem);
      await noItem.fill('0'); await page.keyboard.press('Tab');
    });
    await tenta('venda com o caixa fechado', async () => {
      await page.getByRole('button', { name: /Restante em Dinheiro/i }).click();
      await page.getByRole('button', { name: /^Salvar venda/i }).first().click();
      await expect(page).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
      await page.getByText(/Seu caixa está fechado/).first().waitFor({ timeout: 10_000 });
      await tira('venda-gravada-caixa-fechado');
    });
    await tenta('página atualizada no meio', async () => {
      await abrir('/sells/create'); await item('ADES-01', /Adesivo vinil/i); await quantidade(0, '2');
      await page.route('**/pos', () => undefined); // a resposta nunca chega
      await page.getByRole('button', { name: /^Salvar venda/i }).first().click(); await page.waitForTimeout(800);
      await page.reload(); await page.unroute('**/pos');
      const aviso = page.locator('[data-contract="envio-cortado"]'); await aviso.waitFor({ timeout: 20_000 });
      await tira('venda-pagina-atualizada', aviso);
      await page.getByRole('button', { name: 'Não está lá, recuperar' }).click(); await page.waitForTimeout(600); await tira('venda-recuperada');
      await page.evaluate(() => localStorage.clear());
    });
    await tenta('baixa', async () => {
      await abrir('/financeiro/unificado?lente=receber');
      const nome = 'Padaria Pão Quente Fictícia UX98';
      const linha = page.getByRole('row').filter({ hasText: nome }).first();
      const filtro = page.getByPlaceholder(/Filtrar nesta lista/i);
      if (!(await linha.isVisible().catch(() => false)) && await filtro.isVisible().catch(() => false)) { await filtro.fill('Pão Quente'); await page.keyboard.press('Enter'); await page.waitForTimeout(1500); }
      const naLinha = linha.getByRole('button', { name: /^Recebi/i });
      if (await naLinha.isVisible().catch(() => false)) await naLinha.click();
      else { await page.getByText(nome).first().click(); await page.waitForTimeout(1200); await tira('baixa-o-titulo'); await page.getByRole('dialog').getByRole('button', { name: /^(Recebi|Receber|Dar baixa)/i }).first().click(); }
      const valor = page.locator('#bx-valor'); await valor.waitFor();
      await valor.fill('480'); await tira('baixa-faltaram-os-centavos', valor);
      await valor.fill('480000'); await tira('baixa-passa-do-aberto', valor);
      if (larg === 1366) { // um título só: no celular ele já estaria baixado
        await page.getByRole('button', { name: /Confirmar recebimento/i }).click(); await page.waitForTimeout(1500); await tira('baixa-gravada');
      }
    });
    await tenta('compra nova', async () => {
      await abrir('/purchases/create?v=2');
      await page.locator('#location_id').click(); await page.getByRole('option', { name: /Loja Centro/ }).first().click();
      await page.getByPlaceholder('Buscar fornecedor pelo nome…').pressSequentially('Vinil', { delay: 40 });
      await page.getByRole('option', { name: /Distribuidora de Vinil/i }).first().click();
      await page.getByPlaceholder(/Buscar produto pelo nome ou código/i).pressSequentially('Vinil adesivo', { delay: 40 });
      await page.getByRole('option', { name: /Vinil adesivo branco/i }).first().click();
      const linha = page.locator('[data-contract="purchase-itens"] tbody tr').first(); await linha.waitFor();
      await linha.locator('input[type="number"]').first().fill('0');
      await page.getByRole('button', { name: /Salvar compra/i }).first().click();
      const recusa = page.getByRole('alert').filter({ hasText: /quantidade/i }); await recusa.first().waitFor({ timeout: 20_000 });
      await tira('compra-quantidade-zero', recusa);
      await linha.locator('input[type="number"]').first().fill('1');
      await page.locator('#discount_amount').fill('99999'); await page.getByRole('button', { name: /Salvar compra/i }).first().click();
      const desconto = page.getByText(/O desconto é maior que o valor da compra/); await desconto.first().waitFor({ timeout: 20_000 }); await tira('compra-desconto-maior', desconto);
    });
    await tenta('compra editada', async () => {
      await abrir('/purchases/COMPRA/edit?v=2'.replace('COMPRA', process.env.COMPRA_ID ?? '0'));
      const q = page.getByLabel(/^Quantidade de /).first(); await q.waitFor({ timeout: 20_000 }); await q.fill('0');
      await page.locator('button[type="submit"]').first().click();
      const recusa = page.getByRole('alert').filter({ hasText: /quantidade/i }); await recusa.first().waitFor({ timeout: 20_000 }); await tira('compra-editada-quantidade-zero', recusa);
    });
    await tenta('produção acima da área', async () => {
      await abrir('/comunicacao-visual/ordens/OS'.replace('OS', process.env.OS_ID ?? '0'));
      const m2 = page.locator('#ap-m2'); await m2.waitFor({ timeout: 20_000 }); await m2.fill('40'); await tira('os-produzindo', m2);
      await page.getByRole('button', { name: 'Terminar o trabalho' }).click();
      await page.getByRole('alertdialog').waitFor({ timeout: 20_000 }); await tira('os-pergunta-os-metros');
      await page.getByRole('button', { name: /Cancelar|Voltar/i }).last().click();
    });
  });
}
