// Devoluções (venda e compra) — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-RMA-09, UC-DVOC-39, UC-DVREG-27 e UC-DCREG-23. O reembolso, o crédito do fabricante e o vencimento da parcela usavam o dia em UTC.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/devolucoes-hoje-no-fuso-do-brasil.test.tsx

// @covers-us US-ESTOQUE-017
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));
const enviar = vi.fn(async (..._a: unknown[]) => ({ ok: true, status: 200, mensagem: 'Feito.', dados: {} }));
vi.mock('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia', async (original) => ({
  ...(await original<typeof import('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia')>()),
  enviar: (...a: unknown[]) => enviar(...a),
}));

import AcertoFinanceiroCompra from '@/Pages/PurchaseReturn/_components/AcertoFinanceiroCompra';
import { EscolhaFinanceira, type SituacaoFinanceira } from '@/Pages/SellReturn/Ocorrencias/_components/EscolhaFinanceira';
import { FinanceiroDaGaveta, type FinanceiroGaveta } from '@/Pages/SellReturn/Ocorrencias/_components/FinanceiroDaGaveta';
import { escolhaInicial } from '@/Pages/SellReturn/Ocorrencias/_components/regrasDaEscolha';
import RmaIndex from '@/Pages/SellReturn/Rma/Index';

const situacao: SituacaoFinanceira = {
  opcoes: [{ valor: 'parcela', rotulo: 'Parcela a pagar', descricao: '', bloqueio: null }],
  padrao: 'parcela', parcelas: [], em_aberto: 0, prazo: { aberto: true, dias: null, ate: null }, cartao_estornavel: 0,
  sem_nota: false, credito: { meses: 6, vence_em: '2027-06-10' }, formas_parcela: [{ valor: 'pix', rotulo: 'PIX' }],
};

const rma = {
  id: 5, numero: 'RMA-0005', estado: 'enviado', fornecedor: 'Fornecedor Teste', observacao: null, autor: 'Teste',
  criado_em: '2026-12-09 10:00:00', enviado_em: '2026-12-10 10:00:00', resolvido_em: null, motivo_cancelamento: null,
  valor_credito: null, custo: 20, itens: [], ajuste: null, titulo: null, tem_perdas: false,
  acoes: { enviar: false, resolver: true, substituir: true, creditar: true, cancelar: false },
};

describe('Devoluções · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-DVOC-39');

  it('UC-DVOC-39 o reembolso é registrado com a data de hoje e não aceita amanhã', async () => {
    const fin: FinanceiroGaveta = {
      escolha: null, parcelas: [], a_pagar_ao_cliente: 10, formas_reembolso: [{ valor: 'cash', rotulo: 'Dinheiro' }], contas: [],
    };
    render(<FinanceiroDaGaveta ocorrenciaId={12} fin={fin} podeReembolsar onMudou={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: 'Devolver o dinheiro ao cliente' }));
    expect(campo('reemb-data').value).toBe(HOJE);
    expect(campo('reemb-data').max).toBe(HOJE);
    fireEvent.click(screen.getByRole('button', { name: 'Registrar reembolso' }));
    await waitFor(() => expect(enviar).toHaveBeenCalled());
    expect(enviar.mock.calls[0]?.[2]).toMatchObject({ data: HOJE });
  });

  it('UC-DVREG-27 a parcela ao cliente vence 7 dias depois de hoje, e hoje é o mínimo', () => {
    const inicial = escolhaInicial(situacao);
    expect(inicial.vencimento).toBe('2026-12-27');
    render(<EscolhaFinanceira situacao={situacao} escolha={inicial} onChange={() => {}} valor={50} receberAgora />);
    expect(campo('fin-vencimento').min).toBe(HOJE);
  });

  it('UC-RMA-09 o crédito do fabricante sugere vencimento de hoje', () => {
    render(
      <RmaIndex
        {...({
          abas: [], filtros: { estado: '', q: '' }, financeiro: true, detalhe: rma,
          rmas: { data: [], total: 0, current_page: 1, last_page: 1, from: null, to: null, links: [] },
        } as never)}
      />,
    );
    fireEvent.click(screen.getByRole('button', { name: /Resolver/ }));
    fireEvent.click(screen.getByRole('radio', { name: /[Cc]redit|[Cc]rédito/ }));
    expect(campo('rma-vencimento').value).toBe(HOJE);
    expect(campo('rma-vencimento').min).toBe(HOJE);
  });

  it('UC-DCREG-23 na devolução de compra, hoje é o vencimento mínimo do que o fornecedor devolve', () => {
    render(
      <AcertoFinanceiroCompra
        {...({
          situacao: {
            financeiro: true, parcelas: [], opcoes: [{ valor: 'receber', rotulo: 'Receber', descricao: '', bloqueio: null }],
            padrao: 'receber', formas_receber: [{ valor: 'pix', rotulo: 'PIX' }], em_aberto_texto: '—', saldo_fornecedor_texto: '—',
          },
          escolha: { opcao: 'receber', forma: 'pix', vencimento: '' }, onChange: () => {}, valorTexto: null,
        } as never)}
      />,
    );
    expect(campo('acerto-vencimento').min).toBe(HOJE);
  });

  const reais = (v: string) => `${'R$'} ${v}`;
  it.each([[true, `Desconto de ${reais('20,00')} no que falta pagar desta compra (${reais('300,00')}).`], [false, `Parcela a receber do fornecedor, de ${reais('20,00')}. A parcela da compra não muda.`]])(
    'UC-DCREG-24 abater diz o que vai acontecer: desconta na hora (%s) ou espera o Financeiro', (abate_na_hora, frase) => {
      render(
        <AcertoFinanceiroCompra
          {...({
            situacao: {
              abate_na_hora, financeiro: true, parcelas: [], opcoes: [{ valor: 'abater', rotulo: 'Abater', descricao: '', bloqueio: null }],
              padrao: 'abater', formas_receber: [], em_aberto_texto: reais('300,00'), saldo_fornecedor_texto: '—',
            },
            escolha: { opcao: 'abater', forma: 'pix', vencimento: '' }, onChange: () => {}, valorTexto: reais('20,00'),
          } as never)}
        />,
      );
      expect(screen.getByText(frase)).toBeTruthy();
    });
});
