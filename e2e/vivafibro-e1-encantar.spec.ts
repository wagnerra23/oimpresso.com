import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { test, expect, devices, type Page } from '@playwright/test';

// @covers-us US-ASSOC-034
// @covers-us US-FISIO-100
// PR E1 · ADR 0478 — "o sistema tem que apaixonar": no celular, com cronômetro.
//   E1-01 · UC-ACAD-01: cadastro pelo QR da associação em até 30 s, com os aceites; acesso pelo WhatsApp.
//   E1-06 · UC-FCF-07: do lembrete da consulta, remarcar em 1 toque (os horários já aparecem abertos).
//   E1-06 · UC-FPP-71: no app, "Agendar nova" → horário de "Mais cedo" → "Agendar" = 3 toques contados,
//     com dois tipos de sessão marcáveis (o da última sessão já vem escolhido).
// Contratos: Modules/Associacoes/.../Public/Cadastro.casos.md · Modules/Fisio/.../Public/Confirmacao.casos.md.
//
// O código da associação e o link assinado da consulta vêm do VisregEncantarE1Seeder (Services reais,
// só no runner do CI). Sem o arquivo, ou sem a parte que o teste precisa, o teste se pula.
// Quem abre é a pessoa, não um usuário do ERP: sem a sessão do admin. Dados fictícios.

const FIXTURE = 'storage/app/e2e/encantar-e1.json';

type Grade = {
  confirmarCadastro?: { link: string; pin: string };
  telasDaClinica?: { preparo: string; prontuario: string; escalas: string; lembrete?: string };
  rubrica?: { projeto: string; prestacao: string };
  laudo?: { laudo: string };
};
type Fixture = {
  cadastro?: { codigo: string; cartaz?: string };
  confirmacao?: { link: string };
  portal?: { link: string; pin: string };
  grade?: Grade;
};

const fixture: Fixture = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : {};

const celular = devices['iPhone 12'];
test.use({
  storageState: { cookies: [], origins: [] },
  viewport: celular.viewport,
  userAgent: celular.userAgent,
  deviceScaleFactor: celular.deviceScaleFactor,
  isMobile: true,
  hasTouch: true,
});

test('E1-01 · UC-ACAD-01 · do QR ao "Recebemos" em até 30 segundos no celular, com os aceites', async ({ page }) => {
  test.skip(!fixture.cadastro, 'sem o código da associação semeado (VisregEncantarE1Seeder)');
  const inicio = Date.now();

  await page.goto(`/associacoes/entrar/${fixture.cadastro!.codigo}`);
  await page.getByLabel('Seu nome e sobrenome').fill('Maria Fictícia Teste');
  await page.getByLabel('Celular com DDD').fill('48 99876-0042');
  await page.getByLabel(/Cidade/).fill('Cidade Fixture');
  // O aceite necessário (o primeiro); os opcionais ficam como a pessoa quiser.
  await page.locator('[data-contract="cadastro-aceites"] button[role="checkbox"]').first().check();
  await page.getByRole('button', { name: 'Entrar na associação' }).click();

  await expect(page.getByRole('heading', { level: 1, name: /Recebemos, Maria!/ })).toBeVisible();
  // UC-ACAD-05: o acesso vai pelo WhatsApp do número; nada de PIN nem link na tela.
  await expect(page.getByText(/WhatsApp deste número/)).toBeVisible();
  await expect(page.getByTestId('pin')).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Abrir minha área' })).toHaveCount(0);
  const segundos = (Date.now() - inicio) / 1000;
  test.info().annotations.push({ type: 'cronometro', description: `cadastro em ${segundos.toFixed(1)} s` });
  expect(segundos).toBeLessThanOrEqual(30);

  // Nada de rolar para o lado no celular.
  const largura = await page.evaluate(() => document.documentElement.scrollWidth);
  expect(largura).toBeLessThanOrEqual(celular.viewport.width);
});

