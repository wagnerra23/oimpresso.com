// Transcrição de áudio por canal de atendimento — decisão [W] 2026-12-11:
// "preciso por canal de atendimento. Cada cliente vai pagar pelo uso".
// Liga/desliga (PATCH atendimento.channels.transcricao) e mostra o uso do mês do canal.
import { Deferred, router } from '@inertiajs/react';
import { useState } from 'react';
import { Mic } from 'lucide-react';
import { Card } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '../../_components/useConfirmarAcao';

export interface TranscricaoUso {
  audios: number;
  segundos: number;
  sem_duracao: number;
}

interface Props {
  channelId: number;
  ligado: boolean;
  alteradoEm: string | null;
  uso?: TranscricaoUso;
}

function minutos(segundos: number): string {
  if (segundos <= 0) return '0 min';
  return `${Math.ceil(segundos / 60).toLocaleString('pt-BR')} min`;
}

export default function TranscricaoAudioCard({ channelId, ligado, alteradoEm, uso }: Props) {
  const [salvando, setSalvando] = useState(false);
  const [confirmar, dialogoConfirmacao] = useConfirmarAcao();

  async function mudar(novo: boolean) {
    if (novo) {
      const ok = await confirmar({
        titulo: 'Ligar a transcrição de áudio neste canal?',
        descricao: 'Os áudios que os clientes mandarem para este número viram texto na conversa.',
        itens: [
          'O áudio é enviado ao provedor de transcrição.',
          'Cada áudio transcrito conta no uso do canal e é cobrado.',
          'Dá para desligar a qualquer momento.',
        ],
        acao: 'Ligar transcrição',
      });
      if (!ok) return;
    }
    setSalvando(true);
    router.patch(
      route('atendimento.channels.transcricao', channelId),
      { ligado: novo },
      { preserveScroll: true, only: ['channel', 'transcricaoUso'], onFinish: () => setSalvando(false) },
    );
  }

  return (
    <Card className="p-4 space-y-3" data-testid="channel-transcricao">
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-start gap-2">
          <Mic size={16} className="mt-0.5 text-muted-foreground" aria-hidden />
          <div>
            <h3 className="font-semibold text-sm" id="transcricao-titulo">Transcrever áudios</h3>
            <p className="text-xs text-muted-foreground">
              Os áudios recebidos neste canal viram texto na conversa. O uso é cobrado por canal.
            </p>
          </div>
        </div>
        <Switch
          checked={ligado}
          disabled={salvando}
          onCheckedChange={(v) => void mudar(v)}
          aria-labelledby="transcricao-titulo"
          data-testid="channel-transcricao-switch"
        />
      </div>

      <Deferred data="transcricaoUso" fallback={<p className="text-xs text-muted-foreground">Carregando o uso…</p>}>
        <p className="text-xs border-t pt-2" data-testid="channel-transcricao-uso">
          {uso && uso.audios > 0 ? (
            <>
              Este mês: <strong>{uso.audios.toLocaleString('pt-BR')}</strong> {uso.audios === 1 ? 'áudio' : 'áudios'}
              {' · '}
              {minutos(uso.segundos)}
              {uso.sem_duracao > 0 && ` (${uso.sem_duracao} sem duração informada)`}
            </>
          ) : (
            <span className="text-muted-foreground">Nenhum áudio transcrito neste mês.</span>
          )}
        </p>
      </Deferred>

      {alteradoEm && (
        <p className="text-[11px] text-muted-foreground">
          {ligado ? 'Ligada' : 'Desligada'} em {new Date(alteradoEm).toLocaleString('pt-BR')}
        </p>
      )}
      {dialogoConfirmacao}
    </Card>
  );
}
