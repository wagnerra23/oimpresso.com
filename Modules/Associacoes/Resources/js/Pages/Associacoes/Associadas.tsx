// @memcofre
//   tela: /associacoes/associadas
//   module: Associacoes
//   stories: US-ASSOC-003 (UC-ASSOCI-00..08) · US-ASSOC-005 (UC-ASSOCI-09, link + PIN da área da associada)
//   permissao: associacoes.access · cadastrar, desligar e gerar o link exigem associacoes.editar
//
// Lista de associadas (PT-01). A associada é um contato do núcleo (ADR 0451 D3/D5): o cadastro
// busca um contato existente no servidor ou cria um novo (nome, celular, cidade — sem CPF) e
// registra o consentimento por finalidade. O celular chega mascarado do servidor. Não existe mais
// aceite "aparecer para a rede" (ADR 0469): a lista é da própria associação.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Check, Copy, Plus, Upload, QrCode } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { Grid, Inline, Stack } from '@/Components/layout';
import KpiCard from '@/Components/shared/KpiCard';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { MensalidadeBadge } from './_components/mensalidade';
import type { Mensalidade } from './_components/mensalidade-formato';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { PhoneInput } from '@/Components/ui/phone-input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { VazioPrimeiraVez, VazioSemResultado } from './_components/VaziosDaGestao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { useAcao } from './_components/useAcao';

interface Associada {
  id: number;
  nome: string | null;
  celular: string;
  cidade: string;
  associacao: string;
  situacao: string;
  entrou_em: string | null;
  desligada_em: string | null;
  autorizacoes: Record<string, boolean>;
  /** Até quando vale o link da área da associada; null = sem link vivo. Token e PIN nunca vêm na lista. */
  area_ate: string | null;
  /** Etapa do pedido da carteirinha (1 a 6); null = sem pedido (US-ASSOC-019). */
  carteirinha: number | null;
  /** US-ASSOC-010: data em que a associação marcou "lançado no Argus" (só na emissão); null = ainda não. */
  argus_em?: string | null;
  /** ADR 0470: situação da mensalidade, lida do Financeiro. */
  mensalidade: Mensalidade;
}
interface AssociacaoOpcao { id: number; nome: string; cidade: string }
interface Termo { finalidade: string; versao: string; titulo: string; texto: string; obrigatorio: boolean }
interface ContatoOpcao { id: number; nome: string; telefone: string }
interface Props {
  filtros: { associacao: string; situacao: string; mensalidade?: string; carteirinha?: string; aceite?: string; prazo?: string };
  pode_editar: boolean;
  situacoes: string[];
  termos: Termo[];
  associacoes?: AssociacaoOpcao[];
  associadas?: Associada[];
  total_no_filtro?: number;
  /** ADR 0470: contagem por situação da mensalidade, sem o filtro de mensalidade (para os KPIs). */
  contagem_mensalidade?: { todas: number; em_dia: number; atrasada: number; sem_mensalidade: number } | null;
  /** PR U1: rótulo do filtro que veio de um número do Início (ex.: Associados com o aceite pendente). */
  atalho?: string | null;
}

const TODAS = '__todas__';
const ROTULO_SITUACAO: Record<string, string> = { ativa: 'Ativo', desligada: 'Desligado' };
const ROTULO_CURTO: Record<string, string> = { associada: 'Associação', whatsapp: 'WhatsApp' };
const rotuloCurto = (t: Termo) => ROTULO_CURTO[t.finalidade] ?? t.titulo;
const hoje = () => new Date().toLocaleDateString('en-CA');
const dataBr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—');
const Erro = ({ msg }: { msg?: string }) => (msg ? <p role="alert" className="text-xs text-destructive">{msg}</p> : null);

