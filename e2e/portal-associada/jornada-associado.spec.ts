import { existsSync, readFileSync } from 'node:fs';
import { test, expect, type Browser, type Page } from '@playwright/test';

// Jornada da associada de ponta a ponta, no navegador. Contratos:
//  - Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md (UC-AMB-22, UC-AMB-23)
//  - Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.casos.md (UC-ASSOCG-10)
// O Pest prova cada pedaço no servidor; aqui o caminho inteiro que a pessoa faz no celular, com a tela de verdade.
//
// Fixtures do VisregJornadaAssociadoSeeder (empresa fictícia 93, só no runner do CI): uma associada com link + PIN
// do app do paciente, mensalidade gerada e assembleia marcada para o portal (`area`); outra com o link do app e o
// cartão da associação no início (`app`). Desde 2026-12-05 não há mais link próprio da área (ADR 0488 · [W]):
// as duas entram pelo PIN do app em `/paciente/{token}`.
// Sem o arquivo — ou no job noturno contra o site real — tudo se pula. A associada não é usuária do ERP:
// os testes abrem sem a sessão do admin.

const FIXTURE = 'storage/app/e2e/jornada-associado.json';

type Area = { token: string; pin: string; nome: string; associada_id: number; mensalidade: boolean; assembleia: boolean };
type App = { token: string; pin: string; nome: string; associacao: string };
type Fixture = { area?: Area; app?: App };

const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;
const SEM_SESSAO = { cookies: [], origins: [] };

test.use({ storageState: SEM_SESSAO, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.skip(fixture === null, 'sem as associadas da jornada (VisregJornadaAssociadoSeeder)');

async function digitarPin(page: Page, pin: string): Promise<void> {
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
}

/** Outro aparelho: sem sessão e sem o cookie de "lembrar este aparelho". */
async function outroAparelho(browser: Browser) {
  const ctx = await browser.newContext({ baseURL: test.info().project.use.baseURL, storageState: SEM_SESSAO, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
  return { ctx, page: await ctx.newPage() };
}

test('UC-AMB-23 · UC-ASSOCG-10 · PIN do app, mensalidade, "Vou participar" e a aposentadoria sem pedir o PIN de novo', async ({ page, browser }) => {
  test.skip(fixture?.area === undefined, 'sem o link da associada semeado');
  const { token, pin, nome, mensalidade } = fixture!.area!;

  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await digitarPin(page, pin);
  await expect(page.getByRole('heading', { name: 'Antes de começar' }).or(page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await page.goto(`/associacoes/m/${token}`);
  await expect(page.locator('[data-contract="assoc-membro-carteira"]')).toBeVisible();
  await expect(page.locator('[data-contract="assoc-membro-dados"]').getByText(nome)).toBeVisible();

  // Mensalidade: a situação que o Financeiro diz (gerada pelo Service real no seeder).
  if (mensalidade) {
    const bloco = page.locator('[data-contract="assoc-membro-mensalidade"]');
    await expect(bloco.getByText('Em dia', { exact: true })).toBeVisible();
    await expect(bloco.getByText(/^Próxima: .+ vence em/)).toBeVisible();
  } else {
    // Sem Cobrança Recorrente/Financeiro no runner: o bloco diz por que está vazio.
    await expect(page.locator('[data-contract="assoc-membro-mensalidade-vazia"]')).toBeVisible();
  }

  // "Vou participar" grava no servidor: depois de recarregar continua confirmado.
  const reuniao = page.locator('[data-contract="assoc-membro-assembleia"]');
  await expect(reuniao.getByText(/Sede da associação \(fictícia\)/)).toBeVisible();
  const vou = reuniao.getByRole('button', { name: 'Vou participar' });
  if (await vou.isVisible()) await vou.click(); // no retry ela já confirmou na 1ª tentativa
  await expect(reuniao.getByText('Você confirmou presença')).toBeVisible();
  await page.reload();
  await expect(page.locator('[data-contract="assoc-membro-assembleia"]').getByText('Você confirmou presença')).toBeVisible();

  // "Minha aposentadoria" pela Carteira, com o mesmo PIN.
  await page.getByRole('link', { name: /Minha aposentadoria/ }).click();
  await page.waitForURL(`**/associacoes/m/${token}/aposentadoria`);
  await expect(page.getByRole('heading', { level: 1, name: 'Minha aposentadoria' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toHaveCount(0);

  // Sem o PIN (outro aparelho), a aposentadoria volta para o teclado do app.
  const outro = await outroAparelho(browser);
  await outro.page.goto(`/associacoes/m/${token}/aposentadoria`);
  await outro.page.waitForURL(`**/paciente/${token}`);
  await expect(outro.page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await expect(outro.page.getByRole('heading', { name: 'Minha aposentadoria' })).toHaveCount(0);
  await outro.ctx.close();
});

test('UC-AMB-22 · pelo app do paciente: PIN do app, cartão da associação, a Carteira com a barra do app e de volta ao Hoje', async ({ page }) => {
  test.skip(fixture?.app === undefined, 'sem o link do app do paciente (núcleo/Fisio ausente no runner)');
  const { token, pin, nome, associacao } = fixture!.app!;

  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await digitarPin(page, pin);

  // Na 1ª entrada o app pede a autorização do tratamento antes do início (no retry ela já foi dada).
  const termo = page.getByRole('heading', { name: 'Antes de começar' });
  const inicio = page.locator('[data-contract="np-app-inicio"]');
  await expect(termo.or(inicio)).toBeVisible();
  if (await termo.isVisible()) {
    // A autorização nunca vem marcada (UC-NPA-03): a pessoa marca e só então começa.
    const concordo = page.getByRole('button', { name: 'Concordo e começar' });
    await expect(concordo).toBeDisabled();
    await page.locator('#consent-teleatendimento').click();
    await concordo.click();
  }
  await expect(inicio).toBeVisible();

  const cartao = page.locator('[data-contract="fisio-portal-extensao-associacao"]');
  await expect(cartao.getByText(`${associacao} · associação`)).toBeVisible();
  await cartao.getByRole('link', { name: /Carteirinha/ }).click();

  await page.waitForURL(`**/associacoes/m/${token}*`);
  // Uma barra só (2026-12-05): a Carteira volta ao app pelo "Hoje" da barra, não por um "Voltar" próprio.
  const voltar = page.getByRole('navigation', { name: 'Seções do app' }).getByRole('link', { name: 'Hoje' });
  await expect(voltar).toBeVisible();
  await expect(page.locator('[data-contract="assoc-membro-dados"]').getByText(nome)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toHaveCount(0);

  await voltar.click();
  await page.waitForURL(`**/paciente/${token}`);
  await expect(inicio).toBeVisible();
});

test('UC-AMB-22 · sem o PIN do app, a tela da associação leva ao app e não mostra dado', async ({ page }) => {
  test.skip(fixture?.app === undefined, 'sem o link do app do paciente (núcleo/Fisio ausente no runner)');
  const { token, nome } = fixture!.app!;

  await page.goto(`/associacoes/m/${token}`);
  await page.waitForURL(`**/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await expect(page.getByText(nome)).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Voltar ao início' })).toHaveCount(0);
});
