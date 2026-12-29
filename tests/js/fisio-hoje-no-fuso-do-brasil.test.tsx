// Fisio · documentos da clínica — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-FSO-06 (Fisio/Pacientes/Show). O afastamento do atestado começava amanhã.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/fisio-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());

import DocumentosDaClinica from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/DocumentosDaClinica';

describe('UC-FSO-06 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-FSO-06');

  it('UC-FSO-06 o atestado com afastamento é emitido a partir de hoje', async () => {
    const pedidos: Record<string, unknown>[] = [];
    vi.stubGlobal('open', vi.fn());
    vi.stubGlobal('fetch', vi.fn(async (_u: string, init?: RequestInit) => {
      pedidos.push(JSON.parse(String(init?.body ?? '{}')));
      return new Response(JSON.stringify({ pdf: '/x.pdf' }), { status: 201 });
    }));
    render(
      <DocumentosDaClinica
        pacienteId={9} documentos={[]} sessoes={[]} modelos={[]} podeEditar
        opcoes={{ tipos: { comparecimento: 'Comparecimento', atestado: 'Atestado' }, categorias: {}, variaveis: {} }}
      />,
    );
    fireEvent.click(screen.getByRole('radio', { name: 'Atestado' }));
    expect(campo('doc-cl-inicio-9').value).toBe(HOJE);
    fireEvent.change(campo('doc-cl-dias-9'), { target: { value: '2' } });
    fireEvent.click(screen.getByRole('button', { name: /^Emitir/ }));
    await waitFor(() => expect(pedidos).toHaveLength(1));
    expect(pedidos[0]).toMatchObject({ afastamento_dias: 2, afastamento_inicio: HOJE });
  });
});
