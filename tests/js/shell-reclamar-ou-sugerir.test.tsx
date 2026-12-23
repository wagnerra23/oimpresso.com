// Botão "Reclamar ou sugerir" do AppShellV2 (ADR 0105 — Voz do Cliente).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05, UC-SHELL-06, UC-SHELL-08).
// O que NÃO prova: gravação e isolamento por empresa — isso é do Pest
// (tests/Feature/VozDoCliente/ReclamarContratoTest.php). Aqui: o botão some sem o módulo, o
// diálogo manda a URL e o data-screen-label sem a pessoa digitar, e o toast confirma.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const props: { shell: { voz_do_cliente: boolean }; csrf_token: string } = { shell: { voz_do_cliente: true }, csrf_token: 'tok' };
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props }) }));
const sucesso = vi.fn();
vi.mock('sonner', () => ({ toast: { success: (...a: unknown[]) => sucesso(...a), error: vi.fn() } }));

import ReclamarOuSugerir from '@/Components/shared/ReclamarOuSugerir';

// O mesmo texto de SinalController::MSG_RECEBIDO (o Pest prova o lado do servidor).
const MSG_RECEBIDO = 'Recebido. Obrigado — isso vai para a fila de melhorias.';

const fetchMock = vi.fn();

beforeEach(() => {
  props.shell.voz_do_cliente = true;
  fetchMock.mockReset();
  globalThis.fetch = fetchMock as unknown as typeof fetch;
  window.history.pushState({}, '', '/fisio/pacientes/12?aba=documentos');
});
afterEach(() => {
  cleanup();
  document.body.innerHTML = '';
});

describe('Reclamar ou sugerir', () => {
  it('UC-SHELL-05 · sem o VozDoCliente ativo para a empresa o botão não aparece', () => {
    props.shell.voz_do_cliente = false;
    render(<ReclamarOuSugerir />);
    expect(screen.queryByRole('button', { name: 'Reclamar ou sugerir' })).toBeNull();
  });

  it('UC-SHELL-05 · fica fixo na barra lateral, sem flutuar sobre a tela (ROTA LIVRE: cobria as opções da venda)', () => {
    const { rerender } = render(<ReclamarOuSugerir />);
    const btn = screen.getByRole('button', { name: 'Reclamar ou sugerir' });
    expect(btn.getAttribute('data-variante')).toBe('sidebar');
    expect(btn.className).toContain('sb-item');
    expect(btn.style.position).not.toBe('fixed');
    expect(btn.textContent).toContain('Reclamar ou sugerir');
    // Barra recolhida (rail): só o ícone, o nome acessível continua.
    rerender(<ReclamarOuSugerir compacto />);
    expect(screen.getByRole('button', { name: 'Reclamar ou sugerir' }).textContent).toBe('');
  });

  it('UC-SHELL-05 · com a barra lateral escondida, vira ícone no canto inferior ESQUERDO, longe das ações à direita', () => {
    render(<ReclamarOuSugerir variante="flutuante" />);
    const btn = screen.getByRole('button', { name: 'Reclamar ou sugerir' });
    expect(btn.style.position).toBe('fixed');
    expect(btn.style.left).toBe('16px');
    expect(btn.style.right).toBe('');
  });

  it('UC-SHELL-06 · envia tipo, texto, severidade, URL e data-screen-label e mostra o toast', async () => {
    fetchMock.mockResolvedValue({ ok: true, status: 201, json: () => Promise.resolve({ ok: true, msg: MSG_RECEBIDO }) });
    render(
      <div data-screen-label="Fisio · Ficha do paciente">
        <ReclamarOuSugerir />
      </div>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
    fireEvent.change(screen.getByLabelText('O que aconteceu?'), { target: { value: 'A data da receita não veio.' } });
    fireEvent.click(screen.getByRole('radio', { name: 'Atrapalha' }));
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));

    await waitFor(() => expect(sucesso).toHaveBeenCalledWith(MSG_RECEBIDO));
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('/voz-do-cliente/sinal');
    expect((init.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('tok');
    expect(JSON.parse(String(init.body))).toEqual({
      tipo: 'problema',
      texto: 'A data da receita não veio.',
      severidade: 2,
      url_vista: '/fisio/pacientes/12?aba=documentos',
      tela: 'Fisio · Ficha do paciente',
    });
    expect(JSON.parse(String(init.body))).not.toHaveProperty('business_id');
  });

  it('UC-SHELL-06 · texto curto não envia e explica o que falta', () => {
    render(<ReclamarOuSugerir />);
    fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getByRole('alert').textContent).toContain('Conte um pouco mais');
  });

  it('UC-SHELL-06 · sugestão não pergunta severidade e vai com severidade nula', async () => {
    fetchMock.mockResolvedValue({ ok: true, status: 201, json: () => Promise.resolve({ ok: true }) });
    render(<ReclamarOuSugerir />);
    fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Sugestão' }));
    expect(screen.queryByText('Quanto atrapalha? (opcional)')).toBeNull();
    fireEvent.change(screen.getByLabelText('O que você sugere?'), { target: { value: 'Atalho para repetir a venda.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    await waitFor(() => expect(sucesso).toHaveBeenCalledWith(MSG_RECEBIDO));
    const corpo = JSON.parse(String((fetchMock.mock.calls[0] as [string, RequestInit])[1].body));
    expect(corpo.tipo).toBe('sugestao');
    expect(corpo.severidade).toBeNull();
    expect(corpo.tela).toBeNull();
  });

  it('UC-SHELL-06 · antes de enviar avisa que a tela e o primeiro nome vão gravados junto', () => {
    render(<ReclamarOuSugerir />);
    fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
    const aviso = screen.getByRole('dialog').textContent ?? '';
    expect(aviso).toContain('a tela em que você está');
    expect(aviso).toContain('o seu primeiro nome');
  });

  it('UC-SHELL-08 · 403 é sessão sem empresa, e a mensagem diz isso, sem falar de permissão', async () => {
    fetchMock.mockResolvedValue({ ok: false, status: 403, json: () => Promise.resolve({ message: 'Sessao sem business' }) });
    render(<ReclamarOuSugerir />);
    fireEvent.click(screen.getByRole('button', { name: 'Reclamar ou sugerir' }));
    fireEvent.change(screen.getByLabelText('O que aconteceu?'), { target: { value: 'A tela travou ao salvar.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toContain('não está ligada a nenhuma empresa');
    expect(alerta.textContent).not.toMatch(/permiss/i);
    expect(sucesso).not.toHaveBeenCalled();
  });
});
