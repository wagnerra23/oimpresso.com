// O que uma credencial pode: ler ou gravar, quais áreas, de que rede, em que ritmo e até quando.
import { type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid } from '@/Components/layout';
import type { Area, RegrasDoClient } from './regrasTexto';

export function RegrasDaCredencial({ client, areas, onClose }: { client: { id: number; name: string; regras: RegrasDoClient | null }; areas: Area[]; onClose: () => void }) {
  const r = client.regras;
  const form = useForm({ so_leitura: r?.so_leitura ?? false, areas: r?.areas ?? [], redes: (r?.redes ?? []).join('\n'), por_minuto: r?.por_minuto ? String(r.por_minuto) : '', vale_ate: r?.vale_ate?.slice(0, 10) ?? '' });
  const { data, setData, errors } = form;
  const erro = Object.values(errors)[0];

  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, redes: d.redes.split(/[\s,;]+/).filter(Boolean), por_minuto: d.por_minuto || null, vale_ate: d.vale_ate || null }) as unknown as typeof d);
    form.put(`/connector/client/${client.id}`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Dialog open onOpenChange={(v) => !v && onClose()}>
      <DialogContent data-contract="regras-da-credencial">
        <Grid asChild gap={4}><form onSubmit={salvar}>
          <DialogHeader>
            <DialogTitle>O que {client.name} pode</DialogTitle>
            <DialogDescription>Vale na próxima chamada. Em branco, a credencial alcança tudo que a pessoa dela alcança.</DialogDescription>
          </DialogHeader>
          <Label className="gap-2 font-normal"><Checkbox checked={data.so_leitura} onCheckedChange={(v) => setData('so_leitura', v === true)} /> Só ler, nunca gravar</Label>
          <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm font-medium">Só estas áreas</legend>
            {areas.map((a) => (
              <Label key={a.chave} className="gap-2 font-normal">
                <Checkbox checked={data.areas.includes(a.chave)} onCheckedChange={(v) => setData('areas', v === true ? [...data.areas, a.chave] : data.areas.filter((x) => x !== a.chave))} /> {a.titulo}
              </Label>
            ))}
          </fieldset>
          <Grid className="gap-1.5">
            <Label htmlFor="rc-redes">Só destas redes (IP, um por linha)</Label>
            <textarea id="rc-redes" rows={2} className="rounded-md border border-input bg-background px-3 py-2 font-mono text-sm" value={data.redes} onChange={(e) => setData('redes', e.target.value)} />
          </Grid>
          <Grid cols={2} gap={3}>
            <Grid className="gap-1.5"><Label htmlFor="rc-minuto">Chamadas por minuto</Label><Input id="rc-minuto" type="number" min={1} max={120} value={data.por_minuto} onChange={(e) => setData('por_minuto', e.target.value)} /></Grid>
            <Grid className="gap-1.5"><Label htmlFor="rc-ate">Vale até</Label><Input id="rc-ate" type="date" value={data.vale_ate} onChange={(e) => setData('vale_ate', e.target.value)} /></Grid>
          </Grid>
          {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={form.processing}>Salvar</Button>
          </DialogFooter>
        </form></Grid>
      </DialogContent>
    </Dialog>
  );
}
