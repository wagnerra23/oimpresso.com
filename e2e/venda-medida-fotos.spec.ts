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

for (const [larg, alt] of [[1280, 720], [1440, 900], [390, 844]] as const) {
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
    await tenta('acrescimo', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await doisItens();
      await page.getByRole('button', { name: '+ Acréscimo' }).click(); await page.waitForTimeout(300);
      await page.getByRole('textbox', { name: /cr.scimo/ }).first().fill('20,00'); await page.getByLabel('O que é o acréscimo').fill('Urgência'); await page.keyboard.press('Tab'); await page.waitForTimeout(300);
      await tira('acrescimo');
    });
    await tenta('item-por-dentro', async () => {
      await page.getByRole('button', { name: /^Detalhes do item/ }).first().click(); await page.waitForTimeout(700); await tira('item-por-dentro'); await page.keyboard.press('Escape');
    });
    await tenta('parcelada', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await doisItens();
      await page.getByRole('button', { name: 'Parcelar…' }).click(); await page.getByRole('button', { name: 'Gerar parcelas' }).click(); await page.waitForTimeout(400); await tira('parcelas');
      await page.getByRole('button', { name: 'Confirmar parcelas' }).click(); await page.waitForTimeout(400); await tira('a-prazo-em-parcelas');
      await finalizar(); vendaPrazo = await idDaGravada();
    });
    await tenta('editar-fechada', async () => {
      await abrir(DONA, `/sells/${vendaPrazo}/edit-v3`); await tira('editar-venda-fechada');
    });
    await tenta('bonificacao', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('ADES-01', /Adesivo vinil/, '1', '1,00', '1,00');
      await page.getByRole('checkbox', { name: 'Bonificação' }).click(); await tira('bonificacao');
    });
    await tenta('loja', async () => {
      await page.getByRole('combobox', { name: 'Loja' }).click(); await tira('escolher-a-loja');
      await page.getByRole('option', { name: 'Loja Norte' }).click(); await page.waitForTimeout(1500); await tira('loja-norte-itens-ficam');
    });
    await tenta('bonificacao-gravada', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('ADES-01', /Adesivo vinil/, '1', '1,00', '1,00');
      await page.getByRole('checkbox', { name: 'Bonificação' }).click(); await finalizar(); const id = await idDaGravada();
      const r = await page.request.get(`/sells/${id}/ordem-de-entrega.pdf`); if (larg === 1280 && r.ok()) writeFileSync(`${PASTA}/ordem-bonificacao.pdf`, await r.body());
      await abrir(DONA, `/sells?open=${id}`); await page.waitForTimeout(1500); await tira('gaveta-bonificacao');
    });
    await tenta('vendedora', async () => { await abrir(VENDEDORA, '/sells/create-v3'); await doisItens(); await tira('vendedora-sem-preco-nem-desconto'); });
    await tenta('lista', async () => {
      await abrir(DONA, '/sells'); await tira('lista');
      const acoes = page.getByRole('button', { name: 'Ações da venda' }).first(); await acoes.scrollIntoViewIfNeeded(); await acoes.click(); await tira('lista-menu');
      await page.getByRole('menuitem', { name: 'Cancelar venda…' }).click(); await page.waitForTimeout(700); await tira('cancelar-confirma');
      await page.keyboard.press('Escape');
    });
    await tenta('gaveta', async () => { await abrir(DONA, `/sells?open=${vendaPaga}`); await page.waitForTimeout(1500); if (await janela().count() === 0) { await page.locator('table tbody tr').first().click(); await page.waitForTimeout(1500); } await tira('gaveta');
      await cabe('gaveta', [['abas', janela().getByRole('tab', { name: /Itens/ })], ['primeiro item', janela().getByText('Lona 440 g impressa')], ['rodapé', janela().getByRole('button', { name: 'Mais ações da venda' })]]);
      const p = janela().getByRole('button', { name: /^Produção/ }); await p.click(); await page.waitForTimeout(400); await tira('gaveta-producao-aberta'); await p.click();
      await janela().getByRole('button', { name: 'Mais ações da venda' }).click(); await page.waitForTimeout(300); await tira('gaveta-mais'); await page.keyboard.press('Escape');
      await janela().getByRole('tab', { name: /Pagamento/ }).click(); await page.waitForTimeout(500); await tira('gaveta-pagamento'); });
    await tenta('ver', async () => { await abrir(DONA, `/sells/${vendaPaga}`); await page.waitForTimeout(800); await tira('ver-a-venda'); await abrir(DONA, `/sells/${vendaPrazo}`); await page.waitForTimeout(800); await tira('ver-a-prazo'); await inteira(page, `${PASTA}/${larg}-inteira-ver.png`); });
    await tenta('duplicar', async () => {
      await abrir(DONA, `/sells/duplicate/${vendaPaga}`); await page.waitForTimeout(800); await tira('duplicada');
    });
    await tenta('papel', async () => {
      const r = await page.request.get(`/sells/${vendaPaga}/ordem-de-entrega.pdf`); diz(`PAPEL ${r.status()} ${r.headers()['content-type']}`);
      if (larg === 1280 && r.ok()) writeFileSync(`${PASTA}/ordem-de-entrega.pdf`, await r.body());
    });
    await tenta('papel-parcelado', async () => {
      const r = await page.request.get(`/sells/${vendaPrazo}/ordem-de-entrega.pdf`); if (larg === 1280 && r.ok()) writeFileSync(`${PASTA}/ordem-parcelada.pdf`, await r.body());
      await abrir(DONA, `/sells/${vendaPrazo}`); await page.getByRole('button', { name: /^Imprimir/ }).first().click(); await page.getByRole('menuitem', { name: 'Recibo térmico (80mm)' }).click(); await page.waitForTimeout(700); await tira('recibo-80');
    });
    await tenta('caixa', async () => { await abrir(DONA, '/vendas/caixa'); await page.waitForTimeout(800); await tira('caixa-com-o-sinal'); await inteira(page, `${PASTA}/${larg}-inteira-caixa.png`); });
    await tenta('escuro', async () => {
      await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark')); await abrir(DONA, '/sells/create-v3'); await cliente(); await doisItens(); await tira('escuro');
      await abrir(DONA, `/sells?open=${vendaPaga}`); await page.waitForTimeout(1500); await tira('escuro-gaveta');
    });
  });
}
