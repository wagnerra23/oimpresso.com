// UC-FLXT-26 · Fluxos/Index, aba Casos de uso — filtro por ramo e lista em partes.
// O que o servidor manda é do FluxosTelaContratoTest; aqui é o componente REAL.
// @see resources/js/Pages/Fluxos/Index.casos.md

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { get: vi.fn() },
  usePage: () => ({ props: {} }),
  Link: ({ children, href }: any) => <a href={href}>{children}</a>,
}));

import AbaCasos from '@/Pages/Fluxos/_components/AbaCasos';

const caso = (n: number, atividades: string[], processo: string) => ({
  id: `UC-FLX-${n}`, titulo: `Caso ${n}`, processo, etapa: 'Etapa', regra: 'faz', fontes: [], porte: 'pequena',
  estado: 'producao', us: '', atividades, provas: ['UC-X-01'], modelos: [],
});
const casos = [
  ...Array.from({ length: 130 }, (_, i) => caso(i + 1, ['cv'], 'venda')),
  caso(900, ['saude'], 'atendimento'),
];
const op = (o: Record<string, string>) => Object.entries(o).map(([value, label]) => ({ value, label }));

const montar = () => render(
  <AbaCasos
    casos={casos as any} fontes={{}} modelos={[]} emUsoId={null as any}
    estados={{ producao: { rotulo: 'Em produção', tom: 'ok' } } as any}
    dominios={op({ venda: 'Venda', atendimento: 'Atendimento' })} portes={op({ pequena: 'Pequena' })}
    atividades={op({ cv: 'Comunicação visual' })} ramos={op({ cv: 'Comunicação visual', saude: 'Clínica e saúde' })}
  />,
);
const linhas = () => screen.queryAllByText(/^Caso \d+$/).length;

describe('UC-FLXT-26 · aba Casos de uso', () => {
  afterEach(cleanup);

  it('UC-FLXT-26 · mostra 100 por vez, diz quantos faltam e abre o resto', () => {
    montar();
    expect(linhas()).toBe(100);
    expect(screen.getByText('Mostrando 100 de 131')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar mais' }));
    expect(linhas()).toBe(131);
    expect(screen.queryByRole('button', { name: 'Mostrar mais' })).toBeNull();
  });

  it('UC-FLXT-26 · a busca olha a lista inteira, também o que ainda não está na tela', () => {
    montar();
    expect(screen.queryByText('Caso 900')).toBeNull();
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'UC-FLX-900' } });
    expect(linhas()).toBe(1);
    expect(screen.getByText('Caso 900')).toBeTruthy();
    expect(screen.getByText('1 de 131 casos')).toBeTruthy();
  });
});
