/**
 * Sidebar · SAÚDE com Pacientes no topo e as profissões juntas em "Equipe clínica".
 *
 * Lote N1 (ADR 0462 · [W] 2026-12-02, canvas "Navegação SAÚDE — proposta"): com duas ou mais
 * profissões visíveis elas entram sob "Equipe clínica"; com uma só ela fica solta; sem nenhuma
 * o item não existe. Rótulos e rotas escritos à mão de propósito (§5 2026-06-05).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: window.location.pathname, props: { shell: { sidebar_counts: null, shortcuts: null } } }),
  router: { reload: vi.fn(), get: vi.fn() },
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import type { ShellMenuItem } from '@/Components/cockpit/shared';

const item = (label: string, href: string): ShellMenuItem => ({ label, href, group: 'saude' });
const BASE = [item('Pacientes', '/fisio/pacientes'), item('Linha de cuidado', '/linha-cuidado')];
const irPara = (path: string) => window.history.pushState({}, '', path);

beforeEach(() => localStorage.clear());
afterEach(() => irPara('/'));

describe('Sidebar · grupo SAÚDE (lote N1)', () => {
  it('Pacientes vem primeiro e as profissões entram juntas em Equipe clínica, na ordem da linha', () => {
    irPara('/');
    render(<SidebarMenu items={[...BASE, item('Psicologia', '/psicologia'), item('Fisioterapia', '/fisio'), item('Medicina', '/medicina')]} />);

    expect(screen.queryByRole('link', { name: 'Medicina' })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Fisioterapia' })).toBeNull();
    const equipe = screen.getByRole('button', { name: /Equipe clínica/ });
    const emOrdem = [
      screen.getByRole('link', { name: 'Pacientes' }),
      screen.getByRole('link', { name: 'Linha de cuidado' }),
      equipe,
    ];
    for (let i = 1; i < emOrdem.length; i++) {
      expect(emOrdem[i - 1].compareDocumentPosition(emOrdem[i]) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    }

    fireEvent.click(equipe);
    const med = screen.getByRole('link', { name: 'Medicina' });
    const fis = screen.getByRole('link', { name: 'Fisioterapia' });
    const psi = screen.getByRole('link', { name: 'Psicologia' });
    // Ordem da linha de cuidado ([W] 2026-12-02): Medicina, Fisioterapia, Psicologia, ...
    expect(med.compareDocumentPosition(fis) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(fis.compareDocumentPosition(psi) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('com uma profissão só (ex.: só a Fisioterapia), ela fica solta e Equipe clínica não aparece', () => {
    irPara('/');
    render(<SidebarMenu items={[...BASE, item('Fisioterapia', '/fisio')]} />);

    expect(screen.getByRole('link', { name: 'Fisioterapia' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Equipe clínica/ })).toBeNull();
  });

  it('sem profissão nenhuma, não existe Equipe clínica', () => {
    irPara('/');
    render(<SidebarMenu items={BASE} />);

    expect(screen.queryByText('Equipe clínica')).toBeNull();
    expect(screen.getByRole('link', { name: 'Pacientes' })).toBeTruthy();
  });

  it('Profissionais (da Linha de cuidado) vem logo abaixo dela, antes da Equipe clínica', () => {
    irPara('/');
    render(<SidebarMenu items={[...BASE, item('Medicina', '/medicina'), item('Psicologia', '/psicologia'), item('Profissionais', '/linha-cuidado/profissionais')]} />);

    const emOrdem = [
      screen.getByRole('link', { name: 'Linha de cuidado' }),
      screen.getByRole('link', { name: 'Profissionais' }),
      screen.getByRole('button', { name: /Equipe clínica/ }),
    ];
    for (let i = 1; i < emOrdem.length; i++) {
      expect(emOrdem[i - 1].compareDocumentPosition(emOrdem[i]) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    }
  });

  it('na rota de uma profissão, Equipe clínica já abre e só a profissão leva aria-current', () => {
    irPara('/medicina');
    render(<SidebarMenu items={[...BASE, item('Medicina', '/medicina'), item('Psicologia', '/psicologia')]} />);

    expect(screen.getByRole('button', { name: /Equipe clínica/ }).getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByRole('link', { name: 'Medicina' }).getAttribute('aria-current')).toBe('page');
    expect(document.querySelectorAll('[aria-current="page"]')).toHaveLength(1);
  });
});