// @covers-us US-ASSOC-005
import { existsSync, readFileSync } from 'node:fs';
import { test, expect, type Browser, type Page } from '@playwright/test';

// Gestão da associação ↔ área da associada, de ponta a ponta: o que a diretoria faz na tela aparece no celular da
// associada, e o que a associada faz aparece na tela da diretoria. Contratos:
//  - Associadas.casos.md (UC-ASSOCI-09) + Public/Membro.casos.md (UC-AMB-06): gerar o link + PIN (do app do paciente) pela tela
//  - Mensalidades.casos.md (UC-ASSOCM-01, UC-ASSOCM-02): gerar o mês e dar baixa
//  - Assembleias.casos.md (UC-ASSOCG-01, UC-ASSOCG-10): convocar e a confirmação pelo portal
// (todos em Modules/Associacoes/Resources/js/Pages/Associacoes/).
//
// Empresa fictícia 94 do VisregJornadaAssociadoSeeder (uma associação, a diretoria Admin#94, três associadas).
// Não é o biz=1: lá, por ter várias fichas, a empresa é "da plataforma" e a lista só aparece para representante.
// Sem o arquivo de fixture tudo se pula. Os três testes mudam o estado da 94: ordem fixa.

const FIXTURE = 'storage/app/e2e/jornada-associado.json';

type Link = { token: string; pin: string; nome: string; associada_id: number };
type Gestao = { user_id: number; financeiro: boolean; link: { nome: string; associada_id: number }; mensalidade: Link; assembleia: Link };
type Fixture = { gestao?: Gestao };

const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;
const SEM_SESSAO = { cookies: [], origins: [] };

