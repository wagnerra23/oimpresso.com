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
import { Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Textarea } from '@/Components/ui/textarea';
import AvisoNoCelular, { type AvisoCelular } from './_components/AvisoNoCelular';
import DecisoesDoDia from './_components/DecisoesDoDia';
import EnvioAoCliente from './_components/EnvioAoCliente';
import { AvisoDePausa, BotaoPausar } from './_components/PausaDoMotor';
import EnvioAPessoas from './_components/EnvioAPessoas';
import RegrasDoDono from './_components/RegrasDoDono';
import MemoriaDoDono from './_components/MemoriaDoDono';
import RotinasDoDono from './_components/RotinasDoDono';
import RelatorioMensal, { type RelatorioMensalDados } from './_components/RelatorioMensal';
import DegrausDeConfianca from './_components/DegrausDeConfianca';
import JanelaDeDesfazer from './_components/JanelaDeDesfazer';
import ResultadoDaSemana from './_components/ResultadoDaSemana';
import ValoresParaConfirmar, { type ValorParaConfirmar } from './_components/ValoresParaConfirmar';
import JeitoDeEscrever from './_components/JeitoDeEscrever';
import EmailEAgenda from './_components/EmailEAgenda';
import {
  brl,
  type AcaoDaConversa,
  type Cartao,
  type DegrauDoTipo,
  type Envio,
  type EnvioPessoas,
  type JanelaDeDesfazer as Janela,
  type MotivoRecusa,
  type Objetivo,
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
  // O cartão que a resposta da conversa ou o link de fora (?cartao=ID) pediu para abrir.
  const [alvo, setAlvo] = useState<number | null>(null);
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

  const aoAcao = (a: AcaoDaConversa) => {
    if (a.tipo === 'ver_cartao') {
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

        <DecisoesDoDia
          objetivos={objetivos}
          propostas={propostas}
          decididas={decididas}
          envioLigado={envioLigado}
          motivosRecusa={motivosRecusa}
          trabalhos={trabalhos}
          alvo={alvo}
          onAlvo={setAlvo}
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
