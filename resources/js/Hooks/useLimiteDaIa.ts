import { usePage } from '@inertiajs/react';

export type LimiteDaIa = { respostas: number; franquia: number | null; parada: boolean };

/**
 * O limite de IA da empresa na tela (US-COPI-075): a mesma conta do anel do rodapé. Use para apagar o botão da função com
 * IA quando `parada`. Quem decide de verdade é o servidor (`App\Contracts\Ia\LimiteDeIa::usar`), que responde a mensagem.
 */
export default function useLimiteDaIa(): LimiteDaIa {
  const uso = usePage<{ jana?: { uso?: { respostas: number; franquia: number; parada?: boolean } | null } }>().props.jana?.uso;
  return uso ? { respostas: uso.respostas, franquia: uso.franquia, parada: !!uso.parada } : { respostas: 0, franquia: null, parada: true };
}
