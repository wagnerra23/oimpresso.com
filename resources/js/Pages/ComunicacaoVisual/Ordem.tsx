/**
 * Pages/ComunicacaoVisual/Ordem — ficha da OS da gráfica, para quem produz (UC-CVOSF-01..07).
 *
 * O que a produção abre todo dia: as peças com medida, material e acabamento, a arte anexada, o prazo
 * prometido, e onde registrar o início e o fim da impressão (apontamento, US-COMVIS-004). Daqui também
 * se avança a etapa, agenda a instalação e se chega na venda que a OS gerou.
 *
 * A tela não decide o que pode: avançar etapa é `POST /comunicacao-visual/api/os/{id}/etapa`, apontar é a API
 * de apontamentos e agendar é a Agenda (que recebe `?os={id}` já escolhida). Quando a API recusa, a mensagem
 * dela aparece no alerta. Sem preço: o valor fica no orçamento (link só para quem vê orçamento).
 *
 * A venda e o orçamento de comunicação visual moram na Venda V3 (decisão do [W]); a ficha só leva até eles.
 *
 * @see resources/js/Pages/ComunicacaoVisual/Ordem.charter.md
 * @see resources/js/Pages/ComunicacaoVisual/Ordem.casos.md
 * @see Modules/ComunicacaoVisual/Services/FichaDaOs.php
 */
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, ClipboardList, FileText, LoaderCircle, Play, Square, X } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Recusa } from './_components/campo';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import type { PedidoConfirmacao } from '@/Hooks/useConfirmarAcao';
import { perguntaDeSeguir, ROTULO_ETAPA, rotuloAcao } from './_lib/etapa';
import { ArquivosDaOs } from './_components/ArquivosDaOs';
import { comPrefixo } from './_components/rotulos';
import { SePrecisar, type Bloco } from './_components/SePrecisar';
import { MaterialGuardado, MetroDaBobina } from './_components/MaterialDaOs';
import { EsperaDoCliente, Garantia, MaterialDoEstoque, ParaProduzir, PecasDoCliente, Retalhos, VendaNaoNasceu } from './_components/DiaADiaDaOs';
import { ConferirArte } from './_components/LeiturasComIa';
import { GarantiaPorParte, ObraDaOs, PedirPortfolio, QuemMudou, SaldoDaOs, SugerirAgenda } from './_components/NaOrdem';
import { CombinadoDaOs, DadosVariaveis, Laudos, LinkDeAndamento, OndeProduzir } from './_components/MediaEGrandeDaOs';
import { Entregas, Historico, MudarInstalacao, MudarOuCancelar, Pendencias, Terceiros, type Mudancas } from './_components/MudancasDaOs';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

export interface FichaOs {
  id: number;
  numero: string;
  etapa: string;
  proximas: string[];
  inicio: string | null;
  prazo: string | null;
  concluida_em: string | null;
  observacoes: string | null;
  cliente: string | null;
  cliente_id?: number | null;
  /** O orçamento cobrou instalação: pronta, a OS vai instalar, e não sair no balcão. */
  vai_instalar?: boolean;
}
export interface PecaOs {
  id: number;
  orcamento_item_id: number | null;
  descricao: string;
  material: string | null;
  largura_m: number | null;
  altura_m: number | null;
  quantidade: number;
  area_m2: number | null;
  observacoes: string | null;
  acabamentos: string[];
  de_bobina?: boolean;
}
export interface ArquivoOs { id: number; nome: string; url: string }
export interface InstalacaoOs { id: number; inicio: string | null; fim: string | null; veiculo: string | null; status: string; /** Equipe ou terceirizado. */ quem?: string | null; /** Só na que espera nova data. */ faltou?: string | null }
export interface ApontamentoOs {
  id: number;
  operador: string | null;
  maquina: string | null;
  iniciado_em: string | null;
  finalizado_em: string | null;
  duracao_segundos: number | null;
  m2_produzido: number | null;
  m2_orcado: number | null;
  m2_refugo?: number;
  refugo_motivo?: string | null;
  lote?: string | null;
  peca?: string | null;
  situacao: 'em_andamento' | 'finalizado' | 'cancelado';
  observacoes: string | null;
}
/** Mudança que a Jana preencheu pela conversa e espera a pessoa salvar (UC-JUNICA-34 · UC-CVOSF-09). */
export interface RascunhoJana {
  id: number;
  campos: { campo: string; rotulo: string; de: string; para: string; de_rotulo: string; para_rotulo: string; sem_volta?: string }[];
  motivo: string | null;
  vencido: boolean;
}
export interface MeuApontamento { id: number; os_id: number; os_numero: string | null; maquina: string | null; iniciado_em: string | null; /** m² que ainda falta produzir, para sugerir. */ m2_falta?: number | null }

interface Props {
  os: FichaOs;
  orcamento: { id: number; numero: string } | null;
  venda: { id: number; numero: string } | null;
  itens: PecaOs[];
  arquivos: ArquivoOs[];
  instalacoes: InstalacaoOs[];
  apontamentos: ApontamentoOs[];
  meuApontamento: MeuApontamento | null;
  hoje?: string;
  podeAvancar?: boolean;
  podeAgendar?: boolean;
  podeApontar?: boolean;
  podeVerOrcamento?: boolean;
  podeEmitirNfse?: boolean;
  rascunho?: RascunhoJana | null;
  /** US-COMVIS-024..030: funções que a empresa ligou para quando o combinado muda, e o histórico. */
  mudancas?: Mudancas;
  podeMudarPedido?: boolean;
  /** Etapa que seria recusada agora => motivo. */
  travas?: Record<string, string> | [];
  podeAnexar?: boolean;
  /** Máquinas do cadastro da produção; vazio = a pessoa escreve o nome. */
  maquinas?: { id: number; nome: string }[];
  /** A OS entregue vira venda sozinha nesta instalação (config do faturamento). Opcional: servidor antigo não manda. */
  viraVenda?: boolean;
}

