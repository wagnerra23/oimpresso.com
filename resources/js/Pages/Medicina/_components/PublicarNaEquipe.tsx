// Publicar no plano da equipe o que o médico liberar (US-MED-014 · ADR 0461 D4). Nada sai do
// prontuário sozinho: o médico escreve o resumo e marca os escores que vão junto. Nota de
// psiquiatria não é publicável — aqui só vai o texto escrito para a equipe e números de escore.
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { fmtDataBr } from '@/Lib/datetime-br';
import type { EscoreAplicado } from './tipos';

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

export default function PublicarNaEquipe({ planoId, consentido, escores }: { planoId: number; consentido: boolean; escores: EscoreAplicado[] }) {
  const form = useForm<{ titulo: string; resumo: string; escores: number[] }>({ titulo: '', resumo: '', escores: [] });
  const alternar = (id: number, marcado: boolean) =>
    form.setData('escores', marcado ? [...form.data.escores, id] : form.data.escores.filter((e) => e !== id));
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/medicina/planos/${planoId}/publicacoes`, { preserveScroll: true, onSuccess: () => form.reset() });
  };
  return (
    <Stack gap={3} className={CARTAO} data-contract="med-publicar" aria-labelledby="med-publicar-titulo" asChild>
      <section>
        <h2 id="med-publicar-titulo" className={ROTULO}>Publicar para a equipe</h2>
        {!consentido ? (
          <p className="text-xs text-muted-foreground">O paciente ainda não consentiu em compartilhar com a equipe. A coordenação registra o consentimento no plano de cuidado.</p>
        ) : (
          <Stack gap={2} asChild>
            <form onSubmit={enviar}>
              <p className="text-xs text-muted-foreground">Só sai o que você escrever aqui. Não copie a nota de psiquiatria.</p>
              <Label htmlFor="med-pub-titulo">Título</Label>
              <Input id="med-pub-titulo" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
              <Label htmlFor="med-pub-resumo">Resumo para a equipe</Label>
              <Textarea id="med-pub-resumo" value={form.data.resumo} onChange={(e) => form.setData('resumo', e.target.value)} />
              {form.errors.resumo && <p className="text-xs text-destructive">{form.errors.resumo}</p>}
              {escores.length > 0 && (
                <Stack gap={1}>
                  <span className="text-xs font-medium">Escores que vão junto</span>
                  {escores.map((e) => (
                    <Inline key={e.id} gap={2} className="text-sm" asChild>
                    <label>
                      <Checkbox checked={form.data.escores.includes(e.id)} onCheckedChange={(v) => alternar(e.id, v === true)} />
                      {e.instrumento.toUpperCase()} · <span className="font-mono tabular-nums">{e.escore}/{e.maximo}</span> · {fmtDataBr(e.aplicado_em)}
                    </label>
                    </Inline>
                  ))}
                </Stack>
              )}
              {form.errors.escores && <p className="text-xs text-destructive">{form.errors.escores}</p>}
              <Button type="submit" size="sm" disabled={form.processing}>Publicar no plano</Button>
            </form>
          </Stack>
        )}
      </section>
    </Stack>
  );
}
