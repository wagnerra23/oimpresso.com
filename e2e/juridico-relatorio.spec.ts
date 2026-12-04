import { test, expect } from '@playwright/test';

// Stub E2E carimbado por criar-tela.mjs — contrato em resources/js/Pages/Juridico/Relatorio.casos.md.
// test.fixme = PENDENTE (não executa, não quebra o CI). O contrato de comportamento é defendido por
// Modules/Juridico/Tests/Feature/JuridicoRelatorioContratoTest.php. Locators RESILIENTES (role/label/text).

test.fixme('UC-JURREL-01: relatório mostra as contagens por tipo de caso', async ({ page }) => {
  await page.goto('/juridico/relatorio');
  await expect(page.getByRole('heading', { name: 'Relatório para a associação' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Exportar CSV' })).toBeVisible();
});
