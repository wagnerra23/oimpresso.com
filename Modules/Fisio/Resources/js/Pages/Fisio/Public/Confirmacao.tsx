// @memcofre
//   tela: /fisio/consulta/{consulta}
//   module: Fisio
//   stories: US-FISIO-017 (UC-FCF-01..06) · E1-03, E1-06 (UC-FCF-07..08)
//   permissao: pública (sem login, sem PIN) — link assinado de um atendimento, vence no horário da sessão
//
// Página de um toque da mensagem de confirmação da consulta (etapa 04 A6; protótipo
// PacienteAgendaConfirmar.dc.html). Mobile-first, fora do AppShellV2, como o portal do paciente.
// Mostra só clínica, profissional, dia e hora. Abrir não muda nada; responder é POST.
//
// Tema: os tokens do DS (fonte IBM Plex, neutros quentes) só existem sob `.cockpit`, e o
// cockpit.css só entra pelo AppShellV2. Página pública fica fora do shell, então importa o CSS
// e se envolve num `.cockpit` com display:contents — mesmo idioma do PortalContatoLayout (CRM)
// e do TemaDoCockpit (Fluxos). Medido em 2026-11-23: sem isso a página saía em fonte do sistema.
import '../../../../../../../resources/css/cockpit.css';
import { Head, router } from '@inertiajs/react';
import { HeartPulse } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { useTheme } from '@/Hooks/useTheme';

type Resultado = 'confirmado' | 'cancelado' | 'fora_do_prazo' | 'encerrada' | 'remarcado' | 'ocupado';

interface Props {
  clinica: string;
  profissional: string;
  quando: string;
  status: string;
  aberta: boolean;
  prazo_horas: number;
  resultado: Resultado | null;
  acoes: { confirmar: string; nao_vou: string } | null;
  /** E1-06: até três horários para remarcar com um toque (link assinado de cada um). */
  remarcar?: { inicio: string; profissional: string; link: string }[];
  /** E1-03: "Como você está?" antes da consulta, se ainda não respondeu. */
  escalas?: string | null;
}

/** "qua, 16/10 · 10:00" a partir de "2026-10-16 10:00". */
function horario(inicio: string): string {
  const d = new Date(inicio.replace(' ', 'T'));
  return `${d.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '')}, ${d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })} · ${inicio.slice(11, 16)}`;
}

function textoDoResultado(r: Resultado, p: Props): string {
  const quem = p.profissional || p.clinica;
  switch (r) {
    case 'confirmado':
      return `Confirmado! Até ${p.quando}.`;
    case 'cancelado':
      return `Tudo bem, avisamos ${quem}. A sessão de ${p.quando} foi desmarcada.`;
    case 'remarcado':
      return `Remarcado! Nova sessão: ${p.quando}.`;
    case 'ocupado':
      return 'Esse horário acabou de ser ocupado. Escolha outro abaixo.';
    case 'fora_do_prazo':
      return `Faltam menos de ${p.prazo_horas} h para a sessão. Para desmarcar agora, fale com a clínica.`;
    default:
      return 'Esta sessão já não aceita resposta por aqui.';
  }
}

function textoDoStatus(p: Props): string | null {
  if (p.status === 'confirmado') return 'Sessão confirmada.';
  if (p.aberta) return null;
  if (p.status === 'cancelado') return 'Esta sessão foi desmarcada.';
  return 'Esta sessão já não aceita resposta por aqui.';
}

