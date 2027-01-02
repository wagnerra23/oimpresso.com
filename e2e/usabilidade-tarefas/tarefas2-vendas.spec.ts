import { test, expect, type APIResponse, type Page } from '@playwright/test';
import { apareceu, banco, entrar, finalizar } from './comum';
import { Medidor } from './medidor';

// JORNADAS DE VENDA do balcão (Larissa, 1280×800, tenant fictício 98): T23 e T24 + o QA de cada uma.
// Fixture: database/seeders/VisregJornadaVendasSeeder.php (venda UX98-TROCA: 5 polos × 80,00 +
// 1 boné × 40,00 = 440,00 − 10% = 396,00, paga). Metas de clique, contadas ANTES da 1ª medição:
//
//  T23 = 5: "Cadastrar «nome»" 1 + "Cadastrar e usar" 1 + produto 1 + "Restante em Dinheiro" 1 + Salvar 1.
//    Fonte: Sells/Create.casos.md UC-S09 (pagar o que falta com 1 clique) e a R6 do QuickAddCustomerSheet
//    (cadastrar sem sair da venda). Por /cliente seriam 6 ou mais: Novo cliente, Pessoa física, fechar,
//    ir à venda e os 3 da venda; e, na 1ª medição, a ficha não tinha caminho para a venda.
//  T24 = 10: Ações da venda 1 + Devolução 1 + Resolução "Devolver" 2 + Causa 2 + Vale-troca 1 + Concluir 1
//    + produto da troca 1 + Salvar 1. Fonte: SellReturn/Ocorrencias/Registrar.casos.md UC-DVREG-13
//    (resolução antes da quantidade), UC-DVREG-19 (causa obrigatória), UC-DVREG-10/12 (vale) e UC-DVREG-23
//    (abrir a venda da troca); o crédito se abate sozinho por Sells/Create.casos.md UC-SADI-02.

test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.setTimeout(240_000);

const VENDA = 'UX98-TROCA';
const VENDEDOR_SEM_PERMISSAO = 98011;
const VENDA_98 = `DB::table('transactions')->where('business_id', 98)->where('type', 'sell')->where('invoice_no', '${VENDA}')`;

/** POST como a tela faz (sessão + CSRF da página aberta), para provar a recusa do servidor. */
async function postar(page: Page, url: string, data: unknown): Promise<APIResponse> {
  const token = (await page.locator('meta[name="csrf-token"]').getAttribute('content')) ?? '';
  return page.request.post(url, {
    data,
    maxRedirects: 0,
    headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
  });
}

/** O que a T24 confere: saldo da polo, devolvido na linha, devoluções da venda e crédito do cliente. */
type Retrato = {
  venda: number; cliente: number; linha: number; estoque: number; devolvido: number;
  ocorrencias: number; devolucao: number; credito: number; entradas: number;
};
function retrato(): Retrato {
  return banco<Retrato>(
    `(function () { $v = ${VENDA_98}->first(); $l = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')`
    + `->where('l.transaction_id', $v->id)->where('p.sku', 'UX98-POLO')->select('l.*')->first();`
    + ` return ['venda' => (int) $v->id, 'cliente' => (int) $v->contact_id, 'linha' => (int) $l->id,`
    + ` 'estoque' => (float) DB::table('variation_location_details')->where('variation_id', $l->variation_id)->where('location_id', 98)->value('qty_available'),`
    + ` 'devolvido' => (float) $l->quantity_returned,`
    + ` 'ocorrencias' => DB::table('devolucao_ocorrencias')->where('business_id', 98)->where('origem_transaction_id', $v->id)->count(),`
    + ` 'devolucao' => round((float) DB::table('transactions')->where('business_id', 98)->where('type', 'sell_return')->where('return_parent_id', $v->id)->sum('final_total'), 2),`
    + ` 'entradas' => DB::table('transactions')->where('business_id', 98)->count(),`
    + ` 'credito' => round((float) DB::table('contacts')->where('id', $v->contact_id)->value('balance'), 2)]; })()`,
  );
}

