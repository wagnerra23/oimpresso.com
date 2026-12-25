// Loja/Entradas — Entradas e conversão (/loja/entradas). Chave `entradas_na_loja` (UC-VLOJ-569 a 571).
// Quantas pessoas entraram em cada hora e quantas compraram. O número é digitado, vem de arquivo ou do contador.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import Tabela, { type Coluna } from '../_shared/Tabela';
import { brl, primeiroErro, qtd } from '../_shared/texto';
import { horasDoDia } from './_components/horas';

interface Conta { entradas: number; vendas: number; valor: number; conversao: number | null }
export interface EntradasProps {
  loja: number | null; lojas: Record<string, string>; de: string; ate: string; dia: string; digitar: { loja: number; horas: Record<string, number> };
  painel: { horas: (Conta & { hora: number })[]; lojas: (Conta & { id: number; nome: string })[]; total: Conta; vendas_sem_contagem: number };
}
const TODAS = 'todas';
const pct = (v: number | null) => (v === null ? '—' : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);

const colunas = <T extends Conta & { nome: string }>(primeira: string): Coluna<T>[] => [
  { titulo: primeira, ver: (l) => l.nome }, { titulo: 'Entraram', ver: (l) => qtd(l.entradas), numero: true }, { titulo: 'Vendas', ver: (l) => qtd(l.vendas), numero: true },
  { titulo: 'Conversão', ver: (l) => pct(l.conversao), numero: true }, { titulo: 'Vendido', ver: (l) => brl(l.valor), numero: true },
];

