// @memcofre
//   tela: /fisio/p/{token}
//   module: Fisio
//   stories: US-FISIO-011 (questionário pedido pela clínica, UC-FPP-65..67) · US-NP-003 (Baixar meu histórico, UC-FPP-63) · US-NP-010 (PDF legível, UC-FPP-64) · US-FISIO-007a (UC-FPP-01..07, UC-FPP-21) · US-FISIO-007b (UC-FPP-08..20, UC-FPP-22..25) · US-FISIO-008 (jogo; missões, desafio e medalhas UC-FPP-33..34)
//   permissao: pública (sem login) — o business viaja assinado no token
//
// Portal do paciente, mobile-first, fora do AppShellV2 (o paciente não tem conta). Uma página
// Inertia só; as telas são componentes escolhidos pela `etapa` e pelo `modo` que o SERVIDOR
// decide (PortalController):
//   Entrada  — PIN (+ lembrar aparelho) e autorizações       → _components/Entrada.tsx
//   Hoje     — exercícios, jogo, "hoje estou em crise"        → _components/Hoje.tsx
//   Check-in — "Como foi hoje?" em 3 toques                   → _components/Checkin.tsx
//   Pausa    — dor ≥ limiar ou sinal de alerta: só a instrução escrita pela fisio (sem jogo).
// Navegação (US-FISIO-070): barra inferior Hoje · Progresso · Jornada · Consultas, como no protótipo;
// a tela vai na URL (?tela=) para o voltar do celular funcionar e o link abrir direto nela.
// App instalável (T-13): manifesto por link + service worker; a tela do dia abre sem rede em
// aparelho lembrado (o servidor decide pelo cabeçalho X-Fisio-Offline)  → _components/Instalar.tsx
// Nada clínico aparece antes do PIN e do consentimento: isso é garantido no servidor.
import { Head, router } from '@inertiajs/react';
import { CalendarDays, Download, FileText, HeartPulse, Settings, ShieldCheck, Sun, TrendingUp, Trophy } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useEffect, useState, type ReactNode } from 'react';
import { TelaCheckin, InstrucaoDaFisio } from './_components/Checkin';
import { EtapaConsentimento, EtapaPin } from './_components/Entrada';
import { CartaoConstancia } from './_components/Constancia';
import { CartaoJogo, TelaCrise, TelaHoje } from './_components/Hoje';
import { ConviteInstalar } from './_components/Instalar';
import { TelaConfiguracoes, type EstudoAceito } from './_components/Configuracoes';
import { TelaPreAnamnese, type OpcoesPreAnamnese } from './_components/PreAnamnese';
import { TelaAgendar } from './_components/Agendar';
import { TelaConsultas } from './_components/Consultas';
import { TelaEnviarDocumento, type EnvioDocumentos } from './_components/EnviarDocumento';
import { TelaQuestionario, type QuestionarioDoPortal } from './_components/Questionario';
import type { ConsultaPortal } from './_components/agendaPortal';
import { enviarFila, limparFila, registrarAppDoPortal, type Constancia, type ItemHoje, type Jogo, type Relato, type Termo } from './_components/portal';

interface Props {
  erro: 'link_invalido' | 'sem_link' | null;
  etapa: 'pin' | 'consentimento' | 'hoje' | null;
  token: string;
  clinica?: string | null;
  tentativas_restantes?: number;
  lembrar_dias?: number;
  consentimento?: Termo;
  opcionais?: Termo[];
  modo?: 'normal' | 'pausa';
  instrucao?: string | null;
  jogo?: Jogo;
  constancia?: Constancia;
  registrado_hoje?: boolean;
  guardar_offline?: boolean;
  hoje?: { itens: ItemHoje[] };
  crise?: { itens: string[] };
  relato?: Relato | null;
  red_flags?: string[];
  consentimentos?: Record<string, boolean>;
  pre_anamnese?: OpcoesPreAnamnese | null;
  avaliacoes_estudo?: AvaliacaoEstudo[];
  envio_documentos?: EnvioDocumentos;
  estudos_pesquisa?: EstudoAceito[];
  laudos_bps?: LaudoDoPortal[];
  /** "Baixar meu histórico" (UC-FPP-63): o servidor só manda true com o pacote do núcleo do paciente ligado. */
  baixar_historico?: boolean;
  /** Questionários pedidos pela clínica (US-FISIO-011): só com o texto da versão BR conferido; sem pontuação. */
  questionarios?: QuestionarioDoPortal[];
}

