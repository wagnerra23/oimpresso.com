// Loja/Resumo — Resumo da loja (/loja/resumo). O dia (chave `resumo_da_loja`) e os tamanhos acabando (chave `aviso_de_tamanho`),
// UC-VLOJ-462 a 464. A conta e a frase são do servidor; a requisição sai por POST /purchase-requisition, a rota que já existe.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Dia, EscolhaDoFiltro } from '../_shared/Filtros';
import Tabela from '../_shared/Tabela';
import { brl, qtd, semVazios } from '../_shared/texto';
import { enviarJson } from '../_shared/transferencia';
import { corpoDaRequisicao } from '../MinimoMaximo/_components/compra';

interface Resumo {
  dia: string; vendas: number; vendido: number; devolvido: number; ticket: number | null; antes: number; variacao: number | null;
  mais_vendidas: { nome: string; pecas: number }[]; pendencias: string[]; frase: string;
}
export interface LinhaAcabando { variation_id: number; product_id: number; produto: string; grade: string; sku: string; situacao: 'acabou' | 'acabando'; saldo: number; vendeu: number; dura: number; a_caminho: number; quantidade: number }
interface Tamanhos { acabou: number; acabando: number; lojas: { loja: { id: number; nome: string }; pecas: number; linhas: LinhaAcabando[] }[] }
export interface ResumoProps {
  filtros: { dia: string; loja: number | null }; lojas: Record<string, string>; resumo: Resumo | null; tamanhos?: Tamanhos | null; comTamanhos: boolean; podeRequisitar: boolean;
}

function Acabando({ tamanhos, podeRequisitar }: { tamanhos?: Tamanhos | null; podeRequisitar: boolean }) {
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  if (!tamanhos) return null;
  const gerar = async (l: Tamanhos['lojas'][number]) => {
    setOcupado(true);
    try {
      const linhas = l.linhas.filter((x) => x.quantidade > 0);
      const r = await enviarJson<{ ref_no?: string }>('/purchase-requisition', corpoDaRequisicao({ loja: l.loja, linhas }));
      setAviso({ ok: true, texto: `Requisição ${r.ref_no ?? ''} gerada para ${l.loja.nome}. Quem compra aprova.` });
      router.reload({ only: ['tamanhos'] });
    } catch (e) {
      setAviso({ ok: false, texto: e instanceof Error ? e.message : String(e) });
    } finally {
      setOcupado(false);
    }
  };
  if (tamanhos.lojas.length === 0) return <EmptyState icon="check" title="Nenhum tamanho em falta" description="Tudo que vendeu nos últimos 30 dias tem saldo para mais de uma semana." />;
  return (
    <Stack gap={4} align="stretch">
      {aviso && <p role={aviso.ok ? 'status' : 'alert'} className="text-sm">{aviso.texto}</p>}
      {tamanhos.lojas.map((l) => (
        <Card key={l.loja.id}>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">{l.loja.nome}</CardTitle>
              {podeRequisitar && l.pecas > 0 && <Button size="sm" disabled={ocupado} aria-label={`Pedir reposição para ${l.loja.nome}`} onClick={() => void gerar(l)}>Pedir {qtd(l.pecas)} {l.pecas === 1 ? 'peça' : 'peças'}</Button>}
            </Inline>
          </CardHeader>
          <CardContent>
            <Tabela legenda={`Tamanhos acabando em ${l.loja.nome}`} linhas={l.linhas} chave={(x) => x.variation_id} colunas={[
              { titulo: 'Peça', ver: (x) => x.produto }, { titulo: 'Tamanho e cor', ver: (x) => x.grade || '—' },
              { titulo: 'Situação', ver: (x) => <Badge variant={x.situacao === 'acabou' ? 'destructive' : 'secondary'}>{x.situacao === 'acabou' ? 'Acabou' : `Dura ${x.dura} ${x.dura === 1 ? 'dia' : 'dias'}`}</Badge> },
              { titulo: 'Saldo', numero: true, ver: (x) => qtd(x.saldo) }, { titulo: 'Vendeu em 30 dias', numero: true, ver: (x) => qtd(x.vendeu) },
              { titulo: 'Já vem', numero: true, ver: (x) => qtd(x.a_caminho) }, { titulo: 'Pedir', numero: true, ver: (x) => <strong>{qtd(x.quantidade)}</strong> },
            ]} />
          </CardContent>
        </Card>
      ))}
    </Stack>
  );
}

