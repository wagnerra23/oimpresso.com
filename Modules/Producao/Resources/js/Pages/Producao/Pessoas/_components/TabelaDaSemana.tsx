// A semana de cada pessoa (UC-PCPES-05): uma linha por pessoa, uma coluna por dia. No celular, um dia por vez.
// O que a prévia propõe aparece aqui com borda tracejada até ser confirmado.
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import { Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { carga, dm, hm, semana, type Item, type Linha, type Proposta, type Semana } from './tipos';

const MAX = 3;

function Trabalho({ i }: { i: Item }) {
  const c = cn('block w-full rounded-md px-2 py-1 text-left text-xs', i.previa ? 'border border-dashed border-primary bg-card' : i.tipo === 'campo' ? 'bg-success-soft' : 'bg-info-soft');
  const corpo = <>
    <span className={cn('block font-medium', i.feito && 'font-normal text-muted-foreground line-through')}><time className="mono mr-1 font-normal">{hm(i.inicio)}</time>{i.cliente ?? i.titulo}</span>
    {(i.numero || i.previa) && <span className="block text-muted-foreground">{i.numero && <span className="mono">{i.numero}</span>}{i.cliente ? ` · ${i.titulo}` : ''}{i.previa ? ' · Prévia' : ''}</span>}
  </>;
  return i.os_id === null ? <div className={c}>{corpo}</div>
    : <a className={cn(c, 'hover:underline')} href={`/producao/quadro?os=${i.os_id}`} aria-label={`${i.titulo}, ${hm(i.inicio)}, abrir ${i.numero}`}>{corpo}</a>;
}

interface Props { s: Semana; hoje: string; plano: Proposta[]; editar?: (p: Linha) => void }

export default function TabelaDaSemana({ s, hoje, plano, editar }: Props) {
  // Dia de folga só ocupa coluna quando alguém tem trabalho nele.
  const itensDe = (p: Linha): Item[] => [...p.itens, ...plano.filter((x) => x.user_id === p.id).map((x): Item => ({ chave: 'p' + x.id, tipo: 'etapa', inicio: x.inicio, fim: x.fim,
    titulo: x.etapa, numero: x.numero, cliente: x.cliente, os_id: null, feito: false, previa: true }))].sort((a, b) => a.inicio.localeCompare(b.inicio));
  const linhas = s.pessoas.map((p) => ({ p, itens: itensDe(p) }));
  const dias = s.dias.filter((d) => d.util || linhas.some((l) => l.itens.some((i) => i.inicio.startsWith(d.dia))));
  const [escolhido, setEscolhido] = useState<string | null>(null);
  const sel = dias.some((d) => d.dia === escolhido) ? escolhido : (dias.find((d) => d.dia >= hoje) ?? dias[0])?.dia;
  const [abertas, setAbertas] = useState<Record<string, boolean>>({});

  if (linhas.length === 0) return <p className="pcv-help">Ninguém tem acesso à Produção ainda. Libere em Usuários e permissões.</p>;
  return (
    <Stack gap={3}>
      <div className="md:hidden"><Segmented value={sel ?? ''} onValueChange={(v) => { if (v) setEscolhido(v); }} aria-label="Dia" options={dias.map((d) => ({ value: d.dia, label: `${semana(d.dia)} ${d.dia.slice(8, 10)}` }))} /></div>
      <table className="w-full table-fixed rounded-lg border border-border bg-card text-sm" aria-label="A semana de cada pessoa" data-contract="producao-pessoas-semana">
        <thead><tr>
          <th scope="col" className="w-32 p-2 text-left font-normal text-muted-foreground md:w-40">Pessoa</th>
          {dias.map((d) => <th key={d.dia} scope="col" aria-current={d.dia === hoje ? 'date' : undefined}
            className={cn('border-l border-border p-2 text-left font-normal', d.dia === hoje ? 'text-primary' : 'text-muted-foreground', d.dia !== sel && 'hidden md:table-cell')}>
            {semana(d.dia)} <b>{dm(d.dia)}</b>{d.dia === hoje ? ' · hoje' : ''}{!d.util && <span className="block text-xs">Folga</span>}</th>)}
        </tr></thead>
        <tbody>{linhas.map(({ p, itens }) => (
          <tr key={p.id} className="border-t border-border align-top">
            <th scope="row" className="p-2 text-left font-normal"><b className="block font-medium break-words">{p.nome}</b>
              {p.setor && <span className="block text-xs text-muted-foreground">{p.setor}</span>}
              {p.propria && <span className="block text-xs text-muted-foreground">{p.inicio} às {p.fim}</span>}
              {editar && <Button variant="link" size="sm" className="min-h-11 px-0 md:min-h-8" aria-label={`Horário e setor de ${p.nome}`} onClick={() => editar(p)}>Horário</Button>}</th>
            {dias.map((d) => {
              const doDia = itens.filter((i) => i.inicio.startsWith(d.dia));
              const k = `${p.id}-${d.dia}`;
              const c = carga(p, d.dia);
              return (
                <td key={d.dia} className={cn('border-l border-border p-2', !d.util && 'bg-muted', d.dia !== sel && 'hidden md:table-cell')}><Stack gap={1} align="start">
                  {d.dia >= hoje && (d.util || doDia.length > 0 || p.ausente.includes(d.dia)) && <Badge variant={c.tom}>{c.texto}</Badge>}
                  {(abertas[k] ? doDia : doDia.slice(0, MAX)).map((i) => <Trabalho key={i.chave} i={i} />)}
                  {doDia.length > MAX && <Button variant="link" size="sm" className="min-h-11 px-0 md:min-h-8" aria-expanded={!!abertas[k]} onClick={() => setAbertas({ ...abertas, [k]: !abertas[k] })}>
                    {abertas[k] ? 'Mostrar menos' : `Mais ${doDia.length - MAX}`}</Button>}
                </Stack></td>);
            })}
          </tr>))}</tbody>
      </table>
    </Stack>
  );
}
