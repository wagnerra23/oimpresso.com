// UC-PCPOS-04 · Erro do servidor fica na tela de postos (Modules/Producao/Resources/js/Pages/Producao/Postos/Index.casos.md).
//
// O defeito (prod, 2026-12-22): salvar um posto com o custo-hora vazio fechava a gaveta sem mostrar nada. O servidor
// recusava (custo_hora required) e o Inertia, sem `preserveState`, refazia a página do zero: a gaveta, aberta por estado
// da tela, fechava, e o erro do `useForm` ia junto. O mesmo apagava o erro do custo-hora da pessoa (UC-PCPOS-02).
//
// O que mede: o pedido que cada salvar manda ao Inertia leva `preserveState: 'errors'` — a página só é mantida quando
// volta erro, e no sucesso segue recarregando como antes. CONTROLE: o mesmo envio no sucesso continua fechando a gaveta.
// O que NÃO prova: o Inertia real refazendo a página (o mock não remonta); isso se confere no smoke pós-deploy, salvando
// um posto sem custo-hora. A linha da ferramenta (`FerramentaLinha`, dentro do Index) leva a mesma opção e não é medida
// aqui, porque a tela inteira pede o contexto de página do Inertia.
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

type Opcoes = { preserveState?: unknown; onSuccess?: () => void; onError?: (e: Record<string, string>) => void };
const envios: Array<{ metodo: string; url: string; opcoes: Opcoes }> = [];

vi.mock('@inertiajs/react', () => ({
  router: {
    put: (url: string, _dados: unknown, opcoes: Opcoes) => { envios.push({ metodo: 'router.put', url, opcoes }); },
    reload: vi.fn(),
  },
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    errors: {},
    processing: false,
    transform: vi.fn(),
    put: (url: string, opcoes: Opcoes) => { envios.push({ metodo: 'form.put', url, opcoes }); },
    post: (url: string, opcoes: Opcoes) => { envios.push({ metodo: 'form.post', url, opcoes }); },
  }),
}));

const { default: EditorPosto } = await import('../../Modules/Producao/Resources/js/Pages/Producao/Postos/_components/EditorPosto');
const { default: CustoPessoa } = await import('../../Modules/Producao/Resources/js/Pages/Producao/Postos/_components/CustoPessoa');

afterEach(() => { cleanup(); envios.length = 0; });

const posto = {
  id: 7, codigo: 'PLT', nome: 'Plotter', setor: 'Impressão', tipo_custo: 'hora', veiculo: false, placa: null,
  custo_hora: '80.00', custo_km: null, capacidade_por_hora: null, ativo: true,
  motivos: { pausa: ['Setup'], refugo: ['Mancha'] }, operadores: [],
} as never;

describe('UC-PCPOS-04 · erro do servidor não fecha a gaveta do posto', () => {
  it('posto novo: o salvar pede para manter a página quando volta erro', () => {
    render(<EditorPosto posto={null} veiculo={false} usuarios={[]} podeDefinirOperadores={false} onClose={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(envios).toHaveLength(1);
    expect(envios[0]).toMatchObject({ metodo: 'form.post', url: '/producao/postos' });
    expect(envios[0].opcoes.preserveState).toBe('errors');
  });

  it('posto existente: o salvar e os dois envios de motivos mantêm a página no erro; no sucesso a gaveta fecha', () => {
    const onClose = vi.fn();
    render(<EditorPosto posto={posto} veiculo={false} usuarios={[]} podeDefinirOperadores={false} onClose={onClose} />);
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(envios[0]).toMatchObject({ metodo: 'form.put', url: '/producao/postos/7' });
    expect(envios[0].opcoes.preserveState).toBe('errors');

    envios[0].opcoes.onSuccess?.(); // motivos de pausa
    expect(envios[1]).toMatchObject({ metodo: 'router.put', url: '/producao/postos/7/motivos' });
    expect(envios[1].opcoes.preserveState).toBe('errors');

    envios[1].opcoes.onSuccess?.(); // motivos de refugo
    expect(envios[2].opcoes.preserveState).toBe('errors');

    // CONTROLE: tudo gravou → a gaveta fecha, como antes.
    envios[2].opcoes.onSuccess?.();
    expect(onClose).toHaveBeenCalledTimes(1);
  });
});

describe('UC-PCPOS-02 · o erro do custo-hora da pessoa sobrevive à resposta', () => {
  it('o salvar pede para manter a página quando volta erro', () => {
    render(<ul><CustoPessoa c={{ id: 3, nome: 'Ana', custo_hora: '' } as never} /></ul>);
    fireEvent.change(screen.getByLabelText('Custo-hora de Ana'), { target: { value: 'abc' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(envios).toHaveLength(1);
    expect(envios[0]).toMatchObject({ metodo: 'router.put', url: '/producao/colaboradores/3/custo-hora' });
    expect(envios[0].opcoes.preserveState).toBe('errors');
  });
});
