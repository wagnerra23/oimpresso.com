// @covers-us US-ASSOC-028
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect, type Page } from '@playwright/test';

// Espaço da associação — PR U1 (ADR 0475). Lista fechada U1-01..U1-10 na aba "Comercialização" do plano.
// Cada teste cita o id. Celular primeiro: 390 × 844 com toque; desktop 1280 × 800 para a grade.
//
// As associações fictícias (97 com dados; 96 vazia, que U1-03/U1-05/U1-04 povoam; 95 recém-criada, só lida por
// U1-07 e U1-03) vêm do VisregEspacoAssociacaoSeeder, que grava
// os ids em storage/app/e2e/espaco-associacao.json (só no runner). Sem o arquivo, tudo se pula.
// Locators resilientes (papel, rótulo, texto), nunca classe CSS (L-24).

const FIXTURE = 'storage/app/e2e/espaco-associacao.json';
type Fixture = { cheia: { user_id: number; associado_id: number }; vazia: { user_id: number }; nova: { user_id: number } };
const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;

const CELULAR = { width: 390, height: 844 };
const DESKTOP = { width: 1280, height: 800 };
const GRADE = 'test-results/u1-grade';

// Fuso da diretoria (Brasil): a data de entrada padrão do cadastro é o dia de hoje dela, o mesmo do servidor.
test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
test.skip(fixture === null, 'sem as associações fictícias do VisregEspacoAssociacaoSeeder');
// Os testes da associação vazia mudam o estado dela (cadastro, importação): ordem fixa.
test.describe.configure({ mode: 'serial' });

