import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos do menu por ramo (ADR 0511) com os dados fictícios dos seeders Visreg*. Não vai ao main.
const PASTA = 'test-results/menu';
const FIXTURE = 'storage/app/e2e/usabilidade-u2.json';
const plataforma: number = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')).plataforma.user_id : 0;

test.use({ storageState: { cookies: [], origins: [] } });
test.describe.configure({ retries: 0 });
test.setTimeout(240_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

async function abrir(page: Page, quem: number, rota: string) {
  await page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
  await page.waitForTimeout(900);
}
const foto = (page: Page, nome: string) => page.screenshot({ path: `${PASTA}/${nome}.png` });
async function medir(page: Page, nome: string) {
  const m = await page.evaluate(() => ({
    sobra: document.documentElement.scrollWidth - window.innerWidth,
    barra: document.querySelector('[data-contract="barra-do-lugar"]')?.getBoundingClientRect().height ?? 0,
    lado: document.querySelector('aside.sb')?.getBoundingClientRect().width ?? 0,
  }));
  console.log(`MEDIDA ${nome} ${JSON.stringify(m)}`);
}

test('liga pela conta do superadmin', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, plataforma, '/sells');
  await foto(page, '01-antes');
  await page.locator('.sb-user-btn').click();
  await foto(page, '02-conta-ligar');
  await page.getByRole('button', { name: 'Ligar o menu por ramo' }).click();
  await expect(page.locator('[data-contract="barra-do-lugar"]')).toBeVisible({ timeout: 20_000 });
  await page.waitForTimeout(600);
  await foto(page, '03-ligado');
});

