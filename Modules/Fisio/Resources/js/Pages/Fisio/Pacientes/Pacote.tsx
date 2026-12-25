// @memcofre
//   tela: /fisio/pacientes/{id}/pacote
//   module: Fisio
//   stories: US-FISIO-021 (UC-FPK-01..06, UC-FPK-10 comprovante) · US-FISIO-020 · US-FISIO-022 (UC-FPK-07..09, UC-FPK-11..13)
//   permissao: fisio.access · abrir pacote, registrar e devolver sessão, vender e renovar exigem fisio.editar
//
// Aba "Pacote e cobrança" da ficha (fonte: prototipo-ui/cowork/Wagner/prototipos/fisio/Financeiro.dc.html).
// Sessões são do Fisio. Títulos e nota são LEITURA do Financeiro e do NFSe pelas vendas do pacote;
// esta tela não grava valor. "Renovar pacote" leva à venda do núcleo com paciente, serviço e
// origem do pacote (US-FISIO-022); ao finalizar a venda, as sessões entram sozinhas no saldo.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Printer } from 'lucide-react';
import FisioPacienteHeader from '../_components/FisioPacienteHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { FieldError } from '@/Components/ui/field-state';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

interface Sessao { id: number; n: number; data: string | null; nota: string | null; estornada: boolean }
interface VendaDoPacote { acao: 'vender' | 'renovar'; link: string; com_servico: boolean }
interface PacoteAtual {
  id: number; title: string; sessions_total: number; contratadas: number; usadas: number; saldo: number;
  validade: string | null; tem_venda: boolean; venda: VendaDoPacote; sessoes: Sessao[];
}
interface Servico { id: number; nome: string }
interface Titulo { id: number; numero: string; status: string; valor: string; vencimento: string | null; forma: string | null }
interface Nota { numero: string | null; status: string; erro: string | null }
interface Venda { id: number; numero: string | null; data: string; valor: string }
interface Props {
  paciente: { id: number; nome: string | null };
  pode_editar: boolean;
  pacote?: PacoteAtual | null;
  cobranca?: Titulo[];
  nota?: Nota | null;
  vendas?: Venda[];
  servicos?: Servico[];
}

const data = (d: string | null) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString('pt-BR') : '—');
const moeda = (v: string) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
// Rótulos em português para o estado que vem cru do Financeiro e do NFSe (só apresentação;
// estado desconhecido aparece como veio).
// Estados de fin_titulos (enum aberto · parcial · quitado · cancelado).
const ROTULO_TITULO: Record<string, string> = { aberto: 'em aberto', parcial: 'pago em parte', quitado: 'pago', cancelado: 'cancelado' };
const ROTULO_NOTA: Record<string, string> = { emitida: 'autorizada', erro: 'rejeitada', processando: 'enviando', rascunho: 'rascunho', cancelada: 'cancelada' };
const ERROS_PACOTE = ['title', 'sessions_total', 'valid_until', 'product_id'] as const;

