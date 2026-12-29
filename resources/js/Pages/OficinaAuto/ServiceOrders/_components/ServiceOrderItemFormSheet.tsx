// ServiceOrderItemFormSheet — drawer lateral 480px pra criar/editar item de OS.
// Wave 5 US-OFICINA-005-bis (depende de PR #1624 backend Wave 1.3).
//
// Consome endpoints:
//   POST   /oficina-auto/ordens-servico/{order}/items          (modo create)
//   PUT    /oficina-auto/ordens-servico/{order}/items/{item}   (modo edit)
//
// Multi-tenant Tier 0 [ADR 0093]: NUNCA injeta business_id no payload.
// Controller deriva de auth()->user(). Payload aqui só carrega
// { tipo, descricao, quantidade, valor_unitario, product_id, notes }.
//
// CRÍTICO React 19 — useCallback nos handlers, useMemo no total calculado
// (lição PR #717 SaleSheet/FsmActionPanel: re-render loop em descendentes).
//
// Visual canon ADR 0190 — botão Salvar = PageHeaderPrimary roxo 295 universal
// (não <Button> shadcn cinza). Drawer lateral 480px = padrão form simples
// (760px reservado pra cadastros complexos; ADR 0179 §Drawer-lateral).

import { useCallback, useEffect, useMemo, useState } from 'react';
import { Loader2, Package, Save, UserCog, Wrench, X } from 'lucide-react';
import { toast } from 'sonner';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Label } from '@/Components/ui/label';
import { PageHeaderPrimary } from '@/Components/PageHeader/PageHeaderPrimary';
import type { ItemTipo, ServiceOrderItemDto } from './ServiceOrderItemRow';
import { AVISO_NOVO_SIM } from './avisoNovoSim';
import EscolhaRemota, { type Opcao } from '../../_components/recursos/EscolhaRemota';

interface Props {
  serviceOrderId: number;
  item?: ServiceOrderItemDto | null;
  /** Versão da OS que está na tela: com ela, o servidor recusa apagar o que outra pessoa mudou. */
  versao?: string;
  /** Quem está vendo não pode ver valores: o preço não aparece nem vai no pedido. */
  semValores?: boolean;
  /** Função `pecas`: a peça sai do saldo ao ser separada, e não só na conclusão. */
  separaAntes?: boolean;
  /** Quanto deste item já está separado; já não conta no saldo que a busca mostra. */
  separado?: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSaved: (item: ServiceOrderItemDto) => void;
}

interface PecaDoEstoque extends Opcao { preco?: number | null; saldo?: number | null }

const TIPO_OPTIONS: Array<{ value: ItemTipo; label: string; icon: typeof Wrench; hint: string }> = [
  { value: 'peca', label: 'Peça', icon: Package, hint: 'Pastilha, filtro, óleo' },
  { value: 'mao_obra', label: 'Mão de obra', icon: Wrench, hint: 'Hora trabalhada pelo mecânico' },
  { value: 'servico_terceiro', label: 'Serviço de terceiro', icon: UserCog, hint: 'Feito fora da oficina' },
];

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta?.getAttribute('content') ?? '';
}

/**
 * Valor vindo do SERVIDOR (cast decimal do Eloquent = string com PONTO: "850.50", "1.000") ou
 * número do controller. NÃO é texto digitado pt-BR: o `toFloat` antigo tirava todo ponto antes
 * de ler e transformava "850.50" em 85050 e "1.000" em 1000 — editar um item sem mexer no preço
 * gravava o valor inflado (provado em tests/js/oficina-item-valor-ptbr.test.tsx, UC-OED-13).
 */
function numeroDoServidor(value: number | string | null | undefined): number {
  if (value === null || value === undefined || value === '') return 0;
  const n = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(n) ? n : 0;
}

/** Arredonda no envio (regra mestre de valor: nada de float locale-ambíguo pro servidor). */
function arredondar(n: number, casas: number): number {
  const f = 10 ** casas;
  return Math.round(n * f) / f;
}

