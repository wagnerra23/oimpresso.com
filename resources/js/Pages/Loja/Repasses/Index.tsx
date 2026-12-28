// Loja/Repasses — Repasse do marketplace (/loja/repasses). Chave `repasse_do_marketplace` (UC-VLOJ-562 a 565).
// O extrato do canal contra os pedidos: o que pagou, o que não pagou, comissão diferente e devolvido. Só confere.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, dia, primeiroErro } from '../_shared/texto';
import { explicar, type Linha } from './_components/explicar';
import ImportarExtrato from './_components/ImportarExtrato';

export interface RepassesProps {
  canal: string; canais: Record<string, string>; de: string; ate: string; situacao: string | null; situacoes: Record<string, string>; campos: Record<string, string>; obrigatorios: string[];
  modelo: { comissao_pct: number | null; comissao_fixa: number; prazo_dias: number }; importacoes: { id: number; arquivo: string; linhas: number; quando: string }[];
  resumo: Record<string, { n: number; valor: number }>; totais: { vendido: number; comissao: number; frete: number; liquido: number; comissao_a_mais: number };
  linhas: Linha[]; sem_venda: { pedido: string; bruto: number; liquido: number }[]; sem_venda_n: number;
}
const RUINS = ['nao_pago', 'comissao', 'valor'];

