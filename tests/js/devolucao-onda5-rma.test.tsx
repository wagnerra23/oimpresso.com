/**
 * Devolução V3.2 · onda 5 · RMA (envio ao fabricante) — o que a TELA faz.
 *
 * @covers-us UC-RMA-01 UC-RMA-02 UC-RMA-03 UC-RMA-04 UC-RMA-05 UC-RMA-06 UC-DVOC-37
 *
 * O Pest (DevolucaoRmaOnda5Test) prova o servidor: estoque 22 → 20 no envio, 22 de novo no
 * substituído, título de 150,00 no creditado, 404 entre empresas. Aqui é o que o operador vê e
 * clica: o bloco "Fabricante (RMA)" na gaveta da devolução (lista o que foi, "Enviar ao fabricante"
 * com fornecedor e quantidade até o disponível), a lista dos RMAs e a gaveta do RMA com Enviar,
 * Resolver (substituído / creditado com valor e vencimento / recusado) e Cancelar.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { visit: vi.fn(), reload: vi.fn(), get: vi.fn(), post: vi.fn() },
  usePage: () => ({ url: '/vendas/devolucoes/rma', props: {} }),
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

import { hojeLocal } from '@/Lib/datetime-br';
import { RmaDaGaveta, type RmaDaOcorrencia } from '@/Pages/SellReturn/Ocorrencias/_components/RmaDaGaveta';
import RmaIndex from '@/Pages/SellReturn/Rma/Index';

afterEach(() => {
  cleanup();
  enviar.mockReset();
});

const hoje = () => hojeLocal();

/** DV-0012 devolveu 5 placas (Loja): 3 já no RMA-0001 (enviado), 2 ainda disponíveis. */
function blocoRma(over: Partial<RmaDaOcorrencia> = {}): RmaDaOcorrencia {
  return {
    itens: [
      {
        id: 31,
        produto: 'Placa ACM',
        unidade: 'un',
        onde: 'Loja',
        quantidade: 5,
        em_rma: 3,
        disponivel: 2,
        rmas: [{ id: 9, numero: 'RMA-0001', estado: 'enviado', rotulo: 'Enviado', quantidade: 3 }],
      },
    ],
    pode_abrir: true,
    fornecedores: [
      { id: 7, nome: 'Fábrica de Placas' },
      { id: 8, nome: 'Outro Fornecedor' },
    ],
    ...over,
  };
}

const rmaDetalhe = (over: Record<string, unknown> = {}) => ({
  id: 5,
  numero: 'RMA-0005',
  estado: 'aberto',
  fornecedor: 'Fábrica de Placas',
  observacao: null,
  autor: 'Luiz',
  criado_em: '2026-12-09 10:00:00',
  enviado_em: null,
  resolvido_em: null,
  motivo_cancelamento: null,
  valor_credito: null,
  custo: 20,
  itens: [
    {
      id: 51,
      produto: 'Placa ACM',
      sku: 'ACM-1',
      unidade: 'un',
      quantidade: 2,
      custo: 10,
      onde: 'Loja',
      em_perdas: false,
      ocorrencia_id: 12,
      ocorrencia_numero: 'DV-0012',
    },
  ],
  ajuste: null,
  titulo: null,
  tem_perdas: false,
  acoes: { enviar: true, resolver: false, substituir: false, creditar: false, cancelar: true },
  ...over,
});

function propsLista(detalhe: ReturnType<typeof rmaDetalhe> | null) {
  return {
    abas: [
      { estado: 'aberto', rotulo: 'Aberto', n: 1 },
      { estado: 'enviado', rotulo: 'Enviado', n: 0 },
      { estado: 'substituido', rotulo: 'Substituído', n: 0 },
      { estado: 'creditado', rotulo: 'Creditado', n: 0 },
      { estado: 'recusado', rotulo: 'Recusado', n: 0 },
      { estado: 'cancelado', rotulo: 'Cancelado', n: 0 },
    ],
    rmas: {
      data: [
        {
          id: 5,
          numero: 'RMA-0005',
          estado: 'aberto',
          data: '2026-12-09 10:00:00',
          enviado_em: null,
          resolvido_em: null,
          fornecedor: 'Fábrica de Placas',
          itens: 1,
          custo: 20,
          valor_credito: null,
        },
      ],
      total: 1,
      current_page: 1,
      last_page: 1,
      from: 1,
      to: 1,
      links: [],
    },
    detalhe,
    filtros: { estado: '', q: '' },
    financeiro: true,
  };
}

const ok = (dados: Record<string, unknown> = {}) => ({ ok: true, status: 200, mensagem: 'Feito.', dados });

