// @memcofre tela=/oficina-auto/aprovacoes module=OficinaAuto
// Aprovações: os orçamentos que dependem do cliente e os que ainda faltam enviar.
// Forma: prototipo-ui/cowork/Wagner/oficina-page.jsx §Aprovacoes, aprovado [W] 2026-12-22.
// Contrato em Aprovacoes.charter.md + Aprovacoes.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-aprovacoes.md
//
// O cliente responde pelo link (/aprovar-os/{token}); aqui não se registra resposta por ele.
// Etapa só muda pelo servidor (ADR 0143). A OS abre na mesma gaveta do Pátio.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useCallback, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Box, Grid, Inline, Stack } from '@/Components/layout';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import DragConfirmDialog, { type PendingTransition } from './ProducaoOficina/_components/DragConfirmDialog';
import ServiceOrderRichSheet from './ProducaoOficina/_components/ServiceOrderRichSheet';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/Components/ui/dialog';
import LinkEmMaos from './ServiceOrders/_components/LinkEmMaos';
import { enviarLinkDeAprovacao, mudarEtapa, type AprovacaoEmMaos } from './ServiceOrders/_components/acoesDaOs';
import { movePara } from './ServiceOrders/_components/board/etapas';
import { TOM_TEXTO, type Tom } from './ServiceOrders/_components/board/patio';
import PlacaVeiculo from './ServiceOrders/_components/board/PlacaVeiculo';

interface OrdemDaAprovacao {
  id: number;
  placa: string | null;
  veiculo: string | null;
  servico: string | null;
  cliente: string | null;
  /** null = OS fora do fluxo de etapas */
  etapa: string | null;
  resposta: 'none' | 'pending' | 'approved' | 'declined';
  /** Quando alguém pediu a aprovação; o link pode não ter saído. */
  pedido_em: string | null;
  /** Quando o WhatsApp aceitou o link. */
  enviado_em: string | null;
  link_vencido: boolean;
  /** sem celular nem fixo: o link por WhatsApp não chega ao cliente */
  sem_telefone: boolean;
  falta: string[];
  total: number;
  tem_itens?: boolean;
}

interface Props {
  pode_agir: boolean;
  /** parado = soma, no servidor, do que foi enviado e ainda não teve resposta */
  aprovacoes?: { esperando: OrdemDaAprovacao[]; a_enviar: OrdemDaAprovacao[]; parado: number };
}

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function diasDesde(iso: string, agora = new Date()): number {
  const d = new Date(iso);
  const meiaNoite = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  return Math.max(0, Math.round((meiaNoite(agora) - meiaNoite(d)) / 86_400_000));
}

function situacao(o: OrdemDaAprovacao): { txt: string; tom: Tom; nota?: string } {
  if (o.resposta === 'approved') return { txt: 'Aprovado', tom: 'pos' };
  if (o.resposta === 'declined') return { txt: 'Recusado', tom: 'neg' };
  const semTelefone = o.sem_telefone ? 'Cliente sem telefone' : undefined;
  // Pedido feito não é link enviado: só conta o que o WhatsApp aceitou.
  if (o.resposta === 'pending' && !o.enviado_em && !semTelefone) return { txt: 'Envio do link não confirmado', tom: 'warn' };
  if (o.resposta === 'none' || !o.enviado_em) return { txt: 'Link ainda não enviado', tom: 'warn', nota: semTelefone };
  const n = diasDesde(o.enviado_em);
  return {
    txt: n === 0 ? 'Enviado hoje' : `Esperando há ${n === 1 ? '1 dia' : `${n} dias`}`,
    tom: n > 1 ? 'warn' : 'neutro',
    nota: semTelefone ?? (o.link_vencido ? 'O link venceu' : undefined),
  };
}

