// @memcofre tela=/aprovar-os/{token} module=OficinaAuto
// Rota PÚBLICA sem auth — cliente aprova/rejeita OS via WhatsApp + PIN (US-OFICINA-006)
// Charter: AprovacaoPublica.charter.md
// Multi-tenant Tier 0: token HMAC + business_id assinado (ADR 0093)

import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Wrench, ShieldCheck, AlertTriangle, Check, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline } from '@/Components/layout';

interface OsVehicle {
  plate: string;
  vehicle_type: string;
  nome?: string | null;
}

interface OsPayload {
  id: number;
  numero: string;
  /** Nome da oficina: quem recebeu o link precisa saber de quem é. */
  oficina?: string | null;
  order_type: string;
  status: string;
  entered_at: string | null;
  expected_completion: string | null;
  vehicle: OsVehicle | null;
}

interface OrcamentoItem {
  /** Só com a escolha por item ligada na oficina. */
  id?: number;
  seguranca?: boolean;
  condicao?: string | null;
  tipo: string;
  descricao: string;
  quantidade: number;
  valor_unitario: number;
  valor_total: number;
}

/** Só chega depois do PIN conferido (CDC art. 40: orçamento discriminado antes de aprovar). */
interface Orcamento {
  /** A oficina deixa aprovar só parte do orçamento. */
  por_item?: boolean;
  itens: OrcamentoItem[];
  total: number;
}

const SERVICO: Record<string, string> = { mecanica: 'Mecânica e reparo', manutencao: 'Manutenção' };

const TIPO_LABEL: Record<string, string> = {
  peca: 'Peça',
  mao_obra: 'Mão de obra',
  servico_terceiro: 'Serviço de terceiro',
};

const brl = (n: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);

type Decisao = 'conferir' | 'aprovar' | 'rejeitar';

/** Formato do `flash` compartilhado em HandleInertiaRequests: as três chaves sempre vêm, nulas quando não há aviso. */
interface Flash {
  success?: string | null;
  error?: string | null;
  info?: string | null;
}

interface Props {
  erro: 'link_invalido' | null;
  mensagem: string | null;
  token: string;
  os: OsPayload | null;
  orcamento: Orcamento | null;
  tentativasRestantes: number;
}

