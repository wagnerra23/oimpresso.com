// @memcofre
//   tela: /atendimento/painel
//   stories: US-WA-335
//   permissao: whatsapp.settings.manage
import { useEffect, useState, type ReactNode } from 'react';
import { Deferred, Head, router } from '@inertiajs/react';
import { toast } from 'sonner';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import { Escolher } from '../CaixaUnificada/_components/Escolher';
import { duracao, horaCurta, pedir } from '../CaixaUnificada/_components/pedir';
import Ajustes, { type AjustesDoAtendimento, type Funcao } from './_components/Ajustes';
import Contratos, { type Contrato } from './_components/Contratos';

interface Resumo { abertos: number; resolvidos: number; sem_resposta: number; primeira_resposta_s: number | null; resolver_s: number | null; prazo_medidos: number; prazo_cumprido_pct: number | null; notas: number; nota_media: number | null }
interface AoVivo {
  filas: { fila: string; nome: string; esperando: number; em_atendimento: number; estourados: number; mais_antigo: string | null }[];
  equipe: { id: number; nome: string; situacao: 'presente' | 'ausente' | 'fora'; motivo: string | null; abertas: number }[];
}
interface Linha { chave: string | number | null; nome: string; abertos: number; resolvidos: number; resposta_s: number | null; prazo_cumprido_pct: number | null }
type Por = 'fila' | 'assunto' | 'responsavel_id' | 'contact_id';

interface Props {
  de: string; ate: string; por: Por;
  aoVivo: AoVivo;
  numeros?: { agora: Resumo; antes: Resumo };
  tabela?: Linha[];
  emRisco?: { contact_id: number; nome: string; motivos: string[] }[];
  amostra?: { id: number; conversation_id: number; contact_name: string | null; atendente: string | null; assunto: string | null; resolvido_em: string }[];
  contratos?: Contrato[];
  funcoes: Funcao[];
  ajustes: AjustesDoAtendimento;
  envioTravado?: boolean;
  canais?: { id: number; nome: string }[];
  artigosParaRever?: { id: number; titulo: string; desde: string }[];
  equipe: { id: number; nome: string }[];
}

const POR: { value: Por; label: string }[] = [
  { value: 'fila', label: 'Fila' }, { value: 'assunto', label: 'Assunto' }, { value: 'responsavel_id', label: 'Atendente' }, { value: 'contact_id', label: 'Cliente' },
];
// `min-w-0`: sem isso a tabela de um cartão alarga a coluna e a página passa da tela no celular.
const DOIS = 'grid gap-4 lg:grid-cols-2 [&>*]:min-w-0';
const TABELA = 'w-full text-sm sm:min-w-[26rem] [&_td]:pr-2 [&_th]:py-1 [&_th]:pr-2 [&_th]:align-bottom sm:[&_td]:pr-3 sm:[&_th]:pr-3 [&_tr>*:last-child]:pr-0';
const pct = (n: number | null) => (n === null ? '—' : `${n.toLocaleString('pt-BR')}%`);
const antes = (texto: string) => `Período anterior: ${texto}`;

function Bloco({ titulo, children, acao }: { titulo: string; children: ReactNode; acao?: ReactNode }) {
  return (
    <Card>
      <CardHeader><Inline justify="between" align="center" wrap gap={2}><CardTitle className="text-sm">{titulo}</CardTitle>{acao}</Inline></CardHeader>
      <CardContent>{children}</CardContent>
    </Card>
  );
}

