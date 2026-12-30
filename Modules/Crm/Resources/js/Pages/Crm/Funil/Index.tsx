// @memcofre
//   tela: /crm/funil
//   module: Crm
//   stories: US-CRM-092 (FunilController · ADR 0441)
//   permissao: crm.funil.ver (ver) · crm.funil.editar (criar e mover)
//
// Funil de vendas em kanban (PT-05). Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Felipe/erp-shell-v2/crm-page.jsx (kanban com drag, drawer).
// Mover para Ganho ou Perdido pede confirmação: depois disso o negócio não muda mais de etapa.
//
// Onda F de usabilidade (2026-12-14): mover recusado pelo servidor avisa (toast com o motivo) e recarrega
// o quadro, erros do Novo negócio ligados ao campo, "Criar negócio" desativado diz o que falta, e carga
// adiada que falha com "Tentar de novo".
//
// Onda F-backend (2026-12-14, UC-CRMFN-06): busca por título/cliente e filtro por responsável no servidor
// (`?q=` · `?responsavel=`). O total de cada coluna é a soma dos cartões que ela mostra; os indicadores do
// topo seguem do funil inteiro (o resumo não é filtrado) e a tela avisa quando há filtro ligado.

//
// US-CRM-100 a 103 (2026-12-24): soma e quantidade da coluna vêm do banco (a etapa mostra os primeiros cartões e diz
// quantos faltam); com as funções ligadas, funis próprios, motivo da perda, prazo da etapa, próxima tarefa, planilha,
// vários de uma vez e conversa do WhatsApp que vira negócio. Desligadas, o quadro é o de antes.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { Download, ListChecks, MessageCircle } from 'lucide-react';
import { PageHeaderPrimary } from '@/Components/PageHeader';
import CrmCabecalho from '../_components/CrmCabecalho';
import KpiCard from '@/Components/shared/KpiCard';
import KanbanDndProvider from '@/Components/shared/KanbanDndProvider';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import { BRL, FunilColuna, NegocioCard, type Coluna, type Etapa, type Negocio } from './_components/FunilQuadro';
import { FecharNegocio, type DadosDoFechamento } from './_components/FecharNegocio';
import { BarraDeVarios, ConversasSemNegocio } from './_components/FunilAcoes';
import { CrmCorpo, Escolha } from '../_components/vendas';
import { negocios as emNegocios } from '../_components/vendasUtil';
import { useCockpit } from '@/Hooks/useCockpit';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';

const ROTA = '/crm/funil';
const TODOS = '__todos';

interface ResumoEtapa { count: number; valor_total: number; valor_ponderado: number }
interface Resumo { por_etapa: Record<string, ResumoEtapa>; previsao_mes: number }
interface Opcao { value: string; label: string }
type Filtros = { q?: string; responsavel?: string; funil?: string };
const SO_O_QUADRO = ['negocios', 'colunas', 'resumo'];
interface Props {
  etapas: Etapa[];
  pode_editar: boolean;
  filtros?: Filtros;
  responsaveis?: Opcao[];
  negocios?: Negocio[];
  colunas?: Record<string, Coluna>;
  funis?: Opcao[];
  /** Função "Negócio completo" ligada na empresa. */
  completo?: boolean;
  motivos?: Record<string, string>;
  pode_gerir?: boolean;
  pede_prometido?: boolean;
  equipe?: Opcao[];
  resumo?: Resumo;
}

interface Movimento { negocio: Negocio; para: Etapa }

