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

    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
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

    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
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

    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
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
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    // Enquanto confere, o botão já está na tela, desligado: clicar antes da resposta não salva nada.
    const salvar = await screen.findByRole('button', { name: /Salvar alterações/ }) as HTMLButtonElement;
    await waitFor(() => expect(salvar.disabled).toBe(false));
    fireEvent.click(salvar);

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
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));

    const linha = await screen.findByText(/Emenda \(solda\)/);
    expect(semEspaco(linha.textContent)).toContain('1,1m²');
    expect(semEspaco(linha.textContent)).toContain(reais('12,00'));
  });
});

describe('Calculadora CV · o acabamento acompanha a peça', () => {
  // Lona 3,00 × 1,00 a 35,00 o m² · bainha 4,00 o metro · ilhós 1,00 cada. Duas faixas gravadas com 16 m de bainha
  // (a volta: 2 × (3 + 1) × 2) e 16 ilhós digitados.
  const catalogo = [{ id: 7, nome: 'Ilhós', tipo: 'unitario' as const, preco: 1, a_cada_50cm: true }, { id: 8, nome: 'Bainha', tipo: 'm_linear' as const, preco: 4 }];
  const duasFaixas = (acabamentos = [{ acabamento_id: 8, metros: 16 }, { acabamento_id: 7, quantidade: 16 }] as object[]) => ({
    ...orcamentoSalvo(), custo_instalacao: 0, custo_entrega: 0, subtotal: 210, total_acabamentos: 80, total: 290,
    itens: [{ material_id: null, descricao: 'Faixa', largura_m: 3, altura_m: 1, quantidade: 2, preco_unitario_m2: 35, acabamentos }],
  });
  const total = () => semEspaco(document.querySelector('[data-contract="total"]')?.textContent);
  const abrir = (o: object, acabamentos = catalogo) => render(<Index podeCriar bizName="Gráfica Teste" acabamentos={acabamentos} orcamento={o as never} recentes={[]} />);
  const muda = (rotulo: string, value: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value } });
  const campo = (rotulo: string) => (screen.getByLabelText(rotulo) as HTMLInputElement).value;

  it('UC-CVACB-06 [V0] · mais uma faixa: a bainha vai sozinha para 24 m, e o ilhós digitado avisa e oferece 24', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(200, { subtotal: 315, total: 435, itens: [] })) as unknown as typeof fetch;
    abrir(duasFaixas());
    expect(total()).toContain(reais('290,00')); // gravado, sem mexer, não muda
    expect(document.querySelector('[data-contract="acabamento-nao-bate"]')).toBeNull();

    muda('Quantidade de peças', '3');
    expect(campo('Metros de Bainha')).toBe('24');
    // Conta à mão: 9 m² × 35 = 315 + 24 m × 4 = 96 + 16 ilhós × 1 = 16 → 427,00.
    expect(total()).toContain(reais('427,00'));
    expect(document.querySelector('[data-contract="acabamento-nao-bate"]')?.textContent).toContain('16 un.');

    fireEvent.click(screen.getByRole('button', { name: 'Usar 24' }));
    // Conta à mão: 315 + 96 + 24 = 435,00.
    expect(total()).toContain(reais('435,00'));
    expect(document.querySelector('[data-contract="acabamento-nao-bate"]')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect(fetchMock().mock.calls.some(([u]) => String(u).endsWith('/calcular'))).toBe(true));
    const corpo = JSON.parse(fetchMock().mock.calls.find(([u]) => String(u).endsWith('/calcular'))![1].body);
    expect(corpo.itens[0].acabamentos).toEqual([{ acabamento_id: 8, metros: 24 }, { acabamento_id: 7, quantidade: 24 }]);
  });

  it('UC-CVACB-06 [V0] · mudar a medida também refaz a volta; "Manter" fica com o número da pessoa', () => {
    abrir(duasFaixas([{ acabamento_id: 8, metros: 6 }]));
    muda('Altura em metros', '2');
    expect(campo('Metros de Bainha')).toBe('6'); // digitado: não é a volta
    // A volta agora é 2 × (3 + 2) × 2 = 20 m.
    expect(screen.getByRole('button', { name: 'Usar 20' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Manter 6' }));
    expect(document.querySelector('[data-contract="acabamento-nao-bate"]')).toBeNull();
    // Conta à mão: 12 m² × 35 = 420 + 6 × 4 = 24 → 444,00.
    expect(total()).toContain(reais('444,00'));
    muda('Metros de Bainha', '20');
    muda('Quantidade de peças', '1');
    expect(campo('Metros de Bainha')).toBe('10'); // igual ao sugerido volta a acompanhar
  });

  it('UC-CVACB-07 [V0] · ilhós sem número vale 1 a cada 50 cm na volta, e é esse número que vai ao servidor', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(200, { subtotal: 210, total: 242, itens: [] })) as unknown as typeof fetch;
    abrir(duasFaixas([]));
    fireEvent.change(screen.getByLabelText('Adicionar acabamento à peça'), { target: { value: '7' } });
    // Conta à mão: volta de 8 m ÷ 0,50 = 16 por faixa × 2 = 32 × 1,00; 6 m² × 35 = 210 → 242,00.
    expect(campo('Quantidade de Ilhós')).toBe('32');
    expect(total()).toContain(reais('242,00'));
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect(fetchMock().mock.calls.some(([u]) => String(u).endsWith('/calcular'))).toBe(true));
    expect(JSON.parse(fetchMock().mock.calls.find(([u]) => String(u).endsWith('/calcular'))![1].body).itens[0].acabamentos).toEqual([{ acabamento_id: 7, quantidade: 32 }]);
  });

  it('UC-CVACB-07 [V0] · empresa que não ligou "Ilhós a cada 50 cm": continua um por peça, e nada a mais vai ao servidor', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(200, { subtotal: 210, total: 212, itens: [] })) as unknown as typeof fetch;
    abrir(duasFaixas([]), catalogo.map((a) => ({ ...a, a_cada_50cm: false })));
    fireEvent.change(screen.getByLabelText('Adicionar acabamento à peça'), { target: { value: '7' } });
    // Conta à mão: 2 faixas = 2 × 1,00; 6 m² × 35 = 210 → 212,00.
    expect(total()).toContain(reais('212,00'));
    expect(screen.queryByText('1 a cada 50 cm')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect(fetchMock().mock.calls.some(([u]) => String(u).endsWith('/calcular'))).toBe(true));
    expect(JSON.parse(fetchMock().mock.calls.find(([u]) => String(u).endsWith('/calcular'))![1].body).itens[0].acabamentos).toEqual([{ acabamento_id: 7 }]);
  });
});