export default function PainelDoAtendimento({ de, ate, por, aoVivo, numeros, tabela, emRisco, amostra, contratos, funcoes, ajustes, envioTravado = false, equipe, canais = [], artigosParaRever }: Props) {
  const [agora, setAgora] = useState(aoVivo);
  const [periodo, setPeriodo] = useState({ de, ate });
  const [saiu, setSaiu] = useState('');
  const [para, setPara] = useState('');
  const [avaliadas, setAvaliadas] = useState<number[]>([]);
  const [conferidos, setConferidos] = useState<number[]>([]);

  useEffect(() => {
    const t = setInterval(() => {
      if (document.visibilityState === 'visible') pedir<AoVivo>(route('atendimento.painel.ao_vivo')).then(setAgora).catch(() => { /* mantém o último quadro */ });
    }, 15000);
    return () => clearInterval(t);
  }, []);

  const ver = (mudou: Partial<{ de: string; ate: string; por: Por }>) =>
    router.get(route('atendimento.painel.index'), { ...periodo, por, ...mudou }, { preserveState: true, preserveScroll: true, only: ['de', 'ate', 'por', 'numeros', 'tabela', 'amostra'] });

  async function conferirArtigo(id: number) {
    try {
      await pedir(route('atendimento.painel.conferir_artigo', id), 'POST');
      setConferidos(c => [...c, id]);
    } catch (e) {
      toast.error((e as Error).message);
    }
  }

  async function avaliar(id: number, nota: number) {
    try {
      await pedir(route('atendimento.painel.revisar', id), 'POST', { nota });
      setAvaliadas(a => [...a, id]);
    } catch (e) {
      toast.error((e as Error).message);
    }
  }

  return (
    <>
      <Head title="Painel do atendimento" />
      <PageHeader
        title="Painel do atendimento"
        subtitle="Quem espera agora, como foi o período e o que está ligado."
        actions={(
          <form className="flex flex-wrap items-center gap-2" data-contract="painel-periodo" onSubmit={e => { e.preventDefault(); ver({}); }}>
            <div className="w-36"><Input type="date" value={periodo.de} max={periodo.ate} onChange={e => setPeriodo({ ...periodo, de: e.target.value })} aria-label="De" /></div>
            <span className="text-sm text-muted-foreground max-sm:hidden" aria-hidden>a</span>
            <div className="w-36"><Input type="date" value={periodo.ate} min={periodo.de} onChange={e => setPeriodo({ ...periodo, ate: e.target.value })} aria-label="Até" /></div>
            <Button type="submit" variant="outline">Ver</Button>
            <Button asChild variant="outline"><a href={route('atendimento.painel.exportar', { de, ate })}>Exportar</a></Button>
            <Button asChild variant="ghost"><a href={route('atendimento.caixa-unificada.index')}>Voltar às conversas</a></Button>
          </form>
        )}
      />

      <Stack gap={4} className="px-4 pb-7 pt-4 sm:px-6" data-contract="painel-corpo">
      <div className={DOIS}>
        <Bloco titulo="Agora, por fila">
          {agora.filas.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma fila cadastrada.</p> : (
            <div className="overflow-x-auto"><table className={TABELA} data-testid="painel-filas">
              <thead><tr className="text-left text-xs text-muted-foreground"><th className="py-1 font-medium">Fila</th><th className="font-medium">Esperando</th><th className="font-medium">Em atendimento</th><th className="font-medium">Fora do prazo</th><th className="font-medium max-sm:hidden">Mais antigo</th></tr></thead>
              <tbody>{agora.filas.map(f => (
                <tr key={f.fila} className="border-t"><td className="py-1.5">{f.nome}{f.mais_antigo && <span className="block text-xs text-muted-foreground sm:hidden">Mais antigo: {horaCurta(f.mais_antigo)}</span>}</td><td className={f.esperando > 0 ? 'font-semibold' : ''}>{f.esperando}</td><td>{f.em_atendimento}</td><td className={f.estourados > 0 ? 'font-semibold text-destructive' : ''}>{f.estourados}</td><td className="max-sm:hidden">{horaCurta(f.mais_antigo) || '—'}</td></tr>
              ))}</tbody>
            </table></div>
          )}
        </Bloco>
        <Bloco titulo="Equipe">
          {agora.equipe.length === 0 ? <p className="text-sm text-muted-foreground">Ninguém abriu a caixa ainda.</p> : (
            <ul className="text-sm">{agora.equipe.map(p => (
              <li key={p.id} className="flex items-center gap-2 border-t py-1.5 first:border-t-0">
                <span className={`h-2 w-2 rounded-full ${p.situacao === 'presente' ? 'bg-success' : p.situacao === 'ausente' ? 'bg-warning' : 'bg-muted-foreground/40'}`} aria-hidden />
                <span className="min-w-0 flex-1 truncate">{p.nome}</span>
                <span className="text-muted-foreground">{p.situacao === 'ausente' ? `Ausente${p.motivo ? `: ${p.motivo.toLowerCase()}` : ''}` : p.situacao === 'presente' ? 'Presente' : 'Fora'}</span>
                <span className="w-24 text-right">{p.abertas} {p.abertas === 1 ? 'aberta' : 'abertas'}</span>
              </li>
            ))}</ul>
          )}
        </Bloco>
      </div>

      <Deferred data="numeros" fallback={<Skeleton className="h-28 w-full" />}>
        <>{numeros && (
          <KpiGrid cols={4} className="max-sm:grid-cols-2">
            <KpiCard label="Atendimentos" value={numeros.agora.abertos} description={antes(String(numeros.antes.abertos))} />
            <KpiCard label="Primeira resposta" value={duracao(numeros.agora.primeira_resposta_s)} description={antes(duracao(numeros.antes.primeira_resposta_s))} />
            <KpiCard label="Respondidos no prazo" value={pct(numeros.agora.prazo_cumprido_pct)} description={antes(pct(numeros.antes.prazo_cumprido_pct))} />
            <KpiCard label="Satisfação" value={numeros.agora.nota_media === null ? '—' : numeros.agora.nota_media.toLocaleString('pt-BR')} description={antes(numeros.antes.nota_media === null ? '—' : numeros.antes.nota_media.toLocaleString('pt-BR'))} />
          </KpiGrid>
        )}</>
      </Deferred>

      <Bloco titulo="Onde estão os atendimentos" acao={<Segmented value={por} onValueChange={v => v && ver({ por: v as Por })} options={POR} />}>
        <Deferred data="tabela" fallback={<Skeleton className="h-24 w-full" />}>
          <>{!tabela?.length ? <EmptyState icon="inbox" title="Nenhum atendimento no período" description="Os atendimentos passam a ser contados a partir desta versão." /> : (
            <div className="overflow-x-auto"><table className={TABELA} data-testid="painel-tabela">
              <thead><tr className="text-left text-xs text-muted-foreground"><th className="py-1 font-medium">{POR.find(p => p.value === por)?.label}</th><th className="font-medium">Abertos</th><th className="font-medium">Resolvidos</th><th className="font-medium">Primeira resposta</th><th className="font-medium">No prazo</th></tr></thead>
              <tbody>{tabela.map(l => <tr key={String(l.chave)} className="border-t"><td className="py-1.5">{l.nome}</td><td>{l.abertos}</td><td>{l.resolvidos}</td><td>{duracao(l.resposta_s)}</td><td>{pct(l.prazo_cumprido_pct)}</td></tr>)}</tbody>
            </table></div>
          )}</>
        </Deferred>
      </Bloco>

      <div className={DOIS}>
        <Bloco titulo="Clientes que pedem atenção">
          <Deferred data="emRisco" fallback={<Skeleton className="h-24 w-full" />}>
            <>{!emRisco?.length ? <p className="text-sm text-muted-foreground">Nenhum sinal agora.</p> : (
              <ul className="text-sm" data-testid="painel-risco">{emRisco.slice(0, 15).map(c => <li key={c.contact_id} className="border-t py-1.5 first:border-t-0"><b className="font-medium">{c.nome}</b><span className="text-muted-foreground"> · {c.motivos.join(', ')}</span></li>)}</ul>
            )}</>
          </Deferred>
        </Bloco>
        <Bloco titulo="Conferir a qualidade">
          <Deferred data="amostra" fallback={<Skeleton className="h-24 w-full" />}>
            <>{!amostra?.filter(a => !avaliadas.includes(a.id)).length ? <p className="text-sm text-muted-foreground">Nada para conferir neste período.</p> : (
              <ul className="text-sm" data-testid="painel-amostra">{amostra.filter(a => !avaliadas.includes(a.id)).map(a => (
                <li key={a.id} className="flex flex-wrap items-center gap-2 border-t py-1.5 first:border-t-0">
                  <a className="min-w-0 flex-1 basis-40 truncate text-primary hover:underline" href={route('atendimento.caixa-unificada.index', { thread: a.conversation_id })}>{a.contact_name ?? 'Conversa'} · {a.atendente}</a>
                  <span role="group" aria-label="Nota de 1 a 5">{[1, 2, 3, 4, 5].map(n => <Button key={n} size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={() => avaliar(a.id, n)}>{n}</Button>)}</span>
                </li>
              ))}</ul>
            )}</>
          </Deferred>
        </Bloco>
      </div>

      {funcoes.some(f => f.chave === 'contratos' && f.ligada) && (
        <Bloco titulo="Contratos de suporte">
          <Deferred data="contratos" fallback={<Skeleton className="h-24 w-full" />}><Contratos lista={contratos ?? []} /></Deferred>
        </Bloco>
      )}

      {funcoes.some(f => f.chave === 'rever_artigos' && f.ligada) && (
        <Bloco titulo="Artigos para rever">
          <Deferred data="artigosParaRever" fallback={<Skeleton className="h-24 w-full" />}>
            <>{!artigosParaRever?.filter(x => !conferidos.includes(x.id)).length ? <p className="text-sm text-muted-foreground">Todos os artigos estão em dia.</p> : (
              <ul className="text-sm" data-testid="painel-artigos">{artigosParaRever.filter(x => !conferidos.includes(x.id)).map(x => (
                <li key={x.id} className="flex flex-wrap items-center gap-2 border-t py-1.5 first:border-t-0">
                  <span className="min-w-0 flex-1 basis-40 truncate">{x.titulo}<span className="text-muted-foreground"> · conferido em {x.desde.slice(0, 10).split('-').reverse().join('/')}</span></span>
                  <Button size="sm" variant="outline" onClick={() => conferirArtigo(x.id)}>Continua certo</Button>
                </li>
              ))}</ul>
            )}</>
          </Deferred>
        </Bloco>
      )}

      <Bloco titulo="Passar as conversas de quem saiu">
        <Stack gap={2}>
          <Inline gap={2} wrap align="center">
            <Escolher className="w-52" valor={saiu} onMudar={setSaiu} vazio="De quem" rotulo="De quem" opcoes={equipe} />
            <Escolher className="w-52" valor={para} onMudar={setPara} vazio="Voltar para a fila" rotulo="Para quem" opcoes={equipe.filter(p => String(p.id) !== saiu)} />
            <Button variant="outline" disabled={!saiu} onClick={() => router.post(route('atendimento.painel.transferir'), { de: Number(saiu), para: para ? Number(para) : null }, { preserveScroll: true, onSuccess: p => { setSaiu(''); toast.success((p.props as { flash?: { success?: string } }).flash?.success ?? 'Feito.'); }, onError: e => { toast.error(Object.values(e)[0] ?? 'Não deu certo.'); } })}>Passar</Button>
          </Inline>
          <p className="text-xs text-muted-foreground">Só vai para quem enxerga o canal da conversa. As outras voltam para a fila.</p>
        </Stack>
      </Bloco>

      <Bloco titulo="O que está ligado"><Ajustes funcoes={funcoes} ajustes={ajustes} equipe={equipe} envioTravado={envioTravado} canais={canais} /></Bloco>
      </Stack>
    </>
  );
}

PainelDoAtendimento.layout = (page: ReactNode) => <AppShellV2 title="Painel do atendimento">{page}</AppShellV2>;
