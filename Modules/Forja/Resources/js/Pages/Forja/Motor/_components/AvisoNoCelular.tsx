// Liga e desliga o aviso diário ao dono no celular (motor fase 4): uma mensagem por dia útil,
// das 8h às 18h, quando houver decisão esperando, com um link que abre só a tela do celular.

import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

export type AvisoCelular = { empresa: boolean; sistema: boolean; horas: number };

export default function AvisoNoCelular({ aviso }: { aviso: AvisoCelular }) {
  const [salvando, setSalvando] = useState(false);
  const ligado = aviso.empresa && aviso.sistema;

  const alternar = (v: boolean) => {
    setSalvando(true);
    router.post('/forja/motor/aviso-celular', { ligado: v }, { preserveScroll: true, onFinish: () => setSalvando(false) });
  };

  return (
    <Card data-contract="aviso-celular" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Aviso no celular</CardTitle>
          <Badge variant={ligado ? 'success' : 'neutral'}>{ligado ? 'Ligado' : 'Desligado'}</Badge>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <div className="flex items-start gap-3">
          <Switch
            id="motor-aviso-celular"
            variant="cowork"
            className="mt-0.5"
            checked={aviso.empresa}
            disabled={salvando}
            onCheckedChange={(v) => alternar(v === true)}
          />
          <Label htmlFor="motor-aviso-celular" className="font-normal leading-snug">
            Me avisar no celular das cobranças para aprovar
          </Label>
        </div>
        <p className="text-xs text-muted-foreground">
          Em dia útil, das 8h às 18h, você recebe no máximo um aviso por dia, só quando houver decisão esperando. O link do
          aviso abre só a tela de aprovar, vale por {aviso.horas} horas e só funciona para você.
        </p>
        {aviso.empresa && !aviso.sistema && (
          <p className="text-xs text-muted-foreground">
            Ligado na sua empresa, mas o aviso ainda está desligado no sistema: por enquanto nada é mandado.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