export default function Confirmacao(props: Props) {
  const [enviando, setEnviando] = useState(false);
  const [falha, setFalha] = useState('');
  // "Não vou poder ir" desmarca a sessão: pede um segundo toque antes de enviar.
  const [confirmandoNao, setConfirmandoNao] = useState(false);
  const responder = (url: string) => {
    setEnviando(true);
    setFalha('');
    router.post(url, {}, {
      preserveScroll: true,
      onFinish: () => { setEnviando(false); setConfirmandoNao(false); },
      onNetworkError: () => { setFalha('Sem internet agora: sua resposta não foi enviada. Tente de novo.'); },
      onHttpException: () => { setFalha('Não deu para enviar agora. Tente de novo em instantes.'); },
    });
  };
  const naoVou = (url: string) => (
    confirmandoNao ? (
      <div className="flex flex-col gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3" role="group" aria-label="Confirmar que não vai poder ir">
        <p className="text-sm">A sessão será desmarcada e o horário fica livre para outra pessoa. Confirma?</p>
        <div className="flex flex-wrap gap-2">
          <Button size="lg" variant="destructive" className="min-h-11 flex-1" disabled={enviando} onClick={() => responder(url)} autoFocus>Sim, desmarcar</Button>
          <Button size="lg" variant="ghost" className="min-h-11" disabled={enviando} onClick={() => setConfirmandoNao(false)}>Voltar</Button>
        </div>
      </div>
    ) : (
      <Button size="lg" variant="outline" className="min-h-11" disabled={enviando} onClick={() => setConfirmandoNao(true)}>
        Não vou poder ir
      </Button>
    )
  );
  const status = textoDoStatus(props);
  const { effective } = useTheme();

  return (
    <div className="cockpit" data-theme={effective} style={{ display: 'contents' }}>
    <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Fisio · Confirmar consulta">
      <Head title="Confirmar consulta" />
      <main className="flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-4">
        <div className="flex items-center gap-2 text-sm text-muted-foreground">
          <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground">
            <HeartPulse className="size-4" aria-hidden="true" />
          </span>
          <span className="font-medium">{props.clinica}</span>
        </div>

        <section className="flex flex-col gap-2 rounded-lg border bg-card p-4">
          <h1 className="text-lg font-semibold">Sua sessão</h1>
          <p className="text-base">
            <span className="font-medium">{props.quando}</span>
            {props.profissional && <> com {props.profissional}</>}
          </p>
          {/* Logo depois de responder, a faixa do resultado já diz isso; a linha é para quem volta ao link. */}
          {status && !props.resultado && <p className="text-sm text-muted-foreground">{status}</p>}
        </section>

        {props.resultado && (
          <p role="status" className="rounded-lg border bg-muted p-4 text-sm">
            {textoDoResultado(props.resultado, props)}
          </p>
        )}

        {props.aberta && props.acoes && props.status !== 'confirmado' && (
          <div className="flex flex-col gap-3">
            <Button size="lg" className="min-h-11" disabled={enviando} onClick={() => responder(props.acoes!.confirmar)}>
              Confirmo
            </Button>

            {naoVou(props.acoes.nao_vou)}
          </div>
        )}

        {props.aberta && props.acoes && props.status === 'confirmado' && (
          naoVou(props.acoes.nao_vou)
        )}

        {falha && <p role="alert" className="text-sm text-destructive">{falha}</p>}

        {/* E1-06: remarcar em 1 toque — os horários já aparecem abertos, sem botão intermediário. */}
        {props.aberta && (props.remarcar?.length ?? 0) > 0 && (
          <section className="flex flex-col gap-2" aria-labelledby="remarcar-titulo" data-contract="fisio-confirmacao-remarcar">
            <h2 id="remarcar-titulo" className="text-base font-semibold">Precisa remarcar? Toque num horário</h2>
            {props.remarcar!.map((o) => (
              <Button key={o.link} size="lg" variant="outline" className="min-h-12 justify-between" disabled={enviando} onClick={() => responder(o.link)}>
                <span className="font-medium">{horario(o.inicio)}</span>
                <span className="text-sm text-muted-foreground">{o.profissional}</span>
              </Button>
            ))}
            <p className="text-xs text-muted-foreground">Um toque e está remarcado. A sessão marcada é desmarcada na hora.</p>
          </section>
        )}
        {props.aberta && props.acoes && (props.remarcar?.length ?? 0) === 0 && (
          <p className="rounded-lg border bg-muted p-4 text-sm">
            <span className="font-medium">Precisa remarcar?</span>{' '}
            Para escolher outro horário, abra o link do seu programa de exercícios e vá em <strong>Minhas consultas</strong>.
            Se não tiver o link, responda a mensagem no WhatsApp.
          </p>
        )}

        {props.escalas && props.resultado !== 'cancelado' && (
          <a href={props.escalas} className="flex min-h-12 items-center justify-between gap-3 rounded-lg border border-primary/30 bg-primary/5 p-4" data-contract="fisio-confirmacao-escalas">
            <span className="flex flex-col">
              <span className="text-base font-medium">Como você está?</span>
              <span className="text-sm text-muted-foreground">3 perguntas rápidas para a sua fisio ver antes da sessão.</span>
            </span>
            <span aria-hidden="true" className="text-primary">→</span>
          </a>
        )}

        <p className="text-xs text-muted-foreground">
          Desmarcar com menos de {props.prazo_horas} h segue a política da clínica, sempre confirmada pela profissional.
        </p>
      </main>
    </div>
    </div>
  );
}
