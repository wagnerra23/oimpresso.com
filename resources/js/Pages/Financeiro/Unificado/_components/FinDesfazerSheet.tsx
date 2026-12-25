// FinDesfazerSheet — US-FIN-104: desfazer o recebimento ou o pagamento dado por engano. Pede o motivo; o servidor confere
// de novo se a função está ligada e se a baixa pode ser desfeita daqui (a do banco, do extrato ou da venda se desfaz lá).

import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { FinCampo } from './FinCampo';
import { brl } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

export function FinDesfazerSheet({ id, contraparte, valor, recebimento, onClose }: { id: number; contraparte: string; valor: number; recebimento: boolean; onClose: () => void }) {
  const nome = recebimento ? 'recebimento' : 'pagamento';
  const form = useForm({ motivo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/financeiro/unificado/${id}/estornar`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[440px] sm:max-w-[440px]">
        <SheetHeader>
          <SheetTitle>Desfazer {nome}</SheetTitle>
          <SheetDescription>{contraparte} · {brl(valor)}</SheetDescription>
        </SheetHeader>
        <Stack asChild gap={4} className="px-4">
          <form onSubmit={enviar}>
            <p className="m-0 text-sm text-foreground">
              A conta volta a ficar em aberto. O {nome} e o que foi desfeito ficam no histórico dela.
            </p>
            <FinCampo id="df-motivo" label="Motivo" required error={form.errors.motivo}>
              <Input id="df-motivo" value={form.data.motivo} maxLength={255} autoFocus onChange={(e) => form.setData('motivo', e.target.value)}
                placeholder="Ex.: marquei a conta errada" />
            </FinCampo>
            <Inline gap={2} justify="end">
              <Button type="button" variant="outline" onClick={onClose}>Voltar</Button>
              <Button type="submit" variant="destructive" disabled={form.processing || form.data.motivo.trim() === ''}>
                {form.processing ? 'Salvando…' : `Desfazer ${nome}`}
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
