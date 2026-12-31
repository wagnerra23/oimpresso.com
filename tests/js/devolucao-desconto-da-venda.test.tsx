/**
 * Desconto da venda na devolução (2026-12-23) — o que a TELA faz.
 *
 * @covers-us UC-DVREG-29
 *
 * O Pest (DevolucaoDescontoDaVendaTest) prova o servidor: 422 sem motivo, o motivo gravado, a
 * comparação em % e a reabertura do rascunho. Aqui é o que o operador vê: o aviso com os dois valores,
 * o campo de motivo só quando devolve mais que o valor pago, Concluir desligado sem ele e o motivo
 * indo no pedido. Valores fictícios: peça a 100,00 com 10% de desconto.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: (...a: unknown[]) => visit(...a), reload: vi.fn(), get: vi.fn(), post: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

const enviar = vi.fn();
vi.mock('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia', async (original) => ({
  ...(await original<typeof import('@/Pages/SellReturn/Ocorrencias/_components/ocorrencia')>()),
  enviar: (...a: unknown[]) => enviar(...a),
}));

import { paraOndeVai } from '@/Pages/SellReturn/Ocorrencias/_components/resolucao';
import OcorrenciaRegistrar from '@/Pages/SellReturn/Ocorrencias/Registrar';

afterEach(() => {
  cleanup();
  visit.mockReset();
  enviar.mockReset();
});

/** Venda de 10 peças (valores fictícios) com 10% de desconto e um rascunho que devolve 1. */
function props(over: { descontoTipo?: 'fixed' | 'percentage'; descontoValor?: number; legivel?: boolean; troca?: Record<string, unknown>; motivo?: string; setor?: string | null; aprovacao?: Record<string, unknown> | null; inspecao?: Record<string, unknown> | null; destino?: 'estoque' | 'perda' } = {}) {
  return {
    venda: {
      id: 501,
      numero: 'V-501',
      data: '2026-11-29',
      cliente: 'Cliente Troca',
      local: 'Loja',
      location_id: 1,
      imposto: null,
      desconto_sugerido: { tipo: 'percentage' as const, valor: over.legivel === false ? 0 : 10 },
      desconto_da_venda: {
        tem_desconto: true,
        legivel: over.legivel !== false,
        tipo: 'percentage' as const,
        valor: over.legivel === false ? 10000 : 10,
        percentual: over.legivel === false ? null : 10,
      },
      cliente_aceita_vale: true,
      devolucao: null,
      linhas: [
        {
          sell_line_id: 9001,
          produto: 'Camisa',
          sku: 'CAM-1',
          unidade: 'un',
          permite_decimal: false,
          preco_unitario: 100,
          abatido_unitario: 0,
          vendida: 10,
          devolvida: 0,
          reservada: 0,
          saldo: 10,
          ocorrencias: [],
        },
      ],
    },
    motivos: [
      { codigo: 'defeito', rotulo: 'Defeito', destino_tipo: 'estoque' as const, destino_location_id: null, padrao_tipo: 'estoque' },
      { codigo: 'desistencia', rotulo: 'Desistência', destino_tipo: 'estoque' as const, destino_location_id: null, padrao_tipo: 'estoque' },
    ],
    locais: [{ id: 1, nome: 'Loja' }],
    rascunho: {
      id: 77,
      numero: 'DV-0077',
      motivo_geral: null,
      desconto_motivo: null,
      desconto_tipo: over.descontoTipo ?? ('percentage' as const),
      desconto_valor: over.descontoValor ?? 10,
      antes_imposto: 100,
      total: 100,
      itens: [
        {
          sell_line_id: 9001,
          quantidade: 1,
          motivo: over.motivo ?? 'defeito',
          destino_tipo: over.destino ?? 'estoque',
          destino_location_id: over.destino === 'perda' ? null : 1,
          resolucao: 'devolver' as const,
          percentual: null,
          causa: 'producao',
        },
      ],
      refacao_tipo: null,
      refacao_motivo: null,
    },
    nfe: null,
    financeiro: {
      opcoes: [{ valor: 'vale' as const, rotulo: 'Vale-troca', descricao: 'Saldo para a próxima compra', bloqueio: null }],
      padrao: 'vale' as const,
      parcelas: [],
      em_aberto: 0,
      prazo: { aberto: true, dias: null, ate: null },
      cartao_estornavel: 0,
      sem_nota: true,
      credito: { meses: 6, vence_em: '2027-06-09' },
      formas_parcela: [],
    },
    abatimento: { modo: 'financeiro' as const, motivo: null, nota: null },
    refacao: { disponivel: true, motivos: ['Defeito de produção'], setor: over.setor ?? null },
    causas: [{ valor: 'producao', rotulo: 'Produção' }],
    troca: {
      dias: 7,
      dias_da_venda: 10,
      vencido: false,
      pode_fora_do_prazo: false,
      motivos_com_prazo: ['desistencia'],
      contact_id: 4321,
      ...over.troca,
    },
    aprovacao:
      over.aprovacao === null
        ? undefined
        : { limite: null, pode_aprovar: false, pedida_em: null, aprovada_em: null, aprovada_total: null, ...over.aprovacao },
    inspecao:
      over.inspecao === null
        ? undefined
        : {
            obrigatoria: false,
            condicoes: [
              { valor: 'conforme', rotulo: 'Conforme' },
              { valor: 'avariado', rotulo: 'Avariado' },
              { valor: 'sem_defeito', rotulo: 'Sem defeito constatado' },
            ],
            ...over.inspecao,
          },
  };
}

