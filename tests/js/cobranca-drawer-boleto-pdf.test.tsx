// UC-COB-12 · Financeiro/Cobranca — o botão "Baixar PDF / 2ª via" no painel da cobrança.
//
// Mede o DrawerCobranca REAL: o botão aparece só para boleto com PDF (`tem_boleto_pdf`, que o
// servidor calcula) e aponta para a rota do Financeiro, nunca para a URL do banco.
// O lado servidor (redirect, download CNAB, 404 de outra empresa, 403) é do
// Modules/Financeiro/Tests/Feature/CobrancaBoletoPdfContratoTest.php.
//
// Comando local: npx vitest run tests/js/cobranca-drawer-boleto-pdf.test.tsx
// @see resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COB-12)

import { describe, it, expect, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import DrawerCobranca from '@/Pages/Financeiro/Cobranca/_components/DrawerCobranca';
import type { Cobranca } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

const BASE: Cobranca = {
  id: 42, tipo: 'boleto', status: 'emitida', gateway: 'inter', account_id: null,
  contato: 'Pagador teste', contato_doc: null, valor: 150, vencimento: '2026-12-20',
  emitida_em: '2026-12-01T10:00:00-03:00', paga_em: null, cancelada_em: null,
  origem_type: null, origem_id: null, origem_label: null, nosso_numero: '0001234',
  linha_digitavel: '00190000090123456789012345678901234567890123', codigo_barras: null,
  pix_emv: null, pix_qr_code_path: null, mandato_ciclo: null, mandato_inicio: null,
  mandato_proximo: null, card_brand: null, card_last4: null, card_3ds: null,
  erro_msg: null, cancelamento_motivo: null,
} as Cobranca;

const abrir = (cob: Partial<Cobranca>) =>
  render(<DrawerCobranca cob={{ ...BASE, ...cob } as Cobranca} accounts={[]} today="2026-12-11" onClose={() => {}} />);

afterEach(cleanup);

describe('UC-COB-12 · botão Baixar PDF / 2ª via', () => {
  it('UC-COB-12 · boleto com PDF mostra o botão apontando para a rota do Financeiro, em nova aba', () => {
    abrir({ tem_boleto_pdf: true });
    const link = screen.getByRole('link', { name: /Baixar PDF \/ 2ª via/ });
    expect(link.getAttribute('href')).toBe('/financeiro/cobranca/42/boleto');
    expect(link.getAttribute('target')).toBe('_blank');
  });

  it('UC-COB-12 · boleto sem PDF não mostra o botão (botão honesto)', () => {
    abrir({ tem_boleto_pdf: false });
    expect(screen.queryByRole('link', { name: /Baixar PDF/ })).toBeNull();
  });

  it('UC-COB-12 · PIX não mostra o botão, mesmo se a flag vier ligada', () => {
    abrir({ tipo: 'pix_cob', tem_boleto_pdf: true, pix_emv: '000201...' });
    expect(screen.queryByRole('link', { name: /Baixar PDF/ })).toBeNull();
  });
});
