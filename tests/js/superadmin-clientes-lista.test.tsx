// @covers-us US-SUPER-001
/**
 * Lista única de Clientes (desenho aprovado por [W] em 2026-12-22): medido no RENDER, valores à mão.
 *
 * UC-SANEG-15 · abas com contagem; trocar de aba solta só o filtro que não existe nela.
 * UC-SANEG-16 · cada sistema mostra o seu uso; online que abriu o programa pede conferência.
 * UC-SANEG-17 · a ficha diz quantas pessoas e entra pelo suporte (menos quando o suporte não alcança).
 * UC-SANEG-18 · contrato: licença e máquinas no Office, assinatura e pacote no online.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const get = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/superadmin/business' }),
  router: { reload: vi.fn(), get: (...a: unknown[]) => get(...a), visit: (...a: unknown[]) => visit(...a), post: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, clearErrors: vi.fn(), reset: vi.fn() }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Clientes from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/Index';

const filtros = { q: '', sistema: null, uso: null, contrato: null, pacote: null, ordem: 'uso' };
const contagens = { todos: { total: 3, em_uso: 2 }, office: { total: 1, em_uso: 1 }, online: { total: 2, em_uso: 1 } };
const base = { cidade: 'Joinville', dono: 'Dono Ficticio', email: 'dono@test.local', pacote: null, ativo: true, bloqueado: false, maquinas: { total: 0, versao: null } };
const linhas = [
  { ...base, id: 11, nome: 'Grafica Ficticia', assinatura: 'Sem assinatura', sistema: 'office', uso: { em_uso: true, conferir: false, programa: 0, venda: null }, maquinas: { total: 5, versao: '2026.1.1.66' } },
  { ...base, id: 12, nome: 'Loja Ficticia', assinatura: 'Ativa', pacote: 'Essencial', sistema: 'online', uso: { em_uso: false, conferir: false, programa: null, venda: 120 } },
  { ...base, id: 13, nome: 'Trocada Ficticia', assinatura: 'Vencida', sistema: 'online', uso: { em_uso: true, conferir: true, programa: 3, venda: null } },
];
const negocios = { linhas, total: 3, pagina: 1, por_pagina: 20, ultima: 1 };
const detalhe = {
  id: 13, nome: 'Trocada Ficticia', cidade: null, dono: null, email: null, telefone: null, ativo: true, criado: null, ultima_venda: null,
  assinatura: null, uso: [], historico: [], locais: [],
  cadastro: { moeda: null, imposto_1: null, imposto_2: null, fuso: null, criado_por: null, logo: null },
  usuarios: { pode_agir: false, lista: [] }, opcoes_assinatura: { pacotes: [], gateways: [] },
  sistema: 'online', bloqueado: false, sinal: { em_uso: true, conferir: true, programa: 3, venda: null },
  maquinas: { total: 1, versao: '2026.1.1.66' }, pessoas: { tipo: 'clinica', total: 1 }, suporte: true,
};
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const Tela = Clientes as any;
const montar = (p: Record<string, unknown> = {}) => render(<Tela filtros={filtros} aberto={null} novo={false} pacotes={[]} contagens={contagens} negocios={negocios} {...p} />);
const linha = (nome: string) => within(screen.getByRole('button', { name: nome }).closest('tr') as HTMLElement);

beforeEach(() => { get.mockClear(); visit.mockClear(); });

describe('Superadmin · Clientes', () => {
  it('UC-SANEG-15 mostra as abas com contagem e o resumo da aba', () => {
    montar();
    const abas = within(screen.getByRole('navigation', { name: 'Sistema do cliente' })).getAllByRole('button').map((b) => b.textContent);
    expect(abas).toEqual(['Todos3', 'Office1', 'Online2']);
    expect(screen.getByText('2 em uso de 3 cadastrados')).toBeTruthy();
  });

  it('UC-SANEG-15 trocar para Office solta a assinatura e o pacote e guarda o filtro de uso', () => {
    montar({ filtros: { ...filtros, sistema: 'online', contrato: 'vencida', pacote: '7', uso: 'em' } });
    fireEvent.click(screen.getByRole('button', { name: /^Office/ }));
    expect(get.mock.calls[0][1]).toMatchObject({ sistema: 'office', uso: 'em', contrato: undefined, pacote: undefined });
  });

  it('UC-SANEG-16 e 18 cada linha fala do uso e do contrato do próprio sistema', () => {
    montar();
    const office = linha('Grafica Ficticia');
    expect(office.getByText('Em uso')).toBeTruthy();
    expect(office.getByText('Programa: hoje')).toBeTruthy();
    expect(office.queryByText(/Venda online/)).toBeNull();
    expect(office.getByText('Licença liberada')).toBeTruthy();
    expect(office.getByText('5 máquinas, versão 2026.1.1.66')).toBeTruthy();
    expect(office.queryByText('Sem assinatura')).toBeNull();

    const online = linha('Loja Ficticia');
    expect(online.getByText('Sem uso recente')).toBeTruthy();
    expect(online.getByText('Venda online: há 4 meses')).toBeTruthy();
    expect(online.getByText('Assinatura vigente')).toBeTruthy();
    expect(online.getByText('Pacote Essencial')).toBeTruthy();

    expect(linha('Trocada Ficticia').getByText('Conferir')).toBeTruthy();
    expect(linha('Trocada Ficticia').getByText('Assinatura vencida')).toBeTruthy();
  });

  it('UC-SANEG-17 a ficha conta as pessoas, avisa a marcação e leva ao suporte', () => {
    montar({ aberto: 13, detalhe });
    expect(screen.getByRole('note').textContent).toContain('abriu o programa do Office');
    expect(screen.getByText('1 paciente')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir licenças e máquinas' }).getAttribute('href')).toBe('/officeimpresso/licenca_computado/licencas/13');
    fireEvent.click(screen.getByRole('button', { name: 'Entrar pelo suporte' }));
    expect(visit).toHaveBeenCalledWith('/suporte/empresas/13');
  });

  it('UC-SANEG-17 sem alcance do suporte, a ficha não oferece a entrada', () => {
    montar({ aberto: 13, detalhe: { ...detalhe, suporte: false } });
    expect(screen.queryByRole('button', { name: 'Entrar pelo suporte' })).toBeNull();
  });

  it('UC-SANEG-17 "Entrar como" pede o motivo e manda junto', () => {
    const lista = [{ id: 71, nome: 'Pessoa Ficticia', username: 'pessoa', email: null, papel: 'Caixa' }];
    montar({ aberto: 13, detalhe: { ...detalhe, usuarios: { pode_agir: true, lista } } });
    fireEvent.click(screen.getByRole('button', { name: 'Entrar como' }));
    const motivo = screen.getByLabelText('Motivo') as HTMLInputElement;
    const form = motivo.form as HTMLFormElement;
    expect(form.checkValidity()).toBe(false);
    fireEvent.change(motivo, { target: { value: 'Chamado 123' } });
    expect(form.checkValidity()).toBe(true);
    expect(form.method).toBe('get');
    expect(form.getAttribute('action')).toBe('/sign-in-as-user/71');
    expect(Object.fromEntries(new FormData(form))).toEqual({ save_current: 'true', motivo: 'Chamado 123' });
  });
});
