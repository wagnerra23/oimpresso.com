// @memcofre
//   tela: /associacoes/m/{token}
//   module: Associacoes
//   stories: US-ASSOC-005 (UC-AMB-01..06), US-ASSOC-027 (C2: carteirinha digital, laudo da equipe, direitos, documentos)
//   permissao: pública (sem login) — o business viaja assinado no token
//
// Área da associada no app (ADR 0451 D6). Mobile-first, fora do AppShellV2 (a associada não tem
// conta), no visual do portal do paciente do Fisio, que roda no mesmo app. Uma página só; a etapa
// vem do SERVIDOR (PortalAssociadaController): link inválido → PIN → Meus dados + consentimentos.
// Nada aparece antes do PIN: isso é garantido no servidor, não aqui.
import { Head, router } from '@inertiajs/react';
import { Check, Delete, IdCard, ShieldCheck, Users } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/utils';
import AreaDoAssociado, { type AreaDoAssociadoProps } from '../_components/AreaDoAssociado';

interface Consentimento { finalidade: string; vigente: boolean; concedido_em: string | null; revogavel: boolean }

interface Props {
  erro: 'link_invalido' | null;
  etapa: 'pin' | 'dados' | null;
  token: string;
  tentativas_restantes?: number;
  dados?: { nome: string | null; associacao: string | null; situacao: string; entrou_em: string | null };
  consentimentos?: Consentimento[];
  carteirinha?: Carteirinha | null;
  /** ADR 0470 (canvas PortalAssociada): mensalidade lida do Financeiro e a próxima assembleia. */
  mensalidade?: { situacao: 'em_dia' | 'atrasada' | 'sem_mensalidade'; meses: number; proxima: { valor: number; vencimento: string } | null; pagar_url: string | null };
  assembleia?: { id: number; tipo: string; data: string; local: string; pauta: string; confirmada: boolean } | null;
  /** C2 (US-ASSOC-027): carteirinha digital com QR, laudo da equipe, direitos e documentos. */
  area?: AreaDoAssociadoProps;
}

interface Carteirinha {
  etapa: number;
  etapas: { n: number; titulo: string; dica: string; data: string | null }[];
  recado: string | null;
}

const FINALIDADES: Record<string, { titulo: string; texto: string }> = {
  associada: { titulo: 'Fazer parte da associação', texto: 'É o que mantém você como associada. Para sair, fale com a sua associação.' },
  whatsapp: { titulo: 'Receber avisos pelo WhatsApp', texto: 'A associação manda avisos e convites para o seu celular.' },
  dossie_saude: { titulo: 'Mostrar minha saúde à associação', texto: 'A associação vê o seu CID, a dor de 0 a 10 e o laudo para ajudar com a carteirinha e os seus direitos. Sem isso ela vê só presença, etapas e documentos.' },
};

const TRAVADO = 'Acesso travado por 30 minutos depois de 5 tentativas. Se esqueceu o PIN, peça um novo à sua associação.';
const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', 'apagar'] as const;

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function enviar(metodo: 'POST' | 'DELETE', url: string, corpo?: unknown): Promise<{ status: number; json: Record<string, unknown> }> {
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo === undefined ? undefined : JSON.stringify(corpo),
  });
  const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;
  return { status: res.status, json };
}

const dataBr = (iso: string | null | undefined) => (iso ? iso.split('-').reverse().join('/') : '—');

function Moldura({ children }: { children: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-background text-foreground" data-screen-label="Associações · Área da associada">
      <Head title="Minha associação" />
      <main className="flex w-full max-w-md flex-col gap-5 px-4 pt-6 pb-4">
        <div className="flex items-center gap-2 text-sm text-muted-foreground">
          <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground"><Users className="size-4" aria-hidden="true" /></span>
          <span className="font-medium">Uniafibro-SC</span>
        </div>
        {children}
      </main>
    </div>
  );
}

