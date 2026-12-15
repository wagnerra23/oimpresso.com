// A moldura do que abre ao lado da conversa: título, voltar, fechar e a área que rola.

import { ChevronLeft, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';

export function Carregando() {
  return (
    <Stack gap={3} aria-busy="true" aria-label="Carregando">
      <Skeleton className="h-24 w-full" />
      <Skeleton className="h-24 w-full" />
    </Stack>
  );
}

export function MolduraDoLado({
  titulo,
  voltarPara,
  onVoltar,
  onFechar,
  children,
}: {
  titulo: string;
  voltarPara?: string;
  onVoltar?: () => void;
  onFechar: () => void;
  children: ReactNode;
}) {
  return (
    <Stack asChild gap={0} className="h-full min-h-0 bg-background">
      <aside id="jana-lado" aria-label={titulo} data-contract="unica-lado">
        <Inline justify="between" className="shrink-0 border-b border-border px-4 py-2">
          <Inline gap={1} className="min-w-0">
            {onVoltar && (
              <Button variant="ghost" size="sm" onClick={onVoltar} aria-label={voltarPara ? `Voltar para ${voltarPara}` : 'Voltar'}>
                <ChevronLeft className="h-4 w-4" aria-hidden />
              </Button>
            )}
            <h2 className="min-w-0 break-words text-sm font-semibold">{titulo}</h2>
          </Inline>
          <Button variant="ghost" size="sm" onClick={onFechar} aria-label={`Fechar ${titulo}`}>
            <X className="h-4 w-4" aria-hidden />
          </Button>
        </Inline>
        <div className="min-h-0 flex-1 overflow-y-auto px-4 py-3">{children}</div>
      </aside>
    </Stack>
  );
}
