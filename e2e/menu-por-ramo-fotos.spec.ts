import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos do menu novo como padrão, com dados fictícios (PreviaMenuSeeder). Não vai ao main.
const PASTA = 'test-results/menu';
const PLATAFORMA = Number(process.env.PREVIA_PLATAFORMA ?? 0);
const GERENTE = 3031; const VENDAS = 3032; const ESTOQUE = 3033;

test.use({ storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const PC = { width: 1440, height: 900 }; const CEL = { width: 390, height: 844 };
async function abrir(page: Page, quem: number, rota: string) {
  const r = await page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`).catch((e: Error) => { console.log(`FALHOU ${quem} ${rota} ${e.message.slice(0, 120)}`); return null; });
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.waitFor({ timeout: 1200 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
  await page.getByText('Não mostrar mais').click({ timeout: 300 }).catch(() => undefined);
  await page.waitForTimeout(900);
  const m = await page.evaluate(() => {
    const raiz = document.getElementById('menu-por-ramo')?.shadowRoot ?? document;
    const lado = raiz.querySelector('aside.sb'); const atual = raiz.querySelector('aside.sb [aria-current="page"], aside.sb .active');
    return { sobra: document.documentElement.scrollWidth - window.innerWidth, menu: !!lado, atual: atual?.textContent?.trim().slice(0, 30) ?? '', oferece: /usar o menu (anterior|novo)/i.test((lado?.textContent ?? '') + document.body.innerText), antiga: !!document.getElementById('menu-por-ramo') };
  }).catch(() => null);
  console.log(`TELA ${quem} ${rota} -> ${new URL(page.url()).pathname}${new URL(page.url()).search} ${r?.status() ?? '?'} ${JSON.stringify(m)}`);
}
const foto = (page: Page, nome: string) => page.screenshot({ path: `${PASTA}/${nome}.png` }).catch(() => undefined);
const tentar = async (nome: string, f: () => Promise<unknown>) => { await f().catch((e: Error) => console.log(`PASSO FALHOU ${nome} ${e.message.split('\n')[0].slice(0, 200)}`)); };

const LOJA: Array<[string, string]> = [
  ['01-inicio', '/home'], ['02-vendas', '/sells'], ['03-nova-venda', '/sells/create'], ['04-caixa-do-dia', '/vendas/caixa'], ['05-devolucoes', '/vendas/devolucoes'], ['06-produtos', '/products'],
  ['07-variacoes', '/units?aba=variacoes'], ['08-etiquetas-de-roupa', '/vestuario/etiquetas'], ['09-etiquetas', '/labels/show'], ['10-transferencias', '/stock-transfers'], ['11-ajustes', '/stock-adjustments'],
  ['12-compras', '/compras'], ['13-fornecedores', '/cliente?type=supplier'], ['14-clientes', '/cliente'], ['15-financeiro', '/financeiro/unificado'], ['16-banco', '/financeiro/contas-bancarias'],
  ['17-relatorio-estoque', '/reports/stock-report'], ['21-descontos-antiga', '/discount'], ['22-devolucao-de-compra-antiga', '/purchase-return'], ['23-numeracao-antiga', '/invoice-schemes'], ['24-lotes-antiga', '/reports/lot-report'], ['25-pdv-antiga', '/pos'], ['18-relatorio-lucro', '/reports/profit-loss'], ['19-relatorio-vendas', '/reports/product-sell-report'], ['20-notas', '/fiscal/nfe'],
];
test('loja · gerente no computador e no celular', async ({ page }) => {
  await page.setViewportSize(PC);
  for (const [n, r] of LOJA) { await abrir(page, GERENTE, r); await foto(page, `loja-pc-${n}`); }
  await page.setViewportSize(CEL);
  for (const [n, r] of LOJA) { await abrir(page, GERENTE, r); await foto(page, `loja-cel-${n}`); }
});
test('loja · vendas e estoque', async ({ page }) => {
  for (const [v, tam] of [['pc', PC], ['cel', CEL]] as const) {
    await page.setViewportSize(tam);
    for (const [n, r] of [['inicio', '/home'], ['vendas', '/sells'], ['caixa', '/vendas/caixa'], ['clientes', '/cliente'], ['produtos', '/products']]) { await abrir(page, VENDAS, r); await foto(page, `vendas-${v}-${n}`); }
    for (const [n, r] of [['inicio', '/home'], ['compras', '/purchases'], ['produtos', '/products'], ['ajustes', '/stock-adjustments'], ['devolucoes-antiga', '/purchase-return']]) { await abrir(page, ESTOQUE, r); await foto(page, `estoque-${v}-${n}`); }
  }
  await abrir(page, VENDAS, '/sells');
  await tentar('gaveta', async () => { await page.getByRole('button', { name: 'Abrir menu' }).click(); await page.waitForTimeout(500); await foto(page, 'vendas-cel-gaveta'); await page.keyboard.press('Escape'); await page.waitForTimeout(400); await expect(page.locator('.cockpit')).toHaveAttribute('data-mobile-menu', 'closed'); await foto(page, 'vendas-cel-gaveta-esc'); });
  await abrir(page, ESTOQUE, '/purchase-return');
  await tentar('gaveta antiga', async () => { await page.getByRole('button', { name: 'Abrir menu' }).click(); await page.waitForTimeout(500); await foto(page, 'estoque-cel-gaveta-antiga'); });
});
test('consertos', async ({ page }) => {
  await page.setViewportSize(PC);
  await abrir(page, GERENTE, '/purchase-order?legacy=1'); await foto(page, 'conserto-adicionar');
  await abrir(page, GERENTE, '/crm/funil'); await foto(page, 'conserto-funil');
  await abrir(page, GERENTE, '/crm/negocios/3001'); await foto(page, 'conserto-negocio');
  await abrir(page, GERENTE, '/meus-direitos/guia'); await foto(page, 'conserto-direitos-loja');
  await abrir(page, 306, '/home'); await tentar('saude', async () => { await page.locator('aside.sb').getByRole('button', { name: /Saúde/ }).click({ timeout: 3000 }); }); await foto(page, 'conserto-saude-ordem');
  await abrir(page, 306, '/meus-direitos/guia'); await foto(page, 'conserto-direitos');
  await abrir(page, 305, '/juridico/escritorio'); await foto(page, 'conserto-advogado');
  await tentar('busca processo', async () => { await page.locator('aside.sb').getByRole('button', { name: 'Buscar tela ou ação' }).click(); await page.getByPlaceholder('Buscar tela ou ação').fill('novo processo'); await page.waitForTimeout(400); await foto(page, 'conserto-busca-novo-caso'); await page.keyboard.press('Enter'); await page.waitForTimeout(1500); await foto(page, 'conserto-novo-caso'); });
  await tentar('item embaixo', async () => { await page.setViewportSize({ width: 1440, height: 620 }); await abrir(page, GERENTE, '/loja/regras'); await foto(page, 'conserto-item-a-vista'); });
  await page.setViewportSize(PC);
  await tentar('suporte', async () => {
    await abrir(page, PLATAFORMA, '/home'); await page.goto(`/sign-in-as-user/${GERENTE}`); await page.goto('/sells'); await page.waitForTimeout(1200); await foto(page, 'suporte-pc');
    await page.locator('.sb-user-btn').click(); await page.waitForTimeout(400); await foto(page, 'suporte-conta');
    await page.setViewportSize(CEL); await page.goto('/sells'); await page.waitForTimeout(1200); await foto(page, 'suporte-cel');
    await page.getByRole('button', { name: 'Abrir menu' }).click(); await page.waitForTimeout(500); await foto(page, 'suporte-cel-gaveta');
    await page.setViewportSize(PC); await page.goto('/sells'); await page.waitForTimeout(900);
    await page.locator('.sb-user-btn').click(); await page.getByRole('button', { name: 'Voltar a empresa ao menu anterior' }).click(); await page.waitForTimeout(2500); await foto(page, 'volta-da-equipe');
    await page.locator('.sb-user-btn').click(); await page.getByRole('button', { name: 'Voltar a empresa ao menu novo' }).click(); await page.waitForTimeout(2500); await foto(page, 'volta-desfeita');
  });
});
test('alinhamento e outros ramos', async ({ page }) => {
  await page.setViewportSize(PC);
  for (const [n, r] of [['compras', '/compras'], ['financeiro', '/financeiro/unificado'], ['fiscal', '/fiscal'], ['manifestacao', '/fiscal/dfe'], ['apoio', '/units'], ['conector', '/connector/client'], ['regras-de-compra', '/suprimentos/regras']]) { await abrir(page, PLATAFORMA, r); await foto(page, `alinha-${n}`); }
  for (const [n, quem, r] of [['grafica', 301, '/comunicacao-visual'], ['oficina', 302, '/oficina-auto/ordens-servico/board'], ['clinica', 304, '/clinica'], ['associacao', 97, '/associacoes/inicio']] as Array<[string, number, string]>) {
    await page.setViewportSize(PC); await abrir(page, quem, r); await foto(page, `ramo-${n}`);
    await page.setViewportSize(CEL); await abrir(page, quem, r); await foto(page, `ramo-${n}-cel`);
  }
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize(PC); await abrir(page, GERENTE, '/sells'); await foto(page, 'escuro-pc');
  await page.setViewportSize(CEL); await abrir(page, GERENTE, '/sells'); await foto(page, 'escuro-cel');
});
