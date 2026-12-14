// Pausa geral do motor na empresa. Em pausa nada novo é sugerido e nada sai, nem o que o dono já
// aprovou: fica guardado e segue quando ele tirar a pausa.

import { router } from '@inertiajs/react';
import { Pause, Play } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';

function usePausa() {
  const [salvando, setSalvando] = useState(false);
  const mudar = (pausado: boolean) => {
    setSalvando(true);
    router.post('/forja/motor/pausa', { pausado }, { preserveScroll: true, onFinish: () => setSalvando(false) });
  };
  return { salvando, mudar };
}

export function BotaoPausar() {
  const { salvando, mudar } = usePausa();
  return (
    <Button variant="outline" size="sm" data-contract="pausar-motor" disabled={salvando} onClick={() => mudar(true)}>
      <Pause aria-hidden="true" />
      Pausar
    </Button>
  );
}

export function AvisoDePausa() {
  const { salvando, mudar } = usePausa();
  return (
    <div
      role="status"
      data-contract="motor-em-pausa"
      className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted p-3 text-sm"
    >
      <p className="min-w-0 flex-1">
        <strong className="font-medium">Em pausa.</strong> Nada sai e nada novo é sugerido. O que você aprovar fica
        guardado e segue quando você tirar a pausa.
      </p>
      <Button size="sm" disabled={salvando} onClick={() => mudar(false)}>
        <Play aria-hidden="true" />
        Tirar da pausa
      </Button>
    </div>
  );
}
