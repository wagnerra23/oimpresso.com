// Loja/ValePresente — Vale-presente (/loja/vales-presente). Chave `vale_presente` (UC-VLOJ-220 a 226).
// Vender, consultar o saldo, imprimir, ver o extrato e cancelar. O código inteiro só aparece logo depois de vender e no papel.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

export interface Vale {
  id: number; final: string; valor: number; saldo: number; validade: string | null; para: string | null; comprador: string | null; vendido_em: string;
  situacao: 'valendo' | 'usado' | 'vencido' | 'cancelado';
}
interface Movimento { tipo: string; valor: number; quando: string; venda: string | null; quem: string | null }
interface Vendido { id: number; codigo: string; valor: number; validade: string | null }
export interface ValePresenteProps {
  vales: Vale[]; busca: string; totais: { valendo: number; vencido: number }; recebidoHoje: { forma: string; valor: number }[];
  /** Vendido sem turno aberto: fica fora do fechamento do caixa. */
  foraDoTurno: { forma: string; valor: number }[];
  formas: Record<string, string>; lojas: Record<string, string>; contas: Record<string, string> | null; podeCancelar: boolean;
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');
const primeiro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';
const SITUACAO = { valendo: ['success', 'Valendo'], usado: ['neutral', 'Todo usado'], vencido: ['warning', 'Vencido'], cancelado: ['neutral', 'Cancelado'] } as const;
const MOVIMENTO: Record<string, string> = { emissao: 'Vendido', uso: 'Usado', estorno: 'Voltou para o vale', cancelamento: 'Cancelado e devolvido' };
const SEM_CONTA = 'SEM_CONTA';

export default function ValePresente(p: ValePresenteProps) {
  const lojas = Object.entries(p.lojas);
  const formas = Object.entries(p.formas);
  const novo = { valor: 0, metodo: formas[0]?.[0] ?? '', location_id: lojas[0]?.[0] ?? '', validade: '', para: '', account_id: SEM_CONTA };
  const [form, setForm] = useState<typeof novo | null>(null);
  const [vendido, setVendido] = useState<Vendido | null>(null);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [ocupado, setOcupado] = useState(false);
  const [busca, setBusca] = useState(p.busca);
  const [codigo, setCodigo] = useState('');
  const [resposta, setResposta] = useState<{ ok: boolean; texto: string } | null>(null);
  const [aberto, setAberto] = useState<{ vale: Vale; movimentos: Movimento[] | null } | null>(null);
  const [devolverEm, setDevolverEm] = useState(novo.metodo);

  async function vender() {
    if (!form || ocupado) return;
    setOcupado(true);
    const r = await enviarJson<Vendido>('/loja/vales-presente', {
      ...form, validade: form.validade || null, para: form.para.trim() || null, account_id: form.account_id === SEM_CONTA ? null : Number(form.account_id),
    });
    setOcupado(false);
    if (!r.ok) { setErros(r.erros); return; }
    setErros({}); setForm(null); setVendido(r.dados);
    router.reload({ only: ['vales', 'totais', 'recebidoHoje', 'foraDoTurno'] });
  }

  async function consultar() {
    if (!codigo.trim()) return;
    const r = await enviarJson<{ codigo: string; saldo: number; validade: string | null }>('/loja/vales-presente/saldo', { codigo });
    setResposta(r.ok
      ? { ok: true, texto: `Saldo de ${brl(r.dados.saldo)}${r.dados.validade ? `, para usar até ${dia(r.dados.validade)}` : ', sem data para usar'}.` }
      : { ok: false, texto: primeiro(r.erros) });
  }

  function abrir(vale: Vale) {
    setErros({}); setAberto({ vale, movimentos: null });
    fetch(`/loja/vales-presente/${vale.id}/extrato`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? (r.json() as Promise<{ movimentos: Movimento[] }>) : Promise.reject(new Error(String(r.status)))))
      .then((j) => setAberto((a) => (a?.vale.id === vale.id ? { vale, movimentos: j.movimentos } : a)))
      .catch(() => setErros({ geral: 'Não deu para abrir o extrato. Tente de novo.' }));
  }

  async function cancelar(vale: Vale) {
    setOcupado(true);
    const r = await enviarJson<{ devolver: number }>(`/loja/vales-presente/${vale.id}/cancelar`, { metodo: devolverEm });
    setOcupado(false);
    if (!r.ok) { setErros(r.erros); return; }
    setAberto(null); setResposta({ ok: true, texto: `Vale cancelado. Devolva ${brl(r.dados.devolver)} em ${p.formas[devolverEm] ?? devolverEm}.` });
    router.reload({ only: ['vales', 'totais', 'recebidoHoje', 'foraDoTurno'] });
  }

