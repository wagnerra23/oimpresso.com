/**
 * UC-SB-24 — o rodapé do menu mostra o plano da Jana e o anel de uso da IA no mês.
 *
 * Pedido [W] 2026-12-17 (opção A): o 144 fica no atalho da Jana; o rodapé troca o cargo pelo
 * plano e mostra um anel que enche com as respostas da IA contra a franquia do Pro.
 * Contrato: `Components/cockpit/Sidebar.casos.md`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render } from '@testing-library/react';

const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown>, fora: false }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => {
    if (pagina.fora) throw new Error('fora do Inertia');
    return { url: '/home', props: pagina.props };
  },
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() },
  Link: ({ href, children, ...rest }: { href: string; children?: React.ReactNode }) => (
    <a href={href} {...rest}>{children}</a>
  ),
}));

import { SidebarFooter } from '@/Components/cockpit/Sidebar';
import { ladoInicial } from '@/Pages/Jana/_components/unica/lado';

afterEach(() => {
  cleanup();
  pagina.fora = false;
  window.history.replaceState(null, '', '/');
});

const montar = (jana?: object, recolhido = false) => {
  pagina.props = jana ? { jana } : {};
  render(<SidebarFooter nome="Wagner Rocha" email="w@x" cargo="Admin" iniciais="WR" superadminItems={[]} recolhido={recolhido} />);
};
const linha = () => document.querySelector('.sb-user-btn .who :is(small, .sb-plano)')?.textContent;
const anel = () => document.querySelector<HTMLAnchorElement>('.sb-anel');
const cheio = () => {
  const uso = anel()!.querySelector('.sb-anel-uso')!.getAttribute('stroke-dasharray')!.split(' ').map(Number);
  return uso[0] / uso[1];
};

describe('UC-SB-24 · plano e anel de uso no rodapé', () => {
  it('UC-SB-24: com o Pro mostra "Jana Pro" no lugar do cargo e o anel com o uso do mês', () => {
    montar({ pro: true, uso: { respostas: 7, franquia: 1000 } });
    // O limite fica à vista, sem passar o mouse ([W] 2026-12-24: "Limite da ia deve ir junto no rodapé do sidebar").
    expect(linha()).toBe('Jana Pro');
    expect(document.querySelector('.sb-ia')?.textContent).toBe('IA: 7 de 1.000');
    expect(anel()?.getAttribute('aria-label')).toBe('Respostas da IA: 7 de 1.000 neste mês');
    // O title saiu: passar o mouse abre o cartão de uso, como no protótipo ([W] 2026-12-18).
    expect(anel()?.getAttribute('title')).toBeNull();
    expect(document.getElementById('sb-uso')).toBeNull();
    fireEvent.mouseEnter(anel()!);
    const cartao = document.getElementById('sb-uso')!;
    expect(cartao.getAttribute('role')).toBe('tooltip');
    expect(anel()?.getAttribute('aria-describedby')).toBe('sb-uso');
    expect(cartao.textContent).toContain('Uso da IA · Jana Pro');
    expect(cartao.textContent).toContain('1%');
    expect(cartao.textContent).toContain('7 de 1.000');
    fireEvent.keyDown(anel()!, { key: 'Escape' });
    expect(document.getElementById('sb-uso')).toBeNull();
    expect(anel()?.dataset.nivel).toBe('ok');
    expect(cheio()).toBeCloseTo(0.007, 2);
    // O anel leva ao Plano, e o Plano abre mesmo no celular.
    expect(anel()?.getAttribute('href')).toBe('/ia/unica?lado=ajustes');
  });

  it('UC-SB-24: laranja a partir de 90%, vermelho cheio quando a franquia acaba', () => {
    montar({ pro: true, uso: { respostas: 899, franquia: 1000 } });
    expect(anel()?.dataset.nivel).toBe('ok');
    cleanup();
    montar({ pro: true, uso: { respostas: 900, franquia: 1000 } });
    expect(anel()?.dataset.nivel).toBe('alto');
    cleanup();
    montar({ pro: true, uso: { respostas: 1250, franquia: 1000 } });
    expect(anel()?.dataset.nivel).toBe('esgotado');
    expect(cheio()).toBeCloseTo(1, 2);
  });

  it('UC-SB-24: no limite o anel fecha e o cartão diz que só a IA parou', () => {
    montar({ pro: true, uso: { respostas: 1000, franquia: 1000, parada: true } });
    expect(anel()?.dataset.nivel).toBe('esgotado');
    expect(anel()?.getAttribute('aria-label')).toBe('Respostas da IA: 1.000 de 1.000 neste mês, limite atingido');
    fireEvent.focus(anel()!);
    expect(document.querySelector('[data-contract="sb-uso-parada"]')?.textContent).toMatch(/^A IA parou até 1 .+ O resto do sistema funciona normalmente\.$/);
    cleanup();
    // Até a data em que a conversa também para, só as outras funções param.
    montar({ pro: true, uso: { respostas: 1000, franquia: 1000, parada: true, conversa: true } });
    fireEvent.focus(anel()!);
    expect(document.querySelector('[data-contract="sb-uso-parada"]')?.textContent).toMatch(/^As funções com IA pararam até 1 .+ A conversa com a Jana funciona normalmente\.$/);
    cleanup();
    // Parada pelo teto de gasto da plataforma: o anel fecha mesmo com resposta sobrando.
    montar({ pro: true, uso: { respostas: 40, franquia: 1000, parada: true } });
    expect(anel()?.dataset.nivel).toBe('esgotado');
    expect(cheio()).toBeCloseTo(1, 2);
    cleanup();
    montar({ pro: true, uso: { respostas: 999, franquia: 1000, parada: false } });
    fireEvent.focus(anel()!);
    expect(document.querySelector('[data-contract="sb-uso-parada"]')).toBeNull();
  });

  it('UC-SB-24: empresa sem o Pro com limite definido também vê o uso', () => {
    montar({ pro: false, uso: { respostas: 12, franquia: 100, parada: false } });
    expect(linha()).toBe('Jana');
    expect(document.querySelector('.sb-ia')?.textContent).toBe('IA: 12 de 100');
    fireEvent.focus(anel()!);
    expect(document.getElementById('sb-uso')!.textContent).toContain('Uso da IA');
    expect(document.getElementById('sb-uso')!.textContent).not.toContain('Pro');
  });

  it('UC-SB-24: no menu recolhido o anel continua, em cima do avatar', () => {
    montar({ pro: true, uso: { respostas: 7, franquia: 1000 } }, true);
    expect(anel()).not.toBeNull();
    expect(anel()!.className).not.toContain('sb--rail_&]:hidden');
    // O botão não reserva o espaço do anel, que aqui fica fora da linha.
    expect(document.querySelector<HTMLElement>('.sb-user-btn')!.style.paddingRight).toBe('');
  });

  it('UC-SB-24: sem o Pro só o nome do plano, sem anel; sem a Jana, o cargo de antes', () => {
    montar({ pro: false, uso: null });
    expect(linha()).toBe('Jana');
    expect(anel()).toBeNull();
    cleanup();
    montar();
    expect(linha()).toBe('Admin');
    expect(anel()).toBeNull();
    cleanup();
    // Fora do Inertia (como as specs do rodapé montam) o rodapé não quebra.
    pagina.fora = true;
    montar();
    expect(linha()).toBe('Admin');
  });

  it('UC-SB-24: o link do anel abre Ajustes da Jana, também numa tela estreita', () => {
    window.history.replaceState(null, '', '/ia/unica?lado=ajustes');
    const largura = window.innerWidth;
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: 375 });
    expect(ladoInicial(false)).toBe('ajustes');
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: largura });
  });
});
