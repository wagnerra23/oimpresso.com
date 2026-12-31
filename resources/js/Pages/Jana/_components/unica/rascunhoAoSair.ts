// Trocar de conversa ou fechar a aba com rascunho da Jana sem salvar pergunta antes (UC-JUNICA-34). O rascunho
// continua guardado no servidor: perguntar é só para a pessoa não sair achando que salvou.

import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { RegistroAberto } from './abas';

function csrf(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

/** Dos registros, os que têm rascunho aberto da pessoa, pelo servidor. Sem resposta: nenhum (não trava a saída). */
export async function rascunhosAbertos(registros: RegistroAberto[]): Promise<RegistroAberto[]> {
  if (registros.length === 0) return [];
  try {
    const r = await fetch('/ia/unica/rascunhos/abertos', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ registros: registros.map(({ tipo, id }) => ({ tipo, id })) }),
    });
    if (!r.ok) return [];
    const { abertos } = (await r.json()) as { abertos: { tipo: string; id: number }[] };
    return registros.filter((x) => abertos.some((a) => a.tipo === x.tipo && a.id === x.id));
  } catch {
    return [];
  }
}

export function frasePraSair(abertos: RegistroAberto[]): string {
  const nomes = abertos.map((r) => r.rotulo).join(', ');
  return `A Jana deixou ${abertos.length > 1 ? 'rascunhos' : 'um rascunho'} sem salvar em ${nomes}. `
    + 'Sair desta conversa mesmo assim? O rascunho fica guardado até você salvar ou descartar.';
}

/** A visita sai desta conversa: outra página, ou a tela única com outra conversa. Recarga parcial não sai. */
export function saiDaConversa(url: URL, conversaId: number): boolean {
  if (url.pathname !== '/ia/unica') return true;
  const pedida = url.searchParams.get('conversa');
  return pedida !== null && pedida !== String(conversaId);
}

/**
 * `ligado`: a chave da tela ao lado. Pergunta o servidor quando as abas mudam e a cada aviso da tela ao lado
 * (salvou ou descartou lá); ao sair, decide com o que soube por último.
 */
export function useRascunhoAoSair(registros: RegistroAberto[], conversaId: number, ligado: boolean) {
  const sabidos = useRef<RegistroAberto[]>([]);
  const atual = useRef({ registros, conversaId, ligado });
  atual.current = { registros, conversaId, ligado };
  const chaves = registros.map((r) => `${r.tipo}-${r.id}`).join(',');

  useEffect(() => {
    let vivo = true;
    const perguntar = () => {
      const { registros: regs, ligado: liga } = atual.current;
      if (!liga) {
        sabidos.current = [];
        return;
      }
      void rascunhosAbertos(regs).then((a) => {
        if (vivo) sabidos.current = a;
      });
    };
    perguntar();
    const daTela = (e: MessageEvent) => {
      if (e.origin === window.location.origin) perguntar();
    };
    window.addEventListener('message', daTela);
    return () => {
      vivo = false;
      window.removeEventListener('message', daTela);
    };
  }, [chaves, conversaId, ligado]);

  useEffect(() => {
    const aoFechar = (e: BeforeUnloadEvent) => {
      if (sabidos.current.length === 0) return;
      e.preventDefault();
      e.returnValue = '';
    };
    window.addEventListener('beforeunload', aoFechar);
    const remover = router.on('before', (evento) => {
      const visita = evento.detail.visit;
      if (String(visita.method).toLowerCase() !== 'get' || visita.prefetch || sabidos.current.length === 0) return;
      if (!saiDaConversa(new URL(String(visita.url), window.location.origin), atual.current.conversaId)) return;
      if (!window.confirm(frasePraSair(sabidos.current))) {
        evento.preventDefault();
        return false;
      }
      sabidos.current = [];
    });
    return () => {
      window.removeEventListener('beforeunload', aoFechar);
      remover();
    };
  }, []);
}
