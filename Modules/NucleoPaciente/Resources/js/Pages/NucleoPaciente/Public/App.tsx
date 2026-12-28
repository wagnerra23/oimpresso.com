// @memcofre
//   tela: /paciente/{token}
//   module: NucleoPaciente
//   stories: US-NP-015 (app do paciente no núcleo, ADR 0485 D4 etapa 2 · UC-NPA-01..06)
//   permissao: pública (sem login) — o business viaja assinado no token
//
// App do paciente, mobile-first, fora do AppShellV2 (o paciente não tem conta). O servidor decide a
// etapa (AppDoPacienteController): PIN → consentimento de teleatendimento → início. Nada clínico
// aparece antes dos dois. O início junta o que é de todos os módulos: próximas consultas de cada
// agenda, os cartões de cada cuidado (Fisioterapia, TO…) e as autorizações, que o paciente liga e
// desliga sozinho. O que é de uma profissão abre na tela dela, pelo cartão.
import { Head, router } from '@inertiajs/react';
import { CalendarDays, ChevronRight, HeartPulse, ShieldCheck } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Inline, Stack } from '@/Components/layout';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { EtapaConsentimento, EtapaPin, type Termo } from '@/Components/shared/AppPacienteEntrada';
import { OutrosCuidados, type CartaoExtensao } from '@/Components/shared/AppPacienteCartoes';
import { BarraDoApp, DiarioDoDia, Lembretes, Pendencias, type DestinoDaBarra, type DiaDoDiario, type Pendencia, type Pergunta, type Urgencia } from './_components/Hoje';

interface Consulta {
  origem: string;
  inicio: string;
  titulo: string;
  profissional: string | null;
  situacao: string;
  href: string | null;
}

interface Autorizacao extends Termo {
  ativo: boolean;
}

/** Autorização de outro dono (a associação) na mesma tela (ADR 0488 D4 · US-NP-018 passo d). */
interface AutorizacaoExtra {
  origem: string;
  origem_nome: string;
  finalidade: string;
  titulo: string;
  detalhe: string;
  ativo: boolean;
  mudavel: boolean;
}

type CartaoDoApp = CartaoExtensao & { conta?: boolean };

interface Props {
  erro: 'link_invalido' | 'sem_link' | null;
  etapa: 'pin' | 'consentimento' | 'inicio' | null;
  token: string;
  clinica?: string | null;
  tentativas_restantes?: number;
  lembrar_dias?: number;
  consentimento?: Termo;
  opcionais?: Termo[];
  /** Telefone da clínica, para quem ainda não autorizou o uso dos dados de saúde. */
  telefone?: string | null;
  primeiro_nome?: string | null;
  consultas?: Consulta[];
  cartoes?: CartaoDoApp[];
  consentimentos?: Autorizacao[];
  diario?: { hoje: DiaDoDiario | null; perguntas: Record<string, Pergunta>; urgencia: Urgencia[] };
  pendencias?: Pendencia[];
  barra?: DestinoDaBarra[] | null;
  lembretes?: Record<string, boolean>;
  lembretes_horarios?: Record<string, string>;
  lembretes_opcoes?: string[];
  autorizacoes_extras?: AutorizacaoExtra[];
}

const NOME_DA_AUTORIZACAO: Record<string, { titulo: string; detalhe: string }> = {
  teleatendimento: { titulo: 'Meu tratamento', detalhe: 'Necessária para usar o app. Desligar fecha o app até você autorizar de novo.' },
  whatsapp: { titulo: 'Lembretes no WhatsApp', detalhe: 'Avisos de consulta e lembretes da sua equipe.' },
  camera: { titulo: 'Câmera para contar repetições', detalhe: 'Liga só quando você escolher. A imagem fica no seu celular.' },
  imagem: { titulo: 'Uso da minha imagem', detalhe: 'Fotos ou vídeos seus usados pela clínica.' },
  marketing: { titulo: 'Novidades da clínica', detalhe: 'Mensagens sobre serviços e eventos.' },
  treino_ia: { titulo: 'Treino de IA com meus dados', detalhe: 'Separado do seu tratamento. Pode ficar desligado.' },
};

