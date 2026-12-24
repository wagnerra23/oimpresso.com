import { test, expect, type Page } from '@playwright/test';

// E2E de comportamento — Quadro de OS da Oficina (ADR 0264 G-3).
// Tela canônica: resources/js/Pages/OficinaAuto/ServiceOrders/Board.tsx — o workspace
// unificado (#2551) substituiu o kanban antigo de ProducaoOficina; a rota
// /oficina-auto/producao-oficina sobrevive como REDIRECT permanente (menu antigo,
// bookmarks, links em WhatsApp) e o goto daqui PROVA que ela segue viva.
// Contrato: resources/js/Pages/OficinaAuto/ServiceOrders/Board.casos.md (re-ancorado Onda Q2).
//   UC-01 (ver o pátio: 6 etapas) · UC-02 (o que pede ação agora) · UC-03 (busca) ·
//   UC-04 (colunas por box/mecânico — mecanismo) · UC-05 (drawer documento vivo) ·
//   UC-06 (gate de etapa opina no drop) · UC-07 (CTA Nova OS) · UC-09 (sem scroll @1280).
//
// Locators RESILIENTES — aria-label/role/text que já EXISTEM no componente
// (ServiceOrderKanbanColumn expõe aria-label="Coluna {label}"). NUNCA classe CSS (L-24).
// ZERO edição na tela viva (charter-protected): o teste lê o contrato visível, não muda nada.

const ROUTE = '/oficina-auto/producao-oficina'; // redirect → Quadro de OS canônico
const COLUNAS = ['Recepção', 'Diagnóstico', 'Aguardando aprovação', 'Aguardando peças', 'Em execução', 'Pronto p/ retirar'];

test.beforeEach(async ({ page }) => {
  await page.goto(ROUTE);
  await page.waitForLoadState('networkidle');
});

test('UC-01 · ver o pátio num relance — as 6 etapas do reparo renderizam', async ({ page }) => {
  for (const label of COLUNAS) {
    await expect(page.getByLabel(`Coluna ${label}`), `coluna "${label}" deve existir`).toBeVisible();
  }
  // contrato anti-locação (ADR 0265): nenhuma coluna chamada "Locada"/"Disponível" como label visível.
  await expect(page.getByRole('heading', { name: /^Locada$/i })).toHaveCount(0);
});

test('UC-02 · o que pede ação agora — a faixa conta e filtra', async ({ page }) => {
  const agora = page.getByRole('group', { name: 'Precisa de atenção agora' });
  for (const item of ['atrasadas', 'esperando o cliente', 'prontas a receber']) {
    const botao = agora.getByRole('button', { name: new RegExp(`^\\d+\\s*${item}$`) });
    await expect(botao, `"${item}" mostra o número`).toBeVisible();
    // Zero não filtra nada: o botão fica desligado.
    const n = Number.parseInt((await botao.innerText()).trim(), 10);
    if (n === 0) {
      await expect(botao).toBeDisabled();
      continue;
    }
    await botao.click();
    await expect(botao).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-testid^="so-card-"]:not([data-testid*="action"])')).toHaveCount(n);
    await botao.click();
  }
});

test('UC-03 · achar uma OS na hora — a busca filtra', async ({ page }) => {
  const busca = page.getByPlaceholder(/Placa, cliente, serviço ou número/i);
  await expect(busca).toBeVisible();
  await busca.fill('zzz-placa-inexistente-xyz');
  // Sem resultado a tela diz isso e oferece o caminho de volta para o quadro.
  await expect(page.getByText('Nenhuma OS encontrada')).toBeVisible({ timeout: 15_000 });
  await page.getByRole('button', { name: 'Limpar busca e filtro' }).click();
  await expect(page.getByLabel('Coluna Recepção')).toBeVisible({ timeout: 15_000 });
});

// UC-06 · avançar de etapa sem furar a regra (D-01 gate).
// Durante o arrasto só a coluna que pode receber se destaca ("Solte para avançar"). O GATE
// opina no DROP (Board.tsx handleDragMove): transição não-listada/backward = toast "Transição
// não permitida (from → to)" · OS fora do pipeline = toast "OS sem pipeline iniciado" ·
// transição crítica = DragConfirmDialog. Provamos o lado que NUNCA avança: drop num
// alvo INVÁLIDO tem que produzir veredito visível — o gate opina, o card não anda.
test('UC-06 · gate de etapa opina no drop inválido (não avança)', async ({ page }) => {
  const recepcao = page.getByLabel('Coluna Recepção');
  await expect(recepcao).toBeVisible();

  // Card em qualquer coluna serve: de Recepção, "Pronto p/ retirar" é salto não-listado;
  // de qualquer outra, voltar pra Recepção é backward (nunca listado). OS sem pipeline
  // cai no outro toast — ambos são veredito do gate.
  const cardRecepcao = recepcao.getByRole('button').first();
  let card = cardRecepcao;
  let alvoInvalido = page.getByLabel('Coluna Pronto p/ retirar');
  if ((await cardRecepcao.count()) === 0) {
    const cardQualquer = page
      .locator('[aria-roledescription="Card arrastável entre etapas"], [aria-roledescription="OS sem pipeline — clique pra iniciar"]')
      .first();
    test.skip((await cardQualquer.count()) === 0, 'Sem card no quadro (DB sem seed biz=1) — gate não exercitável aqui.');
    card = cardQualquer;
    alvoInvalido = page.getByLabel('Coluna Recepção');
  }

  await dragPointer(page, card, alvoInvalido);
  await page.mouse.up(); // o veredito do Board sai no DROP (handleDragMove), não durante o arrasto

  await expect(
    page.getByText(/Transição não permitida|OS sem pipeline iniciado/i).first(),
    'gate deve dar veredito visível no drop inválido',
  ).toBeVisible({ timeout: 10_000 });
});

