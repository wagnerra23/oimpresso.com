// Loja/Previsao — Previsão de compra (/loja/previsao), UC-VLOJ-475 a 477. Chave `previsao_de_compra`. A conta é do servidor
// (App\Services\Loja\PrevisaoDeCompra) e a tela mostra cada parte dela. A requisição sai por POST /purchase-requisition.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import SubNav from '@/Components/shared/SubNav';
import { Inline, Stack } from '@/Components/layout';
import { corpoDaRequisicao } from '../MinimoMaximo/_components/compra';
import BuscaDePeca from '../_shared/BuscaDePeca';
import { EscolhaDoFiltro } from '../_shared/Filtros';
import Tabela from '../_shared/Tabela';
import { dia, qtd, semVazios } from '../_shared/texto';
import { enviarJson } from '../_shared/transferencia';

export interface LinhaPrevista { variation_id: number; product_id: number; produto: string; grade: string; sku: string; vendeu: number; sem_peca: number; epoca: number; previsao: number; saldo: number; vem: number; quantidade: number }
interface Previsao { lojas: { loja: { id: number; nome: string }; pecas: number; total: number; linhas: LinhaPrevista[] }[]; epocas: { categoria: string; fator: number; com_historico: boolean }[] }
interface Parecida { chegou: string | null; dias: number; lojas: { loja: string; pecas: number; tamanhos: { tamanho: string; vendeu: number; comprar: number; parte: number }[] }[] }
export interface PrevisaoProps { filtros: { loja: number | null; categoria: number | null; dias: number }; lojas: Record<string, string>; categorias: Record<string, string>; podeRequisitar: boolean; dados?: Previsao }

function Prevista({ dados, podeRequisitar, dias }: { dados?: Previsao; podeRequisitar: boolean; dias: number }) {
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  if (!dados) return null;
  if (dados.lojas.length === 0) return <EmptyState icon="search-x" title="Sem venda para prever" description="Nenhuma peça vendeu nos últimos 90 dias nesta loja e categoria. Para peça nova, use a aba Peça nova." />;
  const pedir = async (l: Previsao['lojas'][number]) => {
    setOcupado(true);
    try {
      const r = await enviarJson<{ ref_no?: string }>('/purchase-requisition', corpoDaRequisicao({ loja: l.loja, linhas: l.linhas.filter((x) => x.quantidade > 0) }));
      setAviso({ ok: true, texto: `Requisição ${r.ref_no ?? ''} gerada para ${l.loja.nome}. Quem compra aprova.` });
      router.reload({ only: ['dados'] });
    } catch (e) {
      setAviso({ ok: false, texto: e instanceof Error ? e.message : String(e) });
    } finally {
      setOcupado(false);
    }
  };
  return (
    <Stack gap={4} align="stretch">
      <details className="rounded-md border border-border p-3 text-sm">
        <summary>Como a conta é feita</summary>
        <p>O que vendeu em 90 dias, dividido pelos dias em que havia peça, vezes {dias} dias, vezes a época do ano. Disso saem o saldo e o que já vem.</p>
        <ul>{dados.epocas.map((e) => <li key={e.categoria}>{e.categoria}: {e.com_historico ? `época ${qtd(e.fator)} (vendas do ano passado)` : 'sem histórico do ano passado, época 1'}</li>)}</ul>
      </details>
      {aviso && <p role={aviso.ok ? 'status' : 'alert'} className="text-sm">{aviso.texto}</p>}
      {dados.lojas.map((l) => (
        <Card key={l.loja.id}>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">{l.loja.nome}: comprar {qtd(l.pecas)} {l.pecas === 1 ? 'peça' : 'peças'}</CardTitle>
              {podeRequisitar && l.linhas.some((x) => x.quantidade > 0) && <Button size="sm" disabled={ocupado} aria-label={`Gerar requisição para ${l.loja.nome}`} onClick={() => void pedir(l)}>Gerar requisição de compra</Button>}
            </Inline>
          </CardHeader>
          <CardContent>
            {l.total > l.linhas.length && <p role="status" className="pb-2 text-sm">Mostrando {l.linhas.length} de {l.total} tamanhos, e a requisição leva só estes. EscolhaDoFiltro uma categoria para ver o resto.</p>}
            <Tabela legenda={`Previsão de ${l.loja.nome}`} linhas={l.linhas} chave={(x) => x.variation_id} colunas={[
              { titulo: 'Peça', ver: (x) => x.produto }, { titulo: 'Tamanho e cor', ver: (x) => x.grade || '—' }, { titulo: 'Vendeu em 90 dias', numero: true, ver: (x) => qtd(x.vendeu) }, { titulo: 'Dias em falta', numero: true, ver: (x) => x.sem_peca },
              { titulo: 'Época', numero: true, ver: (x) => qtd(x.epoca) }, { titulo: `Previsão ${dias} dias`, numero: true, ver: (x) => qtd(x.previsao) }, { titulo: 'Saldo', numero: true, ver: (x) => qtd(x.saldo) }, { titulo: 'Já vem', numero: true, ver: (x) => qtd(x.vem) },
              { titulo: 'Comprar', numero: true, ver: (x) => <strong>{qtd(x.quantidade)}</strong> },
            ]} />
          </CardContent>
        </Card>
      ))}
    </Stack>
  );
}

