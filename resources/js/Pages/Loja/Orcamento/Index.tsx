// Loja/Orcamento — Orçamento de compra por coleção (/loja/orcamento), UC-VLOJ-474. Chave `orcamento_de_compra`.
// Só a verba é digitada; recebido e comprometido saem das compras (App\Services\Loja\OrcamentoDeCompra).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, primeiroErro, qtd } from '../_shared/texto';

export interface LinhaDoOrcamento { colecao: string; verba: number | null; recebido: number; comprometido: number; pode: number | null; usado_pct: number | null }
export interface OrcamentoProps { linhas: LinhaDoOrcamento[]; colecoes: string[]; comColecao: boolean; /** Coleção que veio de Tendências pelas fotos: já preenchida. */ sugerida?: string }

async function gravar(colecao: string, valor: number): Promise<string> {
  const r = await enviarJson('/loja/orcamento', { colecao, valor });
  if (r.ok) { router.reload({ only: ['linhas', 'colecoes'] }); return ''; }
  return primeiroErro(r.erros);
}

function Linha({ l }: { l: LinhaDoOrcamento }) {
  const [verba, setVerba] = useState(l.verba ?? 0);
  const [erro, setErro] = useState('');
  const estourou = l.pode !== null && l.pode < 0;
  return (
    <li className="py-4" data-contract="orcamento-da-colecao">
      <Grid fit="sm" gap={3}>
        <Stack gap={1} align="start">
          <span className="font-medium">{l.colecao}</span>
          {l.pode === null ? <span className="text-sm text-muted-foreground">Sem verba definida.</span> : (
            <span className={`text-lg tabular-nums ${estourou ? 'text-destructive' : ''}`}>{estourou ? `Passou ${brl(-l.pode)} da verba` : `Ainda pode ${brl(l.pode)}`}</span>
          )}
        </Stack>
        <Stack gap={1} align="stretch" className="text-sm">
          {l.usado_pct !== null && (
            <div role="progressbar" aria-label={`Verba usada em ${l.colecao}`} aria-valuenow={Math.round(l.usado_pct)} aria-valuemin={0} aria-valuemax={100} className="h-2 overflow-hidden rounded-full bg-muted">
              <div className={`h-full rounded-full ${estourou ? 'bg-destructive' : 'bg-primary'}`} style={{ width: `${Math.min(100, l.usado_pct)}%` }} />
            </div>
          )}
          <span>Chegou {brl(l.recebido)} · Pedido e a caminho {brl(l.comprometido)}{l.usado_pct !== null && ` · ${qtd(l.usado_pct)}% da verba`}</span>
        </Stack>
        <Stack gap={1} align="stretch">
          <Inline gap={2}>
            <NumericInputPtBR aria-label={`Verba de ${l.colecao}, em reais`} className="w-36!" precision={2} value={verba} onChange={setVerba} />
            <Button size="sm" variant="outline" disabled={verba === (l.verba ?? 0)} onClick={() => void gravar(l.colecao, verba).then(setErro)}>Salvar verba</Button>
          </Inline>
          {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
        </Stack>
      </Grid>
    </li>
  );
}

export default function Orcamento({ linhas, colecoes, comColecao, sugerida = '' }: OrcamentoProps) {
  const [nome, setNome] = useState(sugerida);
  const [verba, setVerba] = useState(0);
  const [erro, setErro] = useState('');
  return (
    <>
      <Head title="Orçamento de compra" />
      <PageHeader title="Orçamento de compra" subtitle="Quanto você separou para cada coleção e quanto ainda dá para comprar. Pelo custo, de todas as lojas." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {!comColecao && <p className="text-sm">A coleção da peça está desligada: ligue &quot;Coleção e estação&quot; em <a className="underline" href="/loja/regras">Regras da loja</a> para as compras contarem aqui.</p>}
        <Card>
          <CardHeader><CardTitle className="text-base">Nova verba</CardTitle></CardHeader>
          <CardContent>
            <Inline gap={3} align="end" wrap>
              <Stack gap={1} align="start"><Label htmlFor="orc-colecao">Coleção</Label><Input id="orc-colecao" list="orc-colecoes" maxLength={60} className="w-56!" value={nome} onChange={(e) => setNome(e.target.value)} /><datalist id="orc-colecoes">{colecoes.map((c) => <option key={c} value={c} />)}</datalist></Stack>
              <Stack gap={1} align="start"><Label htmlFor="orc-verba">Verba (R$)</Label><NumericInputPtBR id="orc-verba" className="w-36!" precision={2} value={verba} onChange={setVerba} /></Stack>
              <Button disabled={nome.trim() === '' || verba <= 0} onClick={() => void gravar(nome.trim(), verba).then((e) => { setErro(e); if (!e) { setNome(''); setVerba(0); } })}>Definir verba</Button>
            </Inline>
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Coleções</CardTitle></CardHeader>
          <CardContent>
            {linhas.length === 0
              ? <EmptyState icon="wallet" title="Nenhuma coleção com verba ou compra" description="Defina a verba da próxima coleção. As compras dela entram sozinhas na conta." />
              : <ul className="divide-y divide-border">{linhas.map((l) => <Linha key={`${l.colecao}-${l.verba ?? ''}`} l={l} />)}</ul>}
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

Orcamento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
