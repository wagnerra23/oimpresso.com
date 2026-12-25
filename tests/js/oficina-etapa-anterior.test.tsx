// @covers-us UC-OSH-39
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useEffect, useState } from 'react';

vi.mock('@inertiajs/react', () => ({ Link: ({ children }: any) => <a>{children}</a>, usePage: () => ({ props: {} }), router: { reload: vi.fn() } }));

import ServiceOrderStageGate from '@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStageGate';

const etapa = (key: string, forward: string, label: string) => ({
  service_order_id: 1, in_pipeline: true, current_stage: { key, name: key, is_terminal: false }, forward_action: { key: forward, label, can_execute: true },
  requirements: [], satisfied: true, blocking_unmet: 0, can_override: false,
});

/** Lê as ações uma vez ao nascer, como o painel de verdade; a segunda leitura nunca volta. */
let leituras = 0;
function OutrasAcoes() {
  const [acao, setAcao] = useState<string | null>(null);
  useEffect(() => { if (leituras++ === 0) setAcao('Concluir serviço (lista antiga)'); }, []);
  return acao ? <button type="button">{acao}</button> : null;
}

afterEach(() => { cleanup(); vi.unstubAllGlobals(); leituras = 0; });

describe('UC-OSH-39 · mudou de etapa, some o botão da etapa anterior', () => {
  it('as ações da etapa anterior saem da tela antes de a leitura nova chegar', async () => {
    let concluida = false;
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (String(url).endsWith('/fsm/execute')) { concluida = true; return new Response('{}', { status: 200 }); }
      return new Response(JSON.stringify(concluida ? etapa('pronto_retirada', 'entregar', 'Entregar ao cliente') : etapa('em_execucao', 'concluir_servico', 'Concluir serviço')), { status: 200 });
    }));
    render(<ServiceOrderStageGate serviceOrderId={1} enabled outrasAcoes={() => <OutrasAcoes />} />);
    await screen.findByText('Concluir serviço (lista antiga)');
    fireEvent.click(screen.getByTestId('os-avancar-etapa'));
    await screen.findByRole('button', { name: 'Entregar ao cliente' });
    await waitFor(() => expect(screen.queryByText('Concluir serviço (lista antiga)')).toBeNull());
  });
});