const ESTADO_INSTALACAO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = {
  agendada: ['Agendada', 'info'],
  em_execucao: ['Em execução', 'warning'],
  aguardando_reagendamento: ['A reagendar', 'warning'],
  concluida: ['Concluída', 'success'],
  cancelada: ['Cancelada', 'neutral'],
};

/** Valor do item "todas" e "outra" nas listas: o Select da casa não aceita vazio. */
const TODAS = 'todas';
const dataBr = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '—');
// Data e hora saem do texto ISO do servidor, sem conversão para o fuso do navegador (mesma regra da Agenda).
const quando = (iso: string | null) => (iso ? `${dataBr(iso.slice(0, 10))} ${iso.slice(11, 16)}` : '—');
const metros = (n: number | null) => (n == null ? '—' : n.toLocaleString('pt-BR', { maximumFractionDigits: 3 }));

function duracao(seg: number | null): string {
  if (seg == null) return '—';
  const h = Math.floor(seg / 3600);
  const m = Math.round((seg % 3600) / 60);
  return h > 0 ? `${h} h ${m} min` : `${m} min`;
}

/** Erro da resposta do servidor. 409 é "o registro mudou" (UC-JUNICA-37); `confirmar` é uma pergunta, não uma recusa (UC-CVFIC-04). */
class ErroDoServidor extends Error {
  readonly status: number;
  readonly confirmar: boolean;

  constructor(message: string, status: number, confirmar = false) {
    super(message);
    this.status = status;
    this.confirmar = confirmar;
  }
}

async function pedirAoServidor(url: string, corpo: Record<string, unknown>, metodo = 'POST'): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, {
    method: metodo,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrf,
      'X-Requested-With': 'XMLHttpRequest',
    },
    ...(metodo === 'GET' ? {} : { body: JSON.stringify(corpo) }),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    const primeiroErro = data?.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new ErroDoServidor(primeiroErro || data?.message || `Não deu certo agora (erro ${res.status}). Tente de novo.`, res.status, data?.confirmar === true);
  }
  return data;
}

