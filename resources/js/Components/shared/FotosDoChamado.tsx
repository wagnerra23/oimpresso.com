// Fotos de um chamado: miniatura que cresce no lugar ao clicar. Usada por quem relatou, em Chamados e na Equipe.
import { useState } from 'react';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';

export default function FotosDoChamado({ fotos }: { fotos: string[] }) {
  const [grande, setGrande] = useState<string | null>(null);
  if (!fotos.length) return null;
  return (
    <Inline gap={2} wrap>
      {fotos.map((url, i) => (
        <button
          key={url}
          type="button"
          aria-pressed={grande === url}
          onClick={() => setGrande(grande === url ? null : url)}
          className={cn(
            'overflow-hidden rounded-md border focus-visible:outline-2 focus-visible:outline-ring',
            grande === url ? 'w-full' : 'size-16',
          )}
        >
          <img src={url} alt={`Foto ${i + 1} enviada com o relato`} loading="lazy" className={grande === url ? 'w-full' : 'size-full object-cover'} />
        </button>
      ))}
    </Inline>
  );
}
