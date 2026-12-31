import { execSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

// Temporário: fotos do Retransmitir recusado na tela Fiscal, com dados fictícios (PreviaFiscalSeeder). Não vai ao main.
const PASTA = 'test-results/fiscal';
const DONA = 98;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0, mode: 'serial' });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const estado = (e: string) => execSync('php artisan db:seed --class=Database\\\\Seeders\\\\PreviaFiscalSeeder --force', { env: { ...process.env, FOTO_ESTADO: e }, stdio: 'pipe' });
const idDa = (numero: number) => execSync(`php artisan tinker --execute="echo 'ID='.DB::table('nfe_emissoes')->where('business_id', 98)->where('numero', ${numero})->value('id');"`).toString().match(/ID=(\d+)/)?.[1] ?? '';

const CASOS: Array<{ nome: string; situacao: string; numero: number; onde: 'lista' | 'painel' | 'linha'; escuro?: boolean }> = [
  { nome: 'r1-sem-certificado', situacao: 'sem-certificado', numero: 501, onde: 'lista' },
  { nome: 'r2-sem-ncm-padrao', situacao: 'sem-ncm', numero: 501, onde: 'lista' },
  { nome: 'r3-cliente-sem-cpf', situacao: 'pronta', numero: 502, onde: 'lista' },
  { nome: 'r4-gaveta-das-notas-fiscais', situacao: 'sem-certificado', numero: 501, onde: 'painel' },
  { nome: 'r5-linha-das-notas-fiscais', situacao: 'pronta', numero: 502, onde: 'linha' },
  { nome: 'r6-escuro-cliente-sem-cpf', situacao: 'pronta', numero: 502, onde: 'lista', escuro: true },
];

for (const [onde, width, height] of [['pc', 1440, 900], ['cel', 390, 844]] as const) {
  test(`retransmitir recusado em ${onde}`, async ({ page }) => {
    const linhas: string[] = [];
    const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${onde}.txt`, linhas.join('\n')); };
    page.on('pageerror', (e) => diz(`ERRO ${e.message.slice(0, 200)}`));
    await page.setViewportSize({ width, height });
    for (const { nome, situacao, numero, onde: caminho, escuro = false } of CASOS) {
      try {
        estado(situacao);
        await page.goto(`/_visreg-login/${DONA}?to=/fiscal`);
        const cookies = page.getByRole('button', { name: 'Só essenciais' });
        if (await cookies.waitFor({ timeout: 2500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
        await page.evaluate((e) => localStorage.setItem('oi.theme', e ? 'dark' : 'light'), escuro);
        await page.goto(caminho === 'lista' ? `/fiscal/nfe?tab=todos&status=rejeitadas&nota=${idDa(numero)}` : '/fiscal');
        if (caminho === 'linha') {
          await page.getByRole('button', { name: `Retransmitir NF-e ${numero}` }).first().click({ timeout: 30_000 });
          await page.getByRole('alertdialog').getByRole('button', { name: 'Retransmitir', exact: true }).click();
        } else {
          if (caminho === 'painel') await page.locator('.fx-table tbody tr', { hasText: String(numero) }).first().click({ timeout: 30_000 });
          await page.getByRole('dialog').getByRole('button', { name: 'Retransmitir', exact: true }).last().click({ timeout: 30_000 });
          await page.waitForTimeout(300);
          if (nome.startsWith('r1-')) await page.screenshot({ path: `${PASTA}/${onde}-r0-pergunta.png` });
          await page.getByRole('button', { name: 'Confirmar retransmissão' }).click();
        }
        const janela = page.locator('[data-contract="fiscal-retransmitir-recusado"]');
        await janela.waitFor({ timeout: 30_000 });
        await page.waitForTimeout(600);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}.png` });
        const b = await janela.boundingBox();
        diz(`${onde} ${nome}: janela ${b ? `${Math.round(b.x)} a ${Math.round(b.x + b.width)} de ${width}, ${Math.round(b.y)} a ${Math.round(b.y + b.height)} de ${height}` : 'sem caixa'}; sobra ${await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)}`);
        diz(`   texto: ${(await janela.innerText()).replace(/\s+/g, ' ')}`);
        for (const a of await janela.locator('a, button').all()) { const c = await a.boundingBox(); diz(`   botão: ${(await a.innerText()).trim()} ${Math.round(c?.width ?? 0)} x ${Math.round(c?.height ?? 0)} -> ${await a.getAttribute('href')}`); }
      } catch (e) {
        diz(`FALHOU ${onde} ${nome}: ${(e as Error).message.split('\n').slice(0, 4).join(' | ').slice(0, 500)}`);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}-falhou.png` }).catch(() => undefined);
      }
    }
  });
}
