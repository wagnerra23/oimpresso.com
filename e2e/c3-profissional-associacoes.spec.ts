import { test, expect } from '@playwright/test';
import { createHash } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';

// C3-07 (plano VivaFibro, aba Comercialização · ADR 0472 · US-LC-016/017/018) no navegador real:
// a profissional entra com o login dela, escolhe a associação no seletor de empresa da barra
// lateral, registra a evolução no prontuário nutricional e assina. A fixture vem do
// VisregProfissionaisC3Seeder (e2e-gate.yml); o fornecedor de assinatura é o driver `teste`
// (LC_ASSINATURA_DRIVER=teste, nunca em produção), que aceita `TESTE-<sha256 do documento>` —
// então o teste continua provando que a assinatura cobre o documento exato.
// A mesma jornada roda no servidor em Modules/LinhaCuidado/Tests/Feature/ProfissionalFluxoCompletoContratoTest.php.

const FIXTURE = 'storage/app/e2e/c3-profissionais.json';

test.use({ storageState: { cookies: [], origins: [] } });

test('C3-07 · UC-NUTP-06 · E2E: profissional entra, escolhe a associação, registra evolução e assina', async ({ page }) => {
  test.skip(!existsSync(FIXTURE), 'fixture do VisregProfissionaisC3Seeder ausente (rode o seeder do e2e-gate).');
  const fx = JSON.parse(readFileSync(FIXTURE, 'utf8')) as { origem_id: number; business_id: number; associacao: string; plano_id: number };

  // 1. Entra com o login de origem.
  await page.goto(`/_visreg-login/${fx.origem_id}?to=/nutricao`);
  await expect(page).toHaveURL(/\/nutricao/);

  // 2. Escolhe a associação no seletor de empresa.
  await page.getByRole('button', { name: /trocar de empresa/i }).click();
  await page.getByRole('menuitemradio', { name: new RegExp(fx.associacao.replace(/[()]/g, '.')) }).click();
  await page.waitForURL(/\/home/);
  // Dentro da associação, o prontuário do paciente dela abre (200) e a profissional pode escrever.
  const resposta = await page.goto(`/nutricao/planos/${fx.plano_id}`);
  expect(resposta?.status()).toBe(200);
  await expect(page.getByRole('button', { name: 'Registro', exact: true })).toBeVisible();

  // 3. Registra a evolução.
  const texto = `Evolução E2E C3 ${Date.now()}`;
  await page.getByRole('button', { name: 'Registro', exact: true }).click();
  const gaveta = page.getByRole('dialog');
  await gaveta.getByLabel('Parte do prontuário').click();
  await page.getByRole('option', { name: 'Evolução' }).click();
  await gaveta.getByLabel('Registro').fill(texto);
  await gaveta.getByRole('button', { name: 'Incluir registro' }).click();
  await expect(page.getByText(texto)).toBeVisible();

  // 4. Assina: baixa o documento exato e envia a assinatura do fornecedor.
  const item = page.getByRole('listitem').filter({ hasText: texto });
  await item.getByRole('button', { name: 'Assinar' }).click();
  const dialogo = page.getByRole('dialog');
  const href = await dialogo.getByRole('link', { name: 'Baixar o documento a assinar' }).getAttribute('href');
  expect(href).toBeTruthy();
  const documento = await (await page.request.get(href as string)).text();
  expect(documento).toContain(texto);
  const assinatura = `TESTE-${createHash('sha256').update(documento, 'utf8').digest('hex')}`;
  await dialogo.getByLabel(/Envie a assinatura/).setInputFiles({ name: 'assinatura.p7s', mimeType: 'application/pkcs7-signature', buffer: Buffer.from(assinatura, 'utf8') });
  await dialogo.getByRole('button', { name: 'Assinar', exact: true }).click();
  await expect(item.getByText(/assinado ICP-Brasil · v1/)).toBeVisible();
});