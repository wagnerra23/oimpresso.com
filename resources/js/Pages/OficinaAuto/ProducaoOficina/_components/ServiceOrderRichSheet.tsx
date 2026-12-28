// ServiceOrderRichSheet — o detalhe da OS. Um corpo só (`ServiceOrderRichBody`) em três lugares:
//   gaveta (Pátio, Ordens, Veículos) · fila (ao lado da lista do Pátio) · pagina (Show).
//
// Forma: prototipo-ui/cowork/Wagner/oficina-os-page.jsx (.ofd-*), aprovado [W] 2026-12-22.
//   topo com placa, veículo, cliente e passos → próximo passo + fatos → abas
//   (Serviço · Vistoria e fotos · Aprovação · Histórico).
//
// CRÍTICO React 19 — useCallback nos handlers descendentes (lição PR #717).
// Multi-tenant Tier 0 [ADR 0093]: o payload vem do endpoint show() (global scope).

import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ChevronRight, Loader2, Maximize2, MessageCircle, Pencil, Printer } from 'lucide-react';
import { toast } from 'sonner';
import { Inline, Stack } from '@/Components/layout';
import SubNav from '@/Components/shared/SubNav';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { printServiceOrder } from '@/Lib/printServiceOrder';
import { enviarLinkDeAprovacao, type AprovacaoEmMaos } from '../../ServiceOrders/_components/acoesDaOs';
import PlacaVeiculo from '../../ServiceOrders/_components/board/PlacaVeiculo';
import AbaAprovacao from '../../ServiceOrders/_components/detalhe/AbaAprovacao';
import EntradaDoVeiculo from '../../ServiceOrders/_components/detalhe/EntradaDoVeiculo';
import FatosDaOs from '../../ServiceOrders/_components/detalhe/FatosDaOs';
import PassosDaOs from '../../ServiceOrders/_components/detalhe/PassosDaOs';
import PecasEServicos from '../../ServiceOrders/_components/detalhe/PecasEServicos';
import Secao from '../../ServiceOrders/_components/detalhe/Secao';
import { itensFechados, quando, type DetalheOs, type ModoDoDetalhe } from '../../ServiceOrders/_components/detalhe/tipos';
import ServiceOrderFsmActionPanel from '../../ServiceOrders/_components/ServiceOrderFsmActionPanel';
import ServiceOrderStageGate from '../../ServiceOrders/_components/ServiceOrderStageGate';
import ServiceOrderTimeline from '../../ServiceOrders/_components/ServiceOrderTimeline';
import AcaoDialog from '../../_components/recursos/AcaoDialog';
import type { Acao } from '../../_components/recursos/campos';
import AssistenteDaOs from '../../_components/automacao/AssistenteDaOs';
import { SecoesDaCobranca, SecoesDoServico } from '../../_components/recursos/RecursosDaOs';
import { eventoEmPalavras } from '../../_components/recursos/textos';
import { useRecursosDaOs } from '../../_components/recursos/useRecursosDaOs';
import DviInlineEditor from './DviInlineEditor';
import LaudoPhotoSection from './LaudoPhotoSection';

type Aba = 'servico' | 'vistoria' | 'aprovacao' | 'historico';

interface BodyProps {
  serviceOrderId: number | null;
  /** A OS está à vista: dispara a leitura do detalhe, do próximo passo e do histórico. */
  enabled: boolean;
  modo?: ModoDoDetalhe;
  /** Tela cheia: a OS já veio com a página, sem segunda leitura. */
  inicial?: DetalheOs;
  onOrderChanged?: () => void;
}

interface Props {
  serviceOrderId: number | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Chamado quando a OS muda (etapa, item, aprovação): o pai atualiza a lista. */
  onOrderChanged?: () => void;
}