function AbrirPacote({ pacienteId, servicos }: { pacienteId: number; servicos: Servico[] }) {
  const form = useForm<{ title: string; sessions_total: number; sessions_per_week: number; valid_until: string; product_id: number | null }>(
    { title: '', sessions_total: 10, sessions_per_week: 2, valid_until: '', product_id: null },
  );
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/fisio/pacientes/${pacienteId}/pacotes`, { preserveScroll: true });
  };
  return (
    <form onSubmit={enviar} className="grid gap-3 sm:grid-cols-4">
      <div className="grid gap-1 sm:col-span-2"><Label htmlFor="pac-titulo">Nome do pacote</Label>
        <Input id="pac-titulo" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder="10 sessões · 2× por semana"
          aria-invalid={form.errors.title ? true : undefined} aria-describedby={form.errors.title ? 'pac-titulo-erro' : undefined} />
        <FieldError id="pac-titulo-erro">{form.errors.title}</FieldError></div>
      <div className="grid gap-1"><Label htmlFor="pac-sessoes">Sessões</Label>
        <Input id="pac-sessoes" type="number" min={1} max={200} value={form.data.sessions_total} onChange={(e) => form.setData('sessions_total', Number(e.target.value))}
          aria-invalid={form.errors.sessions_total ? true : undefined} aria-describedby={form.errors.sessions_total ? 'pac-sessoes-erro' : undefined} />
        <FieldError id="pac-sessoes-erro">{form.errors.sessions_total}</FieldError></div>
      <div className="grid gap-1"><Label htmlFor="pac-validade">Validade</Label>
        <Input id="pac-validade" type="date" value={form.data.valid_until} onChange={(e) => form.setData('valid_until', e.target.value)}
          aria-invalid={form.errors.valid_until ? true : undefined} aria-describedby={form.errors.valid_until ? 'pac-validade-erro' : undefined} />
        <FieldError id="pac-validade-erro">{form.errors.valid_until}</FieldError></div>
      <div className="grid gap-1 sm:col-span-4"><Label htmlFor="pac-servico">Serviço vendido (para renovar pela venda)</Label>
        <Select value={form.data.product_id === null ? 'nenhum' : String(form.data.product_id)}
          onValueChange={(v) => form.setData('product_id', v === 'nenhum' ? null : Number(v))}>
          <SelectTrigger id="pac-servico"><SelectValue placeholder="Escolha o serviço" /></SelectTrigger>
          <SelectContent>
            <SelectItem value="nenhum">Sem serviço: a venda abre só com o paciente</SelectItem>
            {servicos.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.nome}</SelectItem>)}
          </SelectContent>
        </Select>
        <FieldError>{form.errors.product_id}</FieldError></div>
      {/* Erro que não é de um campo do formulário continua visível aqui. */}
      <FieldError className="sm:col-span-4">{Object.entries(form.errors).find(([k]) => !(ERROS_PACOTE as readonly string[]).includes(k))?.[1]}</FieldError>
      <div className="sm:col-span-4"><Button type="submit" disabled={form.processing}>Abrir pacote</Button></div>
    </form>
  );
}

function Sessoes({ pacote, podeEditar }: { pacote: PacoteAtual; podeEditar: boolean }) {
  // Só apresentação: diálogo do DS no lugar do window.prompt e confirmação antes de baixar o saldo.
  // Os POSTs, o payload e o cálculo do saldo (no servidor) são os mesmos de antes.
  const { pedir, dialogo } = useConfirmarAcao();
  const devolver = (s: Sessao) =>
    pedir({
      titulo: `Devolver a sessão ${s.n} ao pacote?`,
      descricao: 'A sessão volta para o saldo do pacote e fica marcada como devolvida, com o motivo, no histórico.',
      rotuloConfirmar: 'Devolver sessão',
      justificativa: { rotulo: 'Por que devolver esta sessão ao pacote?', minimo: 1, maximo: 255 },
      onConfirmar: (motivo) => {
        if (motivo) router.post(`/fisio/pacotes/lancamentos/${s.id}/estornar`, { motivo }, { preserveScroll: true });
      },
    });
  const registrar = () => {
    // Uma chave por pedido: clicar duas vezes em "Registrar sessão" baixa uma sessão só.
    const chave = crypto.randomUUID?.() ?? `${Date.now()}`;
    pedir({
      titulo: 'Registrar uma sessão hoje?',
      descricao: `Baixa 1 sessão do pacote "${pacote.title}". Saldo atual: ${pacote.saldo}. Se registrar por engano, use "Devolver" na sessão.`,
      rotuloConfirmar: 'Registrar sessão',
      onConfirmar: () => router.post(`/fisio/pacotes/${pacote.id}/consumir`, { chave }, { preserveScroll: true }),
    });
  };
  return (
    <section className="grid gap-3">
      {dialogo}
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <div>
          <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Pacote atual</h2>
          <p className="text-base font-medium">{pacote.title}</p>
        </div>
        <div className="flex items-center gap-3">
          <p className="font-mono text-2xl tabular-nums" aria-label="Sessões usadas de contratadas">
            {pacote.usadas} / {pacote.contratadas}
          </p>
          <Button size="sm" variant="outline" asChild>
            <a href={`/fisio/pacotes/${pacote.id}/comprovante.pdf`} target="_blank" rel="noopener" data-contract="fisio-pacote-comprovante">
              <Printer className="size-4" aria-hidden="true" /> Imprimir comprovante
            </a>
          </Button>
        </div>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Sessões usadas"
        aria-valuemin={0} aria-valuemax={pacote.contratadas} aria-valuenow={pacote.usadas}>
        <div className="h-2 bg-primary" style={{ width: `${pacote.contratadas > 0 ? Math.min(100, (pacote.usadas / pacote.contratadas) * 100) : 0}%` }} />
      </div>
      <p className="text-sm text-muted-foreground">Validade: {data(pacote.validade)} · saldo {pacote.saldo}</p>
      <ul className="divide-y rounded-md border">
        {pacote.sessoes.length === 0 && <li className="p-3 text-sm text-muted-foreground">Nenhuma sessão usada ainda.</li>}
        {pacote.sessoes.map((s) => (
          <li key={s.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
            <span className="font-mono tabular-nums text-muted-foreground">{s.n}</span>
            <span>{data(s.data)}</span>
            <span className="min-w-0 flex-1 truncate">{s.nota ?? 'Sessão'}</span>
            <Badge variant={s.estornada ? 'outline' : 'secondary'}>{s.estornada ? 'devolvida' : 'realizada'}</Badge>
            {podeEditar && !s.estornada && <Button size="sm" variant="ghost" onClick={() => devolver(s)} aria-label={`Devolver a sessão ${s.n} ao pacote`}>Devolver</Button>}
          </li>
        ))}
      </ul>
      {podeEditar && (
        <div className="flex flex-wrap items-center gap-2"><Button variant="outline" disabled={pacote.saldo < 1} onClick={registrar}
          aria-describedby={pacote.saldo < 1 ? 'pac-sem-saldo' : undefined}>Registrar sessão</Button>
          {pacote.saldo < 1 && <span id="pac-sem-saldo" className="text-xs text-muted-foreground">Sem saldo: renove o pacote para registrar novas sessões.</span>}</div>
      )}
    </section>
  );
}

/** "Vender pacote" (sem venda ainda) ou "Renovar pacote": abre a venda do núcleo já preenchida. */
function VenderOuRenovar({ venda }: { venda: VendaDoPacote }) {
  return (
    <div className="grid gap-1">
      <Button className="w-full" asChild>
        <a href={venda.link} data-contract="fisio-pacote-renovar">{venda.acao === 'renovar' ? 'Renovar pacote' : 'Vender pacote'}</a>
      </Button>
      <p className="text-xs text-muted-foreground">
        {venda.acao === 'renovar'
          ? 'Abre a venda com o paciente e o serviço do pacote. Ao finalizar, as sessões entram no saldo.'
          : 'Abre a venda com o paciente e o serviço do pacote. Ao finalizar, a venda fica ligada a este pacote.'}
        {!venda.com_servico && ' Este pacote não tem serviço escolhido: adicione o serviço na venda.'}
      </p>
    </div>
  );
}

function LigarVenda({ pacoteId, vendas }: { pacoteId: number; vendas: Venda[] }) {
  const form = useForm({ transaction_id: vendas[0]?.id ?? 0 });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/fisio/pacotes/${pacoteId}/venda`, { preserveScroll: true });
  };
  return (
    <form onSubmit={enviar} className="flex flex-wrap items-end gap-2">
      {vendas.length > 0 && (
        <div className="grid gap-1">
          <Label htmlFor="pac-venda">Venda deste pacote</Label>
          <Select value={String(form.data.transaction_id)} onValueChange={(v) => form.setData('transaction_id', Number(v))}>
            <SelectTrigger id="pac-venda" className="w-72"><SelectValue placeholder="Escolha a venda" /></SelectTrigger>
            <SelectContent>
              {vendas.map((v) => <SelectItem key={v.id} value={String(v.id)}>{v.numero ?? `#${v.id}`} · {data(v.data)} · {moeda(v.valor)}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
      )}
      {vendas.length > 0 && <Button type="submit" size="sm" variant="outline" disabled={form.processing}>Ligar venda já feita</Button>}
      {form.errors.transaction_id && <p className="w-full text-sm text-destructive">{form.errors.transaction_id}</p>}
    </form>
  );
}

export default function PacotePaciente({ paciente, pode_editar, pacote, cobranca, nota, vendas, servicos }: Props) {
  return (
    <>
      <FisioPacienteHeader paciente={paciente} ativa="pacote" subtitle="Saldo de sessões, cobrança e nota" />
      <div className="mx-auto grid w-full max-w-4xl gap-4 p-4">
        <Card><CardContent className="grid gap-4 pt-6">
          <Deferred data="pacote" fallback={<Skeleton className="h-32 w-full" />}>
            {pacote ? <Sessoes pacote={pacote} podeEditar={pode_editar} />
              : pode_editar ? <Deferred data="servicos" fallback={<Skeleton className="h-32 w-full" />}><AbrirPacote pacienteId={paciente.id} servicos={servicos ?? []} /></Deferred>
                : <p className="text-sm text-muted-foreground">Este paciente não tem pacote aberto.</p>}
          </Deferred>
        </CardContent></Card>

        <Card><CardContent className="grid gap-3 pt-6">
          <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Cobrança</h2>
          <Deferred data="cobranca" fallback={<Skeleton className="h-16 w-full" />}>
            {(cobranca ?? []).length === 0
              ? <p className="text-sm text-muted-foreground">Sem venda ligada a este pacote. A cobrança nasce da venda do pacote, no Financeiro.</p>
              : <ul className="divide-y rounded-md border">{(cobranca ?? []).map((t) => (
                  <li key={t.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                    <span className="font-mono">{t.numero}</span><span>vence {data(t.vencimento)}</span>
                    <span className="flex-1 font-mono tabular-nums">{moeda(t.valor)}</span><Badge variant="secondary">{ROTULO_TITULO[t.status] ?? t.status}</Badge>
                  </li>))}</ul>}
          </Deferred>
          {pacote && pode_editar && <VenderOuRenovar venda={pacote.venda} />}
          {pacote && !pacote.tem_venda && pode_editar && (
            <Deferred data="vendas" fallback={<Skeleton className="h-8 w-full" />}>
              <LigarVenda pacoteId={pacote.id} vendas={vendas ?? []} />
            </Deferred>
          )}
          <p className="text-xs text-muted-foreground">Pix Automático só para clínica com CNPJ (regra do Banco Central). Para atendimento como pessoa física: cartão recorrente ou Pix cobrança.</p>
        </CardContent></Card>

        <Card><CardContent className="grid gap-2 pt-6">
          <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Fiscal</h2>
          <Deferred data="nota" fallback={<Skeleton className="h-8 w-full" />}>
            {nota ? <p className="text-sm">NFS-e {nota.numero ?? ''} · <Badge variant={nota.status === 'erro' ? 'destructive' : 'secondary'}>{ROTULO_NOTA[nota.status] ?? nota.status}</Badge>{nota.erro && <span className="block text-destructive">{nota.erro}</span>}</p>
              : <p className="text-sm text-muted-foreground">Nenhuma nota para a venda deste pacote.</p>}
          </Deferred>
        </CardContent></Card>
      </div>
    </>
  );
}

PacotePaciente.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
