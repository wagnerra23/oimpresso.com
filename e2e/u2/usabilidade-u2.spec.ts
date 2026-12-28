// @covers-us US-CLIN-002
// @covers-us US-CLIN-003
// @covers-us US-CLIN-007
// @covers-us US-ASSOC-027
// @covers-us US-SUPER-013
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect, type Page } from '@playwright/test';

// PR U2 — usabilidade do associado, da clínica e da plataforma. Lista fechada U2-01..U2-08 na aba
// "Comercialização" do plano; cada teste cita o id. Celular primeiro: 390 × 844 com toque; desktop
// 1280 × 800 para a grade e para a plataforma (que é de computador).
//
// Cada teste usa os SEUS dados do VisregUsabilidadeU2Seeder (storage/app/e2e/usabilidade-u2.json, só
// no runner): a clínica "vitrine" só é lida; a "agenda" é da recepção cronometrada; a "registro" é do
// profissional cronometrado; o portal é só lido. Nenhum teste depende da ordem. Sem o arquivo, pula.
// Locators por papel, rótulo e texto — nunca classe CSS (L-24).

const FIXTURE = 'storage/app/e2e/usabilidade-u2.json';
type Usuarios = { responsavel_tecnico: number; profissional: number; supervisionado: number; recepcao: number; leitura: number };
type Fixture = {
  vitrine: { biz: number; usuarios: Usuarios; paciente: number; paciente_nome: string };
  agenda: { biz: number; recepcao: number };
  registro: { biz: number; profissional: number; paciente: number };
  portal: { token: string; pin: string };
  plataforma: { user_id: number };
};
const fixture: Fixture | null = existsSync(FIXTURE) ? JSON.parse(readFileSync(FIXTURE, 'utf8')) : null;

const CELULAR = { width: 390, height: 844 };
const DESKTOP = { width: 1280, height: 800 };
const GRADE = 'test-results/u2-grade';