test('E1-06 · UC-FCF-07 · do lembrete, remarcar em 1 toque e sem digitar nada', async ({ page }) => {
  test.skip(!fixture.confirmacao, 'sem a consulta semeada (VisregEncantarE1Seeder)');
  const inicio = Date.now();
  let toques = 0;

  await page.goto(fixture.confirmacao!.link);
  // Os horários já aparecem abertos: o único toque é no novo horário.
  const opcoes = page.locator('[data-contract="fisio-confirmacao-remarcar"] button');
  await expect(opcoes.first()).toBeVisible();
  expect(await opcoes.count()).toBeLessThanOrEqual(3);
  await opcoes.first().click();
  toques++;

  await expect(page.getByText(/Remarcado! Nova sessão:/)).toBeVisible();
  const segundos = (Date.now() - inicio) / 1000;
  test.info().annotations.push({ type: 'cronometro', description: `remarcado em ${toques} toques e ${segundos.toFixed(1)} s` });
  expect(toques).toBe(1);
  expect(segundos).toBeLessThanOrEqual(30);
});

/** Entra no app do paciente com o PIN do seeder (o PIN não conta como toque do agendar). */
async function entrarNoApp(page: Page): Promise<void> {
  await page.goto(fixture.portal!.link);
  const app = page.getByRole('navigation', { name: 'Seções do app' });
  const teclado = page.getByRole('button', { name: 'Número 0' });
  // O aparelho já lembrado (segunda volta da grade) entra direto, sem o PIN.
  await expect(app.or(teclado).first()).toBeVisible();
  if (await teclado.isVisible()) {
    for (const n of fixture.portal!.pin) await page.getByRole('button', { name: `Número ${n}` }).click();
    await page.getByRole('button', { name: 'Entrar' }).click();
  }
  await expect(app).toBeVisible();
}

test('E1-06 · UC-FPP-71 · no app, agendar em 3 toques: "Agendar nova", um horário de "Mais cedo" e "Agendar"', async ({ page }) => {
  test.skip(!fixture.portal, 'sem o acesso ao app semeado (VisregEncantarE1Seeder)');
  await entrarNoApp(page);
  await page.goto(`${fixture.portal!.link}?tela=consultas`);
  const inicio = Date.now();
  let toques = 0;

  await page.getByRole('button', { name: 'Agendar nova' }).click();
  toques++;
  // Dois tipos marcáveis: o da última sessão já vem escolhido e "Mais cedo" já aparece.
  const rapidos = page.locator('[data-contract="fisio-portal-agendar-rapido"] button');
  await expect(rapidos.first()).toBeVisible();
  await rapidos.first().click();
  toques++;
  await expect(page.getByRole('heading', { level: 1, name: 'Confere?' })).toBeVisible();
  await page.getByRole('button', { name: 'Agendar', exact: true }).click();
  toques++;

  await expect(page.getByRole('heading', { level: 1, name: 'Agendado!' })).toBeVisible();
  const segundos = (Date.now() - inicio) / 1000;
  test.info().annotations.push({ type: 'cronometro', description: `agendado em ${toques} toques e ${segundos.toFixed(1)} s` });
  expect(toques).toBe(3);
  expect(segundos).toBeLessThanOrEqual(30);
});

// E1-10 · a grade visual no HEAD (celular 390 e computador 1280): as telas que o PR mudou, com dado
// fictício do VisregEncantarE1Seeder. As fotos vão para test-results/e1-grade (artefato do e2e-gate);
// a nota da grade é dada sobre elas (critério no corpo do PR).
const GRADE = 'test-results/e1-grade';
const TAMANHOS = { celular: { width: 390, height: 844 }, computador: { width: 1280, height: 800 } } as const;

async function foto(page: Page, nome: string): Promise<void> {
  mkdirSync(GRADE, { recursive: true });
  await page.waitForLoadState('networkidle');
  await page.screenshot({ path: `${GRADE}/${nome}.png`, fullPage: true });
}

async function semCookies(page: Page): Promise<void> {
  // O aviso de cookies entra depois do carregamento e cobre o rodapé: fecha como quem usa.
  await page.getByRole('button', { name: 'Só essenciais' }).click({ timeout: 3000 }).catch(() => undefined);
}

// As telas da equipe rolam dentro do AppShell (a página não cresce): a foto usa uma janela alta.
const TAMANHOS_EQUIPE = { celular: { width: 390, height: 2000 }, computador: { width: 1280, height: 1500 } } as const;

