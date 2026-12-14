// PurchaseReturn/Index · gaveta: "Registrar saída" de uma devolução ao fornecedor que está a expedir
// (onda 7 do roteiro Devolução V3.2). Para quando a NF-e de devolução não sai por aqui: foi emitida em
// outro lugar (pede a chave) ou a mercadoria saiu sem nota, ex.: recusada na entrega (pede o motivo).
//
// REGRA MESTRE: a tela só manda o registro. Quem tira o estoque e lança o acerto é o servidor
// (ExpedicaoDaDevolucaoCompra::registrarSaida), que confere a chave e recusa se houver NF-e valendo.

import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Inline, Stack } from '@/Components/layout';
import { enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';

type Tipo = 'nota_externa' | 'sem_nota';

export default function RegistrarSaida({ ocorrenciaId }: { ocorrenciaId: number }) {
  const [aberto, setAberto] = useState(false);
  const [tipo, setTipo] = useState<Tipo>('nota_externa');
  const [chave, setChave] = useState('');
  const [motivo, setMotivo] = useState('');
  const [enviando, setEnviando] = useState(false);

  if (!aberto) {
    return (
      <div>
        <Button type="button" variant="outline" size="sm" onClick={() => setAberto(true)} data-contract="registrar-saida">
          Registrar saída sem a NF-e daqui
        </Button>
      </div>
    );
  }

  const completo = tipo === 'nota_externa' ? chave.replace(/\D/g, '').length === 44 : motivo.trim().length >= 5;

  const registrar = async () => {
    setEnviando(true);
    const r = await enviar(`/purchase-return/ocorrencia/${ocorrenciaId}/saida`, 'POST', {
      tipo,
      chave: tipo === 'nota_externa' ? chave : null,
      motivo: motivo.trim() || null,
    });
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe'] });
  };

  return (
    <Stack gap={2} className="rounded-lg border border-[var(--border)] p-3" data-contract="registrar-saida-form">
      <RadioGroup value={tipo} onValueChange={(v) => setTipo(v as Tipo)} aria-label="Como a mercadoria saiu">
        <Inline gap={2}>
          <RadioGroupItem value="nota_externa" id="saida-nota-externa" />
          <Label htmlFor="saida-nota-externa">A NF-e de devolução foi emitida em outro lugar</Label>
        </Inline>
        <Inline gap={2}>
          <RadioGroupItem value="sem_nota" id="saida-sem-nota" />
          <Label htmlFor="saida-sem-nota">Saiu sem NF-e de devolução (ex.: recusada na entrega)</Label>
        </Inline>
      </RadioGroup>
      {tipo === 'nota_externa' && (
        <Stack gap={1}>
          <Label htmlFor="saida-chave">Chave de acesso da NF-e de devolução</Label>
          <Input id="saida-chave" className="font-mono" inputMode="numeric" value={chave} onChange={(e) => setChave(e.target.value)} placeholder="44 dígitos" maxLength={60} />
        </Stack>
      )}
      <Stack gap={1}>
        <Label htmlFor="saida-motivo">{tipo === 'nota_externa' ? 'Observação (opcional)' : 'Motivo'}</Label>
        <Input id="saida-motivo" value={motivo} onChange={(e) => setMotivo(e.target.value)} maxLength={255} />
      </Stack>
      <span className="text-xs text-muted-foreground">
        A mercadoria sai do estoque agora e o acerto entra no Financeiro. Esta devolução não emite mais NF-e por aqui; para voltar atrás, cancele a devolução.
      </span>
      <Inline gap={2}>
        <Button type="button" size="sm" disabled={!completo || enviando} onClick={registrar}>
          Registrar saída
        </Button>
        <Button type="button" size="sm" variant="ghost" disabled={enviando} onClick={() => setAberto(false)}>
          Voltar
        </Button>
      </Inline>
    </Stack>
  );
}
