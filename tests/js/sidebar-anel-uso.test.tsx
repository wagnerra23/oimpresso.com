/**
 * UC-SB-24 — o rodapé do menu mostra o plano da Jana e o anel de uso da IA no mês.
 *
 * Pedido [W] 2026-12-17 (opção A): o 144 fica no atalho da Jana; o rodapé troca o cargo pelo
 * plano e mostra um anel que enche com as respostas da IA contra a franquia do Pro.
 * Compacto desde [W] 2026-12-31: uma linha com o nome, o megafone e o anel; plano e número no cartão.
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

const montar = (jana?: object,) => {
  pagina.props = jana ? { jana } : {};
  render(<SidebarFooter nome="Wagner Rocha" email="w@x" cargo="Admin" iniciais="WR" superadminItems={[]} acoes={<button type="button" className="sb-megafone" />} />);
};
/** Tudo o que o rodapé escreve ao lado do avatar. */
const linha = () => document.querySelector('.sb-user-btn .who')?.textContent;
const anel = () => document.querySelector<HTMLAnchorElement>('.sb-anel');
const cheio = () => {
  const uso = anel()!.querySelector('.sb-anel-uso')!.getAttribute('stroke-dasharray')!.split(' ').map(Number);
  return uso[0] / uso[1];
};

describe('UC-SB-24 · plano e anel de uso no rodapé', () => {
  it('UC-SB-24: com a Jana, o rodapé é só o nome, o megafone e o anel; plano e número ficam no cartão', () => {
    montar({ pro: true, uso: { respostas: 7, franquia: 1000 } });
    // [W] 2026-12-31: "pode Tirar Jana Pro e 6 de 1.000, e colocar um megafone ao lado do circulo".
    expect(linha()).toBe('Wagner Rocha');
    expect(document.querySelector('.sb-user')!.textContent).toBe('WRWagner Rocha');
    expect(anel()!.previousElementSibling?.className).toBe('sb-megafone');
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
    expect(linha()).toBe('Wagner Rocha');
    fireEvent.focus(anel()!);
    expect(document.getElementById('sb-uso')!.textContent).toContain('12 de 100');
    expect(document.getElementById('sb-uso')!.textContent).toContain('Uso da IA');
    expect(document.getElementById('sb-uso')!.textContent).not.toContain('Pro');
  });

  it('UC-SB-24: sem limite definido não há anel; sem a Jana, o cargo segue ao lado do nome', () => {
    montar({ pro: false, uso: null });
    expect(linha()).toBe('Wagner Rocha');
    expect(anel()).toBeNull();
    cleanup();
    montar();
    expect(linha()).toBe('Wagner RochaAdmin');
    expect(anel()).toBeNull();
    cleanup();
    // Fora do Inertia (como as specs do rodapé montam) o rodapé não quebra.
    pagina.fora = true;
    montar();
    expect(linha()).toBe('Wagner RochaAdmin');
  });

  it('UC-SB-24: o link do anel abre Ajustes da Jana, também numa tela estreita', () => {
    window.history.replaceState(null, '', '/ia/unica?lado=ajustes');
    const largura = window.innerWidth;
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: 375 });
    expect(ladoInicial(false)).toBe('ajustes');
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: largura });
  });
});
