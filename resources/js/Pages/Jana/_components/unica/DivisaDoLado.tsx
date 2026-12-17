// A divisa arrastável entre a conversa e o painel (protótipo jana-tela-unica.html, linhas 190-195 e 732-744).
// Uma pílula no meio de uma faixa de 13 px; ao passar, ao focar ou ao puxar, ela cresce e fica na cor de
// destaque. Setas movem, Home e duplo clique voltam ao tamanho que o painel pede.

import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import type { Separador } from './useDivisa';

export default function DivisaDoLado({ separador, controla }: { separador: Separador; controla: string }) {
  const { largura: _largura, puxando, valor, ...eventos } = separador;
  return (
    <Inline
      gap={0}
      justify="center"
      wrap={false}
      role="separator"
      // Separador que se move pelo teclado é widget no WAI-ARIA (padrão "window splitter") e precisa de foco.
      tabIndex={0}
      aria-orientation="vertical"
      aria-controls={controla}
      aria-label="Ajustar a divisa entre a conversa e o painel"
      aria-valuenow={valor}
      aria-valuemin={0}
      aria-valuemax={100}
      data-contract="unica-divisa"
      data-puxando={puxando || undefined}
      className="group relative z-10 -mx-1.5 w-[13px] flex-none cursor-col-resize touch-none outline-none"
      {...eventos}
    >
      <span
        aria-hidden
        className={cn(
          'h-9 w-1 rounded bg-muted-foreground transition-[background-color,height] duration-150',
          'group-hover:h-16 group-hover:bg-primary group-focus-visible:h-16 group-focus-visible:bg-primary',
          puxando && 'h-16 bg-primary',
        )}
      />
    </Inline>
  );
}
