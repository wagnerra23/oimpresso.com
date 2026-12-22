// Ponto · Nova intercorrência — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-INTCRE-05 (Ponto/Intercorrencias/Create.casos.md). A data sugerida era a de amanhã, que o servidor recusa (before_or_equal:today).
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/ponto-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());

import IntercorrenciasCreate from '@/Pages/Ponto/Intercorrencias/Create';

describe('UC-INTCRE-05 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-INTCRE-05');

  it('UC-INTCRE-05 a intercorrência nasce com a data de hoje e não aceita amanhã', () => {
    render(<IntercorrenciasCreate colaboradores={[]} tipos={[]} ai_enabled={false} />);
    expect(campo('data').value).toBe(HOJE);
    expect(campo('data').max).toBe(HOJE);
  });
});
