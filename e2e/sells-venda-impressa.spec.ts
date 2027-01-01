import { test, expect, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';

// UC-VSHOW-42 · o resumo, o recibo de 80mm e o orçamento A4 saem no papel, e só eles (Show.casos.md).
// Roda depois de `sells-venda-balcao.spec.ts`, que deixa ao menos uma venda na lista.
// `emulateMedia('print')` aplica as mesmas regras do papel; o PDF mostra que não sobra folha em branco.

const PASTA = 'test-results/venda-impressa';

async function abrirPelaLista(page: Page): Promise<string> {
  await page.goto('/sells');
  await page.waitForLoadState('networkidle');
  await page.getByRole('button', { name: /^Hoje\s*▾?$/ }).click();
  await page.locator('[data-contract="saved-tree"]').getByText('Todas', { exact: true }).click();
  await page.getByRole('button', { name: 'Ações da venda' }).first().click();
  const destino = await page.getByRole('menuitem', { name: 'Devolução' }).getAttribute('href');
  const id = /venda\/(\d+)/.exec(destino ?? '')?.[1];
  expect(id, 'a lista tem ao menos uma venda').toBeTruthy();
  return id as string;
}

/** No papel: a folha aparece com conteúdo, o sistema some e não sobra página em branco. */
async function confereNoPapel(page: Page, nome: string, textos: (string | RegExp)[]): Promise<void> {
  await page.emulateMedia({ media: 'print' });
  const folha = page.locator('body > .vd-folha');
  await expect(folha).toBeVisible();
  for (const t of textos) await expect(folha.getByText(t).first()).toBeVisible();
  await expect(page.locator('#app')).toBeHidden();
  mkdirSync(PASTA, { recursive: true });
  await page.screenshot({ path: `${PASTA}/${nome}.png`, fullPage: true });
  const pdf = await page.pdf({ path: `${PASTA}/${nome}.pdf`, preferCSSPageSize: true });
  expect(pdf.toString('latin1').match(/\/Type\s*\/Page\b(?!s)/g) ?? [], 'uma folha só').toHaveLength(1);
  await page.emulateMedia({ media: 'screen' });
  await expect(folha).toBeHidden();
}

test('UC-VSHOW-42 · recibo de 80mm e orçamento A4 saem no papel', async ({ page }) => {
  await page.goto(`/sells/${await abrirPelaLista(page)}`);
  await page.waitForLoadState('networkidle');
  for (const [item, nome, textos] of [
    ['Recibo térmico (80mm)', 'recibo-80mm', ['TOTAL', /NÃO é um documento fiscal/]],
    ['Orçamento A4', 'orcamento-a4', ['ITENS DA PROPOSTA', 'Aprovação do cliente']],
  ] as const) {
    await page.getByRole('button', { name: /^Imprimir/ }).first().click();
    await page.getByRole('menuitem', { name: item }).click();
    await confereNoPapel(page, nome, [...textos]);
    await page.keyboard.press('Escape');
    await expect(page.locator('body > .vd-folha')).toHaveCount(0);
  }
});

test('UC-VSHOW-42 · o Resumo aberto pela gaveta sai no papel', async ({ page }) => {
  const id = await abrirPelaLista(page);
  await page.goto(`/sells?open=${id}`);
  await page.waitForLoadState('networkidle');
  await page.getByRole('dialog').getByRole('button', { name: 'Mais ações da venda' }).click();
  await page.getByRole('menuitem', { name: 'Resumo em A4' }).click();
  await confereNoPapel(page, 'resumo', ['Resumo da venda', /comprovante operacional/]);
});
