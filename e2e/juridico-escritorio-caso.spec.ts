import { test, expect } from '@playwright/test';

// Stub E2E carimbado por criar-tela.mjs — contrato em resources/js/Pages/Juridico/EscritorioCaso.casos.md.
// test.fixme = PENDENTE (não executa, não quebra o CI). Troque por asserção real de comportamento
// quando a tela Juridico/EscritorioCaso estiver implementada. Locators RESILIENTES (role/label/text), nunca
// classe CSS (L-24). NÃO edite a tela viva sem charter + gate visual.

test.fixme('UC-ESCAS-00: o caso do escritório abre com as seis abas', async ({ page }) => {
  await page.goto('/juridico/escritorio/casos');
  await expect(page.getByRole('heading', { name: 'Caso exemplo' })).toBeVisible();
  // TODO: Dado/Quando/Então do UC-ESCAS-00.
});
