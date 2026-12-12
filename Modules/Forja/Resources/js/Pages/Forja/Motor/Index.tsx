// /forja/motor — as decisões do dia do dono (ADR 0496, motor de decisão).
//
// Uma regra medida dá a nota; o dono decide. Cada cartão mostra a conta inteira
// (R$ em jogo × chance × urgência ÷ minutos × (1 − risco)) para que a ordem nunca
// seja um mistério. Aprovar NÃO envia nada ao cliente: o envio segue desligado até
// a ADR 0497 ser aceita, e a tela diz isso no próprio botão.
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

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';
import RelatorioMensal, { type RelatorioMensalDados } from './_components/RelatorioMensal';

type Cartao = {
  id: number;
  titulo: string;
  objetivo: string;
  acao: string;
  cliente: string | null;
  rs_em_jogo: number;
  chance: number;
  urgencia: number;
  minutos: number;
  pontuacao: number;
  aviso: 'imediato' | 'resumo' | 'lista' | null;
  status: string;
  motivo: string | null;
  ciclo_data: string | null;
  decidida_em: string | null;
  conta: string | null;
  detalhe: {
    quantidade: number | null;
    maior_atraso_dias: number | null;
    faixa: string | null;
    fonte_chance: string | null;
    historico: { sucessos: number; tentativas: number } | null;
  };
};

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
  envioLigado: boolean;
  conversa: Troca[];
  relatorio: RelatorioMensalDados | null;
};

const brl = (v: number | null | undefined) =>
  v == null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const pct = (v: number) => `${Math.round(v * 100)}%`;

const AVISO: Record<string, { rotulo: string; variant: 'danger' | 'warning' | 'neutral' }> = {
  imediato: { rotulo: 'Aviso na hora', variant: 'danger' },
  resumo: { rotulo: 'No resumo do dia', variant: 'warning' },
  lista: { rotulo: 'Só na lista', variant: 'neutral' },
};

const ROTULO_OBJETIVO: Record<string, string> = {
  caixa: 'Caixa',
  vendas: 'Vendas',
  entrega: 'Entrega',
  margem: 'Margem',
  fiscal: 'Fiscal',
};

const STATUS: Record<string, string> = {
  aprovada: 'Aprovada',
  parqueada: 'Parqueada',
  recusada: 'Recusada',
};

function CartaoProposta({ c, envioLigado }: { c: Cartao; envioLigado: boolean }) {
  const [recusando, setRecusando] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [enviando, setEnviando] = useState(false);

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar') => {
    setEnviando(true);
    router.post(
      `/forja/motor/${c.id}/decidir`,
      { decisao, motivo: decisao === 'recusar' ? motivo : null },
      { preserveScroll: true, onFinish: () => setEnviando(false) },
    );
  };

  const aviso = c.aviso ? AVISO[c.aviso] : null;
  const hist = c.detalhe.historico;

  return (
    <Card data-contract="cartao-proposta" data-testid={`motor-proposta-${c.id}`}>
      <CardHeader className="pb-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="text-base">{c.titulo}</CardTitle>
          <div className="flex flex-wrap items-center gap-1">
            <Badge variant="neutral">{ROTULO_OBJETIVO[c.objetivo] ?? c.objetivo}</Badge>
            {aviso && <Badge variant={aviso.variant}>{aviso.rotulo}</Badge>}
          </div>
        </div>
      </CardHeader>
      <CardContent className="space-y-3 text-sm">
        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
          <div>
            <dt className="text-xs text-muted-foreground">Em jogo</dt>
            <dd className="font-medium">{brl(c.rs_em_jogo)}</dd>
          </div>
          <div>
            <dt className="text-xs text-muted-foreground">Chance de dar certo</dt>
            <dd className="font-medium">{pct(c.chance)}</dd>
          </div>
          <div>
            <dt className="text-xs text-muted-foreground">Atraso</dt>
            <dd className="font-medium">
              {c.detalhe.maior_atraso_dias != null ? `${c.detalhe.maior_atraso_dias} dias` : '—'}
            </dd>
          </div>
          <div>
            <dt className="text-xs text-muted-foreground">Seu tempo</dt>
            <dd className="font-medium">{c.minutos} min</dd>
          </div>
        </dl>

        <details className="text-xs text-muted-foreground">
          <summary className="cursor-pointer">Por que está nesta posição</summary>
          <p className="mt-1">{c.conta}</p>
          <p className="mt-1">
            {c.detalhe.fonte_chance}
            {hist && hist.tentativas > 0 ? ` (${hist.sucessos} de ${hist.tentativas} cobranças parecidas renderam)` : ''}
          </p>
        </details>

        {recusando ? (
          <div className="space-y-2">
            <Textarea
              value={motivo}
              onChange={(e) => setMotivo(e.target.value)}
              placeholder="Por que não? O motivo ensina o motor."
              aria-label="Motivo da recusa"
            />
            <div className="flex gap-2">
              <Button size="sm" variant="destructive" disabled={enviando || motivo.trim().length < 3} onClick={() => decidir('recusar')}>
                Recusar
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setRecusando(false)}>
                Voltar
              </Button>
            </div>
          </div>
        ) : (
          <div className="flex flex-wrap gap-2">
            <Button size="sm" disabled={enviando} onClick={() => decidir('aprovar')}>
              {envioLigado ? 'Aprovar' : 'Aprovar (sem envio)'}
            </Button>
            <Button size="sm" variant="outline" disabled={enviando} onClick={() => decidir('parquear')}>
              Parquear
            </Button>
            <Button size="sm" variant="ghost" disabled={enviando} onClick={() => setRecusando(true)}>
              Recusar
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  );
}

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
  return `${f.tipo} ${f.id}`;
};

