// /forja/motor — as decisões do dia do dono (ADR 0496, motor de decisão).
//
// Uma regra medida dá a nota; o dono decide. Cada cartão mostra a conta inteira
// (R$ em jogo × chance × urgência ÷ minutos × (1 − risco)) para que a ordem nunca
// seja um mistério. Cartão que fala com o cliente mostra a mensagem exata; o dono pode
// editar o texto e aprova pelo que viu (hash). A mensagem só sai com o envio da empresa
// ligado, em horário comercial, 1 por cliente a cada 48 h (ADR 0497). O dono pode aprovar
// várias de uma vez, recusar com motivo rápido, criar regras por cliente e a regra de
// envio sem perguntar dentro dos limites dele (ADR 0498).
//
// Casos do grupo de controle nunca chegam aqui (o controller filtra): é o que
// permite comparar "o motor ajudou?" contra "o que teria acontecido sem ele".
//
// No topo, o resumo da manhã (montado por regra às 6h; a IA só reescreve se ligada e
// nunca muda número). Os chips filtram as propostas por objetivo; a ordem continua
// sendo a da nota.
//
// "Pergunte ao motor": o dono pergunta em texto livre e o motor responde POR REGRA,
// com os números da empresa e as fontes citadas. A conversa só responde: não decide
// tarefa, não muda configuração e não segue instruções escritas na pergunta.
//
// O dono não precisa saber pedir: as perguntas prontas (`sugestoes`, montadas por regra com
// os dados da empresa) aparecem como botões logo abaixo do resumo e na caixa da conversa; um
// toque manda a pergunta. A resposta pode trazer botões (`acoes`) que só levam ao cartão (onde
// se aprova, vendo a mensagem exata), a outra pergunta ou à conferência. Cada cartão mostra o
// próximo passo, e o filtro "Só o que precisa de mim" esconde o que o motor acompanha sozinho.
//
// Onda B do gerente de gabinete: no topo, o resultado da semana passada em uma linha (contra o
// grupo de controle); "Dá para desfazer" mostra as aprovações que ainda esperam os primeiros
// minutos, com o tempo que falta; "Quanto o motor faz sozinho" é o degrau de confiança de cada
// tipo de tarefa, que só o dono muda (o motor no máximo sugere).
// Gerente (onda B): "Tarefas do gerente" resume o trabalho de vários passos que ele toca sozinho
// (as quatro contagens e as 3 que esperam o dono) e leva à página própria, /forja/motor/tarefas,
// com a lista em seções e o detalhe de cada tarefa. "Lembretes, rotinas e vigias" lista o que o dono pediu na conversa, com
// pausar e apagar. Criar é só pela conversa; o que sai da empresa continua sendo cartão.
// Recado a fornecedor, funcionário ou parceiro (onda B): pedido na conversa ("avisa o João que a
// OS 123 atrasou") ou nascido de uma ação do motor (cotação do rascunho de compra), usa o mesmo
// cartão, com para quem e o texto editável. Cada tipo de pessoa tem a sua chave de envio
// (`envioPessoas`), separada da do cliente e desligada até o dono ligar.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import CartaoProposta from './_components/CartaoProposta';
import AvisoNoCelular, { type AvisoCelular } from './_components/AvisoNoCelular';
import EnvioAoCliente from './_components/EnvioAoCliente';
import { AvisoDePausa, BotaoPausar } from './_components/PausaDoMotor';
import EnvioAPessoas from './_components/EnvioAPessoas';
import RegrasDoDono from './_components/RegrasDoDono';
import MemoriaDoDono from './_components/MemoriaDoDono';
import RotinasDoDono from './_components/RotinasDoDono';
import TarefasDoGerente from './_components/TarefasDoGerente';
import RelatorioMensal, { type RelatorioMensalDados } from './_components/RelatorioMensal';
import DegrausDeConfianca from './_components/DegrausDeConfianca';
import JanelaDeDesfazer, { DesfazerNoCartao } from './_components/JanelaDeDesfazer';
import ResultadoDaSemana from './_components/ResultadoDaSemana';
import ValoresParaConfirmar, { type ValorParaConfirmar } from './_components/ValoresParaConfirmar';
import JeitoDeEscrever from './_components/JeitoDeEscrever';
import EmailEAgenda from './_components/EmailEAgenda';
import {
  brl,
  ROTULO_OBJETIVO,
  VARIANTE_ESTADO,
  type AcaoDaConversa,
  type Cartao,
  type DegrauDoTipo,
  type Envio,
  type EnvioPessoas,
  type ItemDoLote,
  type JanelaDeDesfazer as Janela,
  type MotivoRecusa,
  type RegraCliente,
  type RegraEnvio,
  type ResultadoDaSemana as Semana,
  type RotinaDoDono,
  type Sugestao,
  type TrabalhoDoGerente,
} from './_components/tipos';

