// A janela de quem relata: "Novo" e "Meus chamados", e o aviso quando chega resposta (ADR 0495, ADR 0507).
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-06, UC-SHELL-08, UC-SHELL-14..UC-SHELL-17).
// Âncora de design: prototipo-ui/cowork/Wagner/chamado-relatar.jsx.
//
// Quem usa relata a dor NA tela em que ela acontece. O que a pessoa não digita vai junto: a URL, o
// `data-screen-label` e o módulo do menu. O servidor resolve empresa e autor pela sessão (Tier 0,
// ADR 0093) — o front nunca manda business_id.
//
// Montada uma vez no AppShellV2; o botão (ReclamarOuSugerir) só pede para abrir.
import { useCallback, useEffect, useRef, useState, type ClipboardEvent, type FormEvent, type ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import FotosDoChamado from '@/Components/shared/FotosDoChamado';
import { DarNota, Novidades, PlanoPublicado } from '@/Components/shared/NovidadesDoSistema';
import SubNav from '@/Components/shared/SubNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { useCockpit } from '@/Hooks/useCockpit';
import { abrirRelatar, falar, marcarNovidades, moduloDaTela, useNovidades, type AbaRelatar, type ItemComEnderecos, type MeuChamado } from '@/Lib/chamados';

const TIPOS = [
  { value: 'problema', label: 'Problema' },
  { value: 'sugestao', label: 'Sugestão' },
  { value: 'elogio', label: 'Elogio' },
];
const PERGUNTA: Record<string, string> = {
  problema: 'O que aconteceu?',
  sugestao: 'O que você gostaria?',
  elogio: 'O que funcionou bem?',
};
/** Severidade do StoreSinalRequest (0..4). Só faz sentido para problema; 4 vai para o começo da Entrada. */
const SEVERIDADES = [
  { value: '1', label: 'Pouco' },
  { value: '2', label: 'Atrapalha' },
  { value: '4', label: 'Não consigo trabalhar' },
];
const MAX_FOTOS = 3;
const MAX_MB = 5;

/** O envio só exige login: o único 403 é a sessão sem empresa, e não falta de permissão. */
const SEM_EMPRESA = 'Sua sessão não está ligada a nenhuma empresa. Saia e entre de novo.';

interface Rascunho { tipo: string; texto: string; severidade: string; documento: string; fotos: Array<{ arquivo: File; url: string }> }
const VAZIO: Rascunho = { tipo: 'problema', texto: '', severidade: '2', documento: '', fotos: [] };
/** Fora do componente: o rascunho sobrevive a fechar a janela e a trocar de tela. */
let rascunho = VAZIO;

interface PropsCompartilhadas {
  csrf_token?: string;
  shell?: { voz_do_cliente?: boolean; voz_novidades?: number; do_sistema?: { novidades: boolean; plano: boolean } | null; menu?: ItemComEnderecos[] };
  [k: string]: unknown;
}

const telaAtual = () => document.querySelector('[data-screen-label]')?.getAttribute('data-screen-label')?.trim().slice(0, 120) || null;

function SeloDaPessoa({ x }: { x: MeuChamado }) {
  if (x.situacao === 'pergunta') return <Badge variant="warning" dot>Precisamos de uma informação</Badge>;
  if (x.situacao === 'resolvendo') return <Badge variant="info" dot>Estamos resolvendo</Badge>;
  if (x.situacao === 'recebido') return <Badge variant="neutral" dot>Recebido</Badge>;
  return <Badge variant={x.bom ? 'success' : 'neutral'} dot>{x.fim}</Badge>;
}

const Erro = ({ children }: { children: ReactNode }) => <p role="alert" className="text-sm text-destructive">{children}</p>;

/** Escrever de volta: a resposta a uma pergunta ou o "ainda não resolveu". */
function Escrever({ id, rotulo, falta, minimo, botao, enviar, cancelar }: {
  id: string; rotulo: string; falta: string; minimo: number; botao: string;
  enviar: (texto: string) => Promise<string | null>; cancelar?: () => void;
}) {
  const [texto, setTexto] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [indo, setIndo] = useState(false);
  const mandar = async (e: FormEvent) => {
    e.preventDefault();
    if (texto.trim().length < minimo) { setErro(falta); return; }
    setIndo(true);
    const problema = await enviar(texto.trim());
    setIndo(false);
    setFalhou(problema !== null);
    setErro(problema && `${problema} O que você escreveu continua aqui.`);
  };
  return (
    <form onSubmit={(e) => void mandar(e)} className="space-y-2" noValidate>
      <Label htmlFor={id}>{rotulo}</Label>
      <Textarea id={id} rows={2} maxLength={500} autoFocus={!!cancelar} value={texto} aria-invalid={erro ? true : undefined} onChange={(e) => { setTexto(e.target.value); setErro(null); }} />
      {erro && <Erro>{erro}</Erro>}
      <Inline gap={2}>
        <Button type="submit" size="sm" disabled={indo}>{indo ? 'Enviando…' : falhou ? 'Tentar de novo' : botao}</Button>
        {cancelar && <Button type="button" size="sm" variant="ghost" onClick={cancelar}>Cancelar</Button>}
      </Inline>
    </form>
  );
}

function Meu({ x, voltou, responder, token }: { x: MeuChamado; token?: string; voltou: (t: string) => Promise<string | null>; responder: (t: string) => Promise<string | null> }) {
  const [insistindo, setInsistindo] = useState(false);
  return (
    <li className="space-y-2 py-4 first:pt-0" data-chamado={x.id}>
      <Inline gap={2} wrap align="center">
        <SeloDaPessoa x={x} />
        {x.nova && x.situacao === 'fim' && <Badge variant="outline">Resposta nova</Badge>}
        {x.nova && x.situacao === 'resolvendo' && x.prazo && <Badge variant="outline">Prazo novo</Badge>}
      </Inline>
      <p className="whitespace-pre-line break-words text-sm">{x.texto}</p>
      <p className="text-xs text-muted-foreground">
        {[`Chamado ${x.id}`, x.tela, x.quando && new Date(x.quando).toLocaleDateString('pt-BR')].filter(Boolean).join(' · ')}
      </p>
      <FotosDoChamado fotos={x.fotos} />
      {x.conversa.length > 0 && (
        <div className="space-y-1 rounded-md bg-muted p-3 text-sm">
          {x.conversa.map((c, i) => <p key={i} className="whitespace-pre-line break-words"><b>{c.equipe ? 'Equipe' : 'Você'}:</b> {c.texto}</p>)}
        </div>
      )}
      {x.situacao === 'pergunta' && (
        <Escrever id={`resposta-${x.id}`} rotulo="Sua resposta" falta="Escreva a resposta." minimo={1} botao="Responder" enviar={responder} />
      )}
      {x.resposta && (
        <div className="rounded-md bg-muted p-3 text-sm">
          <h3 className="text-xs font-medium text-muted-foreground">Resposta</h3>
          <p className="whitespace-pre-line break-words">{x.resposta}</p>
        </div>
      )}
      {x.prazo && <p className="text-sm">Previsto para {x.prazo.slice(0, 10).split('-').reverse().join('/')}.</p>}
      {x.na_novidade && <Button type="button" size="sm" variant="link" className="h-auto p-0" onClick={() => abrirRelatar('novidades')}>Ver nas Novidades</Button>}
      {x.avaliar && <DarNota tarefa={x.avaliar} nota={x.nota ?? null} token={token} />}
      {x.pode_voltar && (insistindo
        ? <Escrever id={`ainda-${x.id}`} rotulo="O que ainda acontece?" falta="Conte o que ainda acontece." minimo={5} botao="Enviar" enviar={voltou} cancelar={() => setInsistindo(false)} />
        : <Button size="sm" variant="outline" onClick={() => setInsistindo(true)}>Ainda não resolveu</Button>)}
    </li>
  );
}

const AVISADOS = 'oimpresso.chamados.avisados';
const jaAvisados = (): number[] => {
  try { return JSON.parse(sessionStorage.getItem(AVISADOS) ?? '[]') as number[]; } catch { return []; }
};

export default function RelatarChamado() {
  const { props } = usePage<PropsCompartilhadas>();
  const ativo = !!props.shell?.voz_do_cliente;
  const doSistema = props.shell?.do_sistema;
  const novidades = useNovidades(props.shell?.voz_novidades ?? 0);
  const cockpit = useCockpit();
  const [aba, setAba] = useState<AbaRelatar | null>(null);
  const [f, setF] = useState<Rascunho>(rascunho);
  const [onde, setOnde] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [indo, setIndo] = useState(false);
  const [ok, setOk] = useState<string | null>(null);
  const [meus, setMeus] = useState<MeuChamado[] | null>(null);
  const [semLista, setSemLista] = useState(false);
  const [avisados, setAvisados] = useState<number[]>(jaAvisados);
  const texto = useRef<HTMLTextAreaElement>(null);
  const token = typeof props.csrf_token === 'string' ? props.csrf_token : undefined;

  const mudar = (parte: Partial<Rascunho>) => {
    rascunho = { ...rascunho, ...parte };
    setF(rascunho);
  };

  const carregar = useCallback(async () => {
    const r = await falar<{ chamados: MeuChamado[] }>('/voz-do-cliente/meus');
    setSemLista(!r.ok);
    if (!r.dados) return;
    setMeus(r.dados.chamados);
    marcarNovidades(r.dados.chamados.filter((x) => x.nova).length);
  }, []);

  /** Saiu de "Meus chamados": o que estava na tela foi lido. A pergunta continua esperando resposta. */
  const lerTudo = () => {
    if (aba !== 'meus' || !meus?.some((x) => x.nova && x.situacao !== 'pergunta')) return;
    const restam = meus.map((x) => (x.situacao === 'pergunta' ? x : { ...x, nova: false }));
    setMeus(restam);
    void falar('/voz-do-cliente/meus/lidos', {}, token).then((r) => r.ok && marcarNovidades(restam.filter((x) => x.nova).length));
  };

  const ir = (para: AbaRelatar | null) => {
    lerTudo();
    setErro(null);
    setFalhou(false);
    setOk(null);
    setAba(para);
    if (para === 'novo') setOnde(telaAtual());
    if (para === 'meus') void carregar();
  };
  const irAtual = useRef(ir);
  irAtual.current = ir;

  useEffect(() => {
    const abrir = (e: Event) => irAtual.current((e as CustomEvent<AbaRelatar>).detail);
    window.addEventListener('oi:relatar', abrir);
    return () => window.removeEventListener('oi:relatar', abrir);
  }, []);

  // Só busca o aviso quando o servidor diz que há novidade: a maioria das telas não paga nada.
  useEffect(() => {
    if (ativo && novidades > 0 && meus === null) void carregar();
  }, [ativo, novidades, meus, carregar]);

  if (!ativo) return null;

  const anexar = (arquivos: File[]) => {
    if (arquivos.some((a) => !/^image\/(jpeg|png|webp|gif)$/.test(a.type))) { setErro('Só dá para anexar foto ou imagem da tela.'); return; }
    if (arquivos.some((a) => a.size > MAX_MB * 1024 * 1024)) { setErro(`A foto passa de ${MAX_MB} MB. Escolha uma menor.`); return; }
    if (f.fotos.length + arquivos.length > MAX_FOTOS) { setErro(`São no máximo ${MAX_FOTOS} fotos.`); return; }
    setErro(null);
    mudar({ fotos: [...f.fotos, ...arquivos.map((arquivo) => ({ arquivo, url: URL.createObjectURL(arquivo) }))] });
  };
  const colar = (e: ClipboardEvent) => {
    const arquivos = [...e.clipboardData.files];
    if (arquivos.length) { e.preventDefault(); anexar(arquivos); }
  };
  const tirar = (url: string) => {
    URL.revokeObjectURL(url);
    mudar({ fotos: f.fotos.filter((x) => x.url !== url) });
  };

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (f.texto.trim().length < 5) { setErro('Conte em uma frase o que aconteceu.'); texto.current?.focus(); return; }
    const corpo = new FormData();
    const dados: Record<string, string | null> = {
      tipo: f.tipo,
      texto: f.texto.trim(),
      severidade: f.tipo === 'problema' ? f.severidade : null,
      documento: f.tipo === 'elogio' ? null : f.documento.trim(),
      // Só o caminho: a busca de uma lista carrega nome e documento de cliente.
      url_vista: window.location.pathname.slice(0, 500),
      tela: onde,
      modulo: moduloDaTela(props.shell?.menu ?? [], window.location.pathname, window.location.search),
    };
    for (const [k, v] of Object.entries(dados)) if (v) corpo.append(k, v);
    f.fotos.forEach((x) => corpo.append('fotos[]', x.arquivo));

    setIndo(true);
    const r = await falar('/voz-do-cliente/sinal', corpo, token, { 403: SEM_EMPRESA });
    setIndo(false);
    setFalhou(!r.ok);
    if (!r.ok) { setErro(`${r.msg} O que você escreveu continua aqui.`); return; }
    f.fotos.forEach((x) => URL.revokeObjectURL(x.url));
    mudar(VAZIO);
    ir('meus');
    setOk(r.msg);
  };

  const devolver = (x: MeuChamado, acao: 'responder' | 'voltou') => async (t: string) => {
    const r = await falar(`/voz-do-cliente/${x.id}/${acao}`, { texto: t }, token);
    if (!r.ok) return r.msg;
    setOk(r.msg);
    void carregar();
    return null;
  };

  // A pergunta da equipe vem antes da resposta.
  const chegou = (meus ?? []).filter((x) => x.nova && !avisados.includes(x.id)).sort((a, b) => Number(b.situacao === 'pergunta') - Number(a.situacao === 'pergunta'));
  const primeiro = chegou[0];
  const jaVi = () => {
    const todos = [...avisados, ...chegou.map((x) => x.id)];
    setAvisados(todos);
    try { sessionStorage.setItem(AVISADOS, JSON.stringify(todos)); } catch { /* sem armazenamento: avisa de novo na próxima tela */ }
  };

  return (
    <>
      <Dialog open={aba !== null} onOpenChange={(v) => !v && ir(null)}>
        <DialogContent
          container={cockpit}
          className="max-h-[90dvh] overflow-y-auto max-sm:p-4 sm:max-w-lg"
          data-contract="shell-reclamar-dialogo"
          onOpenAutoFocus={(e) => { e.preventDefault(); if (aba === 'novo') texto.current?.focus(); else (e.currentTarget as HTMLElement).focus(); }}
        >
          <DialogHeader>
            <DialogTitle>Reclamar ou sugerir</DialogTitle>
            <DialogDescription className="sr-only">Envie um relato ou veja a resposta dos que você já enviou.</DialogDescription>
          </DialogHeader>
          <SubNav
            ariaLabel="Reclamar ou sugerir"
            className="max-sm:[&>[role=tab]]:px-1.5"
            value={aba ?? 'novo'}
            onChange={(v) => ir(v as AbaRelatar)}
            items={[
              { value: 'novo', label: 'Novo' }, { value: 'meus', label: 'Meus chamados', badge: novidades || undefined },
              ...(doSistema?.novidades ? [{ value: 'novidades', label: 'Novidades' }] : []), ...(doSistema?.plano ? [{ value: 'plano', label: 'Plano' }] : []),
            ]}
          />

          {aba === 'novo' && (
            <form onSubmit={(e) => void enviar(e)} noValidate>
              <Stack gap={4}>
                <Segmented aria-label="Tipo" value={f.tipo} onValueChange={(tipo) => mudar({ tipo })} options={TIPOS} />
                <Stack gap={2}>
                  <Label htmlFor="reclamar-texto">{PERGUNTA[f.tipo]}</Label>
                  <Textarea
                    ref={texto}
                    id="reclamar-texto"
                    rows={4}
                    maxLength={2000}
                    value={f.texto}
                    onPaste={colar}
                    onChange={(e) => { setErro(null); mudar({ texto: e.target.value }); }}
                    aria-invalid={erro && f.texto.trim().length < 5 ? true : undefined}
                  />
                </Stack>
                {f.tipo === 'problema' && (
                  <Stack gap={2}>
                    <span id="reclamar-severidade" className="text-sm font-medium">Quanto atrapalha?</span>
                    <Segmented aria-labelledby="reclamar-severidade" value={f.severidade} onValueChange={(severidade) => mudar({ severidade })} options={SEVERIDADES} />
                  </Stack>
                )}
                {f.tipo !== 'elogio' && (
                  <Stack gap={2}>
                    <Label htmlFor="reclamar-documento">Pedido, OS ou nota (opcional)</Label>
                    <Input id="reclamar-documento" value={f.documento} maxLength={40} onChange={(e) => mudar({ documento: e.target.value })} />
                  </Stack>
                )}
                <Inline gap={2} wrap align="center">
                  {f.fotos.map((x, i) => (
                    <span key={x.url} className="relative">
                      <img src={x.url} alt={`Foto ${i + 1}`} className="size-16 rounded-md border object-cover" />
                      <Button type="button" size="icon" variant="outline" className="absolute -right-2 -top-2 size-6" aria-label={`Tirar a foto ${i + 1}`} onClick={() => tirar(x.url)}>
                        <X className="size-3" aria-hidden="true" />
                      </Button>
                    </span>
                  ))}
                  {f.fotos.length < MAX_FOTOS && (
                    <Button asChild variant="outline" size="sm" className="focus-within:ring-2 focus-within:ring-ring">
                      <label>
                        <Plus aria-hidden="true" /> Anexar foto
                        <input
                          type="file"
                          accept="image/jpeg,image/png,image/webp,image/gif"
                          multiple
                          className="sr-only"
                          onChange={(e) => { anexar([...(e.target.files ?? [])]); e.target.value = ''; }}
                        />
                      </label>
                    </Button>
                  )}
                </Inline>
                {erro && <Erro>{erro}</Erro>}
                <Inline gap={3} align="center" justify="between" wrap>
                  <p className="text-xs text-muted-foreground">Vão junto o seu primeiro nome e a tela em que você está{onde ? `: ${onde}` : ''}.</p>
                  <Button type="submit" disabled={indo}>{indo ? 'Enviando…' : falhou ? 'Tentar de novo' : 'Enviar'}</Button>
                </Inline>
              </Stack>
            </form>
          )}

          {aba === 'novidades' && <Novidades token={token} />}
          {aba === 'plano' && <PlanoPublicado token={token} />}
          {aba === 'meus' && (
            <Stack gap={3}>
              {ok && <p role="status" className="text-sm font-medium">{ok}</p>}
              {semLista ? (
                <Stack gap={2}>
                  <Erro>Não foi possível ler os seus chamados.</Erro>
                  <Button size="sm" variant="outline" className="self-start" onClick={() => void carregar()}>Tentar de novo</Button>
                </Stack>
              ) : meus === null ? (
                <Skeleton className="h-24 w-full" />
              ) : meus.length === 0 ? (
                <p className="text-sm text-muted-foreground">Você ainda não enviou nenhum chamado.</p>
              ) : (
                <ul className="divide-y" aria-label="Meus chamados">
                  {meus.map((x) => <Meu key={`${x.id}-${x.situacao}`} x={x} token={token} voltou={devolver(x, 'voltou')} responder={devolver(x, 'responder')} />)}
                </ul>
              )}
            </Stack>
          )}
        </DialogContent>
      </Dialog>

      {aba === null && primeiro && (
        <Inline
          role="status"
          data-contract="resposta-nova"
          gap={2}
          align="center"
          className="fixed right-4 bottom-32 z-40 max-w-[calc(100vw-2rem)] rounded-lg border bg-card p-3 text-sm shadow-lg"
        >
          <span>
            {primeiro.situacao === 'pergunta'
              ? `A equipe tem uma pergunta sobre o chamado ${primeiro.id}.`
              : chegou.length === 1 && primeiro.situacao === 'fim' && primeiro.prazo ? `Seu chamado ${primeiro.id} tem novidade.`
              : chegou.every((x) => x.situacao !== 'fim') ? (chegou.length === 1 ? `O prazo do chamado ${primeiro.id} mudou.` : `O prazo de ${chegou.length} chamados seus mudou.`)
              : chegou.length === 1 ? `Seu chamado ${primeiro.id} foi respondido.` : `${chegou.length} chamados seus foram respondidos.`}
          </span>
          <Button size="sm" variant="outline" onClick={() => { jaVi(); abrirRelatar('meus'); }}>{primeiro.situacao === 'pergunta' ? 'Responder' : primeiro.situacao === 'fim' ? 'Ver resposta' : 'Ver prazo'}</Button>
          <Button size="icon" variant="ghost" aria-label="Fechar aviso" onClick={jaVi}><X className="size-4" aria-hidden="true" /></Button>
        </Inline>
      )}
    </>
  );
}