export default function Ordem({
  os,
  orcamento,
  venda,
  itens,
  arquivos,
  instalacoes,
  apontamentos,
  meuApontamento,
  hoje,
  podeAvancar = false,
  podeAgendar = false,
  podeApontar = false,
  podeVerOrcamento = false,
  podeEmitirNfse = false,
  rascunho = null,
  mudancas,
  podeMudarPedido = false,
  viraVenda = true,
  travas = {},
  podeAnexar = false,
  maquinas = [],
}: Props) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const encerrada = os.etapa === 'concluida' || os.etapa === 'cancelada';
  const atrasada = !!hoje && !!os.prazo && os.prazo < hoje && !encerrada;

  const [gravando, setGravando] = useState(false);
  const { pedir, dialogo } = useConfirmarAcao();
  /** Muda a cada gravação: os cartões que buscam sozinhos (saldo, garantia, obra) leem de novo. */
  const [versao, setVersao] = useState(0);
  const emDia = useRef(true);

  const recarregar = () =>
    new Promise<void>((pronto) => {
      emDia.current = true;
      setVersao((n) => n + 1);
      router.reload({ onFinish: () => pronto() });
    });

  /** Grava e só devolve com a ficha nova na tela: o formulário não fecha mostrando os números de antes. */
  async function enviar(url: string, corpo: Record<string, unknown>, metodo = 'POST'): Promise<unknown> {
    if (metodo === 'GET') setGravando(false); // só leitura: não promete que gravou
    const r = await pedirAoServidor(url, corpo, metodo);
    if (metodo === 'GET') emDia.current = true;
    else await recarregar();
    return r;
  }

  async function agir(fn: () => Promise<unknown>) {
    setOcupado(true);
    setGravando(true);
    setErro(null);
    emDia.current = false;
    try {
      await fn();
      if (!emDia.current) await recarregar();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu certo agora.');
      // Um colega mudou a OS (UC-JUNICA-37): recarrega para a ficha mostrar a OS de agora e o rascunho vencido.
      if (e instanceof ErroDoServidor && e.status === 409) router.reload();
    } finally {
      setOcupado(false);
      setGravando(false);
    }
  }

  const mudarEtapa = (etapa: string, extra: Record<string, unknown> = {}) =>
    void agir(async () => {
      try {
        await enviar(`/comunicacao-visual/api/os/${os.id}/etapa`, { etapa, ...extra });
      } catch (e) {
        if (!(e instanceof ErroDoServidor) || !e.confirmar) throw e;
        emDia.current = true;
        pedir(perguntaDeSeguir(etapa, e.message, () => mudarEtapa(etapa, { ...extra, mesmo_assim: true })));
      }
    });

  const motivoDaTrava = (para: string) => (travas as Record<string, string>)[para];
  const aberta = (s: string) => !['concluida', 'cancelada'].includes(s);
  const instalar = instalacoes.some((i) => aberta(i.status)) || (!!os.vai_instalar && !instalacoes.some((i) => i.status === 'concluida'));
  // Na etapa Instalação sem ninguém marcado, o próximo passo é agendar, não entregar (UC-CVFIC-17).
  const faltaAgendar = os.etapa === 'instalacao' && podeAgendar && instalacoes.every((i) => i.status === 'cancelada');
  const destaque = faltaAgendar ? null : os.proximas.includes('instalacao') && instalar ? 'instalacao' : 'concluida';
  const semVistoria = !mudancas?.ligado.envelopamento ? undefined : mudancas.pecas_do_cliente?.find((p) => p.placa && !p.devolvida_em && !p.vistoria_em);
  const avisosDaArte = arquivos.flatMap((a) => (mudancas?.arquivos_conferidos?.[a.id]?.graves ?? []).map((g) => `${a.nome}: ${g}`));
  const ligado = mudancas?.ligado ?? {};
  const mexe = podeAvancar && !encerrada;
  const bloco = { osId: os.id, ocupado, agir, enviar };

  // Cada função ligada tem o seu cartão. Com registro, ou quando a OS pede, ele fica na ficha; sem uso, vira um botão no fim.
  const blocos: Bloco[] = !mudancas ? [] : [
    ...(mudancas.parada || mudancas.arte || (mexe && Object.keys(mudancas.motivos_de_parada ?? {}).length > 0)
      ? [{ id: 'espera', nome: mudancas.arte ? 'Parar a OS ou alterar a arte' : 'Parar a OS', vazio: !mudancas.parada && !mudancas.arte?.feitas && !(os.etapa === 'arte' && mudancas.arte), no: <EsperaDoCliente {...bloco} m={mudancas} podeMudar={mexe} /> }] : []),
    ...(ligado.pecas_do_cliente ? [{ id: 'pecas-do-cliente', nome: 'Peça ou veículo do cliente', vazio: (mudancas.pecas_do_cliente ?? []).length === 0, no: <PecasDoCliente {...bloco} pecas={itens} m={mudancas} podeMudar={mexe} podeFechar={podeAvancar} /> }] : []),
    ...(ligado.retalhos && (!encerrada || (os.etapa === 'cancelada' && (mudancas.retalhos_usados ?? []).length > 0))
      ? [{ id: 'retalhos', nome: 'Guardar a sobra', vazio: (mudancas.retalhos ?? []).length === 0 && (mudancas.retalhos_usados ?? []).length === 0, no: <Retalhos {...bloco} m={mudancas} podeMudar={mexe} podeFechar={podeAvancar && os.etapa !== 'concluida'} /> }] : []),
    ...((mudancas.dados_variaveis ?? []).length > 0
      ? [{ id: 'dados-variaveis', nome: 'Nomes, números e códigos', vazio: (mudancas.dados_variaveis ?? []).every((p) => p.total === 0), no: <DadosVariaveis {...bloco} m={mudancas} podeMudar={mexe} podeFechar={podeAvancar && os.etapa !== 'cancelada'} /> }] : []),
    ...(mudancas.laudos ? [{ id: 'laudos', nome: 'Laudo de qualidade', vazio: mudancas.laudos.feitos.length === 0, no: <Laudos {...bloco} m={mudancas} podeMudar={podeAvancar && os.etapa !== 'arte' && os.etapa !== 'cancelada'} /> }] : []),
    ...(ligado.ia_da_rua && mexe ? [{ id: 'conferir-arte', nome: 'Conferir a arte com IA', vazio: true, no: <ConferirArte osId={os.id} /> }] : []),
    ...(ligado.terceiros ? [{ id: 'terceiros', nome: 'Terceiros e aluguel', vazio: mudancas.terceiros.length === 0, no: <Terceiros {...bloco} m={mudancas} podeMudar={mexe} podeFechar={podeAvancar} /> }] : []),
    ...(ligado.pendencias ? [{ id: 'pendencias', nome: 'Antes de instalar', vazio: mudancas.pendencias.length === 0 && (encerrada || !instalar), no: <Pendencias {...bloco} m={mudancas} podeMudar={mexe} /> }] : []),
  ];
  // Vazio e sem o que fazer nele (OS encerrada, ou quem só vê): não ocupa a tela.
  const semUso = blocos.filter((b) => b.vazio && mexe);
  const usado = (id: string) => blocos.find((b) => b.id === id && !b.vazio)?.no;

  return (
    <>
      <Head title={`${comPrefixo(os.numero)} — Comunicação Visual`} />

      <div data-contract="cabecalho">
        <PageHeader
          leading={<ClipboardList className="h-5 w-5 text-primary" aria-hidden="true" />}
          title={comPrefixo(os.numero)}
          subtitle={os.cliente ?? 'Cliente não informado'}
          below={<ModuleTabs modulo="Comunicação Visual" active="ordens" />}
        />
      </div>

      <div className="space-y-4 p-4 sm:p-6">
        <Button type="button" variant="ghost" size="sm" asChild>
          <Link href="/comunicacao-visual/ordens">
            <ArrowLeft className="mr-1 h-4 w-4" aria-hidden="true" /> Voltar para as OS
          </Link>
        </Button>

        <Recusa erro={erro} contrato="erro" />
        {dialogo}
        {gravando && (
          <Inline gap={2} role="status" data-contract="gravando" className="fixed bottom-4 left-1/2 z-40 -translate-x-1/2 rounded-full border border-border bg-background px-4 py-2 text-sm shadow-md">
            <LoaderCircle className="h-4 w-4 animate-spin text-primary" aria-hidden="true" /> Gravando
          </Inline>
        )}

        {rascunho && (
          <RascunhoDaJana
            rascunho={rascunho}
            etapaAgora={ROTULO_ETAPA[os.etapa] ?? os.etapa}
            ocupado={ocupado}
            onSalvar={(etapa) =>
              mudarEtapa(etapa, { rascunho: rascunho.id })
            }
            onDescartar={() => void agir(() => enviar(`/ia/unica/rascunhos/${rascunho.id}/descartar`, {}))}
          />
        )}

        <Card data-contract="resumo">
          <CardContent>
            <Stack gap={4}>
              <Inline wrap gap={2}>
                <Badge variant={os.etapa === 'concluida' ? 'success' : os.etapa === 'cancelada' ? 'neutral' : 'info'}>
                  {ROTULO_ETAPA[os.etapa] ?? os.etapa}
                </Badge>
                {mudancas?.parada && <Badge variant="warning" data-contract="parada">Parada: {mudancas.parada.motivo.toLowerCase()}</Badge>}
                {atrasada && <Badge variant="danger">Atrasada</Badge>}
                {mudancas?.urgente && <Badge variant="warning">Urgente</Badge>}
              </Inline>
              <Grid fit="xs" gap={4}>
                <Fato rotulo="Prazo prometido" valor={dataBr(os.prazo)} />
                <Fato rotulo="Entregue em" valor={dataBr(os.concluida_em)} />
                <Fato
                  rotulo="Orçamento"
                  valor={
                    orcamento ? (
                      podeVerOrcamento ? (
                        <Link href={`/comunicacao-visual?orcamento=${orcamento.id}`} className="text-primary underline-offset-2 hover:underline">
                          {orcamento.numero}
                        </Link>
                      ) : (
                        orcamento.numero
                      )
                    ) : (
                      'Avulsa'
                    )
                  }
                />
                <Fato
                  rotulo="Venda"
                  valor={
                    venda ? (
                      <a href={`/sells/${venda.id}`} className="text-primary underline-offset-2 hover:underline">
                        {venda.numero}
                      </a>
                    ) : (
                      viraVenda || !encerrada ? 'Ainda não faturada' : os.etapa === 'cancelada' ? 'Sem venda' : <LancarAVenda cliente={os.cliente_id ?? null} />
                    )
                  }
                />
              </Grid>
              {os.observacoes && <p className="whitespace-pre-line text-sm text-muted-foreground">{os.observacoes}</p>}
              {podeAvancar && os.proximas.length > 0 && !(mudancas?.parada && mudancas.ligado.espera_cliente) && (
                <Stack gap={2} data-contract="avancar">
                  <Inline wrap gap={2}>
                    {faltaAgendar && <Button size="sm" asChild><Link href={`/comunicacao-visual/agenda?os=${os.id}`}>Agendar instalação</Link></Button>}
                    {os.proximas.map((para) => (
                      <Button key={para} type="button" size="sm" variant={para === destaque ? 'default' : 'outline'} disabled={ocupado || !!motivoDaTrava(para)} aria-describedby={motivoDaTrava(para) ? `trava-${para}` : undefined} onClick={() => mudarEtapa(para)}>
                        {rotuloAcao(para)}
                      </Button>
                    ))}
                  </Inline>
                  {os.proximas.filter((para) => motivoDaTrava(para)).map((para) => <p key={para} id={`trava-${para}`} className="text-sm text-muted-foreground">{motivoDaTrava(para)}</p>)}
                </Stack>
              )}
              {mudancas && !encerrada && (
                <MudarOuCancelar osId={os.id} m={mudancas} podeMudar={podeAvancar} podeMudarPedido={podeMudarPedido} ocupado={ocupado} agir={agir} enviar={enviar} />
              )}
              {mudancas && <OndeProduzir osId={os.id} m={mudancas} podeMudar={podeAvancar && (os.etapa === 'arte' || os.etapa === 'producao')} ocupado={ocupado} agir={agir} enviar={enviar} />}
              {mudancas?.ligado.andamento_link && podeAvancar && os.etapa !== 'cancelada' && <LinkDeAndamento osId={os.id} ocupado={ocupado} agir={agir} enviar={enviar} />}
              {!venda && mudancas && <VendaNaoNasceu osId={os.id} m={mudancas} podeMudar={podeMudarPedido} ocupado={ocupado} agir={agir} enviar={enviar} />}
              {/* UC-CVOSF-10: a nota de serviço sai da venda da OS, só com a parte de serviço (`separada=1`). */}
              {podeEmitirNfse && os.etapa === 'concluida' && (
                <div data-contract="nfse">
                  {venda ? (
                    <Button type="button" size="sm" asChild>
                      <Link href={`/nfse/emitir?transaction_id=${venda.id}&separada=1`}>Emitir NFS-e</Link>
                    </Button>
                  ) : (
                    <p className="text-sm text-muted-foreground">{viraVenda ? 'A NFS-e sai depois que a OS virar venda.' : 'Para emitir a NFS-e, lance a venda deste pedido.'}</p>
                  )}
                </div>
              )}
            </Stack>
          </CardContent>
        </Card>

        {mudancas && !encerrada && <ParaProduzir {...bloco} etapa={os.etapa} m={mudancas} podeMudar={podeAvancar} semArquivo={arquivos.length === 0} avisos={avisosDaArte} pedir={pedir} />}
        {mudancas?.ligado.saldo_da_os && podeMudarPedido && <SaldoDaOs osId={os.id} versao={versao} />}
        {usado('espera')}
        {mudancas && <CombinadoDaOs m={mudancas} />}

        <Card data-contract="pecas">
          <CardHeader>
            <CardTitle className="text-sm font-medium">O que produzir</CardTitle>
          </CardHeader>
          <CardContent>
            {itens.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                Esta OS não tem peças: foi aberta sem orçamento. As medidas ficam nas observações acima.
              </p>
            ) : (
              <ul className="divide-y divide-border">
                {itens.map((p, i) => {
                  const previsto = mudancas?.consumo?.pecas?.find((x) => x.id === p.id);
                  return (
                  <li key={p.id} className="py-3 text-sm">
                    <Stack gap={1}>
                      <Inline wrap gap={2}>
                        <span className="font-medium text-foreground">
                          {i + 1}. {p.descricao}
                        </span>
                        {p.material && <Badge variant="outline">{p.material}</Badge>}
                      </Inline>
                      <span className="tabular-nums text-muted-foreground">
                        {metros(p.largura_m)} × {metros(p.altura_m)} m · {p.quantidade} {p.quantidade === 1 ? 'unidade' : 'unidades'} ·{' '}
                        {metros(p.area_m2)} m²
                      </span>
                      {previsto && <span className="text-xs tabular-nums text-muted-foreground">Material previsto do estoque: {metros(previsto.m2)} m² ({previsto.motivo})</span>}
                      {p.acabamentos.length > 0 && (
                        <Inline wrap gap={1}>
                          {p.acabamentos.map((a, k) => (
                            <Badge key={k} variant="secondary">
                              {a}
                            </Badge>
                          ))}
                        </Inline>
                      )}
                      {p.observacoes && <span className="text-xs text-muted-foreground">{p.observacoes}</span>}
                    </Stack>
                  </li>
                  );
                })}
              </ul>
            )}
          </CardContent>
        </Card>

        <ArquivosDaOs osId={os.id} arquivos={arquivos} m={mudancas} aprovada={['arte', 'producao'].includes(os.etapa) && !!mudancas?.liberacao?.arte} podeAnexar={podeAnexar && !encerrada} podeRevisar={podeAvancar} ocupado={ocupado} agir={agir} pedir={pedir} />

        <Producao
          os={os}
          itens={itens}
          apontamentos={apontamentos}
          meu={meuApontamento}
          podeApontar={podeApontar && !encerrada}
          motivosDeRefugo={mudancas?.motivos_de_refugo ?? []}
          segura={mudancas?.segura_impressao ?? null}
          avancaSozinha={!!mudancas?.ligado.comecar_avanca}
          semVistoria={semVistoria?.placa ?? null}
          maquinas={maquinas}
          baixaNaHora={!!mudancas?.consumo}
          ocupado={ocupado}
          agir={agir}
          pedir={pedir}
        />

        {mudancas && <MetroDaBobina {...bloco} m={mudancas} podeConfirmar={(podeAvancar || podeApontar) && !encerrada} podeDesfazer={mexe} />}
        {mudancas && <MaterialGuardado {...bloco} m={mudancas} podeMudar={mexe} />}
        {mudancas && <MaterialDoEstoque m={mudancas} />}
        {usado('pecas-do-cliente')}
        {usado('retalhos')}
        {usado('dados-variaveis')}
        {usado('laudos')}
        {usado('terceiros')}
        {usado('pendencias')}

        <Card data-contract="instalacoes">
          <CardHeader>
            <CardTitle className="text-sm font-medium">
              <Inline asChild gap={2}>
                <span>
                  <CalendarDays className="h-4 w-4 text-primary" aria-hidden="true" /> Instalação
                </span>
              </Inline>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Stack gap={3}>
              {instalacoes.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma instalação agendada para esta OS.</p>
              ) : (
                <ul className="divide-y divide-border">
                  {instalacoes.map((inst) => {
                    const [rotulo, tom] = ESTADO_INSTALACAO[inst.status] ?? [inst.status, 'neutral'];
                    return (
                      <Inline asChild wrap gap={2} key={inst.id}>
                        <li className="py-2 text-sm">
                          <span className="tabular-nums">
                            {quando(inst.inicio)}
                            {inst.fim ? ` até ${inst.fim.slice(11, 16)}` : ''}
                          </span>
                          {inst.veiculo && <span className="text-muted-foreground">· {inst.veiculo}</span>}
                          {inst.quem && <span className="text-muted-foreground">· {inst.quem}</span>}
                          <Badge variant={tom}>{rotulo}</Badge>
                          <Button type="button" variant="ghost" size="sm" className="ml-auto" asChild>
                            <Link href={`/comunicacao-visual/instalacoes/${inst.id}`}>Abrir</Link>
                          </Button>
                          {inst.faltou && <p className="basis-full text-muted-foreground">{inst.faltou}</p>}
                          {mudancas?.ligado.mudar_instalacao && podeAgendar && !encerrada && !['concluida', 'cancelada'].includes(inst.status) && (
                            <MudarInstalacao inst={inst} veValor={podeVerOrcamento} ocupado={ocupado} agir={agir} enviar={enviar} />
                          )}
                        </li>
                      </Inline>
                    );
                  })}
                </ul>
              )}
              {podeAgendar && !encerrada && (
                <div>
                  <Button type="button" variant="outline" size="sm" asChild data-contract="agendar">
                    <Link href={`/comunicacao-visual/agenda?os=${os.id}`}>Agendar instalação</Link>
                  </Button>
                </div>
              )}
              {mudancas?.ligado.atencao_do_dia && podeAgendar && !encerrada && <SugerirAgenda osId={os.id} />}
            </Stack>
          </CardContent>
        </Card>
        {mudancas?.ligado.equipe_de_rua && instalacoes.length > 1 && <ObraDaOs osId={os.id} podeMudar={podeAgendar && !encerrada} versao={versao} />}

        {mudancas?.ligado.entregas && itens.length > 0 && (os.etapa !== 'cancelada' || mudancas.entregas.length > 0) && (
          <Entregas {...bloco} m={mudancas} podeFaturar={podeMudarPedido} podeMudar={mexe} cancelada={os.etapa === 'cancelada'} />
        )}
        {mudancas && <Garantia m={mudancas} />}
        {mudancas?.ligado.manutencao && os.etapa === 'concluida' && <GarantiaPorParte osId={os.id} versao={versao} />}
        {mudancas?.ligado.portfolio && podeAvancar && instalacoes.some((i) => i.status === 'concluida') && <PedirPortfolio osId={os.id} sugestao={itens[0]?.descricao ?? ''} />}
        <SePrecisar blocos={semUso} />
        {mudancas && <Historico m={mudancas} />}
        {mudancas && podeAvancar && <QuemMudou osId={os.id} />}
      </div>
    </>
  );
}