type Medida = { medidas: number; sucessos: number; recuperado: number };

type Resumo = {
  data: string;
  texto: string;
  redigido_por: 'regra' | 'ia';
  notificado_em: string | null;
  lido_em: string | null;
  novo: boolean;
};

type Objetivo = { chave: string; rotulo: string; total: number; rs_em_jogo: number };

type Fonte = { tipo: 'tarefa' | 'sinal' | 'resultados' | 'politica' | string; id: number | string };

type Troca = {
  id: number;
  pergunta: string;
  resposta: string;
  fontes: Fonte[];
  redigido_por: 'regra' | 'ia';
  // Botões da resposta (opcional: trocas antigas e respostas sem cartão não têm).
  acoes?: AcaoDaConversa[];
  criada_em: string | null;
};

type Props = {
  resumo: Resumo | null;
  objetivos: Objetivo[];
  propostas: Cartao[];
  decididas: Cartao[];
  caixa: {
    ciclo_data: string | null;
    inadimplencia: number | null;
    clientes: number | null;
    desvio: { base: boolean; media: number; z: number; anormal: boolean } | null;
    faturamento30: number | null;
  };
  aprendizado: { tratado: Medida; controle: Medida };
  // O dono pausou o motor da empresa (opcional: telas antigas não mandam).
  emPausa?: boolean;
  envioLigado: boolean;
  envio: Envio;
  // Chaves do envio de recados por tipo de pessoa (opcional: telas antigas não mandam).
  envioPessoas?: EnvioPessoas;
  regrasCliente: RegraCliente[];
  regrasEnvio: RegraEnvio[];
  motivosRecusa: MotivoRecusa[];
  conversa: Troca[];
  sugestoes?: Sugestao[];
  relatorio: RelatorioMensalDados | null;
  avisoCelular?: AvisoCelular;
  desfazer?: Janela[];
  valoresParaConfirmar?: ValorParaConfirmar[];
  degraus?: DegrauDoTipo[];
  semana?: Semana | null;
  trabalhos?: TrabalhoDoGerente[];
  rotinas?: RotinaDoDono[];
};

const STATUS: Record<string, string> = {
  aprovada: 'Aprovada',
  parqueada: 'Parqueada',
  recusada: 'Recusada',
};

const LIMITE_PERGUNTA = 500;

const SINAL_ROTULO: Record<string, string> = {
  inadimplencia_total: 'vencido a receber',
  vendas_mes: 'vendas do mês',
  faturamento_30d: 'faturamento 30 dias',
  furo_caixa_30d: 'furo de caixa',
};

const rotuloFonte = (f: Fonte) => {
  if (f.tipo === 'tarefa') return `tarefa #${f.id}`;
  if (f.tipo === 'sinal') return `sinal: ${SINAL_ROTULO[String(f.id)] ?? f.id}`;
  if (f.tipo === 'resultados') return 'resultados dos últimos 30 dias';
  if (f.tipo === 'politica') return 'política do motor';
  if (f.tipo === 'regra') return `regra #${f.id}`;
  if (f.tipo === 'titulos') return 'títulos vencidos a receber';
  if (f.tipo === 'conferencia') return 'conferência das cobranças';
  if (f.tipo === 'trabalho') return `tarefa do gerente #${f.id}`;
  if (f.tipo === 'rotina') return `lembrete, rotina ou vigia #${f.id}`;
  return `${f.tipo} ${f.id}`;
};

