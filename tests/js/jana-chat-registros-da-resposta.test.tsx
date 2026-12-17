/** O chat da Jana lê `ligadas` (UC-JUNICA-29) e `artefato` (UC-JUNICA-63) do fim do stream. Contrato em Pages/Jana/TelaUnica.casos.md. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));
vi.mock('sonner', () => ({ toast: { error: vi.fn() } }));

import { JanaAssistantUiChat } from '@/Pages/Jana/_components/AssistantUiChat';

/** Responde ao POST do stream com estes eventos SSE. */
function stream(eventos: object[]) {
  const corpo = eventos.map((e) => `data: ${JSON.stringify(e)}\n\n`).join('');
  const bytes = new TextEncoder().encode(corpo);
  const f = vi.fn().mockImplementation(async () => {
    let lido = false;
    return {
      ok: true,
      status: 200,
      body: { getReader: () => ({ read: async () => (lido ? { done: true, value: undefined } : ((lido = true), { done: false, value: bytes })) }) },
    };
  });
  vi.stubGlobal('fetch', f);
  return f;
}

async function perguntar(texto: string) {
  const campo = screen.getByRole('textbox');
  fireEvent.change(campo, { target: { value: texto } });
  fireEvent.click(screen.getByRole('button', { name: 'Enviar' }));
}

const fim = (ligadas?: unknown) => [
  { type: 'start', user_message_id: 1 },
  { type: 'chunk', content: 'O orçamento 12 está esperando o cliente.' },
  { type: 'end', assistant_message_id: 2, chars: 10, cartoes: [], ...(ligadas === undefined ? {} : { ligadas }) },
];

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollTo ??= () => {};
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('registros da resposta no chat da Jana', () => {
  it('UC-JUNICA-29: o fim do stream traz `ligadas` e a tela recebe só os registros, sem valor nem destaque', async () => {
    const f = stream(fim([{ tipo: 'orcamento_grafica', id: 12, rotulo: 'Orçamento 12', valor: 5, destaque: 'valor' }, { tipo: 'x', id: 'y', rotulo: 'z' }]));
    const visto = vi.fn((l: { rotulo: string }[]) => <p>{l.map((r) => r.rotulo).join(',')}</p>);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto registrosDaResposta={visto} />);
    await perguntar('e o orçamento 12?');
    await screen.findByText('Orçamento 12');
    expect(f).toHaveBeenCalledWith('/ia/conversas/9/mensagens/stream', expect.anything());
    expect(visto).toHaveBeenLastCalledWith([{ tipo: 'orcamento_grafica', id: 12, rotulo: 'Orçamento 12', valor: null, destaque: null }]);
  });

  it('UC-JUNICA-29: sem `ligadas` no fim (o servidor não mandou) nada aparece', async () => {
    stream(fim());
    const visto = vi.fn(() => <p>registros</p>);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto registrosDaResposta={visto} />);
    await perguntar('e o orçamento 12?');
    await screen.findByText(/está esperando o cliente/);
    await waitFor(() => expect(screen.getByRole('button', { name: 'Enviar' })).toBeTruthy());
    expect(visto).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-31: um só pedido para abrir (`abrir: true`) abre a tela sozinho; os botões continuam', async () => {
    stream(fim([
      { tipo: 'os_grafica', id: 4, rotulo: 'OS 4', abrir: true },
      { tipo: 'cliente', id: 5, rotulo: 'Fictício' },
    ]));
    const abrir = vi.fn();
    const visto = vi.fn((l: { rotulo: string }[]) => <p>{l.map((r) => r.rotulo).join(',')}</p>);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto registrosDaResposta={visto} abrirSozinho={abrir} />);
    await perguntar('mostra a OS 4');
    await screen.findByText('OS 4,Fictício');
    expect(abrir).toHaveBeenCalledTimes(1);
    expect(abrir).toHaveBeenCalledWith({ tipo: 'os_grafica', id: 4, rotulo: 'OS 4', valor: null, destaque: null, abrir: true });
  });

  it('UC-JUNICA-31: vários candidatos (sem `abrir`) só viram botões: a Jana pergunta, a tela não escolhe', async () => {
    stream(fim([
      { tipo: 'os_grafica', id: 4, rotulo: 'OS 4' },
      { tipo: 'os_grafica', id: 9, rotulo: 'OS 4 de 2025', abrir: 'sim' },
    ]));
    const abrir = vi.fn();
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto registrosDaResposta={(l) => <p>{l.length} botões</p>} abrirSozinho={abrir} />);
    await perguntar('mostra a OS 4');
    await screen.findByText('2 botões');
    expect(abrir).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-63: o fim do stream traz `artefato` e a tela mostra o arquivo abaixo da resposta; sem ele, nada', async () => {
    stream([...fim().slice(0, 2), { type: 'end', assistant_message_id: 2, chars: 10, cartoes: [], artefato: { id: 7, titulo: 'Relatório das vendas do mês' } }]);
    const visto = vi.fn((a: { id: number; titulo: string }) => <p>arquivo {a.id}: {a.titulo}</p>);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto arquivoDaResposta={visto} />);
    await perguntar('faça um relatório das vendas do mês');
    await screen.findByText('arquivo 7: Relatório das vendas do mês');

    cleanup();
    stream([...fim().slice(0, 2), { type: 'end', assistant_message_id: 2, chars: 10, cartoes: [], artefato: null }]);
    const nada = vi.fn(() => <p>arquivo</p>);
    render(<JanaAssistantUiChat conversaId={9} mensagensIniciais={[]} compacto arquivoDaResposta={nada} />);
    await perguntar('quanto tem no caixa?');
    await screen.findByText(/está esperando o cliente/);
    await waitFor(() => expect(screen.getByRole('button', { name: 'Enviar' })).toBeTruthy());
    expect(nada).not.toHaveBeenCalled();
  });
});
