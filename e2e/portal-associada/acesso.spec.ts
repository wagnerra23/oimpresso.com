import { existsSync, readFileSync } from 'node:fs';
import { test, expect, type Browser, type Page } from '@playwright/test';

// Área da associada — `/associacoes/m/{token}` (US-ASSOC-005 · ADR 0451 D6 · ADR 0488). Itens 11, 13, 16, 17
// e 18 do plano E2E. Contrato: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md.
//
// Desde 2026-12-05 ([W]: "pode remover o link antigo, ninguém vai usar mais") a área abre só com o link do
// APP do paciente: o PIN, a trava e o "lembrar este aparelho" são os de `/paciente/{token}`. Sem o PIN do app,
// `/associacoes/m/{token}` leva ao app; token desconhecido, vencido ou de outra empresa é "Este link não abre".
//
// O link e o PIN do app vêm do VisregAssociacoesPortalSeeder (emitidos pelo Service real, só no runner do CI).
// Sem o arquivo — ou no job noturno contra o site real — tudo se pula. A associada não é usuária do ERP:
// os testes abrem sem a sessão do admin.

const FIXTURE = 'storage/app/e2e/portal-associada.json';

type Fixture = { aberto: { token: string; pin: string; nome: string; associada_id: number }; vencido: { token: string } };

const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;
const SEM_SESSAO = { cookies: [], origins: [] };

test.use({ storageState: SEM_SESSAO });
test.skip(fixture === null, 'sem link de teste semeado (VisregAssociacoesPortalSeeder)');

const LINK_VAZIO = 'Este link não abre';

async function digitarPin(page: Page, pin: string): Promise<void> {
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
}

/** PIN digitado no app do paciente: depois dele o app mostra a autorização da 1ª vez ou o início. */
async function entrarPeloApp(page: Page, token: string, pin: string): Promise<void> {
  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await digitarPin(page, pin);
  await expect(page.getByRole('heading', { name: 'Antes de começar' }).or(page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
}

/** Texto visível da página, para comparar estados vazios. */
const textoDaPagina = (page: Page) => page.locator('body').innerText();

/** Outro aparelho: contexto novo, sem sessão. */
async function outroAparelho(browser: Browser) {
  const ctx = await browser.newContext({ baseURL: test.info().project.use.baseURL, storageState: SEM_SESSAO });
  return { ctx, page: await ctx.newPage() };
}

test('11 · link sem o PIN do app leva ao teclado do app, nenhum dado da associada', async ({ page }) => {
  const { token, nome } = fixture!.aberto;

  const resposta = await page.goto(`/associacoes/m/${token}`);
  await page.waitForURL(`**/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Meus dados' })).toHaveCount(0);

  // Nem o HTML da visita (depois do redirect) nem a página renderizada trazem o nome.
  expect(await resposta!.text()).not.toContain(nome);
  await expect(page.getByText(nome)).toHaveCount(0);
});

test('13 · PIN correto no app abre "Meus dados" e "Minhas autorizações" na área', async ({ page }) => {
  const { token, pin, nome } = fixture!.aberto;

  await entrarPeloApp(page, token, pin);
  await page.goto(`/associacoes/m/${token}`);

  await expect(page.getByRole('heading', { name: 'Meus dados' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Minhas autorizações' })).toBeVisible();
  // O nome aparece em "Meus dados" e também na carteirinha digital (C2): confere no bloco de dados.
  await expect(page.locator('[data-contract="assoc-membro-dados"]').getByText(nome)).toBeVisible();
  await expect(page.locator('[data-contract="assoc-membro-dados"]').getByText('Ativa', { exact: true })).toBeVisible();
});

test('16 · link de outra empresa é o mesmo estado vazio de um link qualquer (anti-leak)', async ({ page }) => {
  const { token } = fixture!.aberto;

  // Payload do token do app (`{b, p, n}`) apontando para outra empresa, com a assinatura do link verdadeiro:
  // a assinatura não confere. (Que uma associada de outra empresa nunca abre aqui é provado no Pest, com dois tenants.)
  const [payloadReal, assinatura] = token.split('.');
  const dados = JSON.parse(Buffer.from(payloadReal, 'base64url').toString('utf8')) as Record<string, unknown>;
  const payload = Buffer.from(JSON.stringify({ ...dados, b: Number(dados.b) === 2 ? 3 : 2 })).toString('base64url');
  const forjado = `${payload}.${assinatura}`;

  await page.goto(`/associacoes/m/${forjado}`);
  await expect(page.getByRole('heading', { name: LINK_VAZIO })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toHaveCount(0);
  const outraEmpresa = await textoDaPagina(page);

  await page.goto('/associacoes/m/qualquer-coisa');
  await expect(page.getByRole('heading', { name: LINK_VAZIO })).toBeVisible();
  expect(await textoDaPagina(page)).toBe(outraEmpresa);

  // E o PIN do link verdadeiro não abre o forjado no app. Mesmo pedido que a página faz (CSRF da meta + cookie
  // da sessão do contexto); sem o token o 419 do CSRF esconderia a resposta do controller.
  const csrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');
  const r = await page.request.post(`/paciente/${forjado}/pin`, {
    data: { pin: fixture!.aberto.pin },
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf ?? '', 'X-Requested-With': 'XMLHttpRequest' },
  });
  expect(r.status()).toBe(404);
});

test('17 · link vencido é o mesmo estado vazio', async ({ page }) => {
  await page.goto('/associacoes/m/qualquer-coisa');
  await expect(page.getByRole('heading', { name: LINK_VAZIO })).toBeVisible(); // ler só depois de renderizar
  const vazio = await textoDaPagina(page);

  await page.goto(`/associacoes/m/${fixture!.vencido.token}`);
  await expect(page.getByRole('heading', { name: LINK_VAZIO })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toHaveCount(0);
  expect(await textoDaPagina(page)).toBe(vazio);
});

// Item 18 pede "lembrar este aparelho" por cookie (não LocalStorage, LGPD). Agora é o do app do paciente
// (o PIN do app vem com "Lembrar este aparelho" marcado de fábrica; cookie `fisio_aparelho_<id>`, path /paciente).
// Prova num aparelho "novo" que só carrega esse cookie (sem a sessão): o app não pede o PIN e a área abre.
test('18 · aparelho lembrado por cookie (do app) dispensa o PIN na volta, também na área', async ({ page, context, browser }) => {
  const { token, pin } = fixture!.aberto;
  await entrarPeloApp(page, token, pin);

  const lembrado = (await context.cookies()).find((c) => /^fisio_aparelho_/.test(c.name));
  expect(lembrado, 'cookie do aparelho lembrado').toBeDefined();
  expect(await page.evaluate(() => Object.keys(localStorage))).toEqual([]);

  const outro = await outroAparelho(browser);
  await outro.ctx.addCookies([lembrado!]);
  await outro.page.goto(`/associacoes/m/${token}`);
  // A área manda ao app (o cookie é do path /paciente); lá o aparelho lembrado vale e o PIN não aparece.
  await outro.page.waitForURL(`**/paciente/${token}`);
  await expect(outro.page.getByRole('heading', { name: 'Antes de começar' }).or(outro.page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await expect(outro.page.getByRole('heading', { name: 'Digite seu PIN' })).toHaveCount(0);

  await outro.page.goto(`/associacoes/m/${token}`);
  await expect(outro.page.getByRole('heading', { name: 'Meus dados' })).toBeVisible();
  await outro.ctx.close();
});