/** Laudo biopsicossocial finalizado e vigente (UC-FBP-16): o paciente baixa o PDF para levar à unidade de saúde. */
interface LaudoDoPortal { id: number; finalizado_em: string }

/** Avaliação do estudo em aberto (etapa 07 P-05). A clínica aplica na sessão; o portal só avisa. */
interface AvaliacaoEstudo { moment_id: number; momento: string; ate: string; questionarios: string[] }

function Moldura({ titulo, clinica, token, children }: { titulo: string; clinica?: string | null; token?: string; children: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Fisio · Portal do paciente">
      <Head title={titulo}>
        {token && <link rel="manifest" href={`/fisio/p/${token}/manifest.webmanifest`} />}
        {token && <link rel="apple-touch-icon" href="/img/fisio-portal-apple-180.png" />}
      </Head>
      <main className="flex min-h-dvh w-full max-w-md flex-col gap-5 px-4 pt-6 pb-4">
        {clinica && (
          <div className="flex items-center gap-2 text-sm text-muted-foreground">
            <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground"><HeartPulse className="size-4" aria-hidden="true" /></span>
            <span className="font-medium">{clinica}</span>
          </div>
        )}
        {children}
      </main>
    </div>
  );
}

type Tela = 'hoje' | 'progresso' | 'jornada' | 'checkin' | 'crise' | 'checkin-crise' | 'config' | 'pre-anamnese' | 'consultas' | 'agendar' | 'documentos' | 'questionario';

const TELAS: Tela[] = ['hoje', 'progresso', 'jornada', 'checkin', 'crise', 'checkin-crise', 'config', 'pre-anamnese', 'consultas', 'agendar', 'documentos', 'questionario'];

/**
 * Barra inferior do protótipo (`PacienteHoje.dc.html` e irmãos): Hoje · Progresso · Jornada ·
 * Consultas. As demais telas (check-in, crise, agendar, configurações…) são passos de uma delas
 * e escondem a barra.
 */
const ABAS: Array<{ tela: Tela; rotulo: string; icone: typeof Sun }> = [
  { tela: 'hoje', rotulo: 'Hoje', icone: Sun },
  { tela: 'progresso', rotulo: 'Progresso', icone: TrendingUp },
  { tela: 'jornada', rotulo: 'Jornada', icone: Trophy },
  { tela: 'consultas', rotulo: 'Consultas', icone: CalendarDays },
];

/** A tela vem da URL (`?tela=consultas`): o voltar do celular funciona e o WhatsApp abre direto nela. */
function telaDaUrl(): Tela {
  if (typeof window === 'undefined') return 'hoje';
  const t = new URLSearchParams(window.location.search).get('tela') as Tela | null;
  return t && TELAS.includes(t) ? t : 'hoje';
}

function useTelaNaUrl(): [Tela, (t: Tela) => void] {
  const [tela, setTela] = useState<Tela>(telaDaUrl);
  useEffect(() => {
    const voltar = () => setTela(telaDaUrl());
    window.addEventListener('popstate', voltar);
    return () => window.removeEventListener('popstate', voltar);
  }, []);
  const ir = (t: Tela) => {
    const url = new URL(window.location.href);
    if (t === 'hoje') url.searchParams.delete('tela');
    else url.searchParams.set('tela', t);
    // Mantém o estado do Inertia na entrada nova do histórico: só a tela muda.
    window.history.pushState(window.history.state, '', url);
    setTela(t);
    window.scrollTo(0, 0);
  };
  return [tela, ir];
}

function BarraDoPortal({ tela, ir }: { tela: Tela; ir: (t: Tela) => void }) {
  return (
    <nav aria-label="Seções do app" data-contract="fisio-portal-barra"
      className="sticky bottom-0 -mx-4 mt-auto grid grid-cols-4 border-t border-border bg-background/95 px-2 pb-[max(env(safe-area-inset-bottom),0.5rem)] pt-1 backdrop-blur">
      {ABAS.map(({ tela: t, rotulo, icone: Icone }) => (
        <button key={t} type="button" onClick={() => ir(t)} aria-current={tela === t ? 'page' : undefined}
          className={`flex h-14 flex-col items-center justify-center gap-0.5 rounded-md text-xs ${tela === t ? 'font-semibold text-primary' : 'text-muted-foreground'}`}>
          <Icone className="size-5" aria-hidden="true" />
          {rotulo}
        </button>
      ))}
    </nav>
  );
}

