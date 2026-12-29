// Vendas — o aviso "Filtro antigo" só aparece quando o filtro terminou antes de ontem.
//
// Cobre UC-SIDX-19 (Sells/Index.casos.md). A tela lia a data final com `new Date('2026-12-19')`, que é
// meia-noite em UTC = 21h do dia 18 em Brasília: um filtro que terminou ontem já aparecia como antigo.
// Vale o dia inteiro, não só à noite. O relógio está em ./apoio/noite-em-brasilia (20/12/2026 22h).
//
// Comando: npx vitest run tests/js/sells-filtro-de-data-antigo.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';
import { HOJE, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import SellsIndex from '@/Pages/Sells/Index';

// A lista inteira demora a montar em máquina carregada.
vi.setConfig({ testTimeout: 20_000 });

/** Abre a lista com um filtro personalizado salvo, terminando em `ate`. */
function abrirComFiltroAte(ate: string) {
  localStorage.clear();
  for (const [k, v] of [['datePreset', 'custom'], ['dateFrom', '2026-12-01'], ['dateTo', ate]]) {
    localStorage.setItem(`oimpresso.sells.b98.${k}`, v!);
  }
  vi.stubGlobal('fetch', vi.fn(async (url: string) => ({
    ok: true, status: 200,
    json: async () => (String(url).includes('/sells-list-json') ? { data: [], total: 0, current_page: 1, last_page: 1, per_page: 50 } : {}),
  })));
  const props = { sellKpis: {}, permissions: { create: false, view: true } } as Parameters<typeof SellsIndex>[0];
  render(<SellsIndex {...props} />);
  // Sem o chip, o filtro salvo não foi lido e os casos abaixo não provariam nada.
  expect(document.querySelector('.vd-date-chip')).toBeTruthy();
  return { faixa: document.querySelector('.vd-date-filter-hint.stale'), chip: document.querySelector('.vd-date-chip.stale') };
}

describe('UC-SIDX-19 · aviso de filtro de data antigo', () => {
  noiteEmBrasilia('UC-SIDX-19');

  it.each([['hoje', HOJE], ['ontem', '2026-12-19']])('UC-SIDX-19 filtro que terminou %s não é antigo', (_quando, ate) => {
    const { faixa, chip } = abrirComFiltroAte(ate);
    expect(faixa).toBeNull();
    expect(chip).toBeNull();
  });

  it('UC-SIDX-19 filtro que terminou ontem não é antigo às 10h da manhã', () => {
    vi.setSystemTime(new Date('2026-12-20T10:00:00-03:00'));
    expect(abrirComFiltroAte('2026-12-19').faixa).toBeNull();
  });

  it('UC-SIDX-19 filtro que terminou anteontem é antigo e avisa', () => {
    const { faixa, chip } = abrirComFiltroAte('2026-12-18');
    expect(faixa?.textContent).toContain('Filtro antigo');
    expect(chip).toBeTruthy();
  });
});
