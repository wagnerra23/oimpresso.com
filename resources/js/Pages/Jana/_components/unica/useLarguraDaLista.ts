// A largura da lista de assuntos ao lado da conversa (UC-JUNICA-93; protótipo jana-unica-page.jsx, `largLista`
// e o divisor `#sp`): 200 a 480 px, 248 de início, guardada neste navegador.

import { useState } from 'react';
import { GUARDA } from './lado';

export const LISTA = { minima: 200, padrao: 248, maxima: 480, passo: 16 };
/** Com o painel aberto, a lista só fica ao lado da conversa a partir daqui; antes, passa por cima. */
export const LARGURA_DOS_TRES = 1000;
const CHAVE = 'oimpresso.jana.lista';
const CHAVE_ABERTA = 'oimpresso.jana.lista.aberta';

const limitar = (px: number, maxima = LISTA.maxima) => Math.round(Math.max(LISTA.minima, Math.min(LISTA.maxima, maxima, px)));

/** O que cabe em `espaco` px: a conversa fica com 420 px, ou com os 360 dela e os 300 do painel. */
export function larguraQueCabe(pedida: number, espaco: number, comPainel: boolean): number {
  return limitar(pedida, espaco > 0 ? espaco - (comPainel ? 660 : 420) : undefined);
}

export function useLarguraDaLista(espaco: number, comPainel: boolean) {
  const [pedida, setPedida] = useState(() => limitar(Number(GUARDA.getItem(CHAVE)) || LISTA.padrao));
  const mudar = (px: number) => {
    const nova = limitar(px);
    setPedida(nova);
    GUARDA.setItem(CHAVE, String(nova));
  };
  return { largura: larguraQueCabe(pedida, espaco, comPainel), mudar };
}

/** Como a pessoa deixou a lista; na janela estreita ela cobre a conversa, então nasce fechada. */
export const listaAbertaDeInicio = () => typeof window !== 'undefined' && window.innerWidth > 1180 && GUARDA.getItem(CHAVE_ABERTA) === '1';
export const guardarListaAberta = (aberta: boolean) => GUARDA.setItem(CHAVE_ABERTA, aberta ? '1' : '');
