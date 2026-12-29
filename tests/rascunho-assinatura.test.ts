// formDoRascunho — estado inicial do drawer "Nova assinatura" quando a Jana preencheu a mensalidade
// pela conversa (`/recurring-billing?rascunho={id}`, prop `rascunhoAssinatura`, UC-JUNICA-83).
// UC-RBSUB-14 (resources/js/Pages/RecurringBilling/Index.casos.md): abre preenchido, nota inclusive;
// o que não serve cai no padrão; cliente que saiu do cadastro abre sem cliente.

import { describe, it, expect } from 'vitest';

import { formDoRascunho, type RascunhoAssinatura } from '@/Pages/RecurringBilling/_components/rascunhoAssinatura';
import { NOTA_VAZIA } from '@/Pages/RecurringBilling/_components/notaFiscal';

const PADRAO = { semPlano: '__none__', dataProxima: '2027-01-18', hoje: '2026-12-18' };

const RASCUNHO: RascunhoAssinatura = {
  id: 41,
  contact_id: 7,
  contact_name: 'Padaria Pão Quente',
  plan_id: null,
  valor: 187.43,
  ciclo: 'mensal',
  data_proxima_cobranca: '2027-01-10',
  gateway: 'inter',
  forma_pagamento: 'pix',
  descricao: 'Manutenção mensal',
  nota: { tipo: 'nfse', servico: '17.14', descricao: 'Mensalidade {mes}/{ano}' },
};

describe('formDoRascunho · UC-RBSUB-14', () => {
  it('UC-RBSUB-14 · sem rascunho, o drawer abre com os padrões de sempre', () => {
    expect(formDoRascunho(null, PADRAO)).toEqual({
      contactId: null, contactLabel: '', planId: '__none__', valor: '', ciclo: 'mensal',
      dataProxima: '2027-01-18', gateway: 'inter', forma: 'boleto', descricao: '', nota: NOTA_VAZIA,
    });
  });

  it('UC-RBSUB-14 · com rascunho, abre preenchido com cliente, valor, data, forma e a nota da Jana', () => {
    expect(formDoRascunho(RASCUNHO, PADRAO)).toEqual({
      contactId: 7,
      contactLabel: 'Padaria Pão Quente',
      planId: '__none__',
      valor: '187.43',
      ciclo: 'mensal',
      dataProxima: '2027-01-10',
      gateway: 'inter',
      forma: 'pix',
      descricao: 'Manutenção mensal',
      nota: { tipo: 'nfse', servico: '17.14', descricao: 'Mensalidade {mes}/{ano}' },
    });
  });

  it('UC-RBSUB-14 · valor vai com ponto e 2 casas (nunca float solto para o parser)', () => {
    expect(formDoRascunho({ ...RASCUNHO, valor: 204.99605 }, PADRAO).valor).toBe('205.00');
    expect(formDoRascunho({ ...RASCUNHO, valor: 450 }, PADRAO).valor).toBe('450.00');
  });

  it('UC-RBSUB-14 · cliente que saiu do cadastro: abre sem cliente para a pessoa escolher', () => {
    const f = formDoRascunho({ ...RASCUNHO, contact_id: null, contact_name: null }, PADRAO);
    expect(f.contactId).toBeNull();
    expect(f.contactLabel).toBe('');
    expect(f.valor).toBe('187.43');
  });

  it('UC-RBSUB-14 · nota null herda do plano; plano do rascunho vem selecionado', () => {
    const f = formDoRascunho({ ...RASCUNHO, nota: null, plan_id: 12 }, PADRAO);
    expect(f.nota).toEqual(NOTA_VAZIA);
    expect(f.planId).toBe('12');
  });

  it('UC-RBSUB-14 · valor fora do formulário cai no padrão (data no passado, ciclo, gateway e forma desconhecidos)', () => {
    const f = formDoRascunho(
      { ...RASCUNHO, data_proxima_cobranca: '2026-12-01', ciclo: 'semanal', gateway: 'c6', forma_pagamento: 'card' },
      PADRAO,
    );
    expect(f).toMatchObject({ dataProxima: '2027-01-18', ciclo: 'mensal', gateway: 'inter', forma: 'boleto' });
  });
});
