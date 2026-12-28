// Loja/Fechamento — Fechamento do dia (/loja/fechamento). Chave `fechamento_da_rede` (UC-VLOJ-420 a 422).
// Todas as lojas da pessoa numa tela: o que vendeu, o que falta resolver e quem conferiu.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { brl, primeiroErro } from '../_shared/texto';

interface Pendencia { tipo: string; texto: string; valor: number | null; link: string | null }
export interface LojaNoDia {
  id: number; loja: string; vendas: number; total: number; devolvido?: number; devolvido_sem_dinheiro?: number; recebido: number; pendencias: Pendencia[];
  fechado: { quem: string | null; quando: string; observacao: string | null; total: number; mudou: boolean } | null;
}
export interface FechamentoProps { dia: string; hoje: string; lojas: LojaNoDia[] }

export default function Fechamento({ dia, hoje, lojas }: FechamentoProps) {
  const [notas, setNotas] = useState<Record<number, string>>({});
  const [erro, setErro] = useState<{ loja: number; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const pendentes = lojas.reduce((s, l) => s + l.pendencias.length, 0);

  async function fechar(l: LojaNoDia) {
    setOcupado(true); setErro(null);
    const r = await enviarJson('/loja/fechamento', { loja: l.id, dia, observacao: notas[l.id]?.trim() || null });
    setOcupado(false);
    if (r.ok) router.reload({ only: ['lojas'] });
    else setErro({ loja: l.id, texto: primeiroErro(r.erros) });
  }

  return (
    <>
      <Head title="Fechamento do dia" />
      <PageHeader title="Fechamento do dia" subtitle="O que cada loja vendeu e o que falta resolver antes de fechar." below={<FinanceiroAbas active="fechamento" />}
        actions={<Input type="date" aria-label="Dia do fechamento" className="w-40!" max={hoje} value={dia} onChange={(e) => { if (e.target.value) router.get('/loja/fechamento', { dia: e.target.value }); }} />} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Grid fit="sm" gap={3}>
          <KpiCard label="Vendido na rede" value={brl(lojas.reduce((s, l) => s + l.total, 0))} />
          <KpiCard label="Pendências" value={pendentes} tone={pendentes > 0 ? 'warning' : 'default'} />
          <KpiCard label="Lojas fechadas" value={`${lojas.filter((l) => l.fechado && !l.fechado.mudou).length} de ${lojas.length}`} />
        </Grid>
        {lojas.length === 0 && <EmptyState icon="store" title="Nenhuma loja" description="Peça ao administrador o acesso às lojas que você fecha." />}
        {lojas.map((l) => (
          <Card key={l.id} data-testid={`loja-${l.id}`}>
            <CardHeader>
              <Inline gap={2} justify="between" wrap>
                <CardTitle className="text-base">{l.loja}</CardTitle>
                {l.fechado
                  ? <Badge variant={l.fechado.mudou ? 'warning' : 'success'}>{l.fechado.mudou ? 'Mudou depois de fechada' : 'Fechada'}</Badge>
                  : <Badge variant={l.pendencias.length > 0 ? 'warning' : 'neutral'}>{l.pendencias.length > 0 ? 'Com pendência' : 'Sem pendência'}</Badge>}
              </Inline>
            </CardHeader>
            <CardContent>
              <Stack gap={3} align="stretch">
                <span className="text-sm tabular-nums">{l.vendas} {l.vendas === 1 ? 'venda' : 'vendas'}, {brl(l.total)} vendidos, {brl(l.recebido)} recebidos{(l.devolvido ?? 0) > 0 ? `. O vendido já está sem ${brl(l.devolvido ?? 0)} de devoluções${(l.devolvido_sem_dinheiro ?? 0) > 0 ? `, e ${brl(l.devolvido_sem_dinheiro ?? 0)} delas não voltaram em dinheiro nem em crédito` : ''}` : ''}</span>
                {l.pendencias.length > 0 && (
                  <ul className="divide-y divide-border">
                    {l.pendencias.map((p, i) => (
                      <li key={i} className="py-2 text-sm">
                        <Inline gap={2} justify="between" wrap>
                          <span>{p.texto}</span>
                          <Inline gap={2}>
                            {p.valor !== null && <span className="tabular-nums">{brl(p.valor)}</span>}
                            {p.link && <Link href={p.link} className="text-primary underline">Resolver</Link>}
                          </Inline>
                        </Inline>
                      </li>
                    ))}
                  </ul>
                )}
                {l.fechado && (
                  <p className="text-xs text-muted-foreground">
                    Fechada por {l.fechado.quem ?? 'alguém'} com {brl(l.fechado.total)}{l.fechado.observacao ? `: ${l.fechado.observacao}` : ''}
                  </p>
                )}
                {(!l.fechado || l.fechado.mudou) && (
                  <Inline gap={2} wrap align="end">
                    {l.pendencias.length > 0 && (
                      <Stack gap={1} align="stretch" className="min-w-0 flex-1">
                        <Label htmlFor={`nota-${l.id}`}>Por que fechar com pendência</Label>
                        <Input id={`nota-${l.id}`} maxLength={300} value={notas[l.id] ?? ''} onChange={(e) => setNotas({ ...notas, [l.id]: e.target.value })} />
                      </Stack>
                    )}
                    <Button size="sm" disabled={ocupado || (l.pendencias.length > 0 && !notas[l.id]?.trim())} aria-label={`Fechar o dia de ${l.loja}`} onClick={() => void fechar(l)}>
                      {l.fechado ? 'Conferir de novo' : 'Fechar o dia'}
                    </Button>
                  </Inline>
                )}
                {erro?.loja === l.id && <p role="alert" className="text-sm text-destructive">{erro.texto}</p>}
              </Stack>
            </CardContent>
          </Card>
        ))}
      </Stack>
    </>
  );
}

Fechamento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
