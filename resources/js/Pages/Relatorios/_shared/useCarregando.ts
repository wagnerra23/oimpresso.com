// Estado da consulta dos relatórios: enquanto o servidor responde a um filtro ou a uma página, a tabela
// antiga fica esmaecida e marcada `aria-busy`; se a resposta falha (erro do servidor ou rede caída), a
// tela diz o que aconteceu e oferece repetir a MESMA consulta (a URL que falhou, não a anterior).
// Só observa o router do Inertia: não muda o que é pedido nem o que chega.
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

export type EstadoDaConsulta = { carregando: boolean; falhou: boolean; tentarDeNovo: () => void };

export function useCarregando(): EstadoDaConsulta {
  const [carregando, setCarregando] = useState(false);
  const [falhou, setFalhou] = useState(false);
  const ultimaUrl = useRef<string | null>(null);

  useEffect(() => {
    // Sem o router de verdade (render isolado em teste), não há o que observar.
    if (typeof router.on !== 'function') return undefined;
    const desligar = [
      router.on('start', (e) => {
        ultimaUrl.current = e.detail.visit.url.href;
        setFalhou(false);
        setCarregando(true);
      }),
      router.on('finish', () => setCarregando(false)),
      router.on('httpException', () => setFalhou(true)),
      router.on('networkError', () => setFalhou(true)),
    ];
    return () => desligar.forEach((d) => d());
  }, []);

  const tentarDeNovo = useCallback(() => {
    if (ultimaUrl.current) router.get(ultimaUrl.current, {}, { preserveState: true, preserveScroll: true, replace: true });
    else router.reload();
  }, []);

  return { carregando, falhou, tentarDeNovo };
}

/** Classe do contêiner da tabela durante a consulta: esmaece sem esconder (os números antigos seguem legíveis). */
export function classeCarregando(carregando: boolean): string {
  return carregando ? 'opacity-60 transition-opacity' : 'transition-opacity';
}
