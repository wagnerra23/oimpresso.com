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

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, usePage } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';
import CartaoProposta from './_components/CartaoProposta';
import EnvioAoCliente from './_components/EnvioAoCliente';
import RegrasDoDono from './_components/RegrasDoDono';
import RelatorioMensal, { type RelatorioMensalDados } from './_components/RelatorioMensal';
import {
  brl,
  ROTULO_OBJETIVO,
  VARIANTE_ESTADO,
  type Cartao,
  type Envio,
  type ItemDoLote,
  type MotivoRecusa,
  type RegraCliente,
  type RegraEnvio,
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
  envio: Envio;
  regrasCliente: RegraCliente[];
  regrasEnvio: RegraEnvio[];
  motivosRecusa: MotivoRecusa[];
  conversa: Troca[];
  relatorio: RelatorioMensalDados | null;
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
  envio,
  regrasCliente,
  regrasEnvio,
  motivosRecusa,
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

  return (
    <AppShellV2 title="Decisões do dia" breadcrumbItems={[{ label: 'Forja' }, { label: 'Decisões do dia' }]}>
      <div className="mx-auto max-w-4xl p-4">
        <PageHeader
          title="Decisões do dia"
          subtitle="O que o sistema sugere fazer hoje, em ordem de resultado por minuto do seu tempo"
          actions={
            <Button asChild variant="outline" size="sm" data-contract="link-conferencia">
              <Link href="/forja/motor/conferencia">Conferir cobranças</Link>
            </Button>
          }
        />

        <CartaoResumo resumo={resumo} />

        {!envioLigado && (
          <p data-contract="aviso-envio" className="mt-3 text-sm text-muted-foreground">
            O envio ao cliente está desligado: aprovar registra a sua decisão e nada vai para o cliente. Para mandar, ligue
            abaixo em "Mensagens ao cliente".
          </p>
        )}

        <EnvioAoCliente envio={envio} regras={regrasEnvio ?? []} />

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
            visiveis.map((c) => (
              <CartaoProposta
                key={c.id}
                c={c}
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
            <h2 className="text-sm font-semibold">Decididas nos últimos 7 dias</h2>
            <ul className="mt-2 divide-y divide-border text-sm">
              {decididas.map((c) => (
                <li key={c.id} data-testid={`motor-decidida-${c.id}`} className="space-y-1 py-2">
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
          </section>
        )}

        <RegrasDoDono regras={regrasCliente ?? []} />

        <PergunteAoMotor inicial={conversa ?? []} />
      </div>
    </AppShellV2>
  );
}