// Só telas do próprio motor: o botão `abrir` nunca leva para fora.
const HREF_PERMITIDO = /^\/forja\/motor(\/|$)/;

// Filtro "Só o que precisa de mim": guardado na URL (?ver=meu|tudo) e no navegador.
const CHAVE_FILTRO = 'forja.motor.so_o_que_precisa';

function filtroInicial(padrao: boolean): boolean {
  if (typeof window === 'undefined') return padrao;
  const daUrl = new URLSearchParams(window.location.search).get('ver');
  if (daUrl === 'meu') return true;
  if (daUrl === 'tudo') return false;
  try {
    const guardado = window.localStorage.getItem(CHAVE_FILTRO);
    if (guardado === '1') return true;
    if (guardado === '0') return false;
  } catch {
    // navegador sem localStorage: fica o padrão
  }
  return padrao;
}

function guardarFiltro(ligado: boolean) {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(CHAVE_FILTRO, ligado ? '1' : '0');
  } catch {
    // sem localStorage: fica só na URL
  }
  const url = new URL(window.location.href);
  url.searchParams.set('ver', ligado ? 'meu' : 'tudo');
  window.history.replaceState(window.history.state, '', url.toString());
}

// JSON com o token CSRF da página, sem acionar o Inertia (a resposta não troca de página).
async function postarPergunta(pergunta: string): Promise<Troca> {
  const token = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const r = await fetch('/forja/motor/conversa', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': token,
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify({ pergunta }),
  });
  const corpo = await r.json().catch(() => null);
  if (!r.ok) {
    const msg =
      (corpo && typeof corpo.message === 'string' && corpo.message) ||
      (r.status === 429 ? 'Muitas perguntas nesta hora. Tente mais tarde.' : 'Não consegui responder agora.');
    throw new Error(msg);
  }
  return corpo as Troca;
}

type Conversa = {
  historico: Troca[];
  aguardando: boolean;
  erro: string | null;
  perguntar: (texto: string) => Promise<boolean>;
};