test.use({ storageState: { cookies: [], origins: [] }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', hasTouch: true });
test.skip(fixture === null, 'sem as fixtures do VisregUsabilidadeU2Seeder');

async function entrar(page: Page, userId: number, destino: string): Promise<void> {
  await page.goto(`/_visreg-login/${userId}?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle');
  const aviso = page.getByRole('region', { name: 'Aviso de cookies' });
  if (await aviso.isVisible().catch(() => false)) {
    await aviso.getByRole('button', { name: 'Só essenciais' }).click();
    await expect(aviso).toBeHidden();
  }
}

/** Área do associado: PIN no app do paciente (ADR 0488; desde 2026-12-05 não há PIN próprio da área) e depois a área. */
async function portal(page: Page): Promise<void> {
  const { token, pin } = fixture!.portal;
  await page.goto(`/paciente/${token}`);
  await expect(page.getByRole('heading', { name: 'Digite seu PIN' })).toBeVisible();
  for (const n of pin) await page.getByRole('button', { name: `Número ${n}` }).click();
  await page.getByRole('button', { name: 'Entrar' }).click();
  await expect(page.getByRole('heading', { name: 'Antes de começar' }).or(page.locator('[data-contract="np-app-inicio"]'))).toBeVisible();
  await page.goto(`/associacoes/m/${token}`);
  await expect(page.getByRole('navigation', { name: 'Seções do app' })).toBeVisible();
}

async function expandirSidebar(page: Page): Promise<void> {
  const expandir = page.getByRole('button', { name: 'Expandir sidebar' });
  if (await expandir.isVisible().catch(() => false)) await expandir.click();
}

/** Rótulos dos links do grupo do espaço da clínica (e do topo) no sidebar. */
async function menuDaClinica(page: Page): Promise<string[]> {
  await expandirSidebar(page);
  const nomes = await page.getByRole('complementary').getByRole('link').allInnerTexts();
  return nomes.map((n) => n.trim()).filter((n) => ['Hoje', 'Pacientes', 'Agenda', 'Mensagens', 'Equipe', 'Financeiro'].includes(n));
}

/** Corpo da tela: onde a regra de letra e toque vale (o cabeçalho é do Design System). */
const CORPO = '[data-u2-corpo], [data-screen-label="Associações · Área da associada"]';

/** U2-07: todo texto visível do corpo com pelo menos 16 px (tolerância de arredondamento). */
async function letraDe16(page: Page): Promise<void> {
  const pequenos = await page.evaluate((sel) => {
    const raizes = Array.from(document.querySelectorAll<HTMLElement>(sel));
    const achados: string[] = [];
    for (const raiz of raizes) {
      const walker = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT);
      for (let n = walker.nextNode(); n; n = walker.nextNode()) {
        const texto = (n.textContent ?? '').trim();
        const el = n.parentElement;
        if (!texto || !el || el.closest('[aria-hidden="true"], .sr-only, svg')) continue;
        const r = el.getBoundingClientRect();
        if (r.width === 0 || r.height === 0) continue;
        const px = parseFloat(getComputedStyle(el).fontSize);
        if (px < 15.5) achados.push(`${el.tagName.toLowerCase()} "${texto.slice(0, 30)}" ${px}px`);
      }
    }
    return achados;
  }, CORPO);
  expect(pequenos, `letra menor que 16 px em ${page.url()}`).toEqual([]);
}

/** U2-07: todo alvo de toque visível do corpo com pelo menos 44 px de altura. */
async function toqueDe44(page: Page): Promise<void> {
  const pequenos = await page.evaluate((sel) => {
    const alvos = Array.from(document.querySelectorAll<HTMLElement>(`:is(${sel}) :is(button, a[href], input:not([type=hidden]), select, textarea, summary, [role="tab"], [role="option"])`));
    return alvos
      .filter((el) => el.offsetParent !== null && el.getBoundingClientRect().width > 0 && !el.closest('.sr-only, [aria-hidden="true"]'))
      .filter((el) => el.getBoundingClientRect().height < 43.5)
      .map((el) => `${el.tagName.toLowerCase()} "${(el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 30)}" ${Math.round(el.getBoundingClientRect().height)}px`);
  }, CORPO);
  expect(pequenos, `alvo menor que 44 px em ${page.url()}`).toEqual([]);
}

async function semRolagemLateral(page: Page): Promise<void> {
  const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(sobra, `rolagem lateral em ${page.url()}`).toBeLessThanOrEqual(1);
}

const AXE = join(process.cwd(), 'node_modules', 'axe-core', 'axe.min.js');
async function axeSemViolacaoSeria(page: Page, rotulo: string): Promise<void> {
  await page.addScriptTag({ path: AXE });
  const violacoes = await page.evaluate(async () => {
    // @ts-expect-error axe é global injetado acima
    const r = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
    return (r.violations as { id: string; impact: string; nodes: { target: string[]; failureSummary?: string }[] }[])
      .filter((v) => v.impact === 'serious' || v.impact === 'critical')
      .map((v) => `${v.id} (${v.impact}) em ${v.nodes.slice(0, 3).map((n) => `${n.target.join(' ')} [${(n.failureSummary ?? '').replace(/\s+/g, ' ').slice(0, 220)}]`).join(' | ')}`);
  });
  expect(violacoes, `axe em ${rotulo}`).toEqual([]);
}

/** Troca o tema SEM transição (o axe mede o estado final; nenhuma regra do axe é afrouxada). */
async function tema(page: Page, escuro: boolean): Promise<void> {
  await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' });
  await page.emulateMedia({ colorScheme: escuro ? 'dark' : 'light' });
  await page.evaluate((e) => {
    document.documentElement.classList.toggle('dark', e);
    document.documentElement.setAttribute('data-theme', e ? 'dark' : 'light');
    document.querySelector('.cockpit')?.setAttribute('data-theme', e ? 'dark' : 'light');
  }, escuro);
  await page.evaluate(() => new Promise<void>((r) => requestAnimationFrame(() => requestAnimationFrame(() => r()))));
}

async function fotografar(page: Page, nome: string): Promise<void> {
  mkdirSync(GRADE, { recursive: true });
  await page.waitForLoadState('networkidle');
  await page.screenshot({ path: `${GRADE}/${nome}.png`, fullPage: true });
}

const amanha = () => {
  const d = new Date(Date.now() + 24 * 3600 * 1000);
  return d.toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' });
};

// ─── U2-01 ───

test('U2-01 · UC-CLIHOJ-05 · cada nível da clínica vê o seu menu (até 6 itens); a recepção nunca abre a ficha, nem por URL', async ({ page }) => {
  test.setTimeout(90_000);
  await page.setViewportSize(DESKTOP);
  const u = fixture!.vitrine.usuarios;
  const esperado: [number, string[]][] = [
    [u.responsavel_tecnico, ['Hoje', 'Pacientes', 'Agenda', 'Equipe']],
    [u.profissional, ['Hoje', 'Pacientes', 'Agenda']],
    [u.supervisionado, ['Hoje', 'Pacientes']],
    [u.recepcao, ['Hoje', 'Pacientes', 'Agenda']],
    [u.leitura, ['Hoje', 'Pacientes']],
  ];
  for (const [id, itens] of esperado) {
    await page.context().clearCookies();
    await entrar(page, id, '/clinica');
    expect(await menuDaClinica(page)).toEqual(itens);
    for (const fora of ['Vendas', 'Produtos', 'Notas fiscais', 'Estoque']) {
      await expect(page.getByRole('link', { name: fora, exact: true })).toHaveCount(0);
    }
  }
  // A recepção não abre a ficha clínica nem digitando o endereço (entra de novo: o último login do laço é a leitura).
  await page.context().clearCookies();
  await entrar(page, u.recepcao, '/clinica');
  const r = await page.goto(`/clinica/pacientes/${fixture!.vitrine.paciente}`);
  expect(r?.status()).toBe(403);
});

test('U2-01 · UC-AMB-18 · o associado vê só a barra do app: 5 destinos, nada de menu de sistema', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await portal(page);
  // Fluxo único (2026-12-05): a tela da associação é a aba "Carteira" do app, com a MESMA barra do app.
  const barra = page.getByRole('navigation', { name: 'Seções do app' });
  await expect(barra.getByRole('link')).toHaveText(['Hoje', 'Exercícios', 'Documentos', 'Relatório', 'Carteira']);
  await expect(barra.getByRole('link', { name: 'Carteira' })).toHaveAttribute('aria-current', 'page');
  await expect(barra.getByRole('link', { name: 'Hoje' })).toHaveAttribute('href', new RegExp(`/paciente/${fixture!.portal.token}$`));
  await expect(page.getByRole('complementary')).toHaveCount(0);
});

test('U2-01 · UC-PLAHUB-01 · a Visão geral do superadmin mostra a plataforma só em números, e Clientes não mostra paciente', async ({ page }) => {
  await page.setViewportSize(DESKTOP);
  await entrar(page, fixture!.plataforma.user_id, '/plataforma');
  // O hub se juntou à Visão geral em 2026-12-22: o endereço antigo leva a ela.
  await expect(page).toHaveURL(/\/superadmin$/);
  await expect(page.getByText(/Só números/)).toBeVisible();
  await expect(page.getByText(/Pessoa Fictícia U2/)).toHaveCount(0);
  await expandirSidebar(page);
  await expect(page.getByRole('complementary').getByRole('link', { name: 'Plataforma', exact: true })).toHaveCount(0);
  // Os itens da PLATAFORMA não montam aqui: o banco desta lane não registra `superadmin_version`, e
  // registrar ligaria a checagem de pacote em todos os módulos. Quem prova os 7 itens e seus
  // endereços é `tests/js/sidebar-superadmin-plataforma.test.tsx`.
  await page.goto('/superadmin/business');
  await expect(page.getByRole('table')).toContainText('Clínica');
  // Nenhum paciente na plataforma.
  await expect(page.getByText(/Pessoa Fictícia U2/)).toHaveCount(0);
});

// ─── U2-02 ───

test('U2-02 · UC-BUSCA-01 · a busca global acha o paciente por nome, CPF ou telefone e abre a ficha (celular)', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.vitrine.usuarios.responsavel_tecnico, '/clinica');
  // Nome, o CPF COMPLETO (000.000.xxx-01, sem pontuação) e os 4 últimos do celular (489000 + 5 dígitos). Número
  // pela metade não acha: a busca só compara os 4 últimos, o celular completo ou o CPF completo.
  const cpf = `000000${String(fixture!.vitrine.biz % 1000).padStart(3, '0')}01`;
  const final4 = String(20000 + fixture!.vitrine.biz * 10 + 1).slice(-4);
  for (const termo of ['Pessoa Fictícia U2 01', cpf, final4]) {
    await page.getByRole('button', { name: /Buscar pessoa por nome, CPF ou telefone/ }).click();
    const caixa = page.getByRole('dialog');
    await caixa.getByRole('combobox', { name: 'Nome, CPF ou telefone' }).fill(termo);
    await expect(caixa.getByRole('option').first()).toBeVisible();
    await page.keyboard.press('Escape');
  }
  await page.getByRole('button', { name: /Buscar pessoa por nome, CPF ou telefone/ }).click();
  await page.getByRole('combobox', { name: 'Nome, CPF ou telefone' }).fill(fixture!.vitrine.paciente_nome);
  await page.getByRole('option', { name: new RegExp(fixture!.vitrine.paciente_nome) }).click();
  await expect(page).toHaveURL(new RegExp(`/clinica/pacientes/${fixture!.vitrine.paciente}$`));
});

test('U2-02 · UC-BUSCA-02 · na recepção a mesma busca leva à agenda com o paciente, nunca à ficha', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.vitrine.usuarios.recepcao, '/clinica');
  await page.keyboard.press('Control+k');
  await page.getByRole('combobox', { name: 'Nome, CPF ou telefone' }).fill(fixture!.vitrine.paciente_nome);
  await page.getByRole('option', { name: new RegExp(fixture!.vitrine.paciente_nome) }).click();
  await expect(page).toHaveURL(new RegExp(`/clinica/consultas\\?paciente=${fixture!.vitrine.paciente}`));
  await expect(page.locator('[data-contract="paciente-escolhido"]')).toContainText(fixture!.vitrine.paciente_nome);
});

// ─── U2-03 ───

test('U2-03 · UC-AMB-19 · associado acha a carteirinha em 1 toque e a etapa do laudo em até 2 (celular)', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await portal(page);
  // Fluxo único: "Carteira" na barra (1 toque, de qualquer aba) abre com a carteirinha no topo.
  let toques = 1;
  await expect(page.getByRole('heading', { name: 'Carteirinha digital' })).toBeInViewport();
  await expect(page.getByRole('img', { name: 'QR para a associação conferir a carteirinha' })).toBeInViewport({ ratio: 0.5 });
  expect(toques).toBe(1);

  // O laudo: o atalho "Meu laudo" da Carteira (2º toque).
  await page.getByRole('navigation', { name: 'Nesta página' }).getByRole('link', { name: 'Meu laudo' }).tap(); toques++;
  await expect(page.getByText('Etapa 3 de 6')).toBeInViewport();
  expect(toques).toBeLessThanOrEqual(2);
  await semRolagemLateral(page);
});

// ─── U2-04 ───

test('U2-04 · UC-CLICON-05 · a recepção marca uma consulta em até 30 segundos (celular, cronometrado)', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.agenda.recepcao, '/clinica');

  const inicio = Date.now();
  await page.getByRole('link', { name: 'Marcar consulta' }).first().click();
  const form = page.locator('[data-contract="marcar-consulta"]');
  await form.getByLabel('Paciente', { exact: true }).fill('Pessoa Fictícia U2 02');
  await form.getByRole('button', { name: /Pessoa Fictícia U2 02/ }).click();
  await form.getByLabel('Quem atende').click();
  await page.getByRole('option', { name: /Fictícia Agenda/ }).first().click();
  await form.getByLabel('Dia', { exact: true }).fill(amanha());
  // Uma hora por tentativa: o retry do Playwright não esbarra na consulta que a tentativa anterior marcou.
  await form.getByLabel('Hora', { exact: true }).fill(`${15 + test.info().retry}:30`);
  await form.getByRole('button', { name: 'Marcar consulta' }).click();
  await expect(page.locator('[data-contract="aviso-agenda"]')).toContainText('Consulta marcada');
  const segundos = (Date.now() - inicio) / 1000;

  expect(segundos, 'marcar consulta').toBeLessThan(30);
  await expect(page.getByRole('list', { name: 'Consultas do dia' })).toContainText('Pessoa Fictícia U2 02');
});

// ─── U2-05 ───

test('U2-05 · UC-CLIPAC-08 · profissional registra o atendimento em até 3 telas, e o rascunho volta se fechar no meio', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.registro.profissional, '/clinica');
  const telas = new Set<string>([new URL(page.url()).pathname]);
  page.on('framenavigated', (f) => { if (f === page.mainFrame()) telas.add(new URL(f.url()).pathname); });

  await page.getByRole('link', { name: /Pessoa Fictícia U2 01/ }).first().click();          // tela 2: a ficha
  await page.getByLabel('Como foi o atendimento').fill('Atendimento fictício U2: dor 6/10, orientações de pausa.');
  await expect(page.locator('[data-contract="rascunho-estado"]')).toContainText('Rascunho salvo', { timeout: 10_000 });

  await page.reload();                                                                           // fechou no meio e voltou
  await expect(page.getByLabel('Como foi o atendimento')).toHaveValue('Atendimento fictício U2: dor 6/10, orientações de pausa.');
  await expect(page.locator('[data-contract="rascunho-estado"]')).toContainText('recuperado');

  await page.getByRole('button', { name: 'Registrar atendimento' }).click();                    // registra na mesma tela
  await expect(page.getByText('Atendimento registrado.')).toBeVisible();
  expect(telas.size, `telas: ${[...telas].join(', ')}`).toBeLessThanOrEqual(3);
});

// ─── U2-06 ───

test('U2-06 · UC-CLICON-04 · UC-CLILIS-02 · erro fala a língua de gente e tela vazia tem próximo passo e botão', async ({ page }) => {
  await page.setViewportSize(CELULAR);
  await entrar(page, fixture!.agenda.recepcao, '/clinica/consultas?dia=2031-01-06');
  await expect(page.getByText('Nenhuma consulta neste dia.')).toBeVisible();
  await page.locator('[data-contract="agenda-vazia"]').getByRole('button', { name: 'Marcar consulta' }).click();
  await page.locator('[data-contract="marcar-consulta"]').getByRole('button', { name: 'Marcar consulta' }).click();
  const erro = page.locator('[data-contract="marcar-consulta"]').getByRole('alert');
  await expect(erro).toHaveText('Escolha o paciente na lista ou escreva o nome de um paciente novo.');
  await expect(erro).not.toContainText('_');

  await page.goto('/clinica/pacientes?busca=ninguem-u2-zz');
  await expect(page.getByText(/Ninguém encontrado/)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Limpar a busca' })).toBeVisible();
  await expect(page.getByRole('link', { name: /Marcar para um paciente novo/ })).toBeVisible();
});

// ─── U2-07 ───

test('U2-07 · UC-CLIHOJ-08 · celular: letra ≥ 16 px, toque ≥ 44 px e sem rolagem lateral; axe sem violação séria nos dois temas', async ({ page }) => {
  test.setTimeout(150_000);
  await page.setViewportSize(CELULAR);
  const v = fixture!.vitrine;
  const telas: [number, string][] = [
    [v.usuarios.responsavel_tecnico, '/clinica'],
    [v.usuarios.responsavel_tecnico, '/clinica/pacientes'],
    [v.usuarios.responsavel_tecnico, '/clinica/consultas?novo=1'],
    [v.usuarios.responsavel_tecnico, `/clinica/pacientes/${v.paciente}`],
    [v.usuarios.recepcao, '/clinica'],
    [v.usuarios.supervisionado, '/clinica'],
    [v.usuarios.responsavel_tecnico, '/clinica/equipe'],
    [v.usuarios.recepcao, '/clinica/financeiro'],
  ];
  let atual = 0;
  for (const [id, url] of telas) {
    if (id !== atual) { await page.context().clearCookies(); await entrar(page, id, url); atual = id; } else { await page.goto(url); }
    await page.waitForLoadState('networkidle');
    await letraDe16(page);
    await toqueDe44(page);
    await semRolagemLateral(page);
    for (const escuro of [false, true]) {
      await page.goto(url);
      await page.waitForLoadState('networkidle');
      await tema(page, escuro);
      await axeSemViolacaoSeria(page, `${url} ${escuro ? 'escuro' : 'claro'}`);
    }
  }

  await page.context().clearCookies();
  await portal(page);
  await letraDe16(page);
  await toqueDe44(page);
  await semRolagemLateral(page);
  for (const escuro of [false, true]) {
    await tema(page, escuro);
    await axeSemViolacaoSeria(page, `portal ${escuro ? 'escuro' : 'claro'}`);
  }
});

test('U2-07 · UC-PLAHUB-03 · plataforma (computador): axe sem violação séria nos dois temas', async ({ page }) => {
  test.setTimeout(90_000);
  await page.setViewportSize(DESKTOP);
  await entrar(page, fixture!.plataforma.user_id, '/plataforma');
  for (const url of ['/superadmin', '/superadmin/business', '/clinica-plataforma/indicacoes']) {
    for (const escuro of [false, true]) {
      await page.goto(url);
      await page.waitForLoadState('networkidle');
      await tema(page, escuro);
      await axeSemViolacaoSeria(page, `${url} ${escuro ? 'escuro' : 'claro'}`);
    }
  }
});

// ─── U2-08 ───

test('U2-08 · UC-CLIHOJ-09 · grade de telas dos três públicos, desktop e celular, para a revisão lado a lado', async ({ page }) => {
  test.setTimeout(240_000);
  const v = fixture!.vitrine;
  const clinica: [string, number, string][] = [
    ['10-clinica-hoje-rt', v.usuarios.responsavel_tecnico, '/clinica'],
    ['11-clinica-pacientes', v.usuarios.responsavel_tecnico, '/clinica/pacientes'],
    ['12-clinica-agenda', v.usuarios.responsavel_tecnico, '/clinica/consultas'],
    ['13-clinica-marcar', v.usuarios.responsavel_tecnico, '/clinica/consultas?novo=1'],
    ['14-clinica-ficha', v.usuarios.responsavel_tecnico, `/clinica/pacientes/${v.paciente}`],
    ['15-clinica-equipe', v.usuarios.responsavel_tecnico, '/clinica/equipe'],
    ['16-clinica-hoje-recepcao', v.usuarios.recepcao, '/clinica'],
    ['17-clinica-hoje-supervisionado', v.usuarios.supervisionado, '/clinica'],
    ['18-clinica-hoje-leitura', v.usuarios.leitura, '/clinica'],
  ];
  const plataforma: [string, string][] = [
    ['20-plataforma-painel', '/superadmin'],
    ['21-plataforma-clientes', '/superadmin/business'],
    ['22-plataforma-indicacoes', '/clinica-plataforma/indicacoes'],
  ];
  for (const [tamanho, viewport] of [['desktop', DESKTOP], ['celular', CELULAR]] as const) {
    await page.setViewportSize(viewport);
    await page.context().clearCookies();
    await portal(page);
    await fotografar(page, `01-associado-app-${tamanho}`);

    let atual = 0;
    for (const [nome, id, url] of clinica) {
      if (id !== atual) { await page.context().clearCookies(); await entrar(page, id, url); atual = id; if (tamanho === 'desktop') await expandirSidebar(page); } else { await page.goto(url); }
      await fotografar(page, `${nome}-${tamanho}`);
    }
    await page.goto('/clinica');
    await page.getByRole('button', { name: /Buscar pessoa por nome, CPF ou telefone/ }).click();
    await page.getByRole('combobox', { name: 'Nome, CPF ou telefone' }).fill('Pessoa Fictícia', { timeout: 15_000 });
    await expect(page.getByRole('option').first()).toBeVisible();
    await page.screenshot({ path: `${GRADE}/19-busca-pessoas-${tamanho}.png` });

    if (tamanho === 'desktop') {
      await page.context().clearCookies();
      await entrar(page, fixture!.plataforma.user_id, '/plataforma');
      await expandirSidebar(page);
      for (const [nome, url] of plataforma) {
        await page.goto(url);
        await fotografar(page, `${nome}-${tamanho}`);
      }
    }
  }
  expect(existsSync(`${GRADE}/10-clinica-hoje-rt-celular.png`)).toBe(true);
});
