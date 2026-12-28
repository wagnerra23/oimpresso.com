// Campo de filtro dos relatórios com o rótulo do Design System em cima (fieldShell do `Input` do DS:
// 10,5 px, peso 600, caixa alta, .04em, cor --text-mute). O controle continua o do sistema
// (`cw-input`, 30 px × 12,5 px): a altura compacta é decisão do Wagner (2026-05-27) e foi mantida
// nos relatórios em 2026-12-03, mesmo o DS desenhando 34 px.
import type { ReactNode } from 'react';
import { Stack } from '@/Components/layout';

export function CampoFiltro({ rotulo, largura = 'w-52', children }: { rotulo: string; largura?: string; children: ReactNode }) {
  return (
    <Stack gap={1} className={`${largura} max-sm:w-full`}>
      <span className="text-[10.5px] font-semibold uppercase leading-none tracking-[.04em] text-[var(--text-mute)]">{rotulo}</span>
      {children}
    </Stack>
  );
}
