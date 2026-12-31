// AcoesNoBanco.tsx — consultar e cancelar direto no banco, no detalhe da cobrança (UC-COB-26, 33 e 34)
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { RefreshCw, XCircle } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';

const MOTIVO_MIN = 5;

interface Props {
  id: number;
  /** Muda só as palavras: boleto, ou cobrança (cartão e Pix). */
  boleto: boolean;
  podeConsultar: boolean;
  podeCancelar: boolean;
  /** A situação mudou: o detalhe mostra dado velho e fecha. */
  onMudou: () => void;
}

export default function AcoesNoBanco({ id, boleto, podeConsultar, podeCancelar, onMudou }: Props) {
  const [ocupado, setOcupado] = useState<'consultar' | 'cancelar' | null>(null);
  const [cancelando, setCancelando] = useState(false);
  const [motivo, setMotivo] = useState('');

  async function pedir(acao: 'consultar' | 'cancelar', corpo: Record<string, string> = {}) {
    setOcupado(acao);
    try {
      const r = await fetch(`/financeiro/cobranca/${id}/${acao}-no-banco`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify(corpo),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        toast.error(j?.message ?? `Não foi possível falar com o banco (erro ${r.status}).`);
        return;
      }
      if (['sem_valor', 'paga_sem_baixa'].includes(j.resultado)) toast.warning(j.message);
      else toast.success(j.message);
      if (acao === 'cancelar' || j.mudou) {
        router.reload({ only: ['cobrancas', 'kpis', 'funil', 'pagamentosSemDestino'] });
        onMudou();
      }
    } catch {
      toast.error('Sem conexão. Tente de novo.');
    } finally {
      setOcupado(null);
    }
  }

  return (
    <Stack gap={2} className="border-t border-border p-3 bg-card" data-contract="cob-no-banco">
      <Inline gap={2}>
        <span className="text-xs text-muted-foreground mr-1">No banco</span>
        {podeConsultar && (
          <Button size="sm" variant="outline" disabled={ocupado !== null} onClick={() => pedir('consultar')}>
            <RefreshCw className="h-3 w-3" />{ocupado === 'consultar' ? 'Consultando…' : 'Consultar'}
          </Button>
        )}
        {podeCancelar && !cancelando && (
          <Button size="sm" variant="outline" disabled={ocupado !== null} onClick={() => setCancelando(true)}>
            <XCircle className="h-3 w-3" />{boleto ? 'Cancelar boleto' : 'Cancelar cobrança'}
          </Button>
        )}
      </Inline>
      {cancelando && (
        <Stack gap={2}>
          <Label htmlFor="motivo-cancelamento" className="text-xs">Por que cancelar? O cliente não vai mais conseguir {boleto ? 'pagar este boleto' : 'pagar por ela'}.</Label>
          <Textarea id="motivo-cancelamento" value={motivo} onChange={e => setMotivo(e.target.value)} maxLength={200} rows={2} />
          <Inline gap={2}>
            <Button size="sm" variant="destructive" disabled={ocupado !== null || motivo.trim().length < MOTIVO_MIN} onClick={() => pedir('cancelar', { motivo: motivo.trim() })}>
              {ocupado === 'cancelar' ? 'Cancelando…' : 'Confirmar cancelamento'}
            </Button>
            <Button size="sm" variant="ghost" disabled={ocupado !== null} onClick={() => { setCancelando(false); setMotivo(''); }}>Voltar</Button>
          </Inline>
        </Stack>
      )}
    </Stack>
  );
}