test('E1-10 · grade · telas públicas: cadastro, "Recebemos", confirmar com aceites + PIN, lembrete e escalas', async ({ page }) => {
  test.skip(!fixture.cadastro, 'sem o código da associação semeado (VisregEncantarE1Seeder)');
  test.setTimeout(120_000);
  for (const [tamanho, viewport] of Object.entries(TAMANHOS)) {
    await page.setViewportSize(viewport);
    await page.goto(`/associacoes/entrar/${fixture.cadastro!.codigo}`);
    await semCookies(page);
    await foto(page, `1-cadastro-form-${tamanho}`);
    await page.getByLabel('Seu nome e sobrenome').fill('Joana Fictícia Grade');
    await page.getByLabel('Celular com DDD').fill(tamanho === 'celular' ? '48 99876-0501' : '48 99876-0502');
    await page.locator('[data-contract="cadastro-aceites"] button[role="checkbox"]').first().check();
    await page.getByRole('button', { name: 'Entrar na associação' }).click();
    await expect(page.getByRole('heading', { level: 1, name: /Recebemos, Joana!/ })).toBeVisible();
    await expect(page.getByTestId('pin')).toHaveCount(0);
    await foto(page, `2-cadastro-recebemos-${tamanho}`);

    const grade = fixture.grade ?? {};
    if (grade.confirmarCadastro) {
      await page.goto(grade.confirmarCadastro.link);
      await expect(page.getByRole('heading', { level: 1, name: 'Confirme a sua entrada' })).toBeVisible();
      await expect(page.getByLabel('PIN que chegou no WhatsApp')).toBeVisible();
      await foto(page, `3-confirmar-aceites-pin-${tamanho}`);
    }
    const lembrete = grade.telasDaClinica?.lembrete ?? fixture.confirmacao?.link;
    if (lembrete) {
      // Uma sessão só da grade (a do E1-06 já foi remarcada): os horários já aparecem abertos.
      await page.goto(lembrete);
      await foto(page, `4-lembrete-remarcar-${tamanho}`);
    }
    if (grade.telasDaClinica) {
      await page.goto(grade.telasDaClinica.escalas);
      await foto(page, `5-escalas-${tamanho}`);
    }
    if (fixture.portal) {
      // O app do paciente: o "Marcar" com "Mais cedo" aberto e as autorizações (rascunho da Jana).
      await entrarNoApp(page);
      await page.goto(`${fixture.portal.link}?tela=consultas`);
      await page.getByRole('button', { name: 'Agendar nova' }).click();
      await expect(page.locator('[data-contract="fisio-portal-agendar-rapido"]')).toBeVisible();
      await foto(page, `5b-app-agendar-mais-cedo-${tamanho}`);
      await page.goto(`${fixture.portal.link}?tela=config`);
      await foto(page, `5c-app-autorizacoes-${tamanho}`);
    }
  }
});

test('E1-10 · grade · telas da equipe: laudo com a Jana em revisão, preparo, prontuário que vai e volta e rubrica com o selo', async ({ page }) => {
  const grade = fixture.grade ?? {};
  test.skip(!grade.telasDaClinica && !grade.rubrica && !grade.laudo && !fixture.cadastro?.cartaz, 'sem as telas da equipe semeadas (VisregEncantarE1Seeder)');
  test.setTimeout(180_000);
  page.on('pageerror', (e) => console.log(`[grade E1] pageerror em ${page.url()}: ${e.message}`));
  page.on('console', (m) => { if (m.type() === 'error') console.log(`[grade E1] console.error em ${page.url()}: ${m.text()}`); });
  const telas: [string, string | undefined][] = [
    ['5d-cartaz-qr', fixture.cadastro?.cartaz],
    ['6-laudo-jana', grade.laudo?.laudo],
    ['7-preparo', grade.telasDaClinica?.preparo],
    ['8-prontuario-vai-e-volta', grade.telasDaClinica?.prontuario],
    ['9-projeto-rubrica', grade.rubrica?.projeto],
    ['10-prestacao-selo', grade.rubrica?.prestacao],
  ];
  for (const [tamanho, viewport] of Object.entries(TAMANHOS_EQUIPE)) {
    await page.setViewportSize(viewport);
    for (const [nome, destino] of telas) {
      if (!destino) continue;
      await page.goto(`/_visreg-login/1?to=${encodeURIComponent(destino)}`);
      await semCookies(page);
      await foto(page, `${nome}-${tamanho}`);
    }
  }
});