const titulosAbertos = (cliente: number) =>
  banco<number>(`DB::table('fin_titulos')->where('business_id', 98)->where('cliente_id', ${cliente})->whereIn('status', ['aberto', 'parcial'])->count()`);
const contatosComNome = (nome: string) => banco<number>(`DB::table('contacts')->where('name', '${nome}')->count()`);

const campoCliente = (page: Page) => page.getByRole('textbox', { name: 'Buscar cliente' });

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T23 — a cliente chega sem cadastro: o balcão digita o nome dela NA VENDA, cadastra e vende. Mede a
// passagem (nome levado, cliente já escolhida na venda, itens que não se perdem), não o cadastro (T5)
// nem a venda (T1).
test('T23 · Larissa · cliente sem cadastro: cadastrar dentro da venda e vender (Sells/Create)', async ({ page }) => {
  const m = new Medidor(page, 'T23', 'Cliente sem cadastro: cadastrar dentro da venda e vender, sem redigitar');
  const nome = `Rosa Fictícia UX98 ${String(Date.now()).slice(-5)}`;
  await entrar(page, '/sells/create');
  await expect(page.getByRole('heading', { name: 'Adicionar venda' })).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('procurar a cliente e abrir o cadastro na própria venda', async () => {
    await m.teclar(campoCliente(page), 'nome da cliente', nome);
    const cadastrar = page.getByRole('button', { name: new RegExp(`Cadastrar .*${nome}`) });
    await expect(cadastrar, 'a busca sem resultado não oferece cadastrar').toBeVisible({ timeout: 20_000 });
    await m.clicar(cadastrar);
    const campoNome = page.getByRole('dialog').getByLabel(/Nome/);
    await expect(campoNome).toBeVisible({ timeout: 10_000 });
    if ((await campoNome.inputValue()) !== nome) {
      m.contextoPerdido('o cadastro abriu sem o nome já digitado na busca');
      await m.digitar(campoNome, 'nome no cadastro', nome);
    }
    await m.digitar(page.getByRole('dialog').getByLabel('Telefone'), 'telefone', '(48) 99999-0021');
  });

  await m.passo('cadastrar e voltar à venda com a cliente escolhida', async () => {
    await m.clicar(page.getByRole('dialog').getByRole('button', { name: 'Cadastrar e usar' }));
    await expect(page.getByRole('dialog')).toHaveCount(0, { timeout: 20_000 });
    if ((await campoCliente(page).inputValue()) !== nome) {
      m.contextoPerdido('a cliente recém-cadastrada não ficou escolhida na venda');
      throw new Error('a cliente nova não entrou na venda');
    }
    if (new URL(page.url()).pathname !== '/sells/create') m.defeito('T23: o cadastro tirou a pessoa da venda.');
  });

  await m.passo('adicionar o produto', async () => {
    await m.teclar(page.getByPlaceholder(/Buscar por nome, SKU/i), 'busca de produto', 'UX-0001');
    const opcao = page.getByRole('option', { name: /Camiseta Básica/i }).first();
    await expect(opcao).toBeVisible({ timeout: 20_000 });
    await m.clicar(opcao);
  });

  await m.passo('receber em dinheiro e salvar', async () => {
    await m.clicar(page.getByRole('button', { name: 'Restante em Dinheiro' }));
    await expect(page.getByText('Total pago confere com a venda')).toBeVisible({ timeout: 10_000 });
    await m.clicar(page.getByRole('button', { name: /Salvar venda/i }));
    await expect(page).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
    await expect(page.getByText(/Falha|Erro ao|não pôde/i)).toHaveCount(0);
  });

  await m.passo('conferir no banco: contato, venda e total', async () => {
    const contatos = banco<Array<{ id: number; business_id: number; type: string; is_customer: number; mobile: string }>>(
      `DB::table('contacts')->where('name', '${nome}')->select('id', 'business_id', 'type', 'is_customer', 'mobile')->get()`,
    );
    expect(contatos, 'a cliente devia existir uma vez só').toHaveLength(1);
    expect(contatos[0]).toMatchObject({ business_id: 98, type: 'customer', is_customer: 1, mobile: '(48) 99999-0021' });
    const vendas = banco<Array<{ business_id: number; status: string; payment_status: string; total: string; pago: string }>>(
      `DB::table('transactions as t')->where('t.contact_id', ${contatos[0]!.id})->where('t.type', 'sell')`
      + `->select('t.business_id', 't.status', 't.payment_status', 't.final_total as total', DB::raw('(select sum(amount) from transaction_payments where transaction_id = t.id) as pago'))->get()`,
    );
    expect(vendas, 'a venda não ficou ligada à cliente nova').toHaveLength(1);
    // À mão: 1 camiseta × 59,90, sem desconto nem imposto = 59,90, tudo em dinheiro.
    expect(vendas[0]).toMatchObject({ business_id: 98, status: 'final', payment_status: 'paid' });
    expect(Number(vendas[0]!.total)).toBeCloseTo(59.9, 2);
    expect(Number(vendas[0]!.pago)).toBeCloseTo(59.9, 2);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T24 — a cliente traz de volta 1 das 5 polos e leva um boné. O balcão parte da venda na lista.
// CONTA À MÃO: volta 1 × 80,00 − 10% da venda = 72,00 · estoque da polo +1 · vale 72,00 no saldo da
// cliente · venda da troca 1 boné × 40,00 paga com o crédito · sobra 72,00 − 40,00 = 32,00 de crédito.
test('T24 · Larissa · troca no balcão: devolver 1 de 5 e levar outra peça com o vale (Vendas › Devoluções)', async ({ page }) => {
  const m = new Medidor(page, 'T24', 'Troca no balcão: devolver 1 de 5 peças e levar outra com o vale');
  const antes = retrato();
  await entrar(page, '/sells');
  m.iniciar();
  let cliente = '';

  await m.passo('abrir a devolução a partir da venda na lista', async () => {
    const linha = page.getByRole('row').filter({ hasText: VENDA }).first();
    await expect(linha, 'a venda não aparece na lista').toBeVisible({ timeout: 20_000 });
    cliente = await m.lembrar('o nome da cliente', linha.getByText('Cliente da Troca UX98').first());
    await m.clicar(linha.getByRole('button', { name: 'Ações da venda' }));
    await m.clicar(page.getByRole('menuitem', { name: 'Devolução' }));
    await expect(page).toHaveURL(new RegExp(`/vendas/devolucoes/venda/${antes.venda}`), { timeout: 20_000 });
    await m.conferirContexto('a devolução não diz de que venda e de quem é', page.getByText(new RegExp(`${VENDA}.*Cliente da Troca UX98`)));
  });

  await m.passo('dizer que volta 1 polo', async () => {
    await m.clicar(page.getByRole('combobox', { name: 'Resolução de Camisa Polo UX98' }));
    await m.clicar(page.getByRole('option', { name: 'Devolver', exact: true }));
    await m.digitar(page.getByLabel('Quantidade de Camisa Polo UX98 que volta agora'), 'quantidade que volta', '1');
    await m.clicar(page.getByRole('combobox', { name: 'Causa de Camisa Polo UX98' }));
    await m.clicar(page.getByRole('option', { name: 'Causa: Cliente' }));
    // O desconto de 10% da venda tem de vir sozinho: 80,00 − 8,00 = 72,00.
    await expect(page.locator('[data-contract="valor-que-sai"] strong')).toHaveText(/72,00/, { timeout: 10_000 });
  });

  await m.passo('dar o vale-troca e concluir', async () => {
    const vale = page.getByRole('radio', { name: /Vale-troca/ });
    if (!(await vale.isChecked())) await m.clicar(vale);
    await expect(page.getByLabel('Abrir a venda da troca ao concluir')).toBeChecked();
    await m.clicar(page.getByRole('button', { name: 'Concluir ocorrência' }));
    await page.waitForURL((u) => !u.pathname.startsWith('/vendas/devolucoes/venda/'), { timeout: 30_000 });
  });

  await m.passo('conferir no banco: devolução, estoque e crédito', async () => {
    const depois = retrato();
    expect(depois.ocorrencias - antes.ocorrencias, 'devia nascer 1 ocorrência ligada à venda').toBe(1);
    expect(depois.devolvido - antes.devolvido, 'devia voltar 1 peça').toBe(1);
    expect(depois.estoque - antes.estoque, 'o estoque devia subir exatamente 1').toBe(1);
    expect(depois.devolucao - antes.devolucao, 'a devolução devia valer 72,00').toBeCloseTo(72, 2);
    expect(depois.credito - antes.credito, 'o vale devia virar 72,00 de saldo').toBeCloseTo(72, 2);
    // Financeiro: a devolução sai quitada pelo saldo da cliente; não sobra conta aberta dela.
    const pagos = banco<Array<{ method: string; amount: string }>>(
      `DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', 98)->where('t.type', 'sell_return')->where('t.return_parent_id', ${antes.venda})->select('p.method', 'p.amount')->get()`,
    );
    expect(pagos).toHaveLength(1);
    expect(pagos[0]!.method).toBe('advance');
    expect(Number(pagos[0]!.amount)).toBeCloseTo(72, 2);
    expect(titulosAbertos(antes.cliente), 'sobrou conta aberta da cliente no Financeiro').toBe(0);
  });

  await m.passo('vender a peça da troca com o crédito', async () => {
    const tela = page.getByRole('heading', { name: 'Adicionar venda' });
    if (!(await apareceu(tela, 15_000))) {
      m.contextoPerdido('concluir a troca não abriu a venda nova com a cliente');
      await m.contorno(`/sells/create?contact_id=${antes.cliente}`, 'a troca parou em outra tela e perdeu a cliente');
      await expect(tela).toBeVisible({ timeout: 20_000 });
    }
    if ((await campoCliente(page).inputValue()).toLowerCase() !== cliente) {
      m.contextoPerdido('a venda da troca abriu sem a cliente');
      throw new Error('a venda da troca abriu sem a cliente');
    }
    await m.teclar(page.getByPlaceholder(/Buscar por nome, SKU/i), 'busca de produto', 'UX98-BONE');
    const opcao = page.getByRole('option', { name: /Boné UX98/i }).first();
    await expect(opcao).toBeVisible({ timeout: 20_000 });
    await m.clicar(opcao);
    await expect(page.getByTestId('credito-cliente-abatido'), 'o crédito não se abateu sozinho').toContainText('40,00', { timeout: 10_000 });
    await expect(page.getByText('Total pago confere com a venda')).toBeVisible({ timeout: 10_000 });
    await m.clicar(page.getByRole('button', { name: /Salvar venda/i }));
    await expect(page).not.toHaveURL(/\/(sells|pos)\/create/, { timeout: 30_000 });
  });

  await m.passo('conferir no banco: a venda da troca e o que sobrou do vale', async () => {
    const depois = retrato();
    expect(depois.credito - antes.credito, 'deviam sobrar 72,00 − 40,00 = 32,00').toBeCloseTo(32, 2);
    const nova = banco<{ total: string; payment_status: string; metodo: string; origem: string | null } | null>(
      `DB::table('transactions as t')->join('transaction_payments as p', 'p.transaction_id', '=', 't.id')->where('t.business_id', 98)->where('t.type', 'sell')`
      + `->where('t.contact_id', ${antes.cliente})->where('t.id', '>', ${antes.venda})->orderByDesc('t.id')->select('t.final_total as total', 't.payment_status', 't.origem', 'p.method as metodo')->first()`,
    );
    expect(nova, 'a venda da troca não foi gravada para a cliente').not.toBeNull();
    expect(Number(nova!.total)).toBeCloseTo(40, 2);
    expect(nova).toMatchObject({ payment_status: 'paid', metodo: 'advance' });
    expect(nova!.origem, 'a venda da troca não guardou de que devolução veio').toMatch(/^devolucao_troca:\d+$/);
    expect(titulosAbertos(antes.cliente)).toBe(0);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// QA — erro, permissão e isolamento. Sem medidor: aqui o que vale é o que NÃO acontece.

/** Digita um nome inexistente na busca da venda e espera a resposta "nenhum cliente". */
async function buscarClienteNovo(page: Page, nome: string): Promise<void> {
  await campoCliente(page).click();
  await page.keyboard.type(nome);
  await expect(page.getByText(`Nenhum cliente encontrado para "${nome}".`)).toBeVisible({ timeout: 20_000 });
}

/** O corpo de "concluir": devolver N da polo com vale-troca, como a tela manda. */
const devolver = (linha: number, quantidade: number) => ({
  itens: [{ sell_line_id: linha, resolucao: 'devolver', quantidade, motivo: 'desistencia', causa: 'cliente' }],
  // O desconto de 10% da venda vai no pedido, como a tela manda.
  desconto_tipo: 'percentage',
  desconto_valor: 10,
  receber_agora: true,
  financeiro: { opcao: 'vale' },
});

test('QA T23 · erro: e-mail inválido avisa no campo, não grava, e corrigido com Enter volta à venda', async ({ page }) => {
  const nome = `Erro Fictício UX98 ${String(Date.now()).slice(-5)}`;
  await entrar(page, '/sells/create');
  await buscarClienteNovo(page, nome);
  await page.getByRole('button', { name: new RegExp(`Cadastrar .*${nome}`) }).click();
  const painel = page.getByRole('dialog');
  await painel.getByLabel('Email').fill('sem-arroba');
  await painel.getByRole('button', { name: 'Cadastrar e usar' }).click();
  await expect(painel.getByText('Informe um e-mail válido.')).toBeVisible({ timeout: 15_000 });
  await expect(painel.getByLabel(/Nome/)).toHaveValue(nome);
  expect(contatosComNome(nome), 'gravou apesar do erro').toBe(0);

  // Controle: corrigido, o Enter cadastra uma vez só e a cliente fica escolhida na venda.
  await painel.getByLabel('Email').fill('teste@example.com');
  await painel.getByLabel('Email').press('Enter');
  await expect(painel).toHaveCount(0, { timeout: 20_000 });
  await expect(campoCliente(page)).toHaveValue(nome);
  expect(contatosComNome(nome)).toBe(1);
});

test('QA T23 · permissão: vendedor sem cadastro de cliente não vê "Cadastrar" e o servidor recusa', async ({ page }) => {
  const nome = `Proibida Fictícia UX98 ${String(Date.now()).slice(-5)}`;
  await entrar(page, '/sells/create', VENDEDOR_SEM_PERMISSAO);
  await buscarClienteNovo(page, nome);
  await expect(page.getByTestId('customer-cadastrar-inline')).toHaveCount(0);
  const corpo = { type: 'customer', contact_type_radio: 'customer', first_name: nome, opening_balance: '0', credit_limit: '' };
  expect((await postar(page, '/contacts', corpo)).status()).toBe(403);
  expect(contatosComNome(nome), 'o servidor gravou sem permissão').toBe(0);

  // Controle: o mesmo POST de quem pode grava na empresa 98.
  await entrar(page, '/sells/create');
  expect((await postar(page, '/contacts', corpo)).status()).toBe(200);
  expect(contatosComNome(nome)).toBe(1);
});

test('QA T23 · isolamento: a empresa 99 não acha, não abre e não vende para a cliente da 98; a 98 segue vendendo', async ({ page }) => {
  const { cliente } = retrato();
  type Estado = { vendasDaCliente: number; vendas98: number; vendas99: number; estoque98: number };
  const estado = () => banco<Estado>(
    `['vendasDaCliente' => DB::table('transactions')->where('contact_id', ${cliente})->where('type', 'sell')->count(),`
    + ` 'vendas98' => DB::table('transactions')->where('business_id', 98)->where('type', 'sell')->count(),`
    + ` 'vendas99' => DB::table('transactions')->where('business_id', 99)->where('type', 'sell')->count(),`
    + ` 'estoque98' => (float) DB::table('variation_location_details')->where('location_id', 98)->sum('qty_available')]`,
  );
  const buscar = async () => (await page.request.get('/contacts/customers?q=Troca%20UX98', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json() as Promise<Array<{ id: number }>>;

  // Controle na 98: acha, abre pelo link e vende; o pedido capturado é o que se repete na 99.
  await entrar(page, `/sells/create?contact_id=${cliente}`);
  expect((await buscar()).map((c) => c.id)).toContain(cliente);
  await expect(campoCliente(page)).toHaveValue('Cliente da Troca UX98');
  await page.getByPlaceholder(/Buscar por nome, SKU/i).fill('UX98-BONE');
  await page.getByRole('option', { name: /Boné UX98/i }).first().click();
  const antes = estado();
  const [pedido] = await Promise.all([
    page.waitForRequest((q) => q.method() === 'POST' && new URL(q.url()).pathname === '/pos'),
    page.getByRole('button', { name: /Salvar venda/i }).click()
      .then(() => page.getByRole('button', { name: 'Gravar a prazo' }).click()), // UC-S24: sem pagamento, confirma
  ]);
  await expect(page).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
  const vendida = estado();
  expect(vendida.vendasDaCliente, 'o controle devia vender').toBe(antes.vendasDaCliente + 1);
  expect(vendida.estoque98).toBe(antes.estoque98 - 1);
  const corpo = pedido.postDataJSON() as Record<string, unknown>;

  // A barreira não atrapalha a própria 98: rascunho, orçamento e venda a prazo pelo mesmo pedido.
  for (const status of ['draft', 'quotation', 'final']) {
    const n = estado().vendasDaCliente;
    await postar(page, '/pos', { ...corpo, payment: [], status });
    expect(estado().vendasDaCliente, `a 98 não gravou "${status}"`).toBe(n + 1);
  }
  // E a edição de uma venda já gravada passa (PUT /pos/{id}). Vai como POST + `_method` porque o PHP
  // anterior ao 8.4 não tem `request_parse_body`, e o PUT direto cai antes de chegar ao Laravel.
  const rascunho = banco<{ id: number; linha: number }>(
    `DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('t.contact_id', ${cliente})->where('t.status', 'draft')->where('t.is_quotation', 0)->orderByDesc('t.id')->select('t.id', 'l.id as linha')->first()`,
  );
  const [linha] = corpo.products as Array<Record<string, unknown>>;
  const editar = (data: Record<string, unknown>) => postar(page, `/pos/${rascunho.id}`, { ...data, _method: 'PUT' });
  const edicao = { ...corpo, payment: [], status: 'draft', final_total: 80, products: [{ ...linha, quantity: 2, transaction_sell_lines_id: rascunho.linha }] };
  const editada = await editar(edicao);
  expect(editada.status(), (await editada.text()).slice(0, 400)).toBeLessThan(400);
  const quantidade = () => banco<number>(`(float) DB::table('transaction_sell_lines')->where('id', ${rascunho.linha})->value('quantity')`);
  expect(quantidade(), 'a edição da própria 98 não gravou').toBe(2);

  const final = estado();
  await entrar(page, `/sells/create?contact_id=${cliente}`, 99);
  expect((await buscar()).map((c) => c.id)).not.toContain(cliente);
  await expect(page.getByText('Cliente da Troca UX98')).toHaveCount(0);
  const local99 = banco<number>(`DB::table('business_locations')->where('business_id', 99)->value('id')`);
  const cliente99 = banco<number>(`DB::table('contacts')->where('business_id', 99)->value('id')`);
  // Tudo da 98; depois só o cliente; depois só o produto. Cada um basta para recusar.
  for (const troca of [{}, { location_id: local99, products: [] }, { location_id: local99, contact_id: cliente99 }]) {
    const r = await postar(page, '/pos', { ...corpo, ...troca });
    expect(r.status(), (await r.text()).slice(0, 400)).toBe(422);
  }
  expect((await editar({ ...edicao, products: [{ ...linha, quantity: 5, transaction_sell_lines_id: rascunho.linha }] })).status()).toBe(422);
  expect(quantidade()).toBe(2);
  expect(estado(), 'a 99 gravou venda ou mexeu no estoque da 98').toEqual(final);
});

test('QA T24 · erro: devolver mais do que foi vendido avisa, não conclui e o servidor recusa', async ({ page }) => {
  const antes = retrato();
  const saldo = 5 - antes.devolvido;
  await entrar(page, `/vendas/devolucoes/venda/${antes.venda}`);
  await page.getByRole('combobox', { name: 'Resolução de Camisa Polo UX98' }).click();
  await page.getByRole('option', { name: 'Devolver', exact: true }).click();
  await page.getByLabel('Quantidade de Camisa Polo UX98 que volta agora').fill(String(saldo + 1));
  await page.getByRole('combobox', { name: 'Causa de Camisa Polo UX98' }).click();
  await page.getByRole('option', { name: 'Causa: Cliente' }).click();
  await expect(page.getByText(`Até ${saldo},00.`)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Concluir ocorrência' })).toBeDisabled();

  const url = `/vendas/devolucoes/venda/${antes.venda}/concluir`;
  const recusa = await postar(page, url, devolver(antes.linha, saldo + 1));
  expect(recusa.status()).toBe(422);
  expect(retrato(), 'a recusa mexeu em estoque, valor ou crédito').toEqual(antes);

  // Controle: 1 peça, o mesmo pedido, é aceito: estoque +1, 72,00 de devolução e de crédito.
  const aceito = await postar(page, url, devolver(antes.linha, 1));
  expect(aceito.status(), await aceito.text()).toBeLessThan(300);
  const depois = retrato();
  expect(depois.estoque - antes.estoque).toBe(1);
  expect(depois.devolvido - antes.devolvido).toBe(1);
  expect(depois.devolucao - antes.devolucao).toBeCloseTo(72, 2);
  expect(depois.credito - antes.credito).toBeCloseTo(72, 2);
});

test('QA T24 · permissão: vendedor sem devolução não vê a ação, e a URL e o POST dão 403', async ({ page }) => {
  const antes = retrato();
  await entrar(page, '/sells', VENDEDOR_SEM_PERMISSAO);
  const linha = page.getByRole('row').filter({ hasText: VENDA }).first();
  await expect(linha).toBeVisible({ timeout: 20_000 });
  await linha.getByRole('button', { name: 'Ações da venda' }).click();
  await expect(page.getByRole('menuitem', { name: 'Duplicar' })).toBeVisible();
  await expect(page.getByRole('menuitem', { name: 'Devolução' })).toHaveCount(0);
  await page.keyboard.press('Escape');
  const url = `/vendas/devolucoes/venda/${antes.venda}`;
  expect((await page.request.get(url)).status()).toBe(403);
  expect((await postar(page, `${url}/concluir`, devolver(antes.linha, 1))).status()).toBe(403);
  expect(retrato()).toEqual(antes);

  // Controle: quem pode vê a ação e abre a tela.
  await entrar(page, '/sells');
  await page.getByRole('row').filter({ hasText: VENDA }).first().getByRole('button', { name: 'Ações da venda' }).click();
  await expect(page.getByRole('menuitem', { name: 'Devolução' })).toBeVisible();
  expect((await page.request.get(url)).status()).toBe(200);
});

test('QA T24 · isolamento: a empresa 99 não vê a venda da 98, não abre e não devolve', async ({ page }) => {
  const antes = retrato();
  const url = `/vendas/devolucoes/venda/${antes.venda}`;
  const lista = async () => (await page.request.get('/sells-list-json?per_page=100', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
  await entrar(page, '/sells', 99);
  expect(await lista()).not.toContain(VENDA);
  expect((await page.request.get(url)).status()).toBe(404);
  expect((await postar(page, `${url}/concluir`, devolver(antes.linha, 1))).status()).toBe(404);
  expect(retrato(), 'a 99 mexeu na 98').toEqual(antes);

  // Controle na 98: o mesmo endereço e a mesma lista respondem.
  await entrar(page, '/sells');
  expect(await lista()).toContain(VENDA);
  expect((await page.request.get(url)).status()).toBe(200);
});
