/**
 * Devolução · decisão 8 (Luiz, 2026-12-10) — venda/obra faturada em várias parcelas: no "abater",
 * quem registra escolhe de qual parcela a receber sai o abatimento; a próxima em aberto já vem
 * marcada. O que a TELA faz.
 *
 * @covers-us UC-MM-03
 *
 * O Pest (DevolucaoAbaterParcelaEscolhidaTest) prova o servidor: a parcela a pagar vence com a
 * parcela escolhida, agrupa só com ela, parcela quitada é recusada e o 99 não enxerga o 98.
 * Aqui: o seletor só lista parcelas em aberto, já vem na próxima, troca, e o efeito mostra
 * +aberto da parcela − valor.
 *
 * Conta à mão: P1 100,00 paga · P2 300,00 (vence 10/01/2027) · P3 300,00 (vence 10/02/2027).
 * Abater 50,00 da P2: 300,00 − 50,00 = 250,00 a receber. Trocando para a P3: 300,00 − 50,00 = 250,00.
 */
import { useState } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

import { EscolhaFinanceira, type Escolha, type SituacaoFinanceira } from '@/Pages/SellReturn/Ocorrencias/_components/EscolhaFinanceira';
import { escolhaInicial } from '@/Pages/SellReturn/Ocorrencias/_components/regrasDaEscolha';

afterEach(cleanup);

const parcela = (id: number, numero: string, vencimento: string, valor: number, aberto: number) => ({
  titulo_id: id,
  numero,
  vencimento,
  valor,
  aberto,
  status: aberto > 0 ? 'aberto' : 'quitado',
  boleto: false,
  boleto_a_reemitir: null,
});

function situacao(over: Partial<SituacaoFinanceira> = {}): SituacaoFinanceira {
  return {
    opcoes: [
      { valor: 'abater', rotulo: 'Abater nas parcelas', descricao: 'Agrupa no Financeiro.', bloqueio: null },
      { valor: 'credito', rotulo: 'Crédito', descricao: 'Validade de 6 meses.', bloqueio: null },
    ],
    padrao: 'abater',
    parcelas: [parcela(11, 'P1', '2026-12-10', 100, 0), parcela(12, 'P2', '2027-01-10', 300, 300), parcela(13, 'P3', '2027-02-10', 300, 300)],
    em_aberto: 600,
    prazo: { aberto: true, dias: null, ate: null },
    cartao_estornavel: 0,
    sem_nota: false,
    credito: { meses: 6, vence_em: '2027-06-10' },
    formas_parcela: [{ valor: 'pix', rotulo: 'PIX' }],
    ...over,
  };
}

let ultima: Escolha | null = null;

function Tela({ s }: { s: SituacaoFinanceira }) {
  const [e, setE] = useState<Escolha>(() => escolhaInicial(s));
  ultima = e;
  return <EscolhaFinanceira situacao={s} escolha={e} onChange={setE} valor={50} receberAgora />;
}

const efeito = () => document.querySelector('[data-contract="efeito"]')?.textContent ?? '';

describe('UC-DVREG-32 · os campos ficam na opção a que pertencem', () => {
  it('UC-DVREG-32 · "Abater da parcela" fica dentro de Abater, e não embaixo da última opção', () => {
    render(<Tela s={situacao()} />);
    const campo = document.querySelector('[data-contract="abater-parcela"]');
    expect(campo?.closest('[data-contract^="opcao-"]')?.getAttribute('data-contract')).toBe('opcao-abater');
    expect(document.querySelector('[data-contract="opcao-credito"] [data-contract="abater-parcela"]')).toBeNull();
  });
});

describe('UC-MM-03 abater: de qual parcela sai o abatimento', () => {
  it('UC-MM-03 a próxima parcela em aberto já vem marcada (a paga é pulada)', () => {
    expect(escolhaInicial(situacao()).parcela).toBe(12);
    render(<Tela s={situacao()} />);
    expect(ultima?.parcela).toBe(12);
    expect(screen.getByLabelText('Parcela de onde sai o abatimento').textContent).toMatch(/P2/);
    expect(efeito()).toMatch(/agrupada com a parcela P2/);
    expect(efeito()).toMatch(/fica R\$\s*250,00 a receber/);
  });

  it('UC-MM-03 o seletor só lista parcelas em aberto e troca para outra', () => {
    render(<Tela s={situacao()} />);
    fireEvent.keyDown(screen.getByLabelText('Parcela de onde sai o abatimento'), { key: 'ArrowDown' });
    const opcoes = screen.getAllByRole('option').map((o) => o.textContent ?? '');
    expect(opcoes).toHaveLength(2);
    expect(opcoes.some((t) => t.startsWith('P1'))).toBe(false);
    fireEvent.click(screen.getByRole('option', { name: /^P3/ }));
    expect(ultima?.parcela).toBe(13);
    expect(efeito()).toMatch(/agrupada com a parcela P3/);
  });

  it('UC-MM-03 sem parcela em aberto não há seletor, e fora do abater ele some', () => {
    const quitada = situacao({ parcelas: [parcela(11, 'P1', '2026-12-10', 100, 0)], em_aberto: 0, padrao: 'credito' });
    expect(escolhaInicial(quitada).parcela).toBeNull();
    render(<Tela s={quitada} />);
    expect(document.querySelector('[data-contract="abater-parcela"]')).toBeNull();
    cleanup();

    render(<Tela s={situacao({ padrao: 'credito' })} />);
    expect(document.querySelector('[data-contract="abater-parcela"]')).toBeNull();
    fireEvent.click(screen.getByLabelText(/Abater nas parcelas/));
    expect(document.querySelector('[data-contract="abater-parcela"]')).not.toBeNull();
  });
});
