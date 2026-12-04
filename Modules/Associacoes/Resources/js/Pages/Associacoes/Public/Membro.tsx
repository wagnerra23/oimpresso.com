// @memcofre
//   tela: /associacoes/m/{token}
//   module: Associacoes
//   stories: US-ASSOC-005 (UC-AMB-01..06), US-ASSOC-027 (C2: carteirinha digital, laudo da equipe, direitos, documentos),
//            PR U2 (U2-03, U2-06, U2-07: barra inferior Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha)
//   permissao: pública (sem login) — o business viaja assinado no token
//
// Área da associada no app (ADR 0451 D6). Mobile-first, fora do AppShellV2 (a associada não tem
// conta), no visual do portal do paciente do Fisio, que roda no mesmo app. Uma página só; a etapa
// vem do SERVIDOR (PortalAssociadaController): link inválido → PIN → Meus dados + consentimentos.
// Nada aparece antes do PIN: isso é garantido no servidor, não aqui.
//
// PR U2 (padrão "Navegação e usabilidade para todos"): quem abre tem fibromialgia — dor, cansaço,
// névoa mental. Depois do PIN o app começa pelo "Hoje" (o que fazer agora) e tem a barra inferior com
// 5 destinos: Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha. A carteirinha fica a 1
// toque e a etapa do laudo a 1 toque (U2-03: no máximo 2). O avatar leva à "Minha conta" (dados,
// autorizações, meus profissionais). Letra de 16 px para cima e alvos de 44 px em tudo.
import { Head, router } from '@inertiajs/react';
import { BookOpen, Check, ChevronLeft, ChevronRight, ClipboardList, Delete, FileText, Home, IdCard, Landmark, ShieldCheck, Users } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/utils';
import { CarteirinhaNoCelular, GuiaDeDireitos, LaudoEquipe, MeusDocumentos, type AreaDoAssociadoProps } from '../_components/AreaDoAssociado';

interface Consentimento { finalidade: string; vigente: boolean; concedido_em: string | null; revogavel: boolean }

interface Props {
  erro: 'link_invalido' | null;
  etapa: 'pin' | 'dados' | null;
  token: string;
  tentativas_restantes?: number;
  /** "Lembrar este aparelho por N dias" (UC-AMB-20): o mesmo prazo do app do paciente. */
  lembrar_dias?: number;
  dados?: { nome: string | null; associacao: string | null; situacao: string; entrou_em: string | null };
  consentimentos?: Consentimento[];
  carteirinha?: Carteirinha | null;
  /** ADR 0470 (canvas PortalAssociada): mensalidade lida do Financeiro e a próxima assembleia. */
  mensalidade?: { situacao: 'em_dia' | 'atrasada' | 'sem_mensalidade'; meses: number; proxima: { valor: number; vencimento: string } | null; pagar_url: string | null };
  assembleia?: { id: number; tipo: string; data: string; local: string; pauta: string; confirmada: boolean } | null;
  /** C2 (US-ASSOC-027): carteirinha digital com QR, laudo da equipe, direitos e documentos. */
  area?: AreaDoAssociadoProps;
  /** ADR 0488: entrou pelo app do paciente? Caminho de volta ao início dele. */
  inicio_url?: string | null;
}

interface Carteirinha {
  etapa: number;
  etapas: { n: number; titulo: string; dica: string; data: string | null }[];
  recado: string | null;
}

