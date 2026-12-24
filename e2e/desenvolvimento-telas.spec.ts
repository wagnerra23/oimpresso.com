import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// @covers-us US-FORJA-030
// As telas da equipe de desenvolvimento e o que o cliente vê, no celular e no computador, com a grade de
// fotos para conferir (test-results/desenvolvimento-grade).
// Contratos: Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/Index.casos.md.
// Dados do VisregDesenvolvimentoSeeder: a dona da equipe é o usuário 94001; o cliente é o 94003.

const PASTA = 'test-results/desenvolvimento-grade';
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];
const [DONA, CLIENTE] = [94001, 94003];
const PAINEL = '/forja/desenvolvimento';
const TELAS = [
  { nome: 'lista', rota: '/forja/trabalho', dado: 'Etiqueta com o peso do rolo' },
  { nome: 'defeitos', rota: `${PAINEL}/defeitos`, dado: 'EtiquetaSemMedida' },
  { nome: 'ciclos', rota: `${PAINEL}/ciclos`, dado: 'Trocas e etiquetas' },
  { nome: 'versoes', rota: `${PAINEL}/versoes`, dado: '9.2' },
  { nome: 'novidades', rota: `${PAINEL}/novidades`, dado: 'Parada curta no domingo' },
  { nome: 'horas', rota: `${PAINEL}/horas`, dado: 'Papelaria Exemplo (fictícia)' },
  { nome: 'medidas', rota: `${PAINEL}/medidas`, dado: 'Entregas por semana' },
  { nome: 'ajustes', rota: `${PAINEL}/ajustes`, dado: 'Só você libera o que espera decisão' },
  { nome: 'entrada', rota: '/voz-do-cliente?situacao=triaged', dado: 'O estoque da caixa de papel ficou errado depois da troca.' },
];
// A janela "Reclamar ou sugerir" do cliente, por aba.
const JANELA = [
  { aba: 'meus', dado: 'O estoque da caixa de papel ficou errado depois da troca.' },
  { aba: 'novidades', dado: 'O orçamento já soma o frete da região do cliente.' },
  { aba: 'plano', dado: 'Troca acerta o estoque' },
];

test.use({ storageState: { cookies: [], origins: [] } });

const entrar = (page: Page, quem: number, rota: string) => page.goto(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);

async function confere(page: Page, nome: string, tamanho: string, dado: string) {
  mkdirSync(PASTA, { recursive: true });
  await expect(page.getByText(dado).filter({ visible: true }).first()).toBeVisible();
  await page.screenshot({ path: `${PASTA}/${nome}-${tamanho}.png`, fullPage: true });
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);
}

for (const t of TAMANHOS) {
  test.describe(t.nome, () => {
    const erros: string[] = [];
    test.beforeEach(async ({ page }) => {
      erros.length = 0;
      page.on('pageerror', (e) => erros.push(e.message));
      await page.setViewportSize({ width: t.width, height: t.height });
    });
    test.afterEach(() => { expect(erros, 'erro de JavaScript na tela').toEqual([]); });

    for (const tela of TELAS) {
      test(`UC-DEV-170 · ${tela.nome} abre e cabe no ${t.nome}`, async ({ page }) => {
        await entrar(page, DONA, tela.rota);
        await confere(page, tela.nome, t.nome, tela.dado);
      });
    }

    test(`UC-DEV-170 · a tarefa aberta cabe no ${t.nome}`, async ({ page }) => {
      await entrar(page, DONA, '/forja/trabalho');
      await page.getByText('Etiqueta com o peso do rolo').filter({ visible: true }).first().click();
      await confere(page, 'tarefa', t.nome, 'Falta conferir com a balança da loja.');
    });

    for (const j of JANELA) {
      test(`UC-DEV-170 · o cliente abre ${j.aba} no ${t.nome}`, async ({ page }) => {
        await entrar(page, CLIENTE, '/home');
        await page.reload(); // a entrada de teste só grava a empresa na sessão durante a primeira página
        await expect(page.locator('[data-contract="shell-reclamar"]').first()).toBeAttached(); // a casca já ouve o pedido
        await page.evaluate((aba) => window.dispatchEvent(new CustomEvent('oi:relatar', { detail: aba })), j.aba);
        await confere(page, `cliente-${j.aba}`, t.nome, j.dado);
      });
    }
  });
}
