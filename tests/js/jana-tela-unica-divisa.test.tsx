// A divisa da tela única com as larguras do protótipo jana-tela-unica.html (linhas 186-195 e 732-744).
// Os números esperados saem do CSS e do JS do protótipo, não do código daqui.

import { useRef } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import DivisaDoLado from '@/Pages/Jana/_components/unica/DivisaDoLado';
import { useDivisa } from '@/Pages/Jana/_components/unica/useDivisa';
import { chaveDaDivisa, larguraDoLado, parteGuardada } from '@/Pages/Jana/_components/unica/divisa';

describe('larguraDoLado (protótipo .lado / .lado.larga / tela ligada)', () => {
  it('lista: 32% da largura, entre 300 e 500 px', () => {
    expect(larguraDoLado(2300, 'lista', null)).toBe(500);
    expect(larguraDoLado(1200, 'lista', null)).toBe(384);
    expect(larguraDoLado(800, 'lista', null)).toBe(300);
  });

  it('registro: metade, até 820 px, deixando 360 px de conversa', () => {
    expect(larguraDoLado(2300, 'registro', null)).toBe(820);
    expect(larguraDoLado(1200, 'registro', null)).toBe(600);
    expect(larguraDoLado(700, 'registro', null)).toBe(340);
  });

  it('tela ligada: tudo menos 360 px de conversa', () => {
    expect(larguraDoLado(2300, 'tela', null)).toBe(1940);
    expect(larguraDoLado(1000, 'tela', null)).toBe(640);
  });

  it('medida guardada: a parte dela, sem deixar a conversa abaixo de 360 nem o painel abaixo de 300', () => {
    expect(larguraDoLado(2000, 'lista', 0.4)).toBe(800);
    expect(larguraDoLado(2000, 'lista', 0.95)).toBe(1640);
    expect(larguraDoLado(2000, 'registro', 0.05)).toBe(300);
  });

  it('a tela ligada guarda a sua medida à parte; valores fora de (0, 1) não contam', () => {
    expect(chaveDaDivisa('tela')).not.toBe(chaveDaDivisa('lista'));
    expect(chaveDaDivisa('registro')).toBe(chaveDaDivisa('lista'));
    expect(parteGuardada('0.4')).toBe(0.4);
    expect(parteGuardada('')).toBeNull();
    expect(parteGuardada('1')).toBeNull();
    expect(parteGuardada(null)).toBeNull();
  });
});

function Faixa({ tipo }: { tipo: 'lista' | 'registro' }) {
  const corpo = useRef<HTMLDivElement>(null);
  const lado = useRef<HTMLDivElement>(null);
  const divisa = useDivisa(corpo, lado, tipo, true);
  return (
    <div ref={corpo}>
      <DivisaDoLado separador={divisa} controla="jana-lado" />
      <div ref={lado} data-testid="lado" style={{ width: divisa.largura }} />
    </div>
  );
}

describe('DivisaDoLado', () => {
  beforeEach(() => {
    window.localStorage.clear();
    Object.defineProperty(HTMLElement.prototype, 'clientWidth', { configurable: true, get: () => 2000 });
  });
  afterEach(() => {
    cleanup();
    delete (HTMLElement.prototype as unknown as Record<string, unknown>).clientWidth;
  });

  it('nasce com a largura que a lista pede e é um separador vertical pelo teclado', () => {
    render(<Faixa tipo="lista" />);
    const sep = screen.getByRole('separator', { name: 'Ajustar a divisa entre a conversa e o painel' });
    expect(sep.getAttribute('aria-orientation')).toBe('vertical');
    expect(sep.getAttribute('tabindex')).toBe('0');
    expect(screen.getByTestId('lado').style.width).toBe('500px');
  });

  it('seta para a esquerda alarga o painel e guarda; Home volta ao tamanho que ele pede', () => {
    render(<Faixa tipo="lista" />);
    const sep = screen.getByRole('separator');
    fireEvent.keyDown(sep, { key: 'ArrowLeft' });
    expect(screen.getByTestId('lado').style.width).toBe('540px');
    expect(window.localStorage.getItem(chaveDaDivisa('lista'))).toBe('0.2700');
    fireEvent.keyDown(sep, { key: 'Home' });
    expect(screen.getByTestId('lado').style.width).toBe('500px');
    expect(window.localStorage.getItem(chaveDaDivisa('lista'))).toBe('');
  });

  it('a medida guardada vale ao abrir de novo; duplo clique volta ao tamanho que o painel pede', () => {
    window.localStorage.setItem(chaveDaDivisa('lista'), '0.4');
    render(<Faixa tipo="registro" />);
    expect(screen.getByTestId('lado').style.width).toBe('800px');
    fireEvent.doubleClick(screen.getByRole('separator'));
    expect(screen.getByTestId('lado').style.width).toBe('820px');
  });
});