const quando = (iso: string) =>
  new Intl.DateTimeFormat('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(iso));

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function Moldura({ titulo, clinica, children, barra }: { titulo: string; clinica?: string | null; children: ReactNode; barra?: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Núcleo · App do paciente">
      <Head title={titulo} />
      <main className={`flex min-h-dvh w-full max-w-md flex-col gap-5 px-4 pt-6 ${barra ? 'pb-28' : 'pb-4'}`}>
        {clinica && (
          <div className="flex items-center gap-2 text-base text-muted-foreground">
            <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground"><HeartPulse className="size-4" aria-hidden="true" /></span>
            <span className="font-medium">{clinica}</span>
          </div>
        )}
        {children}
      </main>
      {barra}
    </div>
  );
}

function MinhasConsultas({ consultas }: { consultas: Consulta[] }) {
  return (
    <section className="flex flex-col gap-2" aria-labelledby="np-app-consultas" data-contract="np-app-consultas">
      <h2 id="np-app-consultas" className="flex items-center gap-2 text-base font-semibold">
        <CalendarDays className="size-4 text-primary" aria-hidden="true" />Minhas consultas
      </h2>
      {consultas.length === 0 && <p className="text-base text-muted-foreground">Nenhuma consulta marcada.</p>}
      {consultas.map((c) => {
        const corpo = (
          <>
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
              <span className="font-semibold capitalize">{quando(c.inicio)}</span>
              <span className="text-base text-muted-foreground">{c.titulo}{c.profissional ? ` · ${c.profissional}` : ''}</span>
            </span>
            {c.href && <ChevronRight className="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />}
          </>
        );
        const classe = 'flex min-h-11 items-center gap-3 rounded-lg border border-border bg-card p-4';

        return c.href
          ? <a key={`${c.origem}-${c.inicio}`} href={c.href} className={classe}>{corpo}</a>
          : <div key={`${c.origem}-${c.inicio}`} className={classe}>{corpo}</div>;
      })}
    </section>
  );
}

function Autorizacoes({ token, itens, extras }: { token: string; itens: Autorizacao[]; extras: AutorizacaoExtra[] }) {
  const [salvando, setSalvando] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  // "Meu tratamento" desligado fecha o app: pede confirmação antes (auditoria de usabilidade 2026-12-04).
  const [confirmarDesligar, setConfirmarDesligar] = useState(false);

  const mudar = async (purpose: string, ligar: boolean) => {
    setSalvando(purpose);
    setErro(null);
    setAviso(null);
    const res = await fetch(ligar ? `/paciente/${token}/consentimentos` : `/paciente/${token}/consentimentos/${purpose}`, {
      method: ligar ? 'POST' : 'DELETE',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: ligar ? JSON.stringify({ purpose, aceito: true }) : undefined,
    });
    setSalvando(null);
    if (!res.ok) return setErro('Não deu para salvar agora. Confira a internet e tente de novo.');
    const titulo = NOME_DA_AUTORIZACAO[purpose]?.titulo ?? purpose;
    router.reload({ onSuccess: () => setAviso(`Pronto: "${titulo}" ${ligar ? 'ligado' : 'desligado'}.`) });
  };

  // As da associação gravam pelo dono delas (PUT /paciente/{token}/autorizacoes/{origem}/{finalidade}).
  const mudarExtra = async (a: AutorizacaoExtra, ligar: boolean) => {
    setSalvando(`${a.origem}.${a.finalidade}`);
    setErro(null);
    setAviso(null);
    const res = await fetch(`/paciente/${token}/autorizacoes/${a.origem}/${a.finalidade}`, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ ligado: ligar }),
    });
    setSalvando(null);
    if (!res.ok) return setErro('Não deu para salvar agora. Confira a internet e tente de novo.');
    router.reload({ onSuccess: () => setAviso(`Pronto: "${a.titulo}" ${ligar ? 'ligado' : 'desligado'}.`) });
  };

  const pedir = (purpose: string, ligar: boolean) => {
    if (purpose === 'teleatendimento' && !ligar) return setConfirmarDesligar(true);
    void mudar(purpose, ligar);
  };

  return (
    <section className="flex flex-col gap-2" aria-labelledby="np-app-autorizacoes" data-contract="np-app-autorizacoes">
      <h2 id="np-app-autorizacoes" className="flex items-center gap-2 text-base font-semibold">
        <ShieldCheck className="size-4 text-primary" aria-hidden="true" />Minhas autorizações
      </h2>
      {itens.map((a) => {
        const nome = NOME_DA_AUTORIZACAO[a.purpose] ?? { titulo: a.purpose, detalhe: '' };

        return (
          <div key={a.purpose} className="flex items-start gap-3 rounded-lg border border-border bg-card p-3">
            <Label variant="shadcn" htmlFor={`np-aut-${a.purpose}`} className="flex flex-1 flex-col items-start gap-0.5 text-base font-normal leading-snug">
              <span className="font-semibold">{nome.titulo}</span>
              {nome.detalhe && <span className="text-base text-muted-foreground">{nome.detalhe}</span>}
            </Label>
            <Switch
              id={`np-aut-${a.purpose}`}
              checked={a.ativo}
              disabled={salvando !== null}
              onCheckedChange={(v) => pedir(a.purpose, v)}
              className="mt-1"
            />
          </div>
        );
      })}
      {extras.map((a) => (
        <Inline key={`${a.origem}.${a.finalidade}`} gap={3} align="start" className="rounded-lg border border-border bg-card p-3" data-contract={`np-app-autorizacao-${a.origem}-${a.finalidade}`}>
          <Label variant="shadcn" htmlFor={`np-aut-${a.origem}-${a.finalidade}`} className="flex-1 flex-col items-start gap-0.5 text-base font-normal leading-snug">
            <span className="text-base text-muted-foreground">{a.origem_nome}</span>
            <span className="font-semibold">{a.titulo}</span>
            {a.detalhe && <span className="text-base text-muted-foreground">{a.detalhe}</span>}
          </Label>
          <Switch
            id={`np-aut-${a.origem}-${a.finalidade}`}
            checked={a.ativo}
            disabled={salvando !== null || !a.mudavel}
            onCheckedChange={(v) => void mudarExtra(a, v)}
            className="mt-1"
          />
        </Inline>
      ))}
      {erro && <p className="text-base text-destructive" role="alert">{erro}</p>}
      <p className="min-h-6 text-base font-medium text-success-fg" role="status" data-contract="np-app-autorizacao-salva">{aviso}</p>

      <AlertDialog open={confirmarDesligar} onOpenChange={setConfirmarDesligar}>
        <AlertDialogContent data-contract="np-app-confirmar-desligar">
          <AlertDialogHeader>
            <AlertDialogTitle className="text-xl">Desligar &quot;Meu tratamento&quot;?</AlertDialogTitle>
            <AlertDialogDescription className="text-base">
              Desligar fecha o app. Para ver seus exercícios de novo, você vai precisar autorizar.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel className="h-12 text-base">Manter ligado</AlertDialogCancel>
            <AlertDialogAction variant="destructive" className="h-12 text-base" onClick={() => void mudar('teleatendimento', false)}>
              Desligar
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </section>
  );
}

