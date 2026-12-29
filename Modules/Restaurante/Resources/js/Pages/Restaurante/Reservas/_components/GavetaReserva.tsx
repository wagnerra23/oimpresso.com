// Gavetas de Reservas (PT-02), no desenho do protótipo `restaurante-operacao.jsx` (cfg-reservas):
//  · NovaReserva — local, cliente, correspondente, mesa e garçom do local, início, fim e nota (UC-RESV-05). As opções
//    vêm de GET /bookings/create (JSON), as mesmas que a Blade monta; o store confere cada id de novo.
//  · DetalheReserva — o que foi reservado, "Mudar situação" (PUT /bookings/{id}) e "Excluir" (DELETE), UC-RESV-06/07.
// A reserva não tem edição além da situação, nem no legado. Enviar notificação ao cliente segue na tela clássica.
import { router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Check, ChevronsUpDown, ExternalLink, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/Components/ui/alert-dialog';
import { Inline, Stack } from '@/Components/layout';
import type { Reserva } from '../Index';

type Erros = Record<string, string>;
type Lista = Record<string, string>;
interface Opcoes { clientes: Lista; correspondentes: Lista; por_local: Record<string, { mesas: Lista | []; garcons: Lista | [] }> }

const SITUACOES: { k: string; rotulo: string; tom: 'info' | 'warning' | 'success' | 'outline' }[] = [
  { k: 'waiting', rotulo: 'Aguardando', tom: 'warning' },
  { k: 'booked', rotulo: 'Reservado', tom: 'info' },
  { k: 'completed', rotulo: 'Concluída', tom: 'success' },
  { k: 'cancelled', rotulo: 'Cancelada', tom: 'outline' },
];
/** O Select do Radix não aceita item de valor vazio (§5 2026-06-29). */
const NENHUM = '__nenhum__';

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
const cabecalhos = () => ({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' });

/** Chama um endpoint JSON de /bookings e devolve os erros por campo (vazio = gravou). */
async function chamarReserva(url: string, method: 'POST' | 'PUT' | 'DELETE', corpo?: object): Promise<Erros> {
  const r = await fetch(url, { method, credentials: 'same-origin', headers: cabecalhos(), body: corpo ? JSON.stringify(corpo) : undefined }).catch(() => null);
  const json = (await r?.json().catch(() => null)) as { success?: number | boolean; msg?: string; errors?: Record<string, string[]> } | null;
  if (r?.status === 422 && json?.errors) return Object.fromEntries(Object.entries(json.errors).map(([k, v]) => [k, v[0] ?? '']));
  if (!r?.ok || !json?.success) return { geral: json?.msg ?? 'Não foi possível salvar a reserva.' };
  return {};
}

const entradas = (l?: Lista | []) => Object.entries(l ?? {});
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-sm text-destructive">{msg}</p> : null);

function Escolha({ id, rotulo, valor, opcoes, onChange, vazio, erro }: { id: string; rotulo: string; valor: string; opcoes: [string, string][]; onChange: (v: string) => void; vazio?: string; erro?: string }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor || NENHUM} onValueChange={(v) => onChange(v === NENHUM ? '' : v)}>
        <SelectTrigger id={id} aria-invalid={Boolean(erro)}><SelectValue /></SelectTrigger>
        <SelectContent>
          {vazio && <SelectItem value={NENHUM}>{vazio}</SelectItem>}
          {opcoes.map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}
        </SelectContent>
      </Select>
      <Erro msg={erro} />
    </Stack>
  );
}

export function NovaReserva({ aberta, locais, onClose }: { aberta: boolean; locais: Lista; onClose: () => void }) {
  const opcoesLocal = entradas(locais).filter(([k]) => Boolean(k));
  const [op, setOp] = useState<Opcoes | null>(null);
  const [f, setF] = useState({ location_id: '', contact_id: '', correspondent: '', res_table_id: '', res_waiter_id: '', booking_start: '', booking_end: '', booking_note: '' });
  const [buscaAberta, setBuscaAberta] = useState(false);
  const [erros, setErros] = useState<Erros>({});
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    if (!aberta) return;
    setF((x) => ({ ...x, location_id: x.location_id || (opcoesLocal.length === 1 ? (opcoesLocal[0]?.[0] ?? '') : '') }));
    if (op) return;
    fetch('/bookings/create', { credentials: 'same-origin', headers: cabecalhos() })
      .then((r) => (r.ok ? r.json() : Promise.reject()))
      .then(setOp)
      .catch(() => setErros({ geral: 'Não foi possível carregar clientes e mesas.' }));
  }, [aberta]); // eslint-disable-line react-hooks/exhaustive-deps

  const muda = (campo: keyof typeof f, v: string) => setF((x) => ({ ...x, [campo]: v, ...(campo === 'location_id' ? { res_table_id: '', res_waiter_id: '' } : {}) }));
  const doLocal = op?.por_local[f.location_id];
  const clientes = entradas(op?.clientes);

  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    setSalvando(true);
    const erro = await chamarReserva('/bookings', 'POST', { ...f, correspondent: f.correspondent || null, res_table_id: f.res_table_id || null, res_waiter_id: f.res_waiter_id || null });
    setSalvando(false);
    setErros(erro);
    if (Object.keys(erro).length) return;
    setF((x) => ({ ...x, contact_id: '', correspondent: '', res_table_id: '', res_waiter_id: '', booking_start: '', booking_end: '', booking_note: '' }));
    onClose();
    router.reload({ only: ['reservas'] });
  };

  return (
    <Sheet open={aberta} onOpenChange={(v) => { if (!v) onClose(); }}>
      <SheetContent className="w-full sm:max-w-[760px]">
        <form onSubmit={salvar} className="flex h-full flex-col">
          <SheetHeader>
            <SheetTitle>Nova reserva</SheetTitle>
            <SheetDescription>Mesa e garçom aparecem conforme o local.</SheetDescription>
          </SheetHeader>
          <Stack gap={4} className="flex-1 overflow-y-auto px-4">
            {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
            <Escolha id="res-local" rotulo="Local" valor={f.location_id} opcoes={opcoesLocal} onChange={(v) => muda('location_id', v)} vazio="Escolha o local" erro={erros.location_id} />
            <Stack gap={1}>
              <Label htmlFor="res-cliente">Cliente</Label>
              <Popover open={buscaAberta} onOpenChange={setBuscaAberta}>
                <PopoverTrigger asChild>
                  <Button id="res-cliente" type="button" variant="outline" role="combobox" aria-expanded={buscaAberta} aria-invalid={Boolean(erros.contact_id)} className="justify-between font-normal">
                    {op?.clientes[f.contact_id] ?? (op ? 'Escolha o cliente' : 'Carregando clientes…')}
                    <ChevronsUpDown className="size-4 opacity-50" />
                  </Button>
                </PopoverTrigger>
                <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
                  <Command>
                    <CommandInput placeholder="Buscar cliente" />
                    <CommandList>
                      <CommandEmpty>Nenhum cliente com esse nome.</CommandEmpty>
                      {clientes.map(([id, nome]) => (
                        <CommandItem key={id} value={`${nome} ${id}`} onSelect={() => { muda('contact_id', id); setBuscaAberta(false); }}>
                          <Check className={f.contact_id === id ? 'size-4' : 'size-4 opacity-0'} /> {nome}
                        </CommandItem>
                      ))}
                    </CommandList>
                  </Command>
                </PopoverContent>
              </Popover>
              <Erro msg={erros.contact_id} />
            </Stack>
            <Escolha id="res-corresp" rotulo="Correspondente" valor={f.correspondent} opcoes={entradas(op?.correspondentes)} onChange={(v) => muda('correspondent', v)} vazio="Nenhum" erro={erros.correspondent} />
            {entradas(doLocal?.mesas).length > 0 && (
              <Escolha id="res-mesa" rotulo="Mesa" valor={f.res_table_id} opcoes={entradas(doLocal?.mesas)} onChange={(v) => muda('res_table_id', v)} vazio="Sem mesa" erro={erros.res_table_id} />
            )}
            {entradas(doLocal?.garcons).length > 0 && (
              <Escolha id="res-garcom" rotulo="Garçom" valor={f.res_waiter_id} opcoes={entradas(doLocal?.garcons)} onChange={(v) => muda('res_waiter_id', v)} vazio="Sem garçom" erro={erros.res_waiter_id} />
            )}
            <Inline gap={4} wrap>
              <Stack gap={1} className="min-w-56 flex-1">
                <Label htmlFor="res-inicio">Início</Label>
                <Input id="res-inicio" type="datetime-local" value={f.booking_start} onChange={(e) => muda('booking_start', e.target.value)} aria-invalid={Boolean(erros.booking_start)} />
                <Erro msg={erros.booking_start} />
              </Stack>
              <Stack gap={1} className="min-w-56 flex-1">
                <Label htmlFor="res-fim">Fim</Label>
                <Input id="res-fim" type="datetime-local" value={f.booking_end} onChange={(e) => muda('booking_end', e.target.value)} aria-invalid={Boolean(erros.booking_end)} />
                <Erro msg={erros.booking_end} />
              </Stack>
            </Inline>
            <Stack gap={1}>
              <Label htmlFor="res-nota">Nota do cliente</Label>
              <Textarea id="res-nota" rows={3} value={f.booking_note} onChange={(e) => muda('booking_note', e.target.value)} />
              <Erro msg={erros.booking_note} />
            </Stack>
          </Stack>
          <SheetFooter className="flex-row justify-end gap-2">
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={salvando || !op}>{salvando ? 'Salvando…' : 'Salvar'}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

const quandoCompleto = (iso: string) => new Date(iso.replace(' ', 'T')).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export function DetalheReserva({ reserva, onClose }: { reserva: Reserva | null; onClose: () => void }) {
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [confirmar, setConfirmar] = useState(false);
  useEffect(() => { setErro(''); setConfirmar(false); }, [reserva?.id]);
  if (!reserva) return null;
  const atual = SITUACOES.find((s) => s.k === reserva.situacao);

  const agir = async (method: 'PUT' | 'DELETE', corpo?: object) => {
    setOcupado(true);
    const e = await chamarReserva(`/bookings/${reserva.id}`, method, corpo);
    setOcupado(false);
    if (Object.keys(e).length) { setErro(Object.values(e)[0] ?? ''); return; }
    if (method === 'DELETE') onClose();
    router.reload({ only: ['reservas'] });
  };

  const pares: [string, string | null][] = [
    ['Local', reserva.local], ['Mesa', reserva.mesa], ['Garçom', reserva.atendente], ['Correspondente', reserva.correspondente],
    ['Início', quandoCompleto(reserva.inicio)], ['Fim', quandoCompleto(reserva.fim)],
  ];

  return (
    <Sheet open onOpenChange={(v) => { if (!v) onClose(); }}>
      <SheetContent className="w-full sm:max-w-[760px]">
        <SheetHeader>
          <SheetTitle>{reserva.cliente}</SheetTitle>
          <SheetDescription><Badge variant={atual?.tom ?? 'outline'}>{atual?.rotulo ?? reserva.situacao}</Badge></SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="flex-1 overflow-y-auto px-4">
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            {pares.map(([k, v]) => <div key={k} className="contents"><dt className="text-muted-foreground">{k}</dt><dd>{v || '—'}</dd></div>)}
          </dl>
          {reserva.nota && <Stack gap={1}><span className="text-muted-foreground">Nota do cliente</span><p className="whitespace-pre-line">{reserva.nota}</p></Stack>}
          <Stack gap={2}>
            <span className="font-medium">Mudar situação</span>
            <Inline gap={2} wrap role="group" aria-label="Mudar situação">
              {SITUACOES.map((s) => (
                <Button key={s.k} size="sm" variant={s.k === reserva.situacao ? 'default' : 'outline'} aria-pressed={s.k === reserva.situacao}
                  disabled={ocupado || s.k === reserva.situacao} onClick={() => agir('PUT', { booking_status: s.k })}>{s.rotulo}</Button>
              ))}
            </Inline>
          </Stack>
        </Stack>
        <SheetFooter className="flex-row justify-between gap-2">
          <Button variant="outline" className="text-destructive" disabled={ocupado} onClick={() => setConfirmar(true)}><Trash2 className="size-4" /> Excluir reserva</Button>
          <Button asChild variant="ghost"><a href="/bookings?classico=1"><ExternalLink className="size-4" /> Enviar notificação na tela clássica</a></Button>
        </SheetFooter>
        <AlertDialog open={confirmar} onOpenChange={setConfirmar}>
          <AlertDialogContent>
            <AlertDialogHeader>
              <AlertDialogTitle>Excluir a reserva de {reserva.cliente}?</AlertDialogTitle>
              <AlertDialogDescription>A reserva sai do calendário e da lista. Isso não pode ser desfeito.</AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
              <AlertDialogCancel>Cancelar</AlertDialogCancel>
              <AlertDialogAction onClick={() => agir('DELETE')}>Excluir</AlertDialogAction>
            </AlertDialogFooter>
          </AlertDialogContent>
        </AlertDialog>
      </SheetContent>
    </Sheet>
  );
}
