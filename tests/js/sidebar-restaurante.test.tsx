/**
 * Sidebar — grupo RESTAURANTE ([W] 2026-12-22 · US-REST-002 · UC-SB-26).
 *
 * O item vem do DataController do Restaurante com `group: 'restaurante'` (pacote + permissão). Medido
 * no render: grupo declarado, ordem e "grupo vazio não aparece" são camadas diferentes.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: null } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import type { ShellMenuItem } from '@/Components/cockpit/shared';

const BASE: ShellMenuItem[] = [
  { label: 'Vendas', href: '/sells' },
  { label: 'Caixa', href: '/cash-register' },
];
/** Na ordem em que o módulo registra, de propósito diferente da ordem da tela. */
const RESTAURANTE: ShellMenuItem[] = [
  { label: 'Cozinha', href: '/modules/kitchen', group: 'restaurante' },
  { label: 'Pedidos', href: '/modules/orders', group: 'restaurante' },
  { label: 'Mesas', href: '/modules/tables', group: 'restaurante' },
  { label: 'Modificadores', href: '/modules/modifiers', group: 'restaurante' },
  { label: 'Reservas', href: '/bookings', group: 'restaurante' },
];

const cabecalhos = () => Array.from(document.querySelectorAll('.sb-group-h .sb-group-l')).map((el) => el.textContent?.trim());
const enderecos = () => {
  const h = Array.from(document.querySelectorAll('.sb-group-h')).find((b) => b.querySelector('.sb-group-l')?.textContent?.trim() === 'RESTAURANTE');
  return Array.from(h?.closest('.sb-group')?.querySelectorAll('a[href]') ?? []).map((a) => a.getAttribute('href'));
};

beforeEach(() => localStorage.clear());

describe('Sidebar · grupo RESTAURANTE', () => {
  it('UC-SB-26 · com o pacote, as cinco telas ficam no grupo, logo após COMERCIAL, na ordem das abas', () => {
    render(<SidebarMenu items={[...BASE, ...RESTAURANTE]} />);
    expect(cabecalhos()).toEqual(['COMERCIAL', 'RESTAURANTE', 'FINANÇAS']);
    expect(enderecos()).toEqual(['/modules/tables', '/bookings', '/modules/kitchen', '/modules/orders', '/modules/modifiers']);
  });

  it('UC-SB-26 · sem o pacote, o grupo não aparece', () => {
    render(<SidebarMenu items={BASE} />);
    expect(cabecalhos()).toEqual(['COMERCIAL', 'FINANÇAS']);
  });
});
