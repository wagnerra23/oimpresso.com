// Guarda da troca de conversa — a atualização automática não pode desfazer o clique.
//
// Defeito medido em produção (biz=1, 2026-12-10): o polling de 5s e o Centrifugo fazem
// `router.reload`, que no Inertia 3 é ASSÍNCRONO. A troca de conversa é um `router.get`
// para a MESMA página (só muda `?thread=`), e o Inertia só cancela recarga assíncrona em
// voo quando a visita vai para OUTRA página. Resultado: uma recarga disparada logo antes
// (ou durante) a troca chega DEPOIS e reaplica a URL e a thread antigas. Medido: clique em
// t=0, conversa nova aberta em 1296ms, devolvida à anterior em 1374ms — o atendente vê a
// tela "carregar e atualizar inteira" e clica de novo.
//
// Regra: ao trocar, cancela as recargas de fundo em voo e não dispara outras até a troca
// terminar. Só a troca MAIS RECENTE libera a guarda: uma troca interrompida por outra não
// solta o polling no meio da segunda.

export interface RouterCancelavel {
  cancelAll(opts?: { async?: boolean; prefetch?: boolean; sync?: boolean }): void;
}

export interface GuardaDeTroca {
  /** Começa uma troca e devolve o número dela (para `terminar`). */
  iniciar(): number;
  /** Encerra a troca `n`; ignora se já houve troca mais nova. */
  terminar(n: number): void;
  /** Recarga de fundo (polling/Centrifugo) só sai quando não há troca em curso. */
  podeRecarregar(): boolean;
}

export function criarGuardaDeTroca(router: RouterCancelavel): GuardaDeTroca {
  let atual = 0;
  let emCurso = false;
  return {
    iniciar() {
      atual += 1;
      emCurso = true;
      // Só as assíncronas (as recargas). A visita síncrona anterior o próprio Inertia interrompe.
      router.cancelAll({ async: true, prefetch: false, sync: false });
      return atual;
    },
    terminar(n) {
      if (n === atual) emCurso = false;
    },
    podeRecarregar() {
      return !emCurso;
    },
  };
}
