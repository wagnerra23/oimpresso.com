import { test, expect } from '@playwright/test';

// Stub E2E carimbado por criar-tela.mjs — contrato em resources/js/Pages/Juridico/Escritorio.casos.md.
// test.fixme = PENDENTE (não executa, não quebra o CI). Troque por asserção real de comportamento
// quando a tela Juridico/Escritorio estiver implementada. Locators RESILIENTES (role/label/text), nunca
// classe CSS (L-24). NÃO edite a tela viva sem charter + gate visual.

test.fixme('UC-ESCRIT-01: caixa do escritório lista só os casos dele', async ({ page }) => {
  await page.goto('/juridico/escritorio');
  await expect(page.getByRole('heading', { name: 'Casos' })).toBeVisible();
  // TODO: Dado/Quando/Então do UC-ESCRIT-01.
});
