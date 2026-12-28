/** UC-VLOJ-796: "Devolver o dinheiro agora" na tela da devolução. As contas e a saída do caixa: tests/Feature/Domain/Loja/DevolverNaHoraTest.php. */
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { EscolhaFinanceira, type Escolha, type SituacaoFinanceira } from '@/Pages/SellReturn/Ocorrencias/_components/EscolhaFinanceira';
import { FinanceiroDaGaveta, type FinanceiroGaveta } from '@/Pages/SellReturn/Ocorrencias/_components/FinanceiroDaGaveta';
import { escolhaCompleta, escolhaInicial } from '@/Pages/SellReturn/Ocorrencias/_components/regrasDaEscolha';

afterEach(cleanup);

const situacao = (over: Partial<SituacaoFinanceira> = {}): SituacaoFinanceira => ({
  opcoes: [{ valor: 'devolver', rotulo: 'Devolver o dinheiro agora', descricao: 'A cliente leva o dinheiro na hora, e ele sai do seu caixa.', bloqueio: null }],
  padrao: 'parcela', parcelas: [], em_aberto: 0, prazo: { aberto: true, dias: null, ate: null }, cartao_estornavel: 0, sem_nota: true,
  credito: { meses: 6, vence_em: '2027-06-25' }, formas_parcela: [], devolver: { disponivel: 60, formas: [{ valor: 'cash', rotulo: 'Dinheiro' }, { valor: 'custom_pay_1', rotulo: 'Pix' }] }, ...over,
});
const escolha = (over: Partial<Escolha> = {}): Escolha => ({ ...escolhaInicial(situacao()), opcao: 'devolver', ...over });
const tela = (e: Escolha, valor: number) => render(<EscolhaFinanceira situacao={situacao()} escolha={e} onChange={() => {}} valor={valor} receberAgora />);

describe('UC-VLOJ-796 · devolver o dinheiro na hora', () => {
  it('nunca vem marcado sozinho, já traz "Dinheiro" e só fica completo com a forma', () => {
    expect(escolhaInicial(situacao()).opcao).toBe('parcela');
    expect(escolha().metodo).toBe('cash');
    expect([escolhaCompleta(escolha()), escolhaCompleta(escolha({ metodo: '' }))]).toEqual([true, false]);
    expect(escolhaInicial(situacao({ devolver: null })).metodo).toBe('');
  });

  it('diz quanto entregar, em que forma e de onde sai; acima do que entrou em dinheiro, avisa antes de concluir', () => {
    tela(escolha(), 50);
    expect(screen.getByText(/Entregue .*50,00 à cliente em Dinheiro\./)).toBeTruthy();
    expect(screen.getByText(/Sai do seu caixa aberto/)).toBeTruthy();
    cleanup();
    tela(escolha(), 100);
    expect(screen.getByText(/Só .*60,00 desta venda podem voltar em dinheiro/)).toBeTruthy();
  });

  it('a gaveta diz a forma e se saiu do caixa', () => {
    const fin = (no_caixa: boolean) => ({
      escolha: { opcao: 'devolver', rotulo: 'Devolver o dinheiro agora', aplicada: true, desfeita: false, valor: 50, abatido: null, sobra: null, sobra_virou: null, forma: 'Dinheiro', vencimento: null, autorizacao: null, no_caixa, credito: null, titulo: null },
      parcelas: [], a_pagar_ao_cliente: 0, formas_reembolso: [], contas: [],
    }) as FinanceiroGaveta;
    render(<FinanceiroDaGaveta ocorrenciaId={1} fin={fin(true)} podeReembolsar={false} onMudou={() => {}} />);
    expect(screen.getByText(/Devolvido na hora, em Dinheiro, e saiu do caixa/)).toBeTruthy();
    cleanup();
    render(<FinanceiroDaGaveta ocorrenciaId={1} fin={fin(false)} podeReembolsar={false} onMudou={() => {}} />);
    expect(screen.getByText(/com o caixa fechado/)).toBeTruthy();
  });
});