function PecaNova({ dias }: { dias: number }) {
  const [peca, setPeca] = useState<{ product_id: number; peca: string } | null>(null);
  const [ajuste, setAjuste] = useState(100);
  const [r, setR] = useState<Parecida | null>(null);
  const [erro, setErro] = useState('');
  async function ver() {
    if (!peca) return;
    try {
      const res = await fetch(`/loja/previsao/parecida?product_id=${peca.product_id}&dias=${dias}&ajuste=${ajuste}`, { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error();
      setR((await res.json()) as Parecida);
      setErro('');
    } catch {
      setErro('Não deu para calcular. Confira o ajuste (de 10 a 500%) e tente de novo.');
    }
  }
  return (
    <Stack gap={3} align="stretch">
      <p className="text-sm text-muted-foreground">Peça nova não tem venda. EscolhaDoFiltro uma parecida que já vendeu: a conta usa os primeiros {dias} dias dela.</p>
      <BuscaDePeca url="/loja/previsao/pecas" rotulo="Peça parecida" escolhida={peca?.peca ?? null} onEscolher={(p) => { setPeca(p); setR(null); }} />
      <Inline gap={3} align="end" wrap>
        <Stack gap={1} align="start"><Label htmlFor="prev-ajuste">Espero vender (% da parecida)</Label><NumericInputPtBR id="prev-ajuste" className="w-28" precision={0} value={ajuste} onChange={setAjuste} /></Stack>
        <Button disabled={!peca} onClick={() => void ver()}>Calcular a grade</Button>
      </Inline>
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      {r && r.lojas.length === 0 && <EmptyState icon="search-x" title="Essa peça não serve de base" description="Ela não tem entrada registrada, ou não vendeu nos primeiros dias." />}
      {r && r.lojas.length > 0 && <p className="text-sm">{peca?.peca} chegou em {dia(r.chegou ?? '')}. Contados {r.dias} dias.</p>}
      {r?.lojas.map((l) => (
        <Stack key={l.loja} gap={1} align="stretch">
          <h3 className="text-sm font-semibold">{l.loja}: {qtd(l.pecas)} peças</h3>
          <Tabela legenda={`Grade para ${l.loja}`} linhas={l.tamanhos} chave={(t) => t.tamanho} colunas={[{ titulo: 'Tamanho', ver: (t) => t.tamanho }, { titulo: 'A parecida vendeu', numero: true, ver: (t) => qtd(t.vendeu) }, { titulo: 'Parte', numero: true, ver: (t) => `${qtd(t.parte)}%` }, { titulo: 'Comprar', numero: true, ver: (t) => <strong>{t.comprar}</strong> }]} />
        </Stack>
      ))}
    </Stack>
  );
}

export default function PrevisaoDeCompra({ filtros, lojas, categorias, podeRequisitar, dados }: PrevisaoProps) {
  const [aba, setAba] = useState('previsao');
  const navegar = (m: Partial<PrevisaoProps['filtros']>) => router.get('/loja/previsao', semVazios({ ...filtros, ...m }), { preserveScroll: true, preserveState: true });
  return (
    <>
      <Head title="Previsão de compra" />
      <PageHeader title="Previsão de compra" subtitle="Quanto comprar de cada tamanho, por loja, com a conta à mostra." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <SubNav ariaLabel="Previsão de compra" value={aba} onChange={setAba} items={[{ value: 'previsao', label: 'Peças que já vendem' }, { value: 'nova', label: 'Peça nova' }]} />
        <Inline gap={3} align="end" wrap>
          <EscolhaDoFiltro rotulo="Comprar para" valor={filtros.dias} opcoes={[{ id: 30, nome: '30 dias' }, { id: 45, nome: '45 dias' }, { id: 60, nome: '60 dias' }, { id: 90, nome: '90 dias' }]} mudar={(v) => navegar({ dias: Number(v) })} largura="w-36" />
          {aba === 'previsao' && Object.keys(lojas).length > 1 && <EscolhaDoFiltro rotulo="Loja" valor={filtros.loja} opcoes={lojas} todas="Todas" mudar={(v) => navegar({ loja: v ? Number(v) : null })} />}
          {aba === 'previsao' && Object.keys(categorias).length > 0 && <EscolhaDoFiltro rotulo="Categoria" valor={filtros.categoria} opcoes={categorias} todas="Todas" mudar={(v) => navegar({ categoria: v ? Number(v) : null })} />}
        </Inline>
        {aba === 'previsao' ? <DeferredComErro data="dados" fallback={<Skeleton className="h-64 w-full" />}><Prevista dados={dados} podeRequisitar={podeRequisitar} dias={filtros.dias} /></DeferredComErro> : <PecaNova key={filtros.dias} dias={filtros.dias} />}
      </Stack>
    </>
  );
}

PrevisaoDeCompra.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
