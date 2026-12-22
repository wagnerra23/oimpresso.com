import { test, expect, type Browser, type Page } from '@playwright/test';
import { apareceu, banco, entrar, finalizar } from './comum';
import { Medidor } from './medidor';

// T25 e T26 — duas PASSAGENS da gráfica de comunicação visual (tenant fictício 98): o material comprado
// até o consumo na OS certa, e a OS entregue até a prévia da NFS-e. A compra em si é a T13; preencher a
// NFS-e em branco é a T14. Dados e números à mão: database/seeders/VisregJornadaProducaoSeeder.php.
//
// Metas (META_CLIQUES), contadas ANTES da 1ª medição:
//   T25 = 7 · abrir a compra (gaveta da linha, Compras/Index.casos.md) · ir para a OS que espera o material (falta e
//     compra já são ligadas em FaltaDeMaterialDaOs, UC-PCAGM-02) · conferir o material (é do PCP, UC-PCAGM-04) · ir
//     para o apontamento · tocar na etapa (inicia; charter do Apontamento) · Material · Baixar (UC-FLX-18).
//     Digitar a quantidade gasta não é clique e é dado novo: só o operador sabe quanto gastou.
//   T26 = 3 · filtrar Entregue (UC-CVOSL-01) · abrir a OS pelo número (UC-CVOSF-01) · Emitir NFS-e
//     (a emissão já aceita ?transaction_id=, US-NFSE-009).
// NFS-e: só homologação e só até a prévia; o botão "Emitir NFSe" nunca é clicado.

test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.setTimeout(240_000);

/** 98 sem os papéis: vê compras e OS da gráfica, não confere material, não aponta e não emite nota. */
const USER_SO_CONSULTA_98 = 98021;
const USER_99 = 99;
const CLIENTE_T26 = 'Ótica Boa Vista Fictícia UX98';

/** Página de um navegador novo. Trocar de usuário no MESMO navegador mistura as sessões: a resposta atrasada
 *  da tela anterior regrava o cookie antigo depois do login. */
