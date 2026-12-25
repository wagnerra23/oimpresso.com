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
// Tema: igual às irmãs públicas (Confirmacao, Escalas, EnvioHistorico): os tokens do DS só existem
// sob `.cockpit`, e o cockpit.css só entra pelo AppShellV2. O portal fica fora do shell, então
// importa o CSS e se envolve num `.cockpit` com display:contents.
import '../../../../../../../resources/css/cockpit.css';
import { Head, router } from '@inertiajs/react';
import { useTheme } from '@/Hooks/useTheme';
import { Award, CalendarDays, FlaskConical, HeartPulse, House, Settings, ShieldCheck, TrendingUp } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useEffect, useState, type ReactNode } from 'react';
import { TelaCheckin, InstrucaoDaFisio } from './_components/Checkin';
import { EtapaConsentimento, EtapaPin } from './_components/Entrada';
import { TelaCrise, TelaHoje } from './_components/Hoje';
import { TelaJornada } from './_components/Jornada';
import { TelaProgresso, type DocumentoDaClinicaNoPortal, type LaudoDoPortal } from './_components/Progresso';
import { ConviteInstalar } from './_components/Instalar';
import { TelaConfiguracoes, type EstudoAceito } from './_components/Configuracoes';
import { TelaPreAnamnese, type OpcoesPreAnamnese } from './_components/PreAnamnese';
import { TelaAgendar } from './_components/Agendar';
import { TelaConsultas } from './_components/Consultas';
import { TelaEnviarDocumento, type EnvioDocumentos } from './_components/EnviarDocumento';
import { TelaQuestionario, type QuestionarioDoPortal } from './_components/Questionario';
import { OutrosCuidados, type CartaoExtensao } from './_components/OutrosCuidados';
import type { ConsultaPortal } from './_components/agendaPortal';
import { enviarFila, limparFila, registrarAppDoPortal, type Constancia, type ItemHoje, type Jogo, type Relato, type Ritmo, type Termo } from './_components/portal';

interface Props {
  erro: 'link_invalido' | 'sem_link' | null;
  etapa: 'pin' | 'consentimento' | 'hoje' | null;
  token: string;
  clinica?: string | null;
  tentativas_restantes?: number;
  lembrar_dias?: number;
  consentimento?: Termo;
  opcionais?: Termo[];
  /** Telefone da clínica, para quem ainda não autorizou o uso dos dados de saúde. */
  telefone?: string | null;
  modo?: 'normal' | 'pausa';
  instrucao?: string | null;
  jogo?: Jogo;
  constancia?: Constancia;
  /** Semana dia a dia e dias cumpridos por semana (US-FISIO-074): só constância, nunca dor. */
  ritmo?: Ritmo;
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
  /** Documentos que a clínica emitiu para o paciente (US-FISIO-090). */
  documentos_clinica?: DocumentoDaClinicaNoPortal[];
  /** "Baixar meu histórico" (UC-FPP-63): o servidor só manda true com o pacote do núcleo do paciente ligado. */
  baixar_historico?: boolean;
  /** Questionários pedidos pela clínica (US-FISIO-011): só com o texto da versão BR conferido; sem pontuação. */
  questionarios?: QuestionarioDoPortal[];
  /** Cartões de outros módulos da linha de cuidado (US-TO-004): o servidor decide quais aparecem. */
  extensoes?: CartaoExtensao[];
}

/** Avaliação do estudo em aberto (etapa 07 P-05). A clínica aplica na sessão; o portal só avisa. */
interface AvaliacaoEstudo { moment_id: number; momento: string; ate: string; questionarios: string[] }

