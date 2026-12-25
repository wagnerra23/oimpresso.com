import { test, expect, type Page } from '@playwright/test';

// E2E de comportamento — OS FUNCIONAL fim-a-fim (PACOTE QUALIDADE-9 PR-1 · ADR 0264 G-3).
// Fonte do contrato: resources/js/Pages/OficinaAuto/ServiceOrders/Board.casos.md (re-ancorado Onda Q2)
//   UC-11 (caminho da Larissa): criar OS (cliente+veículo) → DVI com semáforo → foto no
//   laudo → lançar a mão de obra → pedir aprovação → avançar etapa (executar) → imprimir A4.
//
// A APROVAÇÃO DO CLIENTE em si acontece fora da tela (link público + PIN via WhatsApp,
// rota /aprovar-os/{token} — AprovacaoOsController). Aqui provamos o lado Larissa:
// o pedido fica registrado e a execução avança via gate de etapa
// (override de responsável registrado na trilha quando a checklist bloqueia).
//
// Locators RESILIENTES — label/role/text que já EXISTEM nos componentes. NUNCA classe
// CSS (L-24 / _PROPOSTA-0244). ZERO edição nas telas vivas (charter-protected).
//
// Auto-suficiente em dados: cria o veículo e a OS via UI (o seed mínimo VisregTenantSeeder
// só tem o contato "Walk-In Customer" biz=1 — NÃO mexemos em seeder, Tier 0).

const PLACA = `QA9${String(Date.now()).slice(-4)}`; // única por run; DB do CI nasce zerado