/**
 * A Jana preencheu, a pessoa salva (UC-CVOSF-09). Salvar é o mesmo avançar etapa da tela, com o id do
 * rascunho: a permissão e a regra de etapa são conferidas de novo no servidor. Se a OS mudou depois que a
 * Jana preencheu, o rascunho está vencido: só dá para descartar e pedir de novo.
 */
function RascunhoDaJana({
  rascunho,
  etapaAgora,
  ocupado,
  onSalvar,
  onDescartar,
}: {
  rascunho: RascunhoJana;
  etapaAgora: string;
  ocupado: boolean;
  onSalvar: (etapa: string) => void;
  onDescartar: () => void;
}) {
  const etapa = rascunho.campos.find((c) => c.campo === 'etapa');

  return (
    <Alert data-contract="rascunho-jana">
      <AlertTitle>{rascunho.vencido ? 'A OS mudou depois que a Jana preencheu' : 'A Jana preencheu, falta você salvar'}</AlertTitle>
      <AlertDescription>
        <Stack gap={2}>
          <ul className="text-sm">
            {rascunho.campos.map((c) => (
              <li key={c.campo}>
                {c.rotulo}: {c.de_rotulo} → <strong>{c.para_rotulo}</strong>
              </li>
            ))}
          </ul>
          {rascunho.motivo && <p className="text-sm text-muted-foreground">{rascunho.motivo}</p>}
          {/* Dito antes do Salvar (UC-JUNICA-38): o que a tela não sabe desfazer depois de salvo. */}
          {!rascunho.vencido &&
            rascunho.campos
              .filter((c) => c.sem_volta)
              .map((c) => (
                <p key={`sem-volta-${c.campo}`} className="text-sm" data-contract="rascunho-sem-volta">
                  {c.sem_volta}
                </p>
              ))}
          {rascunho.vencido && (
            <p className="text-sm">
              Agora a OS está em <strong>{etapaAgora}</strong>. Nada foi gravado. Descarte e peça de novo na conversa,
              sobre a OS como está agora, se ainda quiser a mudança.
            </p>
          )}
          <Inline wrap gap={2}>
            {!rascunho.vencido && etapa && (
              <Button type="button" size="sm" disabled={ocupado} onClick={() => onSalvar(etapa.para)}>
                Salvar
              </Button>
            )}
            <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={onDescartar}>
              Descartar
            </Button>
          </Inline>
        </Stack>
      </AlertDescription>
    </Alert>
  );
}

