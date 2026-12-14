/**
 * Calculadora da CV — cliente no orçamento (UC-CVCLI-02 · UC-CVCLI-03).
 *
 * Âncora: auditoria de uso 2026-12-06 (BRIEFING ComunicacaoVisual, lacuna B3): "a API aceita `contato_id` e
 * a tela nunca o envia"; "o botão abre wa.me sem número". O combobox de cliente é o da venda
 * (CustomerSearchAutocomplete), trocado aqui por um dublê que entrega o mesmo `onSelect`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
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
  default: ({ onSelect }: { onSelect: (c: { id: number; text: string; mobile: string }) => void }) => (
    <button type="button" onClick={() => onSelect({ id: 77, text: 'Padaria Sol', mobile: '(48) 99911-2233' })}>
      escolher cliente
    </button>
  ),
}));

import Index from '@/Pages/ComunicacaoVisual/Index';
import { linkWhatsApp, numeroWhatsApp } from '@/Pages/ComunicacaoVisual/_components/whatsapp';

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
    fireEvent.click(screen.getByRole('button', { name: /Conferir no servidor/ }));
    fireEvent.click(await screen.findByRole('button', { name: /Salvar orçamento/ }));

    await waitFor(() => expect((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.length).toBe(2));
    const chamadas = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls;
    expect(JSON.parse(chamadas[0][1].body).contato_id).toBe(77);
    expect(chamadas[1][0]).toBe('/comunicacao-visual/api/orcamentos');
    expect(JSON.parse(chamadas[1][1].body).contato_id).toBe(77);
  });

  it('UC-CVCLI-03 · com cliente de celular, "Abrir no WhatsApp" abre na conversa dele', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(201, { url: URL_LINK })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" orcamento={orcamento({ id: 77, nome: 'Padaria Sol', celular: '(48) 99911-2233' })} recentes={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Enviar no WhatsApp/ }));
    const wa = (await screen.findByRole('link', { name: /Abrir no WhatsApp/ })) as HTMLAnchorElement;

    expect(wa.href.startsWith('https://wa.me/5548999112233?text=')).toBe(true);
    expect(decodeURIComponent(wa.href)).toContain(URL_LINK);
  });

  it('UC-CVCLI-03 · controle: cliente sem celular abre sem número e a tela avisa', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(201, { url: URL_LINK })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" orcamento={orcamento({ id: 78, nome: 'Bar Lua', celular: null })} recentes={[]} />);

    expect(screen.getByText(/Bar Lua não tem celular no cadastro/)).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: /Enviar no WhatsApp/ }));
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