const outroNavegador = async (browser: Browser): Promise<Page> =>
  (await browser.newContext({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR' })).newPage();

type Lona = {
  ordem: number; etapa: number; compra: number; status: string; variacao: number; saldo: string;
  situacao: string; consumido: string; linhas: number; usado: string;
};
/** A lona da T25, lida por SQL direto: saldo do local, o que saiu da linha da compra e o consumo ligado à OS. */
const lona = () =>
  banco<Lona>(
    `(function () { $v = DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->where('p.business_id', 98)->where('p.sku', 'UX-0023')->value('v.id');`
    + ` $o = DB::table('pcp_ordens as o')->join('products as p', 'p.id', '=', 'o.product_id')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')->where('o.business_id', 98)->where('p.sku', 'UX-0024')->first(['o.id', 's.key']);`
    + ` $c = DB::table('transactions')->where('business_id', 98)->where('ref_no', 'UX-COMPRA-T25')->first(['id', 'status']);`
    + ` $k = DB::table('pcp_consumos')->where('business_id', 98)->where('variation_id', $v);`
    + ` return ['ordem' => $o->id, 'situacao' => $o->key, 'etapa' => DB::table('pcp_programacoes')->where('business_id', 98)->where('os_tipo', 'pcp_ordem')->where('os_id', $o->id)->value('id'),`
    + ` 'compra' => $c->id, 'status' => $c->status, 'variacao' => $v, 'saldo' => (string) DB::table('variation_location_details')->where('variation_id', $v)->sum('qty_available'),`
    + ` 'consumido' => (string) (clone $k)->where('ordem_id', $o->id)->sum('quantidade'), 'linhas' => (clone $k)->count(),`
    + ` 'usado' => (string) DB::table('purchase_lines')->where('transaction_id', $c->id)->sum('mfg_quantity_used')]; })()`,
  );

type OsNota = { os: number; numero: string; venda: number; total: string; vendaSemServico: number; notas: number; ambiente: string };
const osDaNota = () =>
  banco<OsNota>(
    `(function () { $o = DB::table('comvis_os as o')->join('transactions as t', 't.id', '=', 'o.transaction_id')->where('o.business_id', 98)->where('t.invoice_no', 'UX-VENDA-T26')->first(['o.id', 'o.numero', 't.id as venda', 't.final_total']);`
    + ` return ['os' => $o->id, 'numero' => $o->numero, 'venda' => $o->venda, 'total' => (string) $o->final_total,`
    + ` 'vendaSemServico' => DB::table('transactions')->where('business_id', 98)->where('invoice_no', 'UX-VENDA-T25')->value('id'),`
    + ` 'notas' => DB::table('nfse_emissoes')->count(), 'ambiente' => DB::table('nfse_provider_configs')->where('business_id', 98)->value('ambiente')]; })()`,
  );

/** POST como a tela faz (cookie XSRF), para provar a recusa do SERVIDOR e não só o botão escondido. */
async function postar(page: Page, url: string, corpo: Record<string, unknown>): Promise<{ status: number; texto: string }> {
  return page.evaluate(
    async ([u, c]) => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
      const r = await fetch(u as string, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
        body: JSON.stringify(c),
      });
      return { status: r.status, texto: (await r.text()).slice(0, 2000) };
    },
    [url, corpo] as const,
  );
}

const corpoDoConsumo = (a: Lona, quantidade: string) => ({
  programacao_id: a.etapa, variation_id: a.variacao, quantidade, chave: `ux98-qa-${Date.now()}-${quantidade}`, momento: new Date().toISOString(),
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// Permissão e isolamento da T25 rodam ANTES da tarefa: a OS ainda espera o material, então a recusa é da
// regra e não de "já foi feito".
test('QA T25 · permissão · quem só consulta vê a compra, não confere o material nem baixa', async ({ page }) => {
  const antes = lona();
  await entrar(page, `/compras?compra_id=${antes.compra}`, USER_SO_CONSULTA_98);
  await expect(page.locator('.drawer').getByText(/UX-COMPRA-T25/).first(), 'controle positivo: a compra abre para quem consulta').toBeVisible({ timeout: 20_000 });
  await expect(page.locator('[data-contract="compra-ordens"]')).toHaveCount(0);

  expect((await postar(page, `/producao/ordens/${antes.ordem}/material/conferir`, {})).status).toBe(403);
  expect((await postar(page, '/producao/apontamento/material', corpoDoConsumo(antes, '1'))).status).toBe(403);
  const quadro = await page.goto(`/producao/quadro?os=${antes.ordem}`);
  expect(quadro?.status(), 'sem producao.access o quadro não abre').toBe(403);
  expect(lona()).toEqual(antes);
});

test('QA T25 · isolamento · a empresa 99 não vê a compra nem a OS da 98, e não confere nem baixa', async ({ page, browser }) => {
  const antes = lona();
  // Controle positivo: a mesma URL, no 98, mostra a OS.
  await entrar(page, `/producao/quadro?os=${antes.ordem}`);
  await expect(page.getByRole('dialog').getByText('Fachada em lona UX98').first()).toBeVisible({ timeout: 20_000 });

  const p99 = await outroNavegador(browser);
  await entrar(p99, `/producao/quadro?os=${antes.ordem}`, USER_99);
  await expect(p99.getByText('OS não encontrada', { exact: true })).toBeVisible({ timeout: 20_000 });
  await expect(p99.getByText(/UX98/)).toHaveCount(0);
  await p99.goto(`/compras?compra_id=${antes.compra}`);
  await p99.waitForLoadState('networkidle').catch(() => {});
  await expect(p99.getByRole('heading', { name: 'Compras', level: 1 })).toBeVisible({ timeout: 20_000 });
  await expect(p99.getByText(/UX98|UX-COMPRA/)).toHaveCount(0);
  // O admin da 99 não tem o papel do PCP na empresa dele: a recusa sai antes de procurar a OS.
  expect([403, 404]).toContain((await postar(p99, `/producao/ordens/${antes.ordem}/material/conferir`, {})).status);
  expect((await postar(p99, '/producao/apontamento/material', corpoDoConsumo(antes, '1'))).status).toBe(404);
  expect(lona()).toEqual(antes);
  await p99.context().close();
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T25 — COMPRA → CONSUMO NA OS. A lona chegou (20) e a OS da fachada, que gasta 12, esperava por ela.
test('T25 · Gráfica · compras e produção · da lona comprada até o consumo lançado na OS certa (Compras → Ficha da OS → Apontamento)', async ({ page }) => {
  const m = new Medidor(page, 'T25', 'Levar a lona comprada até o consumo na OS que a esperava');
  const antes = lona();
  expect(antes, 'fixture: compra recebida, OS esperando e nada consumido').toMatchObject({ status: 'received', situacao: 'aguardando_material', linhas: 0 });
  expect(Number(antes.saldo)).toBe(20);
  const op = `OP ${antes.ordem}`;
  await entrar(page, '/compras');
  m.iniciar();

  await m.passo('abrir a compra da lona', async () => {
    await m.clicar(page.getByRole('row').filter({ hasText: 'UX-COMPRA-T25' }).first().getByText('UX-COMPRA-T25'));
    await expect(page.locator('.drawer').getByText(/UX-COMPRA-T25/).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('ir para a OS que espera a lona', async () => {
    const link = page.locator('[data-contract="compra-ordens"]').getByRole('link', { name: new RegExp(op) });
    if (await apareceu(link)) {
      await m.lembrar('número da OS', link);
      await m.clicar(link);
    } else {
      m.defeito('T25: a compra recebida não diz qual OS espera o material');
      await m.contorno(`/producao/quadro?os=${antes.ordem}`, 'a compra não leva à OS que espera o material');
    }
    await expect(page.getByRole('dialog').getByRole('heading', { name: op })).toBeVisible({ timeout: 20_000 });
    await m.conferirContexto('a OS da fachada em lona', page.getByRole('dialog').getByText('Fachada em lona UX98'));
  });

  await m.passo('conferir o material', async () => {
    await m.clicar(page.getByRole('dialog').getByRole('button', { name: 'Conferir material' }));
    await expect(page.getByRole('dialog').getByText(/Material conferido/)).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('ir para o apontamento e iniciar a etapa', async () => {
    const ir = page.getByRole('dialog').getByRole('link', { name: 'Apontar esta OS' });
    if (await apareceu(ir)) await m.clicar(ir);
    else await m.contorno('/producao/apontamento', 'a ficha da OS não leva ao apontamento');
    await m.clicar(page.getByRole('button', { name: new RegExp(`^${op} .*iniciar$`) }));
    await expect(page.getByText(new RegExp(`${op} · Mercado Bom Preço`)).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('lançar o consumo da lona', async () => {
    await m.clicar(page.locator('.pcv-ap').filter({ hasText: `Você · ${op}` }).last().getByRole('button', { name: 'Material', exact: true }));
    const form = page.getByRole('form', { name: 'Apontar material' });
    const material = form.getByRole('combobox', { name: 'Material' });
    if (!/Lona frontlit/.test(await material.innerText())) {
      m.defeito('T25: a OS tem um material só e a tela manda escolher');
      await m.clicar(material);
      await m.clicar(page.getByRole('option', { name: /Lona frontlit/ }));
    }
    await expect(material, 'o previsto da receita (6 × 2 peças) aparece para o operador comparar').toContainText('previsto 12');
    await m.digitar(form.getByLabel('Quantidade'), 'quantidade gasta', '12');
    await m.clicar(form.getByRole('button', { name: /^Baixar 12/ }));
    await expect(page.getByText(/Material usado: Lona frontlit 440 g UX98 12/)).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('conferir no banco: 20 − 12 = 8, na OS certa', async () => {
    const d = lona();
    expect(d.status).toBe('received');
    expect(d.linhas).toBe(1);
    expect(Number(d.consumido), 'consumo ligado à OS').toBe(12);
    expect(Number(d.saldo), 'saldo do local').toBe(8);
    expect(Number(d.usado), '2º caminho: o que saiu da linha da compra').toBe(12);
  });

  await finalizar(m);
});

test('QA T25 · erro · baixar mais do que o rolo tem diz por quê e não grava', async ({ page }) => {
  const antes = lona();
  expect(antes.linhas, 'roda depois da T25: a etapa está em andamento').toBe(1);
  await entrar(page, '/producao/apontamento');
  await page.locator('.pcv-ap').filter({ hasText: `Você · OP ${antes.ordem}` }).last().getByRole('button', { name: 'Material', exact: true }).click();
  const form = page.getByRole('form', { name: 'Apontar material' });
  await form.getByRole('combobox', { name: 'Rolo' }).click();
  await page.getByRole('option', { name: /ROLO-UX98 · saldo 8/ }).click();
  await form.getByLabel('Quantidade').fill('50');
  await form.getByRole('button', { name: /^Baixar 50/ }).click();
  await expect(page.getByText('Este lote não tem saldo para a quantidade apontada.')).toBeVisible({ timeout: 10_000 });
  await expect(form.getByLabel('Quantidade'), 'o que foi digitado fica para corrigir').toHaveValue('50');
  expect(lona()).toEqual(antes);
  // Conclui a etapa que a T25 deixou aberta: com ela em andamento, o operador não inicia outra (T10) no mesmo banco.
  await entrar(page, '/producao/apontamento');
  await page.getByRole('button', { name: /Concluir etapa/i }).click();
  await expect(page.getByRole('button', { name: /Concluir etapa/i })).toHaveCount(0, { timeout: 20_000 });
});

// ───────────────────────────────────────────────────────────────────────────────────────────────
// T26 — OS ENTREGUE → PRÉVIA DA NFS-e. A venda soma 1.000 (650 de peça, 350 de instalação); a NFS-e é só
// da instalação. Para na prévia.
test('T26 · Gráfica · financeiro · da OS entregue até a prévia da NFS-e, sem redigitar (Ordem → Nfse/Emitir)', async ({ page }) => {
  const m = new Medidor(page, 'T26', 'Da OS entregue até a prévia da NFS-e da instalação (sem transmitir)');
  const antes = osDaNota();
  expect(antes.ambiente).toBe('homologacao');
  expect(antes.notas).toBe(0);
  await entrar(page, '/comunicacao-visual/ordens');
  m.iniciar();

  await m.passo('achar a OS entregue', async () => {
    await m.clicar(page.getByRole('group', { name: 'Filtrar por etapa' }).getByRole('button', { name: /^Entregue/ }));
    const linha = page.getByRole('row').filter({ hasText: CLIENTE_T26 });
    await expect(linha).toBeVisible({ timeout: 20_000 });
    await m.lembrar('cliente', linha.getByText(CLIENTE_T26));
    await m.clicar(linha.getByRole('link', { name: antes.numero }));
    await expect(page.getByRole('heading', { name: `OS ${antes.numero}` })).toBeVisible({ timeout: 20_000 });
    await m.conferirContexto('o cliente da OS', page.getByText(CLIENTE_T26));
  });

  await m.passo('abrir a NFS-e da OS', async () => {
    const emitir = page.getByRole('link', { name: 'Emitir NFS-e' });
    if (await apareceu(emitir)) await m.clicar(emitir);
    else await m.contorno('/nfse/emitir', 'a OS entregue não leva à NFS-e');
    await expect(page.locator('#tomador_nome')).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('conferir cliente, descrição e valor', async () => {
    const tomador = page.locator('#tomador_nome');
    const descricao = page.locator('#descricao');
    const valor = page.locator('#valor_servicos');
    if ((await tomador.inputValue()) !== CLIENTE_T26) {
      m.contextoPerdido('o cliente da OS não veio para a nota');
      await m.digitar(tomador, 'tomador', CLIENTE_T26);
    }
    if (!/instala/i.test(await descricao.inputValue())) {
      m.contextoPerdido('o serviço da OS não veio para a descrição');
      await m.digitar(descricao, 'descrição do serviço', 'Instalação de painel de fachada');
    }
    if (Number(await valor.inputValue()) !== 350) {
      m.contextoPerdido(`o valor da instalação não veio (a tela trouxe "${await valor.inputValue()}")`);
      await m.digitar(valor, 'valor dos serviços', '350');
    }
    await expect(page.locator('#lc116_codigo')).toHaveValue('24.01');
  });

  await m.passo('prévia em homologação, sem emitir', async () => {
    await expect(page.getByText('Ambiente: Homologação (testes)')).toBeVisible();
    await expect(page.getByText('Valor líquido', { exact: true })).toBeVisible({ timeout: 10_000 });
    expect(osDaNota().notas, 'nenhuma NFS-e nasceu').toBe(0);
  });

  await finalizar(m);
});

test('QA T26 · erro · venda sem parte de serviço diz por quê, não sugere valor e trava o envio', async ({ page }) => {
  const a = osDaNota();
  await entrar(page, `/nfse/emitir?transaction_id=${a.vendaSemServico}&separada=1`);
  await expect(page.getByText(/A venda não tem parte serviço/).first()).toBeVisible({ timeout: 20_000 });
  await expect(page.locator('#valor_servicos')).toHaveValue('');
  await expect(page.locator('form button[type="submit"]').filter({ hasText: /Emitir NFSe/i })).toBeDisabled();
  expect(osDaNota().notas).toBe(0);
});

test('QA T26 · permissão · quem não emite nota vê a OS sem o botão, e o servidor recusa', async ({ page }) => {
  const a = osDaNota();
  await entrar(page, `/comunicacao-visual/ordens/${a.os}`, USER_SO_CONSULTA_98);
  await expect(page.getByRole('heading', { name: `OS ${a.numero}` }), 'controle positivo: a OS abre').toBeVisible({ timeout: 20_000 });
  await expect(page.getByRole('link', { name: 'Emitir NFS-e' })).toHaveCount(0);
  expect((await postar(page, `/nfse/transactions/${a.venda}/emitir`, { separada: true })).status).toBe(403);
  const tela = await page.goto(`/nfse/emitir?transaction_id=${a.venda}&separada=1`);
  expect(tela?.status()).toBe(403);
  await expect(page.getByText(CLIENTE_T26)).toHaveCount(0);
  expect(osDaNota().notas).toBe(0);
});

test('QA T26 · isolamento · a empresa 99 com a OS ou a venda da 98 na URL não vê tomador nem valor', async ({ page, browser }) => {
  const a = osDaNota();
  // Controle positivo: no 98 a mesma URL traz cliente e valor.
  await entrar(page, `/nfse/emitir?transaction_id=${a.venda}&separada=1`);
  await expect(page.locator('#tomador_nome')).toHaveValue(CLIENTE_T26, { timeout: 20_000 });
  await expect(page.locator('#valor_servicos')).toHaveValue('350');

  const p99 = await outroNavegador(browser);
  await entrar(p99, '/comunicacao-visual/ordens', USER_99);
  const os = await p99.goto(`/comunicacao-visual/ordens/${a.os}`);
  expect(os?.status(), 'a OS da 98 não existe para a 99').toBe(404);
  for (const sufixo of ['&separada=1', '']) {
    await p99.goto(`/nfse/emitir?transaction_id=${a.venda}${sufixo}`);
    await expect(p99.locator('#tomador_nome')).toHaveValue('', { timeout: 20_000 });
    await expect(p99.locator('#valor_servicos')).toHaveValue('');
    const html = await p99.content();
    expect(html).not.toContain('UX98');
    expect(html).not.toContain('UX-VENDA-T26');
  }
  expect((await postar(p99, `/nfse/transactions/${a.venda}/emitir`, { separada: true })).status).toBe(404);
  expect(osDaNota().notas).toBe(0);
  await p99.context().close();
});

// A rota resolve o registro ANTES de a sessão ter empresa. Cada endereço abre num navegador novo, direto do login,
// sem visitar outra tela. Grava uma NFS-e fictícia só no banco local (nada é transmitido) e a apaga no fim.
test('QA T26 · isolamento · 1ª requisição depois do login não abre OS, orçamento, venda nem nota da 98', async ({ browser }) => {
  const a = osDaNota();
  const { ordem } = lona();
  const chave = `ux98-1a-req-${Date.now()}`;
  const nota = banco<number>(
    `DB::table('nfse_emissoes')->insertGetId(['business_id' => 98, 'competencia' => '2026-12-01', 'tomador_nome' => 'Tomador UX98', 'descricao' => 'Serviço UX98', 'valor_servicos' => 350, 'status' => 'emitida',`
    + ` 'xml_retorno' => '<NFSe>UX98</NFSe>', 'idempotency_key' => '${chave}', 'created_at' => now(), 'updated_at' => now()])`,
  );
  const orcamento = banco<number>(`DB::table('comvis_orcamentos')->where('business_id', 98)->min('id')`);
  const abrir = async (url: string, usuario: number) => {
    const p = await outroNavegador(browser);
    const r = await p.goto(`/_visreg-login/${usuario}?to=${encodeURIComponent(url)}`);
    const saida = { status: r?.status(), html: (await r?.text()) ?? '' };
    await p.context().close();
    return saida;
  };
  try {
    for (const url of [
      `/nfse/${nota}`, `/comunicacao-visual/ordens/${a.os}`, `/comunicacao-visual/api/orcamentos/${orcamento}`,
      `/producao/ordens/${ordem}/material`, `/producao/ordens/${ordem}/custo`, `/producao/vendas/${a.venda}/prazo`,
    ]) {
      expect((await abrir(url, 98)).status, `controle positivo: a 98 abre ${url}`).toBe(200);
      const outra = await abrir(url, USER_99);
      expect(outra.status, `a 99 não abre ${url}`).toBe(404);
      expect(outra.html).not.toContain('UX98');
    }
    expect((await abrir(`/nfse/${nota}/xml`, USER_99)).status).toBe(404);
    for (const url of [`/nfse/emitir?transaction_id=${a.venda}&separada=1`, `/nfse/emitir?transaction_id=${a.venda}`, '/comunicacao-visual/agenda', `/compras?compra_id=${lona().compra}`]) {
      expect((await abrir(url, USER_99)).html, `nada da 98 em ${url}`).not.toMatch(/UX98|UX-VENDA|UX-COMPRA/);
    }
  } finally {
    banco(`DB::table('nfse_emissoes')->where('idempotency_key', '${chave}')->delete()`);
  }
});
