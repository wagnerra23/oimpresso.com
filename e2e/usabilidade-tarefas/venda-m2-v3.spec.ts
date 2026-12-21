import { execFileSync } from 'node:child_process';
import { test, expect, type Page } from '@playwright/test';
import { Medidor } from './medidor';

// T21 · orçamento por m² na Venda V3 (USABILIDADE-POR-TAREFA.md, tabela T18+). Arquivo próprio: roda depois
// do tarefas.spec.ts (ordem alfabética, 1 worker), então a venda que nasce aqui não é a que a T6 reimprime.
//
// Tenant fictício 98. Material, produto em m² e acabamento vêm do VisregUsabilidadeTarefasSeeder. Nada é
// enviado a cliente e nenhuma nota é emitida: a tarefa termina na venda gravada. A OS e as contas de emenda,
// mínimo e perímetro são provadas no Pest (OrcamentoPorM2JornadaTest, UC-V443/V447).
//
// Conta à mão: 2 peças de 1,25 × 1,00 m = 2,500 m²; perda de 5% = 2,625 m² × 50,00 = 131,25;
// 8 ilhoses × 1,50 = 12,00; total 143,25.
test.use({ storageState: { cookies: [], origins: [] }, viewport: { width: 1280, height: 800 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.setTimeout(240_000);

/** Lê o banco do runner (php artisan tinker). Só leitura. */
function banco<T = unknown>(php: string): T {
  const saida = execFileSync('php', ['artisan', 'tinker', `--execute=echo json_encode(${php});`], { encoding: 'utf8' });
  return JSON.parse(saida.trim().split('\n').pop() ?? 'null') as T;
}

async function entrar(page: Page, destino: string): Promise<void> {
  await page.goto(`/_visreg-login/98?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.isVisible().catch(() => false)) await cookies.click();
}

type Venda = { id: number; invoice_no: string; status: string; final_total: string };
const ultima = () =>
  banco<Venda | null>(`DB::table('transactions')->where('business_id', 98)->where('type', 'sell')->orderByDesc('id')->first(['id', 'invoice_no', 'status', 'final_total'])`);

test('T21 · Gráfica · vendedor · orçamento por m² na Venda V3: medidas, ilhós, PDF e virar venda (Sells/CreateV3)', async ({ page }) => {
  const m = new Medidor(page, 'T21', 'Orçamento por m² na Venda V3 com ilhós, PDF e virar venda');
  await entrar(page, '/sells/create-v3');
  const busca = page.getByPlaceholder(/Buscar produto por nome, SKU/i);
  await expect(busca).toBeVisible({ timeout: 20_000 });
  const antes = ultima()?.id ?? 0;
  let orcamento: Venda | null = null;
  m.iniciar();

  await m.passo('escolher a lona', async () => {
    await m.teclar(busca, 'busca de produto', 'UX-0021');
    const opcao = page.getByRole('button', { name: /Lona impressa UX98/ }).first();
    await expect(opcao).toBeVisible({ timeout: 20_000 });
    await m.clicar(opcao);
  });

  const lancar = page.getByRole('dialog');
  await m.passo('medidas e ilhós, com o preço do cadastro', async () => {
    await expect(lancar.getByText(/Preço do material Lona 440g UX98/)).toBeVisible({ timeout: 20_000 });
    await m.digitar(lancar.getByLabel('Peças'), 'peças', '2');
    await m.digitar(lancar.getByLabel('Altura'), 'altura', '1,25');
    await m.digitar(lancar.getByLabel('Largura'), 'largura', '1');
    await m.clicar(lancar.getByRole('checkbox', { name: /Ilhós/ }));
    await m.digitar(lancar.getByLabel('Quantidade de Ilhós'), 'quantidade de ilhós', '8');
    await expect(lancar.getByText('2,625 m²')).toBeVisible({ timeout: 20_000 });
    await expect(lancar.getByText(/143,25/).first()).toBeVisible({ timeout: 20_000 });
  });

  await m.passo('adicionar e salvar o orçamento', async () => {
    await m.clicar(lancar.getByRole('button', { name: 'Adicionar à venda' }));
    await expect(lancar).toBeHidden({ timeout: 20_000 });
    await m.clicar(page.getByRole('button', { name: 'Salvar como orçamento' }));
    await page.waitForURL(/\/sells\/quotations/, { timeout: 30_000 });
    orcamento = ultima();
    expect(orcamento?.id ?? 0, 'nenhum orçamento novo no banco').toBeGreaterThan(antes);
    expect(Number(orcamento?.final_total)).toBeCloseTo(143.25, 2);
    expect(orcamento?.status).toBe('draft');
  });

  await m.passo('reabrir pela lista de cotações', async () => {
    const linha = page.getByRole('row').filter({ hasText: orcamento?.invoice_no ?? '—' }).first();
    await m.clicar(linha.getByRole('link', { name: /Editar/ }));
    await page.waitForURL(/\/edit-v3$/, { timeout: 30_000 });
    await expect(page.getByRole('button', { name: 'Transformar em venda' })).toBeVisible({ timeout: 20_000 });
    await m.conferirContexto('a linha volta com o valor da conta', page.getByText(/143,25/));
  });

  await m.passo('abrir o PDF do orçamento', async () => {
    const link = page.getByRole('link', { name: 'PDF do orçamento salvo' });
    const aba = page.context().waitForEvent('page', { timeout: 15_000 });
    await m.clicar(link);
    await (await aba).close().catch(() => {});
    const pdf = await page.request.get((await link.getAttribute('href')) ?? '');
    expect(pdf.status()).toBe(200);
    expect(pdf.headers()['content-type']).toContain('application/pdf');
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
  });

  await m.passo('transformar em venda', async () => {
    await m.clicar(page.getByRole('button', { name: 'Transformar em venda' }));
    await page.waitForURL((u) => !u.pathname.endsWith('/edit-v3'), { timeout: 30_000 });
    const venda = ultima();
    expect(venda?.id).toBe(orcamento?.id);
    expect(venda?.status).toBe('final');
    expect(Number(venda?.final_total)).toBeCloseTo(143.25, 2);
    const area = banco<string>(`DB::table('transaction_sell_lines')->where('transaction_id', ${venda?.id ?? 0})->value('quantity')`);
    expect(Number(area)).toBeCloseTo(2.625, 3);
  });

  m.concluir();
  const r = m.gravar();
  expect(r.concluiu, `${m.id} travou em "${m.travouEm}": ${m.erro}`).toBe(true);
});