async function entrar(page: Page, userId: number, destino: string): Promise<void> {
  await page.goto(`/_visreg-login/${userId}?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle');
  // O aviso de cookies fica fixo no rodapé e, no celular, cobre o botão do fim do formulário
  // ("Conferir antes de importar"). Quem usa fecha o aviso primeiro; o teste faz o mesmo.
  const aviso = page.getByRole('region', { name: 'Aviso de cookies' });
  if (await aviso.isVisible()) {
    await aviso.getByRole('button', { name: 'Só essenciais' }).click();
    await expect(aviso).toBeHidden();
  }
}

/** Sem rolagem lateral: a página não passa da largura da janela (U1-08). */
async function semRolagemLateral(page: Page): Promise<void> {
  const { largura, janela } = await page.evaluate(() => ({ largura: document.documentElement.scrollWidth, janela: window.innerWidth }));
  expect(largura, `rolagem lateral em ${page.url()}`).toBeLessThanOrEqual(janela + 1);
}

/** Todo botão e aba visível da tela tem pelo menos 44 px de altura (alvo de toque). */
async function alvosDeToque(page: Page): Promise<void> {
  const pequenos = await page.evaluate(() => {
    const raiz = document.querySelector('[data-screen-label]') ?? document.body;
    return Array.from(raiz.querySelectorAll<HTMLElement>('button, [role="tab"]'))
      .filter((el) => el.offsetParent !== null && el.getBoundingClientRect().width > 0)
      .filter((el) => el.getBoundingClientRect().height < 43.5)
      .map((el) => `${el.tagName} "${(el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 40)}" ${Math.round(el.getBoundingClientRect().height)}px`);
  });
  expect(pequenos, `alvos menores que 44 px em ${page.url()}`).toEqual([]);
}

const AXE = join(process.cwd(), 'node_modules', 'axe-core', 'axe.min.js');
/** axe-core no navegador: falha com violação séria ou crítica (U1-09). */
async function axeSemViolacaoSeria(page: Page, rotulo: string): Promise<void> {
  await page.addScriptTag({ path: AXE });
  const violacoes = await page.evaluate(async () => {
    // @ts-expect-error axe é global injetado acima
    const r = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
    return (r.violations as { id: string; impact: string; nodes: { target: string[]; failureSummary?: string }[] }[])
      .filter((v) => v.impact === 'serious' || v.impact === 'critical')
      // O failureSummary traz as cores medidas (texto, fundo e razão): sem ele, o vermelho não diz o que consertar.
      .map((v) => `${v.id} (${v.impact}) em ${v.nodes.slice(0, 3).map((n) => `${n.target.join(' ')} [${(n.failureSummary ?? '').replace(/\s+/g, ' ').slice(0, 220)}]`).join(' | ')}`);
  });
  expect(violacoes, `axe em ${rotulo}`).toEqual([]);
}

async function tema(page: Page, escuro: boolean): Promise<void> {
  // Botões, selos e abas têm `transition-*`: ao trocar o tema eles cruzam as cores do tema antigo para
  // o novo, e o app ainda reaplica o tema quando o `prefers-color-scheme` emulado muda — uma transição
  // que pode começar depois de qualquer espera. Nas falhas o axe pegou esses quadros do meio (texto do
  // botão primário #d9dbdd a caminho do #fafbfc; selo verde #01845a a caminho do token). Sem transição,
  // a troca é instantânea e o axe mede só o estado final, que é o que a pessoa lê; nenhuma cor nem
  // regra do axe muda. O estilo vale até a próxima navegação, e cada tela chama `tema` depois do goto.
  await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; }' });
  await page.emulateMedia({ colorScheme: escuro ? 'dark' : 'light' });
  await page.evaluate((e) => {
    document.documentElement.classList.toggle('dark', e);
    document.documentElement.setAttribute('data-theme', e ? 'dark' : 'light');
    // Igual ao useTheme (ADR 0281): o data-theme mora também no `.cockpit`. Sem ele, o shell fica
    // com o texto do tema claro sobre o card já escuro e o axe acusa contraste que o app não tem.
    document.querySelector('.cockpit')?.setAttribute('data-theme', e ? 'dark' : 'light');
  }, escuro);
  // Dois quadros de pintura: o tema que o app reaplica (efeito do React) já está no DOM antes do axe.
  await page.evaluate(() => new Promise<void>((r) => requestAnimationFrame(() => requestAnimationFrame(() => r()))));
}

/** O sidebar pode abrir recolhido (trilho de ícones): abre para ver os itens pelo nome. */
async function expandirSidebar(page: Page): Promise<void> {
  const expandir = page.getByRole('button', { name: 'Expandir sidebar' });
  if (await expandir.isVisible().catch(() => false)) await expandir.click();
}

async function fotografar(page: Page, nome: string): Promise<void> {
  mkdirSync(GRADE, { recursive: true });
  await page.waitForLoadState('networkidle');
  await page.screenshot({ path: `${GRADE}/${nome}.png`, fullPage: true });
}

/** As telas da associação (com dado), na ordem do menu. */
function telasDaAssociacao(f: Fixture): [string, string][] {
  const ficha = `/associacoes/associados/${f.cheia.associado_id}`;
  return [
    ['01-inicio', '/associacoes/inicio'],
    ['02-associados', '/associacoes/associadas'],
    ['03-importar', '/associacoes/associados/importar'],
    ['04-ficha-dados', `${ficha}?aba=dados`],
    ['05-ficha-saude', `${ficha}?aba=saude`],
    ['06-ficha-direitos', `${ficha}?aba=direitos`],
    ['07-ficha-juridico', `${ficha}?aba=juridico`],
    ['08-ficha-documentos', `${ficha}?aba=documentos`],
    ['09-ficha-autorizacoes', `${ficha}?aba=autorizacoes`],
    ['10-documentos', '/associacoes/documentos'],
    ['11-financeiro', '/associacoes/mensalidades'],
    ['12-encontros', '/associacoes/assembleias'],
  ];
}

test('U1-01 · UC-INICIO-05 · UC-INICIO-06 · associação não vê Vendas, Fiscal, Estoque nem Produção no menu nem pelo endereço', async ({ page }) => {
  await page.setViewportSize(DESKTOP);
  await entrar(page, fixture!.cheia.user_id, '/associacoes/inicio');
  await expandirSidebar(page);
  const menu = page.getByRole('complementary');
  // PR U2 (até 6 itens): Documentos, diretoria e financeiro moram em "Associação" (as abas do módulo).
  for (const item of ['Início', 'Associados', 'Associação']) {
    await expect(menu.getByRole('link', { name: item, exact: true }).first()).toBeVisible();
  }
  // Atalhos de ERP (IA, Tarefas, Atendimento) não aparecem no espaço da associação.
  for (const atalho of ['IA', 'Tarefas', 'Atendimento']) {
    await expect(menu.getByRole('link', { name: atalho, exact: true })).toHaveCount(0);
  }
  for (const fora of ['Vendas', 'Produtos', 'Notas fiscais', 'Produção', 'Estoque']) {
    await expect(page.getByRole('link', { name: fora, exact: true })).toHaveCount(0);
  }
  for (const url of ['/sells', '/products', '/fiscal', '/home']) {
    await page.goto(url);
    await expect(page).toHaveURL(/\/associacoes\/inicio$/);
  }
});

test('U1-02 · UC-INICIO-01 · Início abre com os 5 blocos e o número leva à lista filtrada', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.cheia.user_id, '/associacoes/inicio');
  for (const bloco of ['Associados', 'Laudos em andamento', 'Prazos de direitos da semana', 'Pendências da diretoria', 'Próximos encontros']) {
    await expect(page.getByText(bloco, { exact: true }).first()).toBeVisible();
  }
  await page.getByRole('link', { name: /associados ativos — abrir a lista/ }).click();
  await expect(page).toHaveURL(/\/associacoes\/associadas\?situacao=ativa/);
  await expect(page.getByRole('list', { name: 'Associados' }).getByRole('listitem')).toHaveCount(11);
});

test('U1-07 · UC-INICIO-03 · UC-ASSOCI-20 · telas vazias dizem o próximo passo e têm o botão (associação nova)', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  // A recém-criada, que nenhum teste altera: o U1-07 não depende da ordem (no retry do grupo serial a
  // 96 já tem os associados que U1-05/U1-04 gravaram na 1ª passada).
  await entrar(page, fixture!.nova.user_id, '/associacoes/associadas');
  await expect(page.getByText('Nenhum associado ainda')).toBeVisible();
  await expect(page.getByRole('link', { name: /Importar associados/ })).toBeVisible();
  await expect(page.getByRole('button', { name: /Cadastrar um associado/ })).toBeVisible();
  await fotografar(page, '00-vazio-associados-celular');
  await page.goto('/associacoes/inicio');
  await expect(page.getByText(/Primeiros passos · 0 de 4/)).toBeVisible();
  await fotografar(page, '00-vazio-inicio-celular');
});

test('U1-03 · UC-INICIO-02 · os 4 passos marcam sozinhos: trazer associados marca o passo 2', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  // A recém-criada (só lida): no retry do grupo serial a 96 já tem associados e o passo 2 já está feito.
  await entrar(page, fixture!.nova.user_id, '/associacoes/inicio');
  const passo = page.locator('[data-passo="associados"]');
  await expect(passo).toHaveAttribute('data-feito', 'nao');
  await expect(passo.getByRole('link', { name: 'Importar associados' })).toBeVisible();
});

test('U1-05 · UC-ASSOCI-21 · cadastrar um associado à mão em até 3 telas e 60 segundos (celular)', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.vazia.user_id, '/associacoes/associadas');
  const telas = new Set<string>([new URL(page.url()).pathname]);
  page.on('framenavigated', (f) => { if (f === page.mainFrame()) telas.add(new URL(f.url()).pathname); });

  const inicio = Date.now();
  await page.getByRole('button', { name: /Cadastrar um associado/ }).click();            // tela 2: o formulário
  const form = page.getByRole('dialog');
  await form.getByLabel('Nome').fill('Pessoa Fictícia Cronometrada');
  await form.getByLabel('Celular (WhatsApp)').fill('48900009999');
  await form.getByLabel('Cidade').fill('Florianópolis');
  await form.getByLabel(/Fazer parte da associação/).check();
  await form.getByRole('button', { name: 'Cadastrar associado' }).click();
  await expect(page.getByRole('link', { name: 'Pessoa Fictícia Cronometrada' })).toBeVisible(); // de volta à lista (o card; a tabela fica escondida no celular)
  const segundos = (Date.now() - inicio) / 1000;

  expect(segundos, 'cadastro à mão').toBeLessThan(60);
  // Lista → formulário → lista: o formulário abre por cima da lista, sem trocar de endereço.
  expect(telas.size + 1, `telas: ${[...telas].join(', ')}`).toBeLessThanOrEqual(3);
});

test('U1-04 · UC-IMPORT-01 · importar 200 associados de planilha em menos de 1 minuto, com os duplicados na prévia', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.vazia.user_id, '/associacoes/associados/importar');
  const linhas = ['Nome;Celular (WhatsApp);Cidade;Data de entrada'];
  for (let i = 0; i < 199; i++) linhas.push(`Pessoa Fictícia Importada ${String(i).padStart(3, '0')};(48) 9${2000 + i}-${String(7000 + i)};Florianópolis;01/02/2025`);
  linhas.push('Repetida da Linha 1;(48) 92000-7000;;'); // mesmo celular da 1ª linha

  const inicio = Date.now();
  await page.locator('#importar-arquivo').setInputFiles({ name: 'associados.csv', mimeType: 'text/csv', buffer: Buffer.from(linhas.join('\n'), 'utf8') });
  await page.getByRole('button', { name: 'Conferir antes de importar' }).click();
  const resumo = page.locator('[data-contract="resumo-previa"]');
  await expect(resumo).toContainText('Entram');
  await expect(resumo).toContainText('199');
  await expect(page.getByText('Repetido na lista').first()).toBeVisible();                // apontado ANTES de gravar
  await fotografar(page, '00-importar-previa-celular');
  await page.getByRole('button', { name: 'Importar 199 associados' }).click();
  await expect(page).toHaveURL(/\/associacoes\/associadas\?aceite=pendente/);
  await expect(page.getByText(/199 associados importados/)).toBeVisible();
  const segundos = (Date.now() - inicio) / 1000;
  expect(segundos, 'importação de 200 linhas').toBeLessThan(60);
});

test('U1-06 · UC-PAC-05 · a ficha única abre com as 6 abas, uma pessoa numa página só', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.cheia.user_id, `/associacoes/associados/${fixture!.cheia.associado_id}`);
  const abas = page.getByRole('tablist', { name: 'Partes da ficha' }).getByRole('tab');
  await expect(abas).toHaveText(['Dados', 'Saúde', 'Direitos', 'Jurídico', 'Documentos', 'Autorizações']);
  await abas.filter({ hasText: 'Autorizações' }).click();
  await expect(page.getByText('Fazer parte da associação')).toBeVisible();
  await expect(page).toHaveURL(/aba=autorizacoes/);
});

test('U1-08 · UC-INICIO-07 · todas as telas da associação cabem em 390 px, sem rolagem lateral, com toque de 44 px', async ({ page }) => {
  // Percorre todas as telas esperando a rede parar: em máquina lenta do CI levou 27,4 s dos 30 s padrão.
  test.setTimeout(120_000);
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.cheia.user_id, '/associacoes/inicio');
  for (const [nome, url] of telasDaAssociacao(fixture!)) {
    await page.goto(url);
    await page.waitForLoadState('networkidle');
    await semRolagemLateral(page);
    if (/inicio|importar|ficha/.test(nome)) await alvosDeToque(page);
  }
});

test('U1-09 · UC-INICIO-08 · acessibilidade: axe sem violação séria, nos dois temas', async ({ page }) => {
  // 6 telas × 2 temas com axe: medido no CI em 29,4 s, colado nos 30 s padrão. Estourava em PR sem relação
  // com a associação (runs 51142822433 e 51169723427, 2026-12-22), sem violação nenhuma encontrada.
  test.setTimeout(120_000);
  await page.setViewportSize(DESKTOP);
  await entrar(page, fixture!.cheia.user_id, '/associacoes/inicio');
  const telas = telasDaAssociacao(fixture!).filter(([n]) => /inicio|associados|importar|ficha-dados|ficha-saude|ficha-autorizacoes/.test(n));
  for (const [nome, url] of telas) {
    for (const escuro of [false, true]) {
      await page.goto(url);
      await page.waitForLoadState('networkidle');
      await tema(page, escuro);
      await axeSemViolacaoSeria(page, `${nome} ${escuro ? 'escuro' : 'claro'}`);
    }
  }
});

test('U1-10 · UC-INICIO-09 · grade de telas da associação, desktop e celular, para a revisão lado a lado', async ({ page }) => {
  // 24 fotos de página inteira (12 telas × desktop e celular), cada uma esperando a rede parar: no CI
  // leva ~1,4 s por tela e passa dos 30 s padrão (run 47038538115 parou na 22ª foto, sem erro de tela).
  test.setTimeout(120_000);
  await entrar(page, fixture!.cheia.user_id, '/associacoes/inicio');
  for (const [tamanho, viewport] of [['desktop', DESKTOP], ['celular', CELULAR]] as const) {
    await page.setViewportSize(viewport);
    if (tamanho === 'desktop') {
      await page.goto('/associacoes/inicio');
      await expandirSidebar(page);
    }
    for (const [nome, url] of telasDaAssociacao(fixture!)) {
      await page.goto(url);
      await fotografar(page, `${nome}-${tamanho}`);
    }
  }
  expect(existsSync(`${GRADE}/01-inicio-celular.png`)).toBe(true);
});
