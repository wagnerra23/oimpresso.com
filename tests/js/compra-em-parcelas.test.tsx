// UC-VLOJ-145 a 148 na tela de compra: 30/60/90, datas e valores à mão, e o que vai para o servidor.
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import ParcelasDaCompra from '@/Pages/Purchase/_components/ParcelasDaCompra';
import { campoDasParcelas, estadoInicial, lerPrazos, parcelasAtuais, problemaNasParcelas, type EstadoDasParcelas } from '@/Pages/Purchase/_components/parcelasDaCompra';

afterEach(cleanup);
const DIA = '2026-12-24 10:00:00';
const ligada: EstadoDasParcelas = { ...estadoInicial(null), ativo: true };

describe('conta das parcelas', () => {
  it('100,00 em 30/60/90 = 33,33 + 33,33 + 33,34, com as datas certas', () => {
    const p = parcelasAtuais(ligada, 100, DIA);
    expect(p.map((x) => [x.vencimento, x.valor])).toEqual([['2027-01-23', 33.33], ['2027-02-22', 33.33], ['2027-03-24', 33.34]]);
    expect(p.reduce((s, x) => s + Math.round(x.valor * 100), 0)).toBe(10000);
    expect(lerPrazos('30 60, 90x60')).toEqual([30, 60, 90]);
  });
  it('desligada não manda nada; sem parcelas manda vazio; ligada manda com 2 casas', () => {
    expect(campoDasParcelas(false, ligada, 100, DIA)).toEqual({});
    expect(campoDasParcelas(true, estadoInicial(null), 100, DIA)).toEqual({ parcelas_compra: '' });
    expect(campoDasParcelas(true, { ...ligada, prazos: '30' }, 100, DIA)).toEqual({ parcelas_compra: [{ vencimento: '2027-01-23', valor: '100.00', forma_pagamento: 'boleto' }] });
  });
  it('plano gravado acompanha o total novo nas mesmas datas; o digitado não', () => {
    const gravado = estadoInicial({ tem_paga: false, pago: 0, plano: [{ vencimento: '2027-01-23', valor: 50, forma_pagamento: 'pix' }, { vencimento: '2027-02-22', valor: 50, forma_pagamento: 'pix' }] });
    expect(parcelasAtuais(gravado, 130.01, DIA).map((p) => p.valor)).toEqual([65, 65.01]);
    expect(parcelasAtuais({ ...gravado, gravado: false }, 130, DIA).map((p) => p.valor)).toEqual([50, 50]);
    expect(problemaNasParcelas(true, { ...gravado, gravado: false }, 130, DIA)).toContain('não é o total');
  });
});

function Tela({ inicial = ligada, temPaga = false }: { inicial?: EstadoDasParcelas; temPaga?: boolean }) {
  const [v, setV] = useState(inicial);
  return <ParcelasDaCompra total={100} dataCompra={DIA} valor={v} onChange={setV} temPaga={temPaga} />;
}

describe('seção na tela', () => {
  it('tirar uma parcela mostra o que falta, e "Fechar na última" acerta', () => {
    render(<Tela />);
    fireEvent.click(screen.getByLabelText('Tirar a parcela 3'));
    expect(screen.getByRole('status').textContent?.replace(/\s/g, ' ')).toBe('Faltam R$ 33,34 para o total');
    fireEvent.click(screen.getByText('Fechar na última'));
    expect(screen.queryByText('Fechar na última')).toBeNull();
    expect((screen.getByLabelText('Valor da parcela 2') as HTMLInputElement).value).toBe('66,67');
  });
  it('com parcela paga tudo fica travado e diz por quê', () => {
    render(<Tela temPaga />);
    expect(screen.getByText(/Já há parcela paga/)).toBeTruthy();
    expect((screen.getByLabelText('Vencimento da parcela 1') as HTMLInputElement).disabled).toBe(true);
    expect(screen.queryByText('Mais uma parcela')).toBeNull();
  });
});
