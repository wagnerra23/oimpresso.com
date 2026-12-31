// SheetNovaCobranca.tsx — wizard 4 steps (Tipo → Pagador → Valores → Revisar)
// Onda 4d.5: wire-up emissão real via POST /financeiro/cobranca/emitir.
import { useState, useMemo, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import {
  ChevronRight, ChevronLeft, Plus, Check, Receipt, QrCode, Zap, CreditCard,
} from 'lucide-react';
import { GatewayTipoChip } from './atoms';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';
import { Stack } from '@/Components/layout';
import {
  brl, cn, fmtDate, DRIVERS,
  type CobrancaTipo, type Account, type GatewayKey,
} from '../_lib/cobranca-shared';
import { textoAoConfirmar } from '../_lib/cobranca-textos';
import { ClienteCombobox } from '../../Unificado/_components/ClienteCombobox';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  accounts: Account[];
  onClose: () => void;
}

// UC-COB-17: só se escolhe o que o servidor emite por aqui. O POST /financeiro/cobranca/emitir
// (CobrancaController::store) recusa `card` sempre — cartão precisa do cartão tokenizado, que esta
// tela não coleta. Por isso "Cartão" aparece desligado, com o motivo, em vez de falhar no fim.
const TIPOS_DISPONIVEIS: Array<{ id: CobrancaTipo; label: string; desc: string; icon: ReactNode; highlight?: boolean; indisponivel?: string }> = [
  { id: 'boleto',   label: 'Boleto',         desc: 'Inter · C6 · Asaas',         icon: <Receipt className="h-4 w-4" /> },
  { id: 'pix_cob',  label: 'PIX',            desc: 'Inter · Asaas · imediato',    icon: <QrCode className="h-4 w-4" /> },
  { id: 'pix_recv', label: 'PIX Automático', desc: 'débito mensal autorizado pelo cliente', icon: <Zap className="h-4 w-4" />, highlight: true },
  { id: 'card',     label: 'Cartão',         desc: '', icon: <CreditCard className="h-4 w-4" />,
    indisponivel: 'Ainda não dá para cobrar cartão por esta tela.' },
];

const STEPS = ['Tipo', 'Pagador', 'Valores', 'Revisar'];

