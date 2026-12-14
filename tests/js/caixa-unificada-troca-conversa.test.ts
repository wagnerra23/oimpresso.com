// UC-CXU-24 · Trocar de conversa não é desfeito pela atualização automática.
//
// Defeito medido em produção 2026-12-10: recarga de fundo (polling 5s / Centrifugo) em voo
// durante a troca chegava depois e devolvia a tela à conversa anterior.

import { describe, it, expect, vi } from 'vitest';

import { criarGuardaDeTroca } from '../../Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/trocaDeConversa';

function routerFalso() {
  return { cancelAll: vi.fn() };
}

describe('UC-CXU-24 · troca de conversa x atualização automática', () => {
  it('UC-CXU-24 · ao trocar, cancela só as recargas assíncronas em voo', () => {
    const r = routerFalso();
    const g = criarGuardaDeTroca(r);
    g.iniciar();
    expect(r.cancelAll).toHaveBeenCalledTimes(1);
    expect(r.cancelAll).toHaveBeenCalledWith({ async: true, prefetch: false, sync: false });
  });

  it('UC-CXU-24 · durante a troca o polling não recarrega; depois volta', () => {
    const g = criarGuardaDeTroca(routerFalso());
    expect(g.podeRecarregar()).toBe(true);
    const n = g.iniciar();
    expect(g.podeRecarregar()).toBe(false);
    g.terminar(n);
    expect(g.podeRecarregar()).toBe(true);
  });

  it('UC-CXU-24 · troca interrompida por outra não libera o polling no meio da segunda', () => {
    const g = criarGuardaDeTroca(routerFalso());
    const primeira = g.iniciar();
    const segunda = g.iniciar();
    // O Inertia interrompe a 1ª visita e chama o onFinish dela depois que a 2ª começou.
    g.terminar(primeira);
    expect(g.podeRecarregar()).toBe(false);
    g.terminar(segunda);
    expect(g.podeRecarregar()).toBe(true);
  });
});
