// Vendas · botão ⋮ das ações da linha — um só desenho nas listas do módulo.
//
// Reportado em 2026-12-11: na Lista de POS o ⋮ não tinha borda, em Todas as vendas tinha. Medido no
// código: eram 4 versões (Todas as vendas 22px com borda · Rascunhos 28px com borda · POS 36px sem
// borda · Remessas 36px sem borda e com o ⋯ deitado). Decisão [L] 2026-12-11: o de Todas as vendas
// (`.vd-row-act`, do protótipo) — agora `BotaoAcoesLinha` nas listas feitas em Tailwind.

import { createRef } from 'react';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import BotaoAcoesLinha from '@/Pages/Sells/_components/BotaoAcoesLinha';

const raiz = resolve(__dirname, '../..');
const ler = (p: string) => readFileSync(resolve(raiz, p), 'utf8');

describe('Vendas · botão ⋮ das ações da linha', () => {
  it('tem a anatomia do `.vd-row-act` de Todas as vendas: 22px, borda, raio 4px', () => {
    const ref = createRef<HTMLButtonElement>();
    render(<BotaoAcoesLinha ref={ref} aria-label="Ações da venda V-1" />);
    const botao = screen.getByRole('button', { name: 'Ações da venda V-1' });

    expect(ref.current).toBe(botao); // o DropdownMenuTrigger asChild precisa da ref
    expect(botao.getAttribute('type')).toBe('button');
    expect(botao.className).toContain('size-[22px]');
    expect(botao.className).toContain('border-[var(--border)]');
    expect(botao.className).toContain('rounded-[4px]');
    expect(botao.querySelector('svg.lucide-ellipsis-vertical, svg.lucide-more-vertical')).not.toBeNull();
  });

  it.each([
    ['Lista de POS', 'resources/js/Pages/Sells/Pos/Index.tsx'],
    ['Remessas', 'resources/js/Pages/Sells/Shipments/Index.tsx'],
    ['Rascunhos', 'resources/js/Pages/Sells/Drafts.tsx'],
  ])('%s usa o BotaoAcoesLinha, não um botão ⋮ próprio', (_tela, arquivo) => {
    const fonte = ler(arquivo);
    expect(fonte).toContain('<BotaoAcoesLinha');
    expect(fonte).not.toMatch(/MoreVertical|MoreHorizontal|EllipsisVertical|Ellipsis\b/);
  });
});
