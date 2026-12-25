// @memcofre
//   tela: /crm/vendas
//   module: Crm
//   stories: US-CRM-108 (o que pede atenção hoje) · US-CRM-102 e US-CRM-113 (metas e números)
//   permissao: crm.funil.ver
//
// "Meu dia" de quem vende e os números de quem gerencia (PT-04 Dashboard). Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Vendedor vê só o que é dele quando a empresa ligou "Cada vendedor vê os seus".

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import KpiCard from '@/Components/shared/KpiCard';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmCartao, CrmMini, CrmPilula } from '../_components/CrmBlocos';
import { Campo, CrmCorpo } from '../_components/vendas';
import { brl, dataHora, inteiro, negocios } from '../_components/vendasUtil';

interface Hoje {
  tarefas: Array<{ id: number; negocio_id: number; negocio: string; titulo: string; vence_em: string; atrasada: boolean; responsavel: string }>;
  parados: Array<{ id: number; titulo: string; etapa: string; dias: number; valor: number; sem_tarefa: boolean; parado: boolean; sugestao: string }>;
  propostas: Array<{ id: number; negocio_id: number; titulo: string; motivo: string; responsavel?: string | null }>;
}
interface Pessoa { user_id: number; nome: string; meta: number; ganho: number; falta: number; previsto: number; pct: number | null; comissao: number }
interface Metas { mes: string; pessoas: Pessoa[]; equipes: Array<{ nome: string; meta: number; ganho: number; previsto: number }> }
interface Relatorio {
  criados: number; ganhos: { quantos: number; valor: number }; perdidos: { quantos: number; valor: number }; conversao_pct: number | null;
  motivos: Array<{ motivo: string; quantos: number; valor: number }>; motivos_por_vendedor: Array<{ quem: string; motivo: string; quantos: number }>; perdidos_por_etapa: Array<{ etapa: string; quantos: number }>;
  origens: Array<{ origem: string; campanha: string; quantos: number; ganhos: number; valor: number }>; indicacoes: Array<{ quem: string; quantos: number; ganhos: number; valor: number }>;
  etapas: Array<{ etapa: string; media_dias: number | null; passaram: number; seguiram_pct: number | null }>; primeiro_retorno: Array<{ quem: string; media_minutos: number | null; esperando: number; quantos: number }>;
}
interface Renovacao { id: number; cliente: string; em: string; dias: number; anos: number; por_mes: number | null }
interface Props { periodo: { de: string; ate: string }; tem_relatorios: boolean; so_os_meus: boolean; hoje?: Hoje; metas?: Metas | null; relatorio?: Relatorio | null; renovacoes?: Renovacao[] | null }

const tempo = (min: number | null) => (min === null ? 'Sem retorno ainda' : min < 60 ? `${min} min` : min < 1440 ? `${(min / 60).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} h` : `${(min / 1440).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} dias`);
const pct = (v: number | null) => (v === null ? '—' : `${v.toLocaleString('pt-BR')}%`);

