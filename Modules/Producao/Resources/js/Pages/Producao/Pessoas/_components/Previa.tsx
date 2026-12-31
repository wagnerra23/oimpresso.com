// Prévia de "Distribuir a semana" (UC-PCPES-01 a 03). Só mostra: quem calcula é o servidor (`DistribuicaoDaSemana`), a cada
// troca de pessoa ou etapa tirada. Forma: `Previa` da aba Pessoas do protótipo da Produção (PR #13829).
import { useEffect, useRef } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { dm, etapas, hm, semana, type PreviaDados } from './tipos';

interface Props {
  d: PreviaDados; hoje: string; ocupada: boolean;
  aoTrocar: (id: number, pessoa: number) => void; aoTirar: (id: number) => void; aoVoltar: (id: number) => void; aoFechar: () => void; aoConfirmar: () => void;
}

export default function Previa({ d, hoje, ocupada, aoTrocar, aoTirar, aoVoltar, aoFechar, aoConfirmar }: Props) {
  const titulo = useRef<HTMLHeadingElement>(null);
  useEffect(() => { titulo.current?.focus(); }, []);
  const n = d.plano.length;
  const dias = [...new Set(d.plano.map((p) => p.inicio.slice(0, 10)))];
  const nome = (id: number) => { const p = d.pessoas.find((x) => x.id === id); return p ? p.nome + (p.setor ? ` · ${p.setor}` : '') : ''; };
  const os = (x: { numero: string; cliente: string | null }) => <span className="block text-xs text-muted-foreground"><span className="mono">{x.numero}</span>{x.cliente ? ` · ${x.cliente}` : ''}</span>;

  return (
    <section aria-label="Prévia da distribuição" aria-busy={ocupada} data-contract="producao-pessoas-previa">
      <Card className="border-primary py-0"><CardContent className="p-4"><Stack gap={4}>
        <div>
          <h2 ref={titulo} tabIndex={-1} className="pcv-h2 outline-none">
            {n ? `Prévia: ${etapas(n)} para distribuir até ${dm(d.ate)}` : 'Nenhuma etapa pode ser distribuída agora'}</h2>
          <p className="pcv-help">Nada muda até você confirmar. O que já tem dia marcado fica onde está.</p>
        </div>
        {dias.map((dia) => (
          <div key={dia}>
            <h3 className="text-sm font-semibold">{semana(dia)} {dm(dia)}{dia === hoje ? ' · hoje' : ''}</h3>
            <ul className="divide-y divide-border">
              {d.plano.filter((p) => p.inicio.startsWith(dia)).map((p) => (
                <li key={p.id} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 py-2 md:grid-cols-[104px_minmax(0,1fr)_minmax(0,300px)_112px]">
                  <time className="mono col-span-2 text-sm md:col-span-1">{hm(p.inicio)}–{hm(p.fim)}</time>
                  <div className="min-w-0 text-sm"><b className="font-medium">{p.etapa}</b>{os(p)}
                    {p.passa_do_prazo && <span className="block text-xs text-destructive-fg">Passa do prazo, {dm(p.passa_do_prazo)}</span>}</div>
                  <div className="order-last col-span-2 min-w-0 md:order-none md:col-span-1">
                    <Select value={String(p.user_id)} onValueChange={(v) => aoTrocar(p.id, Number(v))} disabled={ocupada}>
                      <SelectTrigger className="min-h-11 w-full md:min-h-9" aria-label={`Quem faz ${p.etapa} da ${p.numero}`}><SelectValue /></SelectTrigger>
                      <SelectContent>{p.gente.map((id) => <SelectItem key={id} value={String(id)}>{nome(id)}</SelectItem>)}</SelectContent>
                    </Select>
                    <span className="mt-1 block text-xs text-muted-foreground">{p.motivo}</span>
                  </div>
                  <Button variant="ghost" size="sm" className="min-h-11 md:min-h-9" disabled={ocupada} aria-label={`Tirar ${p.etapa} da ${p.numero}`} onClick={() => aoTirar(p.id)}>Tirar</Button>
                </li>))}
            </ul>
          </div>))}
        {d.fora.length > 0 && (
          <div data-contract="producao-pessoas-sem-dia">
            <h3 className="text-sm font-semibold">Ficam sem dia</h3>
            <ul className="divide-y divide-border">
              {d.fora.map((f) => (
                <li key={f.id} className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 py-2 md:grid-cols-[minmax(0,1fr)_minmax(0,300px)_112px]">
                  <div className="min-w-0 text-sm"><b className="font-medium">{f.etapa}</b>{os(f)}</div>
                  <span className="order-last col-span-2 text-xs text-muted-foreground md:order-none md:col-span-1">{f.motivo}</span>
                  {f.volta && <Button variant="ghost" size="sm" className="min-h-11 md:min-h-9" disabled={ocupada} aria-label={`Pôr de volta ${f.etapa} da ${f.numero}`} onClick={() => aoVoltar(f.id)}>Pôr de volta</Button>}
                </li>))}
            </ul>
          </div>)}
        <Inline gap={2} justify="end" wrap>
          <Button variant="outline" className="min-h-11 md:min-h-9" onClick={aoFechar}>{n ? 'Cancelar' : 'Fechar'}</Button>
          {n > 0 && <Button className="min-h-11 md:min-h-9" disabled={ocupada} onClick={aoConfirmar}>{ocupada ? 'Aguarde…' : `Confirmar ${etapas(n)}`}</Button>}
        </Inline>
      </Stack></CardContent></Card>
    </section>
  );
}