function LinkInvalido() {
  return (
    <div className="flex flex-1 flex-col gap-2" data-contract="assoc-membro-link-invalido">
      <h1 className="text-2xl font-semibold leading-tight">Este link não abre</h1>
      <p className="text-muted-foreground">Ele pode ter vencido ou sido trocado por um novo. Peça um link novo à sua associação.</p>
    </div>
  );
}

function EtapaPin({ token, restantes }: { token: string; restantes: number }) {
  const [pin, setPin] = useState('');
  const [msg, setMsg] = useState<string | null>(restantes === 0 ? TRAVADO : null);
  const [enviando, setEnviando] = useState(false);
  const completo = pin.length === 4;

  const tecla = (t: (typeof TECLAS)[number]) => {
    if (t === 'apagar') return setPin((p) => p.slice(0, -1));
    if (t !== '') setPin((p) => (p.length < 4 ? p + t : p));
  };

  const entrar = async () => {
    if (!completo || enviando) return;
    setEnviando(true);
    const r = await enviar('POST', `/associacoes/m/${token}/pin`, { pin });
    setEnviando(false);
    setPin('');
    if (r.status === 200) return router.reload();
    if (r.status === 423) return setMsg(TRAVADO);
    if (r.status === 422) return setMsg(`PIN incorreto. Restam ${String(r.json.tentativas_restantes ?? 0)} tentativa(s).`);
    router.reload();
  };

  return (
    <form className="flex flex-1 flex-col gap-5" data-contract="assoc-membro-pin" onSubmit={(e) => { e.preventDefault(); void entrar(); }}>
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold leading-tight">Digite seu PIN</h1>
        <p className="text-muted-foreground">São os 4 números que a sua associação mandou junto com este link.</p>
      </div>

      <div className="flex justify-center gap-3 py-1" role="status" aria-label={`${pin.length} de 4 números digitados`}>
        {[0, 1, 2, 3].map((i) => (
          <span key={i} className={cn('size-4 rounded-full border-2 border-primary', i < pin.length ? 'bg-primary' : 'bg-transparent')} />
        ))}
      </div>

      <Label htmlFor="assoc-pin" className="sr-only">PIN</Label>
      <input
        id="assoc-pin"
        inputMode="numeric"
        autoComplete="one-time-code"
        maxLength={4}
        value={pin}
        onChange={(e) => setPin(e.target.value.replace(/\D/g, '').slice(0, 4))}
        className="sr-only"
        aria-describedby="assoc-pin-msg"
      />
      <div className="grid grid-cols-3 gap-2.5">
        {TECLAS.map((t, i) => (
          t === ''
            ? <span key={i} />
            : (
              <button
                key={i}
                type="button"
                onClick={() => tecla(t)}
                aria-label={t === 'apagar' ? 'Apagar' : `Número ${t}`}
                className="flex h-14 items-center justify-center rounded-lg border bg-card text-xl font-semibold active:bg-muted"
              >
                {t === 'apagar' ? <Delete className="size-5" aria-hidden="true" /> : t}
              </button>
            )
        ))}
      </div>

      <p id="assoc-pin-msg" className="min-h-5 text-sm text-destructive" role="alert">{msg}</p>
      <Button type="submit" size="lg" className="h-12 w-full text-base" disabled={!completo || enviando}>Entrar</Button>
    </form>
  );
}