const TELAS: Array<[string, string]> = [
  ['inicio', '/home'], ['vendas', '/sells'], ['orcamentos', '/sells/quotations'], ['produtos', '/products'], ['apoio', '/units'],
  ['clientes', '/cliente'], ['financeiro', '/financeiro/unificado'], ['banco', '/financeiro/contas-bancarias'], ['fiscal', '/fiscal'],
  ['compras', '/compras'], ['producao', '/producao/painel'], ['caixa', '/financeiro/caixa'], ['relatorios', '/reports/profit-loss'], ['devolucoes', '/vendas/devolucoes'], ['oficina', '/oficina-auto/ordens-servico'], ['impostos', '/tax-rates'], ['devolucoes-de-compra', '/purchase-return'], ['remessas', '/shipments'], ['empresa', '/business/settings'], ['chamados', '/voz-do-cliente'],
];
test('computador', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  for (const [n, r] of TELAS) { await abrir(page, plataforma, r); await foto(page, `10-${n}`); await medir(page, n); }
  await abrir(page, plataforma, '/sells');
  await page.getByRole('navigation', { name: 'Telas de Vendas' }).getByRole('button', { name: /Mais/ }).click({ timeout: 5000 }).catch(() => undefined);
  await foto(page, '11-mais-aberto');
  await page.keyboard.press('Escape');
  await page.keyboard.press('Control+k'); await page.waitForTimeout(400); await foto(page, '12-busca-da-tela-de-vendas');
  await abrir(page, plataforma, '/compras');
  await page.keyboard.press('Control+k');
  await page.getByPlaceholder('Buscar tela ou ação').fill('nfe'); await page.waitForTimeout(300); await foto(page, '12-busca');
  await page.getByPlaceholder('Buscar tela ou ação').fill('xyz'); await page.waitForTimeout(300); await foto(page, '12-busca-vazia');
});
test('estreito, recolhido e usuário comum', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await abrir(page, plataforma, '/sells'); await foto(page, '20-recolhido'); await medir(page, 'recolhido');
  await page.setViewportSize({ width: 1440, height: 900 });
  for (const [n, r] of [['vendas', '/sells'], ['produtos', '/products'], ['inicio', '/home']] as const) { await abrir(page, 1, r); await foto(page, `21-comum-${n}`); }
  const ant = page.getByRole('button', { name: 'Usar o menu anterior' });
  await ant.scrollIntoViewIfNeeded(); await foto(page, '22-pe-do-menu');
  await ant.click(); await page.waitForTimeout(500); await foto(page, '23-anterior');
});
test('celular', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const [n, r] of [['vendas', '/sells'], ['produtos', '/products'], ['financeiro', '/financeiro/unificado'], ['inicio', '/home'], ['apoio', '/units']] as const) {
    await abrir(page, plataforma, r); await foto(page, `30-${n}`); await medir(page, `celular ${n}`);
  }
  await abrir(page, plataforma, '/sells');
  await page.getByRole('button', { name: 'Abrir menu' }).click(); await page.waitForTimeout(500); await foto(page, '31-gaveta');
  await page.locator('aside.sb').getByRole('button', { name: 'Buscar tela ou ação' }).click(); await page.waitForTimeout(500);
  await page.getByPlaceholder('Buscar tela ou ação').fill('boleto'); await page.waitForTimeout(300); await foto(page, '32-busca');
});
test('escuro', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('oi.theme', 'dark'));
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, plataforma, '/vendas/devolucoes'); await foto(page, '13-escuro');
  await page.setViewportSize({ width: 390, height: 844 });
  await abrir(page, plataforma, '/sells/quotations'); await foto(page, '33-escuro');
});
// Peças do menu moram em shadow root na tela antiga; o Playwright entra nele sozinho.
test('tela antiga', async ({ page }) => {
  page.on('pageerror', (e) => console.log(`ERRO DE PÁGINA ${e.message.slice(0, 200)}`));
  await page.setViewportSize({ width: 1440, height: 900 });
  await abrir(page, plataforma, '/reports/stock-report');
  await expect(page.getByRole('tab', { name: 'Estoque' })).toBeVisible({ timeout: 15_000 });
  await foto(page, '14-antiga-relatorio');
  await page.keyboard.press('Control+k');
  await page.getByPlaceholder('Buscar tela ou ação').fill('ordem de serviço'); await page.waitForTimeout(300); await foto(page, '14-antiga-busca');
  await page.keyboard.press('ArrowDown'); await page.keyboard.press('Enter'); await page.waitForURL((u) => !u.pathname.startsWith('/reports'), { timeout: 15_000 });
  await abrir(page, plataforma, '/reports/stock-report');
  await page.getByRole('tab', { name: 'Comercial' }).click(); await page.waitForURL(/purchase-sell/, { timeout: 15_000 }); await page.waitForTimeout(2500); await foto(page, '14-antiga-outra-aba');
  await abrir(page, plataforma, '/tax-rates');
  await page.getByRole('button', { name: 'Usar o menu anterior' }).click(); await page.waitForTimeout(2500); await foto(page, '14-antiga-menu-anterior');
  await page.getByRole('button', { name: 'Usar o menu novo' }).click(); await page.waitForTimeout(2500);
  await expect(page.getByRole('tab', { name: 'Impostos' })).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  await abrir(page, plataforma, '/reports/stock-report'); await foto(page, '34-antiga-celular');
  await page.getByRole('button', { name: 'Abrir menu' }).click(); await page.waitForTimeout(500); await foto(page, '34-antiga-gaveta');
});
test('um ramo por empresa', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  for (const [n, quem, rotas] of [
    ['grafica', 301, ['/home', '/comunicacao-visual', '/producao/quadro']], ['oficina', 302, ['/home', '/oficina-auto/ordens-servico/board']],
    ['loja', 303, ['/home', '/loja/lista-da-vez']], ['clinica', 304, ['/clinica', '/clinica/gestao']], ['associacao', 97, ['/associacoes/inicio', '/associacoes/documentos']],
  ] as Array<[string, number, string[]]>) {
    for (const [i, r] of rotas.entries()) { await abrir(page, quem, r); await foto(page, `40-${n}-${i + 1}`); }
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await abrir(page, 302, '/oficina-auto/ordens-servico/board'); await foto(page, '41-oficina-celular');
  await abrir(page, 304, '/clinica'); await foto(page, '41-clinica-celular');
});
