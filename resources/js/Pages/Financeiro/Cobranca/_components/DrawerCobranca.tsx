// DrawerCobranca.tsx — drawer detalhe condicional por tipo (boleto/pix/pix_recv/card) + Timeline
import { useEffect, useRef, useState } from 'react';
import {
  X, Copy, ShieldCheck, AlertCircle, FileDown, Mail, MessageCircle, Settings,
} from 'lucide-react';
import { toast } from 'sonner';
import QRCode from 'react-qr-code';
import { CobrancaStatusBadge, GatewayTipoChip, OrigemChip } from './atoms';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import {
  brl, cn, copiar, fmtDate, fmtDateRel, piiMask, DRIVERS, ORIGENS, TIPOS,
  type Cobranca, type Account,
} from '../_lib/cobranca-shared';

type CanalEnvio = 'whatsapp' | 'email';

// US-RB-062 — por que a 2ª via não saiu, na língua de quem atende (motivos de `fin_cobranca_envios`).
const MOTIVO_NAO_ENVIADO: Record<string, string> = {
  sem_email: 'o cliente não tem e-mail válido no cadastro',
  opt_out_email: 'o cliente pediu para não receber e-mail',
  sem_celular: 'o cliente não tem celular no cadastro',
  sem_canal: 'a empresa não tem um WhatsApp para cobrança',
  sem_whatsapp: 'o módulo WhatsApp não está ativo nesta empresa',
  sem_consentimento: 'o cliente pediu para não receber WhatsApp',
  falha_envio: 'o envio falhou; tente de novo',
};

