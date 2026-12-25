// FinPerdaSheet — US-FIN-099: dar como perda a conta vencida que não vai ser recebida. A tela mostra o valor antes e pede
// o motivo; o servidor confere tudo de novo (função ligada, vencida, a receber, em aberto).

import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import { FinCampo } from './FinCampo';
import { brl } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

export function FinPerdaSheet({ id, contraparte, aberto, onClose }: { id: number; contraparte: string; aberto: number; onClose: () => void }) {
  const form = useForm({ motivo: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/financeiro/unificado/${id}/perda`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[440px] sm:max-w-[440px]">
        <SheetHeader>
          <SheetTitle>Dar como perda</SheetTitle>
          <SheetDescription>{contraparte} · {brl(aberto)} em aberto</SheetDescription>
        </SheetHeader>
        <Stack asChild gap={4} className="px-4">
          <form onSubmit={enviar}>
            <p className="m-0 text-sm text-foreground">
              A conta sai do que você tem a receber e fica registrada como perda. Ela não conta como dinheiro recebido.
            </p>
            <FinCampo id="pd-motivo" label="Motivo" required error={form.errors.motivo}>
              <Input id="pd-motivo" value={form.data.motivo} maxLength={255} autoFocus onChange={(e) => form.setData('motivo', e.target.value)}
                placeholder="Ex.: empresa fechou, dívida antiga" />
            </FinCampo>
            <Inline gap={2} justify="end">
              <Button type="button" variant="outline" onClick={onClose}>Voltar</Button>
              <Button type="submit" variant="destructive" disabled={form.processing || form.data.motivo.trim() === ''}>
                {form.processing ? 'Salvando…' : `Dar ${brl(aberto)} como perda`}
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
