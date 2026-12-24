import { mkdirSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// @covers-us US-WA-335
// As telas do atendimento no celular e no computador, com a grade de fotos para conferir
// (test-results/atendimento-grade). Contratos: Atendimento/Painel/Index.casos.md e CaixaUnificada/Index.casos.md.
// Dados fictícios do VisregAtendimentoSeeder; o canal não tem chave, nada sai para ninguém.

const PASTA = 'test-results/atendimento-grade';
const TAMANHOS = [{ nome: 'celular', width: 390, height: 844 }, { nome: 'computador', width: 1280, height: 800 }];

async function semRolarParaOLado(page: Page) {
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, 'a página rola para o lado').toBeLessThanOrEqual(0);
}

for (const t of TAMANHOS) {
  test(`UC-CXU-67 · painel do atendimento cabe no ${t.nome}`, async ({ page }) => {
    mkdirSync(PASTA, { recursive: true });
    await page.setViewportSize({ width: t.width, height: t.height });
    await page.goto('/atendimento/painel');

    await expect(page.getByRole('heading', { level: 1, name: 'Painel do atendimento' })).toBeVisible();
    await expect(page.getByTestId('painel-filas')).toContainText('Suporte técnico e implantação');
    await expect(page.getByTestId('painel-contratos')).toContainText('Gráfica Modelo');
    await expect(page.getByTestId('painel-tabela')).toBeVisible();
    await page.screenshot({ path: `${PASTA}/painel-${t.nome}.png`, fullPage: true });
    await semRolarParaOLado(page);
  });

  test(`UC-CXU-56 · conversa e encerramento cabem no ${t.nome}`, async ({ page }) => {
    mkdirSync(PASTA, { recursive: true });
    await page.setViewportSize({ width: t.width, height: t.height });
    await page.goto('/atendimento/caixa-unificada');
    await expect(page.getByRole('heading', { level: 1, name: 'Atendimento' })).toBeVisible();
    await page.screenshot({ path: `${PASTA}/caixa-lista-${t.nome}.png` });

    await page.getByText('Loja Exemplo').first().click();
    await expect(page.getByText('Mandar de novo').first()).toBeVisible();
    await page.screenshot({ path: `${PASTA}/caixa-conversa-${t.nome}.png` });
    await semRolarParaOLado(page);
  });
}