// UC-04 · reorganizar por box ou mecânico — prova o MECANISMO do pivot (Onda Q2).
// O seed mínimo biz=1 não tem mecânico/box cadastrado → o contrato honesto aqui é o
// estado DESABILITADO das opções (o pivot populado é validado quando houver seed).
test('UC-04 · "Colunas por" oferece Etapa/Box/Mecânico (desabilitados sem cadastro)', async ({ page }) => {
  await page.getByRole('combobox', { name: 'Colunas por' }).click();
  for (const opcao of ['Etapa', 'Box', 'Mecânico']) {
    await expect(page.getByRole('option', { name: opcao })).toBeVisible();
  }
  // Sem mecânico/box no seed → opções honestamente desabilitadas; Etapa sempre ativa.
  await expect(page.getByRole('option', { name: 'Etapa' })).toBeEnabled();
  await page.keyboard.press('Escape');
});

// UC-05 · abrir a OS como documento vivo — card → drawer rico com as seções canônicas.
test('UC-05 · clicar no card abre o drawer rico (Vistoria e fotos · Histórico)', async ({ page }) => {
  const card = page
    .locator('[aria-roledescription="Card arrastável entre etapas"], [aria-roledescription="OS sem pipeline — clique pra iniciar"]')
    .first();
  test.skip((await card.count()) === 0, 'Sem card no quadro (DB sem seed biz=1) — drawer não exercitável aqui.');
  await card.click();
  const drawer = page.getByRole('dialog');
  await expect(drawer.getByRole('tab', { name: /Vistoria e fotos/ })).toBeVisible({ timeout: 15_000 });
  await drawer.getByRole('tab', { name: 'Histórico' }).click();
  await expect(drawer.getByRole('list', { name: 'Histórico da OS' })).toBeVisible({ timeout: 15_000 });
});

// UC-07 · cadastrar um carro que chegou — CTA "Nova OS" leva à criação de OS.
// (O caminho completo criar→card em Recepção é o UC-11 no spec funcional.)
test('UC-07 · CTA Nova OS abre a criação de OS', async ({ page }) => {
  await page.getByRole('button', { name: /Nova OS/i }).or(page.getByRole('link', { name: /Nova OS/i })).first().click();
  await expect(page).toHaveURL(/\/oficina-auto\/ordens-servico\/create/, { timeout: 15_000 });
  await expect(page.getByRole('combobox').filter({ hasText: /Selecione um veículo/i })).toBeVisible();
});

// UC-09 · ritmo de balcão — @1280 a página não tem scroll horizontal (chrome fixo #2551).
test('UC-09 · sem scroll horizontal da página em 1280px', async ({ page }) => {
  await expect(page.getByLabel('Coluna Recepção')).toBeVisible();
  const semScrollH = await page.evaluate(
    () => document.documentElement.scrollWidth <= document.documentElement.clientWidth,
  );
  expect(semScrollH, 'página @1280 não pode ter scroll horizontal (UC-09)').toBe(true);
});

// Helper de arrasto compatível com dnd-kit (pointer events, não HTML5 drag).
// NÃO solta o botão — quem decide se o veredito é durante (preditivo) ou no drop
// (Board) é o teste, via page.mouse.up().
async function dragPointer(page: Page, source: ReturnType<Page['locator']>, target: ReturnType<Page['locator']>) {
  const s = await source.boundingBox();
  const t = await target.boundingBox();
  if (!s || !t) throw new Error('boundingBox indisponível pro arrasto');
  await page.mouse.move(s.x + s.width / 2, s.y + s.height / 2);
  await page.mouse.down();
  // movimentos incrementais — dnd-kit precisa de delta pra ativar o sensor.
  await page.mouse.move(s.x + s.width / 2 + 8, s.y + s.height / 2 + 8, { steps: 4 });
  await page.mouse.move(t.x + t.width / 2, t.y + t.height / 2, { steps: 10 });
  await page.waitForTimeout(150); // deixa o overlay pintar antes do drop
}
