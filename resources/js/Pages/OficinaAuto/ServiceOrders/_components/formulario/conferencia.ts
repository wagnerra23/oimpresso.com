// Comportamento comum da Nova OS e da edição: conferir antes de enviar e não perder o que foi digitado.
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Erros } from './tipos';

/**
 * `locais`: o que a tela já sabe que falta. Aparece só depois da primeira tentativa, e some quando a pessoa corrige.
 */
export function useConferencia({ locais, doServidor, enviando, enviar }: { locais: Erros; doServidor: Erros; enviando: boolean; enviar: () => void }) {
  const [tentativa, setTentativa] = useState(0);
  const formRef = useRef<HTMLFormElement>(null);
  const faltas = Object.fromEntries(Object.entries(locais).filter(([, v]) => v));
  const erros: Erros = tentativa > 0 ? { ...doServidor, ...faltas } : doServidor;
  const errosRef = useRef(erros);
  errosRef.current = erros;

  // Leva ao primeiro campo com problema, na ordem da tela. Só ao tentar ou ao voltar do servidor, nunca ao digitar.
  useEffect(() => {
    const alvo = [...(formRef.current?.querySelectorAll<HTMLElement>('[data-field]') ?? [])]
      .find((el) => errosRef.current[el.dataset.field ?? '']);
    if (!alvo) return;
    alvo.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
    alvo.querySelector<HTMLElement>('input,textarea,button')?.focus({ preventScroll: true });
  }, [tentativa, doServidor]);

  return {
    formRef,
    erros,
    tentar: () => {
      if (enviando) return;
      setTentativa((n) => n + 1);
      if (Object.keys(faltas).length === 0) enviar();
    },
  };
}

/** Aba, menu ou Cancelar com algo digitado: pergunta antes. `destino` é para onde a pessoa ia. */
export function useSairSemSalvar(sujo: boolean) {
  const [destino, setDestino] = useState<string | null>(null);
  const sujoRef = useRef(sujo);
  sujoRef.current = sujo;
  const liberado = useRef(false);

  useEffect(() => {
    const aoFechar = (e: BeforeUnloadEvent) => {
      if (!sujoRef.current || liberado.current) return;
      e.preventDefault();
      e.returnValue = '';
    };
    window.addEventListener('beforeunload', aoFechar);
    const remover = router.on('before', (evento) => {
      const visita = evento.detail.visit;
      if (String(visita.method).toLowerCase() !== 'get' || visita.prefetch || !sujoRef.current || liberado.current) return;
      const url = new URL(String(visita.url), window.location.origin);
      // Mesma tela: é a leitura das partes adiadas, não uma saída.
      if (url.pathname === window.location.pathname) return;
      evento.preventDefault();
      setDestino(url.pathname + url.search);
      return false;
    });
    return () => {
      window.removeEventListener('beforeunload', aoFechar);
      remover();
    };
  }, []);

  return {
    destino,
    pedirSaida: (para: string) => {
      if (sujoRef.current) setDestino(para);
      else router.visit(para);
    },
    ficar: () => setDestino(null),
    sair: () => {
      if (destino === null) return;
      liberado.current = true;
      setDestino(null);
      router.visit(destino);
    },
  };
}
