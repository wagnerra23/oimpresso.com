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

import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { useCallback, useMemo, useState } from 'react';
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
import { BRL, FunilColuna, NegocioCard, type Etapa, type Negocio } from './_components/FunilQuadro';
import { useCockpit } from '@/Hooks/useCockpit';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline } from '@/Components/layout';

const ROTA = '/crm/funil';
const TODOS = '__todos';

interface ResumoEtapa { count: number; valor_total: number; valor_ponderado: number }
interface Resumo { por_etapa: Record<string, ResumoEtapa>; previsao_mes: number }
interface Opcao { value: string; label: string }
type Filtros = { q?: string; responsavel?: string };
interface Props {
  etapas: Etapa[];
  pode_editar: boolean;
  filtros?: Filtros;
  responsaveis?: Opcao[];
  negocios?: Negocio[];
  resumo?: Resumo;
}

interface Movimento { negocio: Negocio; para: Etapa }

export default function FunilIndex({ etapas, pode_editar, filtros = {}, responsaveis, negocios, resumo }: Props) {
  const cockpit = useCockpit();
  const [busca, setBusca] = useState(filtros.q ?? '');
  const filtrado = !!(filtros.q || filtros.responsavel);
  const filtrar = (mudanca: Filtros) => {
    const proximo = { ...filtros, ...mudanca };
    const limpo = Object.fromEntries(Object.entries(proximo).filter(([, v]) => v));
    router.get(ROTA, limpo, { preserveState: true, preserveScroll: true, replace: true, only: ['negocios', 'filtros'] });
  };
  const [aberto, setAberto] = useState<Negocio | null>(null);
  const [novoAberto, setNovoAberto] = useState(false);
  const [confirmar, setConfirmar] = useState<Movimento | null>(null);

  const porEtapa = useMemo(() => {
    const m: Record<string, Negocio[]> = {};
    etapas.forEach((e) => { m[e.id] = []; });
    (negocios ?? []).forEach((n) => { (m[n.etapa] ??= []).push(n); });
    return m;
  }, [etapas, negocios]);

  const mover = useCallback((negocio: Negocio, para: Etapa) => {
    router.patch(`${ROTA}/${negocio.id}/etapa`, { etapa: para.id }, {
      preserveScroll: true, preserveState: true, only: ['negocios', 'resumo'],
      onSuccess: () => setAberto(null),
      // Servidor recusou: o card volta para a etapa gravada e a pessoa sabe por quê.
      onError: (e) => {
        toast.error(`Não foi possível mover “${negocio.titulo}” para ${para.rotulo}. ${Object.values(e)[0] ?? 'Tente de novo.'}`);
        router.reload({ only: ['negocios', 'resumo'] });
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
    <div className="flex flex-col gap-4">
      <CrmCabecalho
        aba="Funil"
        acoes={pode_editar ? <PageHeaderPrimary label="Novo negócio" onClick={() => setNovoAberto(true)} /> : undefined}
      />

      <DeferredComErro data="resumo" titulo="Não foi possível carregar os indicadores do funil." fallback={<Skeleton className="h-24 w-full" />}>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-contract="funil-indicadores">
          <KpiCard label="Em aberto" value={BRL.format(abertos.valor)} description={`${abertos.n} negócios`} />
          <KpiCard label="Ganhos" value={BRL.format(r?.ganho?.valor_total ?? 0)} description={`${ganhos} negócios`} tone="success" />
          <KpiCard label="Taxa de conversão" value={fechados > 0 ? `${Math.round((ganhos / fechados) * 100)}%` : '—'} description="ganhos entre os fechados" />
          <KpiCard label="Previsão do mês" value={BRL.format(resumo?.previsao_mes ?? 0)} description="valor × chance da etapa" />
        </div>
      </DeferredComErro>

      <Inline gap={2} wrap data-contract="funil-filtros">
        <form onSubmit={(e) => { e.preventDefault(); filtrar({ q: busca.trim() || undefined }); }}>
          <Input type="search" aria-label="Buscar negócio por título ou cliente" placeholder="Buscar por título ou cliente"
            className="h-8 w-[240px]" value={busca} onChange={(e) => setBusca(e.target.value)} />
        </form>
        <DeferredComErro data="responsaveis" titulo="Não foi possível carregar os responsáveis." fallback={<Skeleton className="h-8 w-[200px]" />}>
          <Select value={filtros.responsavel || TODOS} onValueChange={(v) => filtrar({ responsavel: v === TODOS ? undefined : v })}>
            <SelectTrigger aria-label="Responsável" className="h-8 w-[200px]"><SelectValue /></SelectTrigger>
            <SelectContent container={cockpit}>
              <SelectItem value={TODOS}>Todos os responsáveis</SelectItem>
              {(responsaveis ?? []).map((o) => <SafeSelectItem key={o.value} value={o.value}>{o.label}</SafeSelectItem>)}
            </SelectContent>
          </Select>
        </DeferredComErro>
        {filtrado ? (
          <>
            <Button variant="ghost" size="sm" onClick={() => { setBusca(''); filtrar({ q: undefined, responsavel: undefined }); }}>Limpar filtros</Button>
            <span className="text-xs text-muted-foreground">Os indicadores acima são do funil inteiro; o quadro e o total de cada coluna seguem o filtro.</span>
          </>
        ) : null}
      </Inline>

      <DeferredComErro data="negocios" titulo="Não foi possível carregar os negócios do funil." fallback={<Skeleton className="h-96 w-full" />}>
        <KanbanDndProvider<Negocio> onMove={onMove} renderPreview={(n) => <NegocioCard negocio={n} podeArrastar={false} onAbrir={() => {}} />}>
          <div className="overflow-x-auto pb-2" data-contract="funil-quadro">
            <div className="grid gap-3" style={{ gridTemplateColumns: `repeat(${etapas.length}, minmax(220px, 1fr))` }}>
              {etapas.map((e) => (
                <FunilColuna key={e.id} etapa={e} negocios={porEtapa[e.id] ?? []} podeEditar={pode_editar} onAbrir={setAberto} />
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
              <div className="mt-4 flex flex-col gap-4">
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
                {aberto.contato_id !== null && (
                  <a className="text-sm text-primary underline-offset-4 hover:underline" href={`/contacts/${aberto.contato_id}`}>Abrir o cadastro do cliente</a>
                )}
              </div>
            </>
          )}
        </SheetContent>
      </Sheet>

      {pode_editar && <NovoNegocio aberto={novoAberto} onFechar={() => setNovoAberto(false)} />}

      <AlertDialog open={confirmar !== null} onOpenChange={(o) => !o && setConfirmar(null)}>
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
    </div>
  );
}

function NovoNegocio({ aberto, onFechar }: { aberto: boolean; onFechar: () => void }) {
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
      titulo, contact_id: contato, valor_estimado: Math.round(valor * 100) / 100, data_fechamento_prevista: fechamento || null,
    }, {
      preserveScroll: true, only: ['negocios', 'resumo'],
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
          <SheetDescription>Entra no funil na etapa Lead.</SheetDescription>
        </SheetHeader>
        <div className="mt-4 flex flex-col gap-4">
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
        <SheetFooter className="mt-6">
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
