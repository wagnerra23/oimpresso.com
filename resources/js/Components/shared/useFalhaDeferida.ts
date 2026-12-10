// Hook de detecção da falha da carga adiada (Inertia `<Deferred>`). Mora separado do
// componente `DeferredComErro` para o Fast Refresh (react-refresh/only-export-components):
// arquivo de componente só exporta componente. A explicação completa está no topo de
// `DeferredComErro.tsx`.

import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type VisitaVista = { only?: string[]; cancelled?: boolean; interrupted?: boolean };
type EventoVisita = { detail: { visit: VisitaVista } };
type Ouvir = (nome: string, cb: (e: EventoVisita) => boolean | void) => () => void;

export interface FalhaDeferida {
  /** A visita que pediu estas props terminou e alguma não veio. */
  falhou: boolean;
  /** Pede só estas props de novo, sem o diálogo de erro do Inertia (a tela já mostra o seu). */
  tentarDeNovo: () => void;
  /** Uma nova tentativa está em voo. */
  tentando: boolean;
}

/**
 * Detecta a falha da carga adiada das `chaves`. Use direto só quando a tela precisa de um estado
 * de erro próprio; o caso comum é o `<DeferredComErro>`, que já traz o estado do DS.
 */
export function useFalhaDeferida(chaves: string[]): FalhaDeferida {
  const { props } = usePage();
  const propsRef = useRef<Record<string, unknown>>(props as Record<string, unknown>);
  propsRef.current = props as Record<string, unknown>;

  const chave = chaves.join('|');
  const chavesRef = useRef(chaves);
  chavesRef.current = chaves;

  const [falhou, setFalhou] = useState(false);
  const [tentando, setTentando] = useState(false);

  useEffect(() => {
    const pede = (visita: VisitaVista) =>
      (visita.only ?? []).some((k) => chavesRef.current.includes(k));
    const on = router.on as unknown as Ouvir | undefined;
    // Router sem `on` só existe em teste que mocka o Inertia pela metade; em produção o método
    // sempre existe. Sem ouvir eventos o componente nunca acusa falha — fica como o `<Deferred>`.
    if (typeof on !== 'function') return undefined;

    // Cargas DESTE componente em voo. Contador, não booleano: o Inertia carrega grupos adiados em
    // paralelo, e o `finish` de um não pode liberar o modal enquanto o outro ainda corre.
    let emVoo = 0;

    const tirarInicio = on('start', (e) => {
      const visita = e.detail.visit;
      if (pede(visita)) emVoo += 1;
      // Visita cheia (sem `only`) recomeça a página: a próxima carga adiada decide de novo.
      if (pede(visita) || !(visita.only && visita.only.length)) setFalhou(false);
    });
    const tirarFim = on('finish', (e) => {
      const visita = e.detail.visit;
      if (!pede(visita)) return;
      emVoo = Math.max(0, emVoo - 1);
      setTentando(false);
      // Cancelada/interrompida não é falha: quem a substituiu (ou a navegação) decide.
      if (visita.cancelled || visita.interrupted) return;
      setFalhou(chavesRef.current.some((k) => propsRef.current[k] === undefined));
    });
    // `false` cancela o evento: sem modal por cima, o componente mostra o seu estado de erro.
    const calarSeForNossa = () => (emVoo > 0 ? false : undefined);
    const tirarHttp = on('httpException', calarSeForNossa);
    const tirarRede = on('networkError', calarSeForNossa);
    return () => {
      tirarInicio();
      tirarFim();
      tirarHttp();
      tirarRede();
    };
  }, [chave]);

  // A prop chegou por outro caminho (um reload da página, polling): o erro deixa de ser verdade.
  const todasChegaram = chaves.every(
    (k) => (props as Record<string, unknown>)[k] !== undefined,
  );
  useEffect(() => {
    if (todasChegaram) setFalhou(false);
  }, [todasChegaram]);

  const tentarDeNovo = useCallback(() => {
    setTentando(true);
    setFalhou(false);
    router.reload({
      only: chavesRef.current,
      onHttpException: () => false,
      onNetworkError: () => false,
    } as never);
  }, []);

  return { falhou: falhou && !todasChegaram, tentarDeNovo, tentando };
}
