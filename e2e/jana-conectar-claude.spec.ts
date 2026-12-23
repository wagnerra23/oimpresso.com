import { test, expect } from '@playwright/test';

// Stub E2E — contrato em resources/js/Pages/Jana/ConectarClaude.casos.md. test.fixme = PENDENTE (não
// executa, não quebra o CI). O dente está em ConectarClaudeTest (MySQL) e jana-conectar-claude.test.tsx.

test.fixme('UC-CLAUDE-01: o dono abre a tela e o formulário de nova conexão', async ({ page }) => {
  await page.goto('/ia/conectar-claude');
  await page.getByRole('button', { name: 'Conectar computador' }).click();
  await expect(page.getByLabel('Nome deste computador')).toBeVisible();
});