function Lista({ 'data-contract': contrato, titulo, vazio, itens }: { 'data-contract': string; titulo: string; vazio: string; itens: Array<{ id: string; href: string; nome: string; nota: string; selo?: ReactNode }> }) {
  return (
    <CrmCartao data-contract={contrato} titulo={titulo} nota={itens.length ? String(itens.length) : undefined}>
      {itens.length === 0 ? <p className="m-0 py-2 text-sm text-muted-foreground">{vazio}</p> : (
        <ul className="m-0 list-none divide-y divide-border p-0">
          {itens.map((i) => (
            <li key={i.id} className="py-2.5 first:pt-0 last:pb-0">
              <Link href={i.href} className="block rounded-sm outline-none hover:text-primary focus-visible:ring-2 focus-visible:ring-ring">
                <Inline justify="between" align="start" gap={2}><span className="min-w-0 text-sm font-medium">{i.nome}</span>{i.selo}</Inline>
                <span className="block text-xs text-muted-foreground">{i.nota}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </CrmCartao>
  );
}

export default function VendasIndex({ periodo, tem_relatorios, so_os_meus, hoje, metas, relatorio, renovacoes }: Props) {
  const [p, setP] = useState(periodo);
  const r = relatorio;
  return (
    <Stack gap={0}>
      <CrmCabecalho aba={so_os_meus ? 'Meu dia' : 'Vendas de hoje'} acoes={<Button asChild variant="outline" size="sm"><Link href="/crm/funil">Abrir o funil</Link></Button>} />
      <CrmCorpo>
      <DeferredComErro data="hoje" titulo="Não foi possível carregar o que pede atenção." fallback={<Skeleton className="h-56 w-full" />}>
        <Grid fit="md" gap={4} className="items-start">
          <Lista data-contract="vendas-tarefas" titulo="Fazer hoje" vazio="Nada para hoje. Que tal marcar o próximo passo dos negócios abertos?" itens={(hoje?.tarefas ?? []).map((t) => ({
            id: `t${t.id}`, href: `/crm/negocios/${t.negocio_id}`, nome: t.titulo, nota: `${t.negocio}${so_os_meus ? '' : ` · ${t.responsavel}`}`, selo: <CrmPilula tom={t.atrasada ? 'neg' : 'mute'}>{dataHora(t.vence_em).slice(0, 5)} {dataHora(t.vence_em).slice(11)}</CrmPilula>,
          }))} />
          <Lista data-contract="vendas-propostas" titulo="Propostas para dar retorno" vazio="Nenhuma proposta esperando você." itens={(hoje?.propostas ?? []).map((o) => ({ id: `o${o.id}`, href: `/crm/negocios/${o.negocio_id}`, nome: o.titulo, nota: o.motivo }))} />
          <Lista data-contract="vendas-parados" titulo="Negócios sem próximo passo" vazio="Todo negócio aberto tem tarefa e está no prazo." itens={(hoje?.parados ?? []).map((d) => ({
            id: `d${d.id}`, href: `/crm/negocios/${d.id}`, nome: d.titulo, nota: `${d.etapa} · ${brl(d.valor)}. ${d.sugestao}`, selo: <CrmPilula tom={d.parado ? 'warn' : 'mute'}>{d.parado ? `parado há ${d.dias} dias` : 'sem tarefa'}</CrmPilula>,
          }))} />
        </Grid>
      </DeferredComErro>

      {tem_relatorios && (
        <>
          <Inline asChild gap={3} wrap align="end" data-contract="vendas-periodo">
            <form onSubmit={(e) => { e.preventDefault(); router.get('/crm/vendas', p, { preserveScroll: true, preserveState: true }); }}>
              <Campo id="de" rotulo="De"><Input id="de" type="date" value={p.de} max={p.ate} onChange={(e) => setP({ ...p, de: e.target.value })} /></Campo>
              <Campo id="ate" rotulo="Até"><Input id="ate" type="date" value={p.ate} min={p.de} onChange={(e) => setP({ ...p, ate: e.target.value })} /></Campo>
              <Button type="submit" variant="outline">Ver período</Button>
            </form>
          </Inline>
          <DeferredComErro data={renovacoes === null ? ['metas', 'relatorio'] : ['metas', 'relatorio', 'renovacoes']} titulo="Não foi possível carregar os números." fallback={<Skeleton className="h-96 w-full" />}>
            {r && metas && (
              <Stack gap={4}>
                <Grid cols={2} gap={3} className="lg:grid-cols-4" data-contract="vendas-numeros">
                  <KpiCard label="Vendido" value={brl(r.ganhos.valor)} description={r.ganhos.quantos === 1 ? '1 negócio ganho' : `${inteiro(r.ganhos.quantos)} negócios ganhos`} tone="success" />
                  <KpiCard label="Negócios novos" value={inteiro(r.criados)} description="criados no período" />
                  <KpiCard label="Fecham" value={pct(r.conversao_pct)} description="ganhos entre os que terminaram" />
                  <KpiCard label="Perdido" value={brl(r.perdidos.valor)} description={negocios(r.perdidos.quantos)} />
                </Grid>
                <CrmCartao data-contract="vendas-metas" titulo={`Metas de ${metas.mes.slice(5)}/${metas.mes.slice(0, 4)}`}>
                  <CrmMini cabecalho={['Vendedor', 'Meta', 'Vendido', 'Falta', 'Previsão', '%', 'Comissão']} vazio="Sem meta e sem venda no mês. A meta fica em Ajustes de venda."
                    linhas={metas.pessoas.map((x) => [x.nome, x.meta ? brl(x.meta) : '—', brl(x.ganho), brl(x.falta), brl(x.previsto), pct(x.pct), brl(x.comissao)])} />
                  {metas.equipes.length > 0 && <div className="mt-4"><CrmMini cabecalho={['Equipe', 'Meta', 'Vendido', 'Previsão']} linhas={metas.equipes.map((x) => [x.nome, brl(x.meta), brl(x.ganho), brl(x.previsto)])} /></div>}
                </CrmCartao>
                <Grid cols={1} gap={4} className="items-start lg:grid-cols-2">
                  <CrmCartao data-contract="vendas-origens" titulo="De onde vieram"><CrmMini cabecalho={['Origem', 'Novos', 'Ganhos', 'Vendido']} linhas={r.origens.map((x) => [x.campanha ? `${x.origem} · ${x.campanha}` : x.origem, inteiro(x.quantos), inteiro(x.ganhos), brl(x.valor)])} /></CrmCartao>
                  <CrmCartao data-contract="vendas-motivos" titulo="Por que perdemos"><CrmMini cabecalho={['Motivo', 'Negócios', 'Valor']} vazio="Nenhum negócio perdido no período." linhas={r.motivos.map((x) => [x.motivo, inteiro(x.quantos), brl(x.valor)])} />
                    {!so_os_meus && r.motivos_por_vendedor.length > 0 && <div className="mt-4"><CrmMini cabecalho={['Vendedor', 'Motivo', 'Negócios']} linhas={r.motivos_por_vendedor.map((x) => [x.quem, x.motivo, inteiro(x.quantos)])} /></div>}
                    {r.perdidos_por_etapa.length > 0 && <div className="mt-4"><CrmMini cabecalho={['Etapa em que perdeu', 'Negócios']} linhas={r.perdidos_por_etapa.map((x) => [x.etapa, inteiro(x.quantos)])} /></div>}
                  </CrmCartao>
                  <CrmCartao data-contract="vendas-etapas" titulo="Tempo em cada etapa"><CrmMini cabecalho={['Etapa', 'Média', 'Passaram', 'Seguiram']} linhas={r.etapas.map((x) => [x.etapa, x.media_dias === null ? '—' : `${x.media_dias.toLocaleString('pt-BR')} dias`, inteiro(x.passaram), pct(x.seguiram_pct)])} /></CrmCartao>
                  <CrmCartao data-contract="vendas-retorno" titulo="Primeiro retorno"><CrmMini cabecalho={['Vendedor', 'Tempo médio', 'Esperando']} linhas={r.primeiro_retorno.map((x) => [x.quem, tempo(x.media_minutos), inteiro(x.esperando)])} /></CrmCartao>
                  <CrmCartao data-contract="vendas-indicacoes" titulo="Quem indicou"><CrmMini cabecalho={['Cliente', 'Indicados', 'Ganhos', 'Vendido']} vazio="Nenhuma indicação no período." linhas={r.indicacoes.map((x) => [x.quem, inteiro(x.quantos), inteiro(x.ganhos), brl(x.valor)])} /></CrmCartao>
                  {renovacoes && <CrmCartao data-contract="vendas-renovacoes" titulo="Renovação e reajuste em 60 dias"><CrmMini cabecalho={['Cliente', 'Faz aniversário', 'Anos', 'Hoje, por mês']} vazio="Nenhuma mensalidade faz aniversário nos próximos 60 dias." linhas={renovacoes.map((x) => [x.cliente, `${x.em} (${x.dias} dias)`, inteiro(x.anos), x.por_mes === null ? '' : brl(x.por_mes)])} /></CrmCartao>}
                </Grid>
              </Stack>
            )}
          </DeferredComErro>
        </>
      )}
      </CrmCorpo>
    </Stack>
  );
}

VendasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
