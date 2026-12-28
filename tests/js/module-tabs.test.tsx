/**
 * ModuleTabs — as abas de topo de um módulo saem da MESMA lista que o sidebar mostra.
 *
 * Pedido [W] 2026-11-06 ("deveria ser o sidebar e as abas iguais?"): uma fonte só, os `ghosts` do
 * item do módulo no `shell.menu`. Rótulos e rotas escritos à mão de propósito (§5 2026-06-05).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, render, screen } from '@testing-library/react';

let pagina: { url: string; props: unknown } = { url: '/', props: {} };
vi.mock('@inertiajs/react', () => ({
  usePage: () => pagina,
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), reload: vi.fn() },
}));

import ModuleTabs from '@/Components/shared/ModuleTabs';
import { ghostAtivo } from '@/Lib/ghost-ativo';

const REPAIR = {
  label: 'Assistência técnica',
  href: '/repair/dashboard',
  group: 'producao',
  primary: { label: 'Nova OS', href: '/repair/repair/create' },
  ghosts: [
    { key: 'dashboard', label: 'Dashboard', href: '/repair/dashboard' },
    { key: 'repair', label: 'OS de Reparo', href: '/repair/repair' },
    { key: 'job-sheet', label: 'Job Sheets', href: '/repair/job-sheet' },
  ],
};
const comMenu = (url: string, menu: unknown[]) => {
  pagina = { url, props: { shell: { menu } } };
};

afterEach(() => {
  pagina = { url: '/', props: {} };
});

describe('ModuleTabs com áreas (Superadmin, UC-SB-16)', () => {
  const g = (area: string, key: string, href: string) => ({ area, key, label: key, href });
  const SUPER = { label: 'Super Admin', href: '/superadmin', ghosts: [
    g('Visão geral', 'Visão geral', '/superadmin'),
    g('Clientes', 'Clientes', '/superadmin/business'),
    g('Clientes', 'Pacotes', '/superadmin/packages'),
    g('Manutenção', 'Módulos', '/modulos'),
    g('Manutenção', 'Backup', '/backup'),
  ] };

  it('mostra só as abas da área da tela aberta', () => {
    comMenu('/backup', [SUPER]);
    render(<ModuleTabs modulo="Super Admin" />);
    const abas = screen.getAllByRole('tab');
    expect(abas.map((a) => a.textContent?.trim())).toEqual(['Módulos', 'Backup']);
    expect(abas.filter((a) => a.getAttribute('aria-selected') === 'true').map((a) => a.textContent?.trim())).toEqual(['Backup']);
  });

  it('área de uma tela só não mostra abas', () => {
    comMenu('/superadmin', [SUPER]);
    render(<ModuleTabs modulo="Super Admin" />);
    expect(screen.queryAllByRole('tab')).toHaveLength(0);
  });
});

describe('ModuleTabs', () => {
  it('desenha os ghosts do item, na ordem do menu, e marca a aba da rota atual', () => {
    comMenu('/repair/job-sheet', [{ label: 'Outro', ghosts: [{ key: 'x', label: 'X', href: '/x' }] }, REPAIR]);
    render(<ModuleTabs modulo="Assistência técnica" />);

    const abas = screen.getAllByRole('tab');
    expect(abas.map((a) => a.textContent?.trim())).toEqual(['Dashboard', 'OS de Reparo', 'Job Sheets']);
    expect(screen.getByRole('tab', { name: /Job Sheets/ }).getAttribute('aria-selected')).toBe('true');
    expect(screen.getByRole('tab', { name: /Dashboard/ }).getAttribute('aria-selected')).toBe('false');
    // não puxa a lista de outro módulo
    expect(screen.queryByRole('tab', { name: 'X' })).toBeNull();
  });

  it('acha o item sem diferenciar maiúscula, e aceita apelido', () => {
    comMenu('/repair/dashboard', [REPAIR]);
    render(<ModuleTabs modulo={['Repair', 'assistência TÉCNICA']} />);
    expect(screen.getAllByRole('tab')).toHaveLength(3);
  });

  it('sem item no menu, ou item sem ghosts, não renderiza nada', () => {
    comMenu('/repair/dashboard', [{ label: 'Assistência técnica', href: '/repair/dashboard' }]);
    const { container } = render(<ModuleTabs modulo="Assistência técnica" />);
    expect(container.innerHTML).toBe('');

    comMenu('/repair/dashboard', []);
    const vazio = render(<ModuleTabs modulo="Assistência técnica" />);
    expect(vazio.container.innerHTML).toBe('');
  });

  it('o primário do item só aparece quando pedido', () => {
    comMenu('/repair/dashboard', [REPAIR]);
    const sem = render(<ModuleTabs modulo="Assistência técnica" />);
    expect(sem.container.textContent).not.toContain('Nova OS');
    sem.unmount();

    render(<ModuleTabs modulo="Assistência técnica" showPrimary />);
    expect(document.body.textContent).toContain('Nova OS');
  });
});

describe('ghostAtivo', () => {
  const g = [
    { key: 'lista', label: 'Lista', href: '/oficina-auto/ordens-servico' },
    { key: 'quadro', label: 'Quadro', href: '/oficina-auto/ordens-servico/board' },
  ];
  it('vence o caminho mais longo, inclusive em sub-rota', () => {
    expect(ghostAtivo(g, '/oficina-auto/ordens-servico/board')).toBe('quadro');
    expect(ghostAtivo(g, '/oficina-auto/ordens-servico/42')).toBe('lista');
    expect(ghostAtivo(g, '/oficina-auto/ordens-servico?status=aberta')).toBe('lista');
  });
  it('controle negativo: rota de fora não marca aba, nem por prefixo de texto', () => {
    expect(ghostAtivo(g, '/oficina-auto/veiculos')).toBeUndefined();
    expect(ghostAtivo(g, '/oficina-auto/ordens-servico-antigas')).toBeUndefined();
  });
});

describe('abas que não cabem na largura (UC-CVMENU-03)', () => {
  const medidas = (tudo: number, visivel: number) => {
    vi.spyOn(Element.prototype, 'scrollWidth', 'get').mockReturnValue(tudo);
    vi.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(visivel);
  };
  afterEach(() => vi.restoreAllMocks());

  it('cabendo todas, nenhuma seta entra na barra', () => {
    medidas(800, 800);
    comMenu('/repair/repair', [REPAIR]);
    render(<ModuleTabs modulo="Assistência técnica" />);
    expect(screen.queryByRole('button', { name: /abas/ })).toBeNull();
  });

  it('não cabendo, a seta diz que há mais, corre a barra e se apaga na ponta', () => {
    medidas(1600, 1000);
    const correu = vi.fn();
    Element.prototype.scrollTo = correu as never;
    comMenu('/repair/repair', [REPAIR]);
    render(<ModuleTabs modulo="Assistência técnica" />);
    const antes = screen.getByRole('button', { name: 'Ver as abas anteriores' }) as HTMLButtonElement;
    const depois = screen.getByRole('button', { name: 'Ver mais abas' }) as HTMLButtonElement;
    expect([antes.disabled, depois.disabled]).toEqual([true, false]);
    fireEvent.click(depois);
    expect(correu).toHaveBeenLastCalledWith({ left: 700, behavior: 'smooth' });
    const barra = screen.getByRole('tablist');
    expect(barra.contains(depois)).toBe(false); // botão dentro do tablist quebraria o leitor de tela
    act(() => { barra.scrollLeft = 600; fireEvent.scroll(barra); });
    expect([antes.disabled, depois.disabled]).toEqual([false, true]);
  });
});
