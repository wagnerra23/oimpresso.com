// O divisor entre a lista de assuntos e a conversa (UC-JUNICA-93; protótipo jana-unica-page.jsx, `.sp`): arrastar
// ou as setas mudam a largura, Home e End vão aos limites e o duplo clique volta ao padrão.

import { useState, type RefObject } from 'react';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { LISTA } from './useLarguraDaLista';

export default function DivisaDaLista({ lista, largura, onMudar }: { lista: RefObject<HTMLElement | null>; largura: number; onMudar: (px: number) => void }) {
  const [puxando, setPuxando] = useState(false);
  return (
    <Inline
      gap={0}
      role="separator"
      // Separador que se move pelo teclado é widget no WAI-ARIA (padrão "window splitter") e precisa de foco.
      tabIndex={0}
      aria-orientation="vertical"
      aria-controls="jana-lista"
      aria-label="Largura da lista"
      aria-valuemin={LISTA.minima}
      aria-valuemax={LISTA.maxima}
      aria-valuenow={largura}
      title="Arraste para mudar a largura da lista. Duplo clique volta ao padrão."
      data-contract="unica-divisa-da-lista"
      className={cn('z-10 -ml-0.75 -mr-1 w-1.75 flex-none cursor-col-resize touch-none outline-none hover:bg-primary/10 focus-visible:bg-primary/10', puxando && 'bg-primary/10')}
      onPointerDown={(e) => {
        if (e.button) return;
        e.preventDefault();
        e.currentTarget.focus({ preventScroll: true });
        e.currentTarget.setPointerCapture?.(e.pointerId);
        setPuxando(true);
      }}
      onPointerMove={(e) => {
        if (puxando && lista.current) onMudar(e.clientX - lista.current.getBoundingClientRect().left);
      }}
      onLostPointerCapture={() => setPuxando(false)}
      onDoubleClick={() => onMudar(LISTA.padrao)}
      onKeyDown={(e) => {
        const alvo = ({ ArrowLeft: largura - LISTA.passo, ArrowRight: largura + LISTA.passo, Home: LISTA.minima, End: LISTA.maxima } as Record<string, number>)[e.key];
        if (alvo === undefined) return;
        e.preventDefault();
        e.stopPropagation();
        onMudar(alvo);
      }}
    />
  );
}
