// Troca a NFS-e por outra com o valor ou a descrição certos (SubstituicaoNfse). Função por empresa.
import { useForm } from '@inertiajs/react';
import { Repeat } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Stack } from '@/Components/layout';

export default function SubstituirNfse({ id, descricao, valor }: { id: number; descricao: string | null; valor: number }) {
  const [aberto, setAberto] = useState(false);
  const form = useForm({ descricao: descricao ?? '', valor_servicos: Number(valor).toFixed(2), motivo: '' });
  const erro = Object.values(form.errors)[0];
  const pronto = form.data.motivo.trim().length >= 15 && form.data.descricao.trim() !== '' && Number(form.data.valor_servicos) > 0;

  return (
    <Dialog open={aberto} onOpenChange={(v) => { if (!form.processing) setAberto(v); }}>
      <DialogTrigger asChild>
        <Button variant="outline"><Repeat size={15} className="mr-1.5" />Trocar por outra nota</Button>
      </DialogTrigger>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Trocar por outra nota</DialogTitle>
          <DialogDescription>
            Sai uma nota nova para o mesmo cliente e mês, e a prefeitura cancela esta. Se a nova for recusada, esta continua valendo.
          </DialogDescription>
        </DialogHeader>
        <Stack gap={3}>
          <div>
            <Label htmlFor="subst-valor">Valor certo</Label>
            <Input id="subst-valor" type="number" min="0.01" step="0.01" value={form.data.valor_servicos} onChange={(e) => form.setData('valor_servicos', e.target.value)} />
          </div>
          <div>
            <Label htmlFor="subst-descricao">Descrição do serviço</Label>
            <Textarea id="subst-descricao" rows={3} maxLength={2000} value={form.data.descricao} onChange={(e) => form.setData('descricao', e.target.value)} />
          </div>
          <div>
            <Label htmlFor="subst-motivo">Por que está trocando (15 letras ou mais)</Label>
            <Textarea id="subst-motivo" rows={2} maxLength={255} value={form.data.motivo} onChange={(e) => form.setData('motivo', e.target.value)} />
          </div>
          {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
        </Stack>
        <DialogFooter>
          <Button variant="outline" onClick={() => setAberto(false)} disabled={form.processing}>Voltar</Button>
          <Button
            disabled={!pronto || form.processing}
            onClick={() => form.post(`/nfse/${id}/substituir`, { preserveScroll: true, onSuccess: () => setAberto(false) })}
          >
            {form.processing ? 'Enviando…' : 'Emitir a nota nova'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
