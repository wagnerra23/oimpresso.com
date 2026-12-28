// 2026-12-02 — aba Contato da gaveta do Cliente no desenho do protótipo
// (prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdContato): telefones primeiro, "Canal preferido" como
// lista logo depois, e-mails e Site por último; a dica embaixo do campo em vez de "(opcional)" no rótulo.
// O que NÃO prova: px e cores (jsdom não resolve CSS) — isso foi medido nos dois lados com getComputedStyle.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import ContatoTab from '@/Pages/Cliente/_drawer/ContatoTab';

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, contact: {} }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · aba Contato como o protótipo', () => {
  it('UC-CIDX-31 · ordem: telefones, Canal preferido, e-mails e Site', () => {
    const { container } = render(<ContatoTab contact={{ id: 1, name: 'Gráfica Teste' } as never} />);
    const rotulos = [...container.querySelectorAll('label')].map((l) => l.textContent?.trim());
    expect(rotulos).toEqual([
      'Telefone principal', 'Telefone alternativo', 'Telefone 3', 'Canal preferido', 'Cobrança por', 'Campanhas e avisos',
      'E-mail', 'E-mail comercial', 'E-mail NF-e', 'Site',
    ]);
  });

  it('UC-CIDX-31 · Canal preferido é uma lista (não mais botões) e mostra o canal gravado', () => {
    render(<ContatoTab contact={{ id: 2, name: 'Gráfica Teste', canal: 'email' } as never} />);
    expect(screen.queryAllByRole('radio')).toHaveLength(0);
    const lista = screen.getAllByRole('combobox').find((el) => el.id === 'ct-canal')!;
    expect(lista.id).toBe('ct-canal');
    expect(lista.textContent).toContain('E-mail');
  });

  it('UC-CIDX-31 · a dica fica embaixo do campo e o rótulo não leva "(opcional)"', () => {
    render(<ContatoTab contact={{ id: 3, name: 'Gráfica Teste' } as never} />);
    expect(screen.getByText('opcional · recados')).toBeTruthy();
    expect(screen.getByText('opcional · contador')).toBeTruthy();
    expect(screen.queryByText(/\(opcional/)).toBeNull();
  });

  it('UC-CIDX-47 · "Cobrança por" mostra o canal gravado; sem valor, "WhatsApp e e-mail"', () => {
    render(<ContatoTab contact={{ id: 4, name: 'Gráfica Teste', canal_cobranca: 'whatsapp' } as never} />);
    expect(document.getElementById('ct-canal-cobranca')?.textContent).toContain('Só WhatsApp');
    cleanup();
    render(<ContatoTab contact={{ id: 5, name: 'Gráfica Teste' } as never} />);
    expect(document.getElementById('ct-canal-cobranca')?.textContent).toContain('WhatsApp e e-mail');
    expect(screen.getByText('boleto, Pix e lembretes · se o WhatsApp não sair, vai o e-mail')).toBeTruthy();
  });

  it('UC-CIDX-56 · "Campanhas e avisos" mostra o que o cliente aceita receber; sem valor, tudo', () => {
    render(<ContatoTab contact={{ id: 6, name: 'Gráfica Teste', recebe: 'sem_email' } as never} />);
    const marcado = document.getElementById('ct-recebe')?.textContent;
    expect(marcado).toBeTruthy();
    cleanup();
    render(<ContatoTab contact={{ id: 7, name: 'Gráfica Teste' } as never} />);
    expect(document.getElementById('ct-recebe')?.textContent).not.toBe(marcado);
  });
});