describe('Gaveta da devolução · Fabricante (RMA) (UC-DVOC-37 · UC-RMA-01)', () => {
  it('UC-DVOC-37 · lista o que já foi (RMA-0001 · Enviado · 3 un) com link para o RMA', () => {
    render(<RmaDaGaveta ocorrenciaId={12} rma={blocoRma()} onMudou={vi.fn()} />);

    const item = document.querySelector('[data-contract="rma-item"]') as HTMLElement;
    expect(item.textContent).toMatch(/Placa ACM/);
    expect(item.textContent).toMatch(/RMA-0001/);
    expect(item.textContent).toMatch(/Enviado/);
    expect(item.textContent).toMatch(/3(,00)? un/);
    expect(screen.getByText('RMA-0001').closest('a')?.getAttribute('href')).toBe('/vendas/devolucoes/rma?ver=9');
  });

  it('UC-RMA-01 · "Enviar ao fabricante": fornecedor + quantidade até o disponível (2); 3 é recusado na tela; 2 vai no POST', async () => {
    enviar.mockResolvedValue(ok({ rma: { id: 10, numero: 'RMA-0002' } }));
    const onMudou = vi.fn();
    render(<RmaDaGaveta ocorrenciaId={12} rma={blocoRma()} onMudou={onMudou} />);

    fireEvent.click(screen.getByText('Enviar ao fabricante'));
    const confirmar = document.querySelector('[data-contract="rma-confirmar"]') as HTMLButtonElement;
    // Sem fornecedor, não abre.
    expect(confirmar.disabled).toBe(true);

    fireEvent.keyDown(screen.getByLabelText('Fornecedor do RMA'), { key: 'ArrowDown' });
    fireEvent.click(screen.getByRole('option', { name: 'Fábrica de Placas' }));

    const qtd = screen.getByLabelText('Quantidade de Placa ACM no RMA') as HTMLInputElement;
    // Vem com o disponível: 5 devolvidas − 3 no RMA-0001 = 2.
    expect(qtd.value).toBe('2');
    fireEvent.change(qtd, { target: { value: '3' } });
    expect(document.querySelector('[data-contract="rma-acima"]')?.textContent).toMatch(/no máximo 2(,00)? un/);
    expect(confirmar.disabled).toBe(true);

    fireEvent.change(qtd, { target: { value: '2' } });
    expect(document.querySelector('[data-contract="rma-acima"]')).toBeNull();
    fireEvent.click(confirmar);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/rma', 'POST', {
        fornecedor_id: 7,
        itens: [{ ocorrencia_item_id: 31, quantidade: 2 }],
        observacao: null,
      }),
    );
    await waitFor(() => expect(onMudou).toHaveBeenCalledTimes(1));
  });

  it('UC-DVOC-37 · tudo já em RMA (ou sem permissão): sem o botão; nada enviado mostra o aviso — controles negativos', () => {
    render(<RmaDaGaveta ocorrenciaId={12} rma={blocoRma({ pode_abrir: false })} onMudou={vi.fn()} />);
    expect(screen.queryByText('Enviar ao fabricante')).toBeNull();
    cleanup();

    const semRma = blocoRma();
    semRma.itens[0] = { ...semRma.itens[0], em_rma: 0, disponivel: 5, rmas: [] };
    render(<RmaDaGaveta ocorrenciaId={12} rma={semRma} onMudou={vi.fn()} />);
    expect(document.querySelector('[data-contract="rma-vazio"]')?.textContent).toMatch(/Nada enviado ao fabricante/);
  });
});