function csrf(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

interface Props {
  cob: Cobranca;
  accounts: Account[];
  today: string;
  onClose: () => void;
}

export default function DrawerCobranca({ cob, accounts, today, onClose }: Props) {
  const drawerRef = useRef<HTMLDivElement>(null);
  const drv = DRIVERS[cob.gateway];
  const acct = accounts.find(a => a.id === cob.account_id);
  const [enviando, setEnviando] = useState<CanalEnvio | null>(null);

  // US-RB-062 — 2ª via ao cliente, na hora em que ele pede.
  async function enviarAoCliente(canal: CanalEnvio) {
    const nome = canal === 'whatsapp' ? 'WhatsApp' : 'e-mail';
    setEnviando(canal);
    try {
      const r = await fetch(`/financeiro/cobranca/${cob.id}/enviar`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json', Accept: 'application/json',
          'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ canal }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        toast.error(j?.message ?? `Não foi possível enviar (erro ${r.status}).`);
      } else if (j.enviado) {
        toast.success(`Cobrança enviada por ${nome}.`);
      } else {
        toast.error(`Não enviada por ${nome}: ${MOTIVO_NAO_ENVIADO[j.motivo] ?? j.motivo ?? 'motivo desconhecido'}.`);
      }
    } catch {
      toast.error('Sem conexão. Tente de novo.');
    } finally {
      setEnviando(null);
    }
  }

  // WCAG 2.1: ESC fecha. Fica num efeito à parte porque `onClose` chega novo a cada render do pai.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [onClose]);

  // Só ao abrir e ao fechar: trava a rolagem, leva o foco para dentro e, ao fechar, devolve o foco
  // para onde estava (a linha da lista que abriu o detalhe — WCAG 2.4.3).
  useEffect(() => {
    const anterior = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const t = setTimeout(() => {
      const focusable = drawerRef.current?.querySelector<HTMLElement>('button, input, select, [tabindex="0"]');
      focusable?.focus();
    }, 100);
    return () => {
      clearTimeout(t);
      document.body.style.overflow = prev;
      if (anterior?.isConnected) anterior.focus();
    };
  }, []);

  return (
    <div className="fixed inset-0 z-30 flex justify-end" onClick={onClose} role="dialog" aria-modal="true" aria-label={`Cobrança ${cob.id}`}>
      <div className="absolute inset-0 bg-black/20" />
      <div ref={drawerRef} className="relative w-full max-w-[520px] bg-card h-full shadow-xl border-l border-border flex flex-col" onClick={e => e.stopPropagation()}>

        <div className="px-5 py-3 border-b border-border flex items-center gap-2">
          <div className="min-w-0 flex-1">
            <div className="flex items-center gap-2 text-[11px] uppercase tracking-widest text-muted-foreground font-medium">
              <span>Cobrança #{cob.id}</span>
              <GatewayTipoChip gateway={cob.gateway} tipo={cob.tipo} />
            </div>
            <div className="text-[15px] font-semibold mt-1 truncate">{cob.contato}</div>
            {cob.contato_doc && <div className="text-[11px] text-muted-foreground font-mono mt-0.5">{piiMask(cob.contato_doc)}</div>}
          </div>
          <CobrancaStatusBadge status={cob.status} />
          <button onClick={onClose} className="w-7 h-7 rounded hover:bg-muted inline-grid place-items-center text-muted-foreground" aria-label="Fechar (Esc)">
            <X className="h-3.5 w-3.5" />
          </button>
        </div>

        <div className="flex-1 overflow-auto">

          {cob.origem_type && (
            <div className="px-5 py-2.5 border-b border-border bg-muted/40 flex items-center gap-2">
              <div className="text-[11px] uppercase tracking-widest font-medium text-muted-foreground">Origem</div>
              <OrigemChip tipo={cob.origem_type} label={cob.origem_label || ORIGENS[cob.origem_type]?.label} />
              {cob.origem_id && !cob.origem_label && <span className="text-[11px] text-muted-foreground font-mono ml-auto">#{cob.origem_id}</span>}
            </div>
          )}

          <div className="px-5 py-4 grid grid-cols-2 gap-x-5 gap-y-3 text-[12.5px]">
            <Cell label="Vencimento">
              {fmtDate(cob.vencimento)} <span className="text-[11px] text-muted-foreground">· {fmtDateRel(cob.vencimento, today)}</span>
            </Cell>
            <Cell label="Valor">
              <span className="text-[16px] font-semibold tabular-nums">{brl(cob.valor)}</span>
            </Cell>
            <Cell label="Conta destino" colSpan>
              <div className="font-medium inline-flex items-center gap-2">
                {drv && <span className={cn('w-2 h-2 rounded-sm', drv.dot)} aria-hidden="true" />}
                {acct?.name || '—'}
              </div>
              {acct?.banco && (
                <div className="text-[11px] text-muted-foreground mt-0.5">
                  {acct.banco}{acct.agencia ? ` · Ag ${acct.agencia} · Cc ${acct.conta}` : acct.conta ? ` · ${acct.conta}` : ''}
                </div>
              )}
            </Cell>
            {drv && (
              <Cell label="Gateway" colSpan>
                {drv.nome}
              </Cell>
            )}
          </div>

          {cob.tipo === 'boleto' && <SectionBoleto cob={cob} />}
          {(cob.tipo === 'pix_cob' || cob.tipo === 'pix_cobv') && <SectionPix cob={cob} />}
          {cob.tipo === 'pix_recv' && <SectionPixRecv cob={cob} today={today} />}
          {cob.tipo === 'card' && <SectionCard cob={cob} />}

          {cob.status === 'erro' && (
            <div className="px-5 py-3 border-t border-border space-y-2" data-contract="cob-erro-proximo-passo">
              <div className="text-[11px] uppercase tracking-widest text-destructive-fg font-medium flex items-center gap-1.5">
                <AlertCircle className="h-3 w-3" />O banco não aceitou esta cobrança
              </div>
              {/* UC-COB-18: o erro cru do banco sozinho não diz o que fazer. Primeiro o próximo
                  passo, depois o detalhe para quem for falar com o banco. Não há "Tentar de novo"
                  porque não existe rota de reemissão (B6 "botões honestos", 2026-05-31). */}
              <div className="text-[12px] text-foreground">
                Confira os dados da conta destino e do banco em Gateways (chave de acesso, convênio e se a conta
                está ativa) e o nome e CPF/CNPJ do cliente. Depois emita uma nova cobrança.
              </div>
              <Button size="sm" variant="outline" asChild>
                <a href="/settings/payment-gateways"><Settings className="h-3 w-3" />Conferir a conta em Gateways</a>
              </Button>
              {cob.erro_msg && (
                <details className="text-[11.5px]">
                  <summary className="cursor-pointer text-muted-foreground">Mensagem do banco</summary>
                  <div className="mt-1 bg-destructive-soft border border-destructive/20 rounded px-3 py-2 text-destructive-fg font-mono break-all">
                    {cob.erro_msg}
                  </div>
                </details>
              )}
            </div>
          )}

          <div className="px-5 py-4 border-t border-border">
            <div className="text-[11px] uppercase tracking-widest text-muted-foreground mb-2 font-medium">Linha do tempo</div>
            <Timeline cob={cob} />
          </div>
        </div>

        {/* B6 "botões honestos" (2026-05-31): footer só mostra ação real AGORA.
            "Copiar BR Code" (PIX) → clipboard via copiar(). "Baixar PDF / 2ª via"
            voltou em 2026-12-11 (UC-COB-12) com a rota GET /financeiro/cobranca/{id}/boleto,
            e só aparece quando o servidor diz que há PDF (`tem_boleto_pdf`).
            Seguem fora por falta de rota: "Estornar" (sem rota refund) e "Cancelar"
            (POST /boletos/{id}/cancelar é pro model legacy BoletoRemessa, não pra
            PaymentGateway\Cobranca desta tela). */}
        {cob.pode_enviar_ao_cliente && (
          <Inline gap={2} className="border-t border-border p-3 bg-card" data-contract="cob-enviar-cliente">
            <span className="text-xs text-muted-foreground mr-1">Enviar ao cliente</span>
            <Button size="sm" variant="outline" disabled={enviando !== null} onClick={() => enviarAoCliente('whatsapp')}>
              <MessageCircle className="h-3 w-3" />{enviando === 'whatsapp' ? 'Enviando…' : 'WhatsApp'}
            </Button>
            <Button size="sm" variant="outline" disabled={enviando !== null} onClick={() => enviarAoCliente('email')}>
              <Mail className="h-3 w-3" />{enviando === 'email' ? 'Enviando…' : 'E-mail'}
            </Button>
          </Inline>
        )}
        {cob.tipo === 'boleto' && cob.tem_boleto_pdf && (
          <Inline gap={2} className="border-t border-border p-3 bg-card">
            <Button size="sm" variant="outline" asChild>
              <a
                href={`/financeiro/cobranca/${cob.id}/boleto`}
                target="_blank"
                rel="noopener noreferrer"
                data-contract="cob-boleto-pdf"
              >
                <FileDown className="h-3 w-3" />Baixar PDF / 2ª via
              </a>
            </Button>
          </Inline>
        )}
        {cob.tipo?.startsWith('pix') && cob.tipo !== 'pix_recv' && cob.pix_emv && (
          <div className="border-t border-border p-3 flex items-center gap-2 bg-card">
            <Button size="sm" variant="outline" onClick={() => copiar(cob.pix_emv, 'Pix copia e cola copiado')}>
              <Copy className="h-3 w-3" />Copiar Pix copia e cola
            </Button>
          </div>
        )}
      </div>
    </div>
  );
}

function Cell({ label, children, colSpan }: { label: string; children: React.ReactNode; colSpan?: boolean }) {
  return (
    <div className={colSpan ? 'col-span-2' : ''}>
      <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">{label}</div>
      <div className="font-medium mt-0.5">{children}</div>
    </div>
  );
}

function SectionBoleto({ cob }: { cob: Cobranca }) {
  return (
    <div className="px-5 py-4 border-t border-border space-y-3 text-[12.5px]">
      <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Boleto</div>
      {cob.nosso_numero && (
        <div>
          <div className="text-[11px] uppercase tracking-widest text-muted-foreground mb-1 font-medium">Nosso número</div>
          <div className="font-mono">{cob.nosso_numero}</div>
        </div>
      )}
      {cob.linha_digitavel && (
        <div>
          <div className="text-[11px] uppercase tracking-widest text-muted-foreground mb-1 font-medium">Linha digitável</div>
          <div className="flex items-center gap-2 bg-muted border border-border rounded px-2.5 py-2">
            <div className="font-mono text-[11.5px] flex-1 break-all">{cob.linha_digitavel}</div>
            <Button variant="outline" size="icon-xs" aria-label="Copiar linha digitável" onClick={() => copiar(cob.linha_digitavel, 'Linha digitável copiada')}><Copy /></Button>
          </div>
        </div>
      )}
      {cob.codigo_barras && (
        <div>
          <div className="text-[11px] uppercase tracking-widest text-muted-foreground mb-1 font-medium">Código de barras</div>
          <div className="font-mono text-[11px] text-muted-foreground break-all">{cob.codigo_barras}</div>
        </div>
      )}
    </div>
  );
}

function SectionPix({ cob }: { cob: Cobranca }) {
  return (
    <div className="px-5 py-4 border-t border-border space-y-3 text-[12.5px]">
      <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">
        PIX {cob.tipo === 'pix_cob' ? 'cob (imediata)' : 'cobv (com vencimento)'}
      </div>
      {/* UC-COB-18: o QR é gerado do próprio Pix copia e cola (o mesmo texto), então pode ser
          lido pelo app do banco. Até 2026-12-11 era um desenho que não codificava nada. Sem o
          código, não há QR nem caixa vazia. */}
      {cob.pix_emv ? (
        <div className="flex gap-3">
          <div className="w-[140px] h-[140px] bg-white border border-input rounded-md p-2 grid place-items-center shrink-0" data-contract="cob-pix-qr">
            <QRCode value={cob.pix_emv} size={120} aria-label="QR code do Pix" />
          </div>
          <div className="flex-1 min-w-0">
            <div className="text-[11px] uppercase tracking-widest text-muted-foreground mb-1 font-medium">Pix copia e cola</div>
            <div className="bg-muted border border-border rounded px-2.5 py-2">
              <div className="font-mono text-[11px] text-foreground break-all">{cob.pix_emv}</div>
            </div>
            <Button variant="outline" size="xs" className="mt-2" onClick={() => copiar(cob.pix_emv, 'Pix copia e cola copiado')}><Copy className="h-3 w-3" />Copiar Pix copia e cola</Button>
          </div>
        </div>
      ) : (
        <div className="text-[11px] text-muted-foreground">O banco ainda não devolveu o código deste Pix.</div>
      )}
    </div>
  );
}

function SectionPixRecv({ cob, today }: { cob: Cobranca; today: string }) {
  return (
    <div className="px-5 py-4 border-t border-border space-y-3 text-[12.5px]">
      <div className="flex items-center gap-2">
        <div className="text-[11px] uppercase tracking-widest text-primary font-medium">PIX Automático · mandato BCB</div>
        {cob.status === 'emitida' && (
          <span className="inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded border bg-success-soft text-success-fg border-success/20">
            <span className="w-1 h-1 rounded-full bg-success" />mandato ativo
          </span>
        )}
      </div>
      <div className="grid grid-cols-2 gap-3">
        <Cell label="Ciclo">{cob.mandato_ciclo || 'mensal'}</Cell>
        <Cell label="Mandato desde">{fmtDate(cob.mandato_inicio || cob.emitida_em?.slice(0, 10))}</Cell>
        <Cell label="Próxima cobrança">{fmtDate(cob.mandato_proximo || cob.vencimento)}</Cell>
        <Cell label="Próximo evento">{fmtDateRel(cob.mandato_proximo || cob.vencimento, today)}</Cell>
      </div>
      <div className="bg-primary/5 border border-primary/20 rounded p-2.5 text-[11px] text-foreground">
        <div className="flex gap-2">
          <ShieldCheck className="h-3.5 w-3.5 mt-0.5 shrink-0" />
          <div>Resolução BCB 380/2024 · o cliente pode cancelar a autorização a qualquer momento no app do banco; quando isso acontece, a cobrança aparece aqui como cancelada.</div>
        </div>
      </div>
    </div>
  );
}

function SectionCard({ cob }: { cob: Cobranca }) {
  return (
    <div className="px-5 py-4 border-t border-border space-y-3 text-[12.5px]">
      <div className="text-[11px] uppercase tracking-widest text-muted-foreground font-medium">Cartão de crédito</div>
      <div className="bg-muted border border-border rounded p-3 flex items-center gap-3">
        <div className="w-10 h-7 rounded bg-foreground grid place-items-center text-background text-[11px] font-bold uppercase">
          {cob.card_brand || 'visa'}
        </div>
        <div className="flex-1">
          <div className="font-mono">•••• •••• •••• {cob.card_last4 || '****'}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">tokenizado no provedor · sem PAN local</div>
        </div>
        {cob.card_3ds && (
          <span className="inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded border bg-success-soft text-success-fg border-success/20">
            <ShieldCheck className="h-2.5 w-2.5" />3DS autenticado
          </span>
        )}
      </div>
    </div>
  );
}

function Timeline({ cob }: { cob: Cobranca }) {
  const evs: Array<{ ts: string | null; label: string; actor: string; meta?: string; severity?: 'rose' }> = [
    cob.emitida_em ? { ts: cob.emitida_em, label: 'Cobrança emitida', actor: [DRIVERS[cob.gateway]?.nome, TIPOS[cob.tipo]?.label].filter(Boolean).join(' · ') || 'gateway' } : null,
    cob.status === 'paga' && cob.paga_em
      ? { ts: cob.paga_em, label: 'Pagamento confirmado', actor: 'webhook · liquidação automática' }
      : null,
    cob.status === 'vencida'
      ? { ts: cob.vencimento, label: 'Venceu sem pagamento', actor: 'sistema' }
      : null,
    cob.status === 'cancelada' && cob.cancelada_em
      ? { ts: cob.cancelada_em, label: 'Cobrança cancelada', actor: 'cancelada manualmente', meta: cob.cancelamento_motivo ?? undefined }
      : null,
    cob.status === 'erro' && cob.erro_msg
      ? { ts: cob.emitida_em, label: 'O banco não aceitou a cobrança', actor: 'veja o que conferir acima', severity: 'rose' as const }
      : null,
  ].filter((e): e is NonNullable<typeof e> => e !== null);

  return (
    <div className="space-y-2.5">
      {evs.map((e, i) => (
        <div key={i} className="flex gap-3 text-[12px]">
          <div className="w-[64px] text-muted-foreground tabular-nums whitespace-nowrap pt-0.5 text-[11px]">
            {fmtDate(e.ts?.slice(0, 10))} {e.ts?.slice(11, 16)}
          </div>
          <div className="w-2 mt-1.5 relative">
            <div className={cn('absolute inset-0 w-1.5 h-1.5 rounded-full top-0', e.severity === 'rose' ? 'bg-destructive' : 'bg-foreground')} />
            {i < evs.length - 1 && <div className="absolute left-[3px] top-2 w-px h-7 bg-border" />}
          </div>
          <div className="flex-1 min-w-0">
            <div className={cn('font-medium', e.severity === 'rose' ? 'text-destructive-fg' : 'text-foreground')}>{e.label}</div>
            <div className="text-muted-foreground text-[11px] mt-0.5">
              {e.actor}{e.meta && <span className="ml-1 text-muted-foreground">· {e.meta}</span>}
            </div>
          </div>
        </div>
      ))}
    </div>
  );
}
