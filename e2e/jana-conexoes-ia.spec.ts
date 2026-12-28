import { test, expect } from '@playwright/test';

// Stub E2E — contrato em resources/js/Pages/Jana/ConexoesIa.casos.md. test.fixme = PENDENTE (não
// executa, não quebra o CI). O dente está em ConexoesIaTest (MySQL) e jana-conexoes-ia.test.tsx.

test.fixme('UC-CONIA-01: o superadmin vê as conexões por empresa', async ({ page }) => {
  await page.goto('/superadmin/conexoes-ia');
  await expect(page.getByRole('heading', { name: 'Conexões de IA' })).toBeVisible();
});
