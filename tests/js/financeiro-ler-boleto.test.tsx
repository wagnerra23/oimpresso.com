// UC-FUNI-37 · a conta lida do boleto vai para o servidor com os nomes de campo que ele aceita, e o valor como está na tela.
// @covers-us US-FIN-104
// Comando local: npx vitest run tests/js/financeiro-ler-boleto.test.tsx
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post } }));

import { FinOcrBoletoSheet } from '@/Pages/Financeiro/Unificado/_components/FinOcrBoletoSheet';

afterEach(() => { cleanup(); post.mockReset(); vi.unstubAllGlobals(); });

it('UC-FUNI-37 · mostra o aviso, deixa corrigir e envia valor_total e cliente_descricao', async () => {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ success: true, extracted: {
    linha_digitavel: '9'.repeat(47), codigo_barras: null, valor: 1234.5, vencimento: '2031-05-20', beneficiario_nome: 'Fornecedor Fictício',
    beneficiario_cnpj_masked: null, beneficiario_cnpj: null, pagador_nome: null, confidence: 1, avisos: ['O valor lido na foto era diferente.'] } }) }));
  render(<FinOcrBoletoSheet open onClose={() => {}} />);
  fireEvent.change(screen.getByLabelText(/Foto ou PDF do boleto/), { target: { files: [new File(['%PDF'], 'b.pdf', { type: 'application/pdf' })] } });

  await waitFor(() => expect(screen.getByLabelText(/Valor/)).toBeTruthy());
  expect(screen.getByText('O valor lido na foto era diferente.')).toBeTruthy();
  expect((screen.getByLabelText(/Valor/) as HTMLInputElement).value).toBe('1234,50');
  fireEvent.click(screen.getByRole('button', { name: /Criar|Cadastrar/ }));

  const [url, dados] = post.mock.calls[0]!;
  expect(url).toBe('/financeiro/unificado');
  expect(dados).toMatchObject({ tipo: 'pagar', valor_total: '1234,50', cliente_descricao: 'Fornecedor Fictício', vencimento: '2031-05-20', forma_pagamento: 'boleto' });
  expect(dados.observacoes).toContain('9'.repeat(47));
});
