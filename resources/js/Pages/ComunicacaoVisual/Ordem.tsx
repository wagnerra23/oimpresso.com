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
import { useState, type FormEvent, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, ClipboardList, FileText, Paperclip, Play, Square, X } from 'lucide-react';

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
import { TextoDaArte } from './_components/Automacao';
import { comPrefixo } from './_components/rotulos';
import { ConferenciaDaArte, EsperaDoCliente, Garantia, MaterialDoEstoque, ParaProduzir, PecasDoCliente, Retalhos, VendaNaoNasceu } from './_components/DiaADiaDaOs';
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
export interface MeuApontamento { id: number; os_id: number; os_numero: string | null; maquina: string | null; iniciado_em: string | null }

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
  /** A OS entregue vira venda sozinha nesta instalação (config do faturamento). Opcional: servidor antigo não manda. */
  viraVenda?: boolean;
}

const ROTULO_ETAPA: Record<string, string> = {
  arte: 'Arte',
  producao: 'Produção',
  finalizando: 'Acabamento',
  entrega: 'Pronta para entrega',
  instalacao: 'Instalação',
  concluida: 'Entregue',
  cancelada: 'Cancelada',
};
const ESTADO_INSTALACAO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = {
  agendada: ['Agendada', 'info'],
  em_execucao: ['Em execução', 'warning'],
  aguardando_reagendamento: ['A reagendar', 'warning'],
  concluida: ['Concluída', 'success'],
  cancelada: ['Cancelada', 'neutral'],
};

const dataBr = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '—');
// Data e hora saem do texto ISO do servidor, sem conversão para o fuso do navegador (mesma regra da Agenda).
const quando = (iso: string | null) => (iso ? `${dataBr(iso.slice(0, 10))} ${iso.slice(11, 16)}` : '—');
const metros = (n: number | null) => (n == null ? '—' : n.toLocaleString('pt-BR', { maximumFractionDigits: 3 }));
const rotuloAcao = (para: string) => (para === 'concluida' ? 'Marcar entregue' : para === 'entrega' ? 'Marcar pronta para entrega' : `Mandar para ${ROTULO_ETAPA[para] ?? para}`);

function duracao(seg: number | null): string {
  if (seg == null) return '—';
  const h = Math.floor(seg / 3600);
  const m = Math.round((seg % 3600) / 60);
  return h > 0 ? `${h} h ${m} min` : `${m} min`;
}

/** Erro da resposta do servidor, com o status: 409 é "o registro mudou" (UC-JUNICA-37). */
class ErroDoServidor extends Error {
  readonly status: number;

  constructor(message: string, status: number) {
    super(message);
    this.status = status;
  }
}