const SUGESTOES = ['O que faço hoje?', 'Quanto o motor rendeu?', 'Como está o caixa?', 'O que foi recusado?'];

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

function PergunteAoMotor({ inicial }: { inicial: Troca[] }) {
  const [historico, setHistorico] = useState<Troca[]>(inicial);
  const [pergunta, setPergunta] = useState('');
  const [aguardando, setAguardando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const perguntar = async (texto: string) => {
    const limpo = texto.trim();
    if (!limpo || aguardando) return;
    setAguardando(true);
    setErro(null);
    try {
      const troca = await postarPergunta(limpo);
      setHistorico((h) => [...h, troca].slice(-10));
      setPergunta('');
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não consegui responder agora.');
    } finally {
      setAguardando(false);
    }
  };

  return (
    <Card data-contract="conversa" className="mt-8">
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
              </li>
            ))}
          </ul>
        )}

        <div className="flex flex-wrap gap-2">
          {SUGESTOES.map((s) => (
            <Button key={s} size="sm" variant="outline" disabled={aguardando} onClick={() => perguntar(s)}>
              {s}
            </Button>
          ))}
        </div>

        <form
          className="space-y-2"
          onSubmit={(e) => {
            e.preventDefault();
            void perguntar(pergunta);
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
  envioLigado,
  conversa,
  relatorio,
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

  return (
    <AppShellV2 title="Decisões do dia" breadcrumbItems={[{ label: 'Forja' }, { label: 'Decisões do dia' }]}>
      <div className="mx-auto max-w-4xl p-4">
        <PageHeader
          title="Decisões do dia"
          subtitle="O que o sistema sugere fazer hoje, em ordem de resultado por minuto do seu tempo"
        />

        <CartaoResumo resumo={resumo} />

        {!envioLigado && (
          <p data-contract="aviso-envio" className="mt-3 text-sm text-muted-foreground">
            Nada é enviado a cliente por aqui ainda. Aprovar registra a sua decisão; a cobrança você faz como sempre.
          </p>
        )}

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
          <h2 className="text-sm font-semibold">Para decidir ({totalPropostas})</h2>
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
            visiveis.map((c) => <CartaoProposta key={c.id} c={c} envioLigado={envioLigado} />)
          )}
        </section>

        {decididas.length > 0 && (
          <section data-contract="decididas" className="mt-8">
            <h2 className="text-sm font-semibold">Decididas nos últimos 7 dias</h2>
            <ul className="mt-2 divide-y divide-border text-sm">
              {decididas.map((c) => (
                <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                  <span>{c.titulo}</span>
                  <span className="text-xs text-muted-foreground">
                    {STATUS[c.status] ?? c.status}
                    {c.motivo ? ` · ${c.motivo}` : ''}
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}

        <PergunteAoMotor inicial={conversa ?? []} />
      </div>
    </AppShellV2>
  );
}