export default function Repasses(p: RepassesProps) {
  const [importando, setImportando] = useState(false);
  const [m, setM] = useState({ confere: p.modelo.comissao_pct !== null, pct: p.modelo.comissao_pct ?? 0, fixa: p.modelo.comissao_fixa, prazo: p.modelo.prazo_dias });
  const [aviso, setAviso] = useState('');
  const [desfazendo, setDesfazendo] = useState<number | null>(null);
  const ir = (mais: Record<string, string | undefined>) => router.get('/loja/repasses', { canal: p.canal, de: p.de, ate: p.ate, situacao: p.situacao ?? undefined, ...mais }, { preserveScroll: true });
  const enviar = async (url: string, corpo: Record<string, unknown>, ok: string) => {
    const r = await enviarJson(url, corpo);
    setAviso(r.ok ? ok : primeiroErro(r.erros)); setDesfazendo(null);
    if (r.ok) router.reload();
  };

  return (
    <>
      <Head title="Repasse do marketplace" />
      <PageHeader title="Repasse do marketplace" subtitle="O extrato do canal contra os seus pedidos. Só confere: não lança dinheiro." actions={<Button onClick={() => setImportando(true)}>Importar extrato</Button>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={2} wrap align="end">
          <Stack gap={1}><Label htmlFor="rep-canal">Canal</Label>
            <Select value={p.canal} onValueChange={(v) => ir({ canal: v })}><SelectTrigger id="rep-canal"><SelectValue /></SelectTrigger><SelectContent>{Object.entries(p.canais).map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select></Stack>
          <Stack gap={1}><Label htmlFor="rep-de">Pedidos de</Label><Input id="rep-de" type="date" defaultValue={p.de} onBlur={(e) => { if (e.target.value && e.target.value !== p.de) ir({ de: e.target.value }); }} /></Stack>
          <Stack gap={1}><Label htmlFor="rep-ate">até</Label><Input id="rep-ate" type="date" defaultValue={p.ate} onBlur={(e) => { if (e.target.value && e.target.value !== p.ate) ir({ ate: e.target.value }); }} /></Stack>
        </Inline>
        {aviso && <p role="status" className="text-sm text-muted-foreground">{aviso}</p>}
        <p className="text-sm">Vendido {brl(p.totais.vendido)}. Repassado {brl(p.totais.liquido)}, depois de {brl(p.totais.comissao)} de comissão e {brl(p.totais.frete)} de frete.{p.totais.comissao_a_mais > 0 ? ` Comissão cobrada a mais: ${brl(p.totais.comissao_a_mais)}.` : ''}</p>
        <Inline asChild gap={2} wrap>
          <nav aria-label="Filtrar por situação">
            <Button size="sm" variant={p.situacao === null ? 'default' : 'outline'} onClick={() => ir({ situacao: undefined })}>Todos</Button>
            {Object.entries(p.situacoes).map(([k, nome]) => <Button key={k} size="sm" variant={p.situacao === k ? 'default' : 'outline'} onClick={() => ir({ situacao: k })}>{nome} ({p.resumo[k]?.n ?? 0})</Button>)}
          </nav>
        </Inline>
        <Card>
          <CardContent className="py-2">
            {p.linhas.length === 0 ? <EmptyState icon="receipt" title="Nenhum pedido aqui" description="Mude o período, o canal ou a situação." /> : (
              <ul className="divide-y divide-border">
                {p.linhas.map((l) => (
                  <li key={l.pedido} className="py-3">
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <Inline gap={2} wrap><span className="font-medium">{l.pedido}</span><Badge variant={RUINS.includes(l.situacao) ? 'warning' : 'neutral'}>{p.situacoes[l.situacao]}</Badge></Inline>
                        <span className="text-sm">{explicar(l)}</span>
                        <span className="text-xs text-muted-foreground">{l.numero ? `Venda ${l.numero}` : 'Pedido ainda sem venda no sistema'}{l.pago_em ? `, repasse em ${dia(l.pago_em)}` : ''}</span>
                      </Stack>
                      <Stack gap={0} align="end"><span className="font-medium">{brl(l.vendido)}</span>{l.situacao !== 'nao_pago' && l.situacao !== 'no_prazo' && <span className="text-xs text-muted-foreground">repassado {brl(l.liquido)}</span>}</Stack>
                    </Inline>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
        {p.sem_venda_n > 0 && (
          <Card><CardContent className="py-4"><Stack gap={2} align="stretch">
            <h2 className="font-medium">No extrato, mas não no sistema ({p.sem_venda_n})</h2>
            <p className="text-sm text-muted-foreground">O canal repassou estes pedidos e eles não entraram aqui como pedido do canal.</p>
            <ul className="text-sm">{p.sem_venda.map((s) => <li key={s.pedido}>{s.pedido}: venda {brl(s.bruto)}, repassado {brl(s.liquido)}</li>)}</ul>
          </Stack></CardContent></Card>
        )}
        <Card><CardContent className="py-4">
          <form onSubmit={(e) => { e.preventDefault(); void enviar('/loja/repasses/combinado', { canal: p.canal, comissao_pct: m.confere ? m.pct : null, comissao_fixa: m.fixa, prazo_dias: m.prazo }, 'Combinado gravado.'); }}>
            <Stack gap={3} align="stretch">
              <h2 className="font-medium">O combinado com {p.canais[p.canal]}</h2>
              <Grid fit="sm" gap={3}>
                <Stack gap={1} align="stretch"><Label htmlFor="rep-pct">Comissão (%)</Label><NumericInputPtBR id="rep-pct" value={m.pct} onChange={(v) => setM({ ...m, pct: v, confere: v > 0 })} /></Stack>
                <Stack gap={1} align="stretch"><Label htmlFor="rep-fixa">Mais um valor fixo por pedido</Label><NumericInputPtBR id="rep-fixa" value={m.fixa} onChange={(v) => setM({ ...m, fixa: v })} /></Stack>
                <Stack gap={1} align="stretch"><Label htmlFor="rep-prazo">Prazo do repasse, em dias</Label><NumericInputPtBR id="rep-prazo" precision={0} value={m.prazo} onChange={(v) => setM({ ...m, prazo: v })} /></Stack>
              </Grid>
              {!m.confere && <p className="text-xs text-muted-foreground">Sem a comissão combinada, a tela não confere o que foi cobrado.</p>}
              <Button type="submit" size="sm" variant="outline" className="self-start">Gravar o combinado</Button>
            </Stack>
          </form>
        </CardContent></Card>
        {p.importacoes.length > 0 && (
          <Card><CardContent className="py-4"><Stack gap={2} align="stretch">
            <h2 className="font-medium">Extratos importados</h2>
            <ul className="divide-y divide-border">{p.importacoes.map((i) => (
              <li key={i.id} className="py-2"><Inline gap={2} justify="between" wrap>
                <span className="text-sm">{i.arquivo}: {i.linhas} linhas, em {dia(i.quando.slice(0, 10))}</span>
                {desfazendo === i.id
                  ? <Inline gap={2}><Button size="sm" variant="outline" onClick={() => void enviar(`/loja/repasses/importacoes/${i.id}/desfazer`, {}, 'Extrato retirado da conferência.')}>Tirar este extrato</Button><Button size="sm" variant="ghost" onClick={() => setDesfazendo(null)}>Voltar</Button></Inline>
                  : <Button size="sm" variant="ghost" aria-label={`Desfazer ${i.arquivo}`} onClick={() => setDesfazendo(i.id)}>Desfazer</Button>}
              </Inline></li>
            ))}</ul>
          </Stack></CardContent></Card>
        )}
      </Stack>
      {importando && <ImportarExtrato canal={p.canal} nomeDoCanal={p.canais[p.canal] ?? p.canal} campos={p.campos} obrigatorios={p.obrigatorios} onFechar={() => setImportando(false)} onFeito={() => router.reload()} />}
    </>
  );
}

Repasses.layout = (page: ReactNode) => <AppShellV2 title="Repasse do marketplace" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Repasse do marketplace' }]}>{page}</AppShellV2>;
