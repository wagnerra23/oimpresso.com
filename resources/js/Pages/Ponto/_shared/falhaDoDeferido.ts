// Onda F (2026-12-14) · a carga de uma prop deferida que falha vira estado de erro na tela, em vez de
// deixar o skeleton girando para sempre. Mesmo padrão da onda E da Produção
// (Modules/Producao/Resources/js/Pages/Producao/_lib/falhaDoDeferido.ts, UC-PCPNL-01); copiado e não
// importado porque um módulo não lê `_lib` de outro.
//
// O `<Deferred>` do Inertia 3.0 não tem saída de erro: com 500 ele segue no `fallback` e o Inertia abre o
// modal com a página de erro. Aqui se escuta `httpException` e `networkError` enquanto a prop não chegou;
// ao marcar a falha, o modal é cancelado e a tela mostra o erro no lugar do conteúdo. Só leitura: o
// "Tentar de novo" pede de novo as mesmas props, sem gravar nada.
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const pedeProp = (only: unknown, props: string[]) => Array.isArray(only) && props.some((p) => only.includes(p));

export function useFalhaDoDeferido(prop: string | string[], ausente: boolean) {
  const chave = Array.isArray(prop) ? prop.join(',') : prop;
  const [falhou, setFalhou] = useState(false);
  const carregando = useRef(ausente);
  carregando.current = carregando.current && ausente;

  useEffect(() => {
    // Sem barramento de eventos (mock de teste antigo, SSR) não há o que escutar: a tela segue no skeleton.
    if (typeof router.on !== 'function') return undefined;
    const falha = () => {
      if (!carregando.current) return undefined;
      carregando.current = false;
      setFalhou(true);
      return false; // cancela o modal de erro do Inertia
    };
    const tira = [
      router.on('start', (e) => {
        if (pedeProp(e.detail.visit.only, chave.split(','))) { carregando.current = true; setFalhou(false); }
      }),
      router.on('httpException', falha),
      router.on('networkError', falha),
    ];
    return () => tira.forEach((f) => f());
  }, [chave]);

  const tentarDeNovo = useCallback(() => {
    setFalhou(false);
    router.reload({ only: chave.split(',') });
  }, [chave]);

  return { falhou, tentarDeNovo };
}