export default function App(props: Props) {
  const { erro, etapa, token, clinica } = props;
  const base = `/paciente/${token}`;

  if (erro === 'sem_link') return <EntradaSemLink />;

  if (erro === 'link_invalido' || etapa === null) {
    esquecerLink(token);
    return (
      <Moldura titulo="Link inválido">
        <div className="flex flex-col gap-3" data-contract="np-app-link-invalido">
          <h1 className="text-2xl font-semibold">Link inválido</h1>
          <p className="text-muted-foreground">Este link expirou ou não é válido. Peça um novo link à sua clínica ou à sua associação.</p>
        </div>
      </Moldura>
    );
  }

  if (etapa === 'pin') {
    return (
      <Moldura titulo="Seu app de saúde">
        <EtapaPin base={base} restantes={props.tentativas_restantes ?? 0} lembrarDias={props.lembrar_dias ?? 30} pecaNovo="a quem mandou o link"
          dica="São os 4 números que vieram junto com o link, da sua clínica ou da sua associação. Sem app para instalar e sem senha para lembrar." />
      </Moldura>
    );
  }

  if (etapa === 'consentimento') {
    return (
      <Moldura titulo="Antes de começar" clinica={clinica}>
        <EtapaConsentimento
          base={base}
          clinica={clinica ?? null}
          versao={props.consentimento?.version ?? null}
          opcionais={props.opcionais ?? []}
          telefone={props.telefone ?? null}
          notaOpcionais="Os lembretes são opcionais."
          quemAcompanha="a sua equipe"
        />
      </Moldura>
    );
  }

  return <Inicio {...props} />;
}

/**
 * Último link aberto neste aparelho. O app da Play (VivaFibro) abre em `/paciente`, sem token: com o link
 * guardado, volta direto ao início da pessoa (o PIN lembrado vale como sempre); sem ele, pede o link.
 * Guarda só o token, que já está no histórico do aparelho; nenhum dado de saúde.
 */
const CHAVE_ULTIMO_LINK = 'np_app_ultimo_link';

