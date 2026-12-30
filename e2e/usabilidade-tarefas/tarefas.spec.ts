import { test, expect, type Locator, type Page } from '@playwright/test';
import { USER_98, USER_FINANCEIRO_98, apareceu, banco, brl, cpfFicticio, entrar, finalizar } from './comum';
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
// - T8 em diante: UMA SEMANA DE UMA GRÁFICA PEQUENA (comunicação visual) no mesmo tenant 98 — vendedor,
//   produção, financeiro a 1280 px e o dono no celular (390×844) com o gerente (motor da Forja).
//   Encadeadas: a T8 cria a OS que a T11 libera (aprovação da arte, na ficha) e leva pelas etapas e a T12 agenda; a T9 aprova a arte que
//   libera a Impressão da T10. Nota fiscal só até a prévia (o botão de emitir NUNCA é clicado);
//   cobrança só até o botão (nada é emitido nem enviado). O último teste prova que o tenant 99 não
//   vê os dados "UX98". Fontes das metas: tabela T8+ do USABILIDADE-POR-TAREFA.md.

// Fuso do servidor (config/app.php). Sem ele o navegador fica no fuso do runner, UTC: das 21h à meia-noite
// de Brasília a visão "Hoje" da T6 procurava o dia seguinte e não achava a venda que a T1 acabou de criar.
// Vale também para os contextos abertos com browser.newContext (T7, T9 e T17).
test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.setTimeout(240_000);