export function ServiceOrderRichBody({ serviceOrderId, enabled, modo = 'gaveta', inicial, onOrderChanged }: BodyProps) {
  const [data, setData] = useState<DetalheOs | null>(inicial ?? null);
  const [error, setError] = useState<string | null>(null);
  const [aba, setAba] = useState<Aba>('servico');
  const [enviando, setEnviando] = useState(false);
  const [emMaos, setEmMaos] = useState<AprovacaoEmMaos | null>(null);
  // Sobe a cada mudança da OS: próximo passo, ações e histórico releem.
  const [versao, setVersao] = useState(0);
  // Funções da oficina ligadas na empresa: sem nenhuma, nada é pedido e a tela é a de sempre.
  const { dados: recursos, falhou: recursosFalharam, reler: relerRecursos } = useRecursosDaOs(data?.id ?? 0, enabled && (data?.recursos ?? []).length > 0, versao);
  const [acao, setAcao] = useState<Acao | null>(null);
  // Só a última leitura pedida vale: respostas fora de ordem não voltam a OS no tempo.
  const pedido = useRef(0);
  const veioPronta = useRef(inicial !== undefined);

  const fetchData = useCallback(async () => {
    if (!serviceOrderId) return;
    const meu = ++pedido.current;
    setError(null);
    try {
      const r = await fetch(`/oficina-auto/service-orders/${serviceOrderId}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!r.ok) throw new Error(`HTTP ${r.status}`);
      const json = (await r.json()) as DetalheOs;
      if (meu === pedido.current) setData(json);
    } catch (e) {
      if (meu === pedido.current) setError(e instanceof Error ? e.message : 'Falha de rede');
    }
  }, [serviceOrderId]);

  useEffect(() => {
    if (veioPronta.current) {
      veioPronta.current = false;
      return;
    }
    setData(null);
    setError(null);
    if (serviceOrderId && enabled) void fetchData();
  }, [serviceOrderId, enabled, fetchData]);

  // Callback estável passada pro FsmActionPanel — evita re-render loop (lição PR #717).
  const handleFsmTransition = useCallback(() => {
    void fetchData();
    setVersao((n) => n + 1);
    onOrderChanged?.();
  }, [fetchData, onOrderChanged]);

  // "Abrir venda" do card avisa por evento, e só a lista de Vendas escutava.
  useEffect(() => {
    const abrir = (e: Event) => {
      const id = (e as CustomEvent<{ venda_id?: number }>).detail?.venda_id;
      if (id) router.visit(`/sells/${id}`);
    };
    window.addEventListener('oimpresso:open-venda', abrir);
    return () => window.removeEventListener('oimpresso:open-venda', abrir);
  }, []);

  const pedirAprovacao = useCallback(() => {
    if (!serviceOrderId) return;
    setEnviando(true);
    void enviarLinkDeAprovacao(serviceOrderId).then((r) => {
      setEnviando(false);
      setEmMaos(r.emMaos);
      if (r.emMaos) setAba('aprovacao');
      // Relê mesmo quando o link não saiu: o servidor grava o pedido antes de enviar.
      handleFsmTransition();
    });
  }, [serviceOrderId, handleFsmTransition]);

  if (!data) {
    return error ? (
      <Stack gap={2} align="center" justify="center" className="flex-1 p-6 text-center" role="alert">
        <p className="text-sm font-medium text-foreground">Não foi possível carregar a OS</p>
        <p className="text-xs text-muted-foreground">{error}</p>
        <Button type="button" size="sm" variant="outline" onClick={() => void fetchData()}>Tentar de novo</Button>
      </Stack>
    ) : (
      <Stack gap={4} className="p-6" aria-busy="true" aria-label="Carregando a OS">
        <Skeleton className="h-16 w-full" />
        <Skeleton className="h-32 w-full" />
        <Skeleton className="h-48 w-full" />
      </Stack>
    );
  }

  const pagina = modo === 'pagina';
  const naVistoria = (data.dvi_items ?? []).length + (data.laudo_photos ?? []).length;
  const esperandoCliente = data.current_stage?.key === 'aguardando_aprovacao' && data.approval?.state === 'pending';
  const temCobranca = data.current_stage?.key === 'pronto_retirada' && data.cobranca !== undefined;
  const extra = esperandoCliente ? (
    <Button type="button" size="sm" variant="outline" disabled={enviando} onClick={pedirAprovacao}>
      {enviando ? <Loader2 size={13} className="animate-spin" aria-hidden /> : null}
      {data.approval?.link_enviado_em ? 'Reenviar link ao cliente' : 'Enviar link ao cliente'}
    </Button>
  ) : temCobranca && aba !== 'aprovacao' ? (
    <Button type="button" size="sm" variant="outline" onClick={() => setAba('aprovacao')}>
      Ver a cobrança
    </Button>
  ) : null;

  const acoes = (
    <>
      {data.contact?.mobile ? (
        <Button size="sm" variant="outline" asChild>
          <a href={`https://wa.me/${data.contact.mobile.replace(/\D/g, '')}`} target="_blank" rel="noopener noreferrer">
            <MessageCircle size={13} aria-hidden />
            Conversar
          </a>
        </Button>
      ) : null}
      <Button
        type="button"
        size="sm"
        variant="outline"
        onClick={() => {
          printServiceOrder({
            printUrl: `/oficina-auto/ordens-servico/${data.id}/print`,
            osNumber: data.number ?? data.id,
          }).catch((e) => toast.error(e instanceof Error ? e.message : 'Falha ao gerar impressão.'));
        }}
      >
        <Printer size={13} aria-hidden />
        Imprimir
      </Button>
      <Button size="sm" variant="outline" asChild>
        <Link href={data.urls?.edit ?? `/oficina-auto/ordens-servico/${data.id}/edit`}>
          <Pencil size={13} aria-hidden />
          Editar
        </Link>
      </Button>
    </>
  );

  return (
    <div className={cn('@container min-w-0', !pagina && 'flex min-h-0 flex-1 flex-col')}>
      <header className="flex-none border-b border-border px-6 pb-4 pt-5 max-md:px-4">
        {pagina ? (
          <Link
            href="/oficina-auto/ordens-servico"
            className="mb-2 inline-block text-[13px] text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
          >
            ‹ Ordens de serviço
          </Link>
        ) : null}
        <Inline align="start" justify="between" gap={3} wrap={pagina}>
          <div className="min-w-0">
            <Inline>
              {data.vehicle ? <PlacaVeiculo placa={data.vehicle.plate} /> : null}
              <span className="text-xs tabular-nums text-muted-foreground">OS #{data.id}</span>
              {data.status === 'cancelada' || data.current_stage?.key === 'cancelado' ? <span className="text-xs font-semibold text-destructive-fg">Cancelada</span> : null}
              {recursos?.retorno_de ? (
                <Link href={`/oficina-auto/ordens-servico/${recursos.retorno_de.os}`} className="text-xs text-primary underline-offset-2 hover:underline">
                  Retorno da OS #{recursos.retorno_de.os}{recursos.retorno_de.tipo === 'garantia' ? ', na garantia' : ''}
                </Link>
              ) : null}
            </Inline>
            <h2 className="mt-1.5 text-xl font-semibold leading-tight tracking-tight text-foreground">
              {data.vehicle?.nome ?? 'Veículo'}
            </h2>
            <p className="mt-0.5 text-[13px] text-muted-foreground">{data.contact?.name ?? 'Cliente não informado'}</p>
          </div>
          {pagina ? (
            <Inline wrap>{acoes}</Inline>
          ) : (
            <Button size="sm" variant="ghost" asChild className={cn('flex-none', modo === 'gaveta' && 'mr-8')}>
              <Link href={data.urls?.show ?? `/oficina-auto/ordens-servico/${data.id}`}>
                <Maximize2 size={13} aria-hidden />
                Tela cheia
              </Link>
            </Button>
          )}
        </Inline>
        <PassosDaOs etapas={data.etapas ?? []} />
      </header>

      <div
        className={cn(
          'px-6 pb-8 pt-5 max-md:px-4',
          pagina
            ? '@4xl:grid @4xl:grid-cols-[minmax(0,1fr)_320px] @4xl:items-start @4xl:gap-7'
            : 'min-h-0 flex-1 overflow-y-auto',
        )}
      >
        <div className={cn('min-w-0', pagina && '@4xl:sticky @4xl:top-5 @4xl:col-start-2 @4xl:row-start-1')}>
          <ServiceOrderStageGate
            serviceOrderId={data.id}
            enabled={enabled}
            onChanged={handleFsmTransition}
            refreshToken={versao}
            entregueEm={quando(data.delivered_at)}
            extra={extra}
            outrasAcoes={(principal) => (
              <ServiceOrderFsmActionPanel
                serviceOrderId={data.id}
                enabled={enabled}
                onTransition={handleFsmTransition}
                omitir={principal}
                refreshToken={versao}
              />
            )}
          />
          <FatosDaOs os={data} modo={modo} />
          {pagina && data.vehicle ? (
            <Inline asChild justify="between" className="mt-3 min-h-11 rounded-md border border-border px-3 py-2 text-[13px] hover:bg-muted/50">
              <Link href={`/oficina-auto/veiculos/${data.vehicle.id}`}>
                <span>
                  <span className="block font-medium text-foreground">Ficha do veículo</span>
                  <span className="block text-xs text-muted-foreground">
                    {[
                      data.vehicle.secondary_plate ? `Segunda placa ${data.vehicle.secondary_plate}` : null,
                      data.vehicle.model_year ? `Ano ${data.vehicle.model_year}` : null,
                      data.vehicle.next_service_km ? `Revisão em ${data.vehicle.next_service_km.toLocaleString('pt-BR')} km` : null,
                    ].filter(Boolean).join(' · ') || data.vehicle.plate}
                  </span>
                </span>
                <ChevronRight size={14} className="text-muted-foreground" aria-hidden />
              </Link>
            </Inline>
          ) : null}
        </div>

        <div className={cn('min-w-0', pagina ? 'mt-5 @4xl:col-start-1 @4xl:row-start-1 @4xl:mt-0' : 'mt-4')}>
          <SubNav
            variant="underline"
            ariaLabel="Partes da OS"
            value={aba}
            onChange={(v) => setAba(v as Aba)}
            items={[
              { value: 'servico', label: 'Serviço', testId: 'os-aba-servico' },
              { value: 'vistoria', label: 'Vistoria e fotos', badge: naVistoria || undefined, testId: 'os-aba-vistoria' },
              { value: 'aprovacao', label: pagina ? 'Aprovação e cobrança' : 'Aprovação', testId: 'os-aba-aprovacao' },
              { value: 'historico', label: 'Histórico', testId: 'os-aba-historico' },
            ]}
          />

          {aba === 'servico' && (
            <>
              <Secao titulo="O que o cliente relatou">
                {data.notes ? (
                  <p className="max-w-[65ch] whitespace-pre-wrap leading-relaxed text-foreground">{data.notes}</p>
                ) : (
                  <p className="text-muted-foreground">Nada anotado na abertura.</p>
                )}
              </Secao>
              <PecasEServicos os={data} onMudou={handleFsmTransition} recursos={recursos} onAcao={setAcao} />
              {recursos?.recursos.includes('ia') && !recursos.fechada ? <AssistenteDaOs os={data} d={recursos} onMudou={handleFsmTransition} /> : null}
              {recursos ? <SecoesDoServico os={data} d={recursos} abrir={setAcao} /> : null}
              {recursosFalharam ? (
                <Inline justify="between" gap={3} className="py-4 text-[13px] text-muted-foreground" role="alert">
                  Parte dos dados desta OS não carregou.
                  <Button type="button" size="sm" variant="outline" onClick={relerRecursos}>Tentar de novo</Button>
                </Inline>
              ) : null}
              <EntradaDoVeiculo os={data} />
            </>
          )}

          {aba === 'vistoria' && (
            <>
              <Secao titulo="Vistoria">
                <DviInlineEditor
                  key={data.id}
                  serviceOrderId={data.id}
                  initialItems={data.dvi_items ?? []}
                  orcamentoFechado={itensFechados(data)}
                  onMudou={handleFsmTransition}
                />
              </Secao>
              <Secao titulo="Fotos">
                <LaudoPhotoSection
                  key={data.id}
                  serviceOrderId={data.id}
                  initialPhotos={data.laudo_photos ?? []}
                  onMudou={handleFsmTransition}
                />
              </Secao>
            </>
          )}

          {aba === 'aprovacao' && (
            <>
              {recursos ? <SecoesDaCobranca os={data} d={recursos} abrir={setAcao} /> : null}
              <AbaAprovacao os={data} enviando={enviando} onEnviar={pedirAprovacao} emMaos={emMaos} />
            </>
          )}

          {aba === 'historico' && (
            <ServiceOrderTimeline
              serviceOrderId={data.id}
              enabled={enabled}
              abertaEm={data.entered_at}
              concluidaEm={data.completed_at}
              entregueEm={data.delivered_at}
              refreshToken={versao}
              eventos={recursos?.eventos.map((e) => ({ id: e.id, em: e.created_at.replace(' ', 'T'), quem: e.user_id ? recursos.nomes.pessoas[e.user_id] : null, ...eventoEmPalavras(e, recursos.ve_valores) }))}
            />
          )}
        </div>
      </div>

      {pagina ? null : (
        <Inline asChild justify="end" wrap className="flex-none border-t border-border bg-background px-6 py-3 max-md:px-4">
          <footer>{acoes}</footer>
        </Inline>
      )}
      <AcaoDialog acao={acao} onFechar={() => setAcao(null)} onFeito={handleFsmTransition} />
    </div>
  );
}

// ─── GAVETA ───────────────────────────────────────────────────────────────────
export default function ServiceOrderRichSheet({ serviceOrderId, open, onOpenChange, onOrderChanged }: Props) {
  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent side="right" className="w-full gap-0 overflow-hidden p-0 sm:max-w-[620px]">
        {/* Nome do diálogo para o leitor de tela; o título visível vive no corpo. */}
        <SheetHeader className="sr-only">
          <SheetTitle>Ordem de serviço</SheetTitle>
        </SheetHeader>
        <ServiceOrderRichBody serviceOrderId={serviceOrderId} enabled={open} onOrderChanged={onOrderChanged} />
      </SheetContent>
    </Sheet>
  );
}
