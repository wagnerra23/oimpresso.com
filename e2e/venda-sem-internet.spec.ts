import { test, expect, type BrowserContext, type Page } from '@playwright/test';
import { foto } from './foto';
import { redeQueCai } from './rede-que-cai';

// UC-VLOJ-813 · a internet cai com a venda montada: a venda fica guardada, a tela abre de novo ainda sem rede com ela lá, e
// quando a rede volta entra UMA venda, com a hora em que foi feita, baixando o estoque e entrando no caixa uma vez só.
// Contrato: memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md.
//
// Nada é simulado do lado do servidor: tela, rota e banco são os de verdade. A rede é cortada de verdade (rede-que-cai.ts),
// e o relógio do NAVEGADOR anda 7 minutos enquanto ela está fora, para a hora da venda ser diferente da hora do envio.
//
// Loja fictícia 88 (VisregVendaSemInternetSeeder). CONTA À MÃO: 10 blusas de 80,00 e caixa aberto com 100,00.
// Vendo 1 em dinheiro → 1 venda de 80,00, saldo 9, uma linha de venda no turno, esperado 180,00.
// Depois vendo mais 1, já com internet, na tela que abriu da cópia do dia anterior → 2 vendas, saldo 8, esperado 260,00, com a data de hoje.

const PASTA = 'test-results/vendas-grade/sem-internet';
const FILA = 'oimpresso.sells.fila.88.88001';
const ESPERA_MIN = 7;
const rede = redeQueCai(8188, process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8000');

test.use({ storageState: { cookies: [], origins: [] }, timezoneId: 'America/Sao_Paulo', baseURL: rede.endereco });
// Nova tentativa não acha a loja zerada: uma vez só, para a conta valer.
test.describe.configure({ retries: 0 });
test.beforeAll(() => rede.voltar());
test.afterAll(() => rede.cair());

/** O cabo sai da tomada: nada chega ao servidor, e o navegador fica sabendo. */
const semRede = async (context: BrowserContext) => { await rede.cair(); await context.setOffline(true); };
const comRede = async (context: BrowserContext) => { await rede.voltar(); await context.setOffline(false); };

const painel = (page: Page) => page.getByTestId('fila-sem-internet');
const saldoNaBusca = async (page: Page) => {
  await page.getByPlaceholder(/Buscar por nome, SKU/i).fill('Blusa Offline');
  return page.getByRole('option', { name: /Blusa Offline/ }).first();
};

test('UC-VLOJ-813 · a internet cai no meio da venda: guarda, abre de novo sem rede e entra uma vez só ao voltar', async ({ context }) => {
  test.setTimeout(150_000);
  const page = await context.newPage();
  const erros: string[] = [];
  // Pedido que falha porque a rede está cortada é o que se espera aqui; erro de código, não.
  context.on('weberror', (e) => { if (!/Failed to fetch|Network ?Error|ERR_INTERNET_DISCONNECTED|ERR_CONNECTION_REFUSED/i.test(e.error().message)) erros.push(e.error().message); });
  await page.clock.install();

  await page.goto(`/_visreg-login/88001?to=${encodeURIComponent('/sells/create')}`);
  await expect(page.getByRole('heading', { name: 'Adicionar venda' })).toBeVisible({ timeout: 20_000 });
  // Com internet, o navegador guarda a tela. É o que deixa abrir de novo com a rede fora.
  await expect.poll(() => page.evaluate(async () => {
    await navigator.serviceWorker.ready;
    const copia = await caches.open('oimpresso-venda-88-88001');
    return (await copia.match('/sells/create')) !== undefined;
  }), { timeout: 60_000, message: 'a tela não ficou guardada' }).toBe(true);

  // 1 · a venda montada, ainda com internet.
  const peca = await saldoNaBusca(page);
  await expect(peca).toContainText(/\b10\b.*em estoque/);
  await peca.click();
  await page.getByRole('button', { name: 'Restante em Dinheiro' }).click();
  await expect(page.getByLabel('Valor do pagamento 1')).toHaveValue('80,00');
  await foto(page, `${PASTA}/1-venda-montada.png`);

  // 2 · a rede cai e a venda é salva: fica guardada, e a tela diz quantas esperam.
  await semRede(context);
  await expect(painel(page).getByRole('alert')).toContainText('Sem internet');
  const vendidaEm = Date.now();
  await page.getByRole('button', { name: 'Salvar venda' }).click();
  await expect(painel(page)).toContainText('1 venda esperando para enviar');
  await expect(painel(page)).toContainText('Consumidor final · 1 peça');
  await foto(page, `${PASTA}/2-guardada-sem-internet.png`);

  // 3 · fecha e abre de novo, ainda sem rede: a tela abre e a venda continua lá.
  await page.close();
  const outra = await context.newPage();
  await outra.goto('/sells/create');
  await expect(outra.getByRole('heading', { name: 'Adicionar venda' })).toBeVisible({ timeout: 20_000 });
  const veio = await outra.evaluate(() => ({ copia: document.querySelector('meta[name="oimpresso-copia"]') !== null, guardiao: navigator.serviceWorker.controller?.scriptURL ?? null, inicio: document.head.innerHTML.slice(0, 120) }));
  expect(veio.copia, `a tela tem de vir da cópia: ${JSON.stringify(veio)}`).toBe(true);
  await expect(outra.getByRole('region', { name: 'Aviso de cookies' }), 'sem servidor não dá para responder, e ele cobriria "Salvar venda"').toHaveCount(0);
  await expect(painel(outra)).toContainText('1 venda esperando para enviar');
  await outra.clock.fastForward(ESPERA_MIN * 60_000);
  await expect(painel(outra).getByRole('alert')).toContainText('Sem internet');
  await foto(outra, `${PASTA}/3-aberta-de-novo-sem-internet.png`);
  const guardada = await outra.evaluate((k) => localStorage.getItem(k), FILA);
  expect(JSON.parse(guardada ?? '[]')).toHaveLength(1);

  // 4 · a rede volta: envia sozinha.
  await comRede(context);
  await expect(painel(outra)).toContainText('1 venda enviada.', { timeout: 30_000 });
  await foto(outra, `${PASTA}/4-enviada.png`);

  // 5 · sincroniza de novo a MESMA venda, como quando a resposta do servidor se perde e ela continua na fila.
  await outra.evaluate(([k, v]) => localStorage.setItem(k!, v!), [FILA, guardada!]);
  await outra.goto('/sells/create');
  await expect(painel(outra)).toContainText('1 venda enviada.', { timeout: 30_000 });
  expect(JSON.parse((await outra.evaluate((k) => localStorage.getItem(k), FILA)) ?? '[]')).toHaveLength(0);
  await foto(outra, `${PASTA}/5-enviada-de-novo.png`);

  // O estoque baixou uma vez.
  await expect(await saldoNaBusca(outra)).toContainText(/\b9\b.*em estoque/);
  await foto(outra, `${PASTA}/6-estoque.png`);

  // Uma venda só, com a hora em que foi feita (7 minutos antes do envio), e não a do envio.
  const lista = (await (await outra.request.get('/sells-list-json?limit=50', { headers: { Accept: 'application/json' } })).json()) as { totals: { count: number; sum_final_total: number }; data: Array<{ transaction_date: string }> };
  expect([lista.totals.count, lista.totals.sum_final_total]).toEqual([1, 80]);
  const gravada = Date.parse(`${lista.data[0]!.transaction_date.replace(' ', 'T')}-03:00`);
  expect(Math.abs(gravada - (vendidaEm - ESPERA_MIN * 60_000)), `gravada ${lista.data[0]!.transaction_date}`).toBeLessThan(60_000);
  await outra.goto('/sells');
  await expect(outra.getByText('Consumidor final').first()).toBeVisible({ timeout: 20_000 });
  await foto(outra, `${PASTA}/7-uma-venda-na-lista.png`);

  // O dinheiro entrou uma vez no turno: 100,00 de troco + 80,00.
  await outra.goto('/vendas/caixa');
  await expect(outra.getByRole('row', { name: /^Esperado em dinheiro/ })).toContainText('180,00', { timeout: 20_000 });
  await expect(outra.getByRole('table', { name: 'Lançamentos do turno' }).getByRole('row', { name: /Venda Dinheiro/ })).toHaveCount(1);
  await foto(outra, `${PASTA}/8-caixa.png`);

  // 6 · a tela que abriu da cópia do DIA ANTERIOR, com a rede de volta: a venda com internet entra com a data de agora.
  // A cópia envelhece aqui trocando só a data que ela traz; o resto, e o servidor, são os de verdade.
  const envelheceu = await outra.evaluate(async () => {
    const copia = await caches.open('oimpresso-venda-88-88001');
    const r = (await copia.match('/sells/create'))!;
    const html = await r.text();
    const ontem = new Date(Date.now() - 24 * 60 * 60 * 1000);
    const dd = String(ontem.getDate()).padStart(2, '0'); const mm = String(ontem.getMonth() + 1).padStart(2, '0');
    const velho = html.replace(/(defaultDatetime(?:&quot;|"):(?:&quot;|"))\d{2}(\\?\/)\d{2}(\\?\/)\d{4}/, (_t, a: string, b: string, c: string) => `${a}${dd}${b}${mm}${c}${ontem.getFullYear()}`);
    await copia.put('/sells/create', new Response(velho, { headers: r.headers }));
    return velho !== html;
  });
  expect(envelheceu, 'a cópia não traz a data que o teste envelhece').toBe(true);
  await semRede(context);
  await outra.goto('/sells/create');
  await expect(outra.getByRole('heading', { name: 'Adicionar venda' })).toBeVisible({ timeout: 20_000 });
  await comRede(context);
  await expect(painel(outra)).toHaveCount(0, { timeout: 20_000 });
  await (await saldoNaBusca(outra)).click();
  await outra.getByRole('button', { name: 'Restante em Dinheiro' }).click();
  await foto(outra, `${PASTA}/9-copia-de-ontem-com-internet.png`);
  const comInternetEm = Date.now();
  await outra.getByRole('button', { name: 'Salvar venda' }).click();
  await expect(outra).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
  const depois = (await (await outra.request.get('/sells-list-json?limit=50', { headers: { Accept: 'application/json' } })).json()) as typeof lista;
  expect([depois.totals.count, depois.totals.sum_final_total]).toEqual([2, 160]);
  const datas = depois.data.map((v) => Date.parse(`${v.transaction_date.replace(' ', 'T')}-03:00`));
  expect(Math.abs(Math.max(...datas) - comInternetEm), `gravadas ${depois.data.map((v) => v.transaction_date).join(', ')}`).toBeLessThan(60_000);
  await outra.goto('/vendas/caixa');
  await expect(outra.getByRole('row', { name: /^Esperado em dinheiro/ })).toContainText('260,00', { timeout: 20_000 });
  await foto(outra, `${PASTA}/10-caixa-com-as-duas.png`);

  // Saiu do sistema: a tela guardada some, e com a rede fora não abre mais neste computador.
  await outra.goto('/logout');
  await expect(outra).toHaveURL(/\/login/);
  await expect.poll(() => outra.evaluate(async () => (await caches.keys()).filter((n) => n.startsWith('oimpresso-venda-')))).toEqual([]);
  await semRede(context);
  await expect(outra.goto('/sells/create')).rejects.toThrow(/ERR_INTERNET_DISCONNECTED|ERR_CONNECTION_REFUSED|ERR_FAILED/);
  await comRede(context);

  expect(erros, 'erro de JavaScript na tela').toEqual([]);
});
