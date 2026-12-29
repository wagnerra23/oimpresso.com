// Botão "Ações" da lista de Compras: toda cor `primary` que ele pede precisa existir no tema.
// Defende: um tom numerado do primary não existe, a classe some sem erro e o botão ficava branco sobre branco.
// O que NÃO prova: o contraste na tela (tests/js/ds-contraste-botoes.test.ts cuida dos botões do DS).
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), delete: vi.fn(), reload: vi.fn() } }));

import AcoesDropdown from '@/Pages/Compras/components/AcoesDropdown';

const tema = readFileSync(resolve(process.cwd(), 'resources/css/tokens/_generated-inertia-theme.css'), 'utf8');

afterEach(cleanup);

describe('Compras · botão Ações da linha', () => {
  it('só usa cor primary que o tema define, e branco fixo não entra', () => {
    render(<AcoesDropdown compraId={98} status="recebido" onOpenDrawer={vi.fn()} />);
    const classes = screen.getByRole('button', { name: 'Ações' }).className.split(/\s+/);
    const semDefinicao = classes
      .map((c) => c.match(/(?:^|:)(?:bg|text|border|ring)-(primary(?:-[a-z0-9]+)*)(?:\/\d+)?$/)?.[1])
      .filter((cor): cor is string => !!cor && !tema.includes(`--color-${cor}:`));

    expect(semDefinicao).toEqual([]);
    expect(classes).not.toContain('text-white');
  });

  it('abre o menu e "Ver" chama a gaveta da compra', () => {
    const abrir = vi.fn();
    render(<AcoesDropdown compraId={98} status="recebido" onOpenDrawer={abrir} />);
    fireEvent.click(screen.getByRole('button', { name: 'Ações' }));
    fireEvent.click(screen.getByRole('menuitem', { name: 'Ver' }));

    expect(abrir).toHaveBeenCalledWith(98, 'resumo');
    expect(screen.queryByRole('menu')).toBeNull();
  });
});
