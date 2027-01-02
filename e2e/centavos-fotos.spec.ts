import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';
import { foto as inteira } from './foto';

// Temporário: fotos do pacote dos ajustes da devolução e da lista, com dados fictícios (PreviaVendaSeeder). Não vai ao main.
const PASTA = 'test-results/centavos';
const DONA = 98;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[1366, 768], [390, 844]] as const) {
  test(`centavos em ${larg}`, async ({ page }) => {
    const grande = larg === 1366;
    page.setDefaultTimeout(12_000); page.setDefaultNavigationTimeout(60_000);
    await page.setViewportSize({ width: larg, height: alt });
    const semCookies = async () => { const c = page.getByRole('button', { name: 'Só essenciais' }); if (await c.isVisible().catch(() => false)) { await c.click(); await c.waitFor({ state: 'hidden' }).catch(() => undefined); } };
    const vai = async (url: string) => { const r = await page.goto(url); await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => undefined); await semCookies(); diz(`TELA ${larg} ${new URL(page.url()).pathname}${new URL(page.url()).search} ${r?.status()}`); };
    const abrir = (quem: number, rota: string) => vai(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
    const tira = async (nome: string) => { await page.waitForTimeout(600); await page.screenshot({ path: `${PASTA}/${larg}-${nome}.png` }); const s = await page.evaluate(() => { const m = document.querySelector('.main-body'); return [document.documentElement.scrollWidth - window.innerWidth, m ? m.scrollWidth - m.clientWidth : 0]; }); diz(`SOBRA ${larg} ${nome}: página ${s[0]}, corpo ${s[1]}`); };
    const tenta = async (nome: string, f: () => Promise<unknown>) => { await f().catch(async (e: Error) => { if (page.isClosed()) throw e; diz(`FALHOU ${larg} ${nome}: ${e.message.split('\n').slice(0, 3).join(' | ').slice(0, 400)}`); await tira(`falhou-${nome}`); }); };
    const janela = () => page.getByRole('dialog');
    const lancar = async (sku: string, nome: RegExp, [p, a, l]: string[], desconto?: string) => {
      await page.getByLabel('Buscar produto').fill(sku);
      await page.getByRole('listbox', { name: 'Produtos encontrados' }).getByText(nome).first().click({ timeout: 15_000 });
      await janela().getByLabel('Peças').fill(p!); await janela().getByLabel('Altura').fill(a!); await janela().getByLabel('Largura').fill(l!);
      if (desconto) { await janela().getByLabel('Desconto', { exact: true }).fill(desconto); await page.keyboard.press('Tab'); }
      await page.waitForTimeout(700);
      await janela().getByRole('button', { name: 'Adicionar à venda' }).click(); await expect(janela()).toBeHidden({ timeout: 15_000 });
    };
    const cliente = async (comFoto = false) => {
      if (grande) await page.keyboard.press('F2'); else await page.getByRole('button', { name: /Consultar cadastro/ }).click();
      await page.getByPlaceholder(/Buscar por nome, CNPJ/).fill('111.444');
      const escolher = page.getByRole('button', { name: /Escolher Padaria Fictícia/ }); await escolher.waitFor({ timeout: 15_000 });
      if (comFoto) await tira('02-consulta-de-clientes');
      await escolher.click();
    };
    const finalizar = async () => { await page.getByRole('button', { name: 'Finalizar venda' }).click(); await expect(page.getByRole('link', { name: 'Abrir a venda' })).toBeVisible({ timeout: 30_000 }); return ((await page.getByRole('link', { name: 'Abrir a venda' }).getAttribute('href')) ?? '').split('/').pop() ?? ''; };
    const LONA = ['3', '0,73', '2,37'];
    const campo = async (nome: RegExp, opcao: string | RegExp) => { await page.getByLabel(nome).first().click(); await page.getByRole('option', { name: opcao }).first().click(); };
    const tabela = async (nome: string) => { const m = await page.evaluate(() => { const t = document.querySelector('[data-contract="itens"] table')!; const w = t.parentElement!; return `sobra ${w.scrollWidth - w.clientWidth} em ${w.clientWidth}; colunas ${[...t.querySelectorAll('thead th')].map((e) => Math.round(e.getBoundingClientRect().width))}`; }); diz(`ITENS ${page.viewportSize()!.width} ${nome}: ${m}`); };
    const parcelar = async () => { await page.getByRole('button', { name: 'Parcelar…' }).click(); await page.getByRole('button', { name: 'Gerar parcelas' }).click(); await page.getByRole('button', { name: 'Confirmar parcelas' }).click(); await page.waitForTimeout(400); };
    const devolver = async (nome: string, qtd: string) => { await campo(new RegExp(`^Resolução de ${nome}`), /^Devolver/); await page.getByLabel(new RegExp(`^Quantidade de ${nome} .* que volta agora`)).fill(qtd); await campo(new RegExp(`^Motivo de ${nome}`), /Desist/); await page.waitForTimeout(900); };
    const concluir = async () => { const aqui = page.getByLabel('A mercadoria já está aqui'); if (await aqui.isVisible().catch(() => false) && !(await aqui.isChecked().catch(() => true))) await aqui.click(); await page.locator('[data-contract="concluir"]').click(); await page.waitForTimeout(3000); };
    const ate = (c: string) => page.locator(`[data-contract="${c}"]`).evaluate((e) => e.scrollIntoView({ block: 'start' }));
    let duas = '';

    await tenta('segunda', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('LONA-440', /Lona 440 g/, ['60', '2,37', '2,00']); await parcelar(); duas = await finalizar();
      await abrir(DONA, `/vendas/devolucoes/venda/${duas}`); await devolver('Lona', '100');
      for (const l of grande ? [1280, 1440, 1600, 1366] : [360, 390]) { await page.setViewportSize({ width: l, height: alt }); await page.waitForTimeout(400); await tabela('valor alto'); }
      await ate('itens'); await tira('01-devolucao-itens-valor-alto'); await inteira(page, `${PASTA}/${larg}-01-inteira.png`);
      await page.locator('#fin-abater').click(); await concluir(); await tira('01b-primeira-devolvida');
      await abrir(DONA, `/vendas/devolucoes/venda/${duas}`); await devolver('Lona', '20'); await ate('previa-financeira'); await tira('02-segunda-devolucao-financeiro'); await inteira(page, `${PASTA}/${larg}-02-inteira.png`);
      await page.locator('#fin-abater').click(); await concluir(); await tira('02b-segunda-devolvida');
    });
    await tenta('centavo', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('ADES-01', /Adesivo vinil/, ['1', '0,45', '1,00'], '10,00'); await tira('03-venda-de-045'); await parcelar(); const id = await finalizar();
      await abrir(DONA, `/vendas/devolucoes/venda/${id}`); await devolver('Adesivo', '0,45'); await tabela('0,45'); await ate('painel'); await tira('03b-devolucao-de-045'); await inteira(page, `${PASTA}/${larg}-03-inteira.png`);
      diz(`CENTAVO ${larg}: ${(await page.locator('[data-contract="valor-que-sai"]').textContent()) ?? ''}`);
    });
    await tenta('limite', async () => {
      await abrir(DONA, '/sells/create-v3'); await lancar('LONA-440', /Lona 440 g/, LONA); await parcelar(); await page.getByRole('button', { name: 'Finalizar venda' }).click(); await page.waitForTimeout(2500); await tira('05-aviso-do-limite');
      diz(`LIMITE ${larg}: ${((await page.getByText(/imite de crédito/).first().textContent().catch(() => '')) ?? '').slice(0, 200)}`);
    });
    await tenta('lista', async () => {
      await abrir(DONA, '/sells'); await page.getByText('OS-2027/0012').first().waitFor({ state: 'attached' });
      const mede = async (l: number) => { await page.setViewportSize({ width: l, height: alt }); await page.waitForTimeout(500); const m = await page.evaluate(() => { const w = document.querySelector('.os-table-wrap')!; const c = [...document.querySelectorAll('.vd-aplus-table thead th')].map((e) => Math.round(e.getBoundingClientRect().width)); const b = document.querySelector('[aria-label="Ações da venda"]')!.getBoundingClientRect(); return `sobra ${w.scrollWidth - w.clientWidth} em ${w.clientWidth}; menu até ${Math.round(b.right)} de ${window.innerWidth}; colunas ${c}`; }); diz(`LISTA ${l}: ${m}`); };
      for (const l of grande ? [1281, 1340, 1351, 1440, 1536, 1920, 1366] : [360, 390]) await mede(l);
      await page.getByText('OS-2027/0012').first().evaluate((e) => e.closest('tr')!.scrollIntoView({ block: 'center' })); await tira('04-lista-com-a-oficina');
      await page.evaluate(() => document.querySelector('.main-body')?.scrollTo(0, 0)); await inteira(page, `${PASTA}/${larg}-04-inteira.png`);
      const linha = page.locator('.vd-aplus-table tbody tr', { hasText: 'Padaria Fictícia' }).first(); await linha.getByRole('button', { name: 'Ações da venda' }).click(); await tira('06-menu-da-linha');
      await page.getByRole('menuitem', { name: 'Adicionar pagamento' }).click(); await janela().getByText('Saldo').first().waitFor(); await tira('06b-abre-em-pagamento');
    });
  });
}
