import { test, expect, type Locator, type Page } from '@playwright/test';
import { Medidor } from './medidor';

// TESTE DE USABILIDADE POR TAREFA REAL — 6 tarefas de cliente, executadas como o usuário faria
// (clicando a partir da entrada do módulo), medindo cliques, campos, telas, tempo e erros de console.
// Relatório: memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md.
//
// - Tenant fictício 98 (ADR 0358; nunca biz=4): admin user 98 do VisregEmptyTenantSeeder + dados do
//   VisregUsabilidadeTarefasSeeder (3 produtos, 1 título a receber, 1 conta, catálogo de materiais).
// - Viewport 1280×800 (monitor da Larissa) — projeto chromium-1280 do playwright.config.ts.
// - A métrica é RELATÓRIO. O teste só falha quando a tarefa NÃO conclui; aí o JSON diz em que passo
//   travou e o que havia na tela.
// - Locators por papel, rótulo, placeholder e texto (L-24). Os ids usados (#discount_amount,
//   #extras, #id-nome…) são os `htmlFor` das próprias labels da tela.
// - Ordem: T1 cria a venda que a T6 reimprime (o CI roda com 1 worker, na ordem do arquivo).

test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR' });
test.setTimeout(240_000);

const USER_98 = 98;

async function entrar(page: Page, destino: string): Promise<void> {
  await page.goto(`/_visreg-login/${USER_98}?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  // Aviso de cookies do 1º acesso: fechado ANTES de começar a contar (aparece uma vez por navegador).
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.isVisible().catch(() => false)) await cookies.click();
}

async function finalizar(m: Medidor): Promise<void> {
  m.concluir();
  const r = m.gravar();
  expect(r.concluiu, `${m.id} travou em "${m.travouEm}": ${m.erro}`).toBe(true);
}

/** CPF fictício gerado com dígitos verificadores válidos (nenhum literal de documento no código). */
function cpfFicticio(base = '123456789'): string {
  const dv = (s: string) => {
    const soma = s.split('').reduce((t, d, i) => t + Number(d) * (s.length + 1 - i), 0);
    const r = soma % 11;
    return r < 2 ? 0 : 11 - r;
  };
  const d1 = dv(base);
  const d2 = dv(base + d1);
  return `${base}${d1}${d2}`;
}

/**
 * Espera REAL por um elemento e devolve se ele apareceu. `locator.isVisible({ timeout })` NÃO espera:
 * o Playwright ignora esse timeout e lê a tela na hora (foi assim que a T6 leu a lista antes do
 * `fetch('/sells-list-json')` voltar). Use isto sempre que a decisão do teste depender de algo que
 * carrega depois do clique.
 */
async function apareceu(alvo: Locator, timeout = 8_000): Promise<boolean> {
  return expect(alvo).toBeVisible({ timeout }).then(
    () => true,
    () => false,
  );
}

const brl = (s: string | null) => Number((s ?? '').replace(/[^\d,]/g, '').replace(',', '.'));

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T1 · Larissa · venda de balcão com 3 itens, desconto e pagamento misto (Sells/Create)', async ({ page }) => {
  const m = new Medidor(page, 'T1', 'Venda de balcão com 3 itens, desconto e pagamento misto');
  await entrar(page, '/sells/create');
  await expect(page.getByRole('heading', { name: 'Adicionar venda' })).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  const itens = [
    ['UX-0001', /Camiseta Básica/i],
    ['UX-0002', /Calça Jeans/i],
    ['UX-0003', /Jaqueta Corta-Vento/i],
  ] as const;
  for (const [sku, nome] of itens) {
    await m.passo(`adicionar ${sku}`, async () => {
      const busca = page.getByPlaceholder(/Buscar por nome, SKU/i);
      await m.teclar(busca, 'busca de produto', sku);
      const opcao = page.getByRole('option', { name: nome }).first();
      await expect(opcao).toBeVisible({ timeout: 20_000 });
      await m.clicar(opcao);
      await expect(page.getByText(nome).first()).toBeVisible();
    });
  }

  await m.passo('desconto de 10% no pedido', async () => {
    // O tipo já nasce "Porcentagem"; a Larissa só digita o valor.
    await m.digitar(page.locator('#discount_amount'), 'valor do desconto', '10');
    await expect(page.getByText(/Desconto do pedido/i).first()).toBeVisible();
  });

  await m.passo('pagamento 1 em dinheiro (parte)', async () => {
    await m.digitar(page.getByLabel('Valor do pagamento 1'), 'valor pagamento 1', '100,00');
  });

  await m.passo('pagamento 2 no cartão (o resto)', async () => {
    await m.clicar(page.getByRole('button', { name: /Adicionar pagamento/i }));
    const valor2 = page.getByLabel('Valor do pagamento 2');
    await expect(valor2).toBeVisible();
    // O 2º pagamento nasce com o saldo que falta (handleAddPayment). Se vier zerado, a Larissa digita.
    const atual = brl(await valor2.inputValue());
    if (!(atual > 0)) {
      m.defeito(`T1: o 2º pagamento abriu com "${await valor2.inputValue()}", não com o saldo restante; foi preciso calcular e digitar.`);
    }
    await m.clicar(page.getByLabel('Método').nth(1));
    await m.clicar(page.getByRole('option', { name: /cart[aã]o|card/i }).first());
    await expect(page.getByText(/Venda a prazo — saldo devedor/i)).toHaveCount(0);
  });

  await m.passo('salvar venda', async () => {
    await m.clicar(page.getByRole('button', { name: /Salvar venda/i }));
    await expect(page).not.toHaveURL(/\/sells\/create/, { timeout: 30_000 });
    await expect(page.getByText(/Falha|Erro ao|não pôde/i)).toHaveCount(0);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T2 · Larissa · achar quem deve e dar baixa num recebimento (Financeiro)', async ({ page }) => {
  const m = new Medidor(page, 'T2', 'Achar quem está devendo e dar baixa num recebimento');
  await entrar(page, '/financeiro/contas-receber');
  await expect(page.getByRole('heading', { name: /Contas a Receber/i }).first()).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('achar o devedor em Contas a Receber', async () => {
    await expect(page.getByText('Marina Fictícia Devedora').first()).toBeVisible({ timeout: 15_000 });
  });

  await m.passo('procurar a ação de receber na linha', async () => {
    const linha = page.getByRole('row').filter({ hasText: 'Marina Fictícia Devedora' }).first();
    // "Receber" é link (leva o título à Visão Unificada) ou botão — os dois servem ao usuário.
    const receber = linha.getByRole('link', { name: /receb|baixa|quitar/i }).or(linha.getByRole('button', { name: /receb|baixa|quitar/i }));
    if ((await receber.count()) === 0) {
      m.achado('T2: Contas a Receber lista o devedor mas não tem ação de receber/baixar na linha — a baixa mora na Visão Unificada.');
      const link = page.getByRole('link', { name: /Vis[aã]o unificada|Lan[çc]amentos|Unificad/i }).first();
      if ((await link.count()) > 0 && (await link.isVisible())) {
        await m.clicar(link);
      } else {
        await m.contorno('/financeiro/unificado', 'sem link visível de Contas a Receber para a tela onde se dá baixa');
      }
    } else {
      await m.clicar(receber.first());
    }
  });

  await m.passo('localizar o título na Visão Unificada', async () => {
    const titulo = page.getByRole('row').filter({ hasText: 'Marina Fictícia Devedora' }).first();
    const filtro = page.getByPlaceholder(/Filtrar nesta lista/i);
    // Só filtra se o título não veio na tela (o link "Receber" já abre a Unificada filtrada).
    if (!(await apareceu(titulo)) && (await filtro.count()) > 0) {
      m.achado('T2: a Visão Unificada abriu sem o título na tela — foi preciso filtrar pelo nome.');
      await m.digitar(filtro, 'filtro da lista', 'Marina');
      await m.tecla('Enter');
    }
    await expect(page.getByRole('row').filter({ hasText: 'Marina Fictícia Devedora' }).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('clicar Recebi', async () => {
    const linha = page.getByRole('row').filter({ hasText: 'Marina Fictícia Devedora' }).first();
    await m.clicar(linha.getByRole('button', { name: /Recebi/i }));
    await expect(page.getByRole('button', { name: /Confirmar recebimento/i })).toBeVisible();
  });

  await m.passo('confirmar recebimento', async () => {
    const confirmar = page.getByRole('button', { name: /Confirmar recebimento/i });
    if (await confirmar.isDisabled()) {
      m.achado('T2: botão Confirmar recebimento desabilitado ao abrir (sem conta de destino?).');
    }
    await m.clicar(confirmar);
    await expect(confirmar).toBeHidden({ timeout: 20_000 });
    const linha = page.getByRole('row').filter({ hasText: 'Marina Fictícia Devedora' }).first();
    await expect(linha.getByRole('button', { name: /Recebi/i })).toHaveCount(0, { timeout: 20_000 });
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T3 · Oficina · abrir OS de caminhão, lançar peça e serviço, avançar etapa (OficinaAuto)', async ({ page }) => {
  const m = new Medidor(page, 'T3', 'Abrir OS de caminhão, lançar peça+serviço e avançar etapa');
  page.on('dialog', (d) => d.accept().catch(() => {}));
  const placa = `UXT${String(Date.now()).slice(-4)}`;
  await entrar(page, '/oficina-auto/producao-oficina');
  await expect(page.getByRole('link', { name: /Nova OS/i }).first()).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('Nova OS', async () => {
    await m.clicar(page.getByRole('link', { name: /Nova OS/i }).first());
    await expect(page).toHaveURL(/ordens-servico\/create/);
    // O formulário precisa estar desenhado antes de contar links (a URL muda antes do render).
    await expect(page.locator('#order_type')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('cadastrar o caminhão (não existe veículo)', async () => {
    const cadastrar = page.getByRole('link', { name: /Cadastrar veículo/i });
    if ((await cadastrar.count()) === 0) {
      m.achado('T3: com algum veículo já cadastrado, a OS não oferece atalho para cadastrar um novo — é preciso ir ao menu Veículos.');
      await m.contorno('/oficina-auto/veiculos/create', 'OS nova sem atalho para cadastrar veículo quando já existe outro');
    } else {
      m.defeito(`T3: a OS não deixa cadastrar o veículo ali mesmo — "${(await cadastrar.first().innerText()).trim()}" leva para outra tela e a OS começada se perde.`);
      await m.clicar(cadastrar);
    }
    await m.digitar(page.getByLabel(/Placa principal/i), 'placa', placa);
    await m.clicar(page.locator('#vehicle_type'));
    const caminhao = page.getByRole('option', { name: /caminh/i }).first();
    await m.clicar((await caminhao.count()) > 0 ? caminhao : page.getByRole('option').first());
    await m.clicar(page.getByRole('button', { name: /Salvar veículo/i }));
    await expect(page).toHaveURL(/\/oficina-auto\/veiculos\/\d+$/, { timeout: 20_000 });
  });

  await m.passo('voltar à OS pelo veículo', async () => {
    await m.clicar(page.getByRole('link', { name: /Nova OS/i }).first());
    await expect(page).toHaveURL(/ordens-servico\/create/);
  });

  await m.passo('preencher a OS e criar', async () => {
    const veiculo = page.getByRole('combobox').filter({ hasText: new RegExp(placa, 'i') });
    if ((await veiculo.count()) === 0) {
      await m.clicar(page.getByRole('combobox').filter({ hasText: /Selecione um veículo/i }));
      await m.digitar(page.getByPlaceholder(/Buscar por placa ou tipo/i), 'busca de veículo', placa);
      await m.clicar(page.getByRole('option', { name: new RegExp(placa, 'i') }).first());
    } else {
      m.achado('T3: vindo do veículo, a OS já abre com o veículo escolhido.');
    }
    await m.clicar(page.locator('#order_type'));
    await m.clicar(page.getByRole('option', { name: /Mecânica/i }));
    const cliente = page.getByRole('combobox').filter({ hasText: /Selecione o cliente/i });
    if ((await cliente.count()) > 0) {
      await m.clicar(cliente);
      await m.digitar(page.getByPlaceholder(/Buscar cliente/i), 'busca de cliente', 'Walk');
      await m.clicar(page.getByRole('option', { name: /Walk-In/i }).first());
    }
    await m.digitar(page.getByLabel(/Defeito \/ Observações/i), 'defeito', 'Vazamento no cilindro da caçamba');
    await m.clicar(page.getByRole('button', { name: /Criar OS/i }));
    await expect(page).toHaveURL(/\/oficina-auto\/ordens-servico\/\d+$/, { timeout: 20_000 });
  });

  const lancar = async (tipo: RegExp, desc: string, qtd: string, valor: string) => {
    await m.clicar(page.getByTestId('add-item-button'));
    const sheet = page.getByRole('dialog');
    await m.clicar(sheet.getByRole('button', { name: tipo }));
    const valorUnit = sheet.locator('#item-valor-unitario');
    await expect(valorUnit).toBeVisible();
    if ((await valorUnit.getAttribute('type')) === 'number' && !m.defeitos.some((d) => d.includes('#item-valor-unitario'))) {
      // type=number recusa a vírgula do pt-BR: o valor entra sem centavos.
      m.defeito(`T3: valor unitário (#item-valor-unitario) é <input type=number> com dica "${(await valorUnit.getAttribute('placeholder')) ?? ''}" — vírgula pt-BR é recusada.`);
    }
    await m.digitar(sheet.locator('#item-descricao'), `descrição ${desc}`, desc);
    await m.digitar(sheet.locator('#item-quantidade'), `quantidade ${desc}`, qtd);
    // Campo type=number com máscara "0,00": a vírgula do pt-BR não entra; só o número sem centavos.
    await m.digitar(sheet.locator('#item-valor-unitario'), `valor ${desc}`, valor);
    await m.clicar(sheet.getByRole('button', { name: /^Adicionar$/ }));
    await expect(page.getByText(desc).first()).toBeVisible({ timeout: 15_000 });
  };
  await m.passo('lançar peça', () => lancar(/^Peça/, 'Reparo de cilindro hidráulico', '1', '850'));
  await m.passo('lançar mão de obra', () => lancar(/^Mão de obra/, 'Mão de obra mecânica', '3', '120'));

  await m.passo('avançar etapa (pelo Quadro de OS)', async () => {
    const avancarNaOs = page.getByRole('button', { name: /Avançar|Iniciar diagn|Iniciar pipeline/i });
    if ((await avancarNaOs.count()) === 0) {
      m.defeito('T3: a tela da OS não tem ação de avançar etapa — é preciso voltar ao Quadro e abrir o card.');
    }
    const voltar = page.getByRole('link', { name: /Voltar/i }).first();
    if ((await voltar.count()) > 0 && (await voltar.isVisible())) {
      await m.clicar(voltar);
      await page.waitForLoadState('networkidle').catch(() => {});
    } else {
      m.achado('T3: a tela da OS não mostra "Voltar" a 1280 px — o caminho de volta é o menu lateral.');
    }
    if (!/producao-oficina|board/.test(page.url())) {
      const quadro = page.getByRole('link', { name: /Quadro|Produção/i }).first();
      if ((await quadro.count()) > 0 && (await quadro.isVisible())) await m.clicar(quadro);
      else await m.contorno('/oficina-auto/producao-oficina', '"Voltar" da OS leva à lista, não ao Quadro onde se avança a etapa');
    }
    const busca = page.getByPlaceholder(/Buscar OS, placa ou cliente/i);
    await m.teclar(busca, 'busca no quadro', placa);
    const card = page.getByRole('button').filter({ hasText: new RegExp(placa, 'i') }).first();
    await expect(card).toBeVisible({ timeout: 20_000 });
    await m.clicar(card);
    const drawer = page.getByRole('dialog');
    const iniciar = drawer.getByRole('button', { name: /Iniciar pipeline FSM/i });
    const dica = drawer.getByText(/Avançar p\//).first();
    const override = drawer.getByRole('button', { name: /Avançar mesmo assim/i });
    await expect(iniciar.or(dica).or(override).first()).toBeVisible({ timeout: 30_000 });
    if (await iniciar.isVisible()) {
      m.achado('T3: OS nova não entra sozinha no fluxo de etapas — é preciso clicar "Iniciar pipeline FSM".');
      await m.clicar(iniciar);
      await expect(dica.or(override).first()).toBeVisible({ timeout: 30_000 });
    }
    const texto = (await dica.isVisible()) ? await dica.textContent() : null;
    const acao = texto?.match(/Avançar p\/\s*[“"]?(.+?)[”"]?\s*$/)?.[1] ?? null;
    const botao = acao ? drawer.getByRole('button', { name: acao }).first() : null;
    if (botao && (await botao.isEnabled().catch(() => false))) await m.clicar(botao);
    else await m.clicar(override);
    await expect(page.getByText(/Etapa avançada|Transição aplicada/i).first()).toBeVisible({ timeout: 20_000 });
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T4 · Gráfica · orçamento de banner 3×1 m em lona com ilhós e link de aceite (ComunicacaoVisual)', async ({ page }) => {
  const m = new Medidor(page, 'T4', 'Orçamento de banner 3×1 m em lona com ilhós + link de aceite');
  await entrar(page, '/comunicacao-visual');
  await expect(page.getByLabel('Material').first()).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('escolher lona e medidas', async () => {
    const material = page.getByLabel('Material').first();
    const opcao = await material.locator('option', { hasText: /Lona Front/i }).first().getAttribute('value');
    if (!opcao) throw new Error('catálogo sem "Lona Front"');
    await material.selectOption(opcao);
    m.cliques += 2; // abrir a lista + escolher
    m.campos.add('material');
    await m.digitar(page.getByLabel('Descrição da peça').first(), 'descrição', 'Banner fachada');
    await m.digitar(page.getByLabel('Largura em metros').first(), 'largura', '3');
    await m.digitar(page.getByLabel('Altura em metros').first(), 'altura', '1');
  });

  await m.passo('ilhós (acabamento)', async () => {
    // Ilhós como item escolhível? Lido da tela: opção/linha com "ilhós". Sem isso, entra como R$ digitado.
    const ilhos = await page.getByText(/ilh[oó]s/i).count();
    const rotulo = ((await page.locator('label[for="extras"]').first().innerText().catch(() => '')) || '#extras').trim();
    if (ilhos === 0) {
      m.defeito(`T4: ilhós não é item escolhível — o vendedor calcula à parte e digita em "${rotulo}".`);
    }
    await m.digitar(page.locator('#extras'), 'acabamento R$', '24');
  });

  await m.passo('conferir no servidor', async () => {
    const salvar = page.getByRole('button', { name: /Salvar orçamento/i });
    if ((await salvar.count()) > 0 && (await salvar.isDisabled())) {
      m.achado('T4: "Salvar orçamento" está desabilitado antes de "Conferir no servidor" — clique a mais obrigatório.');
    }
    await m.clicar(page.getByRole('button', { name: /Conferir no servidor/i }));
    await expect(page.getByText(/Conferido:|Servidor:/i).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('salvar orçamento', async () => {
    await m.clicar(page.getByRole('button', { name: /Salvar orçamento/i }));
    await expect(page.locator('[data-contract="enviar-cliente"]')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('gerar link de aceite', async () => {
    await m.clicar(page.locator('[data-contract="enviar-cliente"]'));
    await expect(page.locator('#link-cliente')).toHaveValue(/^https?:\/\//, { timeout: 20_000 });
    const copiar = page.getByRole('button', { name: /Copiar link/i });
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']).catch(() => {});
    await m.clicar(copiar);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T5 · cadastro de cliente novo com CPF e endereço por CEP (Cliente)', async ({ page }) => {
  const m = new Medidor(page, 'T5', 'Cadastro de cliente novo com CPF e endereço por CEP');
  const nome = `Cliente UX ${String(Date.now()).slice(-5)}`;
  // A busca de CEP do servidor consulta um serviço externo; aqui a resposta é fixa (mede a TELA).
  await page.route('**/cliente/lookup/cep/**', (r) =>
    r.fulfill({ json: { logradouro: 'Rua das Flores', complemento: '', bairro: 'Centro', cidade: 'Tubarão', uf: 'SC' } }),
  );
  const salvos: number[] = [];
  page.on('response', (res) => {
    if (/\/cliente\/\d+/.test(res.url()) && ['PATCH', 'PUT', 'POST'].includes(res.request().method())) salvos.push(res.status());
  });
  await entrar(page, '/cliente?type=customer');
  await expect(page.getByRole('button', { name: /Novo cliente/i }).first()).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('Novo cliente', async () => {
    await m.clicar(page.getByRole('button', { name: /Novo cliente/i }).first());
    await expect(page.locator('#id-nome')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('nome e CPF', async () => {
    const pf = page.getByRole('radio', { name: 'Pessoa física' });
    if ((await pf.getAttribute('aria-checked')) !== 'true') {
      m.defeito('T5: o cadastro novo abre em "Pessoa jurídica" — cliente de balcão (CPF) exige trocar para Pessoa física.');
      await m.clicar(pf);
    }
    await m.digitar(page.locator('#id-nome'), 'nome', nome);
    await m.tecla('Tab');
    await m.digitar(page.locator('#id-doc'), 'CPF', cpfFicticio(String(Date.now()).slice(-9)));
    await m.tecla('Tab');
  });

  await m.passo('endereço pelo CEP', async () => {
    await m.clicar(page.getByRole('tab', { name: /Endereço/i }));
    const cep = page.locator('#ed-cep');
    await expect(cep).toBeVisible({ timeout: 15_000 });
    await m.digitar(cep, 'CEP', '88701000');
    await m.clicar(page.getByRole('button', { name: /Buscar CEP/i }));
    await expect(page.locator('#ed-cidade')).toHaveValue(/Tubar/, { timeout: 15_000 });
    await m.digitar(page.locator('#ed-numero'), 'número', '100');
    await m.tecla('Tab');
  });

  await m.passo('fechar e ver o cliente na lista', async () => {
    await page.waitForTimeout(1500); // autosave por campo (debounce)
    const ruins = salvos.filter((s) => s >= 400);
    if (ruins.length > 0) throw new Error(`autosave devolveu ${ruins.join(',')}`);
    if (salvos.length === 0) m.achado('T5: nenhuma gravação observada por URL /cliente/{id} — conferir pelo nome na lista.');
    await m.clicar(page.getByRole('dialog').getByRole('button', { name: 'Fechar' }).first());
    await expect(page.getByRole('dialog')).toHaveCount(0, { timeout: 10_000 });
    const naLista = page.getByRole('row').filter({ hasText: nome }).first();
    if (!(await apareceu(naLista, 5_000))) {
      m.achado('T5: depois de fechar o cadastro, o cliente novo não aparece na lista até buscar por ele.');
      await m.teclar(page.getByPlaceholder(/Buscar nome, CNPJ\/CPF/i), 'busca de cliente', nome);
      await m.tecla('Enter');
    }
    const achou = page.getByText(nome).first();
    if (!(await apareceu(achou))) {
      // O rascunho do "Novo cliente" nasce com type=customer mas SEM o papel is_customer, e a aba
      // Clientes filtra pelo papel (PessoaEscopo::papel). A Larissa só o acha em "Todos".
      m.defeito('T5: o cliente criado em "Novo cliente" NÃO aparece na aba Clientes nem na busca dela — só em "Todos".');
      await m.clicar(page.getByText(/^Todos\s*\d*$/).first());
      await page.waitForLoadState('networkidle').catch(() => {});
      const busca = page.getByPlaceholder(/Buscar nome, CNPJ\/CPF/i);
      if (!(await apareceu(page.getByText(nome).first(), 5_000))) {
        await m.teclar(busca, 'busca de cliente (Todos)', nome);
        await m.tecla('Enter');
      }
    }
    await expect(page.getByText(nome).first()).toBeVisible({ timeout: 20_000 });
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T6 · consultar uma venda e reimprimir (Sells/Index)', async ({ page }) => {
  const m = new Medidor(page, 'T6', 'Consultar uma venda e reimprimir');
  await page.addInitScript(() => {
    window.print = () => {
      (window as unknown as { __imprimiu?: boolean }).__imprimiu = true;
    };
  });
  // A lista vem de fetch('/sells-list-json') DEPOIS do render: o teste espera essa resposta antes
  // de ler a tela (antes lia a lista vazia e atribuía à visão "Hoje" um defeito que era do teste).
  const respostaLista = page
    .waitForResponse((r) => r.url().includes('/sells-list-json'), { timeout: 45_000 })
    .catch(() => null);
  await entrar(page, '/sells');
  await expect(page.getByRole('heading', { name: 'Vendas' })).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  // Linha de venda = linha com o ícone de imprimir (cabeçalho e "lista vazia" não têm).
  const linhaVenda = page.getByRole('row').filter({ has: page.getByTitle('Imprimir recibo (R)') }).first();
  let imprimiuPeloIcone = false;

  await m.passo('achar a venda na lista', async () => {
    const resp = await respostaLista;
    const json = resp ? await resp.json().catch(() => null) : null;
    const linhasResposta = Array.isArray(json?.data) ? json.data.length : null;
    if (!(await apareceu(linhaVenda, 10_000))) {
      // A venda da T1 é de hoje. Se a visão inicial não a mostra, o que a tela diz é registrado.
      const visao = page.getByRole('button', { name: /^Hoje\s*▾?$/ });
      const todas = await page.getByText(/^Todas\s*\d*$/).first().innerText().catch(() => '?');
      m.defeito(
        `T6: a lista abriu sem a venda (resposta de /sells-list-json com ${linhasResposta ?? '?'} linha(s); pílula "${todas.replace(/\s+/g, ' ')}") — foi preciso trocar a visão.`,
      );
      await m.clicar(visao);
      await m.clicar(page.locator('[data-contract="saved-tree"]').getByText('Todas', { exact: true }));
    }
    await expect(linhaVenda).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('imprimir pelo ícone da linha', async () => {
    const icone = linhaVenda.getByTitle('Imprimir recibo (R)');
    await m.clicar(icone);
    imprimiuPeloIcone = await expect(page.locator('#sale-receipt-print-iframe'))
      .toBeAttached({ timeout: 10_000 })
      .then(
        () => true,
        () => false,
      );
    if (!imprimiuPeloIcone) {
      m.defeito('T6: o ícone "Imprimir recibo (R)" da linha não gerou o recibo em 10 s — clique perdido.');
    }
  });

  if (!imprimiuPeloIcone) {
    await m.passo('abrir a venda', async () => {
      if ((await page.getByRole('dialog').count()) === 0) {
        await m.clicar(linhaVenda);
      }
      await expect(page.getByRole('button', { name: /^Imprimir$/ })).toBeVisible({ timeout: 20_000 });
    });

    await m.passo('reimprimir recibo', async () => {
      await m.clicar(page.getByRole('button', { name: /^Imprimir$/ }));
      await m.clicar(page.getByRole('menuitem', { name: /Recibo \/ fatura/i }));
      await expect(page.locator('#sale-receipt-print-iframe')).toBeAttached({ timeout: 20_000 });
    });
  }

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T7 — barra de abas do Financeiro. Quem procura "os relatórios do período" lê a aba "DRE /
// Relatórios" (rótulo do protótipo) e espera achá-los dali. Até 2026-12-10 a aba abria só a DRE e
// os relatórios (/financeiro/relatorios: DRE gerencial, fluxo projetado × realizado, resumo) ficavam
// no `⋯`. Fonte: Relatorios/Index.charter.md + análise da barra medida em prod (PR #12184).
test('T7 · Larissa · abrir os relatórios do período a partir da Visão unificada (Financeiro)', async ({ page }) => {
  const m = new Medidor(page, 'T7', 'Abrir os relatórios do período a partir da Visão unificada');
  await entrar(page, '/financeiro/unificado');
  const barra = page.getByRole('tablist', { name: 'Visão da página' });
  await expect(barra.getByRole('tab', { name: /DRE \/ Relat/ })).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('clicar na aba DRE / Relatórios', async () => {
    await m.clicar(barra.getByRole('tab', { name: /DRE \/ Relat/ }));
    await expect(page).toHaveURL(/\/financeiro\/dre/, { timeout: 20_000 });
  });

  await m.passo('achar Relatórios a partir da DRE', async () => {
    const aba = barra.getByRole('tab', { name: /^Relat[óo]rios$/ });
    if (await apareceu(aba, 5_000)) {
      await m.clicar(aba);
    } else {
      m.defeito('T7: a aba "DRE / Relatórios" abre só a DRE e não mostra Relatórios na barra — fica escondido no ⋯.');
      const mais = page.getByRole('button', { name: /^Mais \d+ op/ });
      if (await apareceu(mais, 3_000)) {
        await m.clicar(mais);
        await m.clicar(page.getByRole('menuitem', { name: /^Relat[óo]rios$/ }));
      } else {
        await m.contorno('/financeiro/relatorios', 'sem caminho na tela da DRE para os relatórios do período');
      }
    }
    await expect(page).toHaveURL(/\/financeiro\/relatorios/, { timeout: 20_000 });
  });

  await m.passo('a tela de relatórios abre com a barra do Financeiro', async () => {
    await expect(page.getByRole('heading', { name: /Relat[óo]rios/ }).first()).toBeVisible({ timeout: 20_000 });
    if (!(await apareceu(barra.getByRole('tab', { name: /DRE \/ Relat/ }), 5_000))) {
      m.defeito('T7: a tela de relatórios abriu sem a barra de abas do Financeiro.');
    }
  });

  await finalizar(m);
});
