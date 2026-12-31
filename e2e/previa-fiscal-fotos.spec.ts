import { execSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';

// Temporário: fotos da prévia da nota na gaveta da lista de vendas, com dados fictícios (PreviaFiscalSeeder). Não vai ao main.
const PASTA = 'test-results/fiscal';
const DONA = 98;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0, mode: 'serial' });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const estado = (e: string) => execSync('php artisan db:seed --class=Database\\\\Seeders\\\\PreviaFiscalSeeder --force', { env: { ...process.env, FOTO_ESTADO: e }, stdio: 'pipe' });
const idDa = (numero: string) => execSync(`php artisan tinker --execute="echo 'ID='.DB::table('transactions')->where('business_id', 98)->where('invoice_no', '${numero}')->value('id');"`).toString().match(/ID=(\d+)/)?.[1] ?? '';

const CASOS: Array<{ nome: string; situacao: string; venda: string; nota: 'NF-e' | 'NFC-e'; escuro?: boolean; v3?: boolean }> = [
  { nome: '1-pode-sair', situacao: 'pronta', venda: 'F-101', nota: 'NF-e' },
  { nome: '1b-pode-sair-nfce', situacao: 'pronta', venda: 'F-101', nota: 'NFC-e' },
  { nome: '2-sem-ncm-padrao', situacao: 'sem-ncm', venda: 'F-101', nota: 'NF-e' },
  { nome: '3-sem-certificado', situacao: 'sem-certificado', venda: 'F-101', nota: 'NF-e' },
  { nome: '4a-agrupada-com-desconto', situacao: 'pronta', venda: 'F-102', nota: 'NF-e' },
  { nome: '4b-agrupada-com-desconto', situacao: 'pronta', venda: 'F-103', nota: 'NF-e' },
  { nome: '5-escuro-sem-certificado', situacao: 'sem-certificado', venda: 'F-101', nota: 'NF-e', escuro: true },
  { nome: '6-a-prazo-com-vencimentos', situacao: 'pronta', venda: 'F-104', nota: 'NF-e' },
  { nome: '7-cliente-sem-cpf', situacao: 'pronta', venda: 'F-105', nota: 'NF-e' },
  { nome: 'v3-1-tudo-certo', situacao: 'pronta', venda: 'F-101', nota: 'NF-e', v3: true },
  { nome: 'v3-2-faltam-dois', situacao: 'sem-ncm-nem-certificado', venda: 'F-101', nota: 'NF-e', v3: true },
  { nome: 'v3-3-cliente-sem-cpf', situacao: 'pronta', venda: 'F-105', nota: 'NF-e', v3: true },
  { nome: 'v3-4-escuro-faltam-dois', situacao: 'sem-ncm-nem-certificado', venda: 'F-101', nota: 'NF-e', v3: true, escuro: true },
];

for (const [onde, width, height] of [['pc', 1440, 900], ['cel', 390, 844]] as const) {
  test(`prévia da nota em ${onde}`, async ({ page }) => {
    const linhas: string[] = [];
    const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${onde}${process.env.FOTO_V3 ? '-v3' : ''}.txt`, linhas.join('\n')); };
    // Ninguém emite nas fotos: o pedido de emissão nem sai do navegador.
    await page.route('**/transactions/*/emitir', (r) => r.abort());
    page.on('pageerror', (e) => diz(`ERRO ${e.message.slice(0, 200)}`));
    await page.setViewportSize({ width, height });
    for (const { nome, situacao, venda, nota, escuro = false, v3 = false } of CASOS) {
      if (v3 !== (process.env.FOTO_V3 === '1')) continue;
      try {
        estado(situacao);
        await page.goto(`/_visreg-login/${DONA}?to=/sells`);
        // O aviso de cookies sai antes de a gaveta abrir: depois ele fica atrás dela.
        const cookies = page.getByRole('button', { name: 'Só essenciais' });
        if (await cookies.waitFor({ timeout: 2500 }).then(() => true, () => false)) { await cookies.click(); await expect(cookies).toBeHidden(); }
        await page.evaluate((e) => localStorage.setItem('oi.theme', e ? 'dark' : 'light'), escuro);
        await page.goto(`/sells?open=${idDa(venda)}&aba=fiscal`);
        const emitir = page.getByRole('button', { name: `Emitir ${nota}`, exact: true });
        await emitir.waitFor({ timeout: 30_000 });
        await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => undefined);
        if (v3) {
          const lista = page.locator('[data-contract="sale-faturar-checklist"]');
          await lista.waitFor({ timeout: 20_000 });
          diz(`${onde} ${nome}: ${(await lista.locator('xpath=..').innerText()).replace(/\s+/g, ' ')}`);
        }
        const baixos = await page.getByRole('dialog').getByRole('button').evaluateAll((bs) => bs.map((b) => [(b.textContent || b.getAttribute('aria-label') || '').trim(), Math.round(b.getBoundingClientRect().height)] as const).filter(([, h]) => h > 0 && h < 44).map(([t, h]) => `${t}=${h}`));
        if (nome.startsWith('1-') && onde === 'cel') diz(`botões com menos de 44 px: ${baixos.join(', ') || 'nenhum'}`);
        if (nome.startsWith('1-') || v3) { await page.waitForTimeout(500); await page.screenshot({ path: `${PASTA}/${onde}-${v3 ? nome : '0'}-antes-de-tocar.png` }); }
        await emitir.click();
        const quadro = page.locator('[data-contract="fiscal-previa"]');
        await expect(quadro.getByText('Montando a prévia…')).toHaveCount(0, { timeout: 30_000 });
        await page.waitForTimeout(600);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}-como-abre.png` });
        const confirmar = quadro.getByRole('button', { name: 'Confirmar e emitir' });
        const b = await quadro.boundingBox(); const c = await confirmar.boundingBox();
        diz(`${onde} ${nome}: quadro ${b ? `${Math.round(b.y)} a ${Math.round(b.y + b.height)} de ${height}` : 'sem caixa'}; confirmar ${c && c.y + c.height <= height ? 'visível' : 'FORA'} e ${await confirmar.isEnabled() ? 'ligado' : 'desligado'}; sobra ${await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)}`);
        diz(`   texto: ${(await quadro.innerText()).replace(/\s+/g, ' ')}`);
        for (const a of await quadro.getByRole('link').all()) diz(`   botão: ${await a.innerText()} -> ${await a.getAttribute('href')}`);
        await confirmar.scrollIntoViewIfNeeded(); await page.waitForTimeout(300);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}.png` });
      } catch (e) {
        diz(`FALHOU ${onde} ${nome}: ${(e as Error).message.split('\n').slice(0, 4).join(' | ').slice(0, 500)}`);
        await page.screenshot({ path: `${PASTA}/${onde}-${nome}-falhou.png` }).catch(() => undefined);
      }
    }
  });
}
