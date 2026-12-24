import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// @covers-us US-CRM-099
// As telas de venda e implantação no celular e no computador, com a grade de fotos para conferir
// (test-results/vendas-grade). Contratos: Modules/Crm/Resources/js/Pages/Crm/**/*.casos.md.
// Empresa fictícia 93 (VisregVendasSeeder): a sessão deste arquivo é a do dono dela.

const PASTA = 'test-results/vendas-grade';
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];
const ABERTO = 93103;
const GANHO = 93105;
const TELAS = [
  { nome: 'funil', rota: '/crm/funil', dado: 'Sistema para Loja Exemplo' },
  { nome: 'meu-dia', rota: '/crm/vendas', dado: 'Confirmar quem assina' },
  { nome: 'negocio-aberto', rota: `/crm/negocios/${ABERTO}`, dado: 'Roteiro da demonstração' },
  { nome: 'negocio-ganho', rota: `/crm/negocios/${GANHO}`, dado: 'Ainda sem assinatura digital.' },
  { nome: 'proposta', rota: `/crm/negocios/${ABERTO}/proposta`, dado: 'Salvar proposta' },
  { nome: 'ajustes', rota: '/crm/vendas/ajustes', dado: 'Funções' },
  { nome: 'implantacoes', rota: '/crm/implantacoes', dado: 'Oficina Amostra' },
];
const PUBLICAS = [
  { nome: 'proposta-do-cliente', rota: '/proposta/visregpropostavisregpropostavisregpropostavisreg', dado: 'Duas lojas' },
  { nome: 'implantacao-do-cliente', rota: '/implantacao/visregimplantavisregimplantavisregimplantavisreg', dado: 'Aulas e perguntas comuns' },
];

test.use({ storageState: { cookies: [], origins: [] } });

async function confere(page: Page, nome: string, tamanho: string, dado: string) {
  mkdirSync(PASTA, { recursive: true });
  await expect(page.getByText(dado).first()).toBeVisible();
  await page.screenshot({ path: `${PASTA}/${nome}-${tamanho}.png`, fullPage: true });
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);
}

for (const t of TAMANHOS) {
  for (const tela of [...TELAS.map((x) => ({ ...x, rota: `/_visreg-login/93001?to=${encodeURIComponent(x.rota)}` })), ...PUBLICAS]) {
    test(`UC-VDAJU-05 · ${tela.nome} abre e cabe no ${t.nome}`, async ({ page }) => {
      const erros: string[] = [];
      page.on('pageerror', (e) => erros.push(e.message));
      await page.setViewportSize({ width: t.width, height: t.height });
      await page.goto(tela.rota);
      await confere(page, tela.nome, t.nome, tela.dado);
      expect(erros, 'erro de JavaScript na tela').toEqual([]);
    });
  }

  test(`UC-VDAJU-05 · ficha da implantação abre e cabe no ${t.nome}`, async ({ page }) => {
    await page.setViewportSize({ width: t.width, height: t.height });
    await page.goto(`/_visreg-login/93001?to=${encodeURIComponent('/crm/implantacoes')}`);
    await page.getByRole('link', { name: /Sistema para Clínica Fictícia/ }).first().click();
    await confere(page, 'implantacao', t.nome, 'Aulas e perguntas comuns');
  });
}
