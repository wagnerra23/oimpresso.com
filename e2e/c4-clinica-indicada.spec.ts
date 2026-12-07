import { existsSync, readFileSync } from 'node:fs';
import { test, expect, devices, type Page } from '@playwright/test';

// C4 · Clínica do profissional, indicada pelo paciente (ADR 0474) — o E2E da lista fechada (C4-08):
// o paciente convida pelo celular, o profissional aceita, registra o primeiro atendimento e o
// paciente vê a etapa atualizada. Contratos: MeusProfissionais.casos.md (UC-AMPROF-06) e
// Clinica/Paciente.casos.md (UC-CLIPAC-06).
//
// Só roda no runner do CI, com o associado fictício do VisregClinicaC4Seeder. Sem o arquivo de
// fixture, ou sem o C3 (conselho conferido, #11838) — sem ele ninguém escreve no prontuário —, se pula.
// Nada sai de verdade: o convite vai por e-mail com MAIL_MAILER=array.

const FIXTURE = 'storage/app/e2e/clinica-c4.json';
type Fixture = { token: string; pin: string; c3: boolean };
const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;

const { defaultBrowserType: _ignorado, ...pixel } = devices['Pixel 5'];
test.use({ ...pixel, storageState: { cookies: [], origins: [] } });
test.skip(fixture === null, 'sem a fixture do VisregClinicaC4Seeder');
test.skip(fixture?.c3 === false, 'espera o C3 no main (#11838): sem conselho conferido, o profissional não escreve');

async function semRolagemLateral(page: Page): Promise<void> {
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra).toBeLessThanOrEqual(1);
}

test('C4-08 · UC-AMPROF-06 · UC-CLIPAC-06 · paciente convida pelo celular, profissional aceita, registra o 1º atendimento e o paciente vê a etapa', async ({ page, browser }) => {
  // Dois aparelhos e uma empresa nascendo no meio: mais que os 30 s padrão.
  test.setTimeout(90_000);
  const { token, pin } = fixture!;
  const sufixo = Date.now().toString(36);

  // 1) Paciente, no celular: PIN do app (link do app do paciente, ADR 0488) → área da associação →
  //    Meus profissionais → convida por e-mail.
  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
  await expect(page.getByRole('heading', { name: 'Antes de começar' }).or(page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await page.goto(`/associacoes/m/${token}`);
  await page.getByRole('link', { name: /Meus profissionais/ }).click();
  await expect(page.getByRole('heading', { name: 'Meus profissionais' })).toBeVisible();
  await semRolagemLateral(page);
  await page.getByLabel('Nome do profissional').fill('Dra. E2E Fixture');
  await page.getByRole('radio', { name: 'E-mail' }).click();
  await page.getByLabel('E-mail').fill(`dra.${sufixo}@exemplo.test`);
  await page.getByRole('button', { name: 'Enviar convite' }).click();
  const link = (await page.locator('[data-contract="link-convite"] code').textContent()) ?? '';
  expect(link).toContain('/convite/profissional/');

  // 2) Profissional, outro aparelho: abre o link e cria a clínica grátis.
  const prof = await browser.newContext({ ...pixel, storageState: { cookies: [], origins: [] } });
  const p = await prof.newPage();
  await p.goto(new URL(link).pathname);
  await expect(p.getByRole('heading', { name: 'Sou profissional' })).toBeVisible();
  await semRolagemLateral(p);
  await p.getByLabel('Seu nome').fill('Dra. E2E Fixture');
  await p.getByLabel(/^Número no/).fill('12345');
  await p.getByLabel('Nome da clínica ou consultório').fill(`Clínica E2E ${sufixo}`);
  await p.getByLabel('E-mail').fill(`dra.${sufixo}@exemplo.test`);
  await p.getByLabel('Usuário para entrar').fill(`dra.${sufixo}`);
  await p.getByLabel(/^Senha/).fill('senha-e2e-123');
  await p.getByLabel(/aceito os termos/).check();
  await p.getByRole('button', { name: 'Aceitar e criar minha clínica' }).click();
  await p.waitForURL(/\/entrar\/vivafibro/);
  await p.getByLabel('Usuário').fill(`dra.${sufixo}`);
  await p.getByLabel('Senha').fill('senha-e2e-123');
  await p.getByRole('button', { name: 'Entrar' }).click();
  await p.waitForLoadState('networkidle');

  // 3) Registra o primeiro atendimento do paciente que a indicou.
  await p.goto('/clinica');
  await p.getByRole('link', { name: /Paciente E2E Indica/ }).click();
  await expect(p.getByText('Etapas do laudo')).toBeVisible();
  await p.getByLabel('Como foi o atendimento').fill('Primeira consulta E2E fixture.');
  await p.getByRole('button', { name: 'Registrar atendimento' }).click();
  await expect(p.getByText('Atendimento registrado.')).toBeVisible();
  await prof.close();

  // 4) Paciente vê a etapa atualizada.
  await page.reload();
  const card = page.locator('[data-profissional]').first();
  await expect(card.getByText(/Em atendimento/)).toBeVisible();
  await expect(page.getByText(/Primeiro atendimento de medicina/)).toBeVisible();
  // O texto clínico nunca chega ao paciente nem à associação por aqui.
  await expect(page.getByText('Primeira consulta E2E fixture.')).toHaveCount(0);
});