import { execSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos dos cinco consertos da nota, com dados fictícios (PreviaFiscalSeeder). Não vai ao main.
const PASTA = 'test-results/fiscal';
const DONA = 98;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0, mode: 'serial' });
test.setTimeout(900_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const estado = (e: string) => execSync('php artisan db:seed --class=Database\\\\Seeders\\\\PreviaFiscalSeeder --force', { env: { ...process.env, FOTO_ESTADO: e }, stdio: 'pipe' });
const venda = (n: string) => execSync(`php artisan tinker --execute="echo 'ID='.DB::table('transactions')->where('business_id', 98)->where('invoice_no', '${n}')->value('id');"`).toString().match(/ID=(\d+)/)?.[1] ?? '';
const notas = () => execSync(`php artisan tinker --execute="echo 'N='.DB::table('nfe_emissoes')->where('business_id', 98)->count().'/'.DB::table('nfse_emissoes')->where('business_id', 98)->count();"`).toString().match(/N=(\S+)/)?.[1] ?? '';

type Caso = { nome: string; situacao: string; escuro?: boolean; url: () => string; fazer: (p: Page, foto: (sufixo: string) => Promise<void>) => Promise<void>; alvo: string };
const CASOS: Caso[] = [
  { nome: 'n1-cliente-sem-rua-e-bairro', situacao: 'pronta', url: () => `/sells?open=${venda('F-106')}&aba=fiscal`, alvo: '[data-contract="fiscal-previa"]',
    fazer: async (p) => { await p.getByRole('button', { name: 'Emitir NF-e', exact: true }).first().click({ timeout: 30_000 }); } },
  { nome: 'n2-pronto-para-faturar', situacao: 'pronta', url: () => `/sells/${venda('F-106')}`, alvo: 'main', fazer: async () => undefined },
  { nome: 'n3-servico-sem-certificado', situacao: 'sem-certificado', url: () => `/sells?open=${venda('F-107')}&aba=fiscal`, alvo: '[data-contract="fiscal-nota-de-servico"]',
    fazer: async (p, foto) => {
      await p.getByRole('button', { name: 'Emitir NFS-e', exact: true }).first().click({ timeout: 30_000 });
      await foto('a-pergunta');
      await p.getByRole('button', { name: 'Confirmar e emitir' }).click();
      await p.locator('[data-contract="fiscal-nota-de-servico"] a[data-acao]').waitFor({ timeout: 20_000 });
    } },
  { nome: 'n4-nfse-recusada', situacao: 'sem-certificado', url: () => '/fiscal/nfse', alvo: '[data-contract="nfse-recusa"]',
    fazer: async (p, foto) => { await p.getByText('Padaria Fictícia').first().waitFor({ timeout: 30_000 }); await foto('a-lista'); await p.getByText('Padaria Fictícia').first().click(); } },
  { nome: 'n5-notas-fiscais-recusada', situacao: 'sem-certificado', url: () => '/fiscal', alvo: '[data-contract="nfse-recusa"]',
    fazer: async (p) => { await p.locator('.fx-table tbody tr', { hasText: 'ISS' }).first().click({ timeout: 30_000 }); } },
  { nome: 'n6-escuro-nfse-recusada', situacao: 'sem-certificado', escuro: true, url: () => '/fiscal/nfse', alvo: '[data-contract="nfse-recusa"]',
    fazer: async (p) => { await p.getByText('Padaria Fictícia').first().click({ timeout: 30_000 }); } },
  { nome: 'n7-emitir-de-novo-pela-venda', situacao: 'sem-certificado', url: () => '/fiscal/nfse', alvo: '[data-contract="fiscal-nota-de-servico"]',
    fazer: async (p) => { await p.getByText('Padaria Fictícia').first().click({ timeout: 30_000 }); await p.getByRole('link', { name: 'Emitir de novo pela venda' }).click(); } },
  { nome: 'n8-formulario-sem-certificado', situacao: 'sem-certificado', url: () => `/nfse/emitir?transaction_id=${venda('F-107')}`, alvo: 'main', fazer: async (p) => {
      await p.getByRole('button', { name: /^Emitir/ }).last().click({ timeout: 30_000 }); await p.waitForTimeout(2500); } },
];

for (const [onde, width, height] of [['pc', 1440, 900], ['cel', 390, 844]] as const) {
  test(`os cinco consertos em ${onde}`, async ({ page }) => {
    const linhas: string[] = [];
    const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${onde}.txt`, linhas.join('\n')); };
    page.on('pageerror', (e) => diz(`ERRO ${e.message.slice(0, 200)}`));
    await page.setViewportSize({ width, height });
    for (const { nome, situacao, escuro = false, url, fazer, alvo } of CASOS) {
      try {
        estado(situacao);
        const antes = notas();
        await page.goto(`/_visreg-login/${DONA}?to=/fiscal`);
        const cookies = page.getByRole('button', { name: 'Só essenciais' });
        if (await cookies.waitFor({ timeout: 2500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
        await page.evaluate((e) => localStorage.setItem('oi.theme', e ? 'dark' : 'light'), escuro);
        await page.goto(url());
        await fazer(page, async (s) => { await page.waitForTimeout(500); await page.screenshot({ path: `${PASTA}/${onde}-${nome.slice(0, 2)}${s}.png` }); });
        const q = page.locator(alvo).first();
        await q.waitFor({ timeout: 30_000 });
        await page.waitForTimeout(1500);
        await q.scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}.png` });
        diz(`${onde} ${nome}: ${page.url().replace(/^https?:\/\/[^/]+/, '')}; notas antes e depois ${antes} ${notas()}; sobra ${await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)}`);
        if (alvo !== 'main') {
          diz(`   texto: ${(await q.innerText()).replace(/\s+/g, ' ').slice(0, 500)}`);
          for (const a of await q.locator('a, button').all()) { const c = await a.boundingBox(); diz(`   botão: ${(await a.innerText()).trim()} ${Math.round(c?.width ?? 0)} x ${Math.round(c?.height ?? 0)} -> ${await a.getAttribute('href')}`); }
        }
      } catch (e) {
        diz(`FALHOU ${onde} ${nome}: ${(e as Error).message.split('\n').slice(0, 4).join(' | ').slice(0, 500)}`);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}-falhou.png` }).catch(() => undefined);
      }
    }
  });
}
