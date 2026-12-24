/**
 * Gaveta da devolução (/vendas/devolucoes) — por que devolveu mais que o valor pago.
 *
 * @covers-us UC-DVOC-40
 *
 * O Pest (DevolucaoDescontoDaVendaTest) prova que o servidor manda `desconto_motivo` com o motivo e o
 * nome de quem registrou. Aqui é o que quem confere vê: a linha dentro do bloco Valor, com e sem o
 * nome, e nenhuma linha quando não há motivo gravado. Valores fictícios.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: vi.fn(), reload: vi.fn(), get: vi.fn(), post: vi.fn() },
  usePage: () => ({ url: '/vendas/devolucoes', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }));

import OcorrenciasIndex from '@/Pages/SellReturn/Ocorrencias/Index';

afterEach(cleanup);

/** Devolução concluída pelo preço da peça: 120,00 sem desconto, de uma venda que teve desconto. */
function abrirGaveta(descontoMotivo?: { motivo: string; por: string | null } | null) {
  render(
    <OcorrenciasIndex
      abas={[{ estado: 'recebida', rotulo: 'Recebidas', n: 1 }]}
      anteriores={0}
      kpis={{ registradas_mes: 1, em_andamento: 0, valor_mes: 120, a_pagar: 0 }}
      ocorrencias={{ data: [], total: 0, current_page: 1, last_page: 1, per_page: 25, from: null, to: null, links: [] } as never}
      detalhe={{
        id: 9,
        numero: 'DV-0009',
        estado: 'recebida',
        canal: 'tela',
        motivo_geral: null,
        venda_id: 501,
        venda_numero: 'V-501',
        local: 'Loja',
        cliente: 'Cliente Troca',
        acumulador_numero: null,
        criada_em: '2026-12-23',
        efetivada_em: '2026-12-23',
        cancelada_em: null,
        motivo_cancelamento: null,
        desconto_motivo: descontoMotivo,
        totais: { antes_imposto: 120, imposto: 0, desconto: 0, total: 120, abatimento: 0 },
        itens: [],
        refacao: null,
        nota_credito: null,
        devolucao_venda: null,
        nfe: null,
        financeiro: { escolha: null, parcelas: [], a_pagar_ao_cliente: 0, formas_reembolso: [], contas: [] },
        rastro: { do_razao: false, linhas: [], baixas: [], por_causa: [], totais: { abate_cliente: 0, ocorrencia: 0, confere: true, baixado: 0 } },
        acoes: {
          continuar: false,
          excluir: false,
          receber: false,
          cancelar: false,
          vale_troca: false,
          imprimir: false,
          reembolsar: false,
          documentos: false,
        },
      }}
      filtros={{ estado: '', q: '' }}
      permissions={{ registrar: true, configurar: false }}
    />,
  );
}

const linha = () => document.querySelector('[data-contract="gaveta-desconto-motivo"]');
const texto = () => linha()?.textContent?.replace(/\s+/g, ' ').trim();

describe('Gaveta da devolução: motivo de devolver mais que o valor pago', () => {
  it('UC-DVOC-40 · mostra o motivo e quem registrou, dentro do bloco Valor', () => {
    abrirGaveta({ motivo: 'troca pelo preço da etiqueta', por: 'Ana Souza' });

    expect(texto()).toBe('Devolveu mais que o valor pago: troca pelo preço da etiqueta · Ana Souza');
    expect(linha()?.closest('section')?.getAttribute('aria-labelledby')).toBe('gav-valor');
  });

  it('UC-DVOC-40 · sem o nome de quem registrou, mostra só o motivo, sem o separador solto', () => {
    abrirGaveta({ motivo: 'troca pelo preço da etiqueta', por: null });

    expect(texto()).toBe('Devolveu mais que o valor pago: troca pelo preço da etiqueta');
  });

  it.each([['nulo', null], ['ausente', undefined]])('UC-DVOC-40 · motivo %s: a gaveta abre e a linha não aparece', (_caso, motivo) => {
    abrirGaveta(motivo);

    // A gaveta precisa estar aberta: sem isso, "não aparece" passaria com a tela vazia.
    expect(screen.getByText('DV-0009')).toBeTruthy();
    expect(document.querySelector('#gav-valor')).not.toBeNull();
    expect(linha()).toBeNull();
  });
});
