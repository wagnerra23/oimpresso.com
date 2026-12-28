// Conversão, motivos e o que faltou, no período. Só vem para quem administra (o servidor manda null para as outras).
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';

export interface Resultado {
  atendimentos: number; vendas: number; conversao: number | null; motivos: { motivo: string; nome: string; vezes: number }[];
  vendedoras: { nome: string; atendimentos: number; vendas: number; conversao: number | null }[]; faltou: { peca: string; tamanho: string | null; vezes: number }[];
}

const pct = (v: number | null) => (v === null ? 'Sem atendimento' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);

function Lista({ titulo, vazio, itens }: { titulo: string; vazio: string; itens: { nome: string; valor: string }[] }) {
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">{titulo}</CardTitle></CardHeader>
      <CardContent>
        {itens.length === 0 ? <p className="text-sm text-muted-foreground">{vazio}</p> : (
          <ul className="divide-y divide-border">
            {itens.map((i) => <li key={i.nome} className="py-2 text-sm"><Inline gap={2} justify="between"><span>{i.nome}</span><span className="tabular-nums">{i.valor}</span></Inline></li>)}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

export default function ResultadoDoPeriodo({ r }: { r: Resultado }) {
  if (r.atendimentos === 0) return <EmptyState icon="users" title="Nenhum atendimento terminado no período" description="A conversão aparece quando as vendedoras usam a fila." />;
  return (
    <Stack gap={4} align="stretch">
      <Grid fit="sm" gap={3}>
        <KpiCard label="Conversão" value={pct(r.conversao)} description="Atendimentos que viraram venda" />
        <KpiCard label="Atendimentos" value={String(r.atendimentos)} />
        <KpiCard label="Com venda" value={String(r.vendas)} />
      </Grid>
      <Grid fit="md" gap={3}>
        <Lista titulo="Por vendedora" vazio="" itens={r.vendedoras.map((v) => ({ nome: v.nome, valor: `${v.vendas} de ${v.atendimentos} · ${pct(v.conversao)}` }))} />
        <Lista titulo="Por que não venderam" vazio="Todos os atendimentos viraram venda." itens={r.motivos.map((m) => ({ nome: m.nome, valor: String(m.vezes) }))} />
        <Lista titulo="Peças que faltaram" vazio="Ninguém anotou a peça que faltou." itens={r.faltou.map((f) => ({ nome: `${f.peca}${f.tamanho ? `, ${f.tamanho}` : ''}`, valor: `${f.vezes} ${f.vezes === 1 ? 'vez' : 'vezes'}` }))} />
      </Grid>
    </Stack>
  );
}