function colunas(podeEditar: boolean, termos: Termo[], onDesligar: (a: Associada) => void, onAutorizacoes: (a: Associada) => void, onArea: (a: Associada) => void, onCarteirinha: (a: Associada) => void, variasAssociacoes = true): ColumnDef<Associada, unknown>[] {
  const cols: ColumnDef<Associada, unknown>[] = [
    {
      id: 'nome',
      accessorFn: (a) => a.nome ?? '',
      header: 'Associado',
      // PR U1 (U1-06): o nome leva à ficha única do associado (Dados · Saúde · Direitos · Jurídico · Documentos · Autorizações).
      cell: ({ row: { original: a } }) => (a.nome
        ? <Link href={`/associacoes/associados/${a.id}`} className="font-medium underline-offset-4 hover:underline">{a.nome}</Link>
        : <span className="text-muted-foreground" title="Nome reservado à associação">Nome reservado à associação</span>),
    },
    { id: 'celular', accessorFn: (a) => a.celular, header: 'Celular', cell: ({ row: { original: a } }) => <span className="tabular-nums">{a.celular || '—'}</span> },
    { id: 'cidade', accessorFn: (a) => a.cidade, header: 'Cidade' },
    {
      id: 'mensalidade',
      accessorFn: (a) => (a.mensalidade?.situacao === 'atrasada' ? 100 + a.mensalidade.meses : a.mensalidade?.situacao === 'em_dia' ? 1 : 0),
      header: 'Mensalidade',
      cell: ({ row: { original: a } }) => (a.mensalidade ? <MensalidadeBadge m={a.mensalidade} /> : null),
    },
    // Cada associação é uma empresa (ADR 0470 D0): a coluna só aparece na empresa com várias fichas.
    ...(variasAssociacoes ? [{ id: 'associacao', accessorFn: (a: Associada) => a.associacao, header: 'Associação' } as ColumnDef<Associada, unknown>] : []),
    {
      id: 'situacao',
      accessorFn: (a) => a.situacao,
      header: 'Situação',
      cell: ({ row: { original: a } }) => (
        <Badge variant={a.situacao === 'ativa' ? 'default' : 'outline'}>
          {ROTULO_SITUACAO[a.situacao] ?? a.situacao}{a.desligada_em ? ` em ${dataBr(a.desligada_em)}` : ''}
        </Badge>
      ),
    },
    { id: 'entrou_em', accessorFn: (a) => a.entrou_em ?? '', header: 'Entrada', cell: ({ row: { original: a } }) => dataBr(a.entrou_em) },
    {
      id: 'autorizacoes',
      header: 'Autorizações',
      enableSorting: false,
      cell: ({ row: { original: a } }) => (
        <div className="flex flex-wrap gap-1">
          {termos.map((t) => {
            const sim = a.autorizacoes?.[t.finalidade] === true;
            return (
              <Badge key={t.finalidade} variant={sim ? 'secondary' : 'outline'} title={`: ${sim ? 'autorizado' : 'não autorizado'}`}>
                {rotuloCurto(t)} · {sim ? 'sim' : 'não'}
              </Badge>
            );
          })}
        </div>
      ),
    },
  ];
  if (podeEditar) {
    cols.push({
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: a } }) => (
        <div className="flex justify-end gap-1">
          <Button variant="ghost" size="sm" onClick={() => onAutorizacoes(a)}>Autorizações</Button>
          {a.nome !== null && <Button variant="ghost" size="sm" onClick={() => router.visit(`/associacoes/associados/${a.id}`)}>Ficha</Button>}
              {a.situacao === 'ativa' && <Button variant="ghost" size="sm" onClick={() => onArea(a)}>Área</Button>}
          {a.situacao === 'ativa' && (
            <Button variant="ghost" size="sm" onClick={() => onCarteirinha(a)}>
              Carteirinha{a.carteirinha ? <span className="ml-1 tabular-nums text-muted-foreground">{a.carteirinha}/6</span> : null}
            </Button>
          )}
          {a.situacao === 'ativa' && <Button variant="ghost" size="sm" onClick={() => onDesligar(a)}>Desligar</Button>}
        </div>
      ),
    });
  }
  return cols;
}

