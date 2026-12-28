// UC-FUNI-21 · Financeiro/Unificado — a janela "Resolver problemas comuns" fecha com Esc e funciona
// também quando é aberta de dentro da gaveta de um título.
//
// Era uma <div> solta na página: sem escuta de teclado e, com a gaveta aberta, atrás do véu dela
// (body com pointer-events: none), sem receber clique. Monta a janela e a gaveta (Sheet) reais.
// Mordida: voltar à <div> solta derruba os casos de Esc e o de clique; tirar o
// stopImmediatePropagation derruba os dois que olham o atalho da tela.

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useEffect, useState } from 'react';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { FinTroubleButton, FinTroubleshooterDialog } from '@/Pages/Financeiro/Unificado/_components/FinTroubleshooter';

const TITULO = '? Resolver problemas comuns';
const esc = () => fireEvent.keyDown(document.activeElement ?? document.body, { key: 'Escape' });

const abrirResolver = () => fireEvent.click(screen.getByTitle(/Guias passo a passo/));

function Tela({ atalhoDaTela = () => {} }: { atalhoDaTela?: () => void }) {
  const [gaveta, setGaveta] = useState(true);
  const [resolver, setResolver] = useState(false);
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') atalhoDaTela(); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [atalhoDaTela]);
  return (
    <>
      <Sheet open={gaveta} onOpenChange={setGaveta}>
        <SheetContent aria-describedby={undefined}>
          <SheetTitle>Gaveta do título</SheetTitle>
          <FinTroubleButton onClick={() => setResolver(true)} />
        </SheetContent>
      </Sheet>
      <FinTroubleshooterDialog open={resolver} onClose={() => setResolver(false)} />
    </>
  );
}

describe('UC-FUNI-21 · janela Resolver: Esc e uso pela gaveta', () => {
  afterEach(cleanup);

  it('UC-FUNI-21 fecha na lista de guias e dentro de um guia', () => {
    const onClose = vi.fn();
    render(<FinTroubleshooterDialog open onClose={onClose} />);
    esc();
    expect(onClose).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getByText('Cliente pagou o mesmo boleto 2 vezes'));
    esc();
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it('UC-FUNI-21 com a gaveta do título aberta, o primeiro Esc fecha só a janela', () => {
    const atalhoDaTela = vi.fn();
    render(<Tela atalhoDaTela={atalhoDaTela} />);
    abrirResolver();
    esc();
    expect(screen.queryByText(TITULO)).toBeNull();
    expect(screen.queryByText('Gaveta do título')).not.toBeNull();
    expect(atalhoDaTela).not.toHaveBeenCalled();
    esc();
    expect(screen.queryByText('Gaveta do título')).toBeNull();
  });

  it('UC-FUNI-21 aberta pela gaveta, a janela recebe clique e as teclas dela não viram atalho da tela', () => {
    const daTela = vi.fn();
    window.addEventListener('keydown', daTela);
    render(<Tela />);
    abrirResolver();
    const janela = screen.getByRole('dialog', { name: TITULO });
    expect(document.body.style.pointerEvents).toBe('none');
    expect(janela.style.pointerEvents).toBe('auto');
    expect(janela.closest('[aria-hidden="true"]')).toBeNull();
    fireEvent.click(screen.getByText('Cliente pagou o mesmo boleto 2 vezes'));
    fireEvent.keyDown(screen.getByRole('button', { name: 'Sim' }), { key: ' ' });
    expect(daTela).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));
    expect(screen.queryByText(TITULO)).toBeNull();
    expect(screen.queryByText('Gaveta do título')).not.toBeNull();
    window.removeEventListener('keydown', daTela);
  });

  it('UC-FUNI-21 fechada, a janela não segura o Esc da tela', () => {
    const onClose = vi.fn();
    const daTela = vi.fn();
    window.addEventListener('keydown', daTela);
    const { rerender } = render(<FinTroubleshooterDialog open onClose={onClose} />);
    esc();
    expect(daTela).not.toHaveBeenCalled();
    rerender(<FinTroubleshooterDialog open={false} onClose={onClose} />);
    esc();
    expect(daTela).toHaveBeenCalledTimes(1);
    expect(onClose).toHaveBeenCalledTimes(1);
    window.removeEventListener('keydown', daTela);
  });
});
