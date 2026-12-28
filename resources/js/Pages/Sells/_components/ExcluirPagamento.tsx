// Excluir um recebimento da venda, na gaveta e na tela da venda (UC-VLOJ-790). O botão só existia na tela antiga, e "Excluir venda"
// mandava removê-lo antes. A rota é a de sempre (DELETE /payments/{id}): ela confere a permissão, a loja e acerta o caixa.
import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import {
  AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function ExcluirPagamento({ id, valor, forma, onExcluiu }: { id: number; valor: string; forma: string; onExcluiu: () => void }) {
  const [aberto, setAberto] = useState(false);
  const [enviando, setEnviando] = useState(false);

  async function excluir() {
    setEnviando(true);
    try {
      const r = await fetch(`/payments/${id}`, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } });
      const d = (await r.json().catch(() => null)) as { success?: boolean; msg?: string; message?: string } | null;
      if (!r.ok || !d?.success) {
        toast.error(r.status === 403 && (!d?.message || d.message === 'Unauthorized action.') ? 'Você não tem permissão para excluir este recebimento.' : d?.msg ?? d?.message ?? 'Não deu para excluir o recebimento. Tente de novo.');
        return;
      }
      toast.success('Recebimento excluído.');
      setAberto(false);
      onExcluiu();
    } catch {
      toast.error('Não deu para excluir o recebimento. Confira a internet e tente de novo.');
    } finally {
      setEnviando(false);
    }
  }

  return (
    <AlertDialog open={aberto} onOpenChange={setAberto}>
      <AlertDialogTrigger asChild>
        <Button type="button" size="icon" variant="ghost" className="size-7 shrink-0" aria-label={`Excluir o recebimento de ${valor}`} title="Excluir o recebimento"><Trash2 size={13} aria-hidden="true" /></Button>
      </AlertDialogTrigger>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Excluir o recebimento de {valor}?</AlertDialogTitle>
          <AlertDialogDescription>{forma}. O valor volta a ficar a receber nesta venda e sai do caixa em que entrou; se ele já fechou, sai do caixa que você tem aberto. Não devolve o dinheiro à cliente.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel disabled={enviando}>Voltar</AlertDialogCancel>
          <Button type="button" variant="destructive" disabled={enviando} onClick={() => void excluir()}>{enviando ? 'Excluindo…' : 'Excluir recebimento'}</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
