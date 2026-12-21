// UC-JUNICA-80 — Ajustes › "O que ela faz sozinha" (resources/js/Pages/Jana/TelaUnica.casos.md).
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ usePage: () => pagina, router: { post } }));

import FazSozinha from '@/Pages/Jana/_components/unica/FazSozinha';
import { resumoDoQueFazSozinha } from '@/Pages/Jana/_components/unica/resumoDoQueFaz';

type Chave = 'cada_um' | 'lote' | 'avisa';
const tipo = (acao: string, rotulo: string, degrau: Chave, extra: Record<string, unknown> = {}) => ({
  acao,
  rotulo,
  degrau,
  rotulo_degrau: degrau,
  permitidos: ['cada_um', 'lote', 'avisa'] as Chave[],
  precisa_limites: false,
  limite_valor: null,
  min_titulos_pagos: null,
  propostas: 0,
  sugestao: null,
  ...extra,
});

describe('UC-JUNICA-80 · Ajustes › O que ela faz sozinha', () => {
  afterEach(cleanup);
  beforeEach(() => {
    pagina.props = {};
    post.mockReset();
  });

  it('UC-JUNICA-80 · a linha de baixo diz como está sem abrir', () => {
    expect(resumoDoQueFazSozinha([tipo('a', 'A', 'cada_um'), tipo('b', 'B', 'cada_um')])).toBe('Hoje ela sempre pergunta antes');
    expect(resumoDoQueFazSozinha([tipo('a', 'A', 'avisa'), tipo('b', 'B', 'cada_um')])).toBe('1 tipo de trabalho sem perguntar um a um');
    expect(resumoDoQueFazSozinha([tipo('a', 'A', 'avisa'), tipo('b', 'B', 'lote')])).toBe('2 tipos de trabalho sem perguntar um a um');
  });

  it('UC-JUNICA-80 · uma linha por tipo, com o nome ligado à escolha', () => {
    render(<FazSozinha degraus={[tipo('cobrar_cliente', 'Cobrar cliente com título vencido', 'cada_um')]} propostas={[]} />);
    expect(screen.getByText('O que ela faz sozinha')).toBeTruthy();
    const escolha = screen.getByRole('combobox', { name: 'Cobrar cliente com título vencido' });
    expect(escolha.textContent).toContain('Eu aprovo cada um');
  });

  it('UC-JUNICA-80 · com um degrau só permitido, mostra o texto, sem escolha', () => {
    render(<FazSozinha degraus={[tipo('retomar', 'Retomar orçamento', 'cada_um', { permitidos: ['cada_um'] })]} propostas={[]} />);
    expect(screen.queryByRole('combobox')).toBeNull();
    expect(screen.getByText('Eu aprovo cada um')).toBeTruthy();
  });

  it('UC-JUNICA-80 · a sugestão do motor fica na linha e responde pelas rotas do motor', () => {
    const sugestao = { acao: 'cobrar_cliente', de: 'cada_um', para: 'lote', rotulo: 'Aprovo em lote', aprovacoes: 10, texto: 'Você aprovou 10 sem mudar nada.' };
    render(<FazSozinha degraus={[tipo('cobrar_cliente', 'Cobrar cliente', 'cada_um', { sugestao })]} propostas={[]} />);
    expect(screen.getByText(sugestao.texto)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Passar para "Aprovo em lote"' }));
    expect(post).toHaveBeenLastCalledWith('/forja/motor/degraus', { acao: 'cobrar_cliente', degrau: 'lote' }, expect.anything());
    // Enquanto grava, a linha trava os botões; o servidor (falso) termina antes do "Agora não".
    act(() => (post.mock.calls.at(-1)![2] as { onFinish: () => void }).onFinish());
    fireEvent.click(screen.getByRole('button', { name: 'Agora não' }));
    expect(post).toHaveBeenLastCalledWith('/forja/motor/degraus/sugestao', { acao: 'cobrar_cliente' }, expect.anything());
  });

  it('UC-JUNICA-80 · "Faz e me avisa" sem limites diz onde dar os limites', () => {
    render(<FazSozinha degraus={[tipo('cobrar_cliente', 'Cobrar cliente', 'avisa', { precisa_limites: true })]} propostas={[]} />);
    expect(screen.getByText(/diga antes os limites em "Mandar sem me perguntar"/)).toBeTruthy();
  });

  it('UC-JUNICA-80 · sem tipos de trabalho, a seção não aparece', () => {
    const { container } = render(<FazSozinha degraus={[]} propostas={[]} />);
    expect(container.innerHTML).toBe('');
  });
});
