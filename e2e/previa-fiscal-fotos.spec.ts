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
const cliente = (n: string) => execSync(`php artisan tinker --execute="echo 'ID='.DB::table('contacts')->where('business_id', 98)->where('contact_id', '${n}')->value('id');"`).toString().match(/ID=(\d+)/)?.[1] ?? '';
const EMPRESA = { cnpj: '11222333000181', razao_social: 'EMPRESA FICTICIA LTDA', nome_fantasia: 'FICTICIA', logradouro: 'RUA D', numero: '5', bairro: 'VILA NOVA', municipio: 'TUBARAO', uf: 'SC', cep: '88701000', cnaes: [] }; // pii-allowlist (documento fictício)
const emitir = async (p: Page) => { await p.getByRole('button', { name: 'Emitir NF-e', exact: true }).first().click({ timeout: 30_000 }); };
const abrirCadastro = async (p: Page, foto: (s: string) => Promise<void>) => {
  await emitir(p);
  const botao = p.getByRole('link', { name: 'Abrir o cadastro do cliente' }).first();
  await botao.waitFor({ timeout: 30_000 });
  await botao.scrollIntoViewIfNeeded();
  await foto('a-recusa');
  const [nova] = await Promise.all([p.context().waitForEvent('page', { timeout: 4000 }).catch(() => null), botao.click()]);
  if (nova) { await p.goto(nova.url()); await nova.close(); }
};
const CASOS: Caso[] = [
  { nome: 'b1-novo-cliente-pelo-cnpj', situacao: 'pronta', url: () => '/contacts/create?type=customer', alvo: 'input[aria-label="Bairro"]',
    fazer: async (p, foto) => {
      await p.route('**/contacts/lookup/cnpj/**', (r) => r.fulfill({ json: { success: true, data: EMPRESA } }));
      await p.getByText('Jurídica').first().click({ timeout: 30_000 }).catch(() => undefined);
      await p.getByPlaceholder('00.000.000/0000-00').first().fill('11222333000181').catch(() => undefined); // pii-allowlist (documento fictício)
      await foto('a-topo');
      await p.locator('button[title*="BrasilAPI"]').first().click({ timeout: 8000 }).catch(() => undefined);
      await p.waitForTimeout(1500);
    } },
  { nome: 'b2-editar-cliente', situacao: 'pronta', url: () => `/contacts/${cliente('CLI-0101')}/edit`, alvo: 'input[aria-label="Bairro"]', fazer: async () => undefined },
  { nome: 'b3-botao-abre-no-bairro', situacao: 'pronta', url: () => `/sells?open=${venda('F-109')}&aba=fiscal`, alvo: '#ed-bairro', fazer: abrirCadastro },
  { nome: 'b4-botao-abre-na-rua', situacao: 'pronta', url: () => `/sells?open=${venda('F-106')}&aba=fiscal`, alvo: '#ed-endereco', fazer: abrirCadastro },
  { nome: 'b5-escuro-botao-abre-no-bairro', situacao: 'pronta', escuro: true, url: () => `/sells?open=${venda('F-109')}&aba=fiscal`, alvo: '#ed-bairro', fazer: abrirCadastro },
  { nome: 'b6-planilha', situacao: 'pronta', url: () => '/contacts/import', alvo: 'main', fazer: async () => undefined },
  { nome: 'b7-delphi-editar', situacao: 'pronta', url: () => `/contacts/${cliente('CLI-0110')}/edit`, alvo: 'input[aria-label="Bairro"]', fazer: async () => undefined },
  { nome: 'b8-delphi-ficha', situacao: 'pronta', url: () => `/contacts/${cliente('CLI-0110')}?tab=endereco`, alvo: '[data-testid="endereco-principal"]', fazer: async () => undefined },
  { nome: 'b9-delphi-previa', situacao: 'pronta', url: () => `/sells?open=${venda('F-110')}&aba=fiscal`, alvo: '[data-contract="fiscal-previa"]', fazer: emitir },
];

for (const [onde, width, height] of [['pc', 1440, 900], ['cel', 390, 844]] as const) {
  test(`o bairro em ${onde}`, async ({ page }) => {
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
        await q.scrollIntoViewIfNeeded({ timeout: 10_000 });
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}.png` });
        diz(`${onde} ${nome}: ${page.url().replace(/^https?:\/\/[^/]+/, '')}; notas antes e depois ${antes} ${notas()}; sobra ${await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)}`);
        diz(`   em foco: ${await page.evaluate(() => document.activeElement?.id ?? '')}; bairro: ${await page.locator('input[aria-label="Bairro"]').first().inputValue({ timeout: 500 }).catch(() => '-')}`);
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
