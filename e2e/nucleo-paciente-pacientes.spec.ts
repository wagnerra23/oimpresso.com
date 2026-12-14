import { test, expect } from '@playwright/test';

// Stub E2E carimbado por criar-tela.mjs — contrato em Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.casos.md.
// test.fixme = PENDENTE (não executa, não quebra o CI). Troque por asserção real de comportamento
// quando a tela NucleoPaciente/Pacientes estiver implementada. Locators RESILIENTES (role/label/text), nunca
// classe CSS (L-24). NÃO edite a tela viva sem charter + gate visual.

test.fixme('UC-NPL-02: lista abre com o título Pacientes', async ({ page }) => {
  await page.goto('/pacientes');
  await expect(page.getByRole('heading', { name: 'Pacientes' })).toBeVisible();
  // O contrato de alcance roda no Pest (ListaDePacientesContratoTest); aqui só o render.
});
