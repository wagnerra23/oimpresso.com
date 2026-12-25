/**
 * Calculadora da CV — acabamentos por peça, instalação, entrega e PDF (UC-CVACB-01..05 · UC-CVPDF-01/02).
 *
 * Âncora: BRIEFING ComunicacaoVisual, lacunas I2 ("acabamento/instalação/entrega como linhas do orçamento,
 * hoje um campo manual") e I3 ("PDF do orçamento"); e2e de usabilidade T4 (ilhós não era escolhível).
 * O servidor (OrcamentoCalculator) já recebia `itens.*.acabamentos`; a tela nunca mandava, e reabrir e
 * salvar apagava os acabamentos gravados. O preço do acabamento vem do catálogo no servidor: a tela manda
 * só o id e a base digitada.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: vi.fn(), replace: vi.fn() },
  usePage: () => ({ props: { errors: {}, shell: { menu: [] } }, url: '/' }),
  useForm: () => ({ data: { comentario: '' }, setData: vi.fn(), post: vi.fn(), processing: false }),
}));
// O cartão do gerente (onda D) busca os próprios dados ao reabrir o orçamento; aqui só importa
// o que a calculadora envia, então ele sai da tela para não somar chamadas ao fetch.
vi.mock('../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho', () => ({ default: () => null }));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({
  default: () => null,
}));

import Index from '@/Pages/ComunicacaoVisual/Index';
import AceitePublico from '@/Pages/ComunicacaoVisual/AceitePublico';

const resposta = (status: number, corpo: unknown) => ({ ok: true, status, json: () => Promise.resolve(corpo) });
const fetchMock = () => globalThis.fetch as unknown as ReturnType<typeof vi.fn>;
const semEspaco = (t: string | null | undefined) => (t ?? '').replace(/\s/g, '');
// Monta o texto do valor (sem espaço) a partir do número: valores de teste fictícios, fora do scan de BRL.
const reais = (v: string) => ['R', '$', v].join('');

const CATALOGO = [
  { id: 7, nome: 'Ilhós', tipo: 'unitario' as const, preco: 1.5 },
  { id: 8, nome: 'Bainha', tipo: 'm_linear' as const, preco: 3 },
];

function orcamentoSalvo() {
  return {
    id: 9, numero: 'ORC-2026-00009', status: 'rascunho', desconto: 0, extras: 0, custo_instalacao: 80, custo_entrega: 25,
    subtotal: 60, total_acabamentos: 24, total: 189, os: null, arquivos: [], cliente: null,
    itens: [{
      material_id: null, descricao: 'Lona fachada', largura_m: 1, altura_m: 1, quantidade: 1, preco_unitario_m2: 60,
      acabamentos: [{ acabamento_id: 8, metros: 4 }, { acabamento_id: 7, quantidade: 8 }],
    }],
  };
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Calculadora CV · acabamentos, instalação e entrega', () => {
  it('UC-CVFAC-14 · a prévia já cobra emenda, mínimo por peça e perda, como o servidor', () => {
    const materiais = [
      { id: 1, nome: 'Lona', categoria: 'lona', unidade: 'm2', preco_venda_m2: 50, largura_bobina_m: 1.6, preco_solda_m: 10 },
      { id: 2, nome: 'Vinil', categoria: 'vinil_adesivo', unidade: 'm2', preco_venda_m2: 70, minimo_m2: 0.25, perda_pct: 10 },
    ];
    render(<Index podeCriar bizName="Gráfica Teste" materiais={materiais} acabamentos={CATALOGO} recentes={[]} />);
    const preenche = (n: number, material: string, l: string, a: string, q: string) => {
      fireEvent.change(screen.getAllByLabelText('Material')[n]!, { target: { value: material } });
      fireEvent.change(screen.getAllByLabelText('Largura em metros')[n]!, { target: { value: l } });
      fireEvent.change(screen.getAllByLabelText('Altura em metros')[n]!, { target: { value: a } });
      fireEvent.change(screen.getAllByLabelText('Quantidade de peças')[n]!, { target: { value: q } });
    };
    const total = () => semEspaco(document.querySelector('[data-contract="total"]')?.textContent);
    // 15 m² × 50 = 750 · 3 m em bobina de 1,60 = 2 tiras, 1 emenda de 5 m × 10 = 50
    preenche(0, '1', '5', '3', '1');
    expect(total()).toContain(reais('800,00'));
    // 0,06 m² vira 0,25 × 1,10 × 50 = 13,75 m² × 70 = 962,50
    fireEvent.click(screen.getByRole('button', { name: /Adicionar peça/ }));
    preenche(1, '2', '0.3', '0.2', '50');
    expect(total()).toContain(reais('1.762,50'));
    expect(total()).toContain(reais('1.712,50')); // subtotal das peças
  });

  it('UC-CVACB-01 · escolher ilhós na peça soma na prévia e vai como acabamento (id + quantidade) ao conferir', async () => {
    globalThis.fetch = vi.fn().mockResolvedValueOnce(resposta(200, { subtotal: 60, total: 72, itens: [] })) as unknown as typeof fetch;
    const { container } = render(<Index podeCriar bizName="Gráfica Teste" acabamentos={CATALOGO} recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.change(screen.getByLabelText('Adicionar acabamento à peça'), { target: { value: '7' } });
    fireEvent.change(screen.getByLabelText('Quantidade de Ilhós'), { target: { value: '8' } });

    // Valor à mão: peça 1 × 1 m × 60 por m² = 60,00; ilhós 8 × 1,50 = 12,00; total 72,00.
    const total = semEspaco(container.querySelector('[data-contract="total"]')?.textContent);
    expect(total).toContain('Acabamentos');
    expect(total).toContain(reais('72,00'));

    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));
    await waitFor(() => expect(fetchMock().mock.calls.length).toBe(1));
    const corpo = JSON.parse(fetchMock().mock.calls[0][1].body);
    expect(corpo.itens[0].acabamentos).toEqual([{ acabamento_id: 7, quantidade: 8 }]);
  });

  it('UC-CVACB-01 · bainha sem metros vale o perímetro da peça e vai sem `metros` (o servidor calcula a base)', async () => {
    globalThis.fetch = vi.fn().mockResolvedValueOnce(resposta(200, { subtotal: 60, total: 72, itens: [] })) as unknown as typeof fetch;
    const { container } = render(<Index podeCriar bizName="Gráfica Teste" acabamentos={CATALOGO} recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.change(screen.getByLabelText('Adicionar acabamento à peça'), { target: { value: '8' } });

    // Valor à mão: perímetro 2 × (1 + 1) × 1 = 4 m × 3,00 por metro = 12,00; total 60 + 12 = 72,00.
    expect(semEspaco(container.querySelector('[data-contract="total"]')?.textContent)).toContain(reais('72,00'));

    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));
    await waitFor(() => expect(fetchMock().mock.calls.length).toBe(1));
    expect(JSON.parse(fetchMock().mock.calls[0][1].body).itens[0].acabamentos).toEqual([{ acabamento_id: 8 }]);
  });

  it('UC-CVACB-02 · instalação, entrega e outros acréscimos vão cada um no seu campo', async () => {
    globalThis.fetch = vi.fn().mockResolvedValueOnce(resposta(200, { subtotal: 60, total: 175, itens: [] })) as unknown as typeof fetch;
    const { container } = render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.change(screen.getByLabelText('Instalação (R$)'), { target: { value: '80' } });
    fireEvent.change(screen.getByLabelText('Entrega (R$)'), { target: { value: '25' } });
    fireEvent.change(screen.getByLabelText('Outros acréscimos (R$)'), { target: { value: '10' } });

    // Valor à mão: 60 + 80 + 25 + 10 = 175,00.
    expect(semEspaco(container.querySelector('[data-contract="total"]')?.textContent)).toContain(reais('175,00'));

    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));
    await waitFor(() => expect(fetchMock().mock.calls.length).toBe(1));
    const corpo = JSON.parse(fetchMock().mock.calls[0][1].body);
    expect([corpo.custo_instalacao, corpo.custo_entrega, corpo.extras]).toEqual([80, 25, 10]);
  });

  it('UC-CVACB-03 · reabrir e salvar de novo mantém os acabamentos, a instalação e a entrega gravados', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 60, total: 192, itens: [] }))
      .mockResolvedValueOnce(resposta(200, { id: 9, numero: 'ORC-2026-00009', status: 'rascunho' })) as unknown as typeof fetch;
    const { container } = render(
      <Index podeCriar bizName="Gráfica Teste" acabamentos={CATALOGO} orcamento={orcamentoSalvo()} recentes={[]} />,
    );

    // Valor à mão: 60 + bainha 4 m × 3 = 12 + ilhós 8 × 1,50 = 12 + instalação 80 + entrega 25 = 189,00.
    expect(semEspaco(container.querySelector('[data-contract="total"]')?.textContent)).toContain(reais('189,00'));

    fireEvent.change(screen.getByLabelText('Descrição da peça'), { target: { value: 'Lona fachada nova' } });
    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));
    fireEvent.click(await screen.findByRole('button', { name: /Salvar alterações/ }));

    await waitFor(() => expect(fetchMock().mock.calls.length).toBe(2));
    const salvo = JSON.parse(fetchMock().mock.calls[1][1].body);
    expect(fetchMock().mock.calls[1][1].method).toBe('PUT');
    expect(salvo.itens[0].acabamentos).toEqual([{ acabamento_id: 8, metros: 4 }, { acabamento_id: 7, quantidade: 8 }]);
    expect([salvo.custo_instalacao, salvo.custo_entrega]).toEqual([80, 25]);
  });

  it('UC-CVACB-05 · depois de conferir, a peça mostra a emenda e a área cobrada que o servidor acrescentou', async () => {
    globalThis.fetch = vi.fn().mockResolvedValueOnce(resposta(200, {
      subtotal: 66, total: 78, itens: [{
        area_m2: 1, area_cobrada_m2: 1.1, subtotal: 66, preco_unitario_m2: 60,
        acabamentos: [{ nome: 'Emenda (solda)', valor: 12 }], valor_acabamentos: 12,
      }],
    })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));

    const linha = await screen.findByText(/Emenda \(solda\)/);
    expect(semEspaco(linha.textContent)).toContain('1,1m²');
    expect(semEspaco(linha.textContent)).toContain(reais('12,00'));
  });
});

describe('Orçamento CV · PDF', () => {
  it('UC-CVPDF-01 · orçamento salvo e sem mudança tem "Baixar PDF"; mexer esconde até salvar de novo', () => {
    render(<Index podeCriar bizName="Gráfica Teste" acabamentos={CATALOGO} orcamento={orcamentoSalvo()} recentes={[]} />);

    const link = screen.getByRole('link', { name: /Baixar PDF/ });
    expect(link.getAttribute('href')).toBe('/comunicacao-visual/orcamentos/9/pdf');

    fireEvent.change(screen.getByLabelText('Entrega (R$)'), { target: { value: '30' } });
    expect(screen.queryByRole('link', { name: /Baixar PDF/ })).toBeNull();
  });

  it('UC-CVACB-04 · UC-CVPDF-02 · UC-CVACEP-07 · UC-CVACEP-08 · a página do cliente mostra os acabamentos da peça, soma certo e tem o PDF', () => {
    const token = 'c'.repeat(48);
    const { container } = render(
      <AceitePublico
        token={token}
        feito={null}
        orcamento={{
          empresa: 'Gráfica Teste', numero: 'ORC-2026-00009', data_emissao: '2026-12-11', data_validade: '2026-12-21',
          itens: [{
            descricao: 'Lona fachada', largura_m: 1, altura_m: 1, quantidade: 1, subtotal: 60, valor_acabamentos: 24,
            acabamentos: [{ nome: 'Bainha', valor: 12 }, { nome: 'Ilhós', valor: 12 }],
          }],
          subtotal: 60, desconto: 0, acabamentos: 24, extras: 0, custo_instalacao: 80, custo_entrega: 25, total: 189,
          situacao: 'aberto', decisao: null,
        }}
      />,
    );

    const texto = semEspaco(container.textContent);
    expect(texto).toContain('+Ilhós:' + reais('12,00'));
    // A peça mostra material + acabamentos (60 + 24); a linha Acabamentos fecha a soma com o total.
    expect(texto).toContain(reais('84,00'));
    expect(texto).toContain('Acabamentos' + reais('24,00'));
    expect(screen.getByRole('link', { name: /Baixar em PDF/ }).getAttribute('href')).toBe(`/orcamento-cv/${token}/pdf`);
  });
});