export default function FunilIndex({
  etapas, pode_editar, filtros = {}, responsaveis, negocios, resumo, colunas, funis = [], completo = false, motivos = {}, pode_gerir = false, pede_prometido = false, equipe = [],
}: Props) {
  const cockpit = useCockpit();
  const [busca, setBusca] = useState(filtros.q ?? '');
  const filtrado = !!(filtros.q || filtros.responsavel);
  const filtrar = (mudanca: Filtros) => {
    const proximo = { ...filtros, ...mudanca };
    const limpo = Object.fromEntries(Object.entries(proximo).filter(([, v]) => v));
    router.get(ROTA, limpo, { preserveState: true, preserveScroll: true, replace: true, only: ['negocios', 'colunas', 'filtros'] });
  };
  const [aberto, setAberto] = useState<Negocio | null>(null);
  const [novoAberto, setNovoAberto] = useState(false);
  const [confirmar, setConfirmar] = useState<Movimento | null>(null);
  const [escolhidos, setEscolhidos] = useState<ReadonlySet<number> | null>(null);
  const [conversas, setConversas] = useState(false);
  const escolher = (id: number, sim: boolean) => setEscolhidos((a) => {
    const novo = new Set(a ?? []);
    if (sim) novo.add(id); else novo.delete(id);
    return novo;
  });

  const porEtapa = useMemo(() => {
    const m: Record<string, Negocio[]> = {};
    etapas.forEach((e) => { m[e.id] = []; });
    (negocios ?? []).forEach((n) => { (m[n.etapa] ??= []).push(n); });
    return m;
  }, [etapas, negocios]);

  const mover = useCallback((negocio: Negocio, para: Etapa, fechamento: DadosDoFechamento = {}) => {
    router.patch(`${ROTA}/${negocio.id}/etapa`, { etapa: para.id, ...fechamento }, {
      preserveScroll: true, preserveState: true, only: SO_O_QUADRO,
      onSuccess: () => setAberto(null),
      // Servidor recusou: o card volta para a etapa gravada e a pessoa sabe por quê.
      onError: (e) => {
        toast.error(`Não foi possível mover “${negocio.titulo}” para ${para.rotulo}. ${Object.values(e)[0] ?? 'Tente de novo.'}`);
        router.reload({ only: SO_O_QUADRO });
      },
    });
  }, []);

  const pedirMovimento = useCallback((negocio: Negocio, paraId: string) => {
    const para = etapas.find((e) => e.id === paraId);
    if (!para || negocio.etapa === paraId) return;
    // Ganho e Perdido são finais: confirma antes (PT-05 R4).
    if (para.terminal) setConfirmar({ negocio, para });
    else mover(negocio, para);
  }, [etapas, mover]);

  const onMove = useCallback((id: number, _de: string, para: string, negocio: Negocio) => {
    void id;
    pedirMovimento(negocio, para);
  }, [pedirMovimento]);

  const r = resumo?.por_etapa;
  const ganhos = r?.ganho?.count ?? 0;
  const fechados = ganhos + (r?.perdido?.count ?? 0);
  const abertos = (r ? Object.entries(r).filter(([k]) => k !== 'totais' && k !== 'ganho' && k !== 'perdido') : [])
    .reduce((acc, [, v]) => ({ n: acc.n + v.count, valor: acc.valor + v.valor_total }), { n: 0, valor: 0 });

  return (
    <Stack gap={0}>
      <CrmCabecalho
        aba="Funil"
        acoes={
          <>
            {completo && pode_editar && (
              <Button variant="outline" size="sm" onClick={() => setConversas(true)}><MessageCircle aria-hidden /> Do WhatsApp</Button>
            )}
            {pode_editar && <PageHeaderPrimary label="Novo negócio" onClick={() => setNovoAberto(true)} />}
          </>
        }
      />

      <CrmCorpo>
      <DeferredComErro data="resumo" titulo="Não foi possível carregar os indicadores do funil." fallback={<Skeleton className="h-24 w-full" />}>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4" data-contract="funil-indicadores">
          <KpiCard label="Em aberto" value={BRL.format(abertos.valor)} description={emNegocios(abertos.n)} />
          <KpiCard label="Ganhos" value={BRL.format(r?.ganho?.valor_total ?? 0)} description={emNegocios(ganhos)} tone="success" />
          <KpiCard label="Taxa de conversão" value={fechados > 0 ? `${Math.round((ganhos / fechados) * 100)}%` : '—'} description="ganhos entre os fechados" />
          <KpiCard label="Previsão do mês" value={BRL.format(resumo?.previsao_mes ?? 0)} description="valor × chance da etapa" />
        </div>
      </DeferredComErro>

      <Inline gap={2} wrap data-contract="funil-filtros">
        {funis.length > 1 && (
          <Escolha rotulo="Funil" valor={filtros.funil ?? ''} vazio={funis[0]?.label ?? 'Vendas'} className="h-8 w-[180px]" opcoes={funis.slice(1)}
            aoMudar={(v) => router.get(ROTA, v ? { funil: v } : {}, { preserveScroll: true })} />
        )}
        <form className="w-full sm:w-[240px]" onSubmit={(e) => { e.preventDefault(); filtrar({ q: busca.trim() || undefined }); }}>
          <Input type="search" aria-label="Buscar negócio por título ou cliente" placeholder="Buscar por título ou cliente"
            className="h-8" value={busca} onChange={(e) => setBusca(e.target.value)} />
        </form>
        <DeferredComErro data="responsaveis" titulo="Não foi possível carregar os responsáveis." fallback={<Skeleton className="h-8 w-[200px]" />}>
          <div className="w-[200px]">
          <Select value={filtros.responsavel || TODOS} onValueChange={(v) => filtrar({ responsavel: v === TODOS ? undefined : v })}>
            <SelectTrigger aria-label="Responsável" className="h-8 w-full"><SelectValue /></SelectTrigger>
            <SelectContent container={cockpit}>
              <SelectItem value={TODOS}>Todos os responsáveis</SelectItem>
              {(responsaveis ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>
          </div>
        </DeferredComErro>
        {filtrado ? (
          <>
            <Button variant="ghost" size="sm" onClick={() => { setBusca(''); filtrar({ q: undefined, responsavel: undefined }); }}>Limpar filtros</Button>
            <span className="text-xs text-muted-foreground">Os indicadores acima são do funil inteiro; o quadro e o total de cada coluna seguem o filtro.</span>
          </>
        ) : null}
        {completo && (
          <Inline gap={2} className="ml-auto">
            {pode_editar && !escolhidos && (
              <Button variant="outline" size="sm" onClick={() => setEscolhidos(new Set())}><ListChecks aria-hidden /> Escolher vários</Button>
            )}
            <Button asChild variant="outline" size="sm">
              <a href={`${ROTA}/exportar?${new URLSearchParams(Object.entries({ q: filtros.q, funil: filtros.funil, responsavel: filtros.responsavel }).filter((x): x is [string, string] => !!x[1]))}`}><Download aria-hidden /> Baixar planilha</a>
            </Button>
          </Inline>
        )}
      </Inline>

      {escolhidos && (
        <BarraDeVarios ids={[...escolhidos]} etapas={etapas} motivos={motivos} equipe={equipe} podeGerir={pode_gerir}
          onPronto={() => setEscolhidos(new Set())} onSair={() => setEscolhidos(null)} />
      )}

      <DeferredComErro data="negocios" titulo="Não foi possível carregar os negócios do funil." fallback={<Skeleton className="h-96 w-full" />}>
        <KanbanDndProvider<Negocio> onMove={onMove} renderPreview={(n) => <NegocioCard negocio={n} podeArrastar={false} onAbrir={() => {}} />}>
          <div className="overflow-x-auto pb-2" data-contract="funil-quadro">
            <div className="grid gap-3" style={{ gridTemplateColumns: `repeat(${etapas.length}, minmax(220px, 1fr))` }}>
              {etapas.map((e) => (
                <FunilColuna key={e.id} etapa={e} negocios={porEtapa[e.id] ?? []} coluna={colunas?.[e.id]} podeEditar={pode_editar} onAbrir={setAberto}
                  escolhidos={escolhidos ?? undefined} onEscolher={escolher} />
              ))}
            </div>
          </div>
        </KanbanDndProvider>
      </DeferredComErro>

      <Sheet open={aberto !== null} onOpenChange={(o) => !o && setAberto(null)}>
        <SheetContent container={cockpit} side="right" className="w-full sm:max-w-md">
          {aberto && (
            <>
              <SheetHeader>
                <SheetTitle>{aberto.titulo}</SheetTitle>
                <SheetDescription>{aberto.contato ?? 'Sem cliente'}{aberto.responsavel ? ` · ${aberto.responsavel}` : ''}</SheetDescription>
              </SheetHeader>
              <div className="flex flex-col gap-4 px-4">
                <div>
                  <small className="text-xs text-muted-foreground">Valor estimado</small>
                  <p className="font-mono text-2xl tabular-nums">{BRL.format(aberto.valor)}</p>
                </div>
                <div className="flex flex-col gap-2">
                  <small className="text-xs text-muted-foreground">Etapa</small>
                  <div className="flex flex-wrap gap-2">
                    {etapas.map((e) => (
                      <Button
                        key={e.id}
                        size="sm"
                        variant={e.id === aberto.etapa ? 'default' : 'outline'}
                        disabled={!pode_editar || e.id === aberto.etapa || etapas.find((x) => x.id === aberto.etapa)?.terminal}
                        onClick={() => pedirMovimento(aberto, e.id)}
                      >
                        {e.rotulo}
                      </Button>
                    ))}
                  </div>
                </div>
                {completo && (
                  <Button asChild><Link href={`/crm/negocios/${aberto.id}`}>Abrir o negócio</Link></Button>
                )}
                {aberto.contato_id !== null && (
                  <a className="text-sm text-primary underline-offset-4 hover:underline" href={`/contacts/${aberto.contato_id}`}>Abrir o cadastro do cliente</a>
                )}
              </div>
            </>
          )}
        </SheetContent>
      </Sheet>

      {pode_editar && <NovoNegocio aberto={novoAberto} funil={filtros.funil} primeira={etapas[0]?.rotulo ?? 'Lead'} onFechar={() => setNovoAberto(false)} />}
      {conversas && <ConversasSemNegocio onFechar={() => setConversas(false)} />}
      {completo && confirmar && (
        <FecharNegocio titulo={confirmar.negocio.titulo} ganho={confirmar.para.id === 'ganho'} rotulo={confirmar.para.rotulo} motivos={motivos} pedePrometido={pede_prometido}
          onFechar={() => setConfirmar(null)} onConfirmar={(d) => { mover(confirmar.negocio, confirmar.para, d); setConfirmar(null); }} />
      )}

      <AlertDialog open={!completo && confirmar !== null} onOpenChange={(o) => !o && setConfirmar(null)}>
        <AlertDialogContent container={cockpit}>
          <AlertDialogHeader>
            <AlertDialogTitle>Marcar como {confirmar?.para.rotulo.toLowerCase()}?</AlertDialogTitle>
            <AlertDialogDescription>
              {confirmar?.negocio.titulo} sai do funil em aberto. Depois disso o negócio não muda mais de etapa.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => { if (confirmar) mover(confirmar.negocio, confirmar.para); setConfirmar(null); }}>
              Confirmar
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
      </CrmCorpo>
    </Stack>
  );
}

FunilIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

function NovoNegocio({ aberto, funil, primeira, onFechar }: { aberto: boolean; funil?: string; primeira: string; onFechar: () => void }) {
  const cockpit = useCockpit();
  const [titulo, setTitulo] = useState('');
  const [contato, setContato] = useState<number | null>(null);
  const [valor, setValor] = useState(0);
  const [fechamento, setFechamento] = useState('');
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);

  const salvar = () => {
    setSalvando(true);
    // Valor vai como número com 2 casas, nunca texto pt-BR (regra de valor do projeto).
    router.post(ROTA, {
      titulo, contact_id: contato, valor_estimado: Math.round(valor * 100) / 100, data_fechamento_prevista: fechamento || null, funil_id: funil ? Number(funil) : null,
    }, {
      preserveScroll: true, only: SO_O_QUADRO,
      onError: (e) => setErros(e),
      onSuccess: () => { setTitulo(''); setContato(null); setValor(0); setFechamento(''); setErros({}); onFechar(); },
      onFinish: () => setSalvando(false),
    });
  };

  return (
    <Sheet open={aberto} onOpenChange={(o) => !o && onFechar()}>
      <SheetContent container={cockpit} side="right" className="w-full sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Novo negócio</SheetTitle>
          <SheetDescription>Entra no funil na etapa {primeira}.</SheetDescription>
        </SheetHeader>
        <div className="flex flex-col gap-4 px-4">
          <div className="flex flex-col gap-1">
            <Label htmlFor="funil-titulo">Título</Label>
            <Input id="funil-titulo" value={titulo} onChange={(e) => setTitulo(e.target.value)} placeholder="Ex.: fachada em ACM da loja"
              aria-invalid={erros.titulo ? true : undefined} aria-describedby={erros.titulo ? 'funil-titulo-erro' : undefined} />
            {erros.titulo && <p id="funil-titulo-erro" role="alert" className="text-xs text-destructive">{erros.titulo}</p>}
          </div>
          <div className="flex flex-col gap-1">
            <Label>Cliente</Label>
            <CustomerSearchAutocomplete defaultName="" onSelect={(c) => setContato(c.id)} onClear={() => setContato(null)} />
            {erros.contact_id && <p id="funil-contato-erro" role="alert" className="text-xs text-destructive">{erros.contact_id}</p>}
          </div>
          <div className="flex flex-col gap-1">
            <Label htmlFor="funil-valor">Valor estimado (R$)</Label>
            <NumericInputPtBR id="funil-valor" value={valor} onChange={setValor} />
            {erros.valor_estimado && <p id="funil-valor-erro" role="alert" className="text-xs text-destructive">{erros.valor_estimado}</p>}
          </div>
          <div className="flex flex-col gap-1">
            <Label htmlFor="funil-fecha">Fechamento previsto</Label>
            <Input id="funil-fecha" type="date" value={fechamento} onChange={(e) => setFechamento(e.target.value)} />
          </div>
        </div>
        <SheetFooter className="mt-2">
          {!salvando && (titulo.trim() === '' || contato === null) ? (
            <p className="text-xs text-muted-foreground" id="funil-falta">
              {titulo.trim() === '' && contato === null ? 'Preencha o título e escolha o cliente.' : titulo.trim() === '' ? 'Preencha o título.' : 'Escolha o cliente.'}
            </p>
          ) : null}
          <Button aria-describedby={titulo.trim() === '' || contato === null ? 'funil-falta' : undefined} onClick={salvar} disabled={salvando || titulo.trim() === '' || contato === null}>
            {salvando ? 'Salvando…' : 'Criar negócio'}
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
