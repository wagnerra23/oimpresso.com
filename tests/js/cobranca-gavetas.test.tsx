// Financeiro/Cobrança — detalhe e "Nova cobrança" no Sheet do DS.
//
// Cobre UC-COB-21 (resources/js/Pages/Financeiro/Cobranca/Index.casos.md).
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn(), reload: vi.fn() } }));

import DrawerCobranca from '@/Pages/Financeiro/Cobranca/_components/DrawerCobranca';
import SheetNovaCobranca from '@/Pages/Financeiro/Cobranca/_components/SheetNovaCobranca';
import type { Cobranca } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const COB = {
  id: 42, tipo: 'boleto', status: 'paga', gateway: 'inter', account_id: null,
  contato: 'Pagador teste', contato_doc: null, valor: 150, vencimento: '2026-12-20',
  emitida_em: '2026-12-01T10:00:00-03:00', paga_em: '2026-12-10T15:30:00-03:00', cancelada_em: null,
  origem_type: null, origem_id: null, origem_label: null, nosso_numero: null, linha_digitavel: null,
  codigo_barras: null, pix_emv: null, erro_msg: null, cancelamento_motivo: null,
} as unknown as Cobranca;

function Tela({ qual }: { qual: 'detalhe' | 'nova' }) {
  const [aberta, setAberta] = useState(false);
  const fechar = () => setAberta(false);
  return (
    <>
      <button onClick={() => setAberta(true)}>abrir</button>
      {aberta && qual === 'detalhe' && <DrawerCobranca cob={COB} accounts={[]} today="2026-12-22" onClose={fechar} />}
      {aberta && qual === 'nova' && <SheetNovaCobranca accounts={[]} onClose={fechar} />}
    </>
  );
}

describe('UC-COB-21 · gavetas da Cobrança', () => {
  it.each([['detalhe', 'Cobrança 42'], ['nova', 'Nova cobrança']] as const)(
    'UC-COB-21 %s: Esc fecha e o foco volta a quem abriu', async (qual, nome) => {
      render(<Tela qual={qual} />);
      const abrir = screen.getByRole('button', { name: 'abrir' });
      abrir.focus();
      fireEvent.click(abrir);
      expect(screen.getByRole('dialog', { name: nome }).className).toMatch(/(^| )w-full( |$)/);
      fireEvent.keyDown(document.activeElement ?? document.body, { key: 'Escape' });
      expect(screen.queryByRole('dialog')).toBeNull();
      await waitFor(() => expect(document.activeElement).toBe(abrir));
    });

  it('UC-COB-21 com a lista de clientes aberta, o Esc fecha só a lista', async () => {
    const hit = { id: 9, name: 'Cliente Fictício', biz: null, mobile: null, type: 'customer', doc: null };
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ contacts: [hit] }), { status: 200 })));
    render(<Tela qual="nova" />);
    fireEvent.click(screen.getByRole('button', { name: 'abrir' }));
    fireEvent.click(screen.getByRole('button', { name: /Boleto/ }));
    fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    const campo = screen.getByPlaceholderText('Busque pelo nome, CPF ou CNPJ');
    fireEvent.change(campo, { target: { value: 'Cli' } });
    expect(await screen.findByRole('option', { name: /Cliente Fictício/ })).toBeTruthy();

    fireEvent.keyDown(campo, { key: 'Escape' });
    expect(screen.queryByRole('option')).toBeNull();
    expect(screen.getByRole('dialog', { name: 'Nova cobrança' })).toBeTruthy();
    fireEvent.keyDown(campo, { key: 'Escape' });
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('UC-COB-21 boleto sem linha digitável nem código de barras avisa em vez de mostrar bloco vazio', () => {
    const { rerender } = render(<DrawerCobranca cob={COB} accounts={[]} today="2026-12-22" onClose={() => {}} />);
    expect(screen.getByText('Esta cobrança não tem linha digitável nem código de barras.')).toBeTruthy();
    rerender(<DrawerCobranca cob={{ ...COB, linha_digitavel: '00190' }} accounts={[]} today="2026-12-22" onClose={() => {}} />);
    expect(screen.queryByText(/não tem linha digitável/)).toBeNull();
  });

  it('UC-COB-21 a data da linha do tempo acompanha o evento', () => {
    render(<DrawerCobranca cob={COB} accounts={[]} today="2026-12-22" onClose={() => {}} />);
    const evento = screen.getByText('Pagamento confirmado').parentElement;
    expect(evento?.textContent).toContain('10/12/2026 15:30');
  });
});
