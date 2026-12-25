import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// @covers-us US-RB-072
// As telas dos contratos da mensalidade no celular e no computador, com a grade de fotos para conferir
// (test-results/mensalidade-grade). Contratos: resources/js/Pages/RecurringBilling/**/*.casos.md.
// Empresa fictícia 91 (VisregMensalidadeSeeder): a sessão deste arquivo é a da dona dela.

const PASTA = 'test-results/mensalidade-grade';
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];
const CONTRATO = 91101;
const TELAS = [
  { nome: 'assinaturas', rota: '/recurring-billing', dado: 'Gráfica Exemplo' },
  { nome: 'contratos-agenda', rota: '/recurring-billing/contratos', dado: 'Oficina Amostra' },
  { nome: 'contratos-atrasados', rota: '/recurring-billing/contratos?aba=atrasados', dado: 'Loja Modelo' },
  { nome: 'contratos-numeros', rota: '/recurring-billing/contratos?aba=numeros', dado: 'Contratos' },
  { nome: 'contratos-conferencia', rota: '/recurring-billing/contratos?aba=conferencia', dado: 'Contratos' },
  { nome: 'contratos-funcoes', rota: '/recurring-billing/contratos?aba=funcoes', dado: 'Cupom de desconto com prazo e limite de uso.' },
  { nome: 'faturas', rota: '/recurring-billing/faturas', dado: 'Loja Modelo' },
  { nome: 'planos', rota: '/recurring-billing/planos', dado: 'Completo anual' },
];

test.use({ storageState: { cookies: [], origins: [] } });

const entrar = (page: Page, rota: string) => page.goto(`/_visreg-login/91001?to=${encodeURIComponent(rota)}`);

async function confere(page: Page, nome: string, tamanho: string, dado: string) {
  mkdirSync(PASTA, { recursive: true });
  await expect(page.getByText(dado).first()).toBeVisible();
  await page.waitForLoadState('networkidle');
  await page.screenshot({ path: `${PASTA}/${nome}-${tamanho}.png`, fullPage: true });
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);
}

for (const t of TAMANHOS) {
  for (const tela of TELAS) {
    test(`UC-RBCTR-31 · ${tela.nome} abre e cabe no ${t.nome}`, async ({ page }) => {
      const erros: string[] = [];
      page.on('pageerror', (e) => erros.push(e.message));
      await page.setViewportSize({ width: t.width, height: t.height });
      await entrar(page, tela.rota);
      await confere(page, tela.nome, t.nome, tela.dado);
      expect(erros, 'erro de JavaScript na tela').toEqual([]);
    });
  }

  test(`UC-RBPOR-01 · a página do cliente abre pelo link e cabe no ${t.nome}`, async ({ page }) => {
    await page.setViewportSize({ width: t.width, height: t.height });
    await entrar(page, '/recurring-billing');
    const contrato = await (await page.request.get(`/recurring-billing/${CONTRATO}/contrato`, { headers: { Accept: 'application/json' } })).json();
    const link = new URL(contrato.link_do_cliente as string);
    await page.context().clearCookies();
    await page.goto(link.pathname + link.search);
    await confere(page, 'pagina-do-cliente', t.nome, 'Gráfica Exemplo');
  });
}