function Linha({ os, sit, acao, onAbrir }: { os: OrdemDaAprovacao; sit: ReturnType<typeof situacao>; acao: ReactNode; onAbrir: () => void }) {
  return (
    <Inline asChild gap={3} className="border-b border-border/60 last:border-b-0 max-lg:flex-col max-lg:items-stretch max-lg:gap-0 lg:pr-3">
    <li data-testid={`aprovacao-${os.id}`}>
      <Grid asChild className="group w-full min-w-0 flex-1 grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5 rounded-md p-3 text-left text-[13px] text-foreground md:grid-cols-[92px_minmax(0,1.6fr)_minmax(0,1fr)_150px_100px] md:gap-x-3.5">
      <button type="button" onClick={onAbrir}>
        <span className="justify-self-start max-md:col-span-2">{os.placa ? <PlacaVeiculo placa={os.placa} /> : null}</span>
        <span className="min-w-0 max-md:col-span-2">
          <b className="font-semibold underline-offset-[3px] group-hover:underline">{os.veiculo ?? (os.placa ? 'Veículo' : 'Sem veículo')}</b>
          {os.servico ? <span className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{os.servico}</span> : null}
        </span>
        <span className="min-w-0 break-words max-md:col-span-2">
          {os.cliente ?? 'Sem cliente'}
          <span className="mt-0.5 block text-xs text-muted-foreground">OS #{os.id}</span>
        </span>
        <span className={TOM_TEXTO[sit.tom]}>
          {sit.txt}
          {sit.nota ? <span className="mt-0.5 block text-xs text-destructive-fg">{sit.nota}</span> : null}
        </span>
        <span className="text-right text-sm font-semibold tabular-nums">
          {os.total > 0 || os.tem_itens ? brl(os.total) : <span className="font-normal text-muted-foreground">a orçar</span>}
        </span>
      </button>
      </Grid>
      {acao ? <Inline className="flex-none justify-end max-lg:justify-start max-lg:px-3 max-lg:pb-3 lg:min-w-[176px]">{acao}</Inline> : null}
    </li>
    </Inline>
  );
}

const LISTA = 'rounded-lg border border-border bg-card';

