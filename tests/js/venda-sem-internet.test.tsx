/** Vender sem internet: a fila guarda, reenvia com a mesma chave e mostra o que falhou. Servidor: VendaSemInternetTest.php (UC-VLOJ-368 a 371). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import ConsentBanner from '@/Components/shared/ConsentBanner';
import FilaSemInternet from '@/Pages/Sells/_components/FilaSemInternet';
import { buscarNoNavegador, chaveDaFila, enviarFila, guardarPecas, guardarVenda, impedimento, lerFila, temInternet } from '@/Pages/Sells/_components/semInternet';

vi.mock('@inertiajs/react', async (o) => ({ ...(await o<object>()), usePage: () => ({ props: { consent: { analytics: false, marketing: false, needs_banner: true } } }) }));

const chave = chaveDaFila(98, 7);
const paga = { status: 'final', final_total: 100, payment: [{ method: 'cash', amount: 100 }], sell_document: 'arquivo' };
const venda = (uuid: string) => ({ uuid, vendidaEm: '2026-12-24T14:00:00.000Z', payload: paga, cliente: 'Consumidor', total: 100, pecas: 1 });
const online = (v: boolean) => Object.defineProperty(navigator, 'onLine', { configurable: true, value: v });
const json = (corpo: unknown, ok = true) => ({ ok, json: () => Promise.resolve(corpo) });
let rede: ReturnType<typeof vi.fn>;

beforeEach(() => { localStorage.clear(); online(true); rede = vi.fn(); vi.stubGlobal('fetch', rede); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Venda sem internet', () => {
  it('UC-V2OFF-01 · guarda sem o anexo, reenvia com a mesma chave e só tira da fila o que o servidor confirmou', async () => {
    guardarVenda(chave, venda('a')); guardarVenda(chave, venda('a')); guardarVenda(chave, venda('b'));
    expect(lerFila(chave).map((v) => [v.uuid, 'sell_document' in v.payload])).toEqual([['a', false], ['b', false]]);
    rede.mockImplementation((url: string, o?: { body: string }) => Promise.resolve(url === '/pos'
      ? json(JSON.parse(o!.body).offline_uuid === 'a' ? { success: 1, duplicada: true } : { success: 0, msg: 'Estoque insuficiente' }) : json({ token: 't1' })));
    expect(await enviarFila(chave)).toEqual({ enviadas: 1, falharam: 1 });
    expect(lerFila(chave).map((v) => [v.uuid, v.erro])).toEqual([['b', 'Estoque insuficiente']]);
    expect(rede.mock.calls[1]![1].headers['X-CSRF-TOKEN']).toBe('t1');
    // A que falhou espera a pessoa: o envio automático não insiste nela.
    expect(await enviarFila(chave)).toEqual({ enviadas: 0, falharam: 0 });
  });

  it('UC-V2OFF-02 · a rede cai no meio do envio: nada se perde; wi-fi sem internet conta como sem internet', async () => {
    guardarVenda(chave, venda('a'));
    rede.mockResolvedValueOnce(json({ token: 't' })).mockRejectedValue(new TypeError('rede'));
    expect(await enviarFila(chave)).toEqual({ enviadas: 0, falharam: 0 });
    expect(lerFila(chave)).toHaveLength(1);
    expect((await temInternet()).ok).toBe(false);
    rede.mockResolvedValue(json({ message: 'Unauthenticated.' }, false));
    await enviarFila(chave);
    expect(lerFila(chave)[0]!.erro).toContain('sessão terminou');
  });

  it('UC-V2OFF-03 · fiado, vale, crédito, cupom e parcelas pedem internet', () => {
    expect(impedimento(paga)).toBeNull();
    expect(impedimento({ ...paga, status: 'draft' })).toContain('não orçamento');
    expect(impedimento({ ...paga, payment: [{ method: 'cash', amount: 60 }] })).toContain('fiado');
    expect(impedimento({ ...paga, payment: [{ method: 'advance', amount: 100 }] })).toContain('crédito');
    expect(impedimento({ ...paga, vales_presente: [{}] })).toContain('Vale-presente');
    expect(impedimento({ ...paga, cupom_codigo: 'X' })).toContain('Cupom');
    expect(impedimento({ ...paga, parcelas_plano: [{}] })).toContain('parcelas');
  });

  it('UC-V2OFF-04 · as peças guardadas são achadas por nome sem acento, tamanho e código', async () => {
    rede.mockResolvedValue(json([{ name: 'Calça Jeans', variation: 'M', sub_sku: 'CJ-M' }, { name: 'Blusa', variation: 'M', sub_sku: 'BL-M' }]));
    await guardarPecas(98, 1, null);
    expect(buscarNoNavegador<{ sub_sku: string }>(1, null, 'calca m')!.map((p) => p.sub_sku)).toEqual(['CJ-M']);
    expect(buscarNoNavegador<{ sub_sku: string }>(1, null, 'bl-m')).toHaveLength(1);
    expect(buscarNoNavegador(2, null, 'blusa')).toBeNull();
  });

  it('UC-V2OFF-05 · caiu: avisa; voltou: envia sozinho; o que falhou mostra o motivo e só sai com confirmação', async () => {
    guardarVenda(chave, venda('a'));
    online(false);
    render(<FilaSemInternet empresa={98} pessoa={7} versao={0} />);
    expect(screen.getByRole('alert').textContent).toContain('Sem internet');
    expect(screen.getByText(/1 venda esperando para enviar/)).toBeTruthy();
    online(true);
    rede.mockImplementation((url: string) => Promise.resolve(url === '/pos' ? json({ success: 0, msg: 'Estoque insuficiente' }) : json({ token: 't' })));
    act(() => { window.dispatchEvent(new Event('online')); });
    await waitFor(() => expect(screen.getByText('Estoque insuficiente')).toBeTruthy());
    fireEvent.click(screen.getByText('Tirar da fila'));
    expect(lerFila(chave)).toHaveLength(1);
    fireEvent.click(screen.getByText('Já lancei à mão, apagar'));
    expect(lerFila(chave)).toHaveLength(0);
  });

  it('UC-V2OFF-06 · [T0] a fila da Ana com a Bia na sessão não sai: avisa quem precisa entrar e, com a Ana de volta, sai sozinha', async () => {
    guardarVenda(chave, venda('a')); guardarVenda(chave, venda('b'));
    const sessao = (empresa: number, pessoa: number) => rede.mockImplementation((url: string) => Promise.resolve(url === '/pos' ? json({ success: 1 }) : json({ token: 't', empresa, pessoa })));
    for (const [empresa, pessoa] of [[98, 8], [99, 7]] as const) {
      sessao(empresa, pessoa);
      expect(await enviarFila(chave)).toEqual({ enviadas: 0, falharam: 0, deOutro: true });
      expect(lerFila(chave).map((v) => v.erro)).toEqual([null, null]);
      expect(rede.mock.calls.some((c) => c[0] === '/pos')).toBe(false);
    }
    render(<FilaSemInternet empresa={98} pessoa={7} versao={0} />);
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('Outra pessoa entrou no sistema neste computador'));
    sessao(98, 7);
    act(() => { window.dispatchEvent(new Event('online')); });
    await waitFor(() => expect(lerFila(chave)).toHaveLength(0));
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('UC-V2OFF-07 · tela aberta da cópia: o aviso de cookies não cobre "Salvar venda", e volta com a página do servidor', () => {
    const { rerender } = render(<ConsentBanner />);
    expect(screen.queryByRole('region', { name: 'Aviso de cookies' })).not.toBeNull();
    document.head.insertAdjacentHTML('afterbegin', '<meta name="oimpresso-copia" content="1">');
    rerender(<ConsentBanner />);
    expect(screen.queryByRole('region', { name: 'Aviso de cookies' })).toBeNull();
    expect(document.body.style.paddingBottom).toBe('');
    document.querySelector('meta[name="oimpresso-copia"]')!.remove();
    rerender(<ConsentBanner />);
    expect(screen.queryByRole('region', { name: 'Aviso de cookies' })).not.toBeNull();
  });
});
