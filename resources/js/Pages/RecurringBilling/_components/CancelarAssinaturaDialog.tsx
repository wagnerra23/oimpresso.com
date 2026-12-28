// UC-RBSUB-24 — cancelar a assinatura decidindo o que fazer com a fatura que já saiu e ainda vai vencer.
// Substitui o `window.prompt`, que só aceitava o motivo digitado igual à lista e não falava das faturas.
// Molde: `CancelDialog` de Faturas/Index.tsx (AlertDialog do DS: foco preso, Esc fecha, foco volta ao botão).

import { useEffect, useState } from 'react';
import { XCircle } from 'lucide-react';
import { router } from '@inertiajs/react';
import {
  AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { chamar, centavosEmReais } from './contrato';

/** Os mesmos valores aceitos por `CancelSubscriptionRequest`. */
export const MOTIVOS_DE_CANCELAMENTO = [
  ['preço', 'Preço'],
  ['loja fechou', 'A empresa fechou'],
  ['inadimplência', 'Não pagou'],
  ['trocou fornecedor', 'Trocou de fornecedor'],
  ['serviço insatisfatório', 'Serviço não atendeu'],
  ['outro', 'Outro'],
] as const;

const MULTA = [
  ['cobrar', 'Cobrar a multa', 'Sai uma fatura com vencimento em dez dias.'],
  ['dispensar', 'Dispensar', 'Fica anotado no histórico quem dispensou.'],
] as const;

const FATURAS = [
  ['cancelar', 'Cancelar as que ainda vão vencer', 'Boleto e Pix deixam de valer e a conta a receber é cancelada.'],
  ['manter', 'Manter em cobrança', 'O cliente ainda recebe e deve essas faturas.'],
] as const;

export default function CancelarAssinaturaDialog({ subId, cliente, motivoInicial, origem, onClose }: {
  subId: number;
  cliente: string;
  motivoInicial: string;
  origem: HTMLElement | null;
  onClose: () => void;
}) {
  const [motivo, setMotivo] = useState(motivoInicial);
  const [faturas, setFaturas] = useState<'cancelar' | 'manter'>('cancelar');
  const [busy, setBusy] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [multa, setMulta] = useState(0);
  const [decisao, setDecisao] = useState<'cobrar' | 'dispensar' | null>(null);

  // Sair antes da fidelidade custa: quem cancela vê quanto e decide. Se a consulta falhar, o servidor barra e diz o valor.
  useEffect(() => {
    void chamar<{ funcoes?: Record<string, boolean>; multa_fidelidade?: number }>(`${subId}/contrato`).then((r) => {
      if (r.ok && r.dados?.funcoes?.vigencia) setMulta(r.dados.multa_fidelidade ?? 0);
    });
  }, [subId]);

  function confirmar() {
    setBusy(true);
    setErro(null);
    router.post(`/recurring-billing/${subId}/cancelar`, { churn_reason: motivo, faturas_a_vencer: faturas, ...(decisao ? { multa: decisao } : {}) }, {
      preserveScroll: true,
      onSuccess: () => {
        onClose();
        router.reload({ only: ['subscriptions', 'kpis'] });
      },
      onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível cancelar.'),
      onFinish: () => setBusy(false),
    });
  }

  return (
    <AlertDialog open onOpenChange={(aberto) => !aberto && !busy && onClose()}>
      <AlertDialogContent
        data-contract="confirm-cancelar-assinatura"
        className="max-h-[calc(100dvh-2rem)] overflow-y-auto"
        onCloseAutoFocus={(e) => {
          e.preventDefault();
          origem?.focus();
        }}
      >
        <AlertDialogHeader>
          <AlertDialogTitle>Cancelar assinatura</AlertDialogTitle>
          <AlertDialogDescription>
            {cliente}. Nenhuma fatura nova é gerada. As faturas já vencidas continuam em aberto.
          </AlertDialogDescription>
        </AlertDialogHeader>

        <div className="space-y-1">
          <Label htmlFor="cancelar-motivo" className="text-xs">Motivo</Label>
          <Select value={motivo} onValueChange={setMotivo} disabled={busy}>
            <SelectTrigger variant="shadcn" id="cancelar-motivo" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              {MOTIVOS_DE_CANCELAMENTO.map(([valor, rotulo]) => <SelectItem key={valor} value={valor}>{rotulo}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>

        <div className="space-y-2">
          <div id="cancelar-faturas" className="text-xs font-medium text-foreground">Faturas que já saíram</div>
          <RadioGroup aria-labelledby="cancelar-faturas" value={faturas} disabled={busy}
            onValueChange={(v) => setFaturas(v as 'cancelar' | 'manter')}>
            {FATURAS.map(([valor, rotulo, dica]) => (
              <Inline key={valor} gap={2} align="start">
                <RadioGroupItem id={`cancelar-faturas-${valor}`} value={valor} aria-describedby={`cancelar-faturas-${valor}-dica`} className="mt-0.5" />
                <div>
                  <Label htmlFor={`cancelar-faturas-${valor}`} className="text-sm font-normal">{rotulo}</Label>
                  <p id={`cancelar-faturas-${valor}-dica`} className="text-xs text-muted-foreground">{dica}</p>
                </div>
              </Inline>
            ))}
          </RadioGroup>
        </div>

        {multa > 0 && (
          <div className="space-y-2">
            <div id="cancelar-multa" className="text-xs font-medium text-foreground">Multa de fidelidade: {centavosEmReais(multa)}</div>
            <RadioGroup aria-labelledby="cancelar-multa" value={decisao ?? ''} disabled={busy} onValueChange={(v) => setDecisao(v as 'cobrar' | 'dispensar')}>
              {MULTA.map(([valor, rotulo, dica]) => (
                <Inline key={valor} gap={2} align="start">
                  <RadioGroupItem id={`cancelar-multa-${valor}`} value={valor} aria-describedby={`cancelar-multa-${valor}-dica`} className="mt-0.5" />
                  <div>
                    <Label htmlFor={`cancelar-multa-${valor}`} className="text-sm font-normal">{rotulo}</Label>
                    <p id={`cancelar-multa-${valor}-dica`} className="text-xs text-muted-foreground">{dica}</p>
                  </div>
                </Inline>
              ))}
            </RadioGroup>
          </div>
        )}

        {erro && (
          <p role="alert" className="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs text-destructive-fg">
            {erro}
          </p>
        )}

        <AlertDialogFooter>
          <AlertDialogCancel disabled={busy}>Voltar</AlertDialogCancel>
          <Button variant="destructive" disabled={busy || (multa > 0 && decisao === null)} onClick={confirmar}>
            <XCircle size={14} aria-hidden="true" />
            {busy ? 'Cancelando…' : 'Cancelar assinatura'}
          </Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