/** A venda à mão abre com o cliente; peças e valor a pessoa digita, e a ficha não promete outra coisa. */
function LancarAVenda({ cliente }: { cliente: number | null }) {
  return (
    <Stack gap={0}>
      <a href={cliente ? `/sells/create?contact_id=${cliente}` : '/sells/create'} className="text-primary underline-offset-2 hover:underline">Lançar a venda</a>
      <span className="text-xs font-normal text-muted-foreground">{cliente ? 'Abre com o cliente. ' : ''}Digite as peças, o valor e o que já foi pago.</span>
    </Stack>
  );
}

function Fato({ rotulo, valor }: { rotulo: string; valor: ReactNode }) {
  return (
    <Stack gap={0}>
      <span className="text-xs text-muted-foreground">{rotulo}</span>
      <span className="text-sm font-medium text-foreground">{valor}</span>
    </Stack>
  );
}

/**
 * Apontamento de produção (US-COMVIS-004): iniciar com a peça e a máquina, finalizar com os m² produzidos,
 * ou cancelar com o motivo. Um apontamento aberto por pessoa: se ele está noutra OS, a tela leva até lá.
 */
export function Producao({
  os,
  itens,
  apontamentos,
  meu,
  podeApontar,
  motivosDeRefugo = [],
  segura = null,
  avancaSozinha = false,
  semVistoria = null,
  maquinas = [],
  baixaNaHora = false,
  ocupado,
  agir,
  pedir,
}: {
  os: FichaOs;
  itens: PecaOs[];
  apontamentos: ApontamentoOs[];
  meu: MeuApontamento | null;
  podeApontar: boolean;
  /** US-COMVIS-040: vazio = função desligada, e a tela não pergunta perda nem lote. */
  motivosDeRefugo?: string[];
  /** US-COMVIS-082: por que a máquina não pode começar agora; nulo = pode. */
  segura?: string | null;
  /** Placa do veículo que ainda espera a vistoria assinada (UC-CVENV-11). */
  semVistoria?: string | null;
  /** "Começar o trabalho muda a etapa" ligada: sem ela a OS continua em Arte. */
  avancaSozinha?: boolean;
  maquinas?: { id: number; nome: string }[];
  /** O material sai do estoque ao terminar (US-COMVIS-083). */
  baixaNaHora?: boolean;
  ocupado: boolean;
  agir: (fn: () => Promise<unknown>) => void;
  /** Abre a pergunta da página; sem ela, a pergunta do servidor aparece como erro. */
  pedir?: (p: PedidoConfirmacao) => void;
}) {
  const [peca, setPeca] = useState('');
  const [maquina, setMaquina] = useState('');
  const [m2, setM2] = useState('');
  const [obs, setObs] = useState('');
  const [perda, setPerda] = useState({ m2: '', motivo: '', lote: '' });
  const perdeu = parseDecimalPtBR(perda.m2) > 0;
  const [cancelando, setCancelando] = useState(false);
  const [motivo, setMotivo] = useState('');
  const pecasApontaveis = itens.filter((p) => p.orcamento_item_id !== null);
  const aquiAberto = meu !== null && meu.os_id === os.id;
  const abertoNoutra = meu !== null && meu.os_id !== os.id;
  const doCadastro = maquinas.some((x) => x.nome === maquina);
  const [outraMaquina, setOutraMaquina] = useState(false);
  // Sem dizer a peça e com mais de um material, não dá para saber o que saiu: o estoque só baixa na entrega.
  const estoqueSoNaEntrega = baixaNaHora && peca === '' && new Set(itens.map((p) => p.material).filter(Boolean)).size > 1;

  function iniciar(e: FormEvent) {
    e.preventDefault();
    // Cada impressão começa em branco: a perda da peça anterior não pode sair do estoque de novo.
    setM2('');
    setObs('');
    setPerda({ m2: '', motivo: '', lote: '' });
    agir(() =>
      pedirAoServidor('/comunicacao-visual/api/apontamentos/iniciar', {
        os_id: os.id,
        orcamento_item_id: peca ? Number(peca) : null,
        maquina: maquina.trim() || null,
      }),
    );
  }

  // UC-CVAPT-06: m² muito acima da OS volta como pergunta; confirmado, vai de novo com `mesmo_assim`.
  const enviarProducao = (mesmoAssim: boolean) => {
    if (!meu) return;
    agir(async () => {
      try {
        await pedirAoServidor(`/comunicacao-visual/api/apontamentos/${meu.id}/finalizar`, {
          m2_produzido: m2.trim() === '' ? '' : String(parseDecimalPtBR(m2)),
          observacoes: obs.trim() || null,
          ...(motivosDeRefugo.length > 0 ? { m2_refugo: perdeu ? String(parseDecimalPtBR(perda.m2)) : null, refugo_motivo: perdeu ? perda.motivo : null, lote: perda.lote.trim() || null } : {}),
          ...(mesmoAssim ? { mesmo_assim: true } : {}),
        });
      } catch (e) {
        if (!pedir || !(e instanceof ErroDoServidor) || !e.confirmar) throw e;
        pedir({ titulo: 'Confira os m² produzidos', descricao: e.message, rotuloConfirmar: 'Está certo, gravar', onConfirmar: () => enviarProducao(true) });
      }
    });
  };

  function finalizar(e: FormEvent) {
    e.preventDefault();
    enviarProducao(false);
  }

  function cancelar(e: FormEvent) {
    e.preventDefault();
    if (!meu) return;
    agir(() => pedirAoServidor(`/comunicacao-visual/api/apontamentos/${meu.id}/cancelar`, { motivo: motivo.trim() }));
  }

  return (
    <Card data-contract="producao">
      <CardHeader>
        <CardTitle className="text-sm font-medium">Produção</CardTitle>
      </CardHeader>
      <CardContent>
        <Stack gap={4}>
          {podeApontar && abertoNoutra && meu && (
            <Alert>
              <AlertDescription>
                Você está produzindo a{' '}
                <Link href={`/comunicacao-visual/ordens/${meu.os_id}`} className="font-medium text-primary underline-offset-2 hover:underline">
                  {comPrefixo(meu.os_numero ?? `#${meu.os_id}`)}
                </Link>
                . Finalize ou cancele lá antes de começar esta.
              </AlertDescription>
            </Alert>
          )}

          {podeApontar && aquiAberto && meu && (
            <Stack gap={3} data-contract="apontamento-aberto">
              <p className="text-sm">
                Produzindo desde <b className="tabular-nums">{quando(meu.iniciado_em)}</b>
                {meu.maquina ? ` na ${meu.maquina}` : ''}.
              </p>
              {!cancelando ? (
                <Stack asChild gap={2}>
                  <form onSubmit={finalizar}>
                    <Grid fit="sm" gap={2}>
                      <Stack gap={1}>
                        <Label htmlFor="ap-m2">m² produzidos</Label>
                        <Input id="ap-m2" inputMode="decimal" value={m2} onChange={(e) => setM2(e.target.value)} required />
                        {!!meu.m2_falta && m2.trim() === '' && <div><Button type="button" size="sm" variant="ghost" onClick={() => setM2(metros(meu.m2_falta ?? 0))}>Usar os {metros(meu.m2_falta)} m² que faltam</Button></div>}
                      </Stack>
                      <Stack gap={1}>
                        <Label htmlFor="ap-obs">Observação (opcional)</Label>
                        <Input id="ap-obs" value={obs} maxLength={500} onChange={(e) => setObs(e.target.value)} />
                      </Stack>
                      {motivosDeRefugo.length > 0 && (
                        <>
                          <Stack gap={1}>
                            <Label htmlFor="ap-refugo">m² perdidos (opcional)</Label>
                            <Input id="ap-refugo" inputMode="decimal" value={perda.m2} onChange={(e) => setPerda({ ...perda, m2: e.target.value })} />
                          </Stack>
                          {perdeu && (
                            <Stack gap={1}>
                              <Label htmlFor="ap-refugo-motivo">Por que se perdeu</Label>
                              <Select value={perda.motivo} onValueChange={(motivo) => setPerda({ ...perda, motivo })}>
                                <SelectTrigger id="ap-refugo-motivo"><SelectValue placeholder="Escolha" /></SelectTrigger>
                                <SelectContent>{motivosDeRefugo.map((x) => <SelectItem key={x} value={x}>{x}</SelectItem>)}</SelectContent>
                              </Select>
                            </Stack>
                          )}
                          <Stack gap={1}>
                            <Label htmlFor="ap-lote">Lote da bobina (opcional)</Label>
                            <Input id="ap-lote" value={perda.lote} maxLength={60} onChange={(e) => setPerda({ ...perda, lote: e.target.value })} />
                          </Stack>
                        </>
                      )}
                    </Grid>
                    <Inline wrap gap={2}>
                      <Button type="submit" size="sm" disabled={ocupado || m2.trim() === '' || (perdeu && motivosDeRefugo.length > 0 && perda.motivo === '')}>
                        <Square className="mr-1 h-4 w-4" aria-hidden="true" /> Terminar o trabalho
                      </Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setCancelando(true)}>
                        Comecei por engano
                      </Button>
                    </Inline>
                  </form>
                </Stack>
              ) : (
                <Stack asChild gap={2}>
                  <form onSubmit={cancelar}>
                    <Stack gap={1}>
                      <Label htmlFor="ap-motivo">Por que cancelar? (mínimo 5 letras)</Label>
                      <Input id="ap-motivo" value={motivo} maxLength={500} onChange={(e) => setMotivo(e.target.value)} required />
                    </Stack>
                    <Inline wrap gap={2}>
                      <Button type="submit" size="sm" variant="destructive" disabled={ocupado || motivo.trim().length < 5}>
                        <X className="mr-1 h-4 w-4" aria-hidden="true" /> Cancelar o registro
                      </Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setCancelando(false)}>
                        Voltar
                      </Button>
                    </Inline>
                  </form>
                </Stack>
              )}
            </Stack>
          )}

          {podeApontar && meu === null && segura && <p className="text-sm text-muted-foreground" data-contract="impressao-segura">{segura}</p>}
          {podeApontar && meu === null && !segura && (
            <Stack asChild gap={2}>
              <form onSubmit={iniciar} data-contract="iniciar">
                <Grid fit="sm" gap={2}>
                  {pecasApontaveis.length > 0 && (
                    <Stack gap={1}>
                      <Label htmlFor="ap-peca">Peça (opcional)</Label>
                      <Select value={peca || TODAS} onValueChange={(v) => setPeca(v === TODAS ? '' : v)}>
                        <SelectTrigger id="ap-peca" className="w-full">
                          <SelectValue placeholder="A OS inteira" />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value={TODAS}>A OS inteira</SelectItem>
                          {pecasApontaveis.map((p, i) => (
                            <SelectItem key={p.id} value={String(p.orcamento_item_id)}>
                              {i + 1}. {p.descricao}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </Stack>
                  )}
                  <Stack gap={1}>
                    <Label htmlFor="ap-maquina">Máquina (opcional)</Label>
                    {maquinas.length > 0 && (
                      <Select value={outraMaquina ? TODAS : doCadastro ? maquina : ''} onValueChange={(v) => { setOutraMaquina(v === TODAS); setMaquina(v === TODAS ? '' : v); }}>
                        <SelectTrigger id="ap-maquina" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                        <SelectContent>
                          {maquinas.map((x) => <SelectItem key={x.id} value={x.nome}>{x.nome}</SelectItem>)}
                          <SelectItem value={TODAS}>Outra</SelectItem>
                        </SelectContent>
                      </Select>
                    )}
                    {(maquinas.length === 0 || outraMaquina) && (
                      <Input id={outraMaquina ? 'ap-maquina-outra' : 'ap-maquina'} aria-label={outraMaquina ? 'Qual máquina' : undefined} value={maquina} maxLength={80} placeholder={outraMaquina ? 'Qual máquina' : 'Ex.: plotter 1'} onChange={(e) => setMaquina(e.target.value)} />
                    )}
                  </Stack>
                </Grid>
                <p className="text-xs text-muted-foreground">
                  Marca o tempo de cada impressão, corte ou montagem{os.etapa === 'arte' && avancaSozinha ? ' e leva a OS para a etapa Produção' : ''}.
                  {estoqueSoNaEntrega && ' Com a OS inteira e mais de um material, o estoque só baixa na entrega: para baixar ao terminar, escolha a peça.'}
                </p>
                {semVistoria && <p role="status" className="text-sm text-warning-fg" data-contract="sem-vistoria">Falta a vistoria assinada do veículo {semVistoria}. Imprimir pode; mexer no veículo, só depois de o cliente assinar.</p>}
                <div>
                  {/* Depois da oficina o passo é entregar ou instalar: aqui sobra só o retrabalho (UC-CVFIC-17). */}
                  <Button type="submit" size="sm" variant={['entrega', 'instalacao'].includes(os.etapa) ? 'outline' : 'default'} disabled={ocupado}>
                    <Play className="mr-1 h-4 w-4" aria-hidden="true" /> Começar o trabalho
                  </Button>
                </div>
              </form>
            </Stack>
          )}

          {apontamentos.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nada registrado ainda. Marque quando começou e quando terminou para saber o tempo gasto.</p>
          ) : (
            <ul className="divide-y divide-border" data-contract="apontamentos">
              {apontamentos.map((a) => (
                <Inline asChild wrap gap={2} key={a.id}>
                  <li className="py-2 text-sm">
                    <FileText className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <span className="tabular-nums">{quando(a.iniciado_em)}</span>
                    <span>{a.peca ?? 'A OS inteira'}</span>
                    <span className="text-muted-foreground">
                      {a.operador ?? 'Operador'}
                      {a.maquina ? ` · ${a.maquina}` : ''}
                    </span>
                    {a.situacao === 'em_andamento' && <Badge variant="warning">Em andamento</Badge>}
                    {a.situacao === 'cancelado' && <Badge variant="neutral">Cancelado</Badge>}
                    {a.lote && <Badge variant="outline">Lote {a.lote}</Badge>}
                    {a.situacao === 'finalizado' && (
                      <span className="ml-auto tabular-nums">
                        {duracao(a.duracao_segundos)} · {metros(a.m2_produzido)} m²
                        {a.m2_orcado != null ? ` de ${metros(a.m2_orcado)} m² orçados` : ''}
                        {a.m2_refugo ? `, mais ${metros(a.m2_refugo)} m² perdidos${a.refugo_motivo ? ` (${a.refugo_motivo.toLowerCase()})` : ''}` : ''}
                      </span>
                    )}
                  </li>
                </Inline>
              ))}
            </ul>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

Ordem.layout = (page: ReactNode) => (
  <AppShellV2
    title="Comunicação Visual"
    breadcrumbItems={[
      { label: 'Comunicação Visual', href: '/comunicacao-visual' },
      { label: 'Ordens de serviço', href: '/comunicacao-visual/ordens' },
      { label: 'Ficha da OS' },
    ]}
  >
    {page}
  </AppShellV2>
);