export default function Entradas({ loja, lojas, de, ate, dia, digitar, painel }: EntradasProps) {
  const [horas, setHoras] = useState<Record<string, string>>(Object.fromEntries(Object.entries(digitar.horas).map(([h, n]) => [h, String(n)])));
  const [aviso, setAviso] = useState<{ texto: string; erro: boolean } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const varias = Object.keys(lojas).length > 1;
  const ir = (mais: Record<string, string | undefined>) => router.get('/loja/entradas', { loja: loja ? String(loja) : undefined, de, ate, dia, ...mais }, { preserveScroll: true });
  const t = painel.total;

  async function mandar(url: string, corpo: Record<string, unknown> | FormData, ok: (d: { horas?: number; pessoas?: number; recusadas?: number }) => string) {
    setOcupado(true);
    const r = await enviarJson<{ horas?: number; pessoas?: number; recusadas?: number }>(url, corpo);
    setOcupado(false);
    setAviso(r.ok ? { texto: ok(r.dados), erro: false } : { texto: primeiroErro(r.erros), erro: true });
    if (r.ok) router.reload();
  }
  const gravar = () => void mandar('/loja/entradas', { loja: digitar.loja, dia, horas: horasDoDia(digitar.horas).map((h) => ({ hora: h, entradas: horas[h] ? Number(horas[h]) : null })) }, () => 'Entradas gravadas.');
  const importar = (a: File) => {
    const f = new FormData();
    f.append('loja', String(digitar.loja)); f.append('arquivo', a);
    void mandar('/loja/entradas/importar', f, (d) => `${qtd(d.pessoas ?? 0)} entradas em ${qtd(d.horas ?? 0)} horas.${d.recusadas ? ` ${d.recusadas} linhas ficaram de fora: data, hora ou número que não entendi.` : ''}`);
  };

  return (
    <>
      <Head title="Entradas e conversão" />
      <PageHeader title="Entradas e conversão" subtitle="De cada 100 pessoas que entram, quantas compram, hora por hora." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={2} wrap align="end">
          {varias && <Stack gap={1}><Label htmlFor="ent-loja">Loja</Label><Select value={loja ? String(loja) : TODAS} onValueChange={(v) => ir({ loja: v === TODAS ? undefined : v })}><SelectTrigger id="ent-loja"><SelectValue /></SelectTrigger><SelectContent><SelectItem value={TODAS}>Todas</SelectItem>{Object.entries(lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent></Select></Stack>}
          <Stack gap={1}><Label htmlFor="ent-de">De</Label><Input id="ent-de" type="date" defaultValue={de} onBlur={(e) => { if (e.target.value && e.target.value !== de) ir({ de: e.target.value }); }} /></Stack>
          <Stack gap={1}><Label htmlFor="ent-ate">até</Label><Input id="ent-ate" type="date" defaultValue={ate} onBlur={(e) => { if (e.target.value && e.target.value !== ate) ir({ ate: e.target.value }); }} /></Stack>
        </Inline>
        <Card><CardContent className="py-4">
          {painel.horas.length === 0 ? <EmptyState icon="users" title="Nenhuma entrada no período" description="Digite as entradas de um dia, ou envie o arquivo do contador." /> : (
            <Stack gap={4} align="stretch">
              <p className="text-base"><strong>{pct(t.conversao)}</strong> de conversão: {qtd(t.entradas)} entraram e {qtd(t.vendas)} {t.vendas === 1 ? 'compra' : 'compras'}.</p>
              {t.vendas > t.entradas && <p role="alert" className="text-sm text-destructive">Tem mais venda do que gente entrando. Confira o contador ou o que foi digitado.</p>}
              <Tabela legenda="Por hora" colunas={colunas('Hora')} chave={(l) => l.nome} linhas={painel.horas.map((h) => ({ ...h, nome: `${h.hora}h` }))} />
              {painel.lojas.length > 1 && <Tabela legenda="Por loja" colunas={colunas('Loja')} chave={(l) => l.id} linhas={painel.lojas} />}
              {painel.vendas_sem_contagem > 0 && <p className="text-xs text-muted-foreground">{qtd(painel.vendas_sem_contagem)} {painel.vendas_sem_contagem === 1 ? 'venda ficou' : 'vendas ficaram'} fora da conta: foram em horas sem contagem de entrada.</p>}
            </Stack>
          )}
        </CardContent></Card>
        <Card><CardContent className="py-4">
          <form onSubmit={(e) => { e.preventDefault(); gravar(); }}>
            <Stack gap={3} align="stretch">
              <h2 className="font-medium">Digitar as entradas{varias ? `: ${lojas[digitar.loja] ?? ''}` : ''}</h2>
              <Stack gap={1} align="start"><Label htmlFor="ent-dia">Dia</Label><Input id="ent-dia" type="date" defaultValue={dia} onBlur={(e) => { if (e.target.value && e.target.value !== dia) ir({ dia: e.target.value }); }} /></Stack>
              <Grid fit="xs" gap={2}>
                {horasDoDia(digitar.horas).map((h) => <Stack key={h} gap={1} align="stretch"><Label htmlFor={`ent-h${h}`}>{h}h</Label><Input id={`ent-h${h}`} inputMode="numeric" value={horas[h] ?? ''} onChange={(e) => setHoras({ ...horas, [h]: e.target.value.replace(/\D/g, '').slice(0, 6) })} /></Stack>)}
              </Grid>
              <Inline gap={2} wrap>
                <Button type="submit" disabled={ocupado || digitar.loja === 0}>Gravar o dia</Button>
                <Stack gap={1}><Label htmlFor="ent-arq">Ou o arquivo do contador, com Data, Hora e Entradas</Label><Input id="ent-arq" type="file" accept=".csv,.txt,.xlsx,.xls" disabled={ocupado} onChange={(e) => { const a = e.target.files?.[0]; if (a) importar(a); e.target.value = ''; }} /></Stack>
              </Inline>
              {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-sm ${aviso.erro ? 'text-destructive' : ''}`}>{aviso.texto}</p>}
            </Stack>
          </form>
        </CardContent></Card>
      </Stack>
    </>
  );
}

Entradas.layout = (page: ReactNode) => <AppShellV2 title="Entradas e conversão" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Entradas e conversão' }]}>{page}</AppShellV2>;
