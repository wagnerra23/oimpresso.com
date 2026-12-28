/**
 * Hub da CV — cartão "Roteiro da produção" (UC-CVOS-11 · US-COMVIS-003, decisão [W] 2026-10-26).
 *
 * Âncora: SPEC US-COMVIS-003 ("toda OS de comunicação visual nasce com o roteiro padrão da empresa").
 * A resposta da API abaixo é a forma de RoteiroPadraoController::show, escrita à mão.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

import { RoteiroPadraoCard } from '@/Pages/ComunicacaoVisual/_components/RoteiroPadraoCard';

function responde(corpo: unknown) {
  globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve(corpo) }) as unknown as typeof fetch;
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Hub CV · roteiro padrão da OS', () => {
  it('UC-CVOS-11 · mostra o roteiro padrão atual, e salvar só libera quando muda', async () => {
    responde({ roteiro_id: 7, roteiros: [{ id: 7, nome: 'Banner padrão', familia: 'Comunicação visual' }, { id: 8, nome: 'Fachada', familia: 'Projeto' }] });
    render(<RoteiroPadraoCard />);

    expect(await screen.findByText(/Banner padrão · Comunicação visual/)).not.toBeNull();
    expect((screen.getByRole('button', { name: 'Salvar roteiro' }) as HTMLButtonElement).disabled).toBe(true);
    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('/comunicacao-visual/api/roteiro-padrao');
    expect(init.method).toBe('GET');
  });

  it('UC-CVENV-10 · com envelopamento ligado, cria o roteiro do veículo num toque; desligado, nem aparece', async () => {
    const roteiros = [{ id: 7, nome: 'Banner padrão', familia: 'Comunicação visual' }];
    responde({ roteiro_id: 7, roteiros, veiculo_roteiro_id: null });
    const { unmount } = render(<RoteiroPadraoCard />);
    const criar = await screen.findByRole('button', { name: /limpar, desmontar, aplicar, montar/ });
    responde({ roteiro_id: 7, roteiros: [...roteiros, { id: 9, nome: 'Envelopamento de veículo', familia: 'Comunicação visual' }], veiculo_roteiro_id: 9 });
    fireEvent.click(criar);
    expect(await screen.findByText(/Envelopamento de veículo · Comunicação visual/)).not.toBeNull();
    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect([url, init.method]).toEqual(['/comunicacao-visual/api/roteiro-padrao/envelopamento', 'POST']);
    expect(screen.queryByRole('button', { name: /limpar, desmontar/ })).toBeNull();
    unmount();
    responde({ roteiro_id: 7, roteiros });
    render(<RoteiroPadraoCard />);
    await screen.findByText(/Banner padrão/);
    expect(screen.queryByText(/envelopamento de veículo/i)).toBeNull();
  });

  it('UC-CVOS-11 · sem roteiro ativo, diz onde cadastrar e não mostra o seletor', async () => {
    responde({ roteiro_id: null, roteiros: [] });
    render(<RoteiroPadraoCard />);

    expect(await screen.findByText(/Nenhum roteiro ativo/)).not.toBeNull();
    expect(screen.queryByRole('combobox')).toBeNull();
  });
});
