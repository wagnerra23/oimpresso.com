import { afterEach, describe, expect, it, vi } from 'vitest';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

describe('UC-FUNI-23 · chave de envio da baixa', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('é um UUID e muda a cada chamada', () => {
    const [a, b] = [novaChaveDeEnvio(), novaChaveDeEnvio()];
    expect(a).toMatch(UUID_V4);
    expect(a).not.toBe(b);
  });

  it('sem randomUUID (página http) segue dando um UUID válido', () => {
    const real = globalThis.crypto;
    vi.stubGlobal('crypto', { getRandomValues: real.getRandomValues.bind(real) });
    expect(novaChaveDeEnvio()).toMatch(UUID_V4);
  });
});