describe('Lista e gaveta do RMA (UC-RMA-02..06)', () => {
  it('UC-RMA-06 · a lista mostra o RMA, o fornecedor, o custo (2 × 10,00 = 20,00) e as abas com registro', () => {
    render(<RmaIndex {...propsLista(null)} />);

    expect(screen.getAllByText('RMA-0005').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Fábrica de Placas').length).toBeGreaterThan(0);
    const abas = document.querySelector('[data-contract="abas"]')?.textContent ?? '';
    expect(abas).toMatch(/Todos/);
    expect(abas).toMatch(/Aberto/);
    // Aba sem registro não aparece.
    expect(abas).not.toMatch(/Creditado/);
    expect(document.querySelector('[data-contract="lista"]')?.textContent).toMatch(/R\$\s*20,00/);
  });

  it('UC-RMA-02 · aberto: "Enviar ao fabricante" chama o envio; não há Resolver', async () => {
    enviar.mockResolvedValue(ok({ rma: { numero: 'RMA-0005' } }));
    render(<RmaIndex {...propsLista(rmaDetalhe())} />);

    expect(document.querySelector('[data-contract="rma-resolver"]')).toBeNull();
    fireEvent.click(document.querySelector('[data-contract="rma-enviar"]') as HTMLButtonElement);
    await waitFor(() => expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/rma/5/enviar', 'POST', undefined));
  });

  it('UC-RMA-03 · enviado, sem item em Perdas: "Substituído" confirma só com o resultado', async () => {
    enviar.mockResolvedValue(ok());
    render(
      <RmaIndex
        {...propsLista(
          rmaDetalhe({
            estado: 'enviado',
            enviado_em: '2026-12-09 11:00:00',
            ajuste: { id: 900, numero: 'SA2026/0001' },
            acoes: { enviar: false, resolver: true, substituir: true, creditar: true, cancelar: true },
          }),
        )}
      />,
    );

    expect(document.querySelector('[data-contract="rma-ajuste"]')?.textContent).toMatch(/SA2026\/0001/);
    fireEvent.click(document.querySelector('[data-contract="rma-resolver"]') as HTMLButtonElement);
    fireEvent.click(document.querySelector('[data-contract="rma-resolver-confirmar"]') as HTMLButtonElement);
    await waitFor(() => expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/rma/5/resolver', 'POST', { resultado: 'substituido' }));
  });

  it('UC-RMA-04 · creditado: sem valor não confirma; 150,00 com vencimento vai no POST', async () => {
    enviar.mockResolvedValue(ok());
    render(
      <RmaIndex
        {...propsLista(
          rmaDetalhe({ estado: 'enviado', acoes: { enviar: false, resolver: true, substituir: true, creditar: true, cancelar: true } }),
        )}
      />,
    );

    fireEvent.click(document.querySelector('[data-contract="rma-resolver"]') as HTMLButtonElement);
    fireEvent.click(screen.getByRole('radio', { name: 'Creditado' }));
    const confirmar = document.querySelector('[data-contract="rma-resolver-confirmar"]') as HTMLButtonElement;
    expect(confirmar.disabled).toBe(true);

    fireEvent.change(screen.getByLabelText('Valor do crédito'), { target: { value: '150,00' } });
    expect(confirmar.disabled).toBe(false);
    fireEvent.click(confirmar);
    await waitFor(() =>
      expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/rma/5/resolver', 'POST', {
        resultado: 'creditado',
        valor_credito: 150,
        vencimento: hoje(),
      }),
    );
  });

  it.each([
    ['150.50', 150.5],
    ['150,50', 150.5],
    ['1.500,50', 1500.5],
    ['1.500', 1500],
  ])('UC-RMA-04 [V0] · crédito digitado "%s" vai como %d, com ponto ou com vírgula', async (digitado, esperado) => {
    enviar.mockResolvedValue(ok());
    render(
      <RmaIndex
        {...propsLista(
          rmaDetalhe({ estado: 'enviado', acoes: { enviar: false, resolver: true, substituir: true, creditar: true, cancelar: true } }),
        )}
      />,
    );
    fireEvent.click(document.querySelector('[data-contract="rma-resolver"]') as HTMLButtonElement);
    fireEvent.click(screen.getByRole('radio', { name: 'Creditado' }));
    fireEvent.change(screen.getByLabelText('Valor do crédito'), { target: { value: digitado } });
    fireEvent.click(document.querySelector('[data-contract="rma-resolver-confirmar"]') as HTMLButtonElement);
    await waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
    expect(enviar.mock.calls[0][2]).toMatchObject({ resultado: 'creditado', valor_credito: esperado });
  });

  it('UC-RMA-03 · com item em Perdas, "Substituído" fica desligado e o aviso explica — controle negativo', () => {
    render(
      <RmaIndex
        {...propsLista(
          rmaDetalhe({
            estado: 'enviado',
            tem_perdas: true,
            acoes: { enviar: false, resolver: true, substituir: false, creditar: true, cancelar: true },
          }),
        )}
      />,
    );

    fireEvent.click(document.querySelector('[data-contract="rma-resolver"]') as HTMLButtonElement);
    expect((screen.getByRole('radio', { name: 'Substituído' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('radio', { name: 'Recusado' }));
    expect(document.querySelector('[data-contract="rma-resolver-form"]')?.textContent).toMatch(/nada vai ao Financeiro/);
  });

  it('UC-RMA-05 · cancelar pede o motivo (3 letras ou mais) e manda no POST; resolvido não mostra Cancelar', async () => {
    enviar.mockResolvedValue(ok());
    render(<RmaIndex {...propsLista(rmaDetalhe())} />);

    fireEvent.click(document.querySelector('[data-contract="rma-cancelar"]') as HTMLButtonElement);
    const confirmar = document.querySelector('[data-contract="rma-cancelar-confirmar"]') as HTMLButtonElement;
    expect(confirmar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Por que cancelar?'), { target: { value: 'Fabricante pediu' } });
    fireEvent.click(confirmar);
    await waitFor(() => expect(enviar).toHaveBeenCalledWith('/vendas/devolucoes/rma/5/cancelar', 'POST', { motivo: 'Fabricante pediu' }));
    cleanup();

    render(
      <RmaIndex
        {...propsLista(
          rmaDetalhe({
            estado: 'creditado',
            valor_credito: 150,
            titulo: { id: 3, numero: 'R-00042', vencimento: '2026-12-09', valor: 150, aberto: 150, status: 'aberto' },
            acoes: { enviar: false, resolver: false, substituir: false, creditar: false, cancelar: false },
          }),
        )}
      />,
    );
    expect(document.querySelector('[data-contract="rma-cancelar"]')).toBeNull();
    expect(document.querySelector('[data-contract="rma-titulo"]')?.textContent).toMatch(/R-00042/);
    expect(document.querySelector('[data-contract="rma-credito"]')?.textContent).toMatch(/150,00/);
  });
});
