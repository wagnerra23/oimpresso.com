// Botão "Reclamar ou sugerir" — presente em toda tela do AppShellV2 (ADR 0105, Voz do Cliente).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05..UC-SHELL-08, UC-SHELL-14..UC-SHELL-17).
//
// Só o gatilho, com o número de novidades. A janela é uma só para a tela toda: ./RelatarChamado.tsx.
import { usePage } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { abrirRelatar, useNovidades } from '@/Lib/chamados';

interface PropsCompartilhadas {
  shell?: { voz_do_cliente?: boolean; voz_novidades?: number };
  [k: string]: unknown;
}

/**
 * Onde o gatilho aparece:
 * - `sidebar` (padrão): megafone no rodapé da barra lateral, ao lado do anel de uso da IA
 *   ([W] 2026-12-31). Não cobre nada da tela — o flutuante no canto inferior direito ficava em
 *   cima das opções da venda (ROTA LIVRE, 2026-12-11).
 * - `flutuante`: só quando a barra lateral está escondida (modo `hidden`) — ícone pequeno no
 *   canto inferior ESQUERDO, longe dos botões de ação, que ficam à direita.
 */
export default function ReclamarOuSugerir({ variante = 'sidebar' }: { variante?: 'flutuante' | 'sidebar' }) {
  const { props } = usePage<PropsCompartilhadas>();
  const n = useNovidades(props.shell?.voz_novidades ?? 0);
  if (!props.shell?.voz_do_cliente) return null;

  const nome = `Reclamar ou sugerir${n ? `, ${n} ${n === 1 ? 'novidade' : 'novidades'}` : ''}`;
  const comum = {
    type: 'button' as const,
    'data-contract': 'shell-reclamar',
    'data-variante': variante,
    'aria-label': nome,
    title: nome,
    onClick: () => abrirRelatar(n ? 'meus' : 'novo'),
  };
  if (variante === 'flutuante') {
    return (
      <Button
        {...comum}
        variant="outline"
        size={n ? 'default' : 'icon'}
        style={{ position: 'fixed', left: 16, bottom: 16, zIndex: 40, boxShadow: 'var(--shadow-md, 0 2px 8px rgb(0 0 0 / 0.12))' }}
      >
        <Megaphone className="size-4" aria-hidden="true" />
        {n > 0 && <Badge className="ml-auto tabular-nums" aria-hidden="true">{n}</Badge>}
      </Button>
    );
  }
  return (
    <Inline asChild justify="center" className="relative size-7 shrink-0 cursor-pointer rounded-md text-[var(--sb-text)] hover:bg-[var(--sb-hover)] hover:text-[var(--sb-text-hi)] focus-visible:outline-2 focus-visible:outline-[var(--accent)] max-md:size-11">
      <button {...comum}>
        <Megaphone size={16} aria-hidden="true" />
        {n > 0 && <Badge className="absolute -right-1 -top-1 max-md:right-1 max-md:top-1 h-3.5 min-w-3.5 px-1 text-[10px] leading-none tabular-nums" aria-hidden="true">{n}</Badge>}
      </button>
    </Inline>
  );
}