function Moldura({ titulo, clinica, token, children }: { titulo: string; clinica?: string | null; token?: string; children: ReactNode }) {
  const { effective } = useTheme();
  return (
    <div className="cockpit" data-theme={effective} style={{ display: 'contents' }}>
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
const ABAS: Array<{ tela: Tela; rotulo: string; icone: typeof House }> = [
  { tela: 'hoje', rotulo: 'Hoje', icone: House },
  { tela: 'progresso', rotulo: 'Progresso', icone: TrendingUp },
  { tela: 'jornada', rotulo: 'Jornada', icone: Award },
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
    // Troca de tela sem recarregar: leva o foco ao título da tela nova, para o leitor de tela anunciar.
    window.setTimeout(() => {
      const titulo = document.querySelector<HTMLElement>('main h1, main h2');
      if (!titulo) return;
      if (!titulo.hasAttribute('tabindex')) titulo.setAttribute('tabindex', '-1');
      titulo.focus({ preventScroll: true });
    }, 0);
  };
  return [tela, ir];
}

function BarraDoPortal({ tela, ir }: { tela: Tela; ir: (t: Tela) => void }) {
  return (
    <nav aria-label="Seções do app" data-contract="fisio-portal-barra"
      className="sticky bottom-0 -mx-4 mt-auto grid grid-cols-4 border-t border-border bg-card px-2 pt-2 pb-[max(env(safe-area-inset-bottom),1.375rem)]">
      {ABAS.map(({ tela: t, rotulo, icone: Icone }) => (
        <button key={t} type="button" onClick={() => ir(t)} aria-current={tela === t ? 'page' : undefined}
          className={`flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-md text-xs font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 ${tela === t ? 'text-primary' : 'text-muted-foreground'}`}>
          <Icone className="size-[22px]" aria-hidden="true" />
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
  const pedidos = props.questionarios ?? [];

  const avisos = (
    <>
      {props.pre_anamnese && (
        <button type="button" data-contract="fisio-portal-pre-anamnese-convite" onClick={() => setTela('pre-anamnese')}
          className="flex flex-col gap-1 rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-3 text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
          <span className="font-semibold">Antes da sua primeira consulta</span>
          <span className="text-sm text-muted-foreground">Três perguntas rápidas sobre a sua dor. Leva uns 2 minutos.</span>
        </button>
      )}
      {questionario && (
        <button type="button" data-contract="fisio-portal-questionario-convite" onClick={() => setTela('questionario')}
          className="flex flex-col gap-1 rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-3 text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
          <span className="font-semibold">{pedidos.length > 1 ? <><span className="font-mono tabular-nums">{pedidos.length}</span> questionários da sua fisio</> : 'Um questionário da sua fisio'}</span>
          <span className="text-sm text-muted-foreground">{questionario.nome}. Uma pergunta por vez; se cansar, pode parar e continuar depois.</span>
        </button>
      )}
      {(props.avaliacoes_estudo ?? []).map((a) => (
        <section key={a.moment_id} data-contract="fisio-portal-avaliacao-estudo" aria-label={`Avaliação do estudo · ${a.momento}`}
          className="flex items-center gap-3 rounded-lg border border-primary/30 bg-primary/5 px-3.5 py-3">
          <FlaskConical className="size-[22px] shrink-0 text-primary" aria-hidden="true" />
          <span className="flex flex-col gap-0.5">
            <span className="font-semibold">Avaliação do estudo · {a.momento}</span>
            <span className="text-sm text-muted-foreground">
              Até <span className="font-mono tabular-nums">{new Date(`${a.ate}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}</span>. {props.clinica ?? 'A clínica'} aplica com você na próxima sessão.
            </span>
          </span>
        </section>
      ))}
    </>
  );

  return (
    <>
      {aba === 'hoje' && (
        <>
          <div className="-mt-2 flex items-center justify-between gap-2">
            {props.clinica ? (
              <span className="flex min-w-0 items-center gap-2 text-sm text-muted-foreground">
                <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><HeartPulse className="size-4" aria-hidden="true" /></span>
                <span className="truncate font-medium">{props.clinica}</span>
              </span>
            ) : <span />}
            <Button variant="ghost" size="icon" className="size-11 rounded-lg" onClick={() => setTela('config')} data-contract="fisio-portal-config" aria-label="Configurações e autorizações">
              <Settings className="size-5" aria-hidden="true" />
            </Button>
          </div>
          <TelaHoje
            itens={itens}
            jogo={jogo}
            vezes={vezes}
            onVezes={mudarVezes}
            registradoHoje={props.registrado_hoje ?? false}
            temCrise={crise.length > 0}
            onCheckin={() => setTela('checkin')}
            onCrise={() => setTela('crise')}
            onJornada={() => setTela('jornada')}
            avisos={avisos}
            ritmo={props.ritmo ?? null}
          />
          <OutrosCuidados cartoes={props.extensoes ?? []} />
          <ConviteInstalar diasCumpridos={jogo.dias_cumpridos} />
        </>
      )}

      {aba === 'jornada' && <TelaJornada token={token} jogo={jogo} constancia={props.constancia ?? null} />}

      {aba === 'progresso' && (
        <TelaProgresso
          token={token}
          jogo={jogo}
          constancia={props.constancia ?? null}
          ritmo={props.ritmo ?? null}
          laudos={props.laudos_bps ?? []}
          documentosClinica={props.documentos_clinica ?? []}
          baixarHistorico={props.baixar_historico ?? false}
          podeEnviarDocumento={!!props.envio_documentos}
          onEnviarDocumento={() => setTela('documentos')}
        />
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
        <EtapaPin base={`/fisio/p/${token}`} restantes={props.tentativas_restantes ?? 0} lembrarDias={props.lembrar_dias ?? 30} />
      </Moldura>
    );
  }

  if (etapa === 'consentimento') {
    return (
      <Moldura token={token} titulo="Antes de começar" clinica={clinica}>
        <EtapaConsentimento base={`/fisio/p/${token}`} clinica={clinica ?? null} versao={props.consentimento?.version ?? null} opcionais={props.opcionais ?? []} telefone={props.telefone ?? null} />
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
          <OutrosCuidados cartoes={props.extensoes ?? []} />
        </div>
      </Moldura>
    );
  }

  return (
    <Moldura titulo="Hoje" token={token}>
      <AreaDoDia token={token} props={props} />
    </Moldura>
  );
}
