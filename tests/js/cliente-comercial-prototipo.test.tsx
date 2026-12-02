// 2026-12-02 — aba Comercial da gaveta do Cliente no desenho do protótipo
// (prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdComercial): Limite · Prazo · Tabela de preço · Forma de
// pagamento primeiro, depois os campos que só a produção tem, e Mensagem/Observações no fim; a dica fica embaixo.
// O que NÃO prova: px e cores (jsdom não resolve CSS). Nada muda no que é gravado — só ordem e rótulos.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import ComercialTab from '@/Pages/Cliente/_drawer/ComercialTab';

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, contact: {} }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · aba Comercial como o protótipo', () => {
  it('UC-CIDX-33 · ordem dos campos: os do protótipo primeiro, os da produção entre eles e as observações', () => {
    const { container } = render(
      <ComercialTab contact={{ id: 1, name: 'Gráfica Teste' } as never} priceGroups={[{ id: 7, name: 'Atacado' }]} />,
    );
    const rotulos = [...container.querySelectorAll('label')].map((l) => l.textContent?.trim());
    expect(rotulos).toEqual([
      'Limite de crédito', 'Prazo padrão (dias)', 'Tabela de preço', 'Forma de pagamento preferida',
      'Tabela própria do cliente', 'Desconto no boleto pago até o vencimento', 'Sinal mínimo para liberar a produção',
      'Mensagem para a venda', 'Observações comerciais',
    ]);
  });

  it('UC-CIDX-33 · a dica fica embaixo do campo, como no protótipo', () => {
    render(<ComercialTab contact={{ id: 2, name: 'Gráfica Teste' } as never} priceGroups={[{ id: 7, name: 'Atacado' }]} />);
    expect(screen.getByText('Em reais · vazio = sem limite')).toBeTruthy();
    expect(screen.getByText('Grupo de cliente do ERP')).toBeTruthy();
    expect(screen.getByText('Aparece como alerta ao vendedor no PDV, antes de fechar a venda')).toBeTruthy();
  });

  it('UC-CIDX-33 · sem tabela cadastrada, a dica avisa no lugar de "Grupo de cliente do ERP"', () => {
    render(<ComercialTab contact={{ id: 3, name: 'Gráfica Teste' } as never} priceGroups={[]} />);
    expect(screen.getByText('Nenhuma tabela de preço cadastrada neste negócio.')).toBeTruthy();
  });
});