export default function ResumoDaLoja({ filtros, lojas, resumo, tamanhos, comTamanhos, podeRequisitar }: ResumoProps) {
  const navegar = (m: Partial<ResumoProps['filtros']>) => router.get('/loja/resumo', semVazios({ ...filtros, ...m }), { preserveScroll: true });
  return (
    <>
      <Head title="Resumo da loja" />
      <PageHeader title="Resumo da loja" subtitle={resumo?.frase ?? 'Os tamanhos que vendem e estão acabando.'} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={3} align="end" wrap>
          {resumo && <Dia rotulo="Dia" valor={filtros.dia} mudar={(dia) => navegar({ dia })} />}
          {Object.keys(lojas).length > 1 && <EscolhaDoFiltro rotulo="Loja" valor={filtros.loja} opcoes={lojas} todas="Todas" mudar={(v) => navegar({ loja: v ? Number(v) : null })} />}
        </Inline>
        {resumo && (
          <>
            <Grid fit="sm" gap={3}>
              <KpiCard label="Vendido" value={brl(resumo.vendido)} description={resumo.devolvido > 0 ? `Já sem ${brl(resumo.devolvido)} devolvidos` : undefined} />
              <KpiCard label="Vendas" value={String(resumo.vendas)} />
              <KpiCard label="Ticket médio" value={resumo.ticket === null ? 'Sem vendas' : brl(resumo.ticket)} description={resumo.devolvido > 0 ? 'Antes das devoluções' : undefined} />
              <KpiCard label="Mesmo dia da semana passada" value={brl(resumo.antes)} description={resumo.variacao === null ? undefined : `${resumo.variacao >= 0 ? '+' : ''}${qtd(resumo.variacao)}%`} />
            </Grid>
            <Grid fit="sm" gap={4}>
              <Card>
                <CardHeader><CardTitle className="text-base">O que mais saiu</CardTitle></CardHeader>
                <CardContent>
                  {resumo.mais_vendidas.length === 0 ? <p className="text-sm text-muted-foreground">Nada vendido neste dia.</p> : (
                    <ol className="divide-y divide-border">{resumo.mais_vendidas.map((p) => <li key={p.nome} className="py-2 text-sm"><Inline justify="between" gap={3}><span>{p.nome}</span><strong className="tabular-nums">{qtd(p.pecas)}</strong></Inline></li>)}</ol>
                  )}
                </CardContent>
              </Card>
              <Card>
                <CardHeader><CardTitle className="text-base">Pendências de agora</CardTitle></CardHeader>
                <CardContent>
                  {resumo.pendencias.length === 0 ? <p className="text-sm text-muted-foreground">Nada pendente.</p> : <ul className="divide-y divide-border">{resumo.pendencias.map((p) => <li key={p} className="py-2 text-sm">{p}</li>)}</ul>}
                </CardContent>
              </Card>
            </Grid>
          </>
        )}
        {comTamanhos && (
          <Stack gap={2} align="stretch">
            <h2 className="text-base font-semibold">Tamanhos acabando</h2>
            <DeferredComErro data="tamanhos" fallback={<Skeleton className="h-40 w-full" />}><Acabando tamanhos={tamanhos} podeRequisitar={podeRequisitar} /></DeferredComErro>
          </Stack>
        )}
      </Stack>
    </>
  );
}

ResumoDaLoja.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
