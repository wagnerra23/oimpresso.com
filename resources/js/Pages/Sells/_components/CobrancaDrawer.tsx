// CobrancaDrawer.tsx — drawer lateral canon 2 modos (view / form)
// Port literal pg-vendas-integration.jsx Cowork F1.5 — refator P0 (modal → drawer lateral).
// Gaveta do DS (Sheet): foco preso, rolagem travada e Esc fechando só esta camada — ela abre por cima
// da gaveta da venda. Cores por token, para valer nos temas claro e escuro. ADR 0144 + ADR 0170.
// Onda 4d.5: wire-up emissão real via POST /sells/{id}/emitir-cobranca.

import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Check, RotateCw, ArrowRight, Copy } from 'lucide-react';
import QRCode from 'react-qr-code';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import { Textarea } from '@/Components/ui/textarea';
import { Stack } from '@/Components/layout';
import { useDevolverFoco } from '@/Hooks/useDevolverFoco';
import { hojeLocal } from './visaoSalva';
import type { CobrancaState, VendaContext } from './CobrancaChip';

interface Props {
  venda: VendaContext;
  state: CobrancaState;
  onClose: () => void;
}

const fmtDateBR = (iso: string | null) => {
  if (!iso) return '';
  const [y, m, d] = iso.split('-');
  return `${d}/${m}/${y.slice(2)}`;
};

const daysFrom = (iso: string | null, today = hojeLocal()) => {
  if (!iso) return 0;
  const [yt, mt, dt] = today.split('-').map(Number);
  const [y, m, d] = iso.split('-').map(Number);
  return Math.round((new Date(y, m - 1, d).getTime() - new Date(yt, mt - 1, dt).getTime()) / 86400000);
};

const DRIVERS_INFO: Record<string, { nome: string; sigla: string; bg: string }> = {
  inter:   { nome: 'Inter PJ',     sigla: 'IN', bg: 'bg-orange-500' },
  c6:      { nome: 'C6 Bank',      sigla: 'C6', bg: 'bg-stone-800' },
  asaas:   { nome: 'Asaas',        sigla: 'AS', bg: 'bg-blue-600' },
  bcb_pix: { nome: 'BCB · PIX Automático', sigla: 'BC', bg: 'bg-emerald-600' },
  pesapal: { nome: 'PesaPal',      sigla: 'PP', bg: 'bg-purple-500' },
};

// US-SELL-055 — o que o cliente usa para pagar: QR + copia-e-cola do Pix, ou a linha do boleto.
function CodigoPagamento({ pixEmv, linhaDigitavel }: { pixEmv?: string | null; linhaDigitavel?: string | null }) {
  const codigo = pixEmv || linhaDigitavel;
  if (!codigo) return null;
  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(codigo);
      toast.success(pixEmv ? 'Pix copia-e-cola copiado' : 'Linha digitável copiada');
    } catch {
      toast.error('Não deu para copiar. Selecione o texto e copie.');
    }
  };
  return (
    <Stack gap={3} className="border border-border rounded-md p-3" data-testid="cobranca-codigo">
      {pixEmv && (
        <Stack align="center" className="bg-white p-2 rounded">
          <QRCode value={pixEmv} size={176} aria-label="QR code do Pix" />
        </Stack>
      )}
      <div>
        <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-1">
          {pixEmv ? 'Pix copia-e-cola' : 'Linha digitável do boleto'}
        </div>
        <Textarea readOnly value={codigo} rows={pixEmv ? 3 : 2} onFocus={e => e.currentTarget.select()}
          className="font-mono text-[11.5px] break-all resize-none" />
      </div>
      <Button type="button" variant="outline" size="sm" onClick={copiar} className="self-start">
        <Copy className="h-3 w-3" />Copiar
      </Button>
    </Stack>
  );
}

const TIPOS_LABEL: Record<string, string> = {
  boleto: 'Boleto',
  pix_cob: 'PIX cob',
  pix_cobv: 'PIX cobv',
  pix_recv: 'PIX Aut.',
  card: 'Cartão',
};