function lembrarLink(token: string) {
  try {
    window.localStorage.setItem(CHAVE_ULTIMO_LINK, token);
  } catch {
    // sem armazenamento: o app só pede o link de novo
  }
}

function esquecerLink(token: string) {
  try {
    if (window.localStorage.getItem(CHAVE_ULTIMO_LINK) === token) window.localStorage.removeItem(CHAVE_ULTIMO_LINK);
  } catch {
    // idem
  }
}

/** Entrada do app instalado pela loja: volta ao último link deste aparelho ou pede para abrir o link. */
function EntradaSemLink() {
  const [procurando, setProcurando] = useState(true);
  useEffect(() => {
    let guardado: string | null = null;
    try {
      guardado = window.localStorage.getItem(CHAVE_ULTIMO_LINK);
    } catch {
      guardado = null;
    }
    if (guardado && /^[A-Za-z0-9_\-.]{1,512}$/.test(guardado)) {
      window.location.replace(`/paciente/${encodeURIComponent(guardado)}`);
      return;
    }
    setProcurando(false);
  }, []);

  if (procurando) return <Moldura titulo="Abrindo">{null}</Moldura>;

  return (
    <Moldura titulo="Abra o seu link">
      <div className="flex flex-col gap-3" data-contract="np-app-sem-link">
        <h1 className="text-2xl font-semibold">Abra o link que você recebeu</h1>
        <p className="text-muted-foreground">A sua associação ou a sua clínica manda o seu link pelo WhatsApp. Toque nele e digite os 4 números para entrar.</p>
        <p className="text-muted-foreground">Depois disso, é só tocar no ícone para voltar.</p>
      </div>
    </Moldura>
  );
}

/**
 * Início = "Hoje" (US-ASSOC-039): o diário primeiro, as pendências logo abaixo, depois consultas e cuidados.
 * Em dia de crise, só o essencial: o diário com o caminho de urgência e as consultas. A "Minha conta"
 * (US-ASSOC-047) junta o cartão da associação (mensalidade, assembleia, direitos), lembretes e autorizações.
 */
function Inicio(props: Props) {
  const { token, clinica } = props;
  useEffect(() => lembrarLink(token), [token]);
  const [crise, setCrise] = useState(props.diario?.hoje?.crise ?? false);
  const cartoes = props.cartoes ?? [];
  const daConta = cartoes.filter((c) => c.conta);
  const deCuidado = cartoes.filter((c) => !c.conta);
  const barra = props.barra && props.barra.length > 0 ? <BarraDoApp destinos={props.barra} /> : undefined;

  return (
    <Moldura titulo="Hoje" clinica={clinica} barra={barra}>
      <div className="flex flex-col gap-1" data-contract="np-app-inicio">
        <h1 className="text-2xl font-semibold leading-tight">{props.primeiro_nome ? `Olá, ${props.primeiro_nome}` : 'Olá'}</h1>
        <p className="text-muted-foreground">Seus cuidados, suas consultas e suas autorizações num lugar só.</p>
      </div>
      {props.diario && (
        <DiarioDoDia token={token} hoje={props.diario.hoje} perguntas={props.diario.perguntas} urgencia={props.diario.urgencia} onCrise={() => setCrise(true)} />
      )}
      {!crise && <Pendencias itens={props.pendencias ?? []} />}
      {/* Saúde primeiro (protótipo aprovado em 2026-12-04, ADR 0488): consultas, depois um cartão por origem. */}
      <MinhasConsultas consultas={props.consultas ?? []} />
      {!crise && <OutrosCuidados cartoes={deCuidado} />}
      {!crise && cartoes.length === 0 && (
        <p className="text-base text-muted-foreground" data-contract="np-app-sem-cartoes">Sua equipe ainda não liberou nenhum cuidado por aqui.</p>
      )}
      {!crise && (
        <Stack gap={4} asChild>
          <section id="conta" aria-labelledby="np-app-conta" className="scroll-mt-4" data-contract="np-app-conta">
            <h2 id="np-app-conta" className="text-lg font-semibold">Minha conta</h2>
            <OutrosCuidados cartoes={daConta} />
            <Lembretes token={token} situacao={props.lembretes ?? {}} horarios={props.lembretes_horarios ?? {}} opcoes={props.lembretes_opcoes ?? []} />
            <Autorizacoes token={token} itens={props.consentimentos ?? []} extras={props.autorizacoes_extras ?? []} />
          </section>
        </Stack>
      )}
    </Moldura>
  );
}
