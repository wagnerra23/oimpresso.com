// NotaFiscalBloco — bloco "Nota fiscal" dos drawers Nova assinatura e Editar cobrança.
// UC-RBSUB-13 (resources/js/Pages/RecurringBilling/Index.casos.md): a assinatura escolhe a própria
// nota (herdar do plano / NFS-e / NF-e / sem nota), com código do serviço obrigatório na NFS-e e
// descrição com {mes} {ano} {cliente} e prévia. O que vai ao servidor é metadata.nota no contrato
// do lote; "herdar" manda tipo null (o servidor tira a chave). Sem jest-dom (ver tests/js/setup.ts).

import { describe, it, expect, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { useState } from 'react';

import NotaFiscalBloco from '@/Pages/RecurringBilling/_components/NotaFiscalBloco';
import {
  NOTA_VAZIA,
  notaDeGravada,
  notaParaPayload,
  notaValida,
  renderDescricao,
  type NotaForm,
} from '@/Pages/RecurringBilling/_components/notaFiscal';

afterEach(() => cleanup());

function Bloco({ inicial, planoFiscal = null }: { inicial: NotaForm; planoFiscal?: 'nfse' | 'nfe' | 'none' | null }) {
  const [v, setV] = useState(inicial);
  return (
    <NotaFiscalBloco
      value={v}
      onChange={setV}
      planoFiscal={planoFiscal}
      dataReferencia="2027-03-10"
      cliente="Padaria Pão Quente"
      errors={{ 'nota.servico': 'Informe o código do serviço para emitir NFS-e.' }}
      idPrefix="t"
    />
  );
}

describe('NotaFiscalBloco · UC-RBSUB-13', () => {
  it('UC-RBSUB-13 · herdar do plano: mostra o tipo do plano e não pede código nem descrição', () => {
    render(<Bloco inicial={NOTA_VAZIA} planoFiscal="nfse" />);
    screen.getByText('Nota fiscal');
    screen.getByText('Herdar do plano (NFS-e (serviço))');
    expect(screen.queryByLabelText(/Código do serviço/)).toBeNull();
    expect(screen.queryByLabelText(/Descrição da nota/)).toBeNull();
  });

  it('UC-RBSUB-13 · sem plano, herdar diz que fica sem nota', () => {
    render(<Bloco inicial={NOTA_VAZIA} planoFiscal={null} />);
    screen.getByText('Herdar do plano (sem plano: sem nota)');
  });

  it('UC-RBSUB-13 · NFS-e pede o código do serviço (obrigatório) e mostra o erro do servidor', () => {
    render(<Bloco inicial={{ tipo: 'nfse', servico: '', descricao: '' }} />);
    screen.getByLabelText(/Código do serviço/);
    screen.getByText('Item da lista de serviços (LC 116/2003).');
    screen.getByText('Informe o código do serviço para emitir NFS-e.');
  });

  it('UC-RBSUB-13 · a descrição troca {mes} {ano} {cliente} na prévia', () => {
    render(<Bloco inicial={{ tipo: 'nfse', servico: '17.14', descricao: '' }} />);
    expect(screen.queryByTestId('rb-nota-previa')).toBeNull();
    fireEvent.change(screen.getByLabelText(/Descrição da nota/), {
      target: { value: 'Mensalidade de {mes}/{ano} — {cliente}' },
    });
    expect(screen.getByTestId('rb-nota-previa').textContent).toBe('Prévia: Mensalidade de março/2027 — Padaria Pão Quente');
  });

  it('UC-RBSUB-13 · NF-e mostra descrição e não pede código do serviço', () => {
    render(<Bloco inicial={{ tipo: 'nfe', servico: '', descricao: '' }} />);
    screen.getByLabelText(/Descrição da nota/);
    expect(screen.queryByLabelText(/Código do serviço/)).toBeNull();
  });

  it('UC-RBSUB-13 · o pedido segue o contrato: herdar = tipo null; NF-e não leva código; sem nota não leva texto', () => {
    expect(notaParaPayload(NOTA_VAZIA)).toEqual({ tipo: null, servico: null, descricao: null });
    expect(notaParaPayload({ tipo: 'nfse', servico: ' 17.14 ', descricao: ' Mensal {mes} ' }))
      .toEqual({ tipo: 'nfse', servico: '17.14', descricao: 'Mensal {mes}' });
    expect(notaParaPayload({ tipo: 'nfe', servico: '17.14', descricao: 'x' }))
      .toEqual({ tipo: 'nfe', servico: null, descricao: 'x' });
    expect(notaParaPayload({ tipo: 'none', servico: '17.14', descricao: 'x' }))
      .toEqual({ tipo: 'none', servico: null, descricao: null });
  });

  it('UC-RBSUB-13 · NFS-e sem código não deixa salvar; a edição abre com o que a assinatura gravou', () => {
    expect(notaValida({ tipo: 'nfse', servico: '  ', descricao: '' })).toBe(false);
    expect(notaValida({ tipo: 'nfse', servico: '17.14', descricao: '' })).toBe(true);
    expect(notaValida(NOTA_VAZIA)).toBe(true);
    expect(notaDeGravada(null)).toEqual(NOTA_VAZIA);
    expect(notaDeGravada({ tipo: 'nfse', servico: '17.14', descricao: null }))
      .toEqual({ tipo: 'nfse', servico: '17.14', descricao: '' });
  });

  it('UC-RBSUB-13 · marcador sem dado fica como está', () => {
    expect(renderDescricao('{cliente} {mes}', '2027-01-05', null)).toBe('{cliente} janeiro');
  });
});
