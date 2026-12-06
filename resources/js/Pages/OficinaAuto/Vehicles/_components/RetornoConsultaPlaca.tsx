import type { RetornoConsultaPlaca as Retorno } from './useConsultaPlaca';

// Retorno da consulta de placa. A região `aria-live` fica SEMPRE no DOM: região que só nasce
// junto com a mensagem não é anunciada com confiança pelo leitor de tela (o resultado da busca
// ficava mudo). Enquanto não há retorno, mostra a dica do atalho.
export function RetornoConsultaPlaca({ retorno }: { retorno: Retorno | null }) {
  const cor =
    retorno?.kind === 'success'
      ? 'text-success-fg'
      : retorno?.kind === 'error'
        ? 'text-destructive'
        : 'text-muted-foreground';

  return (
    <p
      id="plate-dica"
      role="status"
      aria-live="polite"
      data-testid="consulta-placa-retorno"
      className={`text-sm mt-1 ${cor}`}
    >
      {retorno ? retorno.text : 'Enter na placa busca os dados técnicos.'}
    </p>
  );
}