function MeusDados({ token, dados, iniciais }: { token: string; dados: NonNullable<Props['dados']>; iniciais: Consentimento[] }) {
  const [consentimentos, setConsentimentos] = useState(iniciais);
  const [msg, setMsg] = useState<string | null>(null);
  const [revogando, setRevogando] = useState<string | null>(null);

  const revogar = async (finalidade: string) => {
    setRevogando(finalidade);
    const r = await enviar('DELETE', `/associacoes/m/${token}/consentimentos/${finalidade}`);
    setRevogando(null);
    if (r.status === 200) {
      setConsentimentos(r.json.consentimentos as Consentimento[]);
      return setMsg('Autorização retirada.');
    }
    if (r.status === 403 || r.status === 404) return router.reload();
    setMsg('Não foi possível retirar agora. Tente de novo.');
  };

  const autorizar = async (finalidade: string) => {
    setRevogando(finalidade);
    const r = await enviar('POST', `/associacoes/m/${token}/consentimentos/${finalidade}`);
    setRevogando(null);
    if (r.status === 200) {
      setConsentimentos(r.json.consentimentos as Consentimento[]);
      return setMsg('Autorização dada. Você pode retirar quando quiser.');
    }
    if (r.status === 403 || r.status === 404) return router.reload();
    setMsg('Não foi possível autorizar agora. Tente de novo.');
  };

  return (
    <div className="flex flex-1 flex-col gap-5" data-contract="assoc-membro-dados">
      <section className="flex flex-col gap-3">
        <h1 className="text-2xl font-semibold leading-tight">Meus dados</h1>
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-lg border bg-card p-4 text-sm">
          <dt className="text-muted-foreground">Nome</dt><dd className="font-medium">{dados.nome ?? '—'}</dd>
          <dt className="text-muted-foreground">Associação</dt><dd className="font-medium">{dados.associacao ?? '—'}</dd>
          <dt className="text-muted-foreground">Situação</dt><dd className="font-medium">{dados.situacao === 'ativa' ? 'Ativa' : 'Desligada'}</dd>
          <dt className="text-muted-foreground">Associada desde</dt><dd className="font-medium">{dataBr(dados.entrou_em)}</dd>
        </dl>
        <p className="text-sm text-muted-foreground">Algum dado errado? Fale com a sua associação.</p>
      </section>

      <section className="flex flex-col gap-3" aria-labelledby="assoc-autorizacoes">
        <h2 id="assoc-autorizacoes" className="flex items-center gap-2 text-lg font-semibold"><ShieldCheck className="size-5" aria-hidden="true" />Minhas autorizações</h2>
        <ul className="flex flex-col gap-2.5">
          {consentimentos.map((c) => {
            const f = FINALIDADES[c.finalidade] ?? { titulo: c.finalidade, texto: '' };
            return (
              <li key={c.finalidade} className="flex flex-col gap-2 rounded-lg border bg-card p-4" data-finalidade={c.finalidade}>
                <div className="flex items-start justify-between gap-3">
                  <span className="font-medium">{f.titulo}</span>
                  <span className={cn('shrink-0 text-sm', c.vigente ? 'text-foreground' : 'text-muted-foreground')}>
                    {c.vigente ? `Autorizado em ${dataBr(c.concedido_em)}` : 'Não autorizado'}
                  </span>
                </div>
                {f.texto && <p className="text-sm text-muted-foreground">{f.texto}</p>}
                {c.vigente && c.revogavel && (
                  <Button type="button" variant="outline" className="h-11 self-start" disabled={revogando !== null} onClick={() => void revogar(c.finalidade)}>
                    Retirar autorização
                  </Button>
                )}
                {!c.vigente && c.revogavel && (
                  <Button type="button" className="h-11 self-start" disabled={revogando !== null} onClick={() => void autorizar(c.finalidade)}>
                    Autorizar
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
        <p className="min-h-5 text-sm" role="status">{msg}</p>
      </section>
    </div>
  );
}

/** Pedido da carteirinha em 6 etapas (US-ASSOC-019) — prévia aprovada com nota acima de 9,75. */
function MinhaCarteirinha({ c }: { c: Carteirinha }) {
  const feitas = c.etapa === 6 ? 6 : c.etapa - 1;
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-carteirinha" data-contract="assoc-membro-carteirinha">
      <h2 id="assoc-carteirinha" className="flex items-center gap-2 text-lg font-semibold"><IdCard className="size-5" aria-hidden="true" />Minha carteirinha</h2>
      <div className="rounded-lg border bg-card p-4">
        <div className="mb-3 flex items-center justify-between">
          <b className="text-[0.95rem]">Etapa {c.etapa} de 6</b>
          <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', c.etapa === 6 ? 'bg-success/15 text-success' : 'bg-primary/10 text-primary')}>
            {c.etapa === 6 ? 'Concluído' : 'Em andamento'}
          </span>
        </div>
        <div className="mb-4 h-1.5 overflow-hidden rounded-full bg-primary/10" role="progressbar" aria-valuemin={0} aria-valuemax={6} aria-valuenow={feitas} aria-label="Andamento do pedido">
          <i className="block h-full rounded-full bg-gradient-to-r from-primary to-primary/70" style={{ width: `${(feitas / 6) * 100}%` }} />
        </div>
        <ol className="flex flex-col">
          {c.etapas.map((e, i) => {
            const feita = e.n < c.etapa || c.etapa === 6;
            const agora = e.n === c.etapa && c.etapa < 6;
            const ultima = i === c.etapas.length - 1;
            return (
              <li key={e.n} className={cn('relative grid grid-cols-[28px_1fr] gap-3', !ultima && 'pb-4')}>
                {!ultima && <span aria-hidden="true" className={cn('absolute bottom-0 left-[13px] top-7 w-0.5', feita ? 'bg-success' : 'bg-border')} />}
                <span className={cn('grid size-7 place-items-center rounded-full border-2 text-xs font-bold',
                  feita && 'border-success bg-success text-white',
                  agora && 'border-primary text-primary ring-4 ring-primary/15',
                  !feita && !agora && 'border-border bg-card text-muted-foreground')}>
                  {feita ? <Check className="size-3.5" aria-hidden="true" /> : e.n}
                </span>
                <div>
                  <div className={cn('flex min-h-7 flex-wrap items-center gap-2 text-[0.95rem]', feita || agora ? 'font-semibold' : 'font-medium text-muted-foreground')}>
                    {e.titulo}
                    {agora && <span className="rounded-md bg-primary px-1.5 py-px text-[0.65rem] font-bold uppercase tracking-wide text-primary-foreground">agora</span>}
                  </div>
                  <p className={cn('mt-0.5 text-[0.8125rem] leading-snug', agora ? 'text-foreground' : 'text-muted-foreground')}>
                    {feita && e.data ? dataBr(e.data) : e.dica}
                  </p>
                </div>
              </li>
            );
          })}
        </ol>
        {c.recado && <p className="mt-4 rounded-lg bg-muted/60 p-3 text-[0.8125rem] text-muted-foreground">Recado da associação: {c.recado}</p>}
      </div>
    </section>
  );
}

const moedaBr = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

/** Mensalidade (canvas PortalAssociada). A 2ª via/PIX só aparece quando o Financeiro der um link. */
/** Bloco vazio do portal (US-ASSOC-032 · canvas AssocVazios): diz por que está vazio e o que acontece depois. */
function BlocoVazio({ id, titulo, texto, contrato }: { id: string; titulo: string; texto: string; contrato: string }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby={id} data-contract={contrato}>
      <h2 id={id} className="text-lg font-semibold">{titulo}</h2>
      <div className="rounded-lg border border-dashed bg-card p-4">
        <p className="text-[0.8125rem] text-muted-foreground">{texto}</p>
      </div>
    </section>
  );
}

function MinhaMensalidade({ m }: { m: NonNullable<Props['mensalidade']> }) {
  if (m.situacao === 'sem_mensalidade') {
    return <BlocoVazio id="assoc-mensalidade" titulo="Minha mensalidade" contrato="assoc-membro-mensalidade-vazia" texto="A associação ainda não lançou a sua mensalidade. Quando lançar, o valor e o vencimento aparecem aqui." />;
  }
  const atrasada = m.situacao === 'atrasada';
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-mensalidade" data-contract="assoc-membro-mensalidade">
      <h2 id="assoc-mensalidade" className="text-lg font-semibold">Minha mensalidade</h2>
      <div className={cn('rounded-lg border bg-card p-4', atrasada && 'border-destructive/40')}>
        <p className={cn('text-[0.95rem] font-semibold', atrasada ? 'text-destructive' : 'text-success')}>
          {atrasada ? `Em atraso · ${m.meses} ${m.meses === 1 ? 'mês' : 'meses'}` : 'Em dia'}
        </p>
        {m.proxima && <p className="mt-1 text-[0.8125rem] text-muted-foreground">Próxima: {moedaBr(m.proxima.valor)} · vence em {dataBr(m.proxima.vencimento)}</p>}
        {m.pagar_url
          ? <Button asChild className="mt-3 w-full"><a href={m.pagar_url}>Pagar ou ver a 2ª via</a></Button>
          : <p className="mt-3 text-[0.8125rem] text-muted-foreground">Para a 2ª via, fale com a associação.</p>}
      </div>
    </section>
  );
}

/** Próxima assembleia com "Vou participar" (intenção; a presença é marcada no dia). */
function ProximaAssembleia({ token, a }: { token: string; a: NonNullable<Props['assembleia']> }) {
  const [confirmada, setConfirmada] = useState(a.confirmada);
  const [enviando, setEnviando] = useState(false);
  const d = new Date(a.data);
  const confirmar = async () => {
    setEnviando(true);
    const r = await enviar('POST', `/associacoes/m/${token}/assembleias/${a.id}/confirmar`);
    setEnviando(false);
    if (r.status === 200) setConfirmada(true);
  };
  return (
    <section className="flex flex-col gap-3" aria-labelledby="assoc-assembleia" data-contract="assoc-membro-assembleia">
      <h2 id="assoc-assembleia" className="text-lg font-semibold">Próxima assembleia</h2>
      <div className="rounded-lg border bg-card p-4">
        <p className="text-[0.95rem] font-semibold">{a.tipo === 'extraordinaria' ? 'Assembleia extraordinária' : 'Assembleia ordinária'}</p>
        <p className="mt-1 text-[0.8125rem] text-muted-foreground">{d.toLocaleDateString('pt-BR')} às {d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })} · {a.local}</p>
        <p className="mt-2 whitespace-pre-line text-[0.8125rem]">{a.pauta}</p>
        {confirmada
          ? <p className="mt-3 flex items-center gap-2 text-[0.8125rem] font-semibold text-success"><Check className="size-4" aria-hidden="true" /> Você confirmou presença</p>
          : <Button className="mt-3 w-full" disabled={enviando} onClick={confirmar}>Vou participar</Button>}
      </div>
    </section>
  );
}

export default function Membro(props: Props) {
  if (props.erro === 'link_invalido' || props.etapa === null) {
    return <Moldura><LinkInvalido /></Moldura>;
  }
  if (props.etapa === 'pin') {
    return <Moldura><EtapaPin token={props.token} restantes={props.tentativas_restantes ?? 5} /></Moldura>;
  }
  return (
    <Moldura>
      {props.mensalidade && <MinhaMensalidade m={props.mensalidade} />}
      {props.assembleia
        ? <ProximaAssembleia token={props.token} a={props.assembleia} />
        : <BlocoVazio id="assoc-assembleia" titulo="Próxima assembleia" contrato="assoc-membro-assembleia-vazia" texto="Nenhuma assembleia convocada agora. Quando a diretoria convocar, data, local e pauta aparecem aqui, com o botão Vou participar." />}
      {props.area && <AreaDoAssociado area={props.area} />}
      {props.carteirinha && <MinhaCarteirinha c={props.carteirinha} />}
      <MeusDados token={props.token} dados={props.dados as NonNullable<Props['dados']>} iniciais={props.consentimentos ?? []} />
      {/* PR C4 · ADR 0474: convidar o profissional e escolher o que cada um vê. */}
      <a href={`/associacoes/m/${props.token}/profissionais`} className="flex min-h-12 items-center justify-between rounded-lg border bg-card p-4 font-medium" data-contract="assoc-membro-profissionais">
        Meus profissionais <span aria-hidden="true">›</span>
      </a>
    </Moldura>
  );
}
