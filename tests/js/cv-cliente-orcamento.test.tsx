/**
 * Calculadora da CV — cliente no orçamento (UC-CVCLI-02 · UC-CVCLI-03).
 *
 * Âncora: auditoria de uso 2026-12-06 (BRIEFING ComunicacaoVisual, lacuna B3): "a API aceita `contato_id` e
 * a tela nunca o envia"; "o botão abre wa.me sem número". O combobox de cliente é o da venda
 * (CustomerSearchAutocomplete), trocado aqui por um dublê que entrega o mesmo `onSelect`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useEffect } from 'react';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: vi.fn(), replace: vi.fn() },
  // A tela ganhou as abas do módulo (ModuleTabs lê o menu do shell); menu vazio = sem abas.
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({
  default: function Busca({ onSelect, forcedValue }: { onSelect: (c: { id: number; text: string; mobile: string }) => void; forcedValue?: { id: number; text: string; mobile: string } | null }) {
    // O campo de verdade escolhe sozinho o cliente que chega de fora.
    useEffect(() => { if (forcedValue) onSelect(forcedValue); }, [forcedValue]); // eslint-disable-line react-hooks/exhaustive-deps
    return (
      <button type="button" onClick={() => onSelect({ id: 77, text: 'Padaria Sol', mobile: '(48) 99911-2233' })}>
        escolher cliente
      </button>
    );
  },
}));
vi.mock('@/Pages/Sells/_components/QuickAddCustomerSheet', () => ({
  default: ({ open, prefillName, prefillMobile, onCreated }: { open: boolean; prefillName: string; prefillMobile: string; onCreated: (c: object) => void }) =>
    open ? <button type="button" onClick={() => onCreated({ id: 88, text: prefillName, mobile: prefillMobile })}>gravar {prefillName} {prefillMobile}</button> : null,
}));

import Index from '@/Pages/ComunicacaoVisual/Index';
import { linkWhatsApp, numeroWhatsApp } from '@/Lib/whatsapp';

const URL_LINK = 'https://oimpresso.com/orcamento-cv/' + 'b'.repeat(48);
const resposta = (status: number, corpo: unknown) => ({ ok: true, status, json: () => Promise.resolve(corpo) });

function orcamento(cliente: { id: number; nome: string; celular: string | null } | null) {
  return {
    id: 9, numero: 'ORC-2026-00009', status: 'rascunho', desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0,
    total: 120, os: null, arquivos: [], cliente,
    itens: [{ material_id: null, descricao: 'Adesivo', largura_m: 2, altura_m: 1, quantidade: 1, preco_unitario_m2: 60 }],
  };
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Calculadora CV · cliente do orçamento', () => {
  it('UC-CVCLI-02 · escolher o cliente manda o contato_id ao conferir e ao salvar', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 120, total: 120, itens: [] }))
      .mockResolvedValueOnce(resposta(201, { id: 10, numero: 'ORC-2026-00010', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'escolher cliente' }));
    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    const salvar = await screen.findByRole('button', { name: /Salvar orçamento/ });
    await waitFor(() => expect((salvar as HTMLButtonElement).disabled).toBe(false)); // fica travado até a conferência voltar
    fireEvent.click(salvar);

    await waitFor(() => expect((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.length).toBe(2));
    const chamadas = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls;
    expect(JSON.parse(chamadas[0][1].body).contato_id).toBe(77);
    expect(chamadas[1][0]).toBe('/comunicacao-visual/api/orcamentos');
    expect(JSON.parse(chamadas[1][1].body).contato_id).toBe(77);
  });

  it('UC-CVCLI-03 · com cliente de celular, "Abrir no WhatsApp" abre na conversa dele', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(201, { url: URL_LINK })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" orcamento={orcamento({ id: 77, nome: 'Padaria Sol', celular: '(48) 99911-2233' })} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Link para o cliente/ }));
    const wa = (await screen.findByRole('link', { name: /Abrir no WhatsApp/ })) as HTMLAnchorElement;

    expect(wa.href.startsWith('https://wa.me/5548999112233?text=')).toBe(true);
    expect(decodeURIComponent(wa.href)).toContain(URL_LINK);
  });

  it('UC-CVCLI-03 · controle: cliente sem celular abre sem número e a tela avisa', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(201, { url: URL_LINK })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" orcamento={orcamento({ id: 78, nome: 'Bar Lua', celular: null })} recentes={[]} />);

    expect(screen.getByText(/Bar Lua não tem celular no cadastro/)).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Link para o cliente/ }));
    const wa = (await screen.findByRole('link', { name: /Abrir no WhatsApp/ })) as HTMLAnchorElement;
    expect(wa.href.startsWith('https://wa.me/?text=')).toBe(true);
  });

  it('UC-CVCLI-03 · número do cadastro vira número do wa.me', () => {
    expect(numeroWhatsApp('(48) 99911-2233')).toBe('5548999112233');
    expect(numeroWhatsApp('48 3333-4444')).toBe('554833334444');
    expect(numeroWhatsApp('+55 48 99911-2233')).toBe('5548999112233');
    expect(numeroWhatsApp('9991-2233')).toBeNull();
    expect(numeroWhatsApp(null)).toBeNull();
    expect(linkWhatsApp(null, 'oi')).toBe('https://wa.me/?text=oi');
  });
});

describe('Calculadora CV · quem pediu pela internet', () => {
  const quem = { nome: 'Ana', telefone: '(48) 98888-7766', recado: 'Com ilhós', ja_cliente: null };
  const pedido = (x: object = {}) => ({ ...orcamento(null), quem_pediu: { ...quem, ...x } });
  const bloco = () => document.querySelector('[data-contract="quem-pediu"]');

  it('UC-CVPED-04 · mostra nome, telefone e recado, liga, chama no WhatsApp e cadastra já preenchido', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(200, { subtotal: 120, total: 120, itens: [], id: 9, numero: 'ORC-2026-00009', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" orcamento={pedido() as never} recentes={[]} />);
    expect(bloco()?.textContent).toMatch(/Ana pediu pela internet.*98888-7766.*Recado: Com ilhós/);
    expect(screen.getByRole('link', { name: 'Ligar' }).getAttribute('href')).toBe('tel:48988887766');
    expect(screen.getByRole('link', { name: 'WhatsApp' }).getAttribute('href')).toContain('https://wa.me/5548988887766?text=');
    fireEvent.click(screen.getByRole('button', { name: 'Cadastrar como cliente' }));
    fireEvent.click(screen.getByRole('button', { name: 'gravar Ana (48) 98888-7766' }));
    expect(screen.queryByRole('button', { name: 'Cadastrar como cliente' })).toBeNull(); // já tem cliente
    fireEvent.click(screen.getByRole('button', { name: /Salvar alterações/ }));
    const put = () => (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.find(([, i]) => i?.method === 'PUT');
    await waitFor(() => expect(put()).toBeTruthy());
    expect(JSON.parse(put()![1].body).contato_id).toBe(88);
  });

  it('UC-CVPED-04 · telefone que já é de um cliente: usa o cadastro que existe', () => {
    render(<Index podeCriar orcamento={pedido({ ja_cliente: { id: 5, nome: 'Padaria da Ana', celular: '48988887766' } }) as never} recentes={[]} />);
    fireEvent.click(screen.getByRole('button', { name: 'Usar o cadastro de Padaria da Ana' }));
    expect(screen.queryByRole('button', { name: /Usar o cadastro/ })).toBeNull();
    expect(screen.getByRole('button', { name: /Salvar alterações/ })).toBeTruthy();
  });

  it('UC-CVREG-17 [V0] · com regras de preço, trocar o cliente refaz a conta: ele pode ter contrato', async () => {
    globalThis.fetch = vi.fn((u: string) => Promise.resolve(resposta(200, String(u).endsWith('/calcular') ? { subtotal: 120, total: 120, itens: [] } : []))) as unknown as typeof fetch;
    const contas = () => (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.filter(([u]) => String(u).endsWith('/calcular'));
    render(<Index podeCriar orcamento={orcamento(null)} recentes={[]} regrasDePreco={{ tipos: {}, regras: [], modelos: [] }} />);
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect(contas()).toHaveLength(1));
    fireEvent.click(screen.getByRole('button', { name: 'escolher cliente' }));
    await waitFor(() => expect(contas()).toHaveLength(2), { timeout: 2000 });
    expect(JSON.parse(contas()[1]![1].body).contato_id).toBe(77);
  });
});
