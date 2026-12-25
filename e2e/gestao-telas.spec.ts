import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// As telas de Gestão no celular e no computador, com a grade de fotos para conferir
// (test-results/gestao-grade). Contratos: resources/js/Pages/Gestao/*.casos.md.
// Empresa fictícia 92 (VisregGestaoSeeder): a sessão deste arquivo é a do dono dela.

const PASTA = 'test-results/gestao-grade';
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];
const TELAS = [
  { uc: 'UC-COMI-01', nome: 'funcoes', rota: '/gestao/funcoes', titulo: 'Funções da gestão', dado: 'Acessos para planilha e BI' },
  { uc: 'UC-COMI-02', nome: 'comissao', rota: '/gestao/comissao', titulo: 'Comissão do mês', dado: 'Carla' },
  { uc: 'UC-META-01', nome: 'metas', rota: '/gestao/metas', titulo: 'Metas', dado: 'Vender mais no mês' },
  { uc: 'UC-PES-01', nome: 'pessoas', rota: '/gestao/pessoas', titulo: 'Pessoas', dado: 'Davi Augusto de Albuquerque' },
  { uc: 'UC-FOLC-01', nome: 'folha', rota: '/gestao/folha', titulo: 'Resumo para o contador', dado: 'Suporte e implantação' },
  { uc: 'UC-LCLI-02', nome: 'lucro-por-cliente', rota: '/gestao/lucro-por-cliente', titulo: 'Lucro por cliente', dado: 'Loja Exemplo' },
  { uc: 'UC-LCLI-12', nome: 'horas', rota: '/gestao/horas', titulo: 'Horas por cliente', dado: 'Loja Exemplo' },
  { uc: 'UC-PDON-01', nome: 'painel', rota: '/gestao/painel', titulo: 'Painel', dado: 'Vendas do mês' },
];

test.use({ storageState: { cookies: [], origins: [] } });

async function semRolarParaOLado(page: Page) {
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);
}

for (const t of TAMANHOS) {
  for (const tela of TELAS) {
    test(`${tela.uc} · ${tela.nome} abre e cabe no ${t.nome}`, async ({ page }) => {
      mkdirSync(PASTA, { recursive: true });
      const erros: string[] = [];
      page.on('pageerror', (e) => erros.push(e.message));
      await page.setViewportSize({ width: t.width, height: t.height });
      await page.goto(`/_visreg-login/92001?to=${encodeURIComponent(tela.rota)}`);

      await expect(page.getByRole('heading', { level: 1, name: tela.titulo })).toBeVisible();
      await expect(page.getByText(tela.dado).first()).toBeVisible();
      await page.screenshot({ path: `${PASTA}/${tela.nome}-${t.nome}.png`, fullPage: true });
      await semRolarParaOLado(page);
      expect(erros, 'erro de JavaScript na tela').toEqual([]);
    });
  }
}
