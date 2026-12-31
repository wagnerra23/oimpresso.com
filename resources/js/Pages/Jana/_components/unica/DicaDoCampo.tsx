import type { MouseEvent } from 'react';
import { Inline } from '@/Components/layout';
import { ID_DA_DICA } from './useDicaDoCampo';

/** O botão "Tab" ao lado da dica. Fora da ordem do Tab: a tecla já faz o mesmo. */
export function BotaoDaDica({ dica, onUsar }: { dica: string; onUsar: (e: MouseEvent<HTMLButtonElement>) => void }) {
  return (
    <>
      <Inline
        asChild
        gap={0}
        justify="center"
        className="mr-1 h-6 shrink-0 rounded-md border border-border px-2 text-[length:var(--fs-3)] text-muted-foreground transition hover:bg-muted hover:text-foreground focus:outline-none focus:ring-2 focus:ring-ring [@media(pointer:coarse),(max-width:600px)]:h-10 [@media(pointer:coarse),(max-width:600px)]:px-2.5 [@media(pointer:coarse),(max-width:600px)]:text-[length:var(--fs-4)]"
      >
        <button type="button" tabIndex={-1} onClick={onUsar} aria-label={`Usar a sugestão: ${dica}`} title="Usar a sugestão" data-jana-dica>
          <span className="[@media(pointer:coarse),(max-width:600px)]:hidden">Tab</span>
          <span className="hidden [@media(pointer:coarse),(max-width:600px)]:inline">Usar</span>
        </button>
      </Inline>
      <span id={ID_DA_DICA} className="sr-only">{`Sugestão: ${dica} Aperte Tab para usar.`}</span>
    </>
  );
}
