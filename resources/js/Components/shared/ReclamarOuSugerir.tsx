// Botão "Reclamar ou sugerir" — presente em toda tela do AppShellV2 (ADR 0105, Voz do Cliente).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-05..UC-SHELL-08, UC-SHELL-14..UC-SHELL-17).
//
// Só o gatilho, com o número de novidades. A janela é uma só para a tela toda: ./RelatarChamado.tsx.
import { usePage } from '@inertiajs/react';
import { MessageSquareWarning } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { abrirRelatar, useNovidades } from '@/Lib/chamados';

interface PropsCompartilhadas {
  shell?: { voz_do_cliente?: boolean; voz_novidades?: number };
  [k: string]: unknown;
}

/**
 * Onde o gatilho aparece:
 * - `sidebar` (padrão): item fixo no pé da barra lateral, acima do usuário. Não cobre nada da
 *   tela — o flutuante no canto inferior direito ficava em cima das opções da venda
 *   (ROTA LIVRE, 2026-12-11). `compacto` = barra recolhida (rail): só o ícone.
 * - `flutuante`: só quando a barra lateral está escondida (modo `hidden`) — ícone pequeno no
 *   canto inferior ESQUERDO, longe dos botões de ação, que ficam à direita.
 */
export default function ReclamarOuSugerir({ variante = 'sidebar', compacto = false }: { variante?: 'flutuante' | 'sidebar'; compacto?: boolean }) {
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
  const numero = n > 0 && <Badge className="ml-auto tabular-nums" aria-hidden="true">{n}</Badge>;

  if (variante === 'flutuante') {
    return (
      <Button
        {...comum}
        variant="outline"
        size={n ? 'default' : 'icon'}
        style={{ position: 'fixed', left: 16, bottom: 16, zIndex: 40, boxShadow: 'var(--shadow-md, 0 2px 8px rgb(0 0 0 / 0.12))' }}
      >
        <MessageSquareWarning className="size-4" aria-hidden="true" />
        {numero}
      </Button>
    );
  }
  return (
    <button {...comum} className="sb-item" style={compacto ? { justifyContent: 'center', padding: 0 } : undefined}>
      <MessageSquareWarning size={15} aria-hidden="true" style={{ flex: '0 0 auto' }} />
      {!compacto && <span>Reclamar ou sugerir</span>}
      {numero}
    </button>
  );
}
