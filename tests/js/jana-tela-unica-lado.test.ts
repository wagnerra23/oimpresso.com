// UC-JUNICA-70: o endereço antigo leva à parte certa da tela única (RUNBOOK-tela-unica §8, etapa 8).
// /ia/metas chega como /ia/unica?lado=metas e abre Metas ao lado, mesmo em tela estreita e sem escolha guardada.

import { afterEach, describe, expect, it } from 'vitest';
import { ladoInicial } from '@/Pages/Jana/_components/unica/lado';

function em(busca: string, largura = 1400) {
  window.history.replaceState({}, '', `/ia/unica${busca}`);
  Object.defineProperty(window, 'innerWidth', { configurable: true, value: largura });
}

afterEach(() => {
  window.localStorage.clear();
  window.history.replaceState({}, '', '/');
});

describe('ladoInicial com ?lado= (UC-JUNICA-70)', () => {
  it('?lado=metas abre Metas para qualquer pessoa, mesmo estreita e com outra escolha guardada', () => {
    window.localStorage.setItem('oimpresso.jana.lado', 'ajustes');
    em('?lado=metas', 800);
    expect(ladoInicial(false)).toBe('metas');
    expect(ladoInicial(true)).toBe('metas');
  });

  it('?lado=tarefas só abre para o dono; ?lado=artefatos só para quem os recebe', () => {
    em('?lado=tarefas');
    expect(ladoInicial(false)).toBeNull();
    expect(ladoInicial(true)).toBe('tarefas');
    em('?lado=artefatos');
    expect(ladoInicial(true, false)).toBeNull();
    expect(ladoInicial(true, true)).toBe('artefatos');
  });

  it('valor desconhecido é ignorado e vale a escolha guardada', () => {
    window.localStorage.setItem('oimpresso.jana.lado', 'ajustes');
    em('?lado=painel');
    expect(ladoInicial(false)).toBe('ajustes');
  });
});
