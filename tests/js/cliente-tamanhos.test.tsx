// Tamanhos que a cliente veste (UC-VLOJ-238), na aba Identificação da gaveta. Gravação: tests/Feature/Domain/Loja/TamanhosDaClienteTest.php.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import IdentificacaoTab from '@/Pages/Cliente/_drawer/IdentificacaoTab';

let corpos: Record<string, unknown>[] = [];
beforeEach(() => {
  corpos = [];
  vi.stubGlobal('fetch', vi.fn(async (_u: string, init?: RequestInit) => {
    corpos.push(JSON.parse(String(init?.body ?? '{}')) as Record<string, unknown>);
    return new Response(JSON.stringify({ success: true, contact: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · tamanhos que veste', () => {
  it('UC-CIDX-55 · grava só o campo que mudou, ao sair dele; vazio fica fechado e empresa não tem', async () => {
    const { unmount } = render(<IdentificacaoTab contact={{ id: 2, name: 'Marina Costa', tipo: 'PF', tamanho_blusa: 'M' }} />);
    const blusa = screen.getByLabelText('Blusa') as HTMLInputElement;
    expect(blusa.value).toBe('M');
    expect(blusa.closest('details')!.open).toBe(true);
    fireEvent.blur(blusa); // não mudou: não grava
    const calca = screen.getByLabelText('Calça');
    fireEvent.change(calca, { target: { value: ' 40 ' } });
    fireEvent.blur(calca);
    await waitFor(() => expect(corpos).toEqual([{ tamanho_calca: '40' }]));
    unmount();
    const outro = render(<IdentificacaoTab contact={{ id: 3, name: 'Paulo Lima', tipo: 'PF' }} />);
    expect(screen.getByLabelText('Calçado').closest('details')!.open).toBe(false);
    outro.unmount();
    render(<IdentificacaoTab contact={{ id: 4, name: 'Loja Ltda', tipo: 'PJ' }} />);
    expect(screen.queryByText('Tamanhos que veste')).toBeNull();
  });
});