export default function CobrancaDrawer({ venda, state, onClose }: Props) {
  const devolverFoco = useDevolverFoco();
  const isView = state.kind === 'paid' || state.kind === 'pending' || state.kind === 'overdue';
  const [tipo, setTipo] = useState(isView && state.cob ? state.cob.tipo : 'boleto');
  const [venc, setVenc] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 7);
    return hojeLocal(d);
  });
  const [submitting, setSubmitting] = useState(false);
  const [emitida, setEmitida] = useState<{ id: number; pix_emv: string | null; linha_digitavel: string | null } | null>(null);

  // Onda 4d.5: POST /sells/{id}/emitir-cobranca real
  const emitir = async () => {
    if (submitting) return;
    setSubmitting(true);
    const idempotency = typeof crypto !== 'undefined' && crypto.randomUUID
      ? crypto.randomUUID()
      : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    try {
      const response = await fetch(`/sells/${venda.id}/emitir-cobranca`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content || '',
        },
        body: JSON.stringify({
          tipo,
          vencimento: venc,
          idempotency_key: idempotency,
        }),
      });
      const data = await response.json();
      if (!response.ok) {
        toast.error(data.error || 'Falha ao emitir cobrança');
        return;
      }
      toast.success(`Cobrança #${data.cobranca_id} emitida`);
      // Fica aberto mostrando o código: é o que a balconista mostra ao cliente.
      setEmitida({ id: data.cobranca_id, pix_emv: data.pix_emv ?? null, linha_digitavel: data.linha_digitavel ?? null });
      router.reload({ only: ['cobranca'] });
    } catch (e) {
      toast.error('Erro de rede ao emitir cobrança');
    } finally {
      setSubmitting(false);
    }
  };

  const goToCobranca = () => {
    router.visit('/financeiro/cobranca');
    onClose();
  };

  // Gateway fora da lista (Sicoob, Cora, Bradesco…) também mostra a cobrança e o código, com o nome que veio.
  const gateway = state.cob?.gateway || 'Gateway';
  const drv = DRIVERS_INFO[gateway] ?? { nome: gateway, sigla: gateway.slice(0, 2).toUpperCase(), bg: 'bg-stone-800' };

  return (
    <Sheet open onOpenChange={aberta => { if (!aberta) onClose(); }}>
      <SheetContent side="right" className="w-full sm:max-w-[480px] gap-0 p-0" onCloseAutoFocus={devolverFoco}>
        <header className="px-5 py-3 pr-14 border-b border-border">
          <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">
            {isView && state.cob ? `Cobrança #${state.cob.id}` : 'Nova cobrança'}
          </div>
          <SheetTitle className="text-[15px] mt-0.5 truncate">
            <span className="sr-only">Cobrança da venda: </span>{venda.customer_name || 'Venda'}
          </SheetTitle>
          <SheetDescription className="text-[11px] mt-0.5">
            Venda #{venda.id} · {(venda.final_total || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
          </SheetDescription>
        </header>

        <div className="flex-1 overflow-auto">

          {/* Resumo herdado da venda */}
          <div className="border-b border-border bg-muted/40 p-4 grid grid-cols-2 gap-3 text-[12px]">
            <div>
              <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Pagador</div>
              <div className="mt-0.5 font-medium text-foreground">{venda.customer_name || '—'}</div>
            </div>
            <div>
              <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium">Valor</div>
              <div className="mt-0.5 font-semibold text-[14px] tabular-nums text-foreground">
                {((isView && state.cob ? state.cob.valor : venda.final_total) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
              </div>
            </div>
          </div>

          {/* Recém-emitida nesta abertura do drawer */}
          {emitida && (
            <div className="p-4 space-y-3">
              <div className="text-[12px] text-foreground">Cobrança #{emitida.id} emitida. Mostre o código ao cliente.</div>
              <CodigoPagamento pixEmv={emitida.pix_emv} linhaDigitavel={emitida.linha_digitavel} />
            </div>
          )}

          {/* VIEW: cobrança existente */}
          {isView && state.cob && (
            <div className="p-4 space-y-3">
              <div className="bg-muted/50 border border-border rounded-md p-3">
                <div className="flex items-center gap-2 text-[12px]">
                  <span className={`w-4 h-4 rounded-sm grid place-items-center text-white text-[8.5px] font-bold tracking-tight ${drv.bg}`}>
                    {drv.sigla}
                  </span>
                  <strong className="text-foreground">{drv.nome}</strong>
                  <span className="text-muted-foreground">· {TIPOS_LABEL[state.cob.tipo] || state.cob.tipo}</span>
                  <span className="ml-auto text-[10.5px] text-muted-foreground">
                    emitida {fmtDateBR(state.cob.emitida_em?.slice(0, 10) ?? null)}
                  </span>
                </div>

                {state.kind === 'paid' && state.cob.paga_em && (
                  <div className="mt-2 pt-2 border-t border-border text-[11.5px] text-success flex items-center gap-1.5">
                    <span className="w-1.5 h-1.5 rounded-full bg-success" />
                    Paga em {fmtDateBR(state.cob.paga_em.slice(0, 10))} — liquidação automática via webhook
                  </div>
                )}
                {state.kind === 'pending' && (
                  <div className="mt-2 pt-2 border-t border-border text-[11.5px] text-info flex items-center gap-1.5">
                    <span className="w-1.5 h-1.5 rounded-full bg-info" />
                    Vence {fmtDateBR(state.cob.vencimento)} — aguardando pagamento
                  </div>
                )}
                {state.kind === 'overdue' && (
                  <div className="mt-2 pt-2 border-t border-border text-[11.5px] text-destructive flex items-center gap-1.5">
                    <span className="w-1.5 h-1.5 rounded-full bg-destructive" />
                    Vencida há {-daysFrom(state.cob.vencimento)}d — smart retry agendado
                  </div>
                )}
              </div>

              {(state.kind === 'pending' || state.kind === 'overdue') && (
                <CodigoPagamento pixEmv={state.cob.pix_emv} linhaDigitavel={state.cob.linha_digitavel} />
              )}

              <div className="flex gap-2">
                <Button type="button" size="sm" onClick={goToCobranca}>
                  Ver em Financeiro › Cobrança <ArrowRight className="h-3 w-3" />
                </Button>
              </div>
            </div>
          )}

          {/* FORM: emitir (none ou error) */}
          {!isView && !emitida && (
            <div className="p-4 space-y-4">
              {state.kind === 'error' && state.cob?.erro_msg && (
                <div className="bg-destructive-soft border border-destructive/20 rounded-md p-3 text-[11.5px] text-destructive-fg">
                  <div className="font-medium">Tentativa anterior falhou</div>
                  <div className="font-mono text-[10.5px] mt-1">{state.cob.erro_msg}</div>
                </div>
              )}

              <div>
                <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-2">Tipo de cobrança</div>
                <div className="grid grid-cols-4 gap-2">
                  {[
                    { id: 'boleto',   label: 'Boleto' },
                    { id: 'pix_cob',  label: 'PIX' },
                    { id: 'pix_recv', label: 'PIX Aut.', disabled: true, why: 'só pra assinaturas' },
                    { id: 'card',     label: 'Cartão' },
                  ].map(t => (
                    <button key={t.id} type="button" aria-pressed={tipo === t.id} disabled={t.disabled} onClick={() => !t.disabled && setTipo(t.id)} title={t.why || ''}
                      className={`p-2.5 border rounded-md text-[11.5px] font-medium transition disabled:opacity-40 disabled:cursor-not-allowed ${
                        tipo === t.id
                          ? 'border-primary bg-accent text-accent-foreground font-semibold ring-2 ring-primary/20'
                          : 'border-border text-foreground hover:bg-muted'
                      }`}>
                      {t.label}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <label className="block" htmlFor="cobranca-vencimento">
                  <div className="text-[10px] uppercase tracking-widest text-muted-foreground font-medium mb-1">Vencimento</div>
                  <Input id="cobranca-vencimento" type="date" value={venc} onChange={e => setVenc(e.target.value)} className="h-8 text-[12.5px]" />
                </label>
              </div>

              <div className="bg-muted/50 border border-border rounded p-3 text-[11px] text-foreground">
                A cobrança leva o saldo em aberto da venda. Não é possível emitir outra enquanto esta estiver valendo.
              </div>
            </div>
          )}
        </div>

        <footer className="border-t border-border p-3 flex items-center gap-2 bg-muted/40">
          <Button type="button" size="sm" variant="outline" onClick={onClose}>
            Fechar (Esc)
          </Button>
          <div className="flex-1" />
          {!isView && !emitida && (
            <Button type="button" size="sm" onClick={emitir} disabled={submitting}>
              <Check className="h-3 w-3" />{submitting ? 'Emitindo…' : 'Emitir cobrança'}
            </Button>
          )}
          {state.kind === 'error' && !emitida && (
            <Button type="button" size="sm" onClick={emitir} disabled={submitting}>
              <RotateCw className="h-3 w-3" />{submitting ? 'Reemitindo…' : 'Reemitir'}
            </Button>
          )}
        </footer>
      </SheetContent>
    </Sheet>
  );
}