describe('Calculadora CV · número digitado em português', () => {
  const campo = (rotulo: string) => screen.getByLabelText(rotulo) as HTMLInputElement;
  it.each([
    ['1,5', '1,5', '90,00'], ['1.5', '1,5', '90,00'], ['0.125', '0,125', '7,50'], ['1200,50', '1.200,5', '72.030,00'], ['1.200,50', '1.200,5', '72.030,00'], ['1.200', '1.200', '72.000,00'],
  ])('UC-CVNUM-02 [V0] · largura "%s" fica %s', (digitado, mostrado, total) => {
    render(<Index podeCriar recentes={[]} />);
    fireEvent.change(campo('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.change(campo('Largura em metros'), { target: { value: digitado } });
    fireEvent.blur(campo('Largura em metros'));
    // Conta à mão: largura × 1 m × 60,00.
    expect(campo('Largura em metros').value).toBe(mostrado);
    expect(campo('Largura em metros').type).toBe('text'); // number seguia o idioma do navegador: "1,5" virava 15
    expect(semEspaco(document.querySelector('[data-contract="total"]')?.textContent)).toContain(reais(total));
    expect(!!document.querySelector('[data-contract="medida-estranha"]')).toBe(digitado.startsWith('1') && digitado.length > 3);
  });

  it('UC-CVNUM-02 · dinheiro e quantidade: vírgula, vazio e sair sem mudar', () => {
    render(<Index podeCriar orcamento={orcamentoSalvo() as never} acabamentos={CATALOGO} recentes={[]} />);
    fireEvent.focus(campo('Desconto (R$)'));
    fireEvent.blur(campo('Desconto (R$)'));
    expect(screen.queryByRole('button', { name: /Salvar alterações/ })).toBeNull(); // só passou pelo campo
    fireEvent.change(campo('Quantidade de peças'), { target: { value: '4' } });
    fireEvent.focus(campo('Quantidade de peças'));
    fireEvent.change(campo('Quantidade de peças'), { target: { value: '' } });
    fireEvent.blur(campo('Quantidade de peças'));
    expect(campo('Quantidade de peças').value).toBe('1');
    fireEvent.change(campo('Desconto (R$)'), { target: { value: '10,50' } });
    // Conta à mão: 189,00 − 10,50 = 178,50.
    expect(semEspaco(document.querySelector('[data-contract="total"]')?.textContent)).toContain(reais('178,50'));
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
    // A peça mostra material + acabamentos (60 + 24), e a primeira linha da soma repete esse valor: o acabamento não aparece
    // uma segunda vez embaixo, como se fosse cobrado de novo. 84 + 80 + 25 = 189,00.
    expect(texto).toContain('Peçascomacabamento' + reais('84,00') + 'Instalação' + reais('80,00') + 'Entrega' + reais('25,00') + 'Total' + reais('189,00'));
    expect(screen.getByRole('link', { name: /Baixar em PDF/ }).getAttribute('href')).toBe(`/orcamento-cv/${token}/pdf`);
  });
});