async function enviar(url: string, corpo: Record<string, unknown>, metodo = 'POST'): Promise<unknown> {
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
    throw new ErroDoServidor(primeiroErro || data?.message || `Não deu certo agora (erro ${res.status}). Tente de novo.`, res.status);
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
}: Props) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const encerrada = os.etapa === 'concluida' || os.etapa === 'cancelada';
  const atrasada = !!hoje && !!os.prazo && os.prazo < hoje && !encerrada;

  async function agir(fn: () => Promise<unknown>) {
    setOcupado(true);
    setErro(null);
    try {
      await fn();
      router.reload();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu certo agora.');
      // Um colega mudou a OS (UC-JUNICA-37): recarrega para a ficha mostrar a OS de agora e o rascunho vencido.
      if (e instanceof ErroDoServidor && e.status === 409) router.reload();
    } finally {
      setOcupado(false);
    }
  }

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

        {rascunho && (
          <RascunhoDaJana
            rascunho={rascunho}
            etapaAgora={ROTULO_ETAPA[os.etapa] ?? os.etapa}
            ocupado={ocupado}
            onSalvar={(etapa) =>
              agir(() => enviar(`/comunicacao-visual/api/os/${os.id}/etapa`, { etapa, rascunho: rascunho.id }))
            }
            onDescartar={() => agir(() => enviar(`/ia/unica/rascunhos/${rascunho.id}/descartar`, {}))}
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
                      viraVenda || !encerrada ? 'Ainda não faturada' : os.etapa === 'cancelada' ? 'Sem venda' : <a href="/sells/create" className="text-primary underline-offset-2 hover:underline">Lançar a venda</a>
                    )
                  }
                />
              </Grid>
              {os.observacoes && <p className="whitespace-pre-line text-sm text-muted-foreground">{os.observacoes}</p>}
              {podeAvancar && os.proximas.length > 0 && !(mudancas?.parada && mudancas.ligado.espera_cliente) && (
                <Inline wrap gap={2} data-contract="avancar">
                  {os.proximas.map((para) => (
                    <Button
                      key={para}
                      type="button"
                      size="sm"
                      variant={para === 'concluida' ? 'default' : 'outline'}
                      disabled={ocupado}
                      onClick={() => agir(() => enviar(`/comunicacao-visual/api/os/${os.id}/etapa`, { etapa: para }))}
                    >
                      {rotuloAcao(para)}
                    </Button>
                  ))}
                </Inline>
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

        {mudancas && !encerrada && <ParaProduzir osId={os.id} etapa={os.etapa} m={mudancas} podeMudar={podeAvancar} ocupado={ocupado} agir={agir} enviar={enviar} />}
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
                {itens.map((p, i) => (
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
                ))}
              </ul>
            )}
          </CardContent>
        </Card>

        <Card data-contract="arquivos">
          <CardHeader>
            <CardTitle className="text-sm font-medium">
              <Inline asChild gap={2}>
                <span>
                  <Paperclip className="h-4 w-4 text-primary" aria-hidden="true" /> Arquivos
                </span>
              </Inline>
            </CardTitle>
          </CardHeader>
          <CardContent>
            {arquivos.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nenhum arquivo. A arte anexada ao orçamento vem para cá quando ele é aprovado.</p>
            ) : (
              <Stack asChild gap={1}>
                <ul>
                  {arquivos.map((a) => (
                    <li key={a.id} className="text-sm">
                      <a href={a.url} target="_blank" rel="noreferrer" className="text-primary underline-offset-2 hover:underline">
                        {a.nome}
                      </a>
                      {mudancas?.arquivos_conferidos?.[a.id] && <ConferenciaDaArte c={mudancas.arquivos_conferidos[a.id]!} />}
                      {mudancas?.artes_revisadas && <TextoDaArte osId={os.id} arquivoId={a.id} nome={a.nome} revisada={mudancas.artes_revisadas[a.id]} podeMudar={podeAvancar} />}
                    </li>
                  ))}
                </ul>
              </Stack>
            )}
          </CardContent>
        </Card>

        <Producao
          os={os}
          itens={itens}
          apontamentos={apontamentos}
          meu={meuApontamento}
          podeApontar={podeApontar && !encerrada}
          motivosDeRefugo={mudancas?.motivos_de_refugo ?? []}
          segura={mudancas?.segura_impressao ?? null}
          ocupado={ocupado}
          agir={agir}
        />

        {mudancas && <MaterialDoEstoque m={mudancas} />}
        {mudancas && <EsperaDoCliente osId={os.id} m={mudancas} podeMudar={podeAvancar && !encerrada} ocupado={ocupado} agir={agir} enviar={enviar} />}
        {mudancas?.ligado.pecas_do_cliente && <PecasDoCliente osId={os.id} pecas={itens} m={mudancas} podeMudar={podeAvancar && !encerrada} podeFechar={podeAvancar} ocupado={ocupado} agir={agir} enviar={enviar} />}
        {mudancas?.ligado.retalhos && (!encerrada || (os.etapa === 'cancelada' && (mudancas.retalhos_usados ?? []).length > 0)) && <Retalhos osId={os.id} m={mudancas} podeMudar={podeAvancar && !encerrada} podeFechar={podeAvancar && os.etapa !== 'concluida'} ocupado={ocupado} agir={agir} enviar={enviar} />}
        {mudancas && <DadosVariaveis osId={os.id} m={mudancas} podeMudar={podeAvancar && !encerrada} ocupado={ocupado} agir={agir} enviar={enviar} />}
        {mudancas && <Laudos osId={os.id} m={mudancas} podeMudar={podeAvancar && os.etapa !== 'arte' && os.etapa !== 'cancelada'} ocupado={ocupado} agir={agir} enviar={enviar} />}
        {mudancas && <Garantia m={mudancas} />}
        {mudancas?.ligado.saldo_da_os && <SaldoDaOs osId={os.id} />}
        {mudancas?.ligado.manutencao && os.etapa === 'concluida' && <GarantiaPorParte osId={os.id} />}
        {mudancas?.ligado.ia_da_rua && podeAvancar && !encerrada && <ConferirArte osId={os.id} />}
        {mudancas?.ligado.terceiros && (
          <Terceiros osId={os.id} m={mudancas} podeMudar={podeAvancar && !encerrada} podeFechar={podeAvancar} ocupado={ocupado} agir={agir} enviar={enviar} />
        )}
        {mudancas?.ligado.pendencias && (
          <Pendencias osId={os.id} m={mudancas} podeMudar={podeAvancar && !encerrada} ocupado={ocupado} agir={agir} enviar={enviar} />
        )}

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
        {mudancas?.ligado.equipe_de_rua && instalacoes.length > 1 && <ObraDaOs osId={os.id} podeMudar={podeAgendar} />}
        {mudancas?.ligado.portfolio && podeAvancar && instalacoes.some((i) => i.status === 'concluida') && <PedirPortfolio osId={os.id} sugestao={itens[0]?.descricao ?? ''} />}

        {mudancas?.ligado.entregas && itens.length > 0 && (
          <Entregas osId={os.id} m={mudancas} podeFaturar={podeMudarPedido} podeMudar={podeAvancar && !encerrada} ocupado={ocupado} agir={agir} enviar={enviar} />
        )}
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
  ocupado,
  agir,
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
  ocupado: boolean;
  agir: (fn: () => Promise<unknown>) => void;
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

  function iniciar(e: FormEvent) {
    e.preventDefault();
    // Cada impressão começa em branco: a perda da peça anterior não pode sair do estoque de novo.
    setM2('');
    setObs('');
    setPerda({ m2: '', motivo: '', lote: '' });
    agir(() =>
      enviar('/comunicacao-visual/api/apontamentos/iniciar', {
        os_id: os.id,
        orcamento_item_id: peca ? Number(peca) : null,
        maquina: maquina.trim() || null,
      }),
    );
  }

  function finalizar(e: FormEvent) {
    e.preventDefault();
    if (!meu) return;
    agir(() =>
      enviar(`/comunicacao-visual/api/apontamentos/${meu.id}/finalizar`, {
        m2_produzido: m2.trim() === '' ? '' : String(parseDecimalPtBR(m2)),
        observacoes: obs.trim() || null,
        ...(motivosDeRefugo.length > 0 ? { m2_refugo: perdeu ? String(parseDecimalPtBR(perda.m2)) : null, refugo_motivo: perdeu ? perda.motivo : null, lote: perda.lote.trim() || null } : {}),
      }),
    );
  }

  function cancelar(e: FormEvent) {
    e.preventDefault();
    if (!meu) return;
    agir(() => enviar(`/comunicacao-visual/api/apontamentos/${meu.id}/cancelar`, { motivo: motivo.trim() }));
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
                        <Square className="mr-1 h-4 w-4" aria-hidden="true" /> Finalizar produção
                      </Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setCancelando(true)}>
                        Cancelar apontamento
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
                        <X className="mr-1 h-4 w-4" aria-hidden="true" /> Cancelar apontamento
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
                      <Select value={peca} onValueChange={setPeca}>
                        <SelectTrigger id="ap-peca" className="w-full">
                          <SelectValue placeholder="A OS inteira" />
                        </SelectTrigger>
                        <SelectContent>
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
                    <Input
                      id="ap-maquina"
                      value={maquina}
                      maxLength={80}
                      placeholder="Ex.: plotter 1"
                      onChange={(e) => setMaquina(e.target.value)}
                    />
                  </Stack>
                </Grid>
                <div>
                  <Button type="submit" size="sm" disabled={ocupado}>
                    <Play className="mr-1 h-4 w-4" aria-hidden="true" /> Iniciar produção
                  </Button>
                </div>
              </form>
            </Stack>
          )}

          {apontamentos.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum apontamento ainda. Registre o início e o fim de cada impressão para saber o tempo gasto.</p>
          ) : (
            <ul className="divide-y divide-border" data-contract="apontamentos">
              {apontamentos.map((a) => (
                <Inline asChild wrap gap={2} key={a.id}>
                  <li className="py-2 text-sm">
                    <FileText className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <span className="tabular-nums">{quando(a.iniciado_em)}</span>
                    {a.peca && <span>{a.peca}</span>}
                    <span className="text-muted-foreground">
                      {a.operador ?? 'Operador'}
                      {a.maquina ? ` · ${a.maquina}` : ''}
                    </span>
                    {a.situacao === 'em_andamento' && <Badge variant="warning">Em andamento</Badge>}
                    {a.situacao === 'cancelado' && <Badge variant="neutral">Cancelado</Badge>}
                    {a.situacao === 'finalizado' && (
                      <span className="ml-auto tabular-nums">
                        {duracao(a.duracao_segundos)} · {metros(a.m2_produzido)} m²
                        {a.m2_orcado != null ? ` de ${metros(a.m2_orcado)} m² orçados` : ''}
                        {a.m2_refugo ? `, mais ${metros(a.m2_refugo)} m² perdidos` : ''}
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