function formatBRL(num: number): string {
  return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export default function ServiceOrderItemFormSheet({
  serviceOrderId,
  item,
  versao,
  semValores = false,
  separaAntes = false,
  separado = 0,
  open,
  onOpenChange,
  onSaved,
}: Props) {
  const isEdit = !!item;

  const [tipo, setTipo] = useState<ItemTipo>('peca');
  const [descricao, setDescricao] = useState('');
  /** Peça do cadastro: com ela, concluir a OS baixa o estoque. */
  const [peca, setPeca] = useState<PecaDoEstoque | null>(null);
  // Números, não texto: a digitação pt-BR ("1.234,56") é lida pelo NumericInputPtBR do DS.
  const [quantidade, setQuantidade] = useState<number>(1);
  const [valorUnitario, setValorUnitario] = useState<number>(0);
  const [notes, setNotes] = useState('');
  const [saving, setSaving] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  // Reset state ao abrir/trocar item (modo create vs edit).
  useEffect(() => {
    if (!open) return;
    if (item) {
      setTipo(item.tipo);
      setDescricao(item.descricao);
      setQuantidade(numeroDoServidor(item.quantidade));
      setValorUnitario(numeroDoServidor(item.valor_unitario));
      setNotes(item.notes ?? '');
      setPeca(item.product_id ? { id: item.product_id, nome: item.produto_nome ?? item.descricao } : null);
    } else {
      setTipo('peca');
      setDescricao('');
      setQuantidade(1);
      setValorUnitario(0);
      setNotes('');
      setPeca(null);
    }
    setFieldErrors({});
  }, [open, item]);

  // Trocar de peça troca o que ela preencheu; o que a pessoa escreveu fica.
  const escolherPeca = useCallback((nova: PecaDoEstoque | null) => {
    if (nova) {
      setDescricao((d) => (d.trim() === '' || d === peca?.nome ? nova.nome : d));
      setValorUnitario((v) => ((v === 0 || v === peca?.preco) && nova.preco ? nova.preco : v));
    }
    setPeca(nova);
  }, [peca]);

  // A separação é da peça gravada no item: trocou a peça na tela, o texto não fala mais dela.
  const separadoDe = (id: number): string | null =>
    separado > 0 && id === item?.product_id ? `${separado.toLocaleString('pt-BR')} ${separado === 1 ? 'separada' : 'separadas'} para esta OS` : null;

  const totalCalculado = useMemo(() => {
    return quantidade * valorUnitario;
  }, [quantidade, valorUnitario]);

  const handleSubmit = useCallback(
    async (e: React.FormEvent) => {
      e.preventDefault();
      setSaving(true);
      setFieldErrors({});

      // Multi-tenant Tier 0 [ADR 0093]: NUNCA enviar business_id (Controller deriva).
      const payload = {
        tipo,
        descricao: descricao.trim(),
        quantidade: arredondar(quantidade, 3),
        ...(semValores ? {} : { valor_unitario: arredondar(valorUnitario, 2) }),
        product_id: tipo === 'peca' ? (peca?.id ?? null) : null,
        notes: notes.trim() || null,
        ...(isEdit && versao ? { versao } : {}),
      };

      const url = isEdit
        ? `/oficina-auto/ordens-servico/${serviceOrderId}/items/${item!.id}`
        : `/oficina-auto/ordens-servico/${serviceOrderId}/items`;
      const method = isEdit ? 'PUT' : 'POST';

      try {
        const res = await fetch(url, {
          method,
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify(payload),
        });

        if (res.status === 422) {
          const json = await res.json();
          if (json?.errors) {
            setFieldErrors(json.errors);
            toast.error('Verifique os campos destacados.');
          } else {
            toast.error(json?.message ?? 'Validação falhou.');
          }
          return;
        }
        if (!res.ok) {
          const json = await res.json().catch(() => ({}));
          toast.error(json?.message ?? `Erro HTTP ${res.status}`);
          return;
        }

        const json = (await res.json()) as ServiceOrderItemDto & { precisa_nova_aprovacao?: boolean };
        toast.success(isEdit ? 'Item atualizado.' : 'Item adicionado.');
        if (json.precisa_nova_aprovacao) toast.info(AVISO_NOVO_SIM);
        onSaved(json);
        onOpenChange(false);
      } catch (err) {
        toast.error(err instanceof Error ? err.message : 'Erro de rede.');
      } finally {
        setSaving(false);
      }
    },
    [tipo, descricao, quantidade, valorUnitario, notes, peca, isEdit, item, serviceOrderId, onSaved, onOpenChange, semValores, versao],
  );

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent
        side="right"
        className="!w-full sm:!max-w-[480px] flex flex-col p-0 overflow-hidden"
      >
        <SheetHeader className="px-6 pt-6 pb-4 border-b border-border">
          <SheetTitle className="text-lg font-semibold">
            {isEdit ? 'Editar item' : 'Adicionar item'}
          </SheetTitle>
          <SheetDescription className="text-sm text-muted-foreground">
            {isEdit
              ? 'Atualiza descrição, quantidade ou valor do item lançado.'
              : 'Peça, mão de obra ou serviço de terceiro.'}
          </SheetDescription>
        </SheetHeader>

        <form
          onSubmit={handleSubmit}
          className="flex-1 flex flex-col overflow-hidden"
          id="service-order-item-form"
        >
          <div className="flex-1 overflow-y-auto px-6 py-5 space-y-5">
            {/* Tipo — radio 3 opções */}
            <div>
              <Label className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground mb-2 block">
                Tipo *
              </Label>
              <div className="grid grid-cols-1 gap-1.5">
                {TIPO_OPTIONS.map((opt) => {
                  const Icon = opt.icon;
                  const selected = tipo === opt.value;
                  return (
                    <button
                      key={opt.value}
                      type="button"
                      onClick={() => setTipo(opt.value)}
                      className={
                        'flex items-center gap-3 rounded-md border px-3 py-2 text-left transition-all ' +
                        (selected
                          ? 'border-foreground bg-foreground/5'
                          : 'border-border hover:border-muted-foreground/40 hover:bg-muted')
                      }
                      aria-pressed={selected}
                    >
                      <Icon size={16} className={selected ? 'text-foreground' : 'text-muted-foreground'} />
                      <div className="min-w-0 flex-1">
                        <div className="text-sm font-medium text-foreground">{opt.label}</div>
                        <div className="text-[11px] text-muted-foreground">{opt.hint}</div>
                      </div>
                      <span
                        className={
                          'h-3.5 w-3.5 rounded-full border-2 shrink-0 ' +
                          (selected ? 'border-foreground bg-foreground' : 'border-border')
                        }
                        aria-hidden
                      />
                    </button>
                  );
                })}
              </div>
              {fieldErrors.tipo && (
                <p className="text-xs text-destructive mt-1">{fieldErrors.tipo[0]}</p>
              )}
            </div>

            {tipo === 'peca' ? (
              <div>
                <Label htmlFor="item-peca" className="mb-1 block text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                  Peça do estoque
                </Label>
                <EscolhaRemota<PecaDoEstoque>
                  id="item-peca"
                  url={`ordens-servico/${serviceOrderId}/pecas-do-estoque`}
                  valor={peca}
                  opcional
                  detalhe={(p) => {
                    if (p.saldo == null) return null;
                    const daOs = separadoDe(p.id);
                    return daOs ? `${p.saldo.toLocaleString('pt-BR')} ${p.saldo === 1 ? 'livre' : 'livres'}, ${daOs}` : `${p.saldo.toLocaleString('pt-BR')} em estoque`;
                  }}
                  onEscolher={escolherPeca}
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  {peca ? [separadoDe(peca.id), separaAntes ? 'Sai do estoque quando é separada para a OS' : 'Sai do estoque quando o serviço for concluído'].filter(Boolean).join('. ').concat('.') : 'Opcional. Sem ela, o item entra na OS e o estoque não muda.'}
                </p>
                {fieldErrors.product_id && (
                  <p className="text-xs text-destructive mt-1">{fieldErrors.product_id[0]}</p>
                )}
              </div>
            ) : null}

            {/* Descrição */}
            <div>
              <Label htmlFor="item-descricao" className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                Descrição *
              </Label>
              <Input
                id="item-descricao"
                type="text"
                maxLength={255}
                value={descricao}
                onChange={(e) => setDescricao(e.target.value)}
                placeholder="Ex.: Pastilha de freio dianteira"
                required
                className="mt-1"
              />
              {fieldErrors.descricao && (
                <p className="text-xs text-destructive mt-1">{fieldErrors.descricao[0]}</p>
              )}
            </div>

            {/* Quantidade + Valor unitário */}
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label htmlFor="item-quantidade" className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                  Quantidade *
                </Label>
                <NumericInputPtBR
                  id="item-quantidade"
                  precision={Number.isInteger(quantidade) ? 0 : 3}
                  value={quantidade}
                  onChange={setQuantidade}
                  required
                  className="mt-1 tabular-nums"
                />
                {fieldErrors.quantidade && (
                  <p className="text-xs text-destructive mt-1">{fieldErrors.quantidade[0]}</p>
                )}
              </div>
              {semValores ? null : <div>
                <Label htmlFor="item-valor-unitario" className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                  Valor unit. (R$) *
                </Label>
                <NumericInputPtBR
                  id="item-valor-unitario"
                  precision={2}
                  value={valorUnitario}
                  onChange={setValorUnitario}
                  placeholder="0,00"
                  required
                  className="mt-1 tabular-nums"
                />
                {fieldErrors.valor_unitario && (
                  <p className="text-xs text-destructive mt-1">{fieldErrors.valor_unitario[0]}</p>
                )}
              </div>}
            </div>

            {/* Total calc client-side (readonly visual) */}
            {semValores ? null : <div className="rounded-md border border-emerald-200 bg-emerald-50/60 px-3 py-2 flex items-center justify-between">
              <span className="text-[10.5px] font-semibold uppercase tracking-wider text-emerald-800">
                Total
              </span>
              <span className="text-base tabular-nums font-semibold text-emerald-800">
                {formatBRL(totalCalculado)}
              </span>
            </div>}

            {/* Notes opcional */}
            <div>
              <Label htmlFor="item-notes" className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                Observação (opcional)
              </Label>
              <textarea
                id="item-notes"
                rows={3}
                maxLength={1000}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Detalhes adicionais sobre o item…"
                className="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm"
              />
              {fieldErrors.notes && (
                <p className="text-xs text-destructive mt-1">{fieldErrors.notes[0]}</p>
              )}
            </div>
          </div>

          {/* Footer sticky com ações */}
          <div className="border-t border-border px-6 py-3 bg-background flex items-center justify-end gap-2">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => onOpenChange(false)}
              disabled={saving}
            >
              <X className="size-4 mr-1" />
              Cancelar
            </Button>
            {saving ? (
              <Button type="button" size="sm" disabled>
                <Loader2 className="size-4 mr-1 animate-spin" />
                Salvando…
              </Button>
            ) : (
              <PageHeaderPrimary
                label={isEdit ? 'Salvar' : 'Adicionar'}
                icon={Save}
                onClick={() => {
                  // PageHeaderPrimary renderiza <button type="button"> — disparamos submit
                  // do form ancestral via id estável. Garante validação HTML5 dos required.
                  const formEl = document.getElementById(
                    'service-order-item-form',
                  ) as HTMLFormElement | null;
                  if (formEl) formEl.requestSubmit();
                }}
              />
            )}
          </div>
        </form>
      </SheetContent>
    </Sheet>
  );
}