function BuscaContato({ contatoId, onContato }: { contatoId: number | null; onContato: (c: ContatoOpcao | null) => void }) {
  const [termo, setTermo] = useState('');
  const [contatos, setContatos] = useState<ContatoOpcao[]>([]);
  const [carregando, setCarregando] = useState(false);
  // Seguimento U2 r1: o 429 do limite por minuto mostra a mensagem do servidor (LimiteDeBusca), não "nenhum contato".
  const [aviso, setAviso] = useState<string | null>(null);

  useEffect(() => {
    const ctl = new AbortController();
    const t = setTimeout(() => {
      setCarregando(true);
      fetch(`/associacoes/associadas/contatos?q=${encodeURIComponent(termo.trim())}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal: ctl.signal,
      })
        .then(async (r) => {
          if (r.status === 429) {
            const corpo = await r.json().catch(() => ({}));
            setAviso(typeof corpo?.message === 'string' && corpo.message !== '' ? corpo.message : 'Espere um minuto para buscar por número de novo.');
            return { contatos: [] };
          }
          setAviso(null);
          return r.ok ? r.json() : { contatos: [] };
        })
        .then((d) => setContatos(d.contatos ?? []))
        .catch(() => undefined)
        .finally(() => setCarregando(false));
    }, 250);
    return () => { clearTimeout(t); ctl.abort(); };
  }, [termo]);

  return (
    <Command shouldFilter={false} className="rounded-lg border border-border">
      <CommandInput aria-label="Buscar contato" placeholder="Buscar por nome ou celular" value={termo} onValueChange={setTermo} />
      <CommandList>
        <CommandEmpty>{carregando ? 'Buscando…' : aviso ?? 'Nenhum contato disponível. Cadastre um contato novo.'}</CommandEmpty>
        <CommandGroup>
          {contatos.map((c) => (
            <CommandItem key={c.id} value={String(c.id)} onSelect={() => onContato(contatoId === c.id ? null : c)} data-checked={contatoId === c.id} className="justify-between">
              <span>{c.nome}</span>
              <span className="tabular-nums text-muted-foreground">{contatoId === c.id ? 'selecionado · ' : ''}{c.telefone}</span>
            </CommandItem>
          ))}
        </CommandGroup>
      </CommandList>
    </Command>
  );
}

function NovaAssociada({ associacoes, termos, onClose }: { associacoes: AssociacaoOpcao[]; termos: Termo[]; onClose: () => void }) {
  // PR U1 (U1-05): o caso comum é gente nova; quem já está nos contatos se acha pela busca.
  const [origem, setOrigem] = useState<'existente' | 'novo'>('novo');
  const form = useForm({
    associacao_id: associacoes.length === 1 && associacoes[0] ? String(associacoes[0].id) : '',
    entrou_em: hoje(),
    contact_id: null as number | null,
    novo_contato: { nome: '', telefone: '', cidade: '' },
    consentimentos: Object.fromEntries(termos.map((t) => [t.finalidade, false])) as Record<string, boolean>,
  });
  const erros = form.errors as Record<string, string>;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      contact_id: origem === 'existente' ? d.contact_id : null,
      novo_contato: origem === 'novo' ? d.novo_contato : null,
    }));
    form.post('/associacoes/associadas', { onSuccess: onClose });
  };
  const novo = form.data.novo_contato;
  const temContato = origem === 'existente' ? form.data.contact_id !== null : novo.nome.trim() !== '' && novo.telefone.length >= 10;
  const obrigatoriosAceitos = termos.filter((t) => t.obrigatorio).every((t) => form.data.consentimentos[t.finalidade]);
  const falta = !form.data.associacao_id ? 'Escolha a associação.'
    : !temContato ? (origem === 'existente' ? 'Escolha o contato.' : 'Informe nome e celular.')
      : !obrigatoriosAceitos ? 'Sem o aceite para fazer parte da associação, o cadastro não pode ser feito.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Cadastrar associado</SheetTitle>
            <SheetDescription>Nome, celular e cidade ficam no cadastro de contatos. Não pedimos CPF nem informação de saúde.</SheetDescription>
          </SheetHeader>
          <Secao titulo="1 · Associação" oculta={associacoes.length === 1}>
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="flex flex-col gap-1.5">
                <Label>Associação</Label>
                <Select value={form.data.associacao_id} onValueChange={(v) => form.setData('associacao_id', v)}>
                  <SelectTrigger aria-label="Associação"><SelectValue placeholder="Escolha" /></SelectTrigger>
                  <SelectContent>
                    {associacoes.map((a) => <SafeSelectItem key={a.id} value={String(a.id)}>{a.nome}</SafeSelectItem>)}
                  </SelectContent>
                </Select>
                <Erro msg={erros.associacao_id} />
              </div>
            </div>
          </Secao>
          <Secao titulo={associacoes.length === 1 ? '1 · Quem é' : '2 · Quem é'}>
            <Segmented
              value={origem}
              onValueChange={(v) => v && setOrigem(v as 'existente' | 'novo')}
              options={[{ value: 'novo', label: 'Pessoa nova' }, { value: 'existente', label: 'Já está nos contatos' }]}
            />
            {origem === 'existente' ? (
              <div className="flex flex-col gap-1.5">
                <BuscaContato contatoId={form.data.contact_id} onContato={(c) => form.setData('contact_id', c?.id ?? null)} />
                <Erro msg={erros.contact_id} />
              </div>
            ) : (
              <div className="grid gap-3 sm:grid-cols-2">
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="assoc-nc-nome">Nome</Label>
                  <Input id="assoc-nc-nome" autoComplete="off" value={novo.nome} onChange={(e) => form.setData('novo_contato', { ...novo, nome: e.target.value })} />
                  <Erro msg={erros['novo_contato.nome']} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="assoc-nc-celular">Celular (WhatsApp)</Label>
                  <PhoneInput id="assoc-nc-celular" value={novo.telefone} onValueChange={({ digits }) => form.setData('novo_contato', { ...novo, telefone: digits })} />
                  <Erro msg={erros['novo_contato.telefone']} />
                </div>
                <div className="flex flex-col gap-1.5 sm:col-span-2">
                  <Label htmlFor="assoc-nc-cidade">Cidade</Label>
                  <Input id="assoc-nc-cidade" autoComplete="off" value={novo.cidade} onChange={(e) => form.setData('novo_contato', { ...novo, cidade: e.target.value })} />
                </div>
              </div>
            )}
            {/* Fica junto de quem é a pessoa: com uma associação só, a seção 1 some e o erro da data não pode sumir com ela. */}
            <div className="flex flex-col gap-1.5 sm:w-48">
              <Label htmlFor="assoc-entrou">Data de entrada</Label>
              <Input id="assoc-entrou" type="date" max={hoje()} value={form.data.entrou_em} onChange={(e) => form.setData('entrou_em', e.target.value)} />
              <Erro msg={erros.entrou_em} />
            </div>
          </Secao>
          <Secao titulo={associacoes.length === 1 ? '2 · O que a pessoa autoriza' : '3 · O que a pessoa autoriza'}>
            <p className="text-xs text-muted-foreground">Leia cada item para a pessoa. Ela pode mudar de ideia depois.</p>
            {termos.map((t) => (
              <div key={t.finalidade} className="flex items-start gap-3">
                <Checkbox
                  id={`assoc-aceite-${t.finalidade}`}
                  checked={form.data.consentimentos[t.finalidade] ?? false}
                  onCheckedChange={(v) => form.setData('consentimentos', { ...form.data.consentimentos, [t.finalidade]: v === true })}
                  aria-describedby={`assoc-aceite-${t.finalidade}-texto`}
                />
                <div className="flex flex-col gap-0.5">
                  <Label htmlFor={`assoc-aceite-${t.finalidade}`}>{t.titulo}{t.obrigatorio ? ' (obrigatório)' : ' (opcional)'}</Label>
                  <span id={`assoc-aceite-${t.finalidade}-texto`} className="text-xs text-muted-foreground">{t.texto}</span>
                </div>
              </div>
            ))}
            <Erro msg={erros['consentimentos.associada'] ?? erros.consentimentos} />
          </Secao>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="novo-associado-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'novo-associado-falta' : undefined} className="min-h-11">Cadastrar associado</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Desligar({ associada, onClose }: { associada: Associada; onClose: () => void }) {
  const form = useForm({ desligada_em: hoje() });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/associadas/${associada.id}/desligar`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Desligar associado</SheetTitle>
            <SheetDescription>O cadastro e os aceites ficam guardados; a pessoa só deixa de contar como ativa.</SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-1.5">
            <Label htmlFor="assoc-desligada">Data do desligamento</Label>
            <Input id="assoc-desligada" type="date" max={hoje()} value={form.data.desligada_em} onChange={(e) => form.setData('desligada_em', e.target.value)} />
            <Erro msg={form.errors.desligada_em} />
          </div>
          <SheetFooter>
            <Button type="submit" variant="destructive" disabled={form.processing}>Desligar</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/** Retirar uma autorização opcional a pedido do associado. "Fazer parte" não se retira: é Desligar. */
function Autorizacoes({ associada, termos, onClose }: { associada: Associada; termos: Termo[]; onClose: () => void }) {
  const [enviando, setEnviando] = useState<string | null>(null);
  const [erro, setErro] = useState<string | undefined>();
  const retirar = (finalidade: string) => {
    setEnviando(finalidade);
    router.post(`/associacoes/associadas/${associada.id}/consentimentos/${finalidade}/revogar`, {}, {
      preserveScroll: true,
      onError: (e) => setErro((e as Record<string, string>).finalidade),
      onSuccess: onClose,
      onFinish: () => setEnviando(null),
    });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Autorizações</SheetTitle>
          <SheetDescription>Se a pessoa pedir, retire a autorização aqui. O registro do aceite continua guardado.</SheetDescription>
        </SheetHeader>
        <ul className="mx-4 flex flex-col gap-3" aria-label="Autorizações do associado">
          {termos.map((t) => {
            const sim = associada.autorizacoes?.[t.finalidade] === true;
            return (
              <li key={t.finalidade} className="flex items-start justify-between gap-3 rounded-lg border border-border p-3">
                <div className="flex flex-col gap-0.5">
                  <span className="text-sm font-medium">{t.titulo}</span>
                  <span className="text-xs text-muted-foreground">{sim ? 'Autorizado' : 'Não autorizado'}{t.obrigatorio ? ' · para sair, use Desligar' : ''}</span>
                </div>
                {sim && !t.obrigatorio && (
                  <Button variant="outline" size="sm" disabled={enviando !== null} onClick={() => retirar(t.finalidade)}>Retirar</Button>
                )}
              </li>
            );
          })}
        </ul>
        <div className="mx-4"><Erro msg={erro} /></div>
      </SheetContent>
    </Sheet>
  );
}

interface LinkGerado { link: string; pin: string; expira_em: string }
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/**
 * Área da associada no site da Uniafibro (US-ASSOC-005 · UC-ASSOCI-09). Gerar devolve link e PIN
 * UMA vez (o banco guarda só os hashes); gerar de novo derruba o anterior. Revogar fecha a área.
 */
function AreaDaAssociada({ associada, onClose }: { associada: Associada; onClose: () => void }) {
  const [gerado, setGerado] = useState<LinkGerado | null>(null);
  const [ate, setAte] = useState<string | null>(associada.area_ate);
  const [msg, setMsg] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [copiado, setCopiado] = useState(false);

  const chamar = async (metodo: 'POST' | 'DELETE') => {
    setEnviando(true);
    setMsg(null);
    const res = await fetch(`/associacoes/associadas/${associada.id}/portal`, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => null);
    setEnviando(false);
    const json = res ? ((await res.json().catch(() => ({}))) as Partial<LinkGerado> & { erro?: string }) : {};
    if (metodo === 'POST' && res?.status === 201) {
      setGerado(json as LinkGerado);
      setAte((json as LinkGerado).expira_em);
    } else if (metodo === 'DELETE' && res?.ok) {
      setGerado(null);
      setAte(null);
      setMsg('Link revogado. A pessoa não entra mais com ele.');
    } else {
      setMsg(json.erro === 'associada_desligada' ? 'Associado desligado não recebe link.' : 'Não foi possível concluir. Tente de novo.');
      return;
    }
    router.reload({ only: ['associadas'] });
  };
  const copiar = async () => {
    if (!gerado) return;
    await navigator.clipboard?.writeText(gerado.link).catch(() => undefined);
    setCopiado(true);
  };

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Portal do associado</SheetTitle>
          <SheetDescription>Link e PIN para a pessoa ver os próprios dados, a carteirinha e as autorizações pelo celular, e dar ou retirar o aceite.</SheetDescription>
        </SheetHeader>
        <div className="mx-4 flex flex-col gap-3" data-contract="area-associada">
          <div className="flex items-center justify-between gap-3 rounded-lg border border-border p-3">
            <span className="text-sm">Situação do link</span>
            <Badge variant={ate ? 'secondary' : 'outline'}>{ate ? `Ativo até ${dataBr(ate)}` : 'Sem link ativo'}</Badge>
          </div>
          {gerado && (
            <div className="flex flex-col gap-2 rounded-lg border border-border bg-muted/40 p-3 text-sm" role="status">
              <div className="flex items-start gap-2">
                <p className="min-w-0 flex-1 break-all">{gerado.link}</p>
                <Button type="button" variant="ghost" size="sm" onClick={copiar} aria-label="Copiar link">
                  {copiado ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />}
                </Button>
              </div>
              <p>PIN: <strong className="font-mono tracking-widest">{gerado.pin}</strong></p>
              <p className="text-xs text-muted-foreground">Anote ou envie agora: o PIN não aparece de novo. Mande o PIN separado do link.</p>
            </div>
          )}
          {msg && <p className="text-xs text-muted-foreground" role="status">{msg}</p>}
        </div>
        <SheetFooter className="flex-col items-stretch gap-2">
          <Button type="button" disabled={enviando} onClick={() => chamar('POST')}>{ate ? 'Gerar novo link (o anterior deixa de valer)' : 'Gerar link e PIN'}</Button>
          {ate && <Button type="button" variant="outline" disabled={enviando} onClick={() => chamar('DELETE')}>Revogar link</Button>}
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

function Secao({ titulo, children, oculta }: { titulo: string; children: ReactNode; oculta?: boolean }) {
  // Com uma associação só, a escolha já vem feita: a seção some (PR U1 · U1-05).
  if (oculta) return null;
  return (
    <section className="mx-4 flex flex-col gap-3 rounded-lg border border-border p-4">
      <h3 className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">{titulo}</h3>
      {children}
    </section>
  );
}

const ETAPAS_CARTEIRINHA = [
  'Pedido feito',
  'Documentos entregues',
  'Encaminhada pela UBS',
  'Avaliação biopsicossocial',
  'Laudo pronto',
  'Carteirinha emitida',
] as const;

/** Etapa do pedido da carteirinha e recado para a associada (US-ASSOC-019). Sem dado clínico. */
function Carteirinha({ associada, onClose }: { associada: Associada; onClose: () => void }) {
  const form = useForm({ etapa: associada.carteirinha ?? 1, recado: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/associacoes/associadas/${associada.id}/carteirinha`, { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>Carteirinha {associada.nome ? `· ${associada.nome}` : ''}</SheetTitle>
          <SheetDescription>A pessoa acompanha a etapa e o recado pelo link do portal. Não escreva dado de saúde aqui.</SheetDescription>
        </SheetHeader>
        <form onSubmit={enviar} className="flex flex-col gap-4 px-4 pb-6">
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 text-sm font-medium">Etapa atual</legend>
            <RadioGroup value={String(form.data.etapa)} onValueChange={(v) => form.setData('etapa', Number(v))} className="gap-2">
            {ETAPAS_CARTEIRINHA.map((titulo, i) => {
              const n = i + 1;
              const marcada = form.data.etapa === n;
              return (
                <label key={titulo} htmlFor={`cart-etapa-${n}`} className={`flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 text-sm transition-colors ${marcada ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/50'}`}>
                  <RadioGroupItem value={String(n)} id={`cart-etapa-${n}`} />
                  <span className="tabular-nums text-muted-foreground">{n}</span>
                  <span className={marcada ? 'font-medium' : ''}>{titulo}</span>
                </label>
              );
            })}
            </RadioGroup>
          </fieldset>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="cart-recado">Recado para o associado (opcional)</Label>
            <Input id="cart-recado" maxLength={280} placeholder="Ex.: avaliação marcada para 05/12, às 14h, na policlínica." value={form.data.recado} onChange={(e) => form.setData('recado', e.target.value)} />
            <Erro msg={form.errors.recado} />
          </div>
          <SheetFooter className="flex-row gap-2 px-0">
            <Button type="submit" disabled={form.processing}>Salvar etapa</Button>
            <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
          </SheetFooter>
        </form>
        {associada.carteirinha === 6 && <LancadoNoArgus associada={associada} />}
      </SheetContent>
    </Sheet>
  );
}

/**
 * "Lançado no Argus" (US-ASSOC-010): na etapa da emissão, a pessoa da associação marca que lançou o pedido
 * no sistema do Estado. Sem integração: o sistema só guarda que foi feito, quando e por quem.
 */
function LancadoNoArgus({ associada }: { associada: Associada }) {
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  return (
    <section className="mx-4 mb-6 rounded-lg border border-border p-3 text-sm" data-contract="argus">
      {associada.argus_em ? (
        <Inline gap={2}>
          <Check className="size-4 text-success" aria-hidden />
          <span>Lançado no Argus em {associada.argus_em.split('-').reverse().join('/')}</span>
        </Inline>
      ) : (
        <Stack gap={2}>
          <span>Depois de lançar o pedido no Argus, marque aqui. O sistema não envia nada ao Argus.</span>
          <Button type="button" variant="outline" className="min-h-11 self-start" disabled={ocupado} onClick={() => enviar(`/associacoes/associadas/${associada.id}/carteirinha/argus`)}>Marcar como lançado no Argus</Button>
          <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
        </Stack>
      )}
    </section>
  );
}

/**
 * Cartão do associado no celular (PR U1 · U1-08): a tabela vira lista de cartões abaixo de 768 px.
 * O nome abre a ficha única; as ações ficam em botões de 44 px.
 */
function CartaoAssociado({ a, podeEditar, onArea, onCarteirinha, onDesligar }: {
  a: Associada; podeEditar: boolean; onArea: (a: Associada) => void; onCarteirinha: (a: Associada) => void; onDesligar: (a: Associada) => void;
}) {
  const aceite = a.autorizacoes?.associada === true;
  return (
    <li className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          {a.nome
            ? <Link href={`/associacoes/associados/${a.id}`} className="block truncate text-base font-semibold underline-offset-4 hover:underline">{a.nome}</Link>
            : <span className="text-sm text-muted-foreground">Nome reservado à associação</span>}
          <p className="text-sm tabular-nums text-muted-foreground">{[a.celular, a.cidade].filter(Boolean).join(' · ') || '—'}</p>
        </div>
        <Badge variant={a.situacao === 'ativa' ? 'success' : 'neutral'}>{ROTULO_SITUACAO[a.situacao] ?? a.situacao}</Badge>
      </div>
      <div className="flex flex-wrap gap-1.5">
        {a.mensalidade && <MensalidadeBadge m={a.mensalidade} />}
        {!aceite && a.situacao === 'ativa' && <Badge variant="warning">Aceite pendente</Badge>}
        {a.carteirinha ? <Badge variant="neutral">Laudo · etapa {a.carteirinha} de 6</Badge> : null}
      </div>
      <div className="grid grid-cols-2 gap-2">
        <Button asChild className="min-h-11"><Link href={`/associacoes/associados/${a.id}`}>Abrir ficha</Link></Button>
        {podeEditar && a.situacao === 'ativa' && <Button variant="outline" className="min-h-11" onClick={() => onArea(a)}>Portal</Button>}
        {podeEditar && a.situacao === 'ativa' && <Button variant="outline" className="min-h-11" onClick={() => onCarteirinha(a)}>Carteirinha</Button>}
        {podeEditar && a.situacao === 'ativa' && <Button variant="ghost" className="min-h-11" onClick={() => onDesligar(a)}>Desligar</Button>}
      </div>
    </li>
  );
}

export default function Associadas({ filtros, pode_editar, situacoes, termos, associacoes, associadas, total_no_filtro, contagem_mensalidade: c, atalho }: Props) {
  const [criando, setCriando] = useState(false);
  const [desligando, setDesligando] = useState<Associada | null>(null);
  const [autorizando, setAutorizando] = useState<Associada | null>(null);
  const [area, setArea] = useState<Associada | null>(null);
  const [carteirinha, setCarteirinha] = useState<Associada | null>(null);
  // As associações chegam deferidas e somem por um instante a cada volta do servidor (ex.: erro de
  // validação). Guardar a última lista mantém o formulário aberto, com o que a pessoa digitou e o erro.
  const [opcoes, setOpcoes] = useState<AssociacaoOpcao[] | undefined>(associacoes);
  if (associacoes && associacoes !== opcoes) setOpcoes(associacoes);
  const filtrar = (campo: 'associacao' | 'situacao' | 'mensalidade', valor: string) => {
    const f = { ...filtros, [campo]: valor };
    router.get('/associacoes/associadas', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  const limpar = () => router.get('/associacoes/associadas', {}, { replace: true });
  const variasAssociacoes = (associacoes?.length ?? 0) > 1;
  // KPIs-filtro (canvas AssocAssociadas): a contagem vem do servidor, sem o filtro de mensalidade.
  const lista = associadas ?? [];
  const comFiltro = Object.values(filtros).some(Boolean);
  const kpi = (chave: string, rotulo: string, valor: number, tom: 'default' | 'success' | 'danger' | 'warning') => (
    <KpiCard label={rotulo} value={valor} tone={tom} className="min-h-11" selected={(filtros.mensalidade ?? '') === chave} onClick={() => filtrar('mensalidade', (filtros.mensalidade ?? '') === chave ? '' : chave)} />
  );
  // PR U1 (U1-07) + US-ASSOC-032 (canvas AssocVazios): primeira vez × filtro sem resultado, e a
  // lista vazia sempre diz o próximo passo e tem o botão para dar o passo.
  const vazio = comFiltro ? (
    <VazioSemResultado titulo="Ninguém com estes filtros" descricao="Tire um filtro para ver mais gente." rotulo="Ver todos os associados" onLimpar={limpar} />
  ) : (
    <VazioPrimeiraVez
      icone="users"
      titulo="Nenhum associado ainda"
      descricao="Traga a lista da associação de uma planilha ou do WhatsApp, ou cadastre uma pessoa agora."
      acao={pode_editar ? (
        <div className="flex flex-col gap-2 sm:flex-row">
          <Button asChild className="min-h-11"><Link href="/associacoes/associados/importar"><Upload className="size-4" aria-hidden="true" /> Importar associados</Link></Button>
          <Button variant="outline" className="min-h-11" onClick={() => setCriando(true)} disabled={!opcoes}><Plus className="size-4" aria-hidden="true" /> Cadastrar um associado</Button>
        </div>
      ) : <p className="text-sm text-muted-foreground">Peça a quem cadastra na diretoria para incluir os associados.</p>}
    />
  );

  return (
    <div data-screen-label="Associação · Associados">
      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="associadas"
          title="Associados"
          subtitle="Quem faz parte da associação"
          badges={{ associadas: lista.length || null }}
          actions={pode_editar ? (
            <div className="flex flex-wrap gap-2">
              {opcoes?.length === 1 && opcoes[0] && <Button variant="outline" asChild className="min-h-11"><Link href={`/associacoes/${opcoes[0].id}/cadastro-pelo-link`}><QrCode className="size-4" aria-hidden="true" /> Cadastro pelo QR</Link></Button>}
              <Button variant="outline" asChild className="min-h-11"><Link href="/associacoes/associados/importar"><Upload className="size-4" aria-hidden="true" /> Importar</Link></Button>
              <Button className="min-h-11" onClick={() => setCriando(true)} disabled={!opcoes}><Plus className="size-4" aria-hidden="true" /> Cadastrar associado</Button>
            </div>
          ) : undefined}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        {atalho && (
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-primary/30 bg-primary/5 px-3 py-2" role="status" data-contract="atalho-inicio">
            <span className="text-sm font-medium">{atalho}</span>
            <Button variant="ghost" className="min-h-11" onClick={limpar}>Ver todos</Button>
          </div>
        )}
        <Grid fit="sm" gap={3} data-contract="kpis-mensalidade">
          {kpi('', 'Todos', c?.todas ?? lista.length, 'default')}
          {c !== null && kpi('em_dia', 'Em dia', c?.em_dia ?? 0, 'success')}
          {c !== null && kpi('inadimplentes', 'Com atraso', c?.atrasada ?? 0, 'danger')}
          {c !== null && kpi('sem_mensalidade', 'Sem mensalidade', c?.sem_mensalidade ?? 0, 'warning')}
        </Grid>
        <div data-contract="filtros" className="flex flex-wrap gap-3">
          <DeferredComErro data="associacoes" titulo="Não foi possível carregar as associações." fallback={<Skeleton className="h-9 w-56" />}>
            <div className={variasAssociacoes ? 'flex w-full flex-col gap-1.5 sm:w-64' : 'hidden'}>
              <Label>Associação</Label>
              <Select value={filtros.associacao || TODAS} onValueChange={(v) => filtrar('associacao', v === TODAS ? '' : v)}>
                <SelectTrigger aria-label="Filtrar por associação" className="min-h-11"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={TODAS}>Todas as associações</SafeSelectItem>
                  {(associacoes ?? []).map((a) => <SafeSelectItem key={a.id} value={String(a.id)}>{a.nome}</SafeSelectItem>)}
                </SelectContent>
              </Select>
            </div>
          </DeferredComErro>
          <div className="flex w-full flex-col gap-1.5 sm:w-48">
            <Label>Situação</Label>
            <Select value={filtros.situacao || TODAS} onValueChange={(v) => filtrar('situacao', v === TODAS ? '' : v)}>
              <SelectTrigger aria-label="Filtrar por situação" className="min-h-11"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SafeSelectItem value={TODAS}>Todos</SafeSelectItem>
                {situacoes.map((s) => <SafeSelectItem key={s} value={s}>{ROTULO_SITUACAO[s] ?? s}</SafeSelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
        <div data-contract="lista">
          <DeferredComErro data="associadas" titulo="Não foi possível carregar os associados." fallback={<Skeleton className="h-40 w-full" />}>
            {lista.length === 0 ? vazio : (
              <>
                {(total_no_filtro ?? 0) > 500 && (
                  <p role="status" className="mb-3 rounded-lg border border-border bg-muted p-3 text-sm">
                    Aqui aparecem os 500 mais novos, de {(total_no_filtro ?? 0).toLocaleString('pt-BR')}. <Link href="/associacoes/gestao/associados" className="font-medium text-primary underline-offset-4 hover:underline">Ver todos, com busca e planilha</Link>
                  </p>
                )}
                <ul className="flex flex-col gap-3 md:hidden" aria-label="Associados">
                  {lista.map((a) => (
                    <CartaoAssociado key={a.id} a={a} podeEditar={pode_editar} onArea={setArea} onCarteirinha={setCarteirinha} onDesligar={setDesligando} />
                  ))}
                </ul>
                <div className="hidden md:block">
                  <DataTable<Associada>
                    columns={colunas(pode_editar, termos, setDesligando, setAutorizando, setArea, setCarteirinha, variasAssociacoes)}
                    data={lista}
                    caption="Associados"
                    rowKey={(a) => a.id}
                    emptyMessage="Ninguém com estes filtros."
                  />
                </div>
              </>
            )}
          </DeferredComErro>
        </div>
      </div>
      {criando && opcoes && <NovaAssociada associacoes={opcoes} termos={termos} onClose={() => setCriando(false)} />}
      {desligando && <Desligar associada={desligando} onClose={() => setDesligando(null)} />}
      {autorizando && <Autorizacoes associada={autorizando} termos={termos} onClose={() => setAutorizando(null)} />}
      {area && <AreaDaAssociada associada={area} onClose={() => setArea(null)} />}
      {carteirinha && <Carteirinha associada={carteirinha} onClose={() => setCarteirinha(null)} />}
    </div>
  );
}

Associadas.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Associados')}>{page}</AppShellV2>;