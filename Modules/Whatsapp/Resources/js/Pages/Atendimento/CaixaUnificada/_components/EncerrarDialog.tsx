// Encerrar com assunto e solução (UC-CXU-56). Só abre na empresa que cadastrou assuntos; as outras resolvem direto.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Stack } from '@/Components/layout';
import { pedir } from './pedir';

interface Props {
  conversaId: number;
  open: boolean;
  onOpenChange: (o: boolean) => void;
  assuntos: string[];
  formularios: Record<string, string[]>;
  sugerido?: string | null;
}

export default function EncerrarDialog({ conversaId, open, onOpenChange, assuntos, formularios, sugerido }: Props) {
  const [assunto, setAssunto] = useState(sugerido ?? '');
  const [solucao, setSolucao] = useState('');
  const [respostas, setRespostas] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);
  const campos = formularios[assunto] ?? [];

  async function encerrar() {
    setSalvando(true);
    try {
      await pedir(route('atendimento.conversa.encerrar', conversaId), 'POST', { assunto: assunto || null, solucao: solucao || null, respostas });
      onOpenChange(false);
      router.reload({ only: ['thread', 'conversations', 'stats'] });
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSalvando(false);
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent data-testid="caixa-unif-encerrar" aria-describedby={undefined}>
        <DialogHeader><DialogTitle>Resolver conversa</DialogTitle></DialogHeader>
        <Stack gap={3}>
          <Stack gap={1}>
            <Label htmlFor="enc-assunto">Assunto</Label>
            <Select value={assunto} onValueChange={setAssunto}>
              <SelectTrigger id="enc-assunto" data-testid="caixa-unif-encerrar-assunto"><SelectValue placeholder="Escolha o assunto" /></SelectTrigger>
              <SelectContent>{assuntos.map(a => <SelectItem key={a} value={a}>{a}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
          {campos.map(c => (
            <Stack gap={1} key={c}>
              <Label htmlFor={`enc-${c}`}>{c}</Label>
              <Input id={`enc-${c}`} value={respostas[c] ?? ''} onChange={e => setRespostas({ ...respostas, [c]: e.target.value })} />
            </Stack>
          ))}
          <Stack gap={1}>
            <Label htmlFor="enc-solucao">Como resolveu</Label>
            <Textarea id="enc-solucao" rows={3} value={solucao} onChange={e => setSolucao(e.target.value)} placeholder="Ajuda quem atender o próximo caso igual" />
          </Stack>
        </Stack>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Voltar</Button>
          <Button onClick={encerrar} disabled={salvando || !assunto} data-testid="caixa-unif-encerrar-ok">{salvando ? 'Salvando…' : 'Resolver'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
