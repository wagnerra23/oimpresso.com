// "Marcar como pago": diz o que vai ser baixado e como a pessoa pagou. Só baixa o que venceu ou vence
// neste mês; a do mês que vem entra só quando a pessoa escolhe receber adiantado, e aí vai o título
// exato, para o pedido repetido não andar para o mês seguinte. O botão trava enquanto grava.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { primeiroErro } from './ConfirmarAcao';
import { ErroDaAcao } from './ErroDaAcao';
import { resumoDoRecebimento, type QuemPaga } from './receber-mensalidade';


const FORMAS = [['pix', 'Pix'], ['dinheiro', 'Dinheiro'], ['transferencia', 'Transferência'], ['cartao_debito', 'Cartão de débito'], ['cartao_credito', 'Cartão de crédito'], ['boleto', 'Boleto'], ['outro', 'Outro']] as const;

export function ReceberMensalidade({ quem, fechar, aoReceber }: { quem: QuemPaga[]; fechar: () => void; aoReceber?: () => void }) {
  const [meio, setMeio] = useState('pix');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const r = resumoDoRecebimento(quem);
  const receber = () => {
    if (enviando) return;
    setErro(null);
    setEnviando(true);
    router.post('/associacoes/mensalidades/lote', {
      acao: 'pagar', associadas: quem.map((q) => q.id), meio, ...(r.adiantado ? { adiantar: quem.map((q) => q.proxima!.id) } : {}),
    }, {
      preserveScroll: true,
      onSuccess: () => { aoReceber?.(); fechar(); },
      onError: (e) => setErro(primeiroErro(e)),
      onFinish: () => setEnviando(false),
    });
  };
  return (
    <Dialog open onOpenChange={(o) => { if (!o && !enviando) fechar(); }}>
      <DialogContent data-contract="receber-mensalidade">
        <DialogHeader>
          <DialogTitle>{r.titulo}</DialogTitle>
          <DialogDescription>{r.texto}</DialogDescription>
        </DialogHeader>
        <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
        <div className="flex flex-col gap-1">
          <Label htmlFor="rec-meio">Como pagou</Label>
          <Select value={meio} onValueChange={setMeio}>
            <SelectTrigger id="rec-meio"><SelectValue /></SelectTrigger>
            <SelectContent>{FORMAS.map(([v, t]) => <SafeSelectItem key={v} value={v}>{t}</SafeSelectItem>)}</SelectContent>
          </Select>
        </div>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" disabled={enviando} onClick={fechar}>Voltar</Button>
          <Button className="min-h-11" disabled={enviando} onClick={receber}>{enviando ? 'Registrando…' : r.adiantado ? 'Receber adiantado' : 'Registrar recebimento'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