export default function SheetNovaCobranca({ accounts, onClose }: Props) {
  const devolverFoco = useDevolverFoco();
  const [step, setStep] = useState(1);
  const [tipo, setTipo] = useState<CobrancaTipo | null>(null);
  const [contato, setContato] = useState('');
  // Cliente do cadastro: o servidor tira dele CPF/CNPJ e endereço do boleto (PagadorDoBoleto, UC-COB-19).
  const [contactId, setContactId] = useState<number | null>(null);
  // Valor em reais, já convertido pelo campo pt-BR (NumericInputPtBR → parseDecimalPtBR).
  // Antes era texto com `replace(',', '.')`, que lia "1.234,56" como 1,234 (auditoria de usabilidade 2026-12-11).
  const [valor, setValor] = useState(0);
  const [vencimento, setVencimento] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 7);
    return hojeLocal(d);
  });
  const [account, setAccount] = useState(accounts.find(a => a.driver)?.id || 0);
  const [submitting, setSubmitting] = useState(false);

  const driversParaTipo = useMemo<GatewayKey[]>(() => {
    if (!tipo) return [];
    return Object.values(DRIVERS).filter(d => !d.deprecated && d.tipos.includes(tipo)).map(d => d.key);
  }, [tipo]);

  // O selo do Revisar é o do banco da conta escolhida; sem conta, o primeiro que aceita o tipo.
  const driverPrincipal = accounts.find(a => a.id === account)?.driver ?? driversParaTipo[0];

  const canNext = step === 1 ? !!tipo : step === 2 ? !!contato : step === 3 ? valor > 0 && !!vencimento && account > 0 : true;
  const isLast = step === STEPS.length;

  /**
   * Onda 4d.5 — Submete POST /financeiro/cobranca/emitir.
   * Idempotência via crypto.randomUUID() (cliente garante unicidade per-submit).
   */
  const emitir = async () => {
    if (!tipo || submitting) return;
    setSubmitting(true);
    const valorCentavos = Math.round(valor * 100);
    const payload = {
      tipo,
      valor_centavos: valorCentavos,
      vencimento,
      account_id: account,
      payer_name: contato || null,
      contact_id: contactId,
      idempotency_key: typeof crypto !== 'undefined' && crypto.randomUUID
        ? crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(36).slice(2)}`,
    };

    router.post('/financeiro/cobranca/emitir', payload, {
      preserveScroll: true,
      preserveState: false,
      onSuccess: () => {
        toast.success('Cobrança emitida com sucesso');
        onClose();
      },
      onError: (errors) => {
        const msg = Object.values(errors)[0] || 'Falha ao emitir cobrança';
        toast.error(typeof msg === 'string' ? msg : 'Falha ao emitir cobrança');
      },
      onFinish: () => setSubmitting(false),
    });
  };

  return (
    <Sheet open onOpenChange={(aberta) => { if (!aberta) onClose(); }}>
      <SheetContent side="right" className="w-full sm:max-w-[640px] gap-0 p-0" aria-describedby={undefined} onCloseAutoFocus={devolverFoco}
        // Com a lista de clientes aberta, o Esc é dela (a lista não é uma camada do Radix).
        onEscapeKeyDown={e => { if (document.querySelector('[role="dialog"] [cmdk-list]')) e.preventDefault(); }}>
        <SheetTitle className="sr-only">Nova cobrança</SheetTitle>

        <div className="pl-5 pr-14 py-3 border-b border-border flex items-center gap-3">
          <div className="flex-1">
            <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Nova cobrança</div>
            <div className="text-[15px] font-semibold mt-0.5">passo {step} de {STEPS.length}</div>
          </div>
        </div>

        <div className="px-5 py-3 border-b border-border bg-muted/40 flex items-center gap-2 text-[11px]">
          {STEPS.map((s, i) => (
            <div key={i} className="flex items-center gap-1.5">
              <div className={cn(
                'flex items-center gap-1.5',
                step === i + 1 ? 'text-foreground font-semibold' : step > i + 1 ? 'text-success' : 'text-muted-foreground',
              )}>
                <span className={cn(
                  'w-5 h-5 rounded-full grid place-items-center text-[10px] font-bold',
                  step === i + 1 ? 'bg-foreground text-background' :
                  step > i + 1 ? 'bg-success-soft text-success-fg' :
                  'bg-muted text-muted-foreground',
                )}>
                  {step > i + 1 ? <Check className="h-2.5 w-2.5" /> : i + 1}
                </span>
                {s}
              </div>
              {i < STEPS.length - 1 && <ChevronRight className="h-3 w-3 text-muted-foreground" />}
            </div>
          ))}
        </div>

        <div className="flex-1 overflow-auto p-5">
          {step === 1 && (
            <div className="space-y-3">
              <div className="text-[11px] text-muted-foreground mb-2">Escolha o tipo de cobrança.</div>
              <div className="grid grid-cols-2 gap-2.5">
                {TIPOS_DISPONIVEIS.map(t => (
                  <button key={t.id} type="button" disabled={!!t.indisponivel}
                    onClick={() => !t.indisponivel && setTipo(t.id)} className={cn(
                    'text-left rounded-md border p-3 transition',
                    t.indisponivel ? 'border-border bg-muted text-muted-foreground cursor-not-allowed'
                      : tipo === t.id ? 'border-foreground ring-2 ring-foreground/10 bg-muted' : 'border-border hover:border-foreground/40 hover:bg-muted',
                    t.highlight && tipo !== t.id && 'border-primary/20 bg-primary/5',
                  )}>
                    <div className="flex items-center gap-2">
                      <span className={t.indisponivel ? 'text-muted-foreground' : 'text-foreground'}>{t.icon}</span>
                      <div className="text-[13px] font-semibold">{t.label}</div>
                      {t.highlight && <span className="text-[9px] uppercase tracking-widest font-medium text-primary ml-auto">novo</span>}
                    </div>
                    <div className="text-[11px] text-muted-foreground mt-1.5">{t.indisponivel ?? t.desc}</div>
                  </button>
                ))}
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="space-y-3">
              <Stack gap={1}>
                <Label htmlFor="nova-cobranca-pagador" className="text-[11px] font-medium uppercase tracking-widest text-muted-foreground">Pagador (cliente)</Label>
                <ClienteCombobox
                  id="nova-cobranca-pagador"
                  value={contato}
                  onChange={(texto, id) => { setContato(texto); setContactId(id ?? null); }}
                  placeholder="Busque pelo nome, CPF ou CNPJ"
                  autoFocus
                />
              </Stack>
              <div className="text-[11px] text-muted-foreground">
                {tipo === 'boleto'
                  ? 'Escolha o cliente na lista: o boleto usa o CPF/CNPJ e o endereço do cadastro dele. Se faltar algum, o sistema avisa o que completar.'
                  : 'Escolha o cliente na lista ou digite o nome como deve sair na cobrança.'}
              </div>
            </div>
          )}

          {step === 3 && (
            <div className="space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <Stack asChild gap={1}><Label className="text-[11px] font-medium uppercase tracking-widest text-muted-foreground"><span>Valor (R$)</span>
                  <NumericInputPtBR value={valor} onChange={setValor} placeholder="0,00" aria-label="Valor (R$)"
                    className="w-full h-8 text-[12.5px] font-mono tabular-nums" />
                </Label></Stack>
                <Stack asChild gap={1}><Label className="text-[11px] font-medium uppercase tracking-widest text-muted-foreground"><span>Vencimento</span>
                  <Input type="date" value={vencimento} onChange={e => setVencimento(e.target.value)}
                    className="h-8 text-[12.5px]" />
                </Label></Stack>
              </div>
              <Stack asChild gap={1}><Label className="text-[11px] font-medium uppercase tracking-widest text-muted-foreground"><span>Conta destino</span>
                <Select value={String(account)} onValueChange={v => setAccount(parseInt(v, 10))}>
                  <SelectTrigger className="w-full" aria-label="Conta destino">
                    <SelectValue placeholder="— sem conta com gateway ativo —" />
                  </SelectTrigger>
                  <SelectContent>
                    {accounts.filter(a => a.driver).map(a => <SelectItem key={a.id} value={String(a.id)}>{a.name}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Label></Stack>
              {tipo === 'pix_recv' && (
                <div className="bg-primary/5 border border-primary/20 rounded p-3 text-[10.5px] text-foreground">
                  O cliente precisa autorizar o Pix Automático no app do banco dele antes da 1ª cobrança.
                </div>
              )}
            </div>
          )}

          {step === 4 && (
            <div className="space-y-3">
              <div className="text-[10px] uppercase tracking-widest font-medium text-muted-foreground">Revisar</div>
              <div className="border border-border rounded-md divide-y divide-border text-[12.5px]">
                <Row k="Tipo" v={tipo && driverPrincipal ? <GatewayTipoChip gateway={driverPrincipal} tipo={tipo} /> : '—'} />
                <Row k="Pagador" v={contato || '—'} />
                <Row k="Valor" v={<span className="font-semibold tabular-nums">{valor > 0 ? brl(valor) : '—'}</span>} />
                <Row k="Vencimento" v={fmtDate(vencimento)} />
                <Row k="Conta destino" v={accounts.find(a => a.id === account)?.name || '—'} />
              </div>
              <div className="bg-muted border border-border rounded p-3 text-[11px] text-foreground" data-contract="cob-nova-ao-confirmar">
                {textoAoConfirmar(tipo)}
              </div>
            </div>
          )}
        </div>

        <div className="border-t border-border p-3 flex items-center gap-2 bg-muted/60">
          {step > 1 && <Button size="sm" variant="outline" onClick={() => setStep(s => s - 1)}><ChevronLeft className="h-3 w-3" />Voltar</Button>}
          <div className="flex-1" />
          <Button size="sm" variant="outline" onClick={onClose}>Cancelar</Button>
          {!isLast && (
            <Button size="sm" variant="default" onClick={() => canNext && setStep(s => s + 1)} disabled={!canNext}>
              Avançar<ChevronRight className="h-3 w-3" />
            </Button>
          )}
          {isLast && (
            <Button size="sm" variant="default" onClick={emitir} disabled={submitting}>
              <Plus className="h-3 w-3" />{submitting ? 'Emitindo…' : 'Emitir cobrança'}
            </Button>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}

function Row({ k, v }: { k: string; v: ReactNode }) {
  return (
    <div className="px-3 py-2 flex items-center gap-3">
      <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium w-[120px]">{k}</div>
      <div className="flex-1 text-foreground">{v}</div>
    </div>
  );
}
