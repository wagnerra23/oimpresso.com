/**
 * Ficha da OS · rascunho da Jana (UC-CVOSF-09 · UC-JUNICA-34).
 *
 * A Jana preenche a etapa pela conversa; a ficha mostra o de → para e só grava no Salvar, que é o mesmo
 * POST de avançar etapa com o id do rascunho. Descartar fecha o rascunho. Vencido: só descartar.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children }: { children: unknown }) => children,
  router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual/ordens/7' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Ordem, { type RascunhoJana } from '@/Pages/ComunicacaoVisual/Ordem';

const os = {
  id: 7, numero: 'OS-2026-00007', etapa: 'producao', proximas: ['finalizando'], inicio: null,
  prazo: null, concluida_em: null, observacoes: null, cliente: null,
};
const rascunho = (vencido = false): RascunhoJana => ({
  id: 31,
  campos: [{ campo: 'etapa', rotulo: 'Etapa', de: 'producao', para: 'finalizando', de_rotulo: 'Produção', para_rotulo: 'Acabamento' }],
  motivo: 'pediu na conversa',
  vencido,
});
const ficha = (r: RascunhoJana | null, podeAvancar = true, etapa = 'producao') => (
  <Ordem
    os={{ ...os, etapa }} orcamento={null} venda={null} itens={[]} arquivos={[]} instalacoes={[]} apontamentos={[]}
    meuApontamento={null} podeAvancar={podeAvancar} rascunho={r}
  />
);
const fetchOk = () => {
  globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve({ ok: true }) }) as unknown as typeof fetch;
  return globalThis.fetch as unknown as ReturnType<typeof vi.fn>;
};

afterEach(() => {
  vi.restoreAllMocks();
  reload.mockReset();
});

describe('Ficha da OS · rascunho da Jana', () => {
  it('UC-CVOSF-09 · mostra o de → para e o Salvar manda a etapa com o id do rascunho', async () => {
    const f = fetchOk();
    render(ficha(rascunho()));

    const aviso = document.querySelector('[data-contract="rascunho-jana"]') as HTMLElement;
    expect(aviso.textContent).toContain('Etapa: Produção → Acabamento');
    expect(aviso.textContent).toContain('pediu na conversa');
    expect(f).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f.mock.calls[0][0]).toBe('/comunicacao-visual/api/os/7/etapa');
    expect(JSON.parse(f.mock.calls[0][1].body)).toEqual({ etapa: 'finalizando', rascunho: 31 });
  });

  it('UC-CVOSF-09 · Descartar fecha o rascunho pela rota da Jana e não toca a OS', async () => {
    const f = fetchOk();
    render(ficha(rascunho()));

    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(f).toHaveBeenCalledTimes(1);
    expect(f.mock.calls[0][0]).toBe('/ia/unica/rascunhos/31/descartar');
  });

  it('UC-CVOSF-09 · rascunho vencido não tem Salvar, só Descartar', () => {
    render(ficha(rascunho(true)));

    expect(screen.getByText('A OS mudou depois que a Jana preencheu')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Salvar' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Descartar' })).toBeTruthy();
  });

  it('UC-JUNICA-37 · rascunho vencido diz onde a OS está agora e pede para refazer', () => {
    render(ficha(rascunho(true), true, 'finalizando'));

    const aviso = document.querySelector('[data-contract="rascunho-jana"]') as HTMLElement;
    expect(aviso.textContent).toContain('Agora a OS está em Acabamento');
    expect(aviso.textContent).toContain('peça de novo na conversa');
  });

  it('UC-JUNICA-37 · se um colega salvou antes, o Salvar mostra o que mudou e recarrega a ficha', async () => {
    const msg = 'A OS OS-2026-00007 mudou depois que a Jana preencheu: estava em Produção e agora está em Acabamento.';
    globalThis.fetch = vi.fn().mockResolvedValue({
      ok: false, status: 409, json: () => Promise.resolve({ message: msg }),
    }) as unknown as typeof fetch;
    render(ficha(rascunho()));

    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(screen.getByText(msg)).toBeTruthy());
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('UC-JUNICA-37 · outro erro do Salvar mostra a mensagem e não recarrega', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue({
      ok: false, status: 422, json: () => Promise.resolve({ message: 'Etapa desconhecida.' }),
    }) as unknown as typeof fetch;
    render(ficha(rascunho()));

    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(screen.getByText('Etapa desconhecida.')).toBeTruthy());
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-JUNICA-38 · o que não tem volta aparece antes do Salvar; no vencido, não', () => {
    const semVolta = 'Depois de salvar, a OS não volta para Produção: a tela só avança etapa.';
    const comFrase = (vencido: boolean): RascunhoJana => ({
      ...rascunho(vencido),
      campos: [{ ...rascunho().campos[0], sem_volta: semVolta }],
    });
    const { unmount } = render(ficha(comFrase(false)));
    expect(document.querySelector('[data-contract="rascunho-sem-volta"]')?.textContent).toBe(semVolta);
    expect(screen.getByRole('button', { name: 'Salvar' })).toBeTruthy();
    unmount();

    render(ficha(comFrase(true)));
    expect(document.querySelector('[data-contract="rascunho-sem-volta"]')).toBeNull();
  });

  it('UC-JUNICA-38 · sem `sem_volta`, a ficha não inventa aviso', () => {
    render(ficha(rascunho()));
    expect(document.querySelector('[data-contract="rascunho-sem-volta"]')).toBeNull();
  });

  it('UC-CVOSF-09 · sem rascunho, a ficha não mostra o aviso', () => {
    render(ficha(null));

    expect(document.querySelector('[data-contract="rascunho-jana"]')).toBeNull();
  });
});
