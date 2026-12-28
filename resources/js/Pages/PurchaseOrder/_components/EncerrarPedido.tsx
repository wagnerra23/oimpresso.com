// US-ESTOQUE-009: encerra o que o fornecedor não vai entregar, com o motivo, e reabre se ele mudar de ideia.

import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';

interface Props {
  pedido: { id: number; ref: string; status: string; restante_texto: string; encerrado: boolean };
}

export default function EncerrarPedido({ pedido }: Props) {
  const [aberto, setAberto] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);

  if (pedido.encerrado) {
    return (
      <Button type="button" variant="ghost" size="sm" onClick={() => router.post(`/purchase-order/${pedido.id}/reabrir`, {}, { preserveScroll: true })}>
        Reabrir
      </Button>
    );
  }
  if (pedido.status === 'completed') return null;

  const encerrar = () => {
    if (!motivo.trim()) {
      setErro('Diga por que o restante não vai chegar.');
      return;
    }
    router.post(`/purchase-order/${pedido.id}/encerrar`, { motivo: motivo.trim() }, {
      preserveScroll: true,
      onStart: () => setIndo(true),
      onFinish: () => setIndo(false),
      onSuccess: () => setAberto(false),
      onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível encerrar.'),
    });
  };

  return (
    <>
      <Button type="button" variant="ghost" size="sm" aria-label={`Encerrar o pedido ${pedido.ref}`} onClick={() => setAberto(true)}>
        Encerrar
      </Button>
      <AlertDialog open={aberto} onOpenChange={setAberto}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Encerrar o pedido {pedido.ref}?</AlertDialogTitle>
            <AlertDialogDescription>
              Faltam {pedido.restante_texto}, que deixam de contar como a chegar. O que já foi recebido não muda, e dá para reabrir depois.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <div>
            <Label htmlFor="motivo-encerrar">Motivo</Label>
            <Input id="motivo-encerrar" className="mt-1" maxLength={255} value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="Ex.: fornecedor sem estoque" />
            <FieldError className="mt-1">{erro}</FieldError>
          </div>
          <AlertDialogFooter>
            <AlertDialogCancel>Voltar</AlertDialogCancel>
            <Button type="button" disabled={indo} onClick={encerrar}>Encerrar pedido</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
