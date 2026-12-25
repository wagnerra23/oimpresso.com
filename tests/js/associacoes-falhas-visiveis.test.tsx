// @covers-us US-ASSOC-007 US-ASSOC-008 US-ASSOC-012 US-ASSOC-024
/**
 * Associação · falhas visíveis (2026-12-24) — medido no RENDER.
 *
 * O que estas telas deixavam mudo: a recusa do servidor em botão de ação, o motivo pedido em
 * `window.prompt`, o clique duplo que concluía duas etapas e a presença que não gravava.
 * Rótulos escritos à mão de propósito (§5 2026-06-05).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

type Opcoes = { onError?: (e: Record<string, string>) => void; onSuccess?: () => void; onFinish?: () => void };
type Ouvinte = (e: { detail: { visit: { only?: string[] } } }) => unknown;
const post = vi.fn();
const get = vi.fn();
const reload = vi.fn();
const ouvintes: Record<string, Ouvinte[]> = {};
const pagina = { props: {} as Record<string, unknown>, url: '/associacoes' };

vi.mock('@inertiajs/react', () => ({
  usePage: () => pagina,
  router: {
    post: (...a: unknown[]) => post(...a),
    get: (...a: unknown[]) => get(...a),
    reload: (...a: unknown[]) => reload(...a),
    delete: vi.fn(),
    visit: vi.fn(),
    on: (nome: string, cb: Ouvinte) => {
      (ouvintes[nome] ??= []).push(cb);
      return () => { ouvintes[nome] = (ouvintes[nome] ?? []).filter((x) => x !== cb); };
    },
  },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), transform: vi.fn(), reset: vi.fn(), processing: false, errors: {} }),
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
  Head: () => null,
  Deferred: ({ data, fallback, children }: { data: string; fallback: ReactNode; children: ReactNode }) => <>{pagina.props[data] === undefined ? fallback : children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));

import Documentos from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos';
import Mensalidades from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades';
import Processos from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/Processos';
import PresencaPeloCelular from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PresencaPeloCelular';
import { ConferirDocumento } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/MotorDeDocumentos';

beforeEach(() => {
  post.mockReset();
  get.mockReset();
  reload.mockReset();
  pagina.props = {};
  for (const k of Object.keys(ouvintes)) delete ouvintes[k];
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const opcoesDoPost = () => post.mock.calls[0]?.[2] as Opcoes;

describe('Associação · falhas visíveis', () => {
  it('UC-ASSOCD-13 · recusar pede o motivo no diálogo do DS, só libera com 3 letras e mostra a recusa do servidor', () => {
    const prompt = vi.fn();
    vi.stubGlobal('prompt', prompt);
    render(<ConferirDocumento id={9} situacao="em_conferencia" />);
    fireEvent.click(screen.getByRole('button', { name: 'Recusar' }));
    expect(prompt).not.toHaveBeenCalled();
    expect(screen.getByRole('alertdialog', { name: 'Recusar este documento?' })).toBeTruthy();
    const confirmar = screen.getByRole('button', { name: 'Recusar documento' }) as HTMLButtonElement;
    fireEvent.change(screen.getByLabelText('Motivo da recusa'), { target: { value: 'ab' } });
    expect(confirmar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Motivo da recusa'), { target: { value: ' Foto cortada ' } });
    fireEvent.click(confirmar);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/associacoes/documentos/9/conferir', { acao: 'recusado', motivo: 'Foto cortada' }]);
    act(() => { opcoesDoPost().onError?.({ motivo: 'Diga o motivo da recusa: quem enviou vai ver.' }); opcoesDoPost().onFinish?.(); });
    expect(screen.getByRole('alert').textContent).toContain('Diga o motivo da recusa');
  });

  it('UC-ASSOCD-13 · tirar documento da lista pede o motivo no diálogo do DS', () => {
    render(
      <Documentos
        pode_editar
        associacao={{ id: 5, nome: 'Associação Ficticia', diretoria: [], diretoria_atualizada_em: null, pendencia: { estado: 'em_dia' } as never }}
        documentos={[{ id: 3, tipo: 'estatuto', descricao: null, validade: null, vencido: false, url: '/x' } as never]}
        tipos={['estatuto']}
        cargos={[]}
      />,
    );
    expect(document.querySelectorAll('table th[scope="col"]').length).toBe(4);
    fireEvent.click(screen.getByRole('button', { name: /^Tirar .+ da lista$/ }));
    fireEvent.change(screen.getByLabelText('Por que ele sai da lista?'), { target: { value: 'Versão antiga' } });
    fireEvent.click(screen.getByRole('button', { name: 'Tirar da lista' }));
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/associacoes/documentos/3/tirar', { motivo: 'Versão antiga' }]);
  });

  it('UC-ASSOCP-03 · concluir etapa trava o botão até o servidor responder e mostra a recusa', () => {
    const detalhe = {
      id: 4, titulo: 'Pedido Ficticio', modelo: 'm', modelo_url: null, situacao: 'aberto', etapa: 0, atraso: null, checklist: [], linha_do_tempo: [],
      etapas: [{ n: 0, nome: 'Juntar papéis', prazo_dias: 5 }, { n: 1, nome: 'Protocolar', prazo_dias: null }],
    };
    pagina.props = { processos: [], modelos: [], detalhe };
    render(<Processos pode_editar catalogo={[]} categorias={{}} ver={4} processos={[]} modelos={[]} detalhe={detalhe} />);
    const botao = screen.getByRole('button', { name: 'Concluir esta etapa' }) as HTMLButtonElement;
    fireEvent.click(botao);
    fireEvent.click(botao);
    expect(post).toHaveBeenCalledTimes(1);
    expect(botao.disabled).toBe(true);
    act(() => { opcoesDoPost().onError?.({ nota: 'Anotação longa demais.' }); opcoesDoPost().onFinish?.(); });
    expect(botao.disabled).toBe(false);
    expect(screen.getByRole('alert').textContent).toContain('Anotação longa demais.');
  });

  it('UC-ASSOCP-03 · lista que não chega vira aviso com "Tentar de novo", não esqueleto para sempre', () => {
    pagina.props = { modelos: [], detalhe: null };
    render(<Processos pode_editar catalogo={[]} categorias={{}} ver={null} modelos={[]} detalhe={null} />);
    expect(screen.queryByText('Não foi possível carregar os processos.')).toBeNull();
    act(() => { for (const cb of ouvintes.finish ?? []) cb({ detail: { visit: { only: ['processos'] } } }); });
    expect(screen.getByText('Não foi possível carregar os processos.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    expect(reload.mock.calls[0]?.[0]).toMatchObject({ only: ['processos'] });
  });

  it('UC-ASSOCA-11 · presença que não gravou avisa e mantém o número', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('sem rede')));
    render(<PresencaPeloCelular id={2} presentes={7} titulo="Encontro Ficticio" />);
    fireEvent.click(screen.getByRole('button', { name: 'Marcar mais uma presença em Encontro Ficticio' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Não gravou. Toque de novo.'));
    expect(screen.getByText('7')).toBeTruthy();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-ASSOCM-00 · cada número do mês é um botão só, com o estado do filtro', () => {
    const { container } = render(
      <Mensalidades
        filtros={{ mes: '2026-12', situacao: 'inadimplentes', q: '' }}
        meses={['2026-12']}
        pode_editar={false}
        regra={null}
        tem_conta
        kpis={{ previsto: 0, previsto_qtd: 0, recebido: 0, recebido_qtd: 0, em_aberto: 0, inadimplentes: 2, sem_mensalidade: 1 }}
        linhas={[]}
      />,
    );
    const cartoes = container.querySelectorAll('[data-contract="kpis"] button');
    expect(cartoes.length).toBe(4);
    expect(Array.from(cartoes).map((b) => b.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'true', 'false']);
    fireEvent.click(cartoes[3] as HTMLElement);
    expect(get.mock.calls[0]?.slice(0, 2)).toEqual(['/associacoes/mensalidades', { mes: '2026-12', situacao: 'sem_mensalidade' }]);
  });
});
