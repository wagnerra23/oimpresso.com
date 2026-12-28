import { test, expect, type Locator, type Page } from '@playwright/test';
import { apareceu, banco, brl, entrar, finalizar } from './comum';
import { Medidor } from './medidor';

// @covers-us US-REPA-007
// JORNADAS DE SERVIÇO (T27 e T28): da OS pronta até o dinheiro a receber, no tenant fictício 98.
// Fixture: VisregJornadaServicosSeeder (OS de caminhão com peça e mão de obra; OS de aparelho entregue).
// Nada é emitido nem enviado: sem boleto, PIX, mensagem ou nota.
//
// Metas (escritas antes da 1ª medição, do caminho mais curto que o contrato já promete):
//  T27 = 4: abrir o card no quadro (Board.casos.md) · "Concluir serviço" (UC-OSH-26) · confirmar, porque
//    a ação é crítica (is_critical no FSM) · ir ao título que a conclusão gerou (UC-OSH-09).
//  T28 = 5: aba Concluídas (UC-JSIDX) · abrir a OS · ir ao título dela · "Recebi" · confirmar (baixa da T2/T20).

test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.setTimeout(240_000);

/** VisregJornadaServicosSeeder::USER_ATENDENTE — vê as OS, não fatura e não abre o Financeiro. */
const USER_ATENDENTE = 98031;

type Os = { id: number; transaction_id: number | null };
type Venda = { id: number; final_total: string; contact_id: number | null; payment_status: string };
type Titulo = { id: number; numero: string; status: string; cliente_id: number | null; valor_total: string; valor_aberto: string };

const osOficina = (placa: string) => banco<Os>(
  `DB::table('service_orders')->where('business_id', 98)->where('vehicle_id', DB::table('vehicles')->where('business_id', 98)->where('plate', '${placa}')->value('id'))->select('id', 'transaction_id')->first()`,
);
const osReparo = (serie: string) => banco<{ id: number; contact_id: number }>(
  `DB::table('repair_job_sheets')->where('business_id', 98)->where('serial_no', '${serie}')->select('id', 'contact_id')->first()`,
);
const vendasDaOs = (ref: string) => banco<Venda[]>(
  `DB::table('transactions')->where('business_id', 98)->where('os_ref', '${ref}')->select('id', 'final_total', 'contact_id', 'payment_status')->get()`,
);
const titulosDaVenda = (id: number) => banco<Titulo[]>(
  `DB::table('fin_titulos')->where('business_id', 98)->where('origem', 'venda')->where('origem_id', ${id})->select('id', 'numero', 'status', 'cliente_id', 'valor_total', 'valor_aberto')->get()`,
);
const contato = (codigo: string) => banco<number>(`DB::table('contacts')->where('business_id', 98)->where('contact_id', '${codigo}')->value('id')`);
const saldoPeca = () => Number(banco<string>(
  `DB::table('variation_location_details')->whereIn('product_id', DB::table('products')->where('business_id', 98)->where('sku', 'UX-0031')->pluck('id'))->value('qty_available')`,
));

/** POST/GET com a sessão da página (o que alguém faria por fora do botão). Devolve o status HTTP. */
async function chamar(page: Page, metodo: 'GET' | 'POST', url: string, corpo: unknown = {}): Promise<number> {
  // Fora da página: a recusa esperada não vira erro de console contado contra a tela.
  const csrf = (await page.locator('meta[name="csrf-token"]').first().getAttribute('content')) ?? '';
  const r = await page.request.fetch(url, {
    method: metodo,
    maxRedirects: 0,
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    ...(metodo === 'POST' ? { data: corpo as object } : {}),
  });
  return r.status();
}

const cardDaPlaca = (page: Page, placa: string) => page.getByRole('button').filter({ hasText: new RegExp(placa, 'i') }).first();

/** Valor da linha do Financeiro (a tela escreve "+660,00", sem R$). */
const valorDaLinha = async (linha: Locator) => brl(((await linha.innerText()).match(/[\d.]+,\d{2}/) ?? [''])[0]);