test.describe.serial('UC-11 · OS funcional fim-a-fim (caminho da Larissa)', () => {
  test.setTimeout(180_000);

  test('UC-11 · criar veículo → criar OS → DVI semáforo → foto → mão de obra → pedir aprovação → avançar → imprimir', async ({ page }) => {
    // Stub de window.print em TODOS os frames (o print real dispara no iframe oculto
    // via contentWindow.print() — headless não tem diálogo de impressão).
    await page.addInitScript(() => {
      window.print = () => {
        (window as unknown as { __printCalled?: boolean }).__printCalled = true;
      };
    });

    // ── 1. Cadastrar o veículo que chegou no balcão ────────────────────────────
    await page.goto('/oficina-auto/veiculos/create');
    await page.getByLabel(/Placa principal/i).fill(PLACA);
    await page.locator('#vehicle_type').click();
    await page.getByRole('option').first().click();
    await page.getByRole('button', { name: /Salvar veículo/i }).click();
    await page.waitForLoadState('networkidle');

    // ── 2. Criar a OS (veículo + tipo + cliente) ───────────────────────────────
    await page.goto('/oficina-auto/ordens-servico/create');

    // Veículo (busca com até cinco resultados)
    await page.getByLabel(/Buscar por placa, modelo ou cliente/i).fill(PLACA);
    await page.getByRole('list', { name: 'Veículos encontrados' }).getByRole('button', { name: new RegExp(PLACA, 'i') }).first().click();

    // Tipo de OS = Mecânica (usa o quadro de etapas Recepção → Pronto p/ retirar)
    await page.locator('#order_type').click();
    await page.getByRole('option', { name: /Mecânica/i }).click();

    // Cliente (gate de aprovação WhatsApp precisa de destinatário)
    const clientePicker = page.getByRole('combobox').filter({ hasText: /Selecione o cliente/i });
    test.skip(
      (await clientePicker.count()) === 0,
      'Campo Cliente ausente (controller não enviou contacts — seed sem contato biz=1).',
    );
    await clientePicker.click();
    await page.getByPlaceholder(/Buscar cliente/i).fill('Walk');
    await page.getByRole('option', { name: /Walk-In Customer/i }).first().click();

    await page.locator('#notes').fill('E2E UC-11 — barulho no freio dianteiro.');
    await page.getByRole('button', { name: /Abrir OS/i }).click();
    // Sucesso REAL = redirect pro Show da OS (/ordens-servico/{id}). Sem isso o resto do
    // fluxo falha longe da causa (lição do run 27273605033: falha silenciosa de submit
    // só apareceu no drawer, 3 passos depois).
    await expect(page).toHaveURL(/\/oficina-auto\/ordens-servico\/\d+$/, { timeout: 15_000 });

    // ── 3. Achar o card no quadro e abrir o documento vivo (drawer) ────────────
    // /producao-oficina virou redirect permanente pro Quadro de OS canônico
    // (ServiceOrders/Board.tsx — workspace unificado #2551); o goto prova o redirect.
    await page.goto('/oficina-auto/producao-oficina');
    await page.waitForLoadState('networkidle');
    const busca = page.getByPlaceholder(/Placa, cliente, serviço ou número/i);
    await expect(busca).toBeVisible();
    await busca.fill(PLACA);

    const recepcao = page.getByLabel('Coluna Recepção');
    await expect(recepcao).toBeVisible();
    // Busca do Board é server-side (debounce + router.get) — timeout cobre o round-trip.
    const card = recepcao.getByRole('button').filter({ hasText: new RegExp(PLACA, 'i') }).first();
    await expect(card, `card da OS recém-criada (${PLACA}) deve aparecer em Recepção`).toBeVisible({ timeout: 15_000 });
    await card.click();

    // Drawer rico aberto — seções canônicas do charter visíveis.
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByRole('tab', { name: /Vistoria e fotos/ })).toBeVisible();
    await drawer.getByRole('tab', { name: /Vistoria e fotos/ }).click();

    // ── 4. Vistoria DVI com semáforo 1-toque (OS-V2-2) ─────────────────────────
    await drawer.getByRole('button', { name: /Adicionar primeiro item|^Item$/ }).first().click();
    await drawer.getByLabel('Sistema a vistoriar').click();
    await page.getByRole('option').first().click();
    // Severidade "Atenção" no semáforo (radiogroup do item novo)
    await drawer
      .getByRole('radiogroup', { name: /Severidade de novo item/i })
      .getByRole('radio', { name: 'Atenção' })
      .click();
    await drawer.getByRole('button', { name: 'Confirmar item' }).click();
    // Item entra na lista editável com semáforo próprio
    await expect(drawer.getByLabel('Sistema vistoriado').first()).toBeVisible();

    // ── 5. Foto no laudo (OS-V2-1 — upload real via Modules/Arquivos) ──────────
    const pngPixel = Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
      'base64',
    );
    await drawer
      .locator('input[type="file"][accept*="image/jpeg"]')
      .setInputFiles({ name: 'uc11-laudo.png', mimeType: 'image/png', buffer: pngPixel });
    await expect(
      drawer.getByLabel(/Ampliar foto|Legenda da foto/).first(),
      'foto enviada deve aparecer no grid do laudo',
    ).toBeVisible({ timeout: 30_000 });

    // ── 5b. Lançar a mão de obra: é o que o cliente vê, e sem item não há o que aprovar ──
    await drawer.getByRole('tab', { name: 'Aprovação' }).click();
    await expect(drawer.getByRole('button', { name: /Pedir aprovação/i })).toBeDisabled();
    await drawer.getByRole('tab', { name: 'Serviço' }).click();
    await drawer.getByRole('button', { name: 'Adicionar item' }).click();
    const formItem = page.getByRole('dialog', { name: 'Adicionar item' });
    await formItem.getByRole('button', { name: /Mão de obra/ }).click();
    await formItem.getByLabel(/Descrição/).fill('Revisão do freio dianteiro');
    await formItem.getByLabel(/Valor unit/).fill('120,00');
    await formItem.getByRole('button', { name: 'Adicionar', exact: true }).click();
    await expect(formItem).toBeHidden({ timeout: 15_000 });
    await expect(drawer.getByText('Revisão do freio dianteiro').first()).toBeVisible({ timeout: 15_000 });

    // ── 6. Pedir aprovação do cliente (OS-V2-3 — gate hero) ────────────────────
    await drawer.getByRole('tab', { name: 'Aprovação' }).click();
    await drawer.getByRole('button', { name: /Pedir aprovação/i }).click();
    // O cliente do teste pode não ter celular: a tela diz que o link saiu, ou entrega o link para copiar (UC-OSH-39).
    const enviado = drawer.getByText(/Link enviado em|O link ainda não foi enviado|Pedido feito/).first();
    const emMaos = drawer.getByTestId('aprovacao-em-maos');
    await expect(enviado.or(emMaos).first()).toBeVisible({ timeout: 15_000 });
    if (await emMaos.isVisible()) {
      await expect(drawer.getByText(/Aguardando aprovação/).first()).toBeVisible();
      await expect(emMaos.getByRole('button', { name: 'Copiar link' })).toBeVisible();
    }

    // ── 7. Executar: avançar a etapa pelo gate (checklist ou override) ─────────
    // Caminho feliz: o botão da ação (os-avancar-etapa) habilitado. Conferência travando (ex.:
    // aprovação pendente — o cliente aprova fora desta tela): override de responsável,
    // registrado na trilha (contrato do ServiceOrderStageGate).
    // OS recém-criada ainda não entrou no fluxo: Larissa clica "Iniciar o fluxo" e só então o
    // próximo passo oferece o avanço. Esperamos um dos três: isVisible() sem espera caía na
    // janela de carregamento e pulava o clique (run 27275373607).
    const iniciar = drawer.getByRole('button', { name: 'Iniciar o fluxo' });
    const avancar = drawer.getByTestId('os-avancar-etapa');
    const override = drawer.getByRole('button', { name: /Avançar mesmo assim/i });
    await expect(iniciar.or(avancar).first(), 'o próximo passo deve carregar').toBeVisible({ timeout: 30_000 });
    if (await iniciar.isVisible()) {
      await iniciar.click();
      await expect(avancar, 'depois de iniciar, o próximo passo oferece a ação da etapa').toBeVisible({ timeout: 30_000 });
    }
    // Enquanto a tela relê, o botão fica à mostra e desabilitado: só dá para escolher depois que ela termina.
    await expect(async () => {
      expect((await avancar.isEnabled()) || (await override.isVisible())).toBe(true);
    }, 'o próximo passo termina de carregar').toPass({ timeout: 30_000 });
    await (await avancar.isEnabled() ? avancar : override).click();
    await expect(page.getByText(/A OS mudou de etapa/i).first()).toBeVisible({ timeout: 15_000 });

    // Histórico (OS-V2-4) registra a transição (quem · quando · de→para).
    await drawer.getByRole('tab', { name: 'Histórico' }).click();
    await expect(drawer.getByRole('list', { name: 'Histórico da OS' }).getByRole('listitem').first()).toBeVisible({ timeout: 15_000 });

    // ── 8. Imprimir A4 (iframe oculto + print pelo parent) ─────────────────────
    await drawer.getByRole('button', { name: 'Imprimir' }).click();
    await expect(page.locator('#service-order-print-iframe')).toBeAttached({ timeout: 15_000 });
    await expect(page.getByText(/Falha ao gerar impressão/i)).toHaveCount(0);
  });
});
