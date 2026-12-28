/**
 * Jana Pro: o clique pede, e a tela só diz "ativa" quando está ativa. Na plataforma, recusar pede motivo.
 *
 * Contrato: resources/js/Pages/Jana/Pro.casos.md (UC-PRO-08) e Assinaturas/Index.casos.md (UC-SAASS-24).
 */
import * as React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { post, apagar, visit } = vi.hoisted(() => ({ post: vi.fn(), apagar: vi.fn(), visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post, delete: apagar, visit }, useForm: () => ({}), Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>, usePage: () => ({ props: {}, url: '' }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

const { default: Pro } = await import('@/Pages/Jana/Pro');
const { Adicionais } = await import('../../Modules/Superadmin/Resources/js/Pages/superadmin/Assinaturas/Index');
const base = { plan: 'free' as const, pricing: { monthly: 1, trialDays: 14 }, proof: { bruto: 1, liquido: 1, caixa: 1 }, business: { id: 98, name: 'Empresa de teste' }, pode_pedir: true };
const sem = { situacao: 'nenhum' as const, quando: null, motivo: null };
const recado = () => screen.getByRole('status').textContent ?? '';
const ativar = () => screen.queryByRole('button', { name: /ativar jana pro/i });
beforeEach(() => { post.mockReset(); apagar.mockReset(); });
afterEach(cleanup);

describe('UC-PRO-08 · pedir a Jana Pro', () => {
  it('o administrador pede, e a tela não diz que ativou', () => {
    render(<Pro {...base} pedido={sem} />);
    fireEvent.click(ativar()!);
    expect(post).toHaveBeenCalledWith('/ia/pro/pedido', {}, expect.anything());
    expect(recado()).not.toMatch(/ativa/i);
  });

  it('com pedido em aberto, diz a data, some o botão e dá para desistir', () => {
    render(<Pro {...base} pedido={{ situacao: 'pedido', quando: '2026-12-25 13:00:00', motivo: null }} />);
    expect(recado()).toMatch(/25\/12\/2026/);
    expect(recado()).toMatch(/nada foi cobrado/i);
    expect(ativar()).toBeNull();
    fireEvent.keyDown(document, { key: 'Enter', ctrlKey: true });
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: /desistir/i }));
    expect(apagar).toHaveBeenCalledWith('/ia/pro/pedido', expect.anything());
  });

  it('ativa só quando está; recusado mostra o motivo; quem não administra não pede', () => {
    const { rerender } = render(<Pro {...base} plan="pro" pedido={{ situacao: 'ativo', quando: '2026-12-25', motivo: null }} />);
    expect(recado()).toMatch(/está ativa/i);
    expect(ativar()).toBeNull();
    rerender(<Pro {...base} pedido={{ situacao: 'recusado', quando: '2026-12-25', motivo: 'Pagamento não localizado.' }} />);
    expect(recado()).toMatch(/Pagamento não localizado/);
    expect(ativar()).not.toBeNull();
    rerender(<Pro {...base} pode_pedir={false} pedido={sem} />);
    fireEvent.click(ativar()!);
    expect(post).not.toHaveBeenCalled();
    expect(recado()).toMatch(/só o administrador/i);
  });
});

describe('UC-SAASS-24 · a plataforma decide', () => {
  const lista = [{ id: 7, empresa: 'Empresa de teste', adicional: 'Jana Pro', situacao: 'pedido' as const, quando: '2026-12-25 13:00:00', quem: 'Ana' }];
  it('liga com um clique, e recusar exige motivo', () => {
    render(<Adicionais lista={lista} />);
    fireEvent.click(screen.getByRole('button', { name: 'Ligar' }));
    expect(post).toHaveBeenCalledWith('/superadmin/adicionais/7', { acao: 'ligar', motivo: null }, expect.anything());
    post.mockReset();
    fireEvent.click(screen.getByRole('button', { name: 'Recusar' }));
    const confirmar = screen.getByRole('button', { name: 'Confirmar' });
    fireEvent.click(confirmar);
    expect(post).not.toHaveBeenCalled();
    fireEvent.change(screen.getByLabelText(/motivo/i), { target: { value: ' Sem pagamento ' } });
    fireEvent.click(confirmar);
    expect(post).toHaveBeenCalledWith('/superadmin/adicionais/7', { acao: 'recusar', motivo: 'Sem pagamento' }, expect.anything());
  });

  it('sem pedido nem adicional ligado, a seção não aparece', () => {
    const { container } = render(<Adicionais lista={[]} />);
    expect(container.textContent).toBe('');
  });
});
