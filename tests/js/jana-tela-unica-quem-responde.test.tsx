// UC-JUNICA-84 — Ajustes › "Quem responde" (resources/js/Pages/Jana/TelaUnica.casos.md, ADR 0506).
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ usePage: () => pagina, router: { post } }));

import QuemResponde from '@/Pages/Jana/_components/unica/QuemResponde';
import { corpoDaEscolha, resumoDeQuemResponde, type QuemRespondeDados } from '@/Pages/Jana/_components/unica/resumoDeQuemResponde';

const area = (a: string, rotulo: string, userId: number | null = null) => ({ area: a, rotulo, descricao: `O que vem de ${rotulo}`, user_id: userId });
const dados = (pro: boolean, areas = [area('financeiro', 'Financeiro', 8), area('producao', 'Produção')]): QuemRespondeDados => ({
  pro,
  areas,
  equipe: [
    { id: 8, nome: 'Eliana' },
    { id: 9, nome: 'Rafael' },
  ],
});

describe('UC-JUNICA-84 · Ajustes › Quem responde', () => {
  afterEach(cleanup);
  beforeEach(() => {
    pagina.props = {};
    post.mockReset();
  });

  it('UC-JUNICA-84 · a linha de baixo diz como está sem abrir', () => {
    expect(resumoDeQuemResponde(dados(true))).toBe('1 área com alguém da equipe');
    expect(resumoDeQuemResponde(dados(true, [area('a', 'A', 8), area('b', 'B', 9)]))).toBe('2 áreas com alguém da equipe');
    expect(resumoDeQuemResponde(dados(true, [area('a', 'A')]))).toBe('Tudo vem para você');
    // Sem o Pro, mesmo com escolha guardada, tudo vem para o dono.
    expect(resumoDeQuemResponde(dados(false))).toBe('Tudo vem para você');
  });

  it('UC-JUNICA-84 · no Pro, uma escolha por área mostrando quem responde hoje', () => {
    render(<QuemResponde dados={dados(true)} />);
    const fin = screen.getByRole('combobox', { name: 'Quem responde por Financeiro' });
    const prod = screen.getByRole('combobox', { name: 'Quem responde por Produção' });
    expect(fin.textContent).toContain('Eliana');
    expect(prod.textContent).toContain('Você');
    expect(fin.hasAttribute('disabled')).toBe(false);
    expect(screen.getByText('O que vem de Financeiro')).toBeTruthy();
    expect(screen.getByText('Sempre com você')).toBeTruthy();
    expect(screen.queryByTestId('quem-responde-so-no-pro')).toBeNull();
  });

  it('UC-JUNICA-84 · sem o Pro, as escolhas ficam travadas em "Você" e a tela diz por quê', () => {
    render(<QuemResponde dados={dados(false)} />);
    const fin = screen.getByRole('combobox', { name: 'Quem responde por Financeiro' });
    expect(fin.hasAttribute('disabled')).toBe(true);
    expect(fin.textContent).toContain('Você');
    expect(screen.getByTestId('quem-responde-so-no-pro').textContent).toContain('Jana Pro');
  });

  it('UC-JUNICA-84 · escolher grava no motor, e "Você" devolve a área ao dono', () => {
    expect(corpoDaEscolha('financeiro', '9')).toEqual({ area: 'financeiro', user_id: 9 });
    expect(corpoDaEscolha('financeiro', 'voce')).toEqual({ area: 'financeiro', user_id: null });
  });

  it('UC-JUNICA-84 · enquanto grava a linha fica ocupada, e depois a tela avisa com quem ficou', () => {
    Element.prototype.scrollIntoView ??= () => {};
    Element.prototype.hasPointerCapture ??= () => false;
    Element.prototype.releasePointerCapture ??= () => {};
    render(<QuemResponde dados={dados(true)} />);
    const aviso = screen.getByRole('status');
    expect(aviso.textContent).toBe('');

    const prod = screen.getByRole('combobox', { name: 'Quem responde por Produção' });
    fireEvent.keyDown(prod, { key: 'Enter' });
    fireEvent.click(screen.getByRole('option', { name: 'Rafael' }));

    expect(post).toHaveBeenCalledWith('/forja/motor/responsaveis', { area: 'producao', user_id: 9 }, expect.anything());
    const linha = screen.getByTestId('quem-responde-producao');
    expect(linha.getAttribute('aria-busy')).toBe('true');

    const opcoes = post.mock.calls[0]![2] as { onSuccess: () => void; onFinish: () => void };
    act(() => {
      opcoes.onSuccess();
      opcoes.onFinish();
    });
    expect(aviso.textContent).toBe('Produção agora fica com Rafael.');
    expect(linha.getAttribute('aria-busy')).toBe('false');
  });

  it('UC-JUNICA-84 · o erro do motor aparece na seção', () => {
    pagina.props = { errors: { responsavel: 'Passar uma área para outra pessoa faz parte do Jana Pro.' } };
    render(<QuemResponde dados={dados(true)} />);
    expect(screen.getByRole('alert').textContent).toContain('Jana Pro');
  });
});