// Estado da conversa, dividido entre as perguntas prontas do topo e a caixa da conversa.
function useConversa(inicial: Troca[], aoResponder: (t: Troca) => void): Conversa {
  const [historico, setHistorico] = useState<Troca[]>(inicial);
  const [aguardando, setAguardando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const perguntar = async (texto: string) => {
    const limpo = texto.trim();
    if (!limpo || aguardando) return false;
    setAguardando(true);
    setErro(null);
    try {
      const troca = await postarPergunta(limpo);
      setHistorico((h) => [...h, troca].slice(-10));
      aoResponder(troca);
      return true;
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não consegui responder agora.');
      return false;
    } finally {
      setAguardando(false);
    }
  };

  return { historico, aguardando, erro, perguntar };
}

function BotoesDeSugestao({
  sugestoes,
  aguardando,
  onEscolher,
}: {
  sugestoes: Sugestao[];
  aguardando: boolean;
  onEscolher: (s: Sugestao) => void;
}) {
  return (
    <div className="flex flex-wrap gap-2">
      {sugestoes.map((s) => (
        <Button
          key={s.chave}
          size="sm"
          variant="outline"
          title={s.detalhe}
          data-testid={`motor-sugestao-${s.chave}`}
          disabled={aguardando}
          onClick={() => onEscolher(s)}
        >
          {s.rotulo}
        </Button>
      ))}
    </div>
  );
}

// Logo abaixo do resumo: o dono vê o que perguntar sem rolar até a conversa.
function PerguntasProntas({
  sugestoes,
  aguardando,
  onEscolher,
}: {
  sugestoes: Sugestao[];
  aguardando: boolean;
  onEscolher: (s: Sugestao) => void;
}) {
  if (sugestoes.length === 0) return null;
  return (
    <section data-contract="perguntas-prontas" className="mt-4 space-y-2" aria-label="Perguntas prontas">
      <p className="text-xs text-muted-foreground">Toque para perguntar ao motor. A resposta aparece em "Pergunte ao motor".</p>
      <BotoesDeSugestao sugestoes={sugestoes} aguardando={aguardando} onEscolher={onEscolher} />
    </section>
  );
}

function BotoesDaResposta({
  acoes,
  aguardando,
  onAcao,
}: {
  acoes: AcaoDaConversa[];
  aguardando: boolean;
  onAcao: (a: AcaoDaConversa) => void;
}) {
  const validas = acoes.filter((a) => a.tipo !== 'abrir' || HREF_PERMITIDO.test(a.href));
  if (validas.length === 0) return null;
  return (
    <div data-contract="conversa-acoes" className="flex flex-wrap gap-2">
      {validas.map((a, i) => (
        <Button
          key={`${a.tipo}-${i}`}
          size="sm"
          variant={a.tipo === 'ver_cartao' ? 'default' : 'outline'}
          disabled={a.tipo === 'perguntar' && aguardando}
          onClick={() => onAcao(a)}
        >
          {a.rotulo}
        </Button>
      ))}
    </div>
  );
}

function PergunteAoMotor({
  conversa,
  sugestoes,
  onAcao,
}: {
  conversa: Conversa;
  sugestoes: Sugestao[];
  onAcao: (a: AcaoDaConversa) => void;
}) {
  const { historico, aguardando, erro, perguntar } = conversa;
  const [pergunta, setPergunta] = useState('');

  return (
    <Card id="motor-conversa" data-contract="conversa" className="mt-8">
      <CardHeader className="pb-2">
        <CardTitle className="text-base">Pergunte ao motor</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <p className="text-xs text-muted-foreground">
          Respostas com os números da sua empresa e as fontes. Por aqui o motor só responde: não decide tarefa nem muda
          configuração.
        </p>

        {historico.length > 0 && (
          <ul data-contract="conversa-historico" className="space-y-3" aria-live="polite">
            {historico.map((t) => (
              <li key={t.id} className="space-y-1">
                <p className="font-medium">{t.pergunta}</p>
                <p className="whitespace-pre-line rounded-md bg-muted p-2">{t.resposta}</p>
                <p className="text-xs text-muted-foreground">
                  {t.fontes.length > 0 ? `Fontes: ${t.fontes.map(rotuloFonte).join(' · ')}` : 'Sem dado consultado'}
                  {t.redigido_por === 'ia' ? ' · texto da IA, números conferidos com a conta do sistema' : ''}
                </p>
                {t.acoes && t.acoes.length > 0 && (
                  <BotoesDaResposta acoes={t.acoes} aguardando={aguardando} onAcao={onAcao} />
                )}
              </li>
            ))}
          </ul>
        )}

        {sugestoes.length > 0 && (
          <div data-contract="sugestoes" className="space-y-1">
            <p className="text-xs text-muted-foreground">Perguntas prontas, com os dados de hoje:</p>
            <BotoesDeSugestao sugestoes={sugestoes} aguardando={aguardando} onEscolher={(s) => void perguntar(s.pergunta)} />
          </div>
        )}

        <form
          className="space-y-2"
          onSubmit={(e) => {
            e.preventDefault();
            void perguntar(pergunta).then((ok) => {
              if (ok) setPergunta('');
            });
          }}
        >
          <Textarea
            value={pergunta}
            maxLength={LIMITE_PERGUNTA}
            onChange={(e) => setPergunta(e.target.value)}
            placeholder='Ex.: "por que a Gráfica Alfa está em primeiro?"'
            aria-label="Pergunta ao motor"
          />
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="text-xs text-muted-foreground">
              {pergunta.length}/{LIMITE_PERGUNTA}
            </span>
            <Button type="submit" size="sm" disabled={aguardando || pergunta.trim().length === 0}>
              {aguardando ? 'Respondendo…' : 'Perguntar'}
            </Button>
          </div>
          {erro && (
            <p role="alert" className="text-xs text-destructive">
              {erro}
            </p>
          )}
        </form>
      </CardContent>
    </Card>
  );
}

function CartaoResumo({ resumo }: { resumo: Resumo | null }) {
  return (
    <Card data-contract="resumo" className="mt-4">
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">Resumo da manhã</CardTitle>
          {resumo?.novo && <Badge variant="info">Novo</Badge>}
        </div>
      </CardHeader>
      <CardContent className="space-y-2 text-sm">
        {resumo ? (
          <>
            <p className="whitespace-pre-line">{resumo.texto}</p>
            <p className="text-xs text-muted-foreground">
              {resumo.redigido_por === 'ia'
                ? 'Texto redigido pela IA; cada número foi conferido com a conta do sistema.'
                : 'Montado pelo sistema a partir das contas de hoje.'}
            </p>
          </>
        ) : (
          <p className="text-muted-foreground">O resumo de hoje ainda não saiu. Ele é montado todo dia às 6h.</p>
        )}
      </CardContent>
    </Card>
  );
}

export default function MotorIndex({
  resumo,
  objetivos,
  propostas,
  decididas,
  caixa,
  aprendizado,
  emPausa,
  envioLigado,
  envio,
  envioPessoas,
  regrasCliente,
  regrasEnvio,
  motivosRecusa,
  conversa,
  sugestoes,
  relatorio,
  avisoCelular,
  desfazer,
  valoresParaConfirmar,
  degraus,
  semana,
  trabalhos,
  rotinas,
}: Props) {
  const desvio = caixa.desvio;
  const t = aprendizado.tratado;
  const k = aprendizado.controle;
  const [filtro, setFiltro] = useState<string>('todos');

  const totalPropostas = useMemo(() => objetivos.reduce((soma, o) => soma + o.total, 0), [objetivos]);
  const visiveis = useMemo(
    () => (filtro === 'todos' ? propostas : propostas.filter((c) => c.objetivo === filtro)),
    [filtro, propostas],
  );
  const rotuloFiltro = filtro === 'todos' ? null : (ROTULO_OBJETIVO[filtro] ?? filtro);

  // Lote: os cartões escolhidos, cada um com o hash do que o dono viu (e o texto, se editou).
  const [lote, setLote] = useState<Record<number, ItemDoLote>>({});
  const [aprovandoLote, setAprovandoLote] = useState(false);
  const selecionar = useCallback((id: number, item: ItemDoLote | null) => {
    setLote((atual) => {
      const novo = { ...atual };
      if (item) novo[id] = item;
      else delete novo[id];
      return novo;
    });
  }, []);
  const escolhidos = Object.values(lote).filter((i) => propostas.some((c) => c.id === i.tarefa));
  const aprovarLote = () => {
    setAprovandoLote(true);
    router.post(
      '/forja/motor/lote',
      { itens: escolhidos },
      { preserveScroll: true, onSuccess: () => setLote({}), onFinish: () => setAprovandoLote(false) },
    );
  };
  const erroLote = (usePage().props as { errors?: Record<string, string> }).errors?.lote ?? null;

  // "Só o que precisa de mim": esconde o que o motor acompanha sozinho. Ligado por padrão
  // quando há algo pendente; a escolha do dono fica na URL e no navegador.
  const tarefasDoGerente = trabalhos ?? [];
  const pendentes =
    propostas.length > 0 ||
    decididas.some((c) => c.estado?.precisa_de_voce) ||
    tarefasDoGerente.some((t) => t.estado === 'precisa_de_voce');
  const [soQuePrecisa, setSoQuePrecisa] = useState<boolean>(() => filtroInicial(pendentes));
  const mudarSoQuePrecisa = (ligado: boolean) => {
    setSoQuePrecisa(ligado);
    guardarFiltro(ligado);
  };
  const decididasVisiveis = useMemo(
    () => (soQuePrecisa ? decididas.filter((c) => c.estado?.precisa_de_voce) : decididas),
    [soQuePrecisa, decididas],
  );
  const acompanhadas = decididas.length - decididasVisiveis.length;

  // Conversa: as perguntas prontas e a caixa usam o mesmo estado. Resposta que aponta para um
  // cartão que a tela ainda não tem (ex.: "cobra o João" acabou de criar a proposta) recarrega a lista.
  const idsNaTela = useMemo(
    () => new Set([...propostas.map((c) => c.id), ...decididas.map((c) => c.id)]),
    [propostas, decididas],
  );
  const aoResponder = (troca: Troca) => {
    const faltando = (troca.acoes ?? []).some((a) => a.tipo === 'ver_cartao' && !idsNaTela.has(a.tarefa));
    if (faltando) router.reload({ only: ['propostas', 'decididas', 'objetivos', 'sugestoes'] });
    // Pedido ao gerente (tarefa, lembrete, rotina, vigia): a lista dele aparece na hora.
    if (troca.fontes.some((f) => f.tipo === 'trabalho' || f.tipo === 'rotina')) {
      router.reload({ only: ['trabalhos', 'rotinas', 'propostas', 'decididas', 'objetivos'] });
    }
  };
  const conversaEstado = useConversa(conversa ?? [], aoResponder);
  const perguntasProntas = sugestoes ?? [];
  const perguntarDoTopo = (s: Sugestao) => {
    void conversaEstado.perguntar(s.pergunta).then((ok) => {
      if (ok) document.getElementById('motor-conversa')?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    });
  };

  // Botão "Abrir o cartão": rola até ele (aprovar é lá, vendo a mensagem exata). Se um filtro
  // esconde o cartão, o filtro sai; se a tela ainda não tem o cartão, recarrega a lista uma vez.
  const [alvo, setAlvo] = useState<number | null>(null);
  const [destaque, setDestaque] = useState<number | null>(null);
  const recarregou = useRef(false);
  useEffect(() => {
    if (alvo == null) return;
    const naProposta = propostas.some((c) => c.id === alvo);
    const naDecidida = decididas.some((c) => c.id === alvo);
    if (naProposta && !visiveis.some((c) => c.id === alvo)) {
      setFiltro('todos');
      return;
    }
    if (naDecidida && !decididasVisiveis.some((c) => c.id === alvo)) {
      setSoQuePrecisa(false);
      return;
    }
    if (!naProposta && !naDecidida) {
      if (!recarregou.current) {
        recarregou.current = true;
        router.reload({ only: ['propostas', 'decididas', 'objetivos', 'sugestoes'] });
      } else {
        setAlvo(null);
      }
      return;
    }
    document
      .querySelector(`[data-testid="motor-proposta-${alvo}"], [data-testid="motor-decidida-${alvo}"]`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    setDestaque(alvo);
    setAlvo(null);
  }, [alvo, propostas, decididas, visiveis, decididasVisiveis]);
  // Link de fora (ferramenta MCP do dono, WhatsApp): /forja/motor?cartao=ID abre já no cartão.
  useEffect(() => {
    const id = Number(new URLSearchParams(window.location.search).get('cartao'));
    if (Number.isInteger(id) && id > 0) setAlvo(id);
  }, []);
  useEffect(() => {
    if (destaque == null) return;
    const id = window.setTimeout(() => setDestaque(null), 2500);
    return () => window.clearTimeout(id);
  }, [destaque]);

  const aoAcao = (a: AcaoDaConversa) => {
    if (a.tipo === 'ver_cartao') {
      recarregou.current = false;
      setAlvo(a.tarefa);
    } else if (a.tipo === 'perguntar') {
      void conversaEstado.perguntar(a.pergunta);
    } else if (a.tipo === 'abrir' && HREF_PERMITIDO.test(a.href)) {
      router.visit(a.href);
    }
  };

  return (
    <AppShellV2 title="Decisões do dia" breadcrumbItems={[{ label: 'Jana' }, { label: 'Decisões do dia' }]}>
      <div className="mx-auto max-w-4xl p-4">
        <PageHeader
          title="Decisões do dia"
          subtitle="O que o sistema sugere fazer hoje, em ordem de resultado por minuto do seu tempo"
          actions={
            <>
              {!emPausa && <BotaoPausar />}
              <Button asChild variant="outline" size="sm" data-contract="link-conferencia">
                <Link href="/forja/motor/conferencia">Conferir cobranças</Link>
              </Button>
            </>
          }
          below={<ModuleTabs modulo="Jana" active="decisoes" />}
        />

        {emPausa && <AvisoDePausa />}

        <ResultadoDaSemana semana={semana} />

        <CartaoResumo resumo={resumo} />

        <ValoresParaConfirmar pendentes={valoresParaConfirmar ?? []} />

        <PerguntasProntas sugestoes={perguntasProntas} aguardando={conversaEstado.aguardando} onEscolher={perguntarDoTopo} />

        {!envioLigado && (
          <p data-contract="aviso-envio" className="mt-3 text-sm text-muted-foreground">
            O envio ao cliente está desligado: aprovar registra a sua decisão e nada vai para o cliente. Para mandar, ligue
            abaixo em "Mensagens ao cliente".
          </p>
        )}

        <JanelaDeDesfazer janelas={desfazer ?? []} />

        <EnvioAoCliente envio={envio} regras={regrasEnvio ?? []} />
        {envioPessoas && <EnvioAPessoas envio={envioPessoas} horario={envio.horario} />}

        <DegrausDeConfianca degraus={degraus ?? []} propostas={propostas} />

        {avisoCelular && <AvisoNoCelular aviso={avisoCelular} />}

        <EmailEAgenda />

        <section data-contract="caixa" className="mt-6 grid gap-3 sm:grid-cols-3">
          <Card>
            <CardContent className="pt-4">
              <p className="text-xs text-muted-foreground">Vencido a receber</p>
              <p className="text-lg font-semibold">{brl(caixa.inadimplencia)}</p>
              <p className="text-xs text-muted-foreground">
                {caixa.clientes != null ? `${caixa.clientes} cliente(s)` : 'O motor ainda não rodou'}
              </p>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="pt-4">
              <p className="text-xs text-muted-foreground">Contra as últimas 8 semanas</p>
              <p className="text-lg font-semibold">
                {!desvio || !desvio.base ? 'Sem base ainda' : desvio.anormal ? 'Fora do normal' : 'Dentro do normal'}
              </p>
              <p className="text-xs text-muted-foreground">
                {desvio && desvio.base ? `Média ${brl(desvio.media)}` : 'Precisa de 4 semanas de histórico'}
              </p>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="pt-4">
              <p className="text-xs text-muted-foreground">O motor ajudou?</p>
              <p className="text-lg font-semibold">
                {t.medidas === 0 ? 'Medindo' : `${t.sucessos} de ${t.medidas} renderam`}
              </p>
              <p className="text-xs text-muted-foreground">
                {k.medidas === 0
                  ? 'Comparação com o grupo de controle em 14 dias'
                  : `Sem o motor: ${k.sucessos} de ${k.medidas}`}
              </p>
            </CardContent>
          </Card>
        </section>

        <RelatorioMensal relatorio={relatorio} />

        <section data-contract="propostas" className="mt-8 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-sm font-semibold">Para decidir ({totalPropostas})</h2>
            <div data-contract="filtro-precisa-de-mim" className="flex items-center gap-2 text-sm">
              <Switch id="filtro-precisa-de-mim" checked={soQuePrecisa} onCheckedChange={(v) => mudarSoQuePrecisa(v === true)} />
              <label htmlFor="filtro-precisa-de-mim">Só o que precisa de mim</label>
            </div>
          </div>
          <div data-contract="filtro-objetivo" role="group" aria-label="Filtrar por objetivo" className="flex flex-wrap gap-2">
            <Button
              size="sm"
              variant={filtro === 'todos' ? 'default' : 'outline'}
              aria-pressed={filtro === 'todos'}
              onClick={() => setFiltro('todos')}
            >
              Todos ({totalPropostas})
            </Button>
            {objetivos.map((o) => (
              <Button
                key={o.chave}
                size="sm"
                variant={filtro === o.chave ? 'default' : 'outline'}
                aria-pressed={filtro === o.chave}
                disabled={o.total === 0 && filtro !== o.chave}
                onClick={() => setFiltro(o.chave)}
              >
                {o.rotulo} ({o.total})
              </Button>
            ))}
          </div>
          {visiveis.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              {rotuloFiltro
                ? `Nada de ${rotuloFiltro.toLowerCase()} para decidir agora.`
                : 'Nada para decidir agora. O motor roda todo dia às 5h30.'}
            </p>
          ) : (
            visiveis.map((c) => (
              <CartaoProposta
                key={c.id}
                c={c}
                destacado={destaque === c.id}
                envioLigado={envioLigado}
                motivos={motivosRecusa ?? []}
                selecionado={!!lote[c.id]}
                onSelecionar={selecionar}
              />
            ))
          )}
          {escolhidos.length > 0 && (
            <div data-contract="lote" className="sticky bottom-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-background p-3 shadow-sm">
              <span className="text-sm">
                {escolhidos.length === 1 ? '1 mensagem escolhida' : `${escolhidos.length} mensagens escolhidas`}, cada uma do
                jeito que está no cartão.
              </span>
              <div className="flex gap-2">
                <Button size="sm" variant="ghost" onClick={() => setLote({})}>
                  Limpar
                </Button>
                <Button size="sm" disabled={aprovandoLote} onClick={aprovarLote}>
                  {escolhidos.length === 1 ? 'Aprovar a 1' : `Aprovar as ${escolhidos.length}`}
                </Button>
              </div>
            </div>
          )}
          {erroLote && (
            <p role="alert" className="whitespace-pre-line text-xs text-destructive">
              {erroLote}
            </p>
          )}
        </section>

        {decididas.length > 0 && (
          <section data-contract="decididas" className="mt-8">
            <h2 className="text-sm font-semibold">
              {soQuePrecisa ? 'Decididas que ainda precisam de você' : 'Decididas nos últimos 7 dias'}
            </h2>
            {decididasVisiveis.length === 0 && (
              <p className="mt-2 text-sm text-muted-foreground">Nenhuma decidida precisa de você agora.</p>
            )}
            <ul className="mt-2 divide-y divide-border text-sm">
              {decididasVisiveis.map((c) => (
                <li
                  key={c.id}
                  data-testid={`motor-decidida-${c.id}`}
                  className={`space-y-1 py-2 ${destaque === c.id ? 'rounded-md ring-2 ring-primary' : ''}`}
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span>{c.titulo}</span>
                    {c.estado ? (
                      <Badge variant={VARIANTE_ESTADO[c.estado.chave] ?? 'neutral'}>{c.estado.rotulo}</Badge>
                    ) : (
                      <span className="text-xs text-muted-foreground">{STATUS[c.status] ?? c.status}</span>
                    )}
                  </div>
                  {(c.estado?.detalhe || c.motivo) && (
                    <p className="text-xs text-muted-foreground">{c.estado?.detalhe ?? c.motivo}</p>
                  )}
                  {c.estado?.proximo && <p className="text-xs">Próximo passo: {c.estado.proximo}</p>}
                  {c.desfazer_ate && <DesfazerNoCartao tarefa={c.id} ate={c.desfazer_ate} />}
                  {c.mensagem?.texto && (
                    <details className="text-xs text-muted-foreground">
                      <summary className="cursor-pointer">
                        Mensagem{c.mensagem.editada ? ' (texto seu)' : ''} para {c.mensagem.destinatario?.nome}
                      </summary>
                      <p className="mt-1 whitespace-pre-line">{c.mensagem.texto}</p>
                    </details>
                  )}
                </li>
              ))}
            </ul>
            {soQuePrecisa && acompanhadas > 0 && (
              <p data-contract="decididas-acompanhadas" className="mt-2 text-xs text-muted-foreground">
                {acompanhadas === 1
                  ? '1 decidida o motor acompanha sozinho.'
                  : `${acompanhadas} decididas o motor acompanha sozinho.`}{' '}
                <button type="button" className="underline" onClick={() => mudarSoQuePrecisa(false)}>
                  Mostrar tudo
                </button>
              </p>
            )}
          </section>
        )}

        <TarefasDoGerente
          trabalhos={tarefasDoGerente}
          onVerCartao={(id) => {
            recarregou.current = false;
            setAlvo(id);
          }}
        />

        <RotinasDoDono rotinas={rotinas ?? []} />

        <MemoriaDoDono />
        <JeitoDeEscrever />

        <RegrasDoDono regras={regrasCliente ?? []} />

        <PergunteAoMotor conversa={conversaEstado} sugestoes={perguntasProntas} onAcao={aoAcao} />
      </div>
    </AppShellV2>
  );
}
