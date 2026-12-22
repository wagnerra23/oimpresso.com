// Vendas — a gaveta "Emitir cobrança" dá para ler nos dois temas e fecha sozinha no Esc.
//
// Cobre UC-SIDX-20 (resources/js/Pages/Sells/Index.casos.md). Ela tinha fundo branco fixo e texto
// herdado do tema: no escuro ficava branco no branco. E abre por cima da gaveta da venda: o Esc
// fechava as duas.
//
// O jsdom não calcula cor de classe Tailwind: aqui se prova que a superfície e o texto usam os tokens
// do tema, não que o contraste passa (isso foi medido no navegador e está no PR).
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() } }));

import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import CobrancaChip, { type CobrancaState } from '@/Pages/Sells/_components/CobrancaChip';
import CobrancaDrawer from '@/Pages/Sells/_components/CobrancaDrawer';

afterEach(cleanup);

const venda = { id: 42, invoice_no: 'V-42', customer_name: 'Cliente Fictício', final_total: 100 };
const pendente = (gateway: string): CobrancaState => ({
  kind: 'pending',
  cob: {
    id: 7, valor: 100, tipo: 'boleto', gateway, vencimento: '2026-12-30', paga_em: null, emitida_em: '2026-12-20',
    erro_msg: null, pix_emv: null, linha_digitavel: '00190.00009 01234.567890',
  },
});

describe('UC-SIDX-20 · gaveta Emitir cobrança', () => {
  it('UC-SIDX-20 superfície e texto seguem o tema, sem cor fixa', () => {
    render(<CobrancaDrawer venda={venda} state={{ kind: 'none' }} onClose={() => {}} />);
    const gaveta = screen.getByRole('dialog', { name: /Cobrança da venda.*Cliente Fictício/ });
    expect(gaveta.className).toContain('bg-background');
    const classes = [gaveta, ...gaveta.querySelectorAll('*')].map(e => e.getAttribute('class') ?? '').join(' ');
    expect(classes).not.toMatch(/(?:bg|text|border)-stone-|bg-white/);
  });

  it('UC-SIDX-20 o Esc fecha a cobrança e deixa a gaveta da venda aberta, com o foco no botão que abriu', async () => {
    const fecharVenda = vi.fn();
    render(
      <Sheet open onOpenChange={fecharVenda}>
        <SheetContent>
          <SheetTitle>Venda V-42</SheetTitle>
          <SheetDescription>Detalhe</SheetDescription>
          <CobrancaChip venda={venda} state={{ kind: 'none' }} />
        </SheetContent>
      </Sheet>,
    );
    const botao = screen.getByRole('button', { name: 'Emitir cobrança' });
    botao.focus();
    fireEvent.click(botao);
    expect(screen.getByRole('dialog', { name: /Cobrança da venda/ })).toBeTruthy();
    fireEvent.keyDown(document.activeElement ?? document.body, { key: 'Escape' });
    expect(screen.queryByRole('dialog', { name: /Cobrança da venda/ })).toBeNull();
    expect(fecharVenda).not.toHaveBeenCalled();
    expect(screen.getByText('Venda V-42')).toBeTruthy();
    await waitFor(() => expect(document.activeElement).toBe(botao));
  });

  it.each(['inter', 'sicoob_cnab'])('UC-SIDX-20 cobrança em aberto pelo gateway %s mostra o código para pagar', gateway => {
    render(<CobrancaDrawer venda={venda} state={pendente(gateway)} onClose={() => {}} />);
    expect(screen.getByDisplayValue('00190.00009 01234.567890')).toBeTruthy();
  });
});
