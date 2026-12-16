// Saída padrão do canal — decisão [W] 2026-12-15: os avisos da empresa (aviso ao dono, convites)
// saem pelo canal marcado como saída padrão. Só um por empresa: ligar aqui desliga nos outros.
// PATCH atendimento.channels.saida_padrao.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Send } from 'lucide-react';
import { Card } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

interface Props {
  channelId: number;
  ligado: boolean;
}

export default function SaidaPadraoCard({ channelId, ligado }: Props) {
  const [salvando, setSalvando] = useState(false);

  function mudar(novo: boolean) {
    setSalvando(true);
    router.patch(
      route('atendimento.channels.saida_padrao', channelId),
      { ligado: novo },
      { preserveScroll: true, only: ['channel'], onFinish: () => setSalvando(false) },
    );
  }

  return (
    <Card className="p-4" data-testid="channel-saida-padrao">
      <Inline gap={3} align="start" justify="between">
        <Inline gap={2} align="start">
          <Send size={16} className="mt-0.5 text-muted-foreground" aria-hidden />
          <Stack gap={1}>
            <h3 className="font-semibold text-sm" id="saida-padrao-titulo">Saída padrão</h3>
            <p className="text-xs text-muted-foreground">
              Os avisos da empresa, como o aviso da Jana no WhatsApp do dono, saem por este número.
              Só um canal da empresa pode ser a saída padrão.
            </p>
          </Stack>
        </Inline>
        <Switch
          checked={ligado}
          disabled={salvando}
          onCheckedChange={(v) => mudar(v)}
          aria-labelledby="saida-padrao-titulo"
          data-testid="channel-saida-padrao-switch"
        />
      </Inline>
    </Card>
  );
}