function vezesIniciais(itens: ItemHoje[], relato: Relato | null | undefined): Record<number, number> {
  const out: Record<number, number> = {};
  for (const i of itens) out[i.id] = relato?.feitos.includes(i.id) ? 1 : 0;
  return out;
}

function AreaDoDia({ token, props }: { token: string; props: Props }) {
  const itens = props.hoje?.itens ?? [];
  const crise = props.crise?.itens ?? [];
  const [tela, setTela] = useTelaNaUrl();
  const [vezes, setVezes] = useState<Record<number, number>>(() => vezesIniciais(itens, props.relato));
  const mudarVezes = (id: number, n: number) => setVezes((v) => ({ ...v, [id]: Math.max(0, n) }));
  const jogo = props.jogo as Jogo;
  const [remarcar, setRemarcar] = useState<ConsultaPortal | undefined>(undefined);

  // Passos de uma aba: sem barra inferior, com o próprio "voltar".
  if (tela === 'agendar') {
    return <TelaAgendar token={token} remarcar={remarcar} onVoltar={() => setTela('consultas')} onPronto={() => setTela('consultas')} />;
  }
  if (tela === 'documentos' && props.envio_documentos) {
    return <TelaEnviarDocumento token={token} clinica={props.clinica ?? null} envio={props.envio_documentos} onVoltar={() => setTela('progresso')} />;
  }
  if (tela === 'pre-anamnese' && props.pre_anamnese) {
    return <TelaPreAnamnese token={token} clinica={props.clinica ?? null} opcoes={props.pre_anamnese} onVoltar={() => setTela('hoje')} />;
  }
  // Um pedido por vez: ao terminar, o portal recarrega e o próximo aparece no Hoje.
  const questionario = (props.questionarios ?? [])[0];
  if (tela === 'questionario' && questionario) {
    return <TelaQuestionario key={questionario.pedido_id} token={token} clinica={props.clinica ?? null} q={questionario} onVoltar={() => setTela('hoje')} />;
  }
  if (tela === 'config') {
    return <TelaConfiguracoes token={token} clinica={props.clinica ?? null} consentimentos={props.consentimentos ?? {}} estudos={props.estudos_pesquisa ?? []} onVoltar={() => setTela('hoje')} />;
  }
  if (tela === 'crise') {
    return <TelaCrise itens={crise} sequencia={jogo.sequencia} onVoltar={() => setTela('hoje')} onComecar={() => setTela('checkin-crise')} />;
  }
  if (tela === 'checkin' || tela === 'checkin-crise') {
    return (
      <TelaCheckin
        token={token}
        itens={itens}
        vezes={vezes}
        onVezes={mudarVezes}
        relato={props.relato ?? null}
        sinais={props.red_flags ?? []}
        crise={tela === 'checkin-crise'}
        guardarOffline={props.guardar_offline ?? false}
        onVoltar={() => setTela('hoje')}
      />
    );
  }

  const aba: Tela = tela === 'progresso' || tela === 'jornada' || tela === 'consultas' ? tela : 'hoje';

  return (
    <>
      <div className="flex justify-end -mt-2">
        <Button variant="ghost" size="sm" onClick={() => setTela('config')} data-contract="fisio-portal-config">
          <Settings className="size-4" aria-hidden="true" /> Configurações
        </Button>
      </div>

      {aba === 'hoje' && (
        <>
          {props.pre_anamnese && (
            <button type="button" data-contract="fisio-portal-pre-anamnese-convite" onClick={() => setTela('pre-anamnese')}
              className="flex flex-col gap-1 rounded-lg border-2 border-primary bg-primary/5 p-4 text-left">
              <span className="font-semibold">Antes da sua primeira consulta</span>
              <span className="text-sm text-muted-foreground">Três perguntas rápidas sobre a sua dor. Leva uns 2 minutos.</span>
            </button>
          )}
          {questionario && (
            <button type="button" data-contract="fisio-portal-questionario-convite" onClick={() => setTela('questionario')}
              className="flex flex-col gap-1 rounded-lg border-2 border-primary bg-primary/5 p-4 text-left">
              <span className="font-semibold">{(props.questionarios ?? []).length > 1 ? ` questionários da sua fisio` : 'Um questionário da sua fisio'}</span>
              <span className="text-sm text-muted-foreground">{questionario.nome}. Uma pergunta por vez; se cansar, pode parar e continuar depois.</span>
            </button>
          )}
          {(props.avaliacoes_estudo ?? []).map((a) => (
            <section key={a.moment_id} data-contract="fisio-portal-avaliacao-estudo" aria-label={`Avaliação do estudo · ${a.momento}`}
              className="flex flex-col gap-1 rounded-lg border border-primary/30 bg-primary/5 p-4">
              <span className="font-semibold">Avaliação do estudo · {a.momento}</span>
              <span className="text-sm text-muted-foreground">
                Até {new Date(`${a.ate}T12:00:00`).toLocaleDateString('pt-BR')}. {props.clinica ?? 'A clínica'} aplica com você na próxima sessão.
              </span>
            </section>
          ))}
          <TelaHoje
            itens={itens}
            jogo={jogo}
            vezes={vezes}
            onVezes={mudarVezes}
            registradoHoje={props.registrado_hoje ?? false}
            temCrise={crise.length > 0}
            onCheckin={() => setTela('checkin')}
            onCrise={() => setTela('crise')}
          />
          <ConviteInstalar diasCumpridos={jogo.dias_cumpridos} />
        </>
      )}

      {aba === 'jornada' && (
        <div className="flex flex-col gap-4" data-contract="fisio-portal-jornada">
          <h1 className="text-2xl font-semibold leading-tight">Sua jornada</h1>
          <CartaoJogo jogo={jogo} />
          {props.constancia
            ? <CartaoConstancia token={token} inicial={props.constancia} />
            : <p className="text-sm text-muted-foreground">As missões e as medalhas aparecem quando seu programa começar.</p>}
        </div>
      )}

      {aba === 'progresso' && (
        <div className="flex flex-col gap-4" data-contract="fisio-portal-progresso">
          <h1 className="text-2xl font-semibold leading-tight">Seu progresso</h1>
          <section className="grid grid-cols-2 gap-3" aria-label="Resumo">
            <div className="rounded-lg border border-border bg-card p-4">
              <span className="block font-mono text-2xl tabular-nums">{jogo.dias_cumpridos}</span>
              <span className="text-sm text-muted-foreground">{jogo.dias_cumpridos === 1 ? 'dia cumprido' : 'dias cumpridos'}</span>
            </div>
            <div className="rounded-lg border border-border bg-card p-4">
              <span className="block font-mono text-2xl tabular-nums">{jogo.sequencia}</span>
              <span className="text-sm text-muted-foreground">{jogo.sequencia === 1 ? 'dia seguido' : 'dias seguidos'}</span>
            </div>
          </section>
          {(props.laudos_bps ?? []).map((l) => (
            <section key={l.id} data-contract="fisio-portal-laudo-bps" aria-label="Seu laudo biopsicossocial"
              className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
              <span className="font-semibold">Seu laudo biopsicossocial</span>
              <span className="text-sm text-muted-foreground">
                Finalizado em {new Date(`${l.finalizado_em}T12:00:00`).toLocaleDateString('pt-BR')}. Você pode imprimir e levar à unidade de saúde. A carteira de fibromialgia segue o fluxo da FCEE.
              </span>
              <Button asChild variant="outline" className="h-12">
                <a href={`/fisio/p/${token}/laudos-bps/${l.id}/pdf`}><FileText className="size-4" aria-hidden="true" /> Baixar o laudo (PDF)</a>
              </Button>
            </section>
          ))}
          {props.baixar_historico && (
            <section data-contract="fisio-portal-baixar-historico" aria-label="Seu histórico"
              className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
              <span className="font-semibold">Seu histórico</span>
              <span className="text-sm text-muted-foreground">
                Atendimentos, dor, questionários, diagnósticos registrados e documentos num arquivo que outra clínica consegue ler (padrão FHIR), ou em PDF para você ler.
              </span>
              <div className="grid grid-cols-2 gap-2">
                <Button asChild variant="outline" className="h-12">
                  <a href={`/fisio/p/${token}/historico.json`} download><Download className="size-4" aria-hidden="true" /> Baixar meu histórico</a>
                </Button>
                <Button asChild variant="outline" className="h-12">
                  <a href={`/fisio/p/${token}/historico.pdf`} download data-contract="fisio-portal-baixar-historico-pdf"><FileText className="size-4" aria-hidden="true" /> Baixar em PDF</a>
                </Button>
              </div>
              <a href={`/fisio/p/${token}/envio`} className="self-center text-sm text-primary underline-offset-4 hover:underline">Enviar para outra clínica ou ver quem recebeu</a>
            </section>
          )}
          {props.envio_documentos && (
            <Button variant="outline" className="h-12" data-contract="fisio-portal-enviar-documento-convite" onClick={() => setTela('documentos')}>
              <FileText className="size-4" aria-hidden="true" /> Enviar exame, receita ou atestado
            </Button>
          )}
        </div>
      )}

      {aba === 'consultas' && (
        <TelaConsultas token={token} onVoltar={() => setTela('hoje')} onAgendar={(c) => { setRemarcar(c); setTela('agendar'); }} />
      )}

      <BarraDoPortal tela={aba} ir={setTela} />
    </>
  );
}