export default function Aprovacoes({ pode_agir, aprovacoes }: Props) {
  const [osAberta, setOsAberta] = useState<number | null>(null);
  const [enviando, setEnviando] = useState<number | null>(null);
  const [reenviados, setReenviados] = useState<ReadonlySet<number>>(new Set());
  const [pending, setPending] = useState<PendingTransition | null>(null);
  const [mudando, setMudando] = useState(false);
  const [emMaos, setEmMaos] = useState<AprovacaoEmMaos | null>(null);

  const recarregar = useCallback(() => { router.reload({ only: ['aprovacoes'] }); }, []);

  const enviarLink = async (id: number) => {
    setEnviando(id);
    const { ok, emMaos: naMao } = await enviarLinkDeAprovacao(id, ['aprovacoes']);
    setEmMaos(naMao);
    setEnviando(null);
    if (ok) setReenviados((s) => new Set(s).add(id));
    return ok;
  };

  const pedirEtapa = (os: OrdemDaAprovacao, destino: string, texto?: { title: string; description: string }) => {
    const move = movePara(os.etapa ?? '', destino);
    if (!move) { setOsAberta(os.id); return; }
    setPending({
      subjectId: os.id,
      fromColumn: os.etapa ?? '',
      toColumn: move.toColumn,
      actionKey: move.actionKey,
      actionLabel: move.actionLabel,
      isCritical: move.isCritical,
      title: move.title,
      description: move.description,
      ...texto,
      plate: os.placa ?? undefined,
      cliente_nome: os.cliente,
      valor_receber: os.total,
    });
  };

  const confirmar = async () => {
    if (!pending) return;
    setMudando(true);
    const ok = await mudarEtapa(pending.subjectId, pending.actionKey);
    // Enviar o orçamento são dois passos: a OS muda de etapa e o link sai. Se o segundo falhar, a OS
    // já está na lista de cima, com o botão para tentar de novo.
    const enviar = pending.actionKey === 'enviar_orcamento';
    if (ok && enviar) await enviarLink(pending.subjectId);
    setMudando(false);
    if (!ok) return;
    if (!enviar) toast.success(`Etapa aplicada: ${pending.actionLabel}`);
    setPending(null);
    recarregar();
  };

  const acaoDeQuemEspera = (os: OrdemDaAprovacao): ReactNode => {
    if (!pode_agir) return null;
    if (os.resposta === 'approved') {
      return os.etapa === 'aguardando_aprovacao'
        ? <Button size="sm" onClick={() => pedirEtapa(os, 'aguardando_pecas', { title: 'Separar as peças?', description: 'O cliente aprovou. A OS passa a aguardar as peças.' })}>Separar peças</Button>
        : <Button size="sm" variant="outline" onClick={() => setOsAberta(os.id)}>Abrir OS</Button>;
    }
    if (os.resposta === 'declined') {
      return <Button size="sm" variant="outline" onClick={() => setOsAberta(os.id)}>Rever orçamento</Button>;
    }
    const jaFoi = reenviados.has(os.id) && os.resposta === 'pending';
    return (
      <Button size="sm" variant="outline" disabled={jaFoi || enviando !== null} onClick={() => void enviarLink(os.id)}>
        {jaFoi ? 'Pedido enviado' : os.resposta === 'none' || !os.enviado_em ? 'Enviar link' : 'Reenviar link'}
      </Button>
    );
  };

  const esperando = aprovacoes?.esperando ?? [];
  const aEnviar = aprovacoes?.a_enviar ?? [];

  return (
    <>
      <Head title="Aprovações · Oficina Auto" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader
          title={useNomeNoMenu('Oficina Auto')}
          actions={<PageHeaderPrimary label="Nova OS" href="/oficina-auto/ordens-servico/create" />}
          below={<ModuleTabs modulo="Oficina Auto" />}
        />
        <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-6 pt-4 max-md:px-4">
          <DeferredComErro data="aprovacoes" fallback={<Skeleton className="h-80 w-full" />} titulo="Não foi possível carregar as aprovações.">
            {aprovacoes && esperando.some((os) => os.resposta === 'pending') ? (
              <Inline asChild wrap align="baseline" className="mb-4 gap-x-3 gap-y-1 text-sm text-muted-foreground">
              <p>
                <b className="text-3xl font-semibold tabular-nums tracking-tight text-foreground" data-testid="aprovacoes-parado">{brl(aprovacoes.parado)}</b>
                em orçamentos esperando resposta. O serviço só começa depois que o cliente aprova pelo link.
              </p>
              </Inline>
            ) : (
              <p className="mb-4 text-sm text-muted-foreground">Nenhum orçamento esperando resposta.</p>
            )}

            {esperando.length > 0 ? (
              <ul className={LISTA} aria-label="Orçamentos com o cliente">
                {esperando.map((os) => <Linha key={os.id} os={os} sit={situacao(os)} acao={acaoDeQuemEspera(os)} onAbrir={() => setOsAberta(os.id)} />)}
              </ul>
            ) : null}

            <h2 className="mb-2.5 mt-7 text-base font-semibold tracking-tight text-foreground">Ainda sem orçamento enviado</h2>
            {aEnviar.length > 0 ? (
              <ul className={LISTA} aria-label="Ainda sem orçamento enviado">
                {aEnviar.map((os) => {
                  const f = os.falta.length;
                  return (
                    <Linha
                      key={os.id}
                      os={os}
                      sit={{ txt: f === 0 ? 'Pronto para enviar' : f === 1 ? 'Falta 1 item' : `Faltam ${f} itens`, tom: 'neutro' }}
                      onAbrir={() => setOsAberta(os.id)}
                      acao={!pode_agir ? null : f > 0 ? (
                        <Button size="sm" variant="outline" onClick={() => setOsAberta(os.id)}>Completar diagnóstico</Button>
                      ) : (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => pedirEtapa(os, 'aguardando_aprovacao', {
                            title: 'Enviar o orçamento ao cliente?',
                            description: 'O cliente recebe o link por WhatsApp e a OS passa a aguardar a resposta.',
                          })}
                        >
                          Enviar orçamento
                        </Button>
                      )}
                    />
                  );
                })}
              </ul>
            ) : (
              <p className="text-sm text-muted-foreground">Nenhum veículo em diagnóstico.</p>
            )}
          </DeferredComErro>
        </Box>
      </Stack>

      <ServiceOrderRichSheet
        serviceOrderId={osAberta}
        open={osAberta !== null}
        onOpenChange={(aberta) => { if (!aberta) setOsAberta(null); }}
        onOrderChanged={recarregar}
      />
      <Dialog open={emMaos !== null} onOpenChange={(aberto) => { if (!aberto) setEmMaos(null); }}>
        <DialogContent>
          <DialogTitle>Mande o link ao cliente</DialogTitle>
          <DialogDescription>OS #{emMaos?.os}</DialogDescription>
          {emMaos ? <LinkEmMaos {...emMaos} /> : null}
        </DialogContent>
      </Dialog>
      <DragConfirmDialog pending={pending} loading={mudando} onConfirm={() => void confirmar()} onCancel={() => setPending(null)} />
    </>
  );
}

Aprovacoes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