const FINALIDADES: Record<string, { titulo: string; texto: string }> = {
  associada: { titulo: 'Fazer parte da associação', texto: 'É o que mantém você como associada. Para sair, fale com a sua associação.' },
  whatsapp: { titulo: 'Receber avisos pelo WhatsApp', texto: 'A associação manda avisos e convites para o seu celular.' },
  dossie_saude: { titulo: 'Mostrar minha saúde à associação', texto: 'A associação vê o seu CID (o código da sua doença), a sua dor de 0 a 10 e o seu laudo. Ela usa isso para ajudar com a carteirinha e os seus direitos. Sem esta autorização, ela vê só presença, etapas e documentos.' },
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

function Moldura({ children, associacao, avatar, barra }: { children: ReactNode; associacao?: string | null; avatar?: ReactNode; barra?: ReactNode }) {
  return (
    <div className="flex min-h-dvh justify-center bg-muted/40 text-foreground" data-screen-label="Associações · Área da associada">
      <Head title="Minha associação" />
      <main className={cn('flex w-full max-w-md flex-col gap-5 px-4', barra ? 'pb-28' : 'pb-4')}>
        {/* Faixa do topo no padrão premium do protótipo (PortalAssociada.dc.html): gradiente do token primário. */}
        <div className="-mx-4 flex items-center justify-between gap-2 rounded-b-lg bg-gradient-to-br from-primary to-primary/80 px-5 pb-5 pt-6 text-base text-primary-foreground shadow-lg shadow-primary/20">
          <span className="flex min-w-0 items-center gap-2">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-foreground/15"><Users className="size-4" aria-hidden="true" /></span>
            <span className="truncate font-semibold">{associacao || 'Minha associação'}</span>
          </span>
          {avatar}
        </div>
        {children}
      </main>
      {barra}
    </div>
  );
}

/** As 5 paradas da barra inferior (U2-03), na ordem do padrão. Cada uma é uma seção da página. */
const DESTINOS = [
  { id: 'hoje', rotulo: 'Hoje', icone: Home },
  { id: 'laudo', rotulo: 'Meu laudo', icone: ClipboardList },
  { id: 'direitos', rotulo: 'Meus direitos', icone: BookOpen },
  { id: 'documentos', rotulo: 'Documentos', icone: FileText },
  { id: 'carteirinha', rotulo: 'Carteirinha', icone: IdCard },
] as const;
type Destino = (typeof DESTINOS)[number]['id'] | 'conta';

const ir = (id: Destino) => {
  const alvo = document.getElementById(`secao-${id}`);
  if (!alvo) return;
  alvo.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  alvo.focus({ preventScroll: true });
  history.replaceState(null, '', `#${id}`);
};

/** Barra inferior do app: 5 destinos, 1 toque cada; o que está na tela fica marcado. */
function BarraInferior({ ativo }: { ativo: Destino }) {
  return (
    <nav aria-label="Seções do app" className="fixed inset-x-0 bottom-0 z-20 border-t border-border/60 bg-card pb-[env(safe-area-inset-bottom)]" data-contract="assoc-membro-barra">
      {/* 5 colunas num celular de 360 px: "Documentos" e "Carteirinha" a 16 px não cabem numa linha — quebram
          com hífen (pt-BR) em vez de invadir a coluna do lado (grade U2-08). */}
      <ul lang="pt-BR" className="mx-auto grid max-w-md grid-cols-5">
        {DESTINOS.map(({ id, rotulo, icone: Icone }) => (
          <li key={id} className="min-w-0">
            <a
              href={`#${id}`}
              onClick={(e) => { e.preventDefault(); ir(id); }}
              aria-current={ativo === id ? 'location' : undefined}
              className={cn('flex min-h-16 flex-col items-center justify-center gap-0.5 px-1 text-center text-base leading-tight', ativo === id ? 'font-semibold text-primary' : 'text-muted-foreground')}
            >
              <span className={cn('flex h-7 w-12 items-center justify-center rounded-full', ativo === id && 'bg-primary/10')}><Icone className="size-5" aria-hidden="true" /></span>
              <span className="max-w-full hyphens-auto [overflow-wrap:anywhere]">{rotulo}</span>
            </a>
          </li>
        ))}
      </ul>
    </nav>
  );
}

/** Seção-destino da barra: rola até aqui e recebe o foco (leitor de tela anuncia o título). */
function Secao({ id, titulo, children }: { id: Destino; titulo: string; children: ReactNode }) {
  return (
    <section id={`secao-${id}`} tabIndex={-1} aria-label={titulo} className="flex scroll-mt-4 flex-col gap-5 outline-none" data-secao={id}>
      {children}
    </section>
  );
}

/** "Hoje": o que fazer agora (princípio 1). Cada pendência tem o botão que leva até ela. */
function OQueFazerAgora({ props }: { props: Props }) {
  const itens: { texto: string; detalhe?: string; destino: Destino; botao: string }[] = [];
  const c = props.carteirinha;
  if (c && c.etapa < 6) {
    const agora = c.etapas.find((e) => e.n === c.etapa);
    itens.push({ texto: 'Seu laudo e carteirinha estão andando', detalhe: agora ? `Agora: ${agora.titulo} (passo ${c.etapa} de 6).` : undefined, destino: 'laudo', botao: 'Ver o andamento' });
  }
  const faltam = (props.area?.documentos ?? []).filter((d) => !d.entregue).length;
  if (faltam > 0) itens.push({ texto: faltam === 1 ? 'Falta entregar 1 documento' : `Faltam entregar ${faltam} documentos`, destino: 'documentos', botao: 'Ver quais' });
  const nome = (props.dados?.nome ?? '').split(' ')[0];
  return (
    <section aria-labelledby="assoc-hoje" className="flex flex-col gap-3" data-contract="assoc-membro-hoje">
      <h1 id="assoc-hoje" className="text-2xl font-semibold leading-tight">{nome ? `Olá, ${nome}` : 'Olá'}</h1>
      {itens.length === 0 ? (
        <p className="rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base">Tudo em dia por aqui. Quando a associação precisar de algo, aparece neste lugar.</p>
      ) : (
        <ul className="flex flex-col gap-2.5" aria-label="O que fazer agora">
          {itens.map((i) => (
            <li key={i.texto} className="rounded-lg bg-card p-5 shadow-md shadow-primary/5">
              <p className="text-base font-semibold">{i.texto}</p>
              {i.detalhe && <p className="mt-1 text-base text-muted-foreground">{i.detalhe}</p>}
              <Button type="button" variant="outline" className="mt-3 h-11 text-base" onClick={() => ir(i.destino)}>{i.botao} <ChevronRight className="size-4" aria-hidden="true" /></Button>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/** Qual seção está na tela agora — para marcar a barra (o mais perto do topo). */
function useSecaoNaTela(): Destino {
  const [ativo, setAtivo] = useState<Destino>('hoje');
  useEffect(() => {
    const secoes = Array.from(document.querySelectorAll<HTMLElement>('[data-secao]'));
    if (secoes.length === 0 || typeof IntersectionObserver === 'undefined') return;
    const obs = new IntersectionObserver((entradas) => {
      const visiveis = entradas.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
      if (visiveis[0]) setAtivo((visiveis[0].target as HTMLElement).dataset.secao as Destino);
    }, { rootMargin: '0px 0px -60% 0px' });
    secoes.forEach((s) => obs.observe(s));
    const hash = window.location.hash.replace('#', '') as Destino;
    if (hash && document.getElementById(`secao-${hash}`)) ir(hash);
    return () => obs.disconnect();
  }, []);
  return ativo;
}

function LinkInvalido() {
  return (
    <div className="flex flex-1 flex-col gap-2" data-contract="assoc-membro-link-invalido">
      <h1 className="text-2xl font-semibold leading-tight">Este link não abre</h1>
      <p className="text-muted-foreground">Ele pode ter vencido ou sido trocado por um novo. Peça um link novo à sua associação.</p>
    </div>
  );
}

function EtapaPin({ token, restantes, lembrarDias }: { token: string; restantes: number; lembrarDias: number }) {
  const [pin, setPin] = useState('');
  // Marcado de fábrica, como no app do paciente (AppPacienteEntrada): quem tem névoa mental não
  // deveria precisar do PIN todo dia. O aviso do celular emprestado fica logo abaixo.
  const [lembrar, setLembrar] = useState(true);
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
    const r = await enviar('POST', `/associacoes/m/${token}/pin`, { pin, lembrar });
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
                className="flex h-16 items-center justify-center rounded-lg bg-card text-2xl font-medium shadow-sm active:scale-95 active:bg-muted"
              >
                {t === 'apagar' ? <Delete className="size-5" aria-hidden="true" /> : t}
              </button>
            )
        ))}
      </div>

      {/* A linha inteira é o alvo: o rótulo envolve a caixinha. */}
      <Label variant="shadcn" htmlFor="assoc-lembrar" className="flex min-h-12 cursor-pointer items-start gap-3 rounded-lg bg-card p-4 text-base font-normal leading-snug shadow-sm">
        <Checkbox id="assoc-lembrar" checked={lembrar} onCheckedChange={(v) => setLembrar(v === true)} className="mt-1" />
        <span className="flex flex-col items-start gap-0.5">
          <span className="font-medium">Lembrar este aparelho por {lembrarDias} dias</span>
          <span className="text-muted-foreground">Não marque em celular emprestado ou de outra pessoa.</span>
        </span>
      </Label>

      <p id="assoc-pin-msg" className="min-h-5 text-base text-destructive" role="alert">{msg}</p>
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
        <h2 className="text-xl font-semibold leading-tight">Meus dados</h2>
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base">
          <dt className="text-muted-foreground">Nome</dt><dd className="font-medium">{dados.nome ?? '—'}</dd>
          <dt className="text-muted-foreground">Associação</dt><dd className="font-medium">{dados.associacao ?? '—'}</dd>
          <dt className="text-muted-foreground">Situação</dt><dd className="font-medium">{dados.situacao === 'ativa' ? 'Ativa' : 'Desligada'}</dd>
          <dt className="text-muted-foreground">Associada desde</dt><dd className="font-medium">{dataBr(dados.entrou_em)}</dd>
        </dl>
        <p className="text-base text-muted-foreground">Algum dado errado? Fale com a sua associação.</p>
      </section>

      <section className="flex flex-col gap-3" aria-labelledby="assoc-autorizacoes">
        <h2 id="assoc-autorizacoes" className="flex items-center gap-2 text-lg font-semibold"><ShieldCheck className="size-5" aria-hidden="true" />Minhas autorizações</h2>
        <ul className="flex flex-col gap-2.5">
          {consentimentos.map((c) => {
            const f = FINALIDADES[c.finalidade] ?? { titulo: c.finalidade, texto: '' };
            return (
              <li key={c.finalidade} className="flex flex-col gap-2 rounded-lg bg-card p-5 shadow-md shadow-primary/5" data-finalidade={c.finalidade}>
                <div className="flex items-start justify-between gap-3">
                  <span className="font-medium">{f.titulo}</span>
                  <span className={cn('shrink-0 text-base', c.vigente ? 'text-foreground' : 'text-muted-foreground')}>
                    {c.vigente ? `Autorizado em ${dataBr(c.concedido_em)}` : 'Não autorizado'}
                  </span>
                </div>
                {f.texto && <p className="text-base text-muted-foreground">{f.texto}</p>}
                {c.vigente && c.revogavel && (
                  <Button type="button" variant="outline" className="h-11 self-start text-base" disabled={revogando !== null} onClick={() => void revogar(c.finalidade)}>
                    Retirar autorização
                  </Button>
                )}
                {!c.vigente && c.revogavel && (
                  <Button type="button" className="h-11 self-start text-base" disabled={revogando !== null} onClick={() => void autorizar(c.finalidade)}>
                    Autorizar
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
        <p className="min-h-5 text-base" role="status">{msg}</p>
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
      <div className="rounded-lg bg-card p-5 shadow-md shadow-primary/5">
        <div className="mb-3 flex items-center justify-between">
          <b className="text-base">Etapa {c.etapa} de 6</b>
          <span className={cn('rounded-full px-2.5 py-1 text-base font-semibold', c.etapa === 6 ? 'bg-success/15 text-success-fg' : 'bg-primary text-primary-foreground')}>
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
                <span className={cn('grid size-7 place-items-center rounded-full border-2 text-base font-bold',
                  feita && 'border-success bg-success text-white',
                  agora && 'border-primary text-primary ring-4 ring-primary/15',
                  !feita && !agora && 'border-border bg-card text-muted-foreground')}>
                  {feita ? <Check className="size-3.5" aria-hidden="true" /> : e.n}
                </span>
                <div>
                  <div className={cn('flex min-h-7 flex-wrap items-center gap-2 text-base', feita || agora ? 'font-semibold' : 'font-medium text-muted-foreground')}>
                    {e.titulo}
                    {agora && <span className="rounded-md bg-primary px-2 text-base font-semibold text-primary-foreground">agora</span>}
                  </div>
                  <p className={cn('mt-0.5 text-base leading-snug', agora ? 'text-foreground' : 'text-muted-foreground')}>
                    {feita && e.data ? dataBr(e.data) : e.dica}
                  </p>
                </div>
              </li>
            );
          })}
        </ol>
        {c.recado && <p className="mt-4 rounded-lg bg-muted/60 p-3 text-base text-muted-foreground">Recado da associação: {c.recado}</p>}
      </div>
    </section>
  );
}

const moedaBr = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

/** Mensalidade (canvas PortalAssociada). O boleto/PIX só aparece quando o Financeiro der um link. */
/** Bloco vazio do portal (US-ASSOC-032 · canvas AssocVazios): diz por que está vazio e o que acontece depois. */
function BlocoVazio({ id, titulo, texto, contrato }: { id: string; titulo: string; texto: string; contrato: string }) {
  return (
    <section className="flex flex-col gap-3" aria-labelledby={id} data-contract={contrato}>
      <h2 id={id} className="text-lg font-semibold">{titulo}</h2>
      <div className="rounded-lg border border-dashed bg-card p-4">
        <p className="text-base text-muted-foreground">{texto}</p>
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
      <div className={cn('rounded-lg bg-card p-5 shadow-md shadow-primary/5', atrasada && 'border-destructive/40')}>
        <p className={cn('text-base font-semibold', atrasada ? 'text-destructive' : 'text-success-fg')}>
          {atrasada ? `Em atraso · ${m.meses} ${m.meses === 1 ? 'mês' : 'meses'}` : 'Em dia'}
        </p>
        {m.proxima && <p className="mt-1 text-base text-muted-foreground">Próxima: {moedaBr(m.proxima.valor)} · vence em {dataBr(m.proxima.vencimento)}</p>}
        {m.pagar_url
          ? <Button asChild className="mt-3 h-11 w-full text-base"><a href={m.pagar_url}>Pagar ou ver o boleto</a></Button>
          : <p className="mt-3 text-base text-muted-foreground">Para pegar o boleto, fale com a associação.</p>}
      </div>
    </section>
  );
}

/** Próxima assembleia ("reunião da associação" na tela) com "Vou participar" (intenção; a presença é marcada no dia). */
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
      <h2 id="assoc-assembleia" className="text-lg font-semibold">Próxima reunião da associação</h2>
      <div className="rounded-lg bg-card p-5 shadow-md shadow-primary/5">
        <p className="text-base font-semibold">{a.tipo === 'extraordinaria' ? 'Reunião extra da associação' : 'Reunião da associação'}</p>
        <p className="mt-1 text-base text-muted-foreground">{d.toLocaleDateString('pt-BR')} às {d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })} · {a.local}</p>
        <p className="mt-2 text-base text-muted-foreground">Assuntos da reunião:</p>
        <p className="whitespace-pre-line text-base">{a.pauta}</p>
        {confirmada
          ? <p className="mt-3 flex items-center gap-2 text-base font-semibold text-success-fg"><Check className="size-4" aria-hidden="true" /> Você confirmou presença</p>
          : <Button className="mt-3 h-11 w-full text-base" disabled={enviando} onClick={confirmar}>Vou participar</Button>}
      </div>
    </section>
  );
}

export default function Membro(props: Props) {
  if (props.erro === 'link_invalido' || props.etapa === null) {
    return <Moldura><LinkInvalido /></Moldura>;
  }
  if (props.etapa === 'pin') {
    return <Moldura><EtapaPin token={props.token} restantes={props.tentativas_restantes ?? 5} lembrarDias={props.lembrar_dias ?? 30} /></Moldura>;
  }
  return <AppDoAssociado {...props} />;
}

/** O app depois do PIN (U2-03): Hoje primeiro, barra inferior com os 5 destinos, conta no avatar. */
function AppDoAssociado(props: Props) {
  const ativo = useSecaoNaTela();
  const iniciais = (props.dados?.nome ?? '?').split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase()).join('');
  const area = props.area;
  return (
    <Moldura
      associacao={props.dados?.associacao}
      barra={<BarraInferior ativo={ativo} />}
      avatar={(
        <a href="#conta" onClick={(e) => { e.preventDefault(); ir('conta'); }} aria-label="Minha conta: dados, autorizações e meus profissionais"
          className="flex size-11 shrink-0 items-center justify-center rounded-full border-2 border-primary-foreground/40 bg-primary-foreground/15 text-base font-semibold text-primary-foreground" data-contract="assoc-membro-avatar">
          {iniciais || '?'}
        </a>
      )}
    >
      {props.inicio_url && (
        <a href={props.inicio_url} className="inline-flex min-h-11 items-center gap-1 self-start text-base font-semibold text-primary" data-contract="assoc-membro-voltar-app">
          <ChevronLeft className="size-5" aria-hidden="true" />Voltar ao início
        </a>
      )}
      <Secao id="hoje" titulo="Hoje">
        <OQueFazerAgora props={props} />
        {props.mensalidade && <MinhaMensalidade m={props.mensalidade} />}
        {props.assembleia
          ? <ProximaAssembleia token={props.token} a={props.assembleia} />
          : <BlocoVazio id="assoc-assembleia" titulo="Próxima reunião da associação" contrato="assoc-membro-assembleia-vazia" texto="Nenhuma reunião marcada agora. Quando a diretoria marcar, a data, o local e os assuntos aparecem aqui, com o botão Vou participar." />}
        {/* PR C4 · ADR 0474: convidar o profissional e escolher o que cada um vê. */}
        <a href={`/associacoes/m/${props.token}/profissionais`} className="flex min-h-12 items-center justify-between rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base font-medium" data-contract="assoc-membro-profissionais">
          Meus profissionais <span className="text-muted-foreground">convidar e escolher o que cada um vê ›</span>
        </a>
      </Secao>
      <Secao id="laudo" titulo="Meu laudo">
        {props.carteirinha && <MinhaCarteirinha c={props.carteirinha} />}
        {area?.laudo_equipe && <LaudoEquipe l={area.laudo_equipe} />}
        {!props.carteirinha && !area?.laudo_equipe && (
          <BlocoVazio id="assoc-laudo-vazio" titulo="Meu laudo" contrato="assoc-membro-laudo-vazio" texto="Seu pedido ainda não começou. Quando a associação abrir o pedido do laudo e da carteirinha, cada etapa aparece aqui." />
        )}
      </Secao>
      <Secao id="direitos" titulo="Meus direitos">
        {area && (area.direitos.guia.length > 0 || area.direitos.leis.length > 0)
          ? <GuiaDeDireitos d={area.direitos} />
          : <BlocoVazio id="assoc-direitos-vazio" titulo="Meus direitos" contrato="assoc-membro-direitos-vazio" texto="O guia de direitos da sua cidade ainda não foi publicado. Enquanto isso, pergunte à sua associação." />}
      </Secao>
      <Secao id="documentos" titulo="Documentos">
        {area && area.documentos.length > 0
          ? <MeusDocumentos docs={area.documentos} />
          : <BlocoVazio id="assoc-documentos-vazio" titulo="Meus documentos" contrato="assoc-membro-documentos-vazio" texto="Nenhum documento pedido ainda. Quando a associação pedir um laudo ou exame, ele aparece aqui." />}
      </Secao>
      <Secao id="carteirinha" titulo="Carteirinha">
        {area
          ? <CarteirinhaNoCelular c={area.carteirinha_digital} />
          : <BlocoVazio id="assoc-carteirinha-vazia" titulo="Carteirinha digital" contrato="assoc-membro-carteirinha-vazia" texto="A carteirinha digital aparece aqui assim que a associação confirmar a sua entrada." />}
        {/* US-ASSOC-038 · ADR 0486 D3: quanto tempo falta pela LC 142 (estimativa, só o associado vê). */}
        <a href={`/associacoes/m/${props.token}/aposentadoria`} className="flex min-h-16 items-center justify-between gap-3 rounded-lg bg-card p-5 shadow-md shadow-primary/5" data-contract="assoc-membro-aposentadoria">
          <span className="flex items-center gap-3">
            <span className="grid size-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Landmark className="size-5" aria-hidden="true" /></span>
            <span><strong className="block text-base">Minha aposentadoria</strong><span className="text-base text-muted-foreground">Quanto tempo falta</span></span>
          </span>
          <ChevronRight className="size-5 text-muted-foreground" aria-hidden="true" />
        </a>
      </Secao>
      <Secao id="conta" titulo="Minha conta">
        <MeusDados token={props.token} dados={props.dados as NonNullable<Props['dados']>} iniciais={props.consentimentos ?? []} />
        <a href={`/associacoes/m/${props.token}/profissionais`} className="flex min-h-12 items-center justify-between rounded-lg bg-card p-5 shadow-md shadow-primary/5 text-base font-medium">
          Convidar meu profissional <span aria-hidden="true">›</span>
        </a>
      </Secao>
    </Moldura>
  );
}