/** Do registro da OS ao título no Financeiro: pelo atalho da tela ou, sem ele, pela lista geral. */
async function irAoTitulo(m: Medidor, page: Page, escopo: Locator, cliente: string, quem: string): Promise<Locator> {
  const atalho = escopo.getByRole('link', { name: /título|financeiro|receber/i }).first();
  const linha = page.getByRole('row').filter({ hasText: cliente }).first();
  if (await apareceu(atalho, 8_000)) {
    await m.clicar(atalho);
    await expect(page).toHaveURL(/\/financeiro\//, { timeout: 20_000 });
    await m.conferirContexto(`o atalho da ${quem} não mostra o título dela`, linha, 20_000);
  } else {
    m.defeito(`${m.id}: a ${quem} não diz qual cobrança gerou nem leva a ela.`);
    await m.contorno('/financeiro/unificado', `a ${quem} não tem caminho para o Financeiro`);
    if (!(await apareceu(linha, 5_000))) {
      await m.digitar(page.getByPlaceholder(/Filtrar nesta lista/i), 'filtro da lista', cliente);
      await m.tecla('Enter');
    }
  }
  await expect(linha, 'o título não aparece no Financeiro').toBeVisible({ timeout: 20_000 });
  return linha;
}

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T27 · Oficina · concluir a OS do caminhão, faturar e achar o título no Financeiro (OficinaAuto → Financeiro)', async ({ page }) => {
  const m = new Medidor(page, 'T27', 'OS da oficina pronta: concluir, gerar a venda e ver o título do cliente no Financeiro');
  const cliente = 'Transportadora Basculante Fictícia UX98';
  const os = osOficina('UXF2A25');
  await entrar(page, '/oficina-auto/ordens-servico/board');
  await expect(cardDaPlaca(page, 'UXF2A25')).toBeVisible({ timeout: 30_000 });
  m.iniciar();
  const folha = page.getByRole('dialog', { name: /Ordem de serviço/i });

  await m.passo('abrir a OS pelo card do quadro', async () => {
    expect(os.transaction_id, 'a OS já nasceu faturada (seeder)').toBeNull();
    await m.clicar(cardDaPlaca(page, 'UXF2A25'));
    await expect(folha.getByRole('button', { name: /Concluir serviço/i }).first()).toBeVisible({ timeout: 30_000 });
    await m.lembrar('o nome do cliente', folha.getByText(cliente).first());
    // Conta à mão: 2 × 150,00 + 3 × 120,00 = 660,00.
    await expect(folha.getByText(/660,00/).first(), 'o total da OS não é peça + mão de obra').toBeVisible();
  });

  await m.passo('concluir o serviço (gera a venda)', async () => {
    await m.clicar(folha.getByRole('button', { name: /Concluir serviço/i }).first());
    const confirmar = page.getByRole('button', { name: /^Confirmar|e cobrar$/i });
    if (await apareceu(confirmar, 4_000)) {
      const aviso = page.getByRole('dialog').filter({ has: confirmar }).or(page.getByRole('alertdialog')).last();
      const texto = (await aviso.count()) > 0 ? await aviso.innerText() : '';
      if (!/660,00/.test(texto)) m.defeito('T27: a confirmação não diz o valor que a conclusão vai cobrar.');
      await m.clicar(confirmar);
    } else {
      m.defeito('T27: o botão da ação crítica faturou a OS sem confirmar nem dizer valor e cliente.');
    }
    await expect.poll(() => osOficina('UXF2A25').transaction_id, { timeout: 20_000, message: 'a conclusão não gerou a venda' }).not.toBeNull();
  });

  await m.passo('achar o título no Financeiro', async () => {
    await m.clicar(folha.getByRole('button', { name: 'Ver a cobrança' }));
    const linha = await irAoTitulo(m, page, folha, cliente, 'OS');
    expect(await valorDaLinha(linha), 'o título na tela não vale 660,00').toBe(660);
  });

  await m.passo('banco: uma venda, 660,00, cliente certo, e repetir não duplica', async () => {
    const dono = contato('UX-CO0031');
    const vendas = vendasDaOs(`SO-${os.id}`);
    expect(vendas).toHaveLength(1);
    expect(Number(vendas[0].final_total)).toBe(660);
    expect(vendas[0].contact_id).toBe(dono);
    const titulos = titulosDaVenda(vendas[0].id);
    expect(titulos).toHaveLength(1);
    expect([Number(titulos[0].valor_total), Number(titulos[0].valor_aberto), titulos[0].cliente_id]).toEqual([660, 660, dono]);
    expect(saldoPeca(), 'estoque da peça: 10 − 2').toBe(8);
    // Repetir a ação (duplo clique, aba velha): recusa e nada nasce de novo.
    expect(await chamar(page, 'POST', `/oficina-auto/service-orders/${os.id}/fsm/execute`, { action_key: 'concluir_servico' })).toBe(422);
    expect(vendasDaOs(`SO-${os.id}`)).toHaveLength(1);
    expect(titulosDaVenda(vendas[0].id)).toHaveLength(1);
    expect(saldoPeca()).toBe(8);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T28 · Reparo · da OS entregue à cobrança do serviço com a peça e à baixa (Repair → Financeiro)', async ({ page }) => {
  const m = new Medidor(page, 'T28', 'OS do aparelho entregue: chegar à cobrança sem redigitar cliente nem valor e dar baixa');
  const cliente = 'Cliente da Assistência Fictício UX98';
  const os = osReparo('UX98-COBRAR');
  await entrar(page, '/repair/job-sheet');
  await expect(page.getByRole('tab', { name: /Concluídas/i })).toBeVisible({ timeout: 30_000 });
  m.iniciar();

  await m.passo('achar a OS entregue', async () => {
    await m.clicar(page.getByRole('tab', { name: /Concluídas/i }));
    const linha = page.getByRole('row').filter({ hasText: 'OS-UX98-COBRAR' }).first();
    await expect(linha).toBeVisible({ timeout: 20_000 });
    await m.clicar(linha.getByRole('link').first());
    await expect(page).toHaveURL(new RegExp(`/repair/job-sheet/${os.id}$`), { timeout: 20_000 });
    await m.lembrar('o nome do cliente', page.getByText(cliente).first());
    await expect(page.getByText(/320,00/).first(), 'a OS não mostra o valor do serviço').toBeVisible({ timeout: 20_000 });
  });

  const vendaAntes = vendasDaOs(`OS-${os.id}`);
  await m.passo('chegar à cobrança do serviço com a peça', async () => {
    expect(vendaAntes, 'a entrega da OS não gerou a venda (observer)').toHaveLength(1);
    const linha = await irAoTitulo(m, page, page.getByRole('main'), cliente, 'OS do reparo');
    expect(await valorDaLinha(linha), 'o título na tela não vale serviço 320,00 + peça 180,00').toBe(500);
  });

  await m.passo('dar baixa', async () => {
    const linha = page.getByRole('row').filter({ hasText: cliente }).filter({ hasText: '500,00' }).first();
    await m.clicar(linha.getByRole('button', { name: /Recebi/i }));
    const confirmar = page.getByRole('button', { name: /Confirmar recebimento/i });
    await expect(confirmar).toBeVisible({ timeout: 20_000 });
    await m.clicar(confirmar);
    await expect(confirmar).toBeHidden({ timeout: 20_000 });
  });

  await m.passo('banco: uma venda de 500,00 com a peça na linha, cliente certo e título quitado', async () => {
    const vendas = vendasDaOs(`OS-${os.id}`);
    expect(vendas).toHaveLength(1);
    expect([Number(vendas[0].final_total), vendas[0].contact_id]).toEqual([500, os.contact_id]);
    const pecas = banco<{ quantity: string; preco: string }[]>(`DB::table('transaction_sell_lines')->where('transaction_id', ${vendas[0].id})->get(['quantity', 'unit_price_inc_tax as preco'])`);
    expect(pecas.map((p) => [Number(p.quantity), Number(p.preco)])).toEqual([[1, 180]]);
    const titulos = titulosDaVenda(vendas[0].id);
    expect(titulos).toHaveLength(1);
    expect([Number(titulos[0].valor_total), Number(titulos[0].valor_aberto), titulos[0].status, titulos[0].cliente_id]).toEqual([500, 0, 'quitado', os.contact_id]);
    const baixas = banco<string[]>(`DB::table('fin_titulo_baixas')->where('business_id', 98)->where('titulo_id', ${titulos[0].id})->pluck('valor_baixa')`);
    expect(baixas.map(Number)).toEqual([500]);
  });

  await finalizar(m);
});

// ───────────────────────────────── QA: erro, permissão e isolamento ─────────────────────────────
const concluir = (id: number) => `/oficina-auto/service-orders/${id}/fsm/execute`;
const ACAO = { action_key: 'concluir_servico' };
const abrirNoQuadro = async (page: Page, placa: string) => {
  await cardDaPlaca(page, placa).click({ timeout: 30_000 });
  const folha = page.getByRole('dialog', { name: /Ordem de serviço/i });
  await expect(folha).toBeVisible({ timeout: 20_000 });
  return folha;
};

test('QA T27 · erro · OS sem cliente não conclui, nem pelo POST direto, e a tela leva a informar o cliente', async ({ page }) => {
  const os = osOficina('UXF2A27');
  await entrar(page, '/oficina-auto/ordens-servico/board');
  const folha = await abrirNoQuadro(page, 'UXF2A27');
  await expect(folha.getByText('Cliente informado na OS').first()).toBeVisible({ timeout: 20_000 });
  await expect(folha.getByRole('button', { name: 'Concluir serviço' })).toBeDisabled();
  await expect(folha.getByRole('button', { name: /mesmo assim/i })).toHaveCount(0);
  expect(await chamar(page, 'POST', `/oficina-auto/service-orders/${os.id}/fsm/execute`, { ...ACAO, override: true })).toBe(422);
  expect(osOficina('UXF2A27').transaction_id).toBeNull();
  expect(vendasDaOs(`SO-${os.id}`)).toHaveLength(0);

  // O link leva a Editar OS; com o cliente salvo, a etapa destrava e a confirmação passa a cobrar.
  await folha.getByRole('link', { name: /Informar o cliente/i }).click();
  await page.getByRole('combobox', { name: 'Cliente' }).click();
  await page.getByPlaceholder('Buscar cliente…').fill('Basculante Fictícia');
  await page.getByRole('option', { name: /Transportadora Basculante Fictícia UX98/ }).click();
  await page.getByRole('button', { name: /Salvar/i }).first().click();
  await expect.poll(() => banco<number | null>(`DB::table('service_orders')->where('business_id', 98)->where('id', ${os.id})->value('contact_id')`), { timeout: 20_000 }).toBe(contato('UX-CO0031'));
  await page.goto('/oficina-auto/ordens-servico/board');
  const depois = await abrirNoQuadro(page, 'UXF2A27');
  await depois.getByRole('button', { name: /Concluir serviço/i }).first().click();
  await expect(page.getByRole('alertdialog')).toContainText('660,00');
  await expect(page.getByRole('alertdialog')).toContainText('Transportadora Basculante Fictícia UX98');
});

test('QA T27 · permissão · quem só consulta a OS não vê concluir, não vê o valor a receber e o POST é recusado', async ({ page }) => {
  const os = osOficina('UXF2A26');
  await entrar(page, '/oficina-auto/ordens-servico/board', USER_ATENDENTE);
  const folha = await abrirNoQuadro(page, 'UXF2A26');
  await expect(folha.getByText(/UXF2A26/i).first()).toBeVisible({ timeout: 20_000 }); // controle: a OS abre
  await page.waitForLoadState('networkidle');
  await expect(folha.getByRole('button', { name: /Concluir serviço/i })).toHaveCount(0);
  expect(await chamar(page, 'POST', concluir(os.id), ACAO)).toBe(403);
  expect([302, 403]).toContain(await chamar(page, 'GET', '/financeiro/unificado'));
  expect(osOficina('UXF2A26').transaction_id).toBeNull();
  expect(vendasDaOs(`SO-${os.id}`)).toHaveLength(0);
});

test('QA T27 · isolamento · a empresa 99 não vê, não abre nem fatura a OS da 98', async ({ page, browser }) => {
  const os = osOficina('UXF2A26');
  await entrar(page, '/oficina-auto/ordens-servico/board');
  expect(await chamar(page, 'GET', `/oficina-auto/ordens-servico/${os.id}`), 'controle: a dona abre').toBe(200);

  const outra = await (await browser.newContext({ baseURL: new URL(page.url()).origin, storageState: { cookies: [], origins: [] } })).newPage();
  // 1ª requisição depois do login: a sessão ainda não tem empresa e era aqui que a OS alheia abria.
  await entrar(outra, `/oficina-auto/ordens-servico/${os.id}`, 99);
  await expect(outra).toHaveTitle(/Not Found|404|não encontrad/i);
  expect(await outra.content()).not.toContain('Transportadora Basculante');
  await entrar(outra, '/oficina-auto/ordens-servico/board', 99);
  expect(new URL(outra.url()).pathname, 'controle: a 99 usa a oficina dela').toBe('/oficina-auto/ordens-servico/board');
  await expect(outra.getByText(/UXF2A26/i)).toHaveCount(0);
  expect(await chamar(outra, 'GET', `/oficina-auto/ordens-servico/${os.id}`)).toBe(404);
  expect(await chamar(outra, 'GET', `/oficina-auto/ordens-servico/${os.id}/edit`)).toBe(404);
  expect(await chamar(outra, 'GET', `/oficina-auto/service-orders/${os.id}/fsm/gate`)).toBe(404);
  expect(await chamar(outra, 'POST', concluir(os.id), ACAO)).toBe(404);
  await outra.context().close();
  expect(osOficina('UXF2A26').transaction_id).toBeNull();
  expect(vendasDaOs(`SO-${os.id}`)).toHaveLength(0);
});

test('QA T28 · erro · OS não entregue e OS sem valor dizem por que não há o que cobrar', async ({ page }) => {
  const aberta = osReparo('UX98-NOCONSERTO');
  await entrar(page, `/repair/job-sheet/${aberta.id}`);
  const cobranca = page.locator('[data-contract="jobsheet-cobranca"]');
  await expect(cobranca).toContainText('A cobrança nasce quando a OS chega ao status de concluída.', { timeout: 30_000 });
  await expect(cobranca.getByRole('link')).toHaveCount(0);
  expect(vendasDaOs(`OS-${aberta.id}`)).toHaveLength(0);

  await page.goto(`/repair/job-sheet/${osReparo('UX98-SEMVALOR').id}`);
  await expect(cobranca).toContainText('sem serviço nem peça a cobrar', { timeout: 30_000 });
  await expect(cobranca.getByRole('link')).toHaveCount(0);
});

test('QA T28 · permissão · o atendente vê a OS, não vê o valor a receber nem o atalho, e a baixa direta é recusada', async ({ page }) => {
  const os = osReparo('UX98-COBRAR');
  const titulo = titulosDaVenda(vendasDaOs(`OS-${os.id}`)[0].id)[0];
  await entrar(page, `/repair/job-sheet/${os.id}`, USER_ATENDENTE);
  const cobranca = page.locator('[data-contract="jobsheet-cobranca"]');
  await expect(cobranca).toContainText('Só quem vê contas a receber abre o título.', { timeout: 30_000 });
  await expect(cobranca).not.toContainText('500,00');
  await expect(cobranca.getByRole('link')).toHaveCount(0);
  expect(await chamar(page, 'POST', `/financeiro/unificado/${titulo.id}/baixar`)).toBe(403);
  expect(titulosDaVenda(vendasDaOs(`OS-${os.id}`)[0].id)[0].valor_aberto).toBe(titulo.valor_aberto);
});

test('QA T28 · isolamento · a empresa 99 não abre a OS da 98 nem baixa o título dela', async ({ page, browser }) => {
  const os = osReparo('UX98-COBRAR');
  const titulo = titulosDaVenda(vendasDaOs(`OS-${os.id}`)[0].id)[0];
  await entrar(page, '/repair/job-sheet');
  expect(await chamar(page, 'GET', `/repair/job-sheet/${os.id}`), 'controle: a dona abre').toBe(200);

  const outra = await (await browser.newContext({ baseURL: new URL(page.url()).origin, storageState: { cookies: [], origins: [] } })).newPage();
  await entrar(outra, '/financeiro/unificado', 99);
  expect(new URL(outra.url()).pathname, 'controle: a 99 usa o Financeiro dela').toBe('/financeiro/unificado');
  await expect(outra.getByText('Cliente da Assistência Fictício UX98')).toHaveCount(0);
  expect([403, 404]).toContain(await chamar(outra, 'GET', `/repair/job-sheet/${os.id}`));
  expect([403, 404]).toContain(await chamar(outra, 'POST', `/financeiro/unificado/${titulo.id}/baixar`));
  await outra.context().close();
  expect(titulosDaVenda(vendasDaOs(`OS-${os.id}`)[0].id)[0].valor_aberto).toBe(titulo.valor_aberto);
});
