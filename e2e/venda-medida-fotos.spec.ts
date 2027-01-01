import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';
import { foto as inteira } from './foto';

// Temporário: fotos da venda por medida, com dados fictícios (PreviaVendaSeeder). Não vai ao main.
const PASTA = 'test-results/venda';
const DONA = 98; const VENDEDORA = 98051;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[1280, 720], [390, 844], [360, 740]] as const) {
  test(`venda por medida em ${larg}`, async ({ page }) => {
    let passo = 0;
    page.setDefaultTimeout(12_000); page.setDefaultNavigationTimeout(60_000);
    await page.setViewportSize({ width: larg, height: alt });
    const abrir = async (quem: number, rota: string) => {
      const r = await page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
      await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => undefined);
      const c = page.getByRole('button', { name: 'Só essenciais' });
      if (await c.isVisible().catch(() => false)) { await c.click(); await c.waitFor({ state: 'hidden' }).catch(() => undefined); }
      diz(`TELA ${larg} ${quem} ${rota} -> ${new URL(page.url()).pathname}${new URL(page.url()).search} ${r?.status()}`);
    };
    const tira = async (nome: string) => { passo += 1; await page.waitForTimeout(500); await page.screenshot({ path: `${PASTA}/${larg}-${String(passo).padStart(2, '0')}-${nome}.png` }); };
    const tenta = async (nome: string, f: () => Promise<unknown>) => { await f().catch(async (e: Error) => { if (page.isClosed()) throw e; diz(`FALHOU ${larg} ${nome}: ${e.message.split('\n').slice(0, 3).join(' | ').slice(0, 400)}`); await tira(`falhou-${nome}`); }); };
    const janela = () => page.getByRole('dialog');
    const lancar = async (sku: string, nome: RegExp, pecas: string, altura: string, largura: string, fotoDe?: string) => {
      await page.getByLabel('Buscar produto').fill(sku);
      await page.getByRole('listbox', { name: 'Produtos encontrados' }).getByText(nome).first().click({ timeout: 15_000 });
      await janela().getByLabel('Peças').fill(pecas); await janela().getByLabel('Altura').fill(altura); await janela().getByLabel('Largura').fill(largura);
      await page.waitForTimeout(700);
      if (fotoDe) await tira(fotoDe);
      await janela().getByRole('button', { name: 'Adicionar à venda' }).click();
      await expect(janela()).toBeHidden({ timeout: 15_000 });
    };
    const doisItens = async (com = false) => { await lancar('LONA-440', /Lona 440 g/, '3', '0,73', '2,37', com ? 'lancar-a-medida' : undefined); await lancar('ADES-01', /Adesivo vinil/, '2', '0,50', '1,00'); };
    const cliente = async () => {
      await page.getByRole('button', { name: /Consultar cadastro/ }).click();
      await page.getByPlaceholder(/Buscar por nome, CNPJ/).fill('Padaria Fict');
      await page.getByRole('button', { name: /Escolher Padaria Fictícia/ }).click({ timeout: 15_000 });
    };
    /** Cabe na janela sem rolar? Diz o topo e a base de cada peça. */
    const cabe = async (nome: string, alvos: Array<[string, ReturnType<Page['locator']>]>) => {
      for (const [n, l] of alvos) { const b = await l.first().boundingBox().catch(() => null); diz(`CABE ${larg}x${alt} ${nome} · ${n}: ${b ? `${Math.round(b.y)} a ${Math.round(b.y + b.height)} ${b.y >= 0 && b.y + b.height <= alt ? 'sim' : 'NÃO'}` : 'sem caixa'}`); }
      const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth); diz(`SOBRA ${larg} ${nome}: ${sobra}`);
    };
    const finalizar = async () => { await page.getByRole('button', { name: 'Finalizar venda' }).click(); await expect(page.getByRole('link', { name: 'Abrir a venda' })).toBeVisible({ timeout: 30_000 }); };
    let vendaPaga = ''; let vendaPrazo = '';
    const idDaGravada = async () => ((await page.getByRole('link', { name: 'Abrir a venda' }).getAttribute('href')) ?? '').split('/').pop() ?? '';

    await tenta('paga', async () => {
      await abrir(DONA, '/sells/create-v3'); await tira('venda-vazia');
      await cliente(); await doisItens(true);
      await page.getByLabel('Desconto do pedido em percentual').or(page.getByLabel('Desconto do pedido em reais')).first().waitFor();
      const troca = page.getByRole('button', { name: /Desconto do pedido em percentual/ }); if (await troca.isVisible().catch(() => false)) await troca.click();
      await page.getByRole('textbox', { name: 'Desconto do pedido em reais' }).fill('19,50'); await page.keyboard.press('Tab');
      await page.getByRole('button', { name: '+ Dinheiro' }).click(); await page.waitForTimeout(400);
      await tira('dois-itens-desconto-e-pago');
      await cabe('com 2 itens', [['desconto', page.getByRole('textbox', { name: 'Desconto do pedido em reais' })], ['dinheiro', page.getByLabel('Valor recebido em Dinheiro')], ['parcelar', page.getByRole('button', { name: /^Parcela/ })], ['total', page.getByText('Total da venda')], ['finalizar', page.getByRole('button', { name: 'Finalizar venda' })]]);
      await inteira(page, `${PASTA}/${larg}-inteira-venda.png`);
      await page.getByRole('button', { name: 'Impostos' }).first().click(); await page.waitForTimeout(900); await tira('item-de-servico'); await page.keyboard.press('Escape'); await page.waitForTimeout(400);
      await finalizar(); vendaPaga = await idDaGravada(); await tira('gravada-e-na-producao');
    });
    /** Espaço entre o painel da etapa e "Todas as transições". */
    const ver = async (nome: string, id: string) => {
      await abrir(DONA, `/sells/${id}`); await page.getByRole('heading', { name: 'Todas as transições' }).waitFor(); await page.locator('.vd-next').first().waitFor(); await page.waitForTimeout(800);
      const em = async (onde: string) => { const a = await page.locator('.vd-next').first().boundingBox(); const b = await page.getByRole('heading', { name: 'Todas as transições' }).locator('..').boundingBox(); diz(`VAO ${larg} ${nome} ${onde}: ${a && b ? Math.round(b.y - a.y - a.height) : 'sem caixa'}`); };
      /** O subtotal de cada linha inteiro dentro do cartão dos itens. */
      const itens = async (onde: string) => { const d = await page.evaluate(() => { const s = [...document.querySelectorAll('section')].find((x) => x.querySelector('h2')?.textContent === 'Itens da venda') as HTMLElement; const c = s.getBoundingClientRect(); return [...s.querySelectorAll('tbody tr')].map((tr) => { const u = tr.lastElementChild as HTMLElement; const r = u.getBoundingClientRect(); return `${u.textContent} ${Math.round(r.left - c.left)} a ${Math.round(r.right - c.left)} de ${Math.round(c.width)} ${r.right <= c.right ? 'sim' : 'NÃO'}`; }); }); d.forEach((l) => diz(`ITEM ${larg} ${onde}: ${l}`)); };
      await itens(nome); await page.getByRole('heading', { name: 'Itens da venda' }).evaluate((e) => e.scrollIntoView({ block: 'start' })); await page.evaluate(() => document.querySelector('.main-body')?.scrollBy(0, -80)); await tira(`${nome}-itens`);
      await em('na janela'); await tira(nome);
      await page.getByRole('heading', { name: 'Todas as transições' }).scrollIntoViewIfNeeded(); await tira(`${nome}-etapas`);
      const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth); diz(`SOBRA ${larg} ${nome}: ${sobra}`);
      await inteira(page, `${PASTA}/${larg}-inteira-${nome}.png`);
    };
    await tenta('com desconto no item', async () => {
      const comDesconto = async (sku: string, nome: RegExp, p: string, a: string, l: string, d: string) => {
        await page.getByLabel('Buscar produto').fill(sku); await page.getByRole('listbox', { name: 'Produtos encontrados' }).getByText(nome).first().click({ timeout: 15_000 });
        await janela().getByLabel('Peças').fill(p); await janela().getByLabel('Altura').fill(a); await janela().getByLabel('Largura').fill(l);
        await janela().getByLabel('Desconto', { exact: true }).fill(d); await page.keyboard.press('Tab'); await page.waitForTimeout(700); await tira('lancar-com-desconto');
        await janela().getByRole('button', { name: 'Adicionar à venda' }).click(); await expect(janela()).toBeHidden({ timeout: 15_000 });
      };
      await abrir(DONA, '/sells/create-v3'); await cliente(); await comDesconto('LONA-440', /Lona 440 g/, '3', '0,73', '2,37', '10,00'); await lancar('ADES-01', /Adesivo vinil/, '2', '0,50', '1,00');
      await page.getByRole('button', { name: '+ Dinheiro' }).click(); await page.waitForTimeout(400); await tira('venda-com-desconto-no-item'); await finalizar(); const id = await idDaGravada();
      await ver('ver-desconto', id);
      await abrir(DONA, `/sells/${id}`); await page.getByRole('button', { name: /^Imprimir/ }).first().click(); await page.getByRole('menuitem', { name: 'Recibo térmico (80mm)' }).click(); await page.waitForTimeout(700); await tira('recibo-80-desconto');
      await abrir(DONA, `/sells?open=${id}`); await page.waitForTimeout(1500); await tira('gaveta-desconto');
    });
  });
}
