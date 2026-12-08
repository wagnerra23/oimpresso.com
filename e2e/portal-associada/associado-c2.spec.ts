// @covers-us US-ASSOC-027
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { test, expect, devices, type Page } from '@playwright/test';

// C2 · Associado (US-ASSOC-027) — o E2E da lista fechada (C2-07): o associado entra pelo celular,
// vê a carteirinha digital e a etapa do laudo, e revoga uma autorização. Contrato:
// Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md (UC-AMB-16).
//
// Só roda no runner do CI, com o associado fictício que o VisregAssociacoesPortalSeeder cria
// (link `celular`). Sem o arquivo de fixture — ou no job noturno contra o site real — se pula.
// Nunca em prod; nenhum WhatsApp sai (os avisos ficam desligados por padrão).

const FIXTURE = 'storage/app/e2e/portal-associada.json';

type Link = { token: string; pin: string; associada_id: number };
type Fixture = { celular?: Link };

const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;

// Celular: tela de 393 px, toque e user agent móvel (o CI só instala o Chromium).
const { defaultBrowserType: _ignorado, ...pixel } = devices['Pixel 5'];
test.use({ ...pixel, storageState: { cookies: [], origins: [] } });
test.skip(fixture?.celular === undefined, 'sem o link `celular` semeado (VisregAssociacoesPortalSeeder)');

async function digitarPin(page: Page, pin: string): Promise<void> {
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
}

/** Autorizações do associado, lidas no banco do runner (o navegador não vê `revoked_at`). */
function revogadas(associadaId: number): string[] {
  const php = `echo json_encode(DB::table('assoc_consentimentos')->where('business_id', 1)->where('associada_id', ${associadaId})`
    + `->whereNotNull('revoked_at')->orderBy('id')->pluck('finalidade'));`;
  const saida = execFileSync('php', ['artisan', 'tinker', `--execute=${php}`], { encoding: 'utf8' });
  return JSON.parse(saida.trim().split('\n').pop() ?? '[]');
}

test('C2-07 · UC-AMB-16 · associado entra pelo celular, vê carteirinha e etapa do laudo, revoga uma autorização', async ({ page }) => {
  const { token, pin, associada_id } = fixture!.celular!;

  // Desde 2026-12-05 a área abre com o link do APP do paciente (ADR 0488): PIN no app, depois a área.
  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  await digitarPin(page, pin);
  await expect(page.getByRole('heading', { name: 'Antes de começar' }).or(page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await page.goto(`/associacoes/m/${token}`);

  // Carteirinha digital com o QR que a associação confere.
  await expect(page.getByRole('heading', { name: 'Carteirinha digital' })).toBeVisible();
  await expect(page.getByRole('img', { name: 'QR para a associação conferir a carteirinha' })).toBeVisible();

  // A etapa do pedido da carteirinha/laudo que a associação registrou.
  await expect(page.getByText('Etapa 3 de 6')).toBeVisible();
  await expect(page.getByText('Fixture do E2E: leve o encaminhamento da UBS.')).toBeVisible();

  // Sem rolagem lateral no celular.
  const largura = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(largura).toBeLessThanOrEqual(1);

  // Revoga "Mostrar minha saúde à associação".
  const saude = page.locator('li[data-finalidade="dossie_saude"]');
  await saude.getByRole('button', { name: 'Retirar autorização' }).click();
  await expect(page.getByText('Autorização retirada.')).toBeVisible();
  await expect(saude.getByText('Não autorizado')).toBeVisible();
  expect(revogadas(associada_id)).toEqual(['dossie_saude']);

  // O QR abre a conferência e ela confere, sem o nome completo para quem não é da associação.
  const codigo = (await page.locator('[data-codigo]').getAttribute('data-codigo')) ?? '';
  const conferir = await page.request.get(`/associacoes/carteirinha/${codigo}`);
  expect(conferir.status()).toBe(200);
  expect(await conferir.text()).toContain('Carteirinha confere');
});
