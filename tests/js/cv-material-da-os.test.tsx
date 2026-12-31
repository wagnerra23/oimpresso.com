/**
 * Material guardado e metro real da bobina, na ficha da OS da gráfica.
 *   UC-CVRES-02 · mostra o que precisa, o que está guardado e o que falta;
 *   UC-CVBOB-03 · mostra previsto, real e diferença, e manda os metros como a pessoa digitou, com vírgula.
 * O que NÃO prova: a conta e a baixa (Pest ReservaEMetroDaBobinaContratoTest).
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { MaterialGuardado, MetroDaBobina } from '@/Pages/ComunicacaoVisual/_components/MaterialDaOs';
import type { Mudancas } from '@/Pages/ComunicacaoVisual/_components/MudancasDaOs';

afterEach(cleanup);

const base: Mudancas = { ligado: {}, historico: [], versao_aberta: null, terceiros: [], fornecedores: [], saldo: [], entregas: [], prateleira: null, pendencias: [] };
const enviar = vi.fn(async () => ({}));
const bloco = { osId: 7, ocupado: false, enviar, agir: (fn: () => Promise<unknown>) => { void fn(); } };
const confirmar = { material_id: 3, material: 'Lona', largura_m: 1.5, previsto_m: 4, previsto_so_esta_m: 2, os: [{ id: 7, numero: 'OS-7' }, { id: 8, numero: 'OS-8' }] };
const bobina = (x: Partial<NonNullable<Mudancas['bobina']>>): Mudancas => ({ ...base, bobina: { confirmar: [], usos: [], motivos: ['Cor errada'], guarda_sobra: true, ...x } });

describe('material da OS', () => {
  it('desligado: nenhum cartão', () => {
    const { container } = render(<><MaterialGuardado {...bloco} m={base} podeMudar /><MetroDaBobina {...bloco} m={base} podeConfirmar podeDesfazer /></>);
    expect(container.textContent).toBe('');
  });

  it('UC-CVRES-02 · o que falta fica à vista, e quem só vê não tem botão', () => {
    const m = { ...base, reserva: [{ material: 'Lona', product_id: 1, precisa: 15, guardado: 10, falta: 5, de_outra: true, reservou: true }] };
    const { rerender } = render(<MaterialGuardado {...bloco} m={m} podeMudar />);
    expect(screen.getByText('Faltam 5 m²')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Passar a vez' })).toBeTruthy();
    rerender(<MaterialGuardado {...bloco} m={m} podeMudar={false} />);
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('UC-CVBOB-03 · confirma os metros com vírgula e pede o motivo do que se perdeu', async () => {
    render(<MetroDaBobina {...bloco} m={bobina({ confirmar: [confirmar] })} podeConfirmar podeDesfazer />);
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar os metros' }));
    fireEvent.change(screen.getByLabelText('Metros que saíram'), { target: { value: '4,5' } });
    expect(document.body.textContent).toContain('0,5 m a mais');
    expect(document.body.textContent).toContain('saem 6,75 m²');
    fireEvent.change(screen.getByLabelText('Desses, perdidos'), { target: { value: '0,5' } });
    const botao = screen.getByRole<HTMLButtonElement>('button', { name: 'Confirmar' });
    expect(botao.disabled).toBe(true); // falta o motivo
    fireEvent.change(screen.getByLabelText('Desses, perdidos'), { target: { value: '' } });
    fireEvent.click(botao);
    await waitFor(() => expect(enviar).toHaveBeenCalled());
    expect(enviar).toHaveBeenCalledWith('/comunicacao-visual/api/os/7/metro-da-bobina', expect.objectContaining({ material_id: 3, metros: 4.5, perdidos: null, so_esta: false, falta_imprimir: false, chave: expect.stringMatching(/^[0-9a-f-]{36}$/) }));
  });

  it('UC-CVBOB-03 · previsto, real e diferença; sem ver custo, nenhum valor', () => {
    const uso = { id: 1, material: 'Lona', previsto_m: 4, real_m: 5, diferenca_m: 1, diferenca_pct: 25, m2: 7.5, custo: null, impressao_m: 5, perdidos_m: 0.5, motivo: 'Cor errada', juntas: 1, lote: 'B1', sobra_m: 45, sobra_esperada_m: 46, quando: '2026-10-20T08:00:00-03:00', pode_desfazer: true };
    render(<MetroDaBobina {...bloco} m={bobina({ usos: [uso] })} podeConfirmar podeDesfazer />);
    const texto = document.body.textContent ?? '';
    for (const t of ['previsto 4 m · real 5 m', '1 m a mais (25%)', '0,5 m perdidos: Cor errada', 'sobraram 45 m (pela conta seriam 46 m)']) expect(texto).toContain(t);
    expect(texto).not.toContain('R$');
  });
});
