// As notas da condicional na gaveta, e o aviso dos 60 dias na lista (UC-VLOJ-650 a 655). Chave `nota_da_condicional`. Só rascunho.
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import NotaDaOperacao from '@/Pages/Loja/_shared/NotaDaOperacao';
import { podePreparar as daParaPreparar } from '@/Pages/Loja/_shared/nota';
import { enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import type { DetalheRemessa } from './consignacao';

export interface CondicionalVencendo { id: number; numero: string; cliente: string; ate: string; dias: number; texto: string }

export default function NotasDaCondicional({ id, base, fiscal, podePreparar, pronto }: { id: number; base: string; fiscal: NonNullable<DetalheRemessa['fiscal']>; podePreparar: boolean; pronto: () => void }) {
  const [enviando, setEnviando] = useState(false);
  const preparar = async () => {
    setEnviando(true);
    const r = await enviar(`${base}/${id}/nota`, 'POST');
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    pronto();
  };
  return (
    <Stack gap={2} align="stretch" data-contract="notas">
      <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Nota fiscal</h3>
      {fiscal.prazo && <p className={`text-sm ${fiscal.prazo.dias < 0 ? 'text-destructive' : ''}`}>{fiscal.prazo.texto}</p>}
      {fiscal.notas.map((n) => <NotaDaOperacao key={n.nome} titulo={n.nome} nota={n} />)}
      <Inline gap={2} wrap>
        {podePreparar && fiscal.notas.some((n) => daParaPreparar(n)) && <Button type="button" variant="outline" size="sm" disabled={enviando} onClick={() => void preparar()}>{enviando ? 'Preparando…' : 'Preparar nota'}</Button>}
        {fiscal.abrir && fiscal.notas.some((n) => n.situacao === 'pronta' || n.situacao === 'incompleta') && <Button asChild variant="outline" size="sm"><Link href="/fiscal/rascunhos">Ver no Fiscal</Link></Button>}
      </Inline>
      <p className="text-xs text-muted-foreground">A nota fica em rascunho. Quem transmite é você, no Fiscal.</p>
    </Stack>
  );
}

export function NotasVencendo({ lista, abrir }: { lista: CondicionalVencendo[]; abrir: (id: number) => void }) {
  return (
    <section aria-label="Prazo do ICMS" className="mx-6 mt-4 rounded-lg border p-4" data-contract="notas-vencendo">
      <h2 className="text-sm font-semibold">Peça fora perto dos 60 dias do ICMS</h2>
      <ul className="mt-2 divide-y divide-border">
        {lista.map((c) => (
          <li key={c.id} className="py-2">
            <Inline gap={3} justify="between" wrap>
              <Stack gap={0} align="start" className="min-w-0">
                <span className="text-sm">{c.numero}, {c.cliente}</span>
                <span className={`text-xs ${c.dias < 0 ? 'text-destructive' : 'text-muted-foreground'}`}>{c.texto}</span>
              </Stack>
              <Button type="button" size="sm" variant="outline" aria-label={`Abrir ${c.numero}`} onClick={() => abrir(c.id)}>Abrir</Button>
            </Inline>
          </li>
        ))}
      </ul>
    </section>
  );
}
