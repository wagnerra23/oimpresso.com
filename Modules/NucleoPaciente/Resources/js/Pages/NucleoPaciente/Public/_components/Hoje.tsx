// O "Hoje" do app do paciente (US-ASSOC-039 · US-ASSOC-047 · ADR 0488): o diário do dia em até 30 segundos
// (só a dor é obrigatória), perguntas opcionais uma por vez e puláveis sem aviso, "Estou em crise" num
// toque, pendências da associação ABAIXO do diário, a barra de 5 destinos e os lembretes que a pessoa liga.
// Nada aqui conta dias faltando, faz ranking ou cobra: sem sequência punitiva (CASOS-APP-ASSOCIADO §1).
import { BarChart3, Bell, ChevronRight, CircleAlert, Dumbbell, FileText, Home, IdCard, LifeBuoy, Phone } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { cn } from '@/Lib/utils';

export interface Urgencia { rotulo: string; numero: string }

export interface DiaDoDiario {
  data: string;
  dor: number | null;
  crise: boolean;
  respostas: Record<string, string>;
}

export interface Pergunta {
  titulo: string;
  opcoes: Record<string, string>;
}

export interface Pendencia {
  texto: string;
  href: string | null;
}

export interface DestinoDaBarra {
  chave: string;
  rotulo: string;
  href: string | null;
}

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function chamar(metodo: 'POST' | 'PUT', url: string, corpo: unknown): Promise<{ ok: boolean; json: Record<string, unknown> }> {
  try {
    const res = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(corpo),
    });
    const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;
    return { ok: res.ok, json };
  } catch {
    return { ok: false, json: {} };
  }
}

