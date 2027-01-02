// UC-FUNI-38 · A lista chama a venda pelo número dela, conta no singular e diz quanto falta da parcial.
// @covers-us US-FIN-102
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { visit: (u: string) => visit(u) } }));

import { FinCrossLinkify } from '@/Pages/Financeiro/Unificado/_components/FinCrossLinkify';
import { FinDeFora } from '@/Pages/Financeiro/Unificado/_components/FinDeFora';
import { FinPartyHistory } from '@/Pages/Financeiro/Unificado/_components/FinPartyHistory';
import { comAMarcaGravada, comNomeDaOrigem, comoAPessoaLe, faltaDaParcial, quemE, semMarcaDaOrigem, titulos } from '@/Pages/Financeiro/Unificado/_lib/nomes';

afterEach(cleanup);

describe('UC-FUNI-38 · nomes da lista', () => {
  it('mostra "Venda 1001" e continua abrindo a venda certa', () => {
    render(<FinCrossLinkify text="Padaria Teste · #V-5" nomes={{ '#V-5': 'Venda 1001' }} />);
    expect(screen.queryByText('#V-5')).toBeNull();
    fireEvent.click(screen.getByText('Venda 1001'));
    expect(visit).toHaveBeenCalledWith('/sells/5');
  });

  it('sem o nome, a marca sai como está', () => {
    render(<FinCrossLinkify text="Banner #OS-7" />);
    expect(screen.getByText('#OS-7')).toBeTruthy();
  });

  it('a contraparte sai sem a marca', () => {
    expect(semMarcaDaOrigem('Padaria Teste · #V-5', { '#V-5': 'Venda 1001' })).toBe('Padaria Teste');
    expect(semMarcaDaOrigem('#V-5', { '#V-5': 'Venda 1001' })).toBe('Venda 1001');
    expect(semMarcaDaOrigem('Padaria Teste', null)).toBe('Padaria Teste');
  });

  it('o cliente padrão aparece em português, e editar sem mexer devolve o que está gravado', () => {
    const ref = { '#V-5': 'Venda 1001' };
    const gravado = 'Walk-In Customer · #V-5';
    expect(comoAPessoaLe({ contraparte: gravado, descricao: gravado, numero: null, parcela: null, referencias: ref })).toMatchObject({ contraparte: 'Consumidor final', descricao: 'Consumidor final · #V-5', contraparte_gravada: gravado });
    expect(comAMarcaGravada('Consumidor final', gravado, ref)).toBe(gravado);
  });

  it('a mesma venda tem um número só: o dela, com a parcela; o do título e o interno não aparecem', () => {
    const linha = { contraparte: 'Padaria Teste · #V-5', numero: 'R000003', parcela: '2/3', referencias: { '#V-5': 'Venda 1001' } };
    expect(comoAPessoaLe(linha)).toMatchObject({ contraparte: 'Padaria Teste', numero: 'Venda 1001 · 2/3', numero_do_titulo: 'R000003', contraparte_gravada: 'Padaria Teste · #V-5' });
    expect(comoAPessoaLe({ ...linha, parcela: '1/1' }).numero).toBe('Venda 1001');
    // Conta lançada à mão não veio de venda: segue com o número do título.
    expect(comoAPessoaLe({ contraparte: 'Aluguel', numero: 'P000007', parcela: null, referencias: null })).toMatchObject({ contraparte: 'Aluguel', numero: 'P000007' });
  });

  it('no papel sai o nome da venda, sem confundir a 5 com a 57', () => {
    expect(comNomeDaOrigem('Padaria Teste · #V-5', { '#V-5': 'Venda 1001' })).toBe('Padaria Teste · Venda 1001');
    expect(comNomeDaOrigem('Troca da #V-57', { '#V-5': 'Venda 1001' })).toBe('Troca da #V-57');
  });

  it('editar o nome não tira da conta o link para a venda', () => {
    const ref = { '#V-5': 'Venda 1001' };
    expect(comAMarcaGravada('Padaria Nova', 'Padaria Teste · #V-5', ref)).toBe('Padaria Nova · #V-5');
    expect(comAMarcaGravada('Venda 1001', '#V-5', ref)).toBe('#V-5');
    expect(comAMarcaGravada('Aluguel', 'Aluguel antigo', null)).toBe('Aluguel');
    expect(comAMarcaGravada('', 'Padaria Teste · #V-5', ref)).toBe('');
  });

  it('conta no singular e no plural', () => {
    expect([titulos(0), titulos(1), titulos(2)]).toEqual(['0 títulos', '1 título', '2 títulos']);
  });

  it('a parcial diz quanto falta; a aberta e a quitada, não', () => {
    const base = { valor: 2000, valor_aberto: 1000, status: 'vencendo', tem_baixa_ativa: true };
    expect(faltaDaParcial(base)).toBe(1000);
    expect(faltaDaParcial({ ...base, valor_aberto: 2000, tem_baixa_ativa: false })).toBeNull();
    expect(faltaDaParcial({ ...base, status: 'recebido', valor_aberto: 0 })).toBeNull();
  });
});

describe('UC-FUNI-42 · Contraparte mostra a pessoa', () => {
  const texto = 'Ana Teste · Sistema Básico · RB-7-2031-01';

  it('mostra o nome do cadastro; sem ele, o texto gravado sem a marca da venda', () => {
    expect(quemE({ contraparte: texto, pessoa: 'Ana Teste' })).toBe('Ana Teste');
    expect(quemE({ contraparte: 'Padaria Teste · #V-5', pessoa: null, referencias: { '#V-5': 'Venda 1001' } })).toBe('Padaria Teste');
  });

  it('o histórico diz o nome da pessoa', () => {
    render(<FinPartyHistory currentRow={{ id: 1, contraparte: quemE({ contraparte: texto, pessoa: 'Ana Teste' }) }} all={[]} />);
    expect(screen.getByText('Ana Teste')).toBeTruthy();
  });
});

describe('UC-FUNI-46 · de onde vem o recebido que não está na lista', () => {
  const conta = { id: 1, nome: 'Padaria Teste · Venda 1001', vencimento: '2031-05-10', valor: 40 };

  it('diz o valor, a conta e o vencimento novo', () => {
    const { container } = render(<FinDeFora recebido={{ valor: 40, qtd: 1, contas: [conta] }} />);
    expect(container.textContent?.replace(/\s/g, ' ')).toBe('Recebido: R$ 40,00 vêm de uma conta que agora vence fora deste período: Padaria Teste · Venda 1001 (10/05/2031).');
  });

  it('com muitas contas, conta o resto; sem nenhuma, não aparece', () => {
    const { container, rerender } = render(<FinDeFora pago={{ valor: 90, qtd: 5, contas: [conta, { ...conta, id: 2 }, { ...conta, id: 3 }] }} />);
    expect(container.textContent).toMatch(/^Pago: .*vêm de 5 contas que agora vencem fora.* e mais 2\.$/);
    rerender(<FinDeFora />);
    expect(container.textContent).toBe('');
  });
});
