// Clique duplo e reenvio nas telas da loja. Servidor: UC-VLOJ-604 e 605 (App\Services\Loja\EnvioUnico).
import { afterEach, describe, expect, it, vi } from 'vitest';
import { enviarJson } from '@/Lib/enviarJson';

const chaves = (f: ReturnType<typeof vi.fn>) => f.mock.calls.map((c) => (c[1] as RequestInit & { headers: Record<string, string> }).headers['X-Chave-De-Envio']);
const resposta = (status: number, corpo: unknown = {}) => ({ ok: status < 300, status, json: () => Promise.resolve(corpo) });
afterEach(() => vi.unstubAllGlobals());

describe('enviarJson', () => {
  it('UC-ENVIO-01 · seis cliques seguidos fazem um envio só, e todos recebem a resposta', async () => {
    const f = vi.fn(() => Promise.resolve(resposta(200, { id: 8 })));
    vi.stubGlobal('fetch', f);
    const r = await Promise.all(Array.from({ length: 6 }, () => enviarJson<{ id: number }>('/loja/vales-presente', { valor: 50 })));
    expect(f).toHaveBeenCalledTimes(1);
    expect(r.every((x) => x.ok && x.dados.id === 8)).toBe(true);
    // Outra venda igual, depois da resposta, é outro envio com outra chave.
    await enviarJson('/loja/vales-presente', { valor: 50 });
    expect(new Set(chaves(f)).size).toBe(2);
  });

  it('UC-ENVIO-02 · se a rede caiu ou o servidor falhou, a nova tentativa leva a mesma chave; recusada, leva outra', async () => {
    const f = vi.fn().mockRejectedValueOnce(new Error('rede')).mockResolvedValueOnce(resposta(502)).mockResolvedValueOnce(resposta(422, { message: 'Sem saldo.' })).mockResolvedValueOnce(resposta(200));
    vi.stubGlobal('fetch', f);
    for (let i = 0; i < 4; i++) await enviarJson('/loja/ajustes', { linha: 3 });
    const [a, b, c, d] = chaves(f);
    expect([b, c]).toEqual([a, a]);
    expect(d).not.toBe(a);
  });
});
