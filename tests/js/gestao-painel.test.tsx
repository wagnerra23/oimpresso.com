// @covers-us US-CLIN-010 US-ASSOC-060 US-JURIDICO-030
/** Tela de gestão medida no render: o que a pessoa não preencheu não vira zero, "Nenhum" pode ser escolhido, o quadro funciona sem arrastar. */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const visit = vi.fn();
const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { visit: (...a: unknown[]) => visit(...a), get: (...a: unknown[]) => get(...a) },
  usePage: () => ({ props: {}, url: '/' }),
  Link: ({ href, children, ...r }: { href: string; children: ReactNode }) => <a href={href} {...r}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Painel from '../../resources/js/Pages/Gestao/Painel';
import type { Tela } from '../../resources/js/Pages/Gestao/_components/tipos';

const tela = (blocos: Tela['blocos']): Tela => ({ titulo: 'Gestão', blocos });
const enviado = () => visit.mock.calls[0]?.[1].data as Record<string, unknown>;
beforeEach(() => { visit.mockReset(); get.mockReset(); });

describe('Gestao/Painel', () => {
  it('valor em dinheiro que a pessoa não preencheu vai em branco, não zero, mesmo passando pelo campo', () => {
    render(<Painel tela={tela([{ tipo: 'formulario', titulo: 'Contrato', acao: { chave: 'c', rotulo: 'Gravar', url: '/x', campos: [{ nome: 'teto', rotulo: 'Limite', tipo: 'moeda' }, { nome: 'valor', rotulo: 'Valor', tipo: 'moeda', padrao: 12.5 }] } }])} />);
    const teto = screen.getByLabelText('Limite');
    fireEvent.focus(teto);
    fireEvent.blur(teto);
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    expect(enviado().teto).toBeNull();
    expect(enviado().valor).toBe(12.5);
  });

  it('a opção vazia, como "Nenhuma", aparece escolhida e vai vazia para o servidor', () => {
    render(<Painel tela={tela([{ tipo: 'formulario', titulo: 'Categoria', acao: { chave: 'c', rotulo: 'Gravar', url: '/x', campos: [{ nome: 'categoria_id', rotulo: 'Categoria', tipo: 'opcao', opcoes: [{ valor: '', rotulo: 'Sem categoria' }, { valor: '3', rotulo: 'Apoiador' }] }] } }])} />);
    expect(screen.getByRole('combobox', { name: 'Categoria' }).textContent).toContain('Sem categoria');
    fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
    expect(enviado().categoria_id).toBe('');
  });

  it('no quadro cada cartão tem o botão de mover, com o nome de quem é', () => {
    render(<Painel tela={tela([{ tipo: 'quadro', id: 'q', colunas: [{ titulo: 'Análise', total: 2, cartoes: [{ id: 7, titulo: 'Cliente Fictício', href: '/casos/7' }] }, { titulo: 'Recurso', total: 0, cartoes: [] }], acao: { chave: 'm', rotulo: 'Mover', url: '/casos/{id}/mover', campos: [] } }])} />);
    const col = screen.getByRole('region', { name: 'Análise: 2' });
    expect(within(col).getByText('Mais 1 nesta etapa.')).toBeTruthy();
    fireEvent.click(within(col).getByRole('button', { name: 'Mover: Cliente Fictício' }));
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Mover' }));
    expect(visit.mock.calls[0]?.[0]).toBe('/casos/7/mover');
  });

  it('tabela sem linha diz o que falta, e a ação que a pessoa não pode fazer não aparece', () => {
    render(<Painel tela={tela([
      { tipo: 'tabela', id: 'a', titulo: 'Vazia', colunas: [{ campo: 'n', rotulo: 'Nome' }], linhas: [], vazio: 'Nenhum prazo.' },
      { tipo: 'tabela', id: 'b', titulo: 'Cheia', colunas: [{ campo: 'n', rotulo: 'Nome' }], linhas: [{ id: 1, n: 'Um', _acoes: ['ver'] }], vazio: '', acoes: [{ chave: 'ver', rotulo: 'Ver', url: '/v' }, { chave: 'apagar', rotulo: 'Apagar', url: '/a' }] },
    ])} />);
    expect(screen.getByText('Nenhum prazo.')).toBeTruthy();
    expect(screen.getAllByRole('button', { name: 'Ver: Um' }).length).toBeGreaterThan(0);
    expect(screen.queryByRole('button', { name: /Apagar/ })).toBeNull();
  });

  it('o filtro começa em "Todos" e busca com o que a pessoa escreveu', () => {
    render(<Painel tela={tela([{ tipo: 'filtros', campos: [{ nome: 'situacao', rotulo: 'Situação', tipo: 'opcao', opcoes: [{ valor: '', rotulo: 'Todos' }, { valor: 'ativa', rotulo: 'Ativa' }] }, { nome: 'q', rotulo: 'Nome', tipo: 'texto' }], valores: { situacao: '', q: '' } }])} />);
    expect(screen.getByRole('combobox', { name: 'Situação' }).textContent).toContain('Todos');
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Fictícia' } });
    fireEvent.click(screen.getByRole('button', { name: 'Filtrar' }));
    expect(get.mock.calls[0]?.[1]).toEqual({ situacao: '', q: 'Fictícia' });
  });

  it('o botão da linha diz o nome da pessoa, não a data, quando a primeira coluna é data', () => {
    render(<Painel tela={tela([{ tipo: 'tabela', id: 'p', titulo: 'Para decidir', colunas: [{ campo: 'quando', rotulo: 'Chegou', tipo: 'data_hora' }, { campo: 'nome', rotulo: 'Nome', tipo: 'texto' }], linhas: [{ id: 3, quando: '2026-12-25 10:00:00', nome: 'Dora Fictícia' }], vazio: '', acoes: [{ chave: 'aceitar', rotulo: 'Aceitar', url: '/p/{id}/aceitar' }] }])} />);
    fireEvent.click(screen.getAllByRole('button', { name: 'Aceitar: Dora Fictícia' })[0]!);
    expect(within(screen.getByRole('dialog')).getByRole('heading', { name: 'Aceitar: Dora Fictícia' })).toBeTruthy();
  });

  it('o conflito aparece como alerta e recebe o foco; texto comum não é alerta', async () => {
    render(<Painel tela={tela([
      { tipo: 'texto', titulo: 'Possível conflito de interesse', texto: 'Dora é cliente.', tom: 'warning', novo: true },
      { tipo: 'texto', titulo: 'Relatório', texto: 'Etapas.', copiar: true },
    ])} />);
    expect(within(screen.getByRole('alert')).getByText('Dora é cliente.')).toBeTruthy();
    await waitFor(() => expect(document.activeElement?.textContent).toBe('Possível conflito de interesse'));
    expect(screen.getAllByRole('alert')).toHaveLength(1);
  });

  it('nova versão abre com o texto anterior; se ele não vier, a tela avisa', async () => {
    const peca: Tela['blocos'] = [{ tipo: 'tabela', id: 'pecas', titulo: 'Peças', colunas: [{ campo: 'titulo', rotulo: 'Peça' }], linhas: [{ id: 9, titulo: 'Inicial' }], vazio: '', acoes: [{ chave: 'versao', rotulo: 'Nova versão', url: '/v/{id}', campos: [{ nome: 'texto', rotulo: 'Texto', tipo: 'texto_longo', obrigatorio: true, carrega: '/t/{id}' }] }] }];
    const busca = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ valor: 'Texto de antes' }) });
    vi.stubGlobal('fetch', busca);
    const { unmount } = render(<Painel tela={tela(peca)} />);
    fireEvent.click(screen.getAllByRole('button', { name: 'Nova versão: Inicial' })[0]!);
    await waitFor(() => expect((screen.getByLabelText(/Texto/) as HTMLTextAreaElement).value).toBe('Texto de antes'));
    expect(busca.mock.calls[0]?.[0]).toBe('/t/9');
    unmount();
    busca.mockResolvedValue({ ok: false, status: 500 });
    render(<Painel tela={tela(peca)} />);
    fireEvent.click(screen.getAllByRole('button', { name: 'Nova versão: Inicial' })[0]!);
    await screen.findByText(/O texto anterior não abriu/);
    vi.unstubAllGlobals();
  });
});