export default function AprovacaoPublica({ erro, mensagem, token, os, orcamento, tentativasRestantes }: Props) {
  const { flash } = usePage<{ flash?: Flash }>().props;
  const aviso = flash?.success
    ? { tipo: 'success' as const, texto: flash.success }
    : flash?.error
      ? { tipo: 'error' as const, texto: flash.error }
      : flash?.info
        ? { tipo: 'info' as const, texto: flash.info }
        : null;
  const [decisao, setDecisao] = useState<Decisao | null>(null);

  const { data, setData, transform, post, processing, errors, reset } = useForm({
    pin: '',
    decisao: '' as Decisao | '',
  });

  // Escolha por item: tudo nasce marcado; o que o cliente desmarca não é feito.
  const porItem = orcamento?.por_item === true;
  const [fora, setFora] = useState<number[]>([]);
  const [ciencia, setCiencia] = useState('');
  const escolhidos = (orcamento?.itens ?? []).filter((i) => i.id === undefined || !fora.includes(i.id));
  const parcial = porItem && fora.length > 0;
  const risco = parcial && (orcamento?.itens ?? []).some((i) => i.seguranca && i.id !== undefined && fora.includes(i.id));
  const totalEscolhido = parcial ? escolhidos.reduce((soma, i) => soma + i.valor_total, 0) : (orcamento?.total ?? 0);

  // 1º passo: o PIN abre o orçamento. 2º passo: aprovar/recusar o que está na tela, sem PIN de
  // novo (ele já foi conferido e consumido pelo servidor).
  function enviar(e: { preventDefault: () => void }, escolha: Decisao) {
    e.preventDefault();
    setDecisao(escolha);
    transform((d) => ({ ...d, decisao: escolha, pin: escolha === 'conferir' ? d.pin : '',
      ...(escolha === 'aprovar' && parcial ? { itens: escolhidos.map((i) => i.id), ciencia: risco ? ciencia.trim() : null } : {}) }));
    post(`/aprovar-os/${token}`, {
      preserveScroll: true,
      onFinish: () => reset('pin'),
    });
  }

  // ────────────────────────────────────────────────────────────
  // Empty state: token inválido/expirado
  // ────────────────────────────────────────────────────────────
  if (erro === 'link_invalido' || os === null) {
    // Depois de aprovar a OS sai de `orcamento` e o link deixa de valer: quem acabou de
    // aprovar vê a confirmação, não "link inválido".
    if (aviso?.tipo === 'success') {
      return (
        <div className="min-h-screen bg-muted/30 flex items-center justify-center px-4 py-8">
          <Head title="Aprovação OS" />
          <div className="max-w-md w-full bg-card rounded-lg border shadow-sm p-6 text-center">
            <div className="inline-flex items-center justify-center size-12 rounded-full bg-primary/10 text-primary mb-4">
              <Check className="size-6" />
            </div>
            <h1 className="text-lg font-semibold mb-2">Aprovação OS</h1>
            <p className="text-sm text-muted-foreground">{aviso.texto}</p>
          </div>
        </div>
      );
    }

    return (
      <div className="min-h-screen bg-muted/30 flex items-center justify-center px-4 py-8">
        <Head title="Link inválido · Aprovação OS" />
        <div className="max-w-md w-full bg-card rounded-lg border shadow-sm p-6 text-center">
          <div className="inline-flex items-center justify-center size-12 rounded-full bg-destructive/10 text-destructive mb-4">
            <AlertTriangle className="size-6" />
          </div>
          <h1 className="text-lg font-semibold mb-2">Link inválido</h1>
          <p className="text-sm text-muted-foreground">
            {mensagem ?? 'Este link expirou ou é inválido. Entre em contato com a oficina pra solicitar um novo link.'}
          </p>
        </div>
      </div>
    );
  }

  const lockedOut = tentativasRestantes === 0;

  return (
    <div className="min-h-screen bg-muted/30 flex items-center justify-center px-4 py-8">
      <Head title={`Aprovação OS #${os.numero} · Oficina Auto`} />

      <div className="max-w-md w-full space-y-4">
        {/* Cabeçalho */}
        <div className="text-center">
          <div className="inline-flex items-center justify-center size-12 rounded-full bg-primary/10 text-primary mb-3">
            <Wrench className="size-6" />
          </div>
          {os.oficina ? <p className="text-sm font-medium text-foreground">{os.oficina}</p> : null}
          <h1 className="text-xl font-bold">Orçamento da OS #{os.numero}</h1>
          <p className="text-sm text-muted-foreground mt-1">
            {orcamento
              ? 'Confira os itens e o valor antes de aprovar.'
              : 'Digite o PIN recebido para ver o orçamento.'}
          </p>
        </div>

        {/* Card info OS */}
        <div className="bg-card rounded-lg border shadow-sm p-5 space-y-3">
          <h2 className="font-semibold text-sm uppercase text-muted-foreground tracking-wide">
            Resumo do serviço
          </h2>

          <dl className="space-y-2 text-sm">
            {os.vehicle && (
              <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Veículo</dt>
                <dd className="text-right font-medium tabular-nums">{os.vehicle.nome ? `${os.vehicle.nome} · ` : ''}{os.vehicle.plate}</dd>
              </div>
            )}
            <div className="flex justify-between gap-4">
              <dt className="text-muted-foreground">Tipo</dt>
              <dd className="font-medium">{SERVICO[os.order_type] ?? os.order_type}</dd>
            </div>
            {os.entered_at && (
              <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Entrada</dt>
                <dd>{new Date(os.entered_at).toLocaleDateString('pt-BR')}</dd>
              </div>
            )}
            {os.expected_completion && (
              <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Previsão entrega</dt>
                <dd>{new Date(os.expected_completion).toLocaleDateString('pt-BR')}</dd>
              </div>
            )}
          </dl>
        </div>

        {/* Orçamento discriminado — só depois do PIN */}
        {orcamento && (
          <div className="bg-card rounded-lg border shadow-sm p-5 space-y-3">
            <h2 className="font-semibold text-sm uppercase text-muted-foreground tracking-wide">Orçamento</h2>
            {orcamento.itens.length === 0 ? (
              <p className="text-sm text-muted-foreground">A oficina ainda não lançou itens neste orçamento.</p>
            ) : (
              <ul className="divide-y text-sm">
                {orcamento.itens.map((item, i) => (
                  <Inline asChild key={i} gap={4} align="stretch" justify="between" className="py-2">
                  <li>
                    {porItem && item.id !== undefined ? (
                      <Checkbox
                        className="mt-0.5"
                        aria-label={`Fazer: ${item.descricao}`}
                        checked={!fora.includes(item.id)}
                        onCheckedChange={(v) => setFora((a) => (v === true ? a.filter((x) => x !== item.id) : [...a, item.id as number]))}
                      />
                    ) : null}
                    <div className="min-w-0 flex-1">
                      <p className="font-medium break-words">{item.descricao}</p>
                      <p className="text-xs text-muted-foreground">
                        {item.seguranca ? 'Segurança · ' : ''}{TIPO_LABEL[item.tipo] ?? item.tipo}{item.condicao ? ` ${item.condicao}` : ''} · {item.quantidade.toLocaleString('pt-BR')} ×{' '}
                        <span className="tabular-nums">{brl(item.valor_unitario)}</span>
                      </p>
                    </div>
                    <span className="font-medium tabular-nums shrink-0">{brl(item.valor_total)}</span>
                  </li>
                  </Inline>
                ))}
              </ul>
            )}
            <Inline gap={4} align="stretch" justify="between" className="pt-2 border-t text-sm">
              <span className="font-medium">{parcial ? 'Total do que você marcou' : 'Total'}</span>
              <span className="font-bold tabular-nums">{brl(totalEscolhido)}</span>
            </Inline>
          </div>
        )}

        {/* Aviso do servidor — anunciado ao leitor de tela (erro interrompe, os outros esperam) */}
        {aviso && (
          <div
            data-testid="aprovacao-aviso"
            role={aviso.tipo === 'error' ? 'alert' : 'status'}
            aria-live={aviso.tipo === 'error' ? 'assertive' : 'polite'}
            className={`rounded-md border p-3 text-sm ${
              aviso.tipo === 'success'
                ? 'bg-success-soft border-success/20 text-success-fg'
                : aviso.tipo === 'error'
                  ? 'bg-destructive/10 border-destructive/30 text-destructive'
                  : 'bg-muted border-border text-foreground'
            }`}
          >
            {aviso.texto}
          </div>
        )}

        {orcamento ? (
          /* Decisão — o PIN já foi conferido */
          <div className="bg-card rounded-lg border shadow-sm p-5">
            {risco ? (
              <div className="mb-4">
                <p role="alert" className="mb-2 text-sm text-destructive-fg">
                  Você desmarcou um item de segurança. Escreva seu nome para confirmar que sabe do risco de rodar assim.
                </p>
                <Label htmlFor="ciencia">Seu nome</Label>
                <Input id="ciencia" value={ciencia} maxLength={120} autoComplete="name" onChange={(e) => setCiencia(e.target.value)} />
              </div>
            ) : null}
            <div className="grid grid-cols-[auto_1fr] gap-2">
              <Button type="button" variant="outline" disabled={processing} onClick={(e) => enviar(e, 'rejeitar')}>
                <X className="size-4 mr-1.5" />
                {processing && decisao === 'rejeitar' ? 'Enviando…' : 'Recusar'}
              </Button>
              <Button
                type="button"
                className="min-w-0 px-3"
                disabled={processing || (porItem && escolhidos.length === 0) || (risco && ciencia.trim() === '')}
                onClick={(e) => enviar(e, 'aprovar')}
              >
                <Check className="size-4 mr-1.5" />
                {processing && decisao === 'aprovar' ? 'Enviando…' : parcial ? 'Aprovar os marcados' : 'Aprovar orçamento'}
              </Button>
            </div>
          </div>
        ) : (
          /* PIN — abre o orçamento */
          <div className="bg-card rounded-lg border shadow-sm p-5 space-y-4">
            <div className="flex items-center gap-2 text-sm">
              <ShieldCheck className="size-4 text-primary" />
              <span className="font-medium">Digite o PIN recebido</span>
            </div>

            {lockedOut && (
              <p
                data-testid="aprovacao-pin-travado"
                role="alert"
                className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
              >
                O PIN foi digitado errado 5 vezes e a conferência travou. Peça à oficina um novo link de
                aprovação.
              </p>
            )}

            <form className="space-y-3" onSubmit={(e) => enviar(e, 'conferir')}>
              <div>
                <Label htmlFor="pin" className="sr-only">
                  PIN de 4 dígitos
                </Label>
                <Input
                  id="pin"
                  type="text"
                  inputMode="numeric"
                  pattern="\d{4}"
                  maxLength={4}
                  autoComplete="one-time-code"
                  placeholder="0000"
                  value={data.pin}
                  onChange={(e) => setData('pin', e.target.value.replace(/\D/g, '').slice(0, 4))}
                  disabled={processing || lockedOut}
                  autoFocus={!lockedOut}
                  aria-invalid={errors.pin ? true : undefined}
                  aria-describedby={errors.pin ? 'pin-erro pin-tentativas' : 'pin-tentativas'}
                  className="text-center text-2xl tracking-[0.5em] font-mono h-14"
                />
                {errors.pin && (
                  <p id="pin-erro" role="alert" className="text-xs text-destructive mt-1">
                    {errors.pin}
                  </p>
                )}
                {!lockedOut && tentativasRestantes < 5 && (
                  <p id="pin-tentativas" className="text-xs text-muted-foreground mt-1.5 text-center">
                    {tentativasRestantes} tentativa(s) restante(s)
                  </p>
                )}
              </div>

              <Button type="submit" className="w-full" disabled={processing || lockedOut || data.pin.length !== 4}>
                <ShieldCheck className="size-4 mr-1.5" />
                {processing && decisao === 'conferir' ? 'Conferindo…' : 'Ver orçamento'}
              </Button>
            </form>
          </div>
        )}

        <p className="text-xs text-center text-muted-foreground">
          Link válido por 7 dias · oimpresso.com
        </p>
      </div>
    </div>
  );
}