  const campo = (id: string, rotulo: string, filho: ReactNode, erro?: string) => (
    <Stack gap={1} align="stretch">
      <Label htmlFor={id}>{rotulo}</Label>
      {filho}
      {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
    </Stack>
  );
  const escolha = (id: string, valor: string, set: (v: string) => void, itens: [string, string][]) => (
    <Select value={valor} onValueChange={set}>
      <SelectTrigger id={id}><SelectValue /></SelectTrigger>
      <SelectContent>{itens.map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}</SelectContent>
    </Select>
  );

  return (
    <>
      <Head title="Vale-presente" />
      <PageHeader
        title="Vale-presente" subtitle="O dinheiro entra agora e a peça sai depois: até lá, o saldo é o que a loja deve."
        actions={<Button onClick={() => { setErros({}); setVendido(null); setForm(novo); }}>Vender vale</Button>}
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {vendido && (
          <Card data-testid="vale-vendido">
            <CardContent className="py-4">
              <Inline gap={3} justify="between" wrap>
                <Stack gap={1} align="start">
                  <p role="status" className="font-medium">Vale de {brl(vendido.valor)} vendido</p>
                  <p className="font-mono text-lg">{vendido.codigo}</p>
                  <p className="text-xs text-muted-foreground">Imprima agora: depois, a lista mostra só o final do código.</p>
                </Stack>
                <Button asChild><a href={`/loja/vales-presente/${vendido.id}/papel`} target="_blank" rel="noopener noreferrer">Imprimir vale</a></Button>
              </Inline>
            </CardContent>
          </Card>
        )}

        <Grid fit="sm" gap={3}>
          <KpiCard label="A loja deve em vales" value={brl(p.totais.valendo)} />
          <KpiCard label="Vencido sem uso" value={brl(p.totais.vencido)} />
          <KpiCard label="Recebido hoje em vales" value={brl(p.recebidoHoje.reduce((s, f) => s + f.valor, 0))} />
        </Grid>
        {p.recebidoHoje.length > 0 && (
          <p className="text-sm text-muted-foreground">
            Hoje: {p.recebidoHoje.map((f) => `${f.forma} ${brl(f.valor)}`).join(' · ')}.{' '}
            {p.foraDoTurno.length === 0
              ? 'Já está no turno do caixa de quem recebeu.'
              : `Recebido sem turno aberto: ${p.foraDoTurno.map((f) => `${f.forma} ${brl(f.valor)}`).join(' · ')}. Some à parte ao contar a gaveta.`}
          </p>
        )}

        <Card>
          <CardHeader><CardTitle className="text-base">Consultar saldo</CardTitle></CardHeader>
          <CardContent>
            <form onSubmit={(e) => { e.preventDefault(); void consultar(); }}>
              <Inline gap={2} wrap>
                <Input aria-label="Código do vale" className="max-w-xs font-mono" autoComplete="off" placeholder="VP-0000-0000-0000" value={codigo} onChange={(e) => setCodigo(e.target.value)} />
                <Button type="submit" variant="outline" disabled={!codigo.trim()}>Consultar</Button>
              </Inline>
            </form>
            {resposta && <p role={resposta.ok ? 'status' : 'alert'} className={'mt-2 text-sm ' + (resposta.ok ? 'text-foreground' : 'text-destructive')}>{resposta.texto}</p>}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">Vales vendidos</CardTitle>
              <form onSubmit={(e) => { e.preventDefault(); router.get('/loja/vales-presente', busca.trim() ? { q: busca.trim() } : {}, { preserveState: true }); }}>
                <Input type="search" aria-label="Buscar vale" placeholder="Nome ou final do código" value={busca} onChange={(e) => setBusca(e.target.value)} />
              </form>
            </Inline>
          </CardHeader>
          <CardContent>
            {p.vales.length === 0
              ? <EmptyState icon="gift" title={p.busca ? 'Nenhum vale com essa busca' : 'Nenhum vale vendido'} description={p.busca ? 'Tente o nome de quem comprou ou os quatro últimos sinais do código.' : 'Use "Vender vale" quando alguém quiser dar um presente sem escolher a peça.'} />
              : (
                <ul className="divide-y divide-border">
                  {p.vales.map((v) => (
                    <li key={v.id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <Inline gap={2} wrap>
                            <span className="font-mono font-medium">final {v.final}</span>
                            <Badge variant={SITUACAO[v.situacao][0]}>{SITUACAO[v.situacao][1]}</Badge>
                          </Inline>
                          <span className="text-xs text-muted-foreground">
                            Vendido em {dia(v.vendido_em)}{v.comprador ? ` a ${v.comprador}` : ''}{v.para ? `, para ${v.para}` : ''}{v.validade ? `, usar até ${dia(v.validade)}` : ''}
                          </span>
                        </Stack>
                        <Inline gap={3}>
                          <span className="text-sm tabular-nums">{brl(v.saldo)} de {brl(v.valor)}</span>
                          <Button variant="outline" size="sm" aria-label={`Abrir o vale final ${v.final}`} onClick={() => abrir(v)}>Abrir</Button>
                        </Inline>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
          </CardContent>
        </Card>
      </Stack>

      <Sheet open={form !== null} onOpenChange={(a) => { if (!a) setForm(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>Vender vale-presente</SheetTitle>
            <SheetDescription>Quem tiver o código usa o saldo, em uma ou mais compras. Não entra no faturamento de hoje.</SheetDescription>
          </SheetHeader>
          {form && (
            <Stack gap={3} align="stretch" className="px-4">
              {campo('vale-valor', 'Valor (R$)', <NumericInputPtBR id="vale-valor" precision={2} value={form.valor} onChange={(n) => setForm({ ...form, valor: n })} />, erros.valor)}
              {campo('vale-metodo', 'Como pagou', escolha('vale-metodo', form.metodo, (v) => setForm({ ...form, metodo: v }), formas), erros.metodo)}
              {lojas.length > 1 && campo('vale-loja', 'Loja', escolha('vale-loja', form.location_id, (v) => setForm({ ...form, location_id: v }), lojas), erros.location_id)}
              {p.contas && campo('vale-conta', 'Conta', escolha('vale-conta', form.account_id, (v) => setForm({ ...form, account_id: v }), [[SEM_CONTA, 'Sem conta'], ...Object.entries(p.contas)]), erros.account_id)}
              {campo('vale-para', 'Para quem é (opcional)', <Input id="vale-para" maxLength={120} value={form.para} onChange={(e) => setForm({ ...form, para: e.target.value })} />, erros.para)}
              {campo('vale-validade', 'Usar até (opcional)', <Input id="vale-validade" type="date" value={form.validade} onChange={(e) => setForm({ ...form, validade: e.target.value })} />, erros.validade)}
              {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setForm(null)}>Voltar</Button>
            <Button disabled={ocupado || !form || form.valor <= 0} onClick={() => void vender()}>{ocupado ? 'Gravando…' : 'Receber e gerar o vale'}</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>

      <Sheet open={aberto !== null} onOpenChange={(a) => { if (!a) setAberto(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>Vale final {aberto?.vale.final}</SheetTitle>
            <SheetDescription>{aberto ? `${brl(aberto.vale.saldo)} de saldo` : ''}</SheetDescription>
          </SheetHeader>
          {aberto && (
            <Stack gap={4} align="stretch" className="px-4">
              <ul className="divide-y divide-border">
                {(aberto.movimentos ?? []).map((m, i) => (
                  <li key={i} className="py-2 text-sm">
                    <Inline gap={2} justify="between">
                      <span>{MOVIMENTO[m.tipo] ?? m.tipo}{m.venda ? ` na venda ${m.venda}` : ''} · {dia(m.quando)}{m.quem ? ` · ${m.quem}` : ''}</span>
                      <span className="tabular-nums">{brl(m.valor)}</span>
                    </Inline>
                  </li>
                ))}
              </ul>
              {aberto.vale.situacao !== 'cancelado' && (
                <Button variant="outline" asChild><a href={`/loja/vales-presente/${aberto.vale.id}/papel`} target="_blank" rel="noopener noreferrer">Imprimir de novo</a></Button>
              )}
              {aberto.vale.saldo > 0 && aberto.vale.situacao !== 'cancelado' && (
                <Stack gap={2} align="stretch" className="rounded-md border border-border p-3">
                  <p className="text-sm">Cancelar devolve {brl(aberto.vale.saldo)} a quem comprou, e o código para de valer.</p>
                  {campo('vale-devolver', 'Devolver em', escolha('vale-devolver', devolverEm, setDevolverEm, formas))}
                  <Button variant="destructive" disabled={!p.podeCancelar || ocupado} title={p.podeCancelar ? undefined : 'Só quem pode excluir venda cancela um vale.'} onClick={() => void cancelar(aberto.vale)}>
                    Cancelar vale
                  </Button>
                  {!p.podeCancelar && <p className="text-xs text-muted-foreground">Só quem pode excluir venda cancela um vale.</p>}
                </Stack>
              )}
              {primeiro(erros) && <p role="alert" className="text-sm text-destructive">{primeiro(erros)}</p>}
            </Stack>
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

ValePresente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