const novaChave = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random()}`);

function ancoraDor(v: number): string {
  if (v === 0) return 'Sem dor';
  if (v <= 3) return 'Leve';
  if (v <= 6) return 'Moderada';
  if (v <= 9) return 'Forte';
  return 'Pior possível';
}

function Opcao({ ativo, onClick, children, rotulo, disabled }: { ativo: boolean; onClick: () => void; children: ReactNode; rotulo?: string; disabled?: boolean }) {
  return (
    <button
      type="button"
      aria-pressed={ativo}
      aria-label={rotulo}
      disabled={disabled}
      onClick={onClick}
      className={cn(
        'min-h-12 min-w-12 rounded-lg border px-3 text-base font-semibold outline-none transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60',
        ativo ? 'border-foreground bg-foreground text-background' : 'border-border bg-card text-foreground',
      )}
    >
      {children}
    </button>
  );
}

/** Perguntas opcionais, uma por vez. Pular só avança: não grava nada, não deixa aviso nem marca. */
function MaisPerguntas({ base, perguntas, respostas, onDia }: { base: string; perguntas: Record<string, Pergunta>; respostas: Record<string, string>; onDia: (d: DiaDoDiario) => void }) {
  const chaves = Object.keys(perguntas);
  const [i, setI] = useState(() => {
    const primeira = chaves.findIndex((k) => !respostas[k]);
    return primeira === -1 ? chaves.length : primeira;
  });
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  if (i >= chaves.length) {
    return <p className="text-base text-muted-foreground" data-contract="np-app-diario-mais-fim">Pronto. Obrigada por contar.</p>;
  }
  const chave = chaves[i] as string;
  const p = perguntas[chave] as Pergunta;

  const responder = async (opcao: string) => {
    setSalvando(true);
    setErro(null);
    const r = await chamar('POST', `${base}/diario/respostas`, { pergunta: chave, resposta: opcao });
    setSalvando(false);
    if (!r.ok) return setErro('Não deu para salvar agora. Você pode tentar de novo ou pular.');
    onDia(r.json.dia as DiaDoDiario);
    setI(i + 1);
  };

  return (
    <Stack gap={3} asChild>
      <fieldset data-contract="np-app-diario-pergunta" data-pergunta={chave}>
        <legend className="text-base font-semibold">{p.titulo}</legend>
        <Inline gap={2} wrap>
          {Object.entries(p.opcoes).map(([k, rotulo]) => (
            <Opcao key={k} ativo={respostas[chave] === k} disabled={salvando} onClick={() => void responder(k)}>{rotulo}</Opcao>
          ))}
        </Inline>
        {erro && <p className="text-base text-destructive" role="alert">{erro}</p>}
        <Button type="button" variant="ghost" className="h-12 self-start text-base" onClick={() => setI(i + 1)} data-contract="np-app-diario-pular">
          Pular
        </Button>
      </fieldset>
    </Stack>
  );
}

/** Dia de crise: só o essencial. Caminho de urgência fixo, sem diagnóstico (UC-AACRISE-02). */
function DiaDeCrise({ urgencia }: { urgencia: Urgencia[] }) {
  return (
    <Stack gap={3} className="rounded-lg border border-border bg-card p-4" data-contract="np-app-diario-crise">
      <Inline gap={2}>
        <LifeBuoy className="size-5 text-primary" aria-hidden="true" />
        <h3 className="text-lg font-semibold">Hoje é dia de crise</h3>
      </Inline>
      <p className="text-base">Seu dia ficou marcado. Hoje, faça só o que der: descanse e siga o que a sua equipe combinou com você.</p>
      {urgencia.length > 0 && (
        <Stack gap={2}>
          <p className="text-base text-muted-foreground">Se precisar de ajuda agora:</p>
          {urgencia.map((u) => (
            <Inline key={u.numero} gap={2} asChild className="min-h-12 rounded-lg border border-border px-4 text-base font-semibold">
              <a href={`tel:${u.numero}`}><Phone className="size-5" aria-hidden="true" />{u.rotulo} · {u.numero}</a>
            </Inline>
          ))}
        </Stack>
      )}
    </Stack>
  );
}

/**
 * O diário do dia. Tocar na dor já registra (sem botão "Enviar"); tocar em outra troca o registro de hoje.
 * "Estou em crise" marca o dia num toque.
 */
export function DiarioDoDia({ token, hoje, perguntas, urgencia, onCrise }: { token: string; hoje: DiaDoDiario | null; perguntas: Record<string, Pergunta>; urgencia: Urgencia[]; onCrise: () => void }) {
  const base = `/paciente/${token}`;
  const [dia, setDia] = useState<DiaDoDiario | null>(hoje);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [mais, setMais] = useState(false);
  const [urg, setUrg] = useState<Urgencia[]>(urgencia);

  const marcarDor = async (dor: number) => {
    setSalvando(true);
    setErro(null);
    const r = await chamar('POST', `${base}/diario`, { dor, chave: novaChave() });
    setSalvando(false);
    if (!r.ok) return setErro('Não deu para salvar agora. Confira a internet e toque de novo.');
    setDia(r.json.dia as DiaDoDiario);
  };

  const crise = async () => {
    setSalvando(true);
    setErro(null);
    const r = await chamar('POST', `${base}/diario/crise`, {});
    setSalvando(false);
    if (!r.ok) return setErro('Não deu para marcar agora. Toque de novo.');
    setDia(r.json.dia as DiaDoDiario);
    if (Array.isArray(r.json.urgencia)) setUrg(r.json.urgencia as Urgencia[]);
    onCrise();
  };

  return (
    <Stack gap={4} asChild>
      <section aria-labelledby="np-app-diario" data-contract="np-app-diario">
        <h2 id="np-app-diario" className="text-lg font-semibold">Como está a dor hoje?</h2>
        {dia?.crise ? (
          <DiaDeCrise urgencia={urg} />
        ) : (
          <Button type="button" variant="outline" className="h-12 self-start text-base" disabled={salvando} onClick={() => void crise()} data-contract="np-app-diario-crise-botao">
            <CircleAlert className="size-5" aria-hidden="true" />Estou em crise
          </Button>
        )}
        <div role="group" aria-label="Dor de 0 a 10" data-contract="np-app-diario-dor">
          <Inline gap={2} wrap>
            {Array.from({ length: 11 }, (_, n) => (
              <Opcao key={n} ativo={dia?.dor === n} disabled={salvando} rotulo={`Dor ${n}: ${ancoraDor(n)}`} onClick={() => void marcarDor(n)}>{n}</Opcao>
            ))}
          </Inline>
        </div>
        {erro && <p className="text-base text-destructive" role="alert">{erro}</p>}
        <p className="min-h-6 text-base font-medium text-success-fg" role="status" data-contract="np-app-diario-salvo">
          {dia && dia.dor !== null ? `Registrado: dor ${dia.dor} (${ancoraDor(dia.dor)}). Pode trocar quando quiser.` : ''}
        </p>
        {dia && !dia.crise && Object.keys(perguntas).length > 0 && (
          mais
            ? <MaisPerguntas base={base} perguntas={perguntas} respostas={dia.respostas ?? {}} onDia={setDia} />
            : (
              <Button type="button" variant="ghost" className="h-12 self-start text-base" onClick={() => setMais(true)} data-contract="np-app-diario-mais">
                Responder mais (opcional)
              </Button>
            )
        )}
      </section>
    </Stack>
  );
}

/** Pendências dos cartões (mensalidade, documento), sempre ABAIXO do diário (UC-AAHOJE-06). */
export function Pendencias({ itens }: { itens: Pendencia[] }) {
  if (itens.length === 0) return null;
  return (
    <Stack gap={2} asChild>
      <section aria-label="Avisos da sua associação" className="rounded-lg border border-border bg-card p-4" data-contract="np-app-pendencias">
        {itens.map((p) => (
          p.href
            ? (
              <a key={p.texto} href={p.href} className="flex min-h-11 items-center justify-between gap-3 text-base font-medium text-warning-fg underline-offset-4 hover:underline">
                <span>{p.texto}</span><ChevronRight className="size-5 shrink-0" aria-hidden="true" />
              </a>
            )
            : <p key={p.texto} className="text-base font-medium text-warning-fg">{p.texto}</p>
        ))}
      </section>
    </Stack>
  );
}

const ICONES: Record<string, typeof Home> = { hoje: Home, exercicios: Dumbbell, documentos: FileText, relatorio: BarChart3, carteira: IdCard };

/**
 * Barra inferior do associado (UC-AABARRA-01): 5 destinos, a MESMA em todas as abas (fluxo único, 2026-12-05).
 * `ativo` marca a aba da tela; sem tela ainda = "em breve", sem link.
 */
export function BarraDoApp({ destinos, ativo = 'hoje' }: { destinos: DestinoDaBarra[]; ativo?: string | null }) {
  return (
    <nav aria-label="Seções do app" className="fixed inset-x-0 bottom-0 z-20 border-t border-border/60 bg-card pb-[env(safe-area-inset-bottom)]" data-contract="np-app-barra">
      <Inline gap={0} asChild className="mx-auto max-w-md">
        <ul lang="pt-BR">
          {destinos.map(({ chave, rotulo, href }) => {
            const Icone = ICONES[chave] ?? Home;
            const atual = chave === ativo;
            const corpo = (
              <Stack gap={0} align="center" justify="center" className="min-h-16 px-0 text-center text-base leading-tight tracking-tight">
                <Icone className="size-5" aria-hidden="true" />
                <span className="max-w-full hyphens-auto [overflow-wrap:anywhere]">{rotulo}</span>
                {!href && <span className="text-sm text-muted-foreground">em breve</span>}
              </Stack>
            );
            return (
              // Largura pelo rótulo (flex-auto): "Documentos" a 16 px não cabe em 1/5 de 390 px; os 5 juntos cabem.
              <li key={chave} className="min-w-11 flex-auto">
                {href
                  ? <a href={href} aria-current={atual ? 'page' : undefined} className={atual ? 'font-semibold text-primary' : 'text-muted-foreground'}>{corpo}</a>
                  : <span aria-disabled="true" className="text-muted-foreground/70">{corpo}</span>}
              </li>
            );
          })}
        </ul>
      </Inline>
    </nav>
  );
}

const NOME_DO_LEMBRETE: Record<string, { titulo: string; detalhe: string }> = {
  diario: { titulo: 'Lembrete do diário', detalhe: 'Uma mensagem no WhatsApp no horário que você escolher, só se ainda não marcou o dia.' },
  remedio: { titulo: 'Lembrete do remédio', detalhe: 'Diz só "hora do remédio que você marcou", sem nome nem dose.' },
};

/** Lembretes que a pessoa liga (UC-AACONTA-02/03) e o horário de cada um (UC-AACONTA-04). Desligar vale na hora. */
export function Lembretes({ token, situacao, horarios = {}, opcoes = [] }: {
  token: string;
  situacao: Record<string, boolean>;
  horarios?: Record<string, string>;
  opcoes?: string[];
}) {
  const [estado, setEstado] = useState(situacao);
  const [horas, setHoras] = useState(horarios);
  const [salvando, setSalvando] = useState<string | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);

  const mudar = async (tipo: string, ligado: boolean, horario?: string) => {
    setSalvando(tipo);
    setAviso(null);
    const r = await chamar('PUT', `/paciente/${token}/lembretes/${tipo}`, horario ? { ligado, horario } : { ligado });
    setSalvando(null);
    if (!r.ok) return setAviso('Não deu para salvar agora. Tente de novo.');
    setEstado(r.json.lembretes as Record<string, boolean>);
    if (r.json.horarios) setHoras(r.json.horarios as Record<string, string>);
    const titulo = NOME_DO_LEMBRETE[tipo]?.titulo ?? tipo;
    setAviso(horario ? `Pronto: "${titulo}" às ${horario}.` : `Pronto: "${titulo}" ${ligado ? 'ligado' : 'desligado'}.`);
  };

  return (
    <Stack gap={2} asChild>
      <section aria-labelledby="np-app-lembretes" data-contract="np-app-lembretes">
        <Inline gap={2} asChild>
          <h2 id="np-app-lembretes" className="text-base font-semibold"><Bell className="size-4 text-primary" aria-hidden="true" />Lembretes</h2>
        </Inline>
        {Object.entries(estado).map(([tipo, ligado]) => {
          const nome = NOME_DO_LEMBRETE[tipo] ?? { titulo: tipo, detalhe: '' };
          return (
            <Inline key={tipo} gap={3} align="start" wrap className="rounded-lg border border-border bg-card p-3">
              <Label variant="shadcn" htmlFor={`np-lembrete-${tipo}`} className="flex-1 flex-col items-start gap-0.5 text-base font-normal leading-snug">
                <span className="font-semibold">{nome.titulo}</span>
                <span className="text-base text-muted-foreground">{nome.detalhe}</span>
              </Label>
              <Switch id={`np-lembrete-${tipo}`} checked={ligado} disabled={salvando !== null} onCheckedChange={(v) => void mudar(tipo, v)} className="mt-1" />
              {ligado && opcoes.length > 0 && (
                <div className="basis-full" data-contract={`np-app-lembrete-horario-${tipo}`}>
                  <Label variant="shadcn" htmlFor={`np-lembrete-horario-${tipo}`} className="text-base font-normal">Horário</Label>
                  <Select value={horas[tipo] ?? ''} disabled={salvando !== null} onValueChange={(v) => void mudar(tipo, true, v)}>
                    <SelectTrigger id={`np-lembrete-horario-${tipo}`} className="mt-1 h-11 w-full text-base"><SelectValue placeholder="Escolha o horário" /></SelectTrigger>
                    <SelectContent>
                      {opcoes.filter(Boolean).map((h) => <SelectItem key={h} value={h} className="text-base">{h}</SelectItem>)}
                    </SelectContent>
                  </Select>
                </div>
              )}
            </Inline>
          );
        })}
        <p className="min-h-6 text-base font-medium" role="status">{aviso}</p>
      </section>
    </Stack>
  );
}
