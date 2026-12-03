import { test, expect } from '@playwright/test';
// @covers-us US-ASSOC-033

// C1-12 (PR C1 · vivafibro) — do site ao primeiro login da associação, com o teste grátis ativo.
// Contrato: resources/js/Pages/Site/CadastroVivaFibro.casos.md (UC-VFCAD-05). Sem sessão: a tela é
// de visitante. Tudo fictício (CNPJ gerado, e-mail @exemplo.test); a empresa vendedora é o tenant
// do E2E e nenhuma cobrança real acontece (sem credencial de gateway, só o teste grátis nasce).
test.use({ storageState: { cookies: [], origins: [] } });

function cnpj(): string {
  const n = (String(Math.floor(10_000_000 + Math.random() * 89_999_999)) + '0001').split('').map(Number);
  for (const pesos of [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]]) {
    const s = pesos.reduce((acc, p, i) => acc + n[i] * p, 0) % 11;
    n.push(s < 2 ? 0 : 11 - s);
  }
  return n.join('');
}

test('C1-12 · UC-VFCAD-05 · do site ao primeiro login da associação, com o teste grátis ativo', async ({ page }) => {
  const u = `e2e.${Date.now().toString(36)}`;
  const senha = 'senha-e2e-fixture-123';

  await page.goto('/entrar/vivafibro');
  await page.getByRole('link', { name: 'Comece o teste grátis' }).click();
  await expect(page.getByRole('heading', { name: 'Criar conta da associação' })).toBeVisible();

  await page.getByRole('textbox', { name: 'Nome da associação', exact: true }).fill(`Associação E2E ${u}`);
  await page.getByRole('textbox', { name: 'CNPJ', exact: true }).fill(cnpj());
  await page.getByRole('textbox', { name: 'Cidade', exact: true }).fill('Cidade Fixture');
  await page.getByRole('textbox', { name: 'UF', exact: true }).fill('SC');
  await page.getByRole('textbox', { name: 'Seu nome', exact: true }).fill('Pessoa Fixture');
  await page.getByRole('textbox', { name: 'E-mail', exact: true }).fill(`${u}@exemplo.test`);
  await page.getByRole('textbox', { name: 'Usuário para entrar', exact: true }).fill(u);
  await page.getByLabel('Senha (mínimo 8 caracteres)', { exact: true }).fill(senha);
  for (const doc of ['Termos de uso', 'Política de privacidade', 'Contrato de operador de dados']) {
    await page.getByRole('checkbox', { name: new RegExp(doc) }).click();
  }
  await page.getByRole('button', { name: 'Criar conta e começar o teste' }).click();

  await expect(page).toHaveURL(/\/entrar\/vivafibro/);
  await expect(page.getByRole('status')).toContainText('Seu teste grátis começou');

  await page.getByRole('textbox', { name: 'Usuário', exact: true }).fill(u);
  await page.getByLabel('Senha', { exact: true }).fill(senha);
  await page.getByRole('button', { name: 'Entrar' }).click();
  await page.waitForURL((url) => !url.pathname.startsWith('/entrar') && !url.pathname.startsWith('/login'));

  // Teste grátis ativo = a empresa nova abre a área da associação (pacote do plano) sem bloqueio.
  const r = await page.goto('/associacoes');
  expect(r?.status()).toBe(200);
});
