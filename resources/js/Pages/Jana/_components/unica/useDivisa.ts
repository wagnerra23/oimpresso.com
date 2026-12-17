// Larguras e eventos da divisa entre a conversa e o painel (protótipo jana-tela-unica.html, linhas 732-744).

import { useEffect, useLayoutEffect, useRef, useState, type RefObject } from 'react';
import { GUARDA } from './lado';
import { chaveDaDivisa, larguraDoLado, limitarParte, parteGuardada, PASSO_DO_TECLADO, type TipoDoLado } from './divisa';

/** Descobre o que o painel mostra: com uma tela ligada (iframe) dentro dele, é tela. */
function useTipoDoLado(lado: RefObject<HTMLElement | null>, base: 'lista' | 'registro', aberto: boolean): TipoDoLado {
  const [comTela, setComTela] = useState(false);
  useEffect(() => {
    const el = lado.current;
    if (!el || base !== 'registro') {
      setComTela(false);
      return;
    }
    const olhar = () => setComTela(!!el.querySelector('iframe'));
    olhar();
    const mo = new MutationObserver(olhar);
    mo.observe(el, { childList: true, subtree: true });
    return () => mo.disconnect();
  }, [lado, base, aberto]);
  return base === 'registro' && comTela ? 'tela' : base;
}

/**
 * Largura do painel ao lado e as props da divisa.
 * `corpo` é a faixa que tem a conversa e o painel; `lado`, o painel.
 */
export function useDivisa(corpo: RefObject<HTMLElement | null>, lado: RefObject<HTMLElement | null>, base: 'lista' | 'registro', aberto: boolean) {
  const tipo = useTipoDoLado(lado, base, aberto);
  const [largura, setLargura] = useState(0);
  const [parte, setParte] = useState<number | null>(null);
  const [puxando, setPuxando] = useState(false);
  const puxou = useRef(false);

  useLayoutEffect(() => {
    const el = corpo.current;
    if (!el) return;
    setLargura(el.clientWidth);
    if (typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(([e]) => e && setLargura(e.contentRect.width));
    ro.observe(el);
    return () => ro.disconnect();
  }, [corpo, aberto]);

  // Cada tipo (tela ou o resto) traz a sua medida guardada.
  useEffect(() => {
    setParte(parteGuardada(GUARDA.getItem(chaveDaDivisa(tipo))));
  }, [tipo]);

  const guardar = (p: number | null) => {
    setParte(p);
    GUARDA.setItem(chaveDaDivisa(tipo), p === null ? '' : p.toFixed(4));
  };
  const largo = largura > 0 ? larguraDoLado(largura, tipo, parte) : undefined;
  const parteAtual = () => (largura > 0 && largo ? largo / largura : 0);

  const separador = {
    largura: largo,
    puxando,
    valor: largura > 0 && largo ? Math.round((largo / largura) * 100) : undefined,
    onPointerDown(e: React.PointerEvent<HTMLDivElement>) {
      if (e.button) return;
      e.preventDefault();
      e.currentTarget.focus({ preventScroll: true });
      e.currentTarget.setPointerCapture?.(e.pointerId);
      puxou.current = false;
      setPuxando(true);
    },
    onPointerMove(e: React.PointerEvent<HTMLDivElement>) {
      if (!puxando || !corpo.current) return;
      puxou.current = true;
      const r = corpo.current.getBoundingClientRect();
      if (r.width > 0) setParte(limitarParte((r.right - e.clientX) / r.width, r.width));
    },
    onLostPointerCapture() {
      setPuxando(false);
      if (puxou.current && parte !== null) guardar(limitarParte(parte, largura));
    },
    onDoubleClick() {
      guardar(null);
    },
    onKeyDown(e: React.KeyboardEvent<HTMLDivElement>) {
      const passo = ({ ArrowLeft: PASSO_DO_TECLADO, ArrowRight: -PASSO_DO_TECLADO } as Record<string, number>)[e.key];
      if (passo) {
        e.preventDefault();
        e.stopPropagation();
        guardar(limitarParte(parteAtual() + passo, largura));
      } else if (e.key === 'Home') {
        e.preventDefault();
        guardar(null);
      }
    },
  };
  return separador;
}

export type Separador = ReturnType<typeof useDivisa>;
