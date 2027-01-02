import { mkdirSync, writeFileSync } from 'node:fs';
import { test, expect, type Page } from '@playwright/test';
import { foto as inteira } from './foto';

// Temporário: fotos do pacote telas da devolução e da lista, com dados fictícios (PreviaVendaSeeder). Não vai ao main.
const PASTA = 'test-results/centavos';
const DONA = 98; const SUPORTE = 98052;
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.describe.configure({ retries: 0 });
test.setTimeout(600_000);
test.beforeAll(() => mkdirSync(PASTA, { recursive: true }));

const linhas: string[] = [];
const diz = (t: string) => { linhas.push(t); console.log(t); writeFileSync(`${PASTA}/medidas-${process.env.TEST_PARALLEL_INDEX ?? 0}.txt`, linhas.join('\n')); };

for (const [larg, alt] of [[1366, 768], [390, 844]] as const) {
  test(`centavos em ${larg}`, async ({ page }) => {
    const grande = larg === 1366;
    page.setDefaultTimeout(12_000); page.setDefaultNavigationTimeout(60_000);
    await page.setViewportSize({ width: larg, height: alt });
    const semCookies = async () => { const c = page.getByRole('button', { name: 'Só essenciais' }); if (await c.isVisible().catch(() => false)) { await c.click(); await c.waitFor({ state: 'hidden' }).catch(() => undefined); } };
    const vai = async (url: string) => { const r = await page.goto(url); await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => undefined); await semCookies(); diz(`TELA ${larg} ${new URL(page.url()).pathname}${new URL(page.url()).search} ${r?.status()}`); };
    const abrir = (quem: number, rota: string) => vai(`/_visreg-login/${quem}?to=${encodeURIComponent(rota)}`);
    const tira = async (nome: string) => { await page.waitForTimeout(600); await page.screenshot({ path: `${PASTA}/${larg}-${nome}.png` }); const s = await page.evaluate(() => { const m = document.querySelector('.main-body'); return [document.documentElement.scrollWidth - window.innerWidth, m ? m.scrollWidth - m.clientWidth : 0]; }); diz(`SOBRA ${larg} ${nome}: página ${s[0]}, corpo ${s[1]}`); };
    const tenta = async (nome: string, f: () => Promise<unknown>) => { await f().catch(async (e: Error) => { if (page.isClosed()) throw e; diz(`FALHOU ${larg} ${nome}: ${e.message.split('\n').slice(0, 3).join(' | ').slice(0, 400)}`); await tira(`falhou-${nome}`); }); };
    const janela = () => page.getByRole('dialog');
    const lancar = async (sku: string, nome: RegExp, [p, a, l]: string[], desconto?: string) => {
      await page.getByLabel('Buscar produto').fill(sku);
      await page.getByRole('listbox', { name: 'Produtos encontrados' }).getByText(nome).first().click({ timeout: 15_000 });
      await janela().getByLabel('Peças').fill(p!); await janela().getByLabel('Altura').fill(a!); await janela().getByLabel('Largura').fill(l!);
      if (desconto) { await janela().getByLabel('Desconto', { exact: true }).fill(desconto); await page.keyboard.press('Tab'); }
      await page.waitForTimeout(700);
      await janela().getByRole('button', { name: 'Adicionar à venda' }).click(); await expect(janela()).toBeHidden({ timeout: 15_000 });
    };
    const cliente = async (comFoto = false) => {
      if (grande) await page.keyboard.press('F2'); else await page.getByRole('button', { name: /Consultar cadastro/ }).click();
      await page.getByPlaceholder(/Buscar por nome, CNPJ/).fill('111.444');
      const escolher = page.getByRole('button', { name: /Escolher Padaria Fictícia/ }); await escolher.waitFor({ timeout: 15_000 });
      if (comFoto) await tira('02-consulta-de-clientes');
      await escolher.click();
    };
    const finalizar = async () => { await page.getByRole('button', { name: 'Finalizar venda' }).click(); await expect(page.getByRole('link', { name: 'Abrir a venda' })).toBeVisible({ timeout: 30_000 }); return ((await page.getByRole('link', { name: 'Abrir a venda' }).getAttribute('href')) ?? '').split('/').pop() ?? ''; };
    const LONA = ['3', '0,73', '2,37'];
    let parcelada = '';

    await tenta('venda', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(true);
      await lancar('LONA-440', /Lona 440 g/, LONA, '10,00'); await lancar('ADES-01', /Adesivo vinil/, ['2', '0,50', '1,00']);
      await tira('01-venda-nova-com-itens'); await inteira(page, `${PASTA}/${larg}-01-inteira.png`);
      await page.getByRole('button', { name: 'Parcelar…' }).click(); await page.getByRole('button', { name: 'Gerar parcelas' }).click(); await page.waitForTimeout(400);
      await page.getByRole('button', { name: 'Confirmar parcelas' }).click(); await page.waitForTimeout(400);
      parcelada = await finalizar(); await tira('01b-gravada');
    });
    await tenta('gaveta', async () => { await abrir(DONA, `/sells?open=${parcelada}`); await janela().getByText('Lona 440 g impressa').first().waitFor(); await tira('03-gaveta-com-desconto-no-item'); });
    await tenta('parcelas', async () => {
      await abrir(DONA, `/sells/${parcelada}`); const p = page.getByTestId('parcelas-abertas'); await p.waitFor(); await p.scrollIntoViewIfNeeded(); await tira('04-ver-a-venda-parcelas');
      await inteira(page, `${PASTA}/${larg}-04-inteira.png`);
    });
    await tenta('resumo', async () => {
      await abrir(DONA, `/sells?open=${parcelada}`); await janela().getByRole('button', { name: 'Mais ações da venda' }).click(); await page.getByRole('menuitem', { name: 'Resumo em A4' }).click();
      await page.locator('.vd-transcript-bd .vd-transcript-page').first().waitFor(); await tira('08-resumo');
      const t = await page.evaluate(() => { const g = document.querySelector('.vd-tr-grid')!.getBoundingClientRect(); const b = document.querySelector('.vd-tr-total')!.getBoundingClientRect(); return `${Math.round(b.right)} de ${Math.round(g.right)}`; }); diz(`RESUMO ${larg} total: ${t}`);
    });
    await tenta('devolucao', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('LONA-440', /Lona 440 g/, LONA);
      await page.getByRole('button', { name: 'Parcelar…' }).click(); await page.getByRole('button', { name: 'Gerar parcelas' }).click(); await page.getByRole('button', { name: 'Confirmar parcelas' }).click(); await page.waitForTimeout(400);
      const id = await finalizar();
      await abrir(DONA, `/vendas/devolucoes/venda/${id}`);
      const campo = async (nome: RegExp, opcao: string | RegExp) => { await page.getByLabel(nome).first().click(); await page.getByRole('option', { name: opcao }).first().click(); };
      await campo(/^Resolução de Lona/, /^Devolver/); await page.getByLabel(/^Quantidade de Lona .* que volta agora/).fill('1,73');
      await page.getByLabel(/^Causa de Lona/).scrollIntoViewIfNeeded(); await tira('06-falta-a-causa'); await page.locator('[data-contract="itens"]').evaluate((e) => e.scrollIntoView({ block: 'start' })); await tira('06c-itens'); await page.locator('#fin-abater').scrollIntoViewIfNeeded(); await page.locator('[data-contract="previa-financeira"]').evaluate((e) => e.scrollIntoView({ block: 'start' })); await tira('06d-financeiro'); await inteira(page, `${PASTA}/${larg}-06-inteira.png`);
      await campo(/^Motivo de Lona/, /Defeito/); await campo(/^Causa de Lona/, /Produção/);
      await page.locator('#fin-abater').click({ timeout: 15_000 }); await page.waitForTimeout(800);
      const aqui = page.getByLabel('A mercadoria já está aqui'); if (await aqui.isVisible().catch(() => false) && !(await aqui.isChecked().catch(() => true))) await aqui.click();
      await page.locator('[data-contract="concluir"]').click(); await page.waitForTimeout(3000); await tira('06b-devolvida');
      await abrir(DONA, `/sells/${id}`); await page.getByText(/devolução abateu|devolução abatida/i).first().scrollIntoViewIfNeeded(); await tira('05-ver-a-venda-devolucao-abatida'); await inteira(page, `${PASTA}/${larg}-05-inteira.png`);
    });
    await tenta('lista', async () => {
      await abrir(DONA, '/sells/create-v3'); await cliente(); await lancar('LONA-440', /Lona 440 g/, LONA); await page.getByRole('checkbox', { name: 'Bonificação' }).click(); await finalizar();
      await abrir(DONA, '/sells'); await page.getByText('Sem cobrança').first().waitFor(); await tira('07-lista-bonificacao-e-m2'); await page.locator('.vd-aplus-table').evaluate((e) => e.scrollIntoView({ block: 'start' })); await tira('07b-lista-rolada');
      const mede = async (l: number) => { await page.setViewportSize({ width: l, height: alt }); await page.waitForTimeout(500); const m = await page.evaluate(() => { const w = document.querySelector('.os-table-wrap')!; const n = [...document.querySelectorAll('.vd-client-name')].map((e) => `${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`); const c = [...document.querySelectorAll('.vd-aplus-table thead th')].map((e) => Math.round(e.getBoundingClientRect().width)); return `sobra ${w.scrollWidth - w.clientWidth}; nomes ${n.slice(0, 3)}; colunas ${c}`; }); diz(`LISTA ${l}: ${m}`); };
      for (const l of grande ? [1280, 1440, 1920, 1366] : [360, 430, 390]) await mede(l);
      if (!grande) for (const l of [360, 390]) {
        await page.setViewportSize({ width: l, height: alt });
        await page.getByText('UX-VENDA-T26').first().evaluate((e) => e.closest('tr')!.previousElementSibling!.scrollIntoView({ block: 'center' })); await tira(`07d-numero-comprido-${l}`);
        // Linha 1 do cartão: centro do total e do menu, na tela como está e com número e total trocados só na medida.
        const m = await page.evaluate(() => { const linha = (tr: Element) => { const c = (q: string) => { const b = tr.querySelector(q)!.getBoundingClientRect(); return Math.round(b.top + b.height / 2); }; return c('.vd-total') - c('[aria-label="Ações da venda"]'); };
          const trs = [...document.querySelectorAll('.vd-aplus-table tbody tr')]; const real = trs.map(linha).join(','); const tr = trs[0]!; const id = [...tr.querySelector('.vd-id')!.childNodes].filter((n) => n.nodeType === 3).pop()!; const tot = tr.querySelector('.vd-total')!.firstChild!; const [a, b] = [id.textContent, tot.textContent]; const sim: string[] = [];
          for (const [n, t] of [['2026-0001', 'R$ 1.000,00'], ['2026-0001', 'R$ 123.456,78'], ['UX-VENDA-T26-2026', 'R$ 1.234.567,89']]) { id.textContent = n!; tot.textContent = t!; sim.push(`${n} ${t}: ${linha(tr)}, altura ${Math.round(tr.getBoundingClientRect().height)}`); } id.textContent = a; tot.textContent = b; return `distância entre total e menu, por linha: ${real}; simulado ${sim.join(' | ')}`; }); diz(`CARTAO ${l}: ${m}`);
      }
      await page.getByRole('button', { name: 'Financeira', exact: true }).first().click(); await page.waitForTimeout(600); await page.locator('.vd-aplus-table').evaluate((e) => e.scrollIntoView({ block: 'start' })); await tira('07c-lista-financeira'); await mede(larg); await page.getByRole('button', { name: 'Operacional', exact: true }).first().click(); await page.waitForTimeout(400); await page.evaluate(() => document.querySelector('.main-body')?.scrollTo(0, 0)); await inteira(page, `${PASTA}/${larg}-07-inteira.png`);
    });
    await tenta('faixa', async () => {
      await abrir(SUPORTE, '/sells'); await vai(`/sign-in-as-user/${DONA}?save_current=true&motivo=Foto`); await vai(`/sells?open=${parcelada}`);
      await page.locator('[role=alert][aria-label^="Voltar para"]').waitFor(); await janela().getByText('Lona 440 g impressa').first().waitFor(); await tira('09-gaveta-com-faixa-de-suporte');
      const m = await page.evaluate(() => { const f = document.querySelector('[role=alert][aria-label^="Voltar para"]')!.getBoundingClientRect(); const g = document.querySelector('[data-slot="sheet-content"]')!.getBoundingClientRect(); return `faixa até ${Math.round(f.bottom)}, gaveta de ${Math.round(g.top)} a ${Math.round(g.bottom)} de ${window.innerHeight}`; }); diz(`FAIXA ${larg}: ${m}`);
    });
  });
}