/** Link de aceite gerado na T4; a T7 o abre como o cliente (CI roda com 1 worker, na ordem do arquivo). */
let linkAceiteT4: string | null = null;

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
  // Desde 2026-12-10 /financeiro/contas-receber redireciona para a aba A receber da Unificada.
  await entrar(page, '/financeiro/contas-receber');
  await expect(page).toHaveURL(/\/financeiro\/unificado\?lente=receber/, { timeout: 20_000 });
  m.iniciar();

  // A antiga parada na Contas a Receber (achar o devedor e procurar a ação de receber) sumiu:
  // o redirect já abre a tela onde mora o "Recebi".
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
    await m.clicar(page.getByRole('link', { name: /Abrir OS/i }).first());
    await expect(page).toHaveURL(/ordens-servico\/create/);
  });

  await m.passo('preencher a OS e criar', async () => {
    const veiculo = page.getByRole('button', { name: new RegExp(`Trocar o veículo ${placa}`, 'i') });
    if ((await veiculo.count()) === 0) {
      await m.digitar(page.getByLabel(/Buscar por placa, modelo ou cliente/i), 'busca de veículo', placa);
      await m.clicar(page.getByRole('list', { name: 'Veículos encontrados' }).getByRole('button', { name: new RegExp(placa, 'i') }).first());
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
    await m.digitar(page.locator('#notes'), 'defeito', 'Vazamento no cilindro da caçamba');
    await m.clicar(page.getByRole('button', { name: /Abrir OS/i }));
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
    const avancarNaOs = page.getByRole('button', { name: /Avançar|Iniciar diagn|Iniciar o fluxo/i });
    if ((await avancarNaOs.count()) === 0) {
      m.defeito('T3: a tela da OS não tem ação de avançar etapa — é preciso voltar ao Quadro e abrir o card.');
    }
    const voltar = page.getByRole('link', { name: /‹ Ordens de serviço/i }).first();
    if ((await voltar.count()) > 0 && (await voltar.isVisible())) {
      await m.clicar(voltar);
      await page.waitForLoadState('networkidle').catch(() => {});
    } else {
      m.achado('T3: a tela da OS não mostra a volta para Ordens de serviço a 1280 px — o caminho de volta é o menu lateral.');
    }
    if (!/producao-oficina|board/.test(page.url())) {
      const quadro = page.getByRole('link', { name: /Pátio|Produção/i }).first();
      if ((await quadro.count()) > 0 && (await quadro.isVisible())) await m.clicar(quadro);
      else await m.contorno('/oficina-auto/producao-oficina', '"Voltar" da OS leva à lista, não ao Quadro onde se avança a etapa');
    }
    const busca = page.getByPlaceholder(/Placa, cliente, serviço ou número/i);
    await m.teclar(busca, 'busca no quadro', placa);
    const card = page.getByRole('button').filter({ hasText: new RegExp(placa, 'i') }).first();
    await expect(card).toBeVisible({ timeout: 20_000 });
    await m.clicar(card);
    const drawer = page.getByRole('dialog');
    const iniciar = drawer.getByRole('button', { name: 'Iniciar o fluxo' });
    const avancar = drawer.getByTestId('os-avancar-etapa');
    const override = drawer.getByRole('button', { name: /Avançar mesmo assim/i });
    await expect(iniciar.or(avancar).first()).toBeVisible({ timeout: 30_000 });
    if (await iniciar.isVisible()) {
      m.achado('T3: OS nova não entra sozinha no fluxo de etapas — é preciso clicar "Iniciar o fluxo".');
      await m.clicar(iniciar);
      await expect(avancar).toBeVisible({ timeout: 30_000 });
    }
    await expect(async () => {
      expect((await avancar.isEnabled()) || (await override.isVisible())).toBe(true); // a tela terminou de reler
    }).toPass({ timeout: 30_000 });
    await m.clicar((await avancar.isEnabled()) ? avancar : override);
    await expect(page.getByText(/A OS mudou de etapa/i).first()).toBeVisible({ timeout: 20_000 });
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
    // UC-CVSAL-07: "Salvar orçamento" confere no mesmo clique. Só clica em "Conferir" se o botão
    // de salvar ainda vier desligado (o atrito antigo, que fica registrado como achado).
    const salvar = page.getByRole('button', { name: /Salvar orçamento/i });
    if ((await salvar.count()) > 0 && (await salvar.isDisabled())) {
      m.achado('T4: "Salvar orçamento" está desabilitado antes de "Conferir" — clique a mais obrigatório.');
      await m.clicar(page.getByRole('button', { name: /^Conferir$/i }));
      await expect(page.getByText(/Conferido:|Servidor:/i).first()).toBeVisible({ timeout: 20_000 });
    }
  });

  await m.passo('salvar orçamento', async () => {
    await m.clicar(page.getByRole('button', { name: /Salvar orçamento/i }));
    await expect(page.locator('[data-contract="enviar-cliente"]')).toBeVisible({ timeout: 20_000 });
    // A conferência do servidor aparece na tela depois de salvar (o total oficial).
    await expect(page.getByText(/Conferido:|Servidor:/i).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('gerar link de aceite', async () => {
    await m.clicar(page.locator('[data-contract="enviar-cliente"]'));
    await expect(page.locator('#link-cliente')).toHaveValue(/^https?:\/\//, { timeout: 20_000 });
    linkAceiteT4 = await page.locator('#link-cliente').inputValue(); // a T7 abre este link como o cliente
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
// T7 — prova a promessa de venda "aprovado, vira OS sem redigitar" (memory/requisitos/Cms/
// TEXTOS-DE-VENDA.md, comunicação visual Micro). Fonte: AceitePublico.casos.md UC-CVACEP-03.
// O cliente abre o link da T4 SEM login e aceita; a medição é do lado do cliente (aceitar, nome e confirmar: UC-CVACEP-12).
// Depois, fora da medição, confere que a OS nasceu na lista de Ordens do vendedor.
test('T7 · Gráfica · cliente aceita o orçamento pelo link e vira OS (ComunicacaoVisual)', async ({ page, browser }) => {
  // Lista de OS do vendedor ANTES do aceite (fora da medição: só conta quantas há).
  await entrar(page, '/comunicacao-visual/ordens');
  const linhasOs = page.locator('[data-contract="lista"] tbody tr').filter({ hasNotText: /Nenhuma OS/i });
  await expect(page.locator('[data-contract="lista"] table')).toBeVisible({ timeout: 20_000 });
  const antes = await linhasOs.count();

  const cliente = await browser.newContext({ viewport: { width: 1280, height: 800 }, locale: 'pt-BR' });
  const pc = await cliente.newPage();
  const m = new Medidor(pc, 'T7', 'Cliente aceita o orçamento pelo link e vira OS');
  try {
    await m.passo('abrir o link de aceite (sem login)', async () => {
      if (!linkAceiteT4) throw new Error('a T4 não gerou o link de aceite — T7 depende dela');
      await pc.goto(linkAceiteT4);
      await expect(pc.locator('[data-contract="aceite-publico"]')).toBeVisible({ timeout: 20_000 });
      m.iniciar();
    });

    await m.passo('aceitar o orçamento', async () => {
      await m.clicar(pc.getByRole('button', { name: /Aceitar orçamento/i }));
      await m.digitar(pc.getByLabel('Seu nome completo'), 'nome de quem aceita', 'Cliente da Padaria');
      await m.clicar(pc.getByRole('button', { name: 'Confirmar o aceite' }));
      await expect(pc.locator('[data-contract="feito"]')).toBeVisible({ timeout: 20_000 });
    });

    await m.passo('a OS aparece para o vendedor', async () => {
      await page.reload();
      await expect(page.locator('[data-contract="lista"] table')).toBeVisible({ timeout: 20_000 });
      const nasceu = await expect(linhasOs).toHaveCount(antes + 1, { timeout: 15_000 }).then(() => true, () => false);
      if (!nasceu) {
        const agora = await linhasOs.count();
        m.defeito(`T7: o cliente aceitou, mas a lista de Ordens tem ${agora} OS (antes ${antes}) — a OS não apareceu para o vendedor.`);
        throw new Error('OS não nasceu do aceite');
      }
    });

    await finalizar(m);
  } finally {
    await cliente.close();
  }
});

// ═══════════════════════════════════════════════════════════════════════════════════════════════
// SEMANA DA GRÁFICA (T8+) — uma semana de uma gráfica pequena de comunicação visual no tenant 98.
// Dados: VisregUsabilidadeTarefasSeeder (bloco "semana da gráfica"). Metas e fontes: tabela T8+ do
// memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md. Todas as personas entram com o user 98
// (dono e admin da empresa fictícia): o teste mede a TELA, não a permissão de cada papel.
// ═══════════════════════════════════════════════════════════════════════════════════════════════

/** Número da OS criada na T8 (a T11 a leva pelas etapas e a T12 agenda a instalação). */
let osT8: string | null = null;

/** Texto literal dentro de RegExp (número de OS tem hífen; nome tem acento). */
const literal = (s: string) => new RegExp(s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));

/** Caixa do instalador fictício na Equipe da agenda (Radix Checkbox dentro do <label> com o nome). */
function instalador(page: Page): Locator {
  return page.getByRole('checkbox', { name: /Ícaro/ }).or(page.locator('label', { hasText: 'Ícaro' }).getByRole('checkbox')).first();
}

/**
 * Linha da lista de Ordens da OS da T8 ou, sem ela, a primeira OS que ainda vai para a Produção: a que já pode ir, ou a
 * que espera a arte (a lista mostra "Resolver" no lugar do botão).
 */
function linhaDaOs(page: Page): Locator {
  if (osT8) return page.getByRole('row').filter({ hasText: literal(osT8) }).first();
  const aindaVai = page.getByRole('button', { name: 'Mandar para Produção' }).or(page.getByRole('link', { name: 'Resolver', exact: true }));
  return page.getByRole('row').filter({ has: aindaVai }).first();
}

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T8 · Gráfica · vendedor · adesivo de vitrine com laminação, aprovado e virando OS (ComunicacaoVisual)', async ({ page }) => {
  const m = new Medidor(page, 'T8', 'Orçamento de adesivo de vitrine com laminação, aprovado e virando OS');
  await entrar(page, '/comunicacao-visual');
  await expect(page.getByLabel('Material').first()).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('escolher o cliente', async () => {
    // UC-CVOS-12: sem cliente, "Aprovar e criar OS" fica travado.
    await m.digitar(page.getByLabel('Buscar cliente'), 'cliente', 'Walk');
    // Pela lista da busca: a tela tem <select>, e a primeira opção dele fica escondida.
    await m.clicar(page.getByRole('listbox').getByRole('option').first());
  });

  await m.passo('escolher o vinil e as medidas', async () => {
    const material = page.getByLabel('Material').first();
    const opcao = await material.locator('option', { hasText: /Vinil Adesivo/i }).first().getAttribute('value');
    if (!opcao) throw new Error('catálogo sem "Vinil Adesivo"');
    await material.selectOption(opcao);
    m.cliques += 2; // abrir a lista + escolher
    m.campos.add('material');
    await m.digitar(page.getByLabel('Descrição da peça').first(), 'descrição', 'Adesivo vitrine padaria');
    await m.digitar(page.getByLabel('Largura em metros').first(), 'largura', '2');
    await m.digitar(page.getByLabel('Altura em metros').first(), 'altura', '1.5');
  });

  await m.passo('laminação fosca (acabamento do catálogo)', async () => {
    const lista = page.getByLabel('Adicionar acabamento à peça').first();
    if (!(await apareceu(lista, 5_000))) {
      m.defeito('T8: a peça não oferece "+ Acabamento" — a laminação entra como valor digitado em "outros acréscimos".');
      await m.digitar(page.locator('#extras'), 'acabamento digitado', '54');
      return;
    }
    const opcao = await lista.locator('option', { hasText: /Lamina/i }).first().getAttribute('value');
    if (!opcao) throw new Error('catálogo de acabamentos sem "Laminação fosca"');
    await lista.selectOption(opcao);
    m.cliques += 2;
    m.campos.add('acabamento');
    await expect(page.getByRole('button', { name: /Tirar Lamina/i }).first()).toBeVisible({ timeout: 10_000 });
  });

  await m.passo('conferir no servidor', async () => {
    await m.clicar(page.getByRole('button', { name: /^Conferir$/i }));
    await expect(page.getByText(/Conferido:|Servidor:/i).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('salvar orçamento', async () => {
    await m.clicar(page.getByRole('button', { name: /Salvar orçamento/i }));
    await expect(page.getByRole('button', { name: /Aprovar e criar OS/i })).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('aprovar e criar a OS (dois passos)', async () => {
    await m.clicar(page.getByRole('button', { name: /Aprovar e criar OS/i }));
    await m.clicar(page.getByRole('button', { name: /Confirmar: aprovar/i }));
    const criada = page.locator('[data-contract="os-criada"]');
    await expect(criada).toBeVisible({ timeout: 20_000 });
    // O aviso escreve o número como a OS o traz: "OS-2026-00002 criada" (ou "OS 123 criada", na numeração sem prefixo).
    const aviso = await criada.innerText();
    osT8 = (aviso.match(/(OS-\S+)\s+criada/) ?? aviso.match(/OS\s+(\S+)\s+criada/) ?? [])[1] ?? null;
    if (!osT8) m.achado('T8: a OS foi criada, mas o número não aparece no aviso "Aprovado · OS … criada".');
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T9 — a prova já foi mandada ao cliente (o seeder simula o designer: a 1ª solicitação só existe pela
// API, a tela não tem botão — ver achados do doc). O PCP reenvia o link pela fila do Painel e o
// cliente aprova no celular, sem login. Mede os 2 cliques: o do PCP e o do cliente.
test('T9 · Gráfica · produção · reenviar a prova pela fila e o cliente aprovar a arte (Producao/Painel)', async ({ page, browser, baseURL }) => {
  const m = new Medidor(page, 'T9', 'Reenviar a prova da arte e o cliente aprovar pelo link');
  await entrar(page, '/producao/painel');
  const fila = page.locator('[data-contract="producao-painel-fila-arte"]');
  await expect(fila).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  let caminho = '';
  await m.passo('reenviar o link da prova', async () => {
    const linha = fila.locator('li').filter({ hasText: /Aguardando cliente/i }).first();
    await expect(linha, 'fila de arte sem OS aguardando o cliente (seed da OP falhou?)').toBeVisible({ timeout: 20_000 });
    await m.clicar(linha.getByRole('button', { name: /Reenviar link/i }));
    const aviso = page.getByRole('status').filter({ hasText: /Mande este link|WhatsApp/i }).first();
    await expect(aviso).toBeVisible({ timeout: 20_000 });
    const link = (await aviso.locator('code').innerText().catch(() => '')).trim();
    if (!link) throw new Error('o Painel não mostrou o link para mandar ao cliente');
    m.achado('T9: sem WhatsApp ligado, o Painel mostra o link e o PCP precisa copiar e mandar ele mesmo.');
    caminho = new URL(link, baseURL).pathname;
  });

  const cliente = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 }, locale: 'pt-BR' });
  const pc = await cliente.newPage();
  try {
    await m.passo('cliente aprova a arte no celular', async () => {
      await pc.goto(caminho);
      await expect(pc.getByRole('heading', { name: /Aprovação da arte/i })).toBeVisible({ timeout: 20_000 });
      await m.clicar(pc.getByRole('button', { name: /Aprovar a arte/i }));
      await expect(pc.getByText(/Arte aprovada/i).first()).toBeVisible({ timeout: 20_000 });
    });
  } finally {
    await cliente.close();
  }

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T10 · Gráfica · operador · iniciar e concluir a Impressão liberada pela arte (Producao/Apontamento)', async ({ page }) => {
  const m = new Medidor(page, 'T10', 'Operador inicia e conclui a etapa de Impressão');
  await entrar(page, '/producao/apontamento');
  const minhas = page.getByRole('region', { name: 'Minhas etapas de hoje' }).or(page.locator('section[aria-label="Minhas etapas de hoje"]')).first();
  await expect(minhas).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('iniciar a Impressão', async () => {
    // Só a OP do PCP (número "OP <id>"); OS da comunicação visual também pode ter etapa de impressão.
    const etapa = minhas.getByRole('button', { name: /^OP .*Impress[aã]o · (iniciar|retomar)/i }).first();
    if (!(await apareceu(etapa, 15_000))) {
      const vistas = await minhas.getByRole('button').allInnerTexts().catch(() => []);
      throw new Error(`a Impressão não está em "Minhas etapas de hoje" (vistas: ${vistas.join(' | ') || 'nenhuma'}) — a T9 aprovou a arte?`);
    }
    await m.clicar(etapa);
    await expect(page.getByRole('button', { name: /Concluir etapa/i })).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('concluir a etapa', async () => {
    await m.clicar(page.getByRole('button', { name: /Concluir etapa/i }));
    await expect(page.getByRole('button', { name: /Concluir etapa/i })).toHaveCount(0, { timeout: 20_000 });
    await expect(minhas.getByRole('button', { name: /^OP .*Impress[aã]o · iniciar/i })).toHaveCount(0, { timeout: 20_000 });
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T11 · Gráfica · PCP · levar a OS da arte até a instalação (ComunicacaoVisual/Ordens)', async ({ page }) => {
  const m = new Medidor(page, 'T11', 'Levar a OS da arte até a instalação, uma etapa por vez');
  await entrar(page, '/comunicacao-visual/ordens');
  await expect(page.locator('[data-contract="lista"] table')).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  if (!osT8) m.achado('T11: a T8 não deixou o número da OS — usada a primeira OS que pode ir para a Produção.');

  // US-COMVIS-082 e 088: com "Só produzir com arte e sinal" ligada (o padrão de quem tem o pacote), a OS nova fica parada
  // até alguém registrar quem do cliente aprovou a arte. A lista diz o motivo e leva à ficha (UC-CVFIC-14); o registro é
  // lá (UC-CVLIB-01). OS que já pode produzir (função desligada na empresa, ou arte aprovada numa tentativa anterior) pula o passo.
  // Quem registrou a aprovação segue pela própria ficha, que tem os mesmos botões de etapa: voltar à lista seria um clique a mais.
  let naFicha = false;
  await m.passo('registrar a aprovação da arte', async () => {
    const linha = linhaDaOs(page);
    await expect(linha, 'OS da T8 não está na lista de Ordens em aberto').toBeVisible({ timeout: 20_000 });
    if (!osT8) osT8 = ((await linha.getByRole('link').first().innerText().catch(() => '')).trim() || null);
    const resolver = linha.getByRole('link', { name: 'Resolver', exact: true });
    const produzir = linha.getByRole('button', { name: 'Mandar para Produção', exact: true });
    await expect(resolver.or(produzir).first(), 'a lista não oferece "Resolver" nem "Mandar para Produção" para a OS').toBeVisible({ timeout: 20_000 });
    if (!(await resolver.isVisible())) return;
    await m.clicar(resolver);
    await expect(page).toHaveURL(/\/comunicacao-visual\/ordens\/\d+/, { timeout: 20_000 });
    const cartao = page.locator('[data-contract="para-produzir"]');
    await m.digitar(cartao.getByLabel('Quem do cliente aprovou a arte'), 'quem aprovou a arte', 'Marina, dona da loja');
    const registrar = cartao.getByRole('button', { name: 'Registrar aprovação', exact: true });
    // Sem arquivo na OS a ficha pede também como a arte foi aprovada: o botão só liga com os dois campos.
    if (await registrar.isDisabled()) {
      await m.digitar(cartao.getByLabel('Como a arte foi aprovada fora do sistema'), 'como a arte foi aprovada', 'Viu a prova impressa na loja');
    }
    await m.clicar(registrar);
    await expect(cartao.getByText('Aprovada', { exact: true }).first(), 'a ficha não mostrou a arte como aprovada').toBeVisible({ timeout: 20_000 });
    naFicha = true;
  });

  /** Onde estão os botões de etapa da OS agora: no bloco da ficha ou na linha dela na lista. */
  const botoesDeEtapa = (): Locator => (naFicha ? page.locator('[data-contract="avancar"]') : linhaDaOs(page));

  const etapas: Array<[string, string]> = [
    ['Mandar para Produção', 'Mandar para Acabamento'],
    ['Mandar para Acabamento', 'Marcar pronta para entrega'],
    ['Marcar pronta para entrega', 'Mandar para Instalação'],
    ['Mandar para Instalação', 'Marcar entregue'],
  ];
  for (const [botao, proximo] of etapas) {
    await m.passo(botao, async () => {
      const alvo = botoesDeEtapa().getByRole('button', { name: botao, exact: true });
      if (naFicha) {
        // Na ficha a etapa que seria recusada fica travada com o motivo escrito embaixo: o erro diz o motivo, não só "não clicou".
        const livre = await expect(alvo).toBeEnabled({ timeout: 20_000 }).then(() => true, () => false);
        if (!livre) {
          const motivo = (await page.locator('[data-contract="avancar"] p').allInnerTexts().catch(() => [])).join(' | ');
          throw new Error(`a ficha não liberou "${botao}"${motivo ? ` — a tela disse: ${motivo}` : ' (o botão não apareceu ou ficou travado sem motivo)'}`);
        }
      } else {
        const linha = linhaDaOs(page);
        await expect(linha, 'OS da T8 não está na lista de Ordens em aberto').toBeVisible({ timeout: 20_000 });
        if (!osT8) osT8 = ((await linha.getByRole('link').first().innerText().catch(() => '')).trim() || null);
      }
      await m.clicar(alvo);
      const depois = botoesDeEtapa().getByRole('button', { name: proximo, exact: true });
      if (!(await apareceu(depois, 20_000))) {
        const alerta = (await page.getByRole('alert').allInnerTexts().catch(() => [])).join(' | ');
        throw new Error(`a OS não andou depois de "${botao}"${alerta ? ` — a tela disse: ${alerta}` : ''}`);
      }
    });
  }

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T12 · Gráfica · PCP · agendar a instalação da OS e abrir a tela do instalador (ComunicacaoVisual/Agenda)', async ({ page }) => {
  const m = new Medidor(page, 'T12', 'Agendar a instalação da OS e abrir a instalação');
  await entrar(page, '/comunicacao-visual/ordens');
  await expect(page.locator('[data-contract="lista"] table')).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('abrir a ficha da OS', async () => {
    const linha = osT8
      ? page.getByRole('row').filter({ hasText: literal(osT8) }).first()
      : page.getByRole('row').filter({ hasText: /Instala/ }).filter({ has: page.getByRole('link') }).first();
    await expect(linha, 'OS da T11 não está na lista').toBeVisible({ timeout: 20_000 });
    const numero = linha.getByRole('link').first();
    if (!osT8) osT8 = (await numero.innerText()).trim();
    await m.clicar(numero);
    await expect(page).toHaveURL(/\/comunicacao-visual\/ordens\/\d+/, { timeout: 20_000 });
  });

  await m.passo('ir para a agenda pela ficha', async () => {
    await m.clicar(page.getByRole('link', { name: /Agendar instalação/i }).first());
    await expect(page).toHaveURL(/\/comunicacao-visual\/agenda\?os=\d+/, { timeout: 20_000 });
    await expect(page.locator('#ag-os')).toBeVisible({ timeout: 20_000 });
    if (osT8 && !(await page.locator('#ag-os').innerText()).includes(osT8)) {
      m.defeito('T12: a agenda aberta pela ficha não veio com a OS escolhida — foi preciso escolher de novo.');
      await m.clicar(page.locator('#ag-os'));
      await m.clicar(page.getByRole('option', { name: literal(osT8) }).first());
    }
  });

  await m.passo('marcar o instalador e agendar', async () => {
    await m.clicar(instalador(page));
    await m.clicar(page.getByRole('button', { name: 'Agendar', exact: true }));
    const ok = page.getByRole('status').filter({ hasText: /Instalação agendada/i }).first();
    const bloqueio = page.locator('[data-contract="bloqueio"]');
    await expect(ok.or(bloqueio).first()).toBeVisible({ timeout: 20_000 });
    if (await bloqueio.isVisible()) {
      // Reexecução do teste (retry) no mesmo banco: o horário padrão já está ocupado pela 1ª tentativa.
      m.achado('T12: horário padrão (08:00) já ocupado — a agenda recusou e foi preciso trocar a hora.');
      await m.digitar(page.locator('#ag-inicio'), 'início', '14:00');
      await m.digitar(page.locator('#ag-fim'), 'fim', '16:00');
      await m.clicar(instalador(page));
      await m.clicar(page.getByRole('button', { name: 'Agendar', exact: true }));
      await expect(ok).toBeVisible({ timeout: 20_000 });
    }
  });

  await m.passo('abrir a instalação na grade da semana', async () => {
    const bloco = page.getByRole('link', { name: osT8 ? literal(osT8) : /OS / }).first();
    await expect(bloco, 'a instalação agendada não apareceu na grade da semana').toBeVisible({ timeout: 20_000 });
    await m.clicar(bloco);
    await expect(page).toHaveURL(/\/comunicacao-visual\/instalacoes\/\d+/, { timeout: 20_000 });
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
test('T13 · Gráfica · compras · lançar a compra de vinil já recebida (Compras → Nova compra)', async ({ page }) => {
  const m = new Medidor(page, 'T13', 'Lançar a compra de vinil que chegou do fornecedor');
  await entrar(page, '/compras');
  await expect(page.getByRole('heading', { name: 'Compras', level: 1 })).toBeVisible({ timeout: 20_000 });
  m.iniciar();

  await m.passo('Nova compra', async () => {
    await m.clicar(page.getByRole('button', { name: /Nova compra/i }).first());
    await expect(page.locator('[data-contract="purchase-dados-gerais"]')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('filial', async () => {
    // UC-PURCRE-21: com uma filial só, a compra já abre com ela marcada.
    if (!/Selecione uma filial/i.test(await page.locator('#location_id').innerText())) {
      m.achado('T13: a empresa tem uma filial só e a compra já abre com ela marcada.');
      return;
    }
    await m.clicar(page.locator('#location_id'));
    const opcoes = page.getByRole('option').filter({ hasNotText: /Selecione uma filial/i });
    await expect(opcoes.first()).toBeVisible({ timeout: 10_000 });
    if ((await opcoes.count()) === 1) {
      m.defeito('T13: a empresa tem uma filial só e a compra abre sem ela — escolher a filial é clique obrigatório.');
    }
    await m.clicar(opcoes.first());
  });

  await m.passo('fornecedor', async () => {
    await m.teclar(page.getByPlaceholder('Buscar fornecedor pelo nome…'), 'fornecedor', 'Vinil');
    await m.clicar(page.getByRole('option', { name: /Distribuidora de Vinil/i }).first());
    await expect(page.getByTestId('fornecedor-escolhido')).toBeVisible({ timeout: 10_000 });
  });

  await m.passo('status Recebido', async () => {
    const status = page.locator('#status');
    if (/Recebido|Received/i.test(await status.innerText())) {
      m.achado('T13: a compra já abre como "Recebido".');
      return;
    }
    await m.clicar(status);
    await m.clicar(page.getByRole('option', { name: /Recebido|Received/i }).first());
  });

  await m.passo('item: vinil em rolo, 5 unidades', async () => {
    await m.teclar(page.getByPlaceholder(/Buscar produto pelo nome ou código/i), 'busca de produto', 'Vinil adesivo');
    await m.clicar(page.getByRole('option', { name: /Vinil adesivo branco/i }).first());
    const linha = page.locator('[data-contract="purchase-itens"] tbody tr').first();
    await expect(linha).toBeVisible({ timeout: 20_000 });
    await m.digitar(linha.locator('input[type="number"]').first(), 'quantidade', '5');
  });

  await m.passo('salvar a compra', async () => {
    await m.clicar(page.getByRole('button', { name: /Salvar compra/i }));
    await expect(page).not.toHaveURL(/\/purchases\/create/, { timeout: 30_000 });
    const falhou = page.getByText(/Algo deu errado/i).first();
    const ok = page.getByText(/Compra adicionada com sucesso/i).first().or(page.getByText(/Distribuidora de Vinil/i).first());
    await expect(ok.or(falhou).first()).toBeVisible({ timeout: 30_000 });
    if (await falhou.isVisible()) throw new Error('a compra voltou com "Algo deu errado"');
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T14 — NOTA FISCAL SÓ SIMULADA. O teste preenche a NFS-e até a prévia de valores e PARA: o botão
// "Emitir NFSe" nunca é clicado. No CI a empresa 98 não tem configuração de NFS-e nem certificado,
// então o próprio botão fica desligado — o teste confere isso e registra o que a tela oferece.
test('T14 · Gráfica · financeiro · preencher a NFS-e da instalação até a prévia, sem transmitir (Nfse/Emitir)', async ({ page }) => {
  const m = new Medidor(page, 'T14', 'Preencher a NFS-e da instalação até a prévia (sem transmitir)');
  // Desde 2026-12-21 (UC-NFSL-06), com o Fiscal liberado `/nfse` abre a aba NFS-e do Fiscal, que não
  // tem botão de emitir (a emissão é pelas vendas, decisão [W] 2026-12-02). A tela de emissão segue em
  // `/nfse/emitir`, agora dentro da moldura do Fiscal (UC-NFSD-08): o teste entra direto por ela.
  await entrar(page, '/nfse/emitir');
  m.iniciar();

  await m.passo('abrir a emissão', async () => {
    await expect(page.locator('#tomador_nome')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('tomador, serviço e valor', async () => {
    await m.digitar(page.locator('#tomador_nome'), 'tomador', 'Auto Escola Rota Fictícia UX98');
    await m.digitar(page.locator('#descricao'), 'descrição do serviço', 'Instalação de adesivo de vitrine');
    await m.digitar(page.locator('#valor_servicos'), 'valor dos serviços', '350');
  });

  await m.passo('conferir a prévia (sem emitir)', async () => {
    await expect(page.getByText('Valor líquido', { exact: true })).toBeVisible({ timeout: 10_000 });
    const emitir = page.locator('form button[type="submit"]').filter({ hasText: /Emitir NFSe/i }).first();
    if (await emitir.isEnabled()) {
      // Ambiente com configuração: o teste NÃO clica (nada pode ir à prefeitura). Fica registrado.
      m.achado('T14: o botão "Emitir NFSe" está LIGADO neste ambiente — o teste parou na prévia, sem transmitir.');
    } else {
      const motivo = (await page.getByText(/não configurado|Certificado digital/i).first().innerText().catch(() => '')).trim();
      m.achado(`T14: sem configuração de NFS-e a tela deixa preencher tudo e só bloqueia o envio${motivo ? ` ("${motivo.slice(0, 90)}")` : ''}.`);
    }
    if ((await page.getByRole('button', { name: /pr[eé]-?visualizar|pr[eé]via|DANFSE/i }).count()) === 0) {
      m.achado('T14: não há "pré-visualizar" da nota — a prévia é só a linha de valores (serviço, ISS, líquido).');
    }
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T15 — COBRANÇA SEM ENVIAR. Abre o título vencido e chega ao botão de cobrança do rodapé; não clica
// em "Gerar boleto" (iria ao banco) nem em nada que mande mensagem.
test('T15 · Gráfica · financeiro · abrir o título vencido e chegar à cobrança, sem enviar (Financeiro)', async ({ page }) => {
  const m = new Medidor(page, 'T15', 'Abrir o título vencido e chegar ao botão de cobrança (sem enviar)');
  await entrar(page, '/financeiro/contas-receber');
  await expect(page).toHaveURL(/\/financeiro\/unificado\?lente=receber/, { timeout: 20_000 });
  m.iniciar();

  const nome = 'Padaria Pão Quente Fictícia UX98';
  await m.passo('localizar o título da padaria', async () => {
    const titulo = page.getByRole('row').filter({ hasText: nome }).first();
    const filtro = page.getByPlaceholder(/Filtrar nesta lista/i);
    if (!(await apareceu(titulo)) && (await filtro.count()) > 0) {
      m.achado('T15: o título vencido não veio na tela — foi preciso filtrar pelo nome.');
      await m.digitar(filtro, 'filtro da lista', 'Padaria');
      await m.tecla('Enter');
    }
    await expect(page.getByRole('row').filter({ hasText: nome }).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('abrir o título e achar a cobrança', async () => {
    await m.clicar(page.getByRole('row').filter({ hasText: nome }).first().getByText(nome).first());
    const painel = page.getByRole('dialog').first();
    await expect(painel).toBeVisible({ timeout: 20_000 });
    const boleto = painel.getByRole('button', { name: /Gerar boleto|Copiar boleto/i }).first();
    if (!(await apareceu(boleto, 10_000))) {
      m.defeito('T15: o título vencido abre sem nenhuma ação de cobrança no rodapé (nem boleto).');
      throw new Error('sem ação de cobrança no título');
    }
    if ((await painel.getByRole('button', { name: /WhatsApp|lembrete|link de pagamento|cobrar/i }).count()) === 0) {
      m.achado('T15: no título só há boleto; lembrete ao cliente não sai daqui — quem propõe é o gerente (motor), no celular do dono.');
    }
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T16 — O DONO NO CELULAR COM O GERENTE (motor da Forja, /forja/motor) a 390×844. Envio desligado
// (padrão): aprovar só prepara, nada sai para o cliente. Lê o resumo, aprova um cartão e o desfaz na
// janela, aprova outro, anota na memória e pergunta ao motor. Onde o gerente ajudou ou atrapalhou
// vira achado/defeito no JSON da tarefa.
test.describe('dono no celular', () => {
  test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });

  test('T16 · Gráfica · dono no celular · resumo, aprovar, desfazer, memória e pergunta ao gerente (Forja/Motor)', async ({ page }) => {
    const m = new Medidor(page, 'T16', 'Dono no celular: resumo, aprovar, desfazer, memória e pergunta ao gerente');
    await entrar(page, '/forja/motor');
    const resumo = page.locator('[data-contract="resumo"]');
    await expect(resumo).toBeVisible({ timeout: 20_000 });
    m.iniciar();

    await m.passo('ler o resumo da manhã', async () => {
      const largura = await page.evaluate(() => document.documentElement.scrollWidth);
      if (largura > 392) m.defeito(`T16: a tela do gerente estoura a largura do celular (${largura}px de 390) — rolagem lateral.`);
      const caixa = await resumo.boundingBox();
      if (caixa && caixa.y > 844) m.achado(`T16: no celular o resumo da manhã fica abaixo da dobra (começa em y=${Math.round(caixa.y)}).`);
      const texto = await resumo.innerText();
      if (/ainda não saiu/i.test(texto)) m.defeito('T16: o resumo da manhã não estava montado quando o dono abriu a tela.');
      else if (/ORC-UX-000[12]/.test(texto)) m.achado('T16: o resumo já cita os orçamentos parados — o dono sabe o que decidir sem rolar (ajudou).');
      else m.achado('T16: o resumo saiu, mas não cita os orçamentos parados que estão nos cartões.');
    });

    const cartao = (numero: string) => page.locator('[data-testid^="motor-proposta-"]').filter({ hasText: numero }).first();

    await m.passo('aprovar o lembrete do orçamento da padaria', async () => {
      await expect(cartao('ORC-UX-0001'), 'cartão do ORC-UX-0001 não está em "Para decidir"').toBeVisible({ timeout: 20_000 });
      await m.clicar(cartao('ORC-UX-0001').getByRole('button', { name: /^Aprovar/ }).first());
      await expect(cartao('ORC-UX-0001')).toHaveCount(0, { timeout: 20_000 });
    });

    await m.passo('desfazer dentro da janela', async () => {
      const janela = page.locator('[data-testid^="motor-desfazer-"]').filter({ hasText: 'ORC-UX-0001' }).first();
      let desfazer = janela.getByRole('button', { name: /^Desfazer/ }).first();
      if (!(await apareceu(janela, 10_000))) {
        m.defeito('T16: aprovar não mostrou o quadro "Dá para desfazer" — o desfazer só existe dentro do cartão decidido.');
        desfazer = page.locator('[data-testid^="motor-decidida-"]').filter({ hasText: 'ORC-UX-0001' }).getByRole('button', { name: 'Desfazer' }).first();
      }
      await m.clicar(desfazer);
      await expect(cartao('ORC-UX-0001'), 'o cartão não voltou para "Para decidir" depois de desfazer').toBeVisible({ timeout: 20_000 });
    });

    await m.passo('aprovar o lembrete do orçamento da auto escola', async () => {
      await expect(cartao('ORC-UX-0002')).toBeVisible({ timeout: 20_000 });
      await m.clicar(cartao('ORC-UX-0002').getByRole('button', { name: /^Aprovar/ }).first());
      await expect(cartao('ORC-UX-0002')).toHaveCount(0, { timeout: 20_000 });
    });

    await m.passo('anotar na memória do gerente', async () => {
      const campo = page.getByLabel('O que lembrar');
      await expect(campo, 'card "O que o gerente sabe de você" ausente').toBeVisible({ timeout: 20_000 });
      const nota = 'A padaria só atende telefone depois das 14h';
      await m.digitar(campo, 'memória', nota);
      const anotar = page.getByRole('button', { name: 'Anotar', exact: true });
      if (await anotar.isDisabled()) {
        m.defeito('T16: "Anotar" desligado com texto válido — a memória do gerente não está instalada.');
        throw new Error('memória do gerente indisponível');
      }
      await m.clicar(anotar);
      await expect(page.getByText(nota).first()).toBeVisible({ timeout: 20_000 });
    });

    await m.passo('perguntar ao motor', async () => {
      await m.digitar(page.getByLabel('Pergunta ao motor'), 'pergunta', 'por que o orçamento da auto escola está em primeiro?');
      await m.clicar(page.getByRole('button', { name: 'Perguntar', exact: true }));
      const historico = page.locator('[data-contract="conversa-historico"]');
      await expect(historico).toContainText(/auto escola/i, { timeout: 20_000 });
      const resposta = (await historico.locator('li').last().innerText()).toLowerCase();
      if (/não sei|não entendi|fora do que|não consigo responder/.test(resposta)) {
        m.achado('T16: o motor não soube responder a pergunta sobre o próprio cartão (sem IA, só o repertório de regras).');
      }
    });

    await finalizar(m);
  });
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T17 — VALOR MUDADO PELO FINANCEIRO ESPERA O DONO (decisão [W] 2026-12-14). Quem cuida do financeiro
// (não é o dono) muda o valor do título da padaria na Visão Unificada a 1280 px: o título NÃO muda e o
// aviso diz que espera o dono. O dono abre o gerente no celular (390×844), vê "Valores para você
// confirmar" e confirma; só então o título passa ao valor novo. Nada é cobrado nem enviado.
test('T17 · Gráfica · financeiro muda o valor e o dono confirma no celular (Financeiro → Forja/Motor)', async ({ page, browser, baseURL }) => {
  const m = new Medidor(page, 'T17', 'Financeiro muda o valor de um título e o dono confirma no celular');
  await entrar(page, '/financeiro/contas-receber', USER_FINANCEIRO_98);
  await expect(page).toHaveURL(/\/financeiro\/unificado\?lente=receber/, { timeout: 20_000 });
  m.iniciar();

  const nome = 'Padaria Pão Quente Fictícia UX98';
  const linha = () => page.getByRole('row').filter({ hasText: nome }).first();
  let valorAntes = 0;

  await m.passo('abrir o título da padaria e editar', async () => {
    const filtro = page.getByPlaceholder(/Filtrar nesta lista/i);
    if (!(await apareceu(linha())) && (await filtro.count()) > 0) {
      m.achado('T17: o título não veio na tela do financeiro — foi preciso filtrar pelo nome.');
      await m.digitar(filtro, 'filtro da lista', 'Padaria');
      await m.tecla('Enter');
    }
    await expect(linha(), 'o financeiro (não dono) não vê o título da padaria').toBeVisible({ timeout: 20_000 });
    await m.clicar(linha().getByText(nome).first());
    await m.clicar(page.getByRole('button', { name: /Editar campos/i }).first());
    await expect(page.getByRole('heading', { name: 'Editar lançamento' })).toBeVisible({ timeout: 20_000 });
    valorAntes = Number(await page.locator('#ed-valor').inputValue());
  });

  await m.passo('mudar o valor e salvar', async () => {
    await m.digitar(page.locator('#ed-valor'), 'valor', String(valorAntes + 40));
    await m.clicar(page.getByRole('button', { name: 'Salvar alterações' }));
    const aviso = page.getByText(/espera o dono confirmar/i).first();
    if (!(await apareceu(aviso, 15_000))) {
      m.defeito('T17: salvar o valor novo não avisou que ele espera o dono — o financeiro não sabe que o valor não mudou.');
    }
  });

  const dono = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'pt-BR' });
  const pd = await dono.newPage();
  try {
    await pd.goto(`/_visreg-login/${USER_98}?to=${encodeURIComponent('/forja/motor')}`);
    await pd.waitForLoadState('networkidle').catch(() => {});
    const cookies = pd.getByRole('button', { name: 'Só essenciais' });
    if (await cookies.isVisible().catch(() => false)) await cookies.click();

    await m.passo('dono confirma o valor novo no celular', async () => {
      const cartao = pd.locator('[data-contract="valores-para-confirmar"]');
      if (!(await apareceu(cartao, 20_000))) {
        m.defeito('T17: o pedido do financeiro não chegou ao dono — "Valores para você confirmar" não aparece no gerente.');
        throw new Error('pedido de valor ausente na tela do dono');
      }
      const caixa = await cartao.boundingBox();
      if (caixa && caixa.y > 844 * 2) m.achado(`T17: no celular o pedido de valor fica longe do topo (y=${Math.round(caixa.y)}).`);
      const pedido = cartao.locator('[data-testid^="motor-valor-pendente-"]').first();
      await m.clicar(pedido.getByRole('button', { name: /Confirmar valor novo/i }));
      await expect(cartao.locator('[data-testid^="motor-valor-pendente-"]')).toHaveCount(0, { timeout: 20_000 });
    });
  } finally {
    await dono.close();
  }

  await m.passo('o título passa ao valor novo', async () => {
    await page.reload();
    await expect(linha()).toBeVisible({ timeout: 20_000 });
    const texto = await linha().innerText();
    const novo = (valorAntes + 40).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
    if (!texto.includes(novo)) m.defeito(`T17: depois da confirmação do dono a lista não mostra o valor novo (${novo}).`);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// JORNADAS (T18+, 2026-12-21) — o trabalho fluindo entre telas, não a tela isolada. Mapa das
// passagens em memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md §11. Cada uma confere o resultado
// NO BANCO (o registro mudou de etapa, a fila esvaziou, a fatura ficou paga) além da tela, e mede o
// que se perde na passagem: redigitação, contexto perdido e volta (medidor.ts).

// T18 — DECISÕES DO DIA na tela única da Jana (/ia, 1280, o dono). Ela abre com a decisão na conversa,
// uma por vez (TelaUnica.casos.md UC-JUNICA-11). O dono aprova a 1ª e recusa a 2ª (Depois → Não fazer
// → motivo) e confere que as duas saíram da fila. Envio desligado (padrão): aprovar só prepara a
// mensagem; se o botão um dia disser "Sim, mandar", o teste PARA sem clicar (nada sai para cliente).
test('T18 · Dono · decisões do dia: aprovar uma, recusar outra e a fila esvaziar (Jana › tela única)', async ({ page }) => {
  const m = new Medidor(page, 'T18', 'Dono abre o dia na Jana, aprova uma decisão, recusa outra e a fila esvazia');
  await entrar(page, '/ia');
  const decisao = () => page.locator('[data-testid^="jana-decisao-"]').first();
  m.iniciar();

  const esperando = async () => {
    const nome = (await page.getByRole('button', { name: /^Tarefas/ }).first().getAttribute('aria-label').catch(() => '')) ?? '';
    const n = nome.match(/\d+/);
    return n ? Number(n[0]) : null;
  };
  const idDa = async () => Number(((await decisao().getAttribute('data-testid')) ?? '').replace(/\D/g, ''));
  let antes: number | null = null;
  const decididas: Array<{ id: number; esperado: string }> = [];

  await m.passo('ver o que espera por mim', async () => {
    const voltar = page.getByRole('button', { name: 'Voltar à decisão' });
    const verAgora = page.getByRole('button', { name: 'Ver agora' });
    if (!(await apareceu(decisao(), 20_000))) {
      if (await apareceu(voltar, 2_000)) await m.clicar(voltar);
      else if (await apareceu(verAgora, 2_000)) {
        m.achado('T18: as decisões vieram como "podem esperar" — foi preciso "Ver agora".');
        await m.clicar(verAgora);
      }
    }
    await expect(decisao(), 'nenhuma decisão chegou na conversa do dono').toBeVisible({ timeout: 20_000 });
    antes = await esperando();
    if (antes === null) m.achado('T18: o botão Tarefas não diz quantas decisões esperam.');
  });

  await m.passo('aprovar a primeira', async () => {
    const id = await idDa();
    const sim = decisao().getByRole('button', { name: /^Sim, / }).first();
    const rotulo = (await sim.innerText()).trim();
    if (/mandar/i.test(rotulo)) {
      m.achado(`T18: o envio está LIGADO neste ambiente ("${rotulo}") — o teste parou sem aprovar (nada pode sair para cliente).`);
      throw new Error('envio ligado: aprovar mandaria mensagem ao cliente');
    }
    await m.clicar(sim);
    await expect(page.locator(`[data-testid="jana-decisao-${id}"]`)).toHaveCount(0, { timeout: 20_000 });
    decididas.push({ id, esperado: 'aprovada' });
  });

  await m.passo('recusar a segunda', async () => {
    await expect(decisao(), 'depois da 1ª não veio a 2ª decisão').toBeVisible({ timeout: 20_000 });
    const id = await idDa();
    await m.clicar(decisao().getByRole('button', { name: 'Depois', exact: true }));
    await m.clicar(decisao().getByRole('button', { name: 'Não fazer', exact: true }));
    const motivos = decisao().getByRole('group', { name: 'Motivo da recusa' }).getByRole('button');
    await expect(motivos.first()).toBeVisible({ timeout: 10_000 });
    await m.clicar(motivos.first());
    const saiu = () => expect(page.locator(`[data-testid="jana-decisao-${id}"]`)).toHaveCount(0, { timeout: 8_000 });
    if (!(await saiu().then(() => true, () => false))) {
      // No 1º run do CI a recusa tocada logo após a aprovação não chegou ao servidor (nenhum POST
      // /decidir no log), enquanto a tela recarregava a parte do dono. Mede, não esconde: vira defeito
      // e o teste tenta de novo depois que a rede assenta.
      m.defeito('T18: a recusa tocada enquanto a tela recarregava depois da aprovação se perdeu sem aviso — o cartão ficou.');
      await page.waitForLoadState('networkidle').catch(() => {});
      const deNovo = decisao().getByRole('group', { name: 'Motivo da recusa' }).getByRole('button').first();
      if (!(await apareceu(deNovo, 3_000))) {
        await m.clicar(decisao().getByRole('button', { name: 'Depois', exact: true }));
        await m.clicar(decisao().getByRole('button', { name: 'Não fazer', exact: true }));
      }
      await m.clicar(decisao().getByRole('group', { name: 'Motivo da recusa' }).getByRole('button').first());
      await expect(page.locator(`[data-testid="jana-decisao-${id}"]`)).toHaveCount(0, { timeout: 20_000 });
    }
    decididas.push({ id, esperado: 'recusada' });
  });

  await m.passo('conferir que saíram da fila (tela e banco)', async () => {
    const depois = await esperando();
    if (antes !== null && depois !== null && depois !== antes - 2) {
      m.defeito(`T18: o contador de Tarefas foi de ${antes} para ${depois} depois de 2 decisões — não reflete a fila.`);
    }
    for (const d of decididas) {
      const status = banco<string>(`DB::table('forja_motor_tarefas')->where('business_id', 98)->where('id', ${d.id})->value('status')`);
      expect(status, `cartão ${d.id}: esperado "${d.esperado}" no banco`).toBe(d.esperado);
    }
  });

  await finalizar(m);
});

// T19 — REPARO (assistência técnica, 1280): o aparelho chega, abre a OS, ela muda de etapa no quadro,
// o técnico registra a peça usada e a OS é entregue (coluna Pronto = etapa de entregue). As telas React
// do Reparo estão ligadas para o 98 no e2e-gate (MWART_REPAIR_JOB_SHEET_*_BIZ=98). O "pipeline FSM" da
// folha convive com a etapa do quadro: se aparecer, vira achado (duas máquinas de etapa na mesma OS).
test('T19 · Reparo · receber o aparelho, abrir OS, mudar de etapa, registrar a peça e entregar (Repair)', async ({ page }) => {
  const m = new Medidor(page, 'T19', 'Receber aparelho, abrir OS, mudar de etapa, registrar a peça e entregar');
  await entrar(page, '/repair/job-sheet');
  m.iniciar();
  const cliente = 'Cliente do Reparo Fictício UX98';
  const serie = `UX98-${Date.now().toString().slice(-6)}`;
  let osId = 0;

  const escolher = async (gatilho: string, opcao: RegExp) => {
    await m.clicar(page.locator(gatilho));
    await m.clicar(page.getByRole('option', { name: opcao }).first());
  };

  await m.passo('abrir a Nova OS', async () => {
    await m.clicar(page.getByRole('link', { name: 'Nova OS' }).first());
    await expect(page.getByRole('heading', { name: 'Nova Ordem de Serviço' })).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('cliente e aparelho', async () => {
    const busca = page.getByPlaceholder(/Buscar cliente por nome/i);
    await expect(busca).toBeVisible({ timeout: 20_000 });
    await m.teclar(busca, 'cliente', 'Reparo Fict');
    await m.clicar(page.getByRole('option', { name: new RegExp(cliente) }).or(page.getByText(cliente)).first());
    const status = page.locator('#status_id');
    if (/— Status —/.test(await status.innerText())) {
      m.achado('T19: a OS nova não nasce com a etapa inicial marcada — foi preciso escolher "Recebido".');
      await escolher('#status_id', /Recebido UX98/);
    }
    // A marca só aparece com "Marca na OS" ligada nos ajustes do Reparo (enable_brand_in_job_sheet).
    if (await apareceu(page.locator('#brand_id'), 3_000)) await escolher('#brand_id', /Marca Fictícia UX98/);
    else m.achado('T19: a OS nova não pede a marca (ajuste "marca na OS" desligado na empresa).');
    await escolher('#device_id', /Celular UX98/);
    await escolher('#device_model_id', /Modelo X1 UX98/);
    await m.digitar(page.locator('#serial_no'), 'nº de série', serie);
    await m.digitar(page.locator('#defects'), 'defeito', 'Tela trincada, não liga o toque');
  });

  await m.passo('salvar e lançar a peça', async () => {
    const pecas = page.getByRole('heading', { name: /Adicionar peças — OS #/ });
    await m.clicar(page.getByRole('button', { name: /Salvar e adicionar peças/ }));
    if (!(await apareceu(pecas, 15_000))) {
      const aviso = (await page.locator('.text-destructive, [role=alert]').allInnerTexts()).join(' · ').replace(/\s+/g, ' ').trim();
      if (!aviso) throw new Error('salvar a OS não levou às peças e a tela não disse por quê');
      m.defeito(`T19: salvar a OS recusou o que foi digitado ("${aviso.slice(0, 160)}").`);
      if (/defeit/i.test(aviso)) {
        await m.digitar(page.locator('#defects'), 'defeito', '');
        await m.clicar(page.getByRole('button', { name: /Salvar e adicionar peças/ }));
      }
      await expect(pecas, 'a OS não salvou nem depois de corrigir').toBeVisible({ timeout: 20_000 });
    }
    osId = Number(page.url().match(/add-parts\/(\d+)/)?.[1] ?? 0);
    await m.conferirContexto('o cliente da OS (a tela de peças não diz de quem é a OS)', page.getByText(cliente));
    await m.clicar(page.getByRole('button', { name: 'Adicionar peça' }));
    const peca = page.getByPlaceholder(/Buscar produto por nome ou SKU/i).last();
    await m.teclar(peca, 'peça', 'Tela de rep');
    await m.clicar(page.getByRole('option', { name: /Tela de reposição UX98/ }).first());
    await m.clicar(page.getByRole('button', { name: /Salvar peças/ }));
    await page.waitForURL((u) => !/add-parts/.test(u.pathname), { timeout: 20_000 });
  });

  const coluna = (rotulo: RegExp) => page.locator('section').filter({ has: page.getByRole('heading', { name: rotulo }) }).first();
  // O cartão do quadro mostra o `code` = nº de série (cai no nº da OS só sem série) —
  // contrato do ProducaoOficinaController::buildCard. A série é única por execução.
  // O cartão é um <div draggable role="button"> com aria-label "<code> · <item> · …",
  // não um <article> (ProducaoOficina/Index.tsx).
  const noQuadro = (raiz: Page | Locator) => raiz.getByRole('button', { name: new RegExp(`^${serie} · `) });
  const card = () => noQuadro(page).first();

  await m.passo('levar a OS ao quadro e mudar de etapa', async () => {
    const quadro = page.getByRole('link', { name: /Produção|Quadro|Oficina/i }).first();
    if (await apareceu(quadro, 5_000)) await m.clicar(quadro);
    else await m.contorno('/repair/producao-oficina', 'a folha/lista da OS não tem caminho para o quadro de etapas');
    await expect(card(), 'a OS nova não aparece no quadro').toBeVisible({ timeout: 20_000 });
    const etapaAntes = banco<number>(`DB::table('repair_job_sheets')->where('business_id', 98)->where('id', ${osId})->value('status_id')`);
    await m.arrastar(card(), coluna(/diagn/i));
    await expect(noQuadro(coluna(/diagn/i))).toBeVisible({ timeout: 20_000 });
    const etapaDepois = banco<number>(`DB::table('repair_job_sheets')->where('business_id', 98)->where('id', ${osId})->value('status_id')`);
    expect(etapaDepois, 'arrastar no quadro não mudou a etapa no banco').not.toBe(etapaAntes);
  });

  await m.passo('entregar ao cliente', async () => {
    await m.arrastar(card(), coluna(/pronto/i));
    await expect(noQuadro(coluna(/pronto/i))).toBeVisible({ timeout: 20_000 });
    const os = banco<{ concluida: number; pecas: string | null } | null>(
      `DB::table('repair_job_sheets as j')->join('repair_statuses as s', 's.id', '=', 'j.status_id')->where('j.business_id', 98)`
      + `->where('j.id', ${osId})->select('s.is_completed_status as concluida', 'j.parts as pecas')->first()`,
    );
    expect(os?.concluida, 'a OS no Pronto não está numa etapa de entregue no banco').toBe(1);
    expect(String(os?.pecas ?? ''), 'a peça lançada não ficou gravada na OS').toContain('variation_id');
  });

  await m.passo('a folha da OS diz que foi entregue', async () => {
    await m.clicar(card());
    await m.clicar(page.getByRole('link', { name: /Abrir a folha da OS/ }));
    await expect(page.getByText(/Entregue ao cliente UX98/).first(), 'a folha não mostra a etapa de entregue').toBeVisible({ timeout: 20_000 });
    if (await apareceu(page.getByRole('button', { name: 'Iniciar o fluxo' }), 5_000)) {
      m.achado('T19: a folha da OS entregue ainda oferece "Iniciar o fluxo" — duas máquinas de etapa na mesma OS (a do quadro e a do pipeline).');
    }
  });

  await finalizar(m);
});

// T20 — JORNADA DA MENSALIDADE (financeiro, 1280), entre módulos: a assinatura → a fatura do mês →
// o título no Financeiro → a baixa → a fatura marcada paga (US-RB-066, listener MarcarFaturaPagaDoTitulo)
// → a NFS-e da fatura ATÉ A PRÉVIA, sem transmitir. A fatura nasce do comando agendado (seeder); não há
// botão que gere. Mede o que se perde em cada passagem: o dado que precisa ser redigitado e o registro
// que não vem junto. Nada é cobrado nem enviado; a NFS-e automática da fatura paga está desligada.
test('T20 · Financeiro · mensalidade: assinatura → fatura → título → baixa → fatura paga → NFS-e (jornada)', async ({ page }) => {
  const m = new Medidor(page, 'T20', 'Mensalidade de ponta a ponta: assinatura, fatura, baixa no Financeiro, fatura paga e NFS-e até a prévia');
  await entrar(page, '/recurring-billing');
  m.iniciar();
  const cliente = 'Cliente Mensalista Fictício UX98';
  const fatura = banco<{ id: number; numero: string } | null>(
    `DB::table('rb_invoices')->where('business_id', 98)->whereIn('contact_id', DB::table('contacts')->where('business_id', 98)->where('contact_id', 'UX-CO0008')->pluck('id'))`
    + `->orderByDesc('id')->select('id', 'numero_documento as numero')->first()`,
  );
  const nfseAntes = banco<number>(`DB::table('nfse_emissoes')->where('business_id', 98)->count()`);

  await m.passo('abrir a assinatura do mensalista', async () => {
    expect(fatura, 'o comando agendado não gerou a fatura do mês (seeder)').not.toBeNull();
    // A linha pode existir duas vezes (lista larga e estreita) e a da assinatura já pode vir aberta:
    // clica só a instância visível, e só se o detalhe ainda não mostra este cliente.
    const detalhe = page.locator('aside[aria-label="Detalhe da assinatura"]').filter({ visible: true }).first();
    const jaAberta = (await apareceu(detalhe, 3_000)) && (await detalhe.innerText()).includes(cliente);
    if (jaAberta) {
      m.achado('T20: a lista já abriu com o detalhe deste mensalista (sem clique).');
    } else {
      await m.clicar(page.getByRole('button', { name: new RegExp(`Abrir assinatura de ${cliente}`) }).filter({ visible: true }).first());
    }
    await expect(detalhe).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('ir à fatura do mês', async () => {
    const detalhe = page.locator('aside[aria-label="Detalhe da assinatura"]');
    const link = detalhe.getByRole('link', { name: /fatura/i }).or(detalhe.getByRole('button', { name: /ver faturas|faturas/i })).first();
    let porContorno = false;
    if (await apareceu(link, 5_000)) await m.clicar(link);
    else {
      const aba = page.getByRole('link', { name: /^Faturas$/ }).first();
      if (await apareceu(aba, 3_000)) {
        m.achado('T20: a assinatura não leva às faturas dela — foi pela aba Faturas do módulo.');
        await m.clicar(aba);
      } else {
        porContorno = true;
        await m.contorno('/recurring-billing/faturas', 'a assinatura não tem caminho para as faturas');
      }
    }
    const linha = page.getByRole('row').filter({ hasText: cliente }).first();
    await expect(linha, 'a fatura do mensalista não aparece').toBeVisible({ timeout: 20_000 });
    const busca = page.getByLabel('Buscar faturas');
    const filtrada = (await busca.count()) > 0 && /mensalista|ux98/i.test(await busca.inputValue().catch(() => ''));
    if (!porContorno && !filtrada && !/subscription|assinatura/.test(page.url())) {
      m.contextoPerdido('a lista de faturas abre com todas as faturas, não com as da assinatura de onde vim');
    }
    await m.lembrar('o nome do cliente', linha.getByText(cliente).first());
    await m.lembrar('o valor da fatura', linha.getByText(/R\$\s*[\d.]+,\d{2}/).first());
  });

  await m.passo('achar o título da fatura no Financeiro', async () => {
    // Sonda: o título nasceu com a fatura? (TituloDaFatura, origem `recurring:{fatura}`). Sem ele a
    // jornada não tem o que baixar, e o JSON precisa dizer isso — não "não achei a linha".
    const noBanco = banco<{ id: number; status: string; vencimento: string } | null>(
      `DB::table('fin_titulos')->where('business_id', 98)->where('origem', 'recurring')->where('origem_id', ${fatura?.id ?? 0})->select('id', 'status', 'vencimento')->first()`,
    );
    if (!noBanco) {
      m.defeito('T20: a fatura gerada pelo comando agendado não lançou título no Financeiro (origem recurring:<fatura>).');
      throw new Error('a fatura não tem título no Financeiro');
    }
    m.achado(`T20: título ${noBanco.id} no banco, status ${noBanco.status}, vencimento ${noBanco.vencimento}.`);
    const linha = page.getByRole('row').filter({ hasText: cliente }).first();
    const atalho = linha.getByRole('link', { name: /título|financeiro|receber/i }).first();
    const porAtalho = await apareceu(atalho, 3_000);
    if (porAtalho) await m.clicar(atalho);
    else await m.contorno('/financeiro/contas-receber', 'a fatura não leva ao título dela no Financeiro');
    await expect(page).toHaveURL(/\/financeiro\/unificado/, { timeout: 20_000 });
    const titulo = page.getByRole('row').filter({ hasText: cliente }).first();
    if (!(await apareceu(titulo))) {
      const filtro = page.getByPlaceholder(/Filtrar nesta lista/i);
      await m.digitar(filtro, 'filtro da lista', cliente);
      await m.tecla('Enter');
      if (porAtalho) m.contextoPerdido('o atalho da fatura abre o Financeiro sem o título dela');
    }
    if (!(await apareceu(titulo, 20_000))) {
      const dados = banco<Record<string, unknown> | null>(
        `DB::table('fin_titulos')->where('business_id', 98)->where('id', ${noBanco.id})->select('tipo', 'cliente_id', 'aprovacao_status', 'competencia_mes')->first()`,
      );
      const linhas = await page.getByRole('row').count();
      m.defeito(`T20: o título ${noBanco.id} da fatura existe no banco (${JSON.stringify(dados)}) e a Visão Unificada não o mostra nem filtrando pelo cliente (${linhas} linhas na tela).`);
      throw new Error('o título da fatura não aparece na Visão Unificada');
    }
  });

  await m.passo('dar baixa no título', async () => {
    const titulo = page.getByRole('row').filter({ hasText: cliente }).first();
    await m.clicar(titulo.getByRole('button', { name: /Recebi/i }));
    const confirmar = page.getByRole('button', { name: /Confirmar recebimento/i });
    await expect(confirmar).toBeVisible({ timeout: 20_000 });
    await m.clicar(confirmar);
    await expect(confirmar).toBeHidden({ timeout: 20_000 });
  });

  await m.passo('a fatura ficou paga (banco e tela)', async () => {
    const status = banco<string>(`DB::table('rb_invoices')->where('business_id', 98)->where('id', ${fatura?.id ?? 0})->value('status')`);
    expect(status, 'a baixa do título não marcou a fatura paga (US-RB-066)').toBe('paid');
    const menu = page.getByRole('link', { name: /^Faturas$|Cobrança recorrente|Mensalidades/i }).first();
    if (await apareceu(menu, 3_000)) {
      m.achado('T20: o título não leva de volta à fatura — a conferência foi pelo menu do módulo de cobrança.');
      await m.clicar(menu);
      if (!/faturas/.test(page.url())) await m.clicar(page.getByRole('link', { name: /^Faturas$/ }).first());
    } else await m.contorno('/recurring-billing/faturas', 'do Financeiro não há caminho de volta à fatura');
    await expect(page.getByRole('row').filter({ hasText: cliente }).first()).toContainText(/Paga|Pago/i, { timeout: 20_000 });
  });

  await m.passo('NFS-e da fatura até a prévia, sem transmitir', async () => {
    const linha = page.getByRole('row').filter({ hasText: cliente }).first();
    const nota = linha.getByRole('button', { name: /NFS-e|nota fiscal/i }).or(linha.getByRole('link', { name: /NFS-e|nota fiscal/i })).first();
    if (await apareceu(nota, 3_000)) await m.clicar(nota);
    else await m.contorno('/nfse/emitir', 'a fatura paga não tem ação de nota fiscal');
    await expect(page.locator('#tomador_nome')).toBeVisible({ timeout: 20_000 });
    if (!(await page.locator('#tomador_nome').inputValue())) await m.digitar(page.locator('#tomador_nome'), 'tomador', cliente);
    if (!(await page.locator('#descricao').inputValue())) await m.digitar(page.locator('#descricao'), 'descrição do serviço', `Mensalidade de suporte UX98 — fatura ${fatura?.numero ?? ''}`);
    // O campo é type=number: aceita só ponto decimal (a vírgula o navegador recusa).
    if (!(await page.locator('#valor_servicos').inputValue())) await m.digitar(page.locator('#valor_servicos'), 'valor dos serviços', '150.00');
    await expect(page.getByText('Valor líquido', { exact: true })).toBeVisible({ timeout: 10_000 });
    const emitir = page.locator('form button[type="submit"]').filter({ hasText: /Emitir NFSe/i }).first();
    if (await emitir.isEnabled()) m.achado('T20: "Emitir NFSe" está LIGADO neste ambiente — o teste parou na prévia, sem transmitir.');
    const nfseDepois = banco<number>(`DB::table('nfse_emissoes')->where('business_id', 98)->count()`);
    expect(nfseDepois, 'uma NFS-e foi criada para o 98 durante a jornada (nada pode ser transmitido)').toBe(nfseAntes);
  });

  await finalizar(m);
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// ISOLAMENTO (Tier 0, ADR 0093) — não é tarefa medida. O admin do tenant 99 abre 3 telas da semana e
// não pode ver nada do tenant 98 (todo nome fictício da semana leva "UX98"). Controle positivo: o
// mesmo marcador aparece para o user 98, então a ausência no 99 não é tela vazia por erro.
test('Isolamento · o admin do tenant 99 não vê os dados "UX98" (Agenda, Motor, Financeiro, Jana, Reparo, Cobrança)', async ({ page }) => {
  await entrar(page, '/comunicacao-visual/agenda');
  await expect(page.getByText(/UX98/).first(), 'controle positivo: o 98 vê o próprio instalador').toBeVisible({ timeout: 20_000 });

  const telas: Array<[string, Locator]> = [
    ['/comunicacao-visual/agenda', page.locator('[data-contract="agendar"]').first()],
    ['/forja/motor', page.locator('[data-contract="resumo"]')],
    ['/financeiro/contas-receber', page.getByRole('heading').first()],
    // Jornadas T18–T20: as decisões da Jana, o quadro do Reparo e as faturas da mensalidade.
    ['/ia', page.locator('[data-contract="unica-topo"]')],
    ['/repair/producao-oficina', page.getByRole('heading').first()],
    ['/recurring-billing/faturas', page.getByRole('heading').first()],
  ];
  for (const [rota, pronto] of telas) {
    await page.goto(`/_visreg-login/99?to=${encodeURIComponent(rota)}`);
    await page.waitForLoadState('networkidle').catch(() => {});
    await expect(pronto, `${rota} não abriu para o user 99 (sem tela, a ausência não prova nada)`).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText(/UX98|Marina Fictícia/), `${rota}: o tenant 99 viu dado do tenant 98`).toHaveCount(0);
  }

  // No banco: o que as jornadas gravaram ficou no 98 (nada nasceu com business_id 99 apontando para dado do 98).
  const vazou = banco<number>(
    `DB::table('repair_job_sheets')->where('business_id', 99)->where('serial_no', 'like', 'UX98-%')->count()`
    + ` + DB::table('rb_invoices')->where('business_id', 99)->whereIn('contact_id', DB::table('contacts')->where('business_id', 98)->pluck('id'))->count()`
    + ` + DB::table('forja_motor_tarefas')->where('business_id', 99)->where('titulo', 'like', '%UX98%')->count()`,
  );
  expect(vazou, 'registro do 98 gravado com business_id 99').toBe(0);
});