export default function Portal(props: Props) {
  const { erro, etapa, token, clinica } = props;
  useEffect(registrarAppDoPortal, []);

  // Fila offline do check-in (UC-FPP-30..32): envia o que ficou guardado ao abrir a tela do dia
  // e quando a internet volta; link inválido apaga a fila daquele link sem enviar.
  useEffect(() => {
    if (!token) return;
    if (erro === 'link_invalido') {
      limparFila(token);
      return;
    }
    if (etapa !== 'hoje') return;
    const tentar = () => {
      void enviarFila(token).then((r) => {
        if (r === 'enviado') router.reload();
      });
    };
    tentar();
    window.addEventListener('online', tentar);
    return () => window.removeEventListener('online', tentar);
  }, [token, erro, etapa]);

  if (erro === 'sem_link') {
    return (
      <Moldura titulo="Seu programa de exercícios">
        <div className="flex flex-col gap-3" data-contract="fisio-portal-sem-link">
          <h1 className="text-2xl font-semibold">Abra o link da sua clínica</h1>
          <p className="text-muted-foreground">Sua fisioterapeuta manda o link do seu programa pelo WhatsApp. Toque nele para entrar com o seu PIN.</p>
          <p className="text-muted-foreground">Não recebeu? Peça o link à sua clínica.</p>
        </div>
      </Moldura>
    );
  }

  if (erro === 'link_invalido' || etapa === null) {
    return (
      <Moldura titulo="Link inválido">
        <h1 className="text-2xl font-semibold">Link inválido</h1>
        <p className="text-muted-foreground">Este link expirou ou não é válido. Peça um novo link à sua clínica.</p>
      </Moldura>
    );
  }

  if (etapa === 'pin') {
    return (
      <Moldura token={token} titulo="Seu programa">
        <EtapaPin token={token} restantes={props.tentativas_restantes ?? 0} lembrarDias={props.lembrar_dias ?? 30} />
      </Moldura>
    );
  }

  if (etapa === 'consentimento') {
    return (
      <Moldura token={token} titulo="Antes de começar" clinica={clinica}>
        <EtapaConsentimento token={token} clinica={clinica ?? null} versao={props.consentimento?.version ?? null} opcionais={props.opcionais ?? []} />
      </Moldura>
    );
  }

  if (props.modo === 'pausa') {
    return (
      <Moldura titulo="Hoje" clinica={clinica} token={token}>
        <div className="flex flex-1 flex-col gap-4" data-contract="fisio-portal-pausa">
          <h1 className="text-2xl font-semibold leading-tight">Hoje é dia de cuidar</h1>
          <p className="flex items-center gap-2 text-muted-foreground"><ShieldCheck className="size-5 text-primary" aria-hidden="true" />Seu registro foi enviado. Sua sequência está protegida.</p>
          <InstrucaoDaFisio instrucao={props.instrucao ?? null} />
        </div>
      </Moldura>
    );
  }

  return (
    <Moldura titulo="Hoje" clinica={clinica} token={token}>
      <AreaDoDia token={token} props={props} />
    </Moldura>
  );
}