const botaoConcluir = () => document.querySelector('[data-contract="concluir"]') as HTMLButtonElement;
const aviso = () => document.querySelector('[data-contract="aviso-desconto-venda"]');
const campoMotivo = () => document.querySelector('[data-contract="desconto-motivo"]') as HTMLInputElement | null;
const semPrevia = () => enviar.mockResolvedValue({ ok: false, mensagem: 'sem prévia' });

describe('Registrar · desconto da venda (UC-DVREG-29)', () => {
  it('UC-DVREG-29 · pelo valor pago (10%): avisa os dois valores, sem campo de motivo e Concluir ligado', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props()} />);

    expect(aviso()?.textContent).toMatch(/A venda teve 10% de desconto/);
    expect(aviso()?.textContent).toMatch(/Pelo valor pago.*90,00.*pelo preço das peças.*100,00/);
    expect(campoMotivo()).toBeNull();
    expect(botaoConcluir().disabled).toBe(false);
  });

  it('UC-DVREG-29 · desconto zerado: pede o motivo, Concluir desligado até preencher, e o motivo vai no pedido', async () => {
    enviar.mockImplementation(async (url: string) =>
      url.endsWith('/concluir')
        ? { ok: true, mensagem: 'ok', dados: { ocorrencia: { id: 77, numero: 'DV-0077', estado: 'concluida', antes_imposto: 100, imposto: 0, desconto: 0, total: 100 } } }
        : { ok: false, mensagem: 'sem prévia' },
    );
    render(<OcorrenciaRegistrar {...props({ descontoTipo: 'fixed', descontoValor: 0 })} />);

    expect(aviso()?.textContent).toMatch(/devolvendo mais que o valor pago/);
    expect(campoMotivo()).not.toBeNull();
    expect(botaoConcluir().disabled).toBe(true);

    fireEvent.change(campoMotivo() as HTMLInputElement, { target: { value: 'troca pelo preço da etiqueta' } });
    expect(botaoConcluir().disabled).toBe(false);

    fireEvent.click(botaoConcluir());
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith(
        '/vendas/devolucoes/venda/501/concluir',
        'POST',
        expect.objectContaining({ desconto_tipo: 'fixed', desconto_valor: 0, desconto_motivo: 'troca pelo preço da etiqueta' }),
      ),
    );
  });

  it('UC-DVREG-29 · em %, abaixo do percentual da venda (9,9 de 10) pede o motivo', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ descontoTipo: 'percentage', descontoValor: 9.9 })} />);

    expect(campoMotivo()).not.toBeNull();
    expect(botaoConcluir().disabled).toBe(true);
  });

  it('UC-DVREG-29 · percentual gravado errado: avisa e não pede motivo', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ legivel: false, descontoTipo: 'fixed', descontoValor: 0 })} />);

    expect(aviso()?.textContent).toMatch(/desconto gravado nesta venda está errado/);
    expect(campoMotivo()).toBeNull();
    expect(botaoConcluir().disabled).toBe(false);
  });
});

describe('Registrar · peça que vai para Perdas (UC-VLOJ-814)', () => {
  const linha = () => document.querySelector('[data-contract="linha"]')?.textContent ?? '';
  const cartao = () => document.querySelector('[data-contract="documento"]')?.textContent ?? '';

  it('UC-VLOJ-814 · com destino Perdas, nem a linha nem o cartão do total dizem "volta ao estoque"', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props({ destino: 'perda' })} />);
    expect(linha()).toContain('Vai para Perdas · NF-e de devolução');
    expect(cartao()).toContain('vai para Perdas');
    expect(`${linha()} ${cartao()}`).not.toMatch(/volta ao estoque/i);
  });

  it('UC-VLOJ-814 · com destino no estoque, segue como antes', () => {
    semPrevia();
    render(<OcorrenciaRegistrar {...props()} />);
    expect(linha()).toContain('Volta ao estoque · NF-e de devolução');
    expect(cartao()).toContain('volta ao estoque');
  });

  it('UC-VLOJ-814 · parte boa e parte com defeito: o cartão diz as duas', () => {
    expect([paraOndeVai(0, 2), paraOndeVai(1, 2), paraOndeVai(2, 2)]).toEqual(['volta ao estoque', 'parte volta ao estoque, parte vai para Perdas', 'vai para Perdas']);
  });
});