test.use({ storageState: SEM_SESSAO, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.skip(fixture?.gestao === undefined, 'sem a empresa da gestão (VisregJornadaAssociadoSeeder)');
test.describe.configure({ mode: 'serial' });

/** Diretoria entra pela ponte de login do CI (só fora de produção), como em espaco-associacao.spec.ts. */
async function entrar(page: Page, userId: number, destino: string): Promise<void> {
  await page.goto(`/_visreg-login/${userId}?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle');
  const aviso = page.getByRole('region', { name: 'Aviso de cookies' });
  if (await aviso.isVisible()) {
    await aviso.getByRole('button', { name: 'Só essenciais' }).click();
    await expect(aviso).toBeHidden();
  }
}

async function digitarPin(page: Page, pin: string): Promise<void> {
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
}

/**
 * A associada no celular dela: outro contexto, sem a sessão da diretoria. Desde 2026-12-05 o link é o do APP do
 * paciente (ADR 0488; o link antigo da área saiu): PIN em `/paciente/{token}` e depois a tela da associação.
 */
async function associadaEntra(browser: Browser, token: string, pin: string) {
  const ctx = await browser.newContext({ baseURL: test.info().project.use.baseURL, storageState: SEM_SESSAO, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
  const cel = await ctx.newPage();
  await cel.goto(`/paciente/${token}`);
  await expect(cel.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await digitarPin(cel, pin);
  await expect(cel.getByRole('heading', { name: 'Antes de começar' }).or(cel.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await cel.goto(`/associacoes/m/${token}`);
  await expect(cel.locator('[data-contract="assoc-membro-carteira"]')).toBeVisible();
  return { ctx, cel };
}

/** Data local `AAAA-MM-DD` daqui a N dias (negativo = passado). */
const dia = (n: number) => new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10);

test('UC-ASSOCI-09 · UC-AMB-06 · a diretoria gera o link + PIN na tela Associadas e a associada entra com eles', async ({ page, browser }) => {
  const { user_id, link } = fixture!.gestao!;

  await entrar(page, user_id, '/associacoes/associadas');
  const linha = page.getByRole('row').filter({ hasText: link.nome });
  await linha.getByRole('button', { name: 'Área', exact: true }).click();

  const painel = page.getByRole('dialog', { name: 'Portal do associado' });
  await expect(painel).toBeVisible();
  await painel.getByRole('button', { name: /^Gerar (link e PIN|novo link)/ }).click();

  const area = painel.locator('[data-contract="area-associada"]');
  const textoDoLink = area.getByText(/\/paciente\//);
  await expect(textoDoLink).toBeVisible();
  const url = (await textoDoLink.innerText()).trim();
  const pin = (await area.locator('strong').innerText()).trim();
  expect(pin).toMatch(/^\d{4}$/);
  await expect(area.getByText(/^Ativo até /)).toBeVisible();

  // O link é o do app do paciente (pode apontar para o site da rede; o token é o mesmo no endereço do app).
  const token = new URL(url).pathname.match(/\/paciente\/([^/?#]+)/)?.[1] ?? '';
  expect(token, `token no link ${url}`).not.toBe('');
  const { ctx, cel } = await associadaEntra(browser, token, pin);
  await expect(cel.locator('[data-contract="assoc-membro-dados"]').getByText(link.nome)).toBeVisible();
  await ctx.close();
});

test('UC-ASSOCM-01 · UC-ASSOCM-02 · a diretoria gera o mês e dá baixa, e a associada vê a mensalidade mudar', async ({ page, browser }) => {
  const { user_id, financeiro, mensalidade } = fixture!.gestao!;
  test.skip(!financeiro, 'sem Cobrança Recorrente/Financeiro ou sem conta bancária na empresa 94');

  const { ctx, cel } = await associadaEntra(browser, mensalidade.token, mensalidade.pin);
  // Antes: nada lançado (no retry o mês já foi gerado e pago na 1ª tentativa).
  if (test.info().retry === 0) await expect(cel.locator('[data-contract="assoc-membro-mensalidade-vazia"]')).toBeVisible();

  await entrar(page, user_id, '/associacoes/mensalidades');
  await page.getByRole('button', { name: 'Gerar mensalidades do mês' }).click();
  await expect(page.getByText(/^Mensalidades? gerada/)).toBeVisible();

  await cel.reload();
  const bloco = cel.locator('[data-contract="assoc-membro-mensalidade"]');
  await expect(bloco.getByText('Em dia', { exact: true })).toBeVisible();
  if (test.info().retry === 0) await expect(bloco.getByText(/^Próxima: .+ vence em/)).toBeVisible();

  // Baixa no Financeiro só dela: a próxima em aberto some do celular.
  await page.getByRole('checkbox', { name: `Selecionar ${mensalidade.nome}` }).click();
  await page.getByRole('button', { name: 'Marcar como pago' }).click();
  // A tela diz o que vai ser baixado: o que venceu e este mês ou, se nada disso falta, a próxima, adiantada (UC-ASSOCV-07).
  await page.getByRole('dialog').getByRole('button', { name: /^(Registrar recebimento|Receber adiantado)$/ }).click();
  const recebido = test.info().retry === 0
    ? /^Recebimento registrado no Financeiro: 1 título/
    : /^(Recebimento registrado no Financeiro: 1 título|Nenhuma mensalidade em aberto)/;
  await expect(page.getByText(recebido)).toBeVisible();

  await cel.reload();
  await expect(bloco.getByText('Em dia', { exact: true })).toBeVisible();
  await expect(bloco.getByText(/^Próxima: /)).toHaveCount(0);
  await ctx.close();
});

test('UC-ASSOCG-01 · UC-ASSOCG-10 · a diretoria convoca, a associada diz "Vou participar" e a diretoria vê a confirmação', async ({ page, browser }) => {
  const { user_id, assembleia } = fixture!.gestao!;
  // A área mostra a assembleia mais cedo da ficha: no retry a nova nasce um dia antes da da 1ª tentativa.
  const quando = `${dia(10 - test.info().retry)}T15:00`;
  const local = 'Salão da Jornada (fictício)';

  await entrar(page, user_id, '/associacoes/assembleias');
  await page.getByRole('button', { name: 'Convocar assembleia' }).first().click();
  const form = page.getByRole('dialog', { name: 'Convocar assembleia' });
  await form.getByLabel('Data e hora').fill(quando);
  await form.getByLabel('Publicação do edital').fill(dia(-2));
  await form.getByLabel('Local', { exact: true }).fill(local);
  await form.getByLabel('2 · Pauta (um assunto por linha)').fill('Contas do ano\nEleição da diretoria');
  await expect(form.getByLabel('Mostrar no portal da associada')).toBeChecked();
  await form.getByRole('button', { name: 'Convocar', exact: true }).click();

  await page.waitForURL(/[?&]ver=\d+/);
  const ver = new URL(page.url()).searchParams.get('ver');
  await expect(page.locator('[data-contract="chaves-convocacao"]').getByText('No portal da associada')).toBeVisible();

  const { ctx, cel } = await associadaEntra(browser, assembleia.token, assembleia.pin);
  const reuniao = cel.locator('[data-contract="assoc-membro-assembleia"]');
  await expect(reuniao.getByText(local, { exact: false })).toBeVisible();
  await reuniao.getByRole('button', { name: 'Vou participar' }).click();
  await expect(reuniao.getByText('Você confirmou presença')).toBeVisible();
  await ctx.close();

  await page.goto(`/associacoes/assembleias?ver=${ver}`);
  await expect(page.getByText(/1 confirmaram pelo portal/)).toBeVisible();
});
