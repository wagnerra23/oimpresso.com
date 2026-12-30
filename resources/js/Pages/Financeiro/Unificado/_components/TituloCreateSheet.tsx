// TituloCreateSheet — Onda 25 (2026-05-25) US-FIN-021 Insert manual de título.
//
// Sheet drawer inline pra criar novo título a receber OU a pagar. Tipo
// pré-fixado pela origem do click no DropdownMenu "+ Novo título" do header
// (Novo recebimento → tipo='receber' · Novo pagamento → tipo='pagar').
//
// Plano de Contas combobox filtra DCASP por tipo do título — Eliana não vê
// 50+ contas misturadas, só receita/ativo (receber) ou despesa/custo/passivo
// (pagar). Backend defesa em profundidade via assertPlanoCoerente.
//
// Substitui o stub /unificado/novo (Non-Goal #1 do charter v6).

import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Loader2, TrendingUp, TrendingDown } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Grid, Inline, Stack } from '@/Components/layout';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import { PlanoContaCombobox, type PlanoConta } from './PlanoContaCombobox';
import { ClienteCombobox } from './ClienteCombobox';
import { FORMA_PAGAMENTO_OPCOES } from '../_lib/forma-pagamento';
import { FinCampo, FinErrosSoltos } from './FinCampo';
import { focarPrimeiroErro } from '../_lib/focar-erro';
import { hojeLocal } from '@/Lib/datetime-br';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';

// PR I (2026-05-25) G5 — sugestão de valor último/médio por contraparte.
interface ValorSugerido {
  count: number;
  ultimo_valor: number | null;
  media_valor: number | null;
  /** US-FIN-099: só vem na empresa que ligou a função. */
  categoria?: { categoria_id: number | null; plano_conta_id: number | null; vezes: number; de: number } | null;
}

interface Categoria {
  id: number;
  nome: string;
}

/** UC-JUNICA-65: a conta a pagar que a Jana preencheu com a foto de uma nota. A pessoa confere e salva. */
export interface RascunhoDaJana {
  id: number;
  fornecedor: string;
  valor_total: number;
  vencimento: string | null;
  observacoes: string;
}

interface TituloCreateSheetProps {
  open: boolean;
  onClose: () => void;
  tipo: 'receber' | 'pagar';
  categorias: Categoria[];
  planos: PlanoConta[];
  rascunho?: RascunhoDaJana | null;
}

/** Só exibição (texto da sugestão). Não entra em valor gravado. */
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

/** Campos com lugar na gaveta, na ordem da tela — o foco vai ao primeiro com erro. */
const CAMPOS_CRIAR: Array<[string, string]> = [
  ['cliente_descricao', 'cr-desc'], ['valor_total', 'cr-valor'], ['vencimento', 'cr-venc'], ['competencia_mes', 'cr-comp'],
  ['categoria_id', 'cr-cat'], ['forma_pagamento', 'cr-forma'], ['plano_conta_id', 'cr-plano'],
  ['observacoes', 'cr-obs'],
];

export function TituloCreateSheet({ open, onClose, tipo, categorias, planos, rascunho = null }: TituloCreateSheetProps) {
  const kind = tipo === 'receber' ? 'receivable' : 'payable';

  const [sugestao, setSugestao] = useState<ValorSugerido | null>(null);

  const form = useForm({
    tipo,
    cliente_descricao: '',
    observacoes: '',
    categoria_id: '' as number | '',
    plano_conta_id: null as number | null,
    vencimento: hojeLocal(),
    competencia_mes: hojeLocal().slice(0, 7),
    valor_total: 0,
    forma_pagamento: '' as string,
  });

  // Uma chave por abertura da gaveta: o mesmo lançamento enviado duas vezes cria um título só (US-FIN-096).
  const chave = useRef(novaChaveDeEnvio());
  useEffect(() => {
    chave.current = novaChaveDeEnvio();
  }, [open]);

  // Reset quando trocar tipo (usuário fechou drawer e abriu outro). Com o rascunho da Jana, começa preenchido.
  useEffect(() => {
    form.setData({
      tipo,
      cliente_descricao: rascunho?.fornecedor ?? '',
      observacoes: rascunho?.observacoes ?? '',
      categoria_id: '' as number | '',
      plano_conta_id: null as number | null,
      vencimento: rascunho?.vencimento ?? hojeLocal(),
      competencia_mes: hojeLocal().slice(0, 7),
      valor_total: rascunho?.valor_total ?? 0,
      forma_pagamento: '' as string,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tipo, open, rascunho]);

  const enviar = (mesmoAssim: boolean) => {
    const data: Record<string, unknown> = {
      tipo: form.data.tipo,
      cliente_descricao: form.data.cliente_descricao || null,
      observacoes: form.data.observacoes || null,
      categoria_id: form.data.categoria_id === '' ? null : form.data.categoria_id,
      plano_conta_id: form.data.plano_conta_id ?? null,
      vencimento: form.data.vencimento,
      competencia_mes: form.data.competencia_mes || null,
      valor_total: form.data.valor_total,
      forma_pagamento: form.data.forma_pagamento || null,
      ...(rascunho ? { rascunho: rascunho.id } : {}),
      ...(mesmoAssim ? { repetido_ok: true } : {}),
      idempotency_key: chave.current,
    };
    // O `data` nas opções do post é ignorado pelo Inertia: o corpo certo vai pelo transform, como na gaveta da baixa.
    form.transform(() => data as any);
    form.post('/financeiro/unificado', {
      preserveScroll: true,
      onSuccess: () => onClose(),
      onError: (errs) => focarPrimeiroErro(errs as Record<string, string>, CAMPOS_CRIAR),
    });
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    enviar(false);
  };

  const titulo = tipo === 'receber' ? 'Nova conta a receber' : 'Nova conta a pagar';
  const Icon = tipo === 'receber' ? TrendingUp : TrendingDown;
  const errors = form.errors as Record<string, string | undefined>;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[460px] sm:max-w-[460px] gap-0 p-0">
        {/* QA 2026-12-10: o cabeçalho era `os-drawer-head`, classe escopada em `.fin-cowork`
            — a gaveta monta num portal no <body>, fora desse wrapper, então o título ficava
            sem espaçamento e encostado no X. Cabeçalho do DS com espaço reservado pro X. */}
        <SheetHeader className="border-b border-border px-5 pt-5 pb-3 pr-12">
          <SheetTitle className="m-0 inline-flex items-center gap-2 text-base">
            <Icon size={16} aria-hidden className={tipo === 'receber' ? 'text-success-fg' : 'text-destructive-fg'} />
            {titulo}
          </SheetTitle>
          <SheetDescription className="text-[12px]">
            {rascunho
              ? 'A Jana preencheu com a foto da nota. Confira fornecedor, valor e vencimento: nada foi gravado até você salvar.'
              : 'Preencha valor e vencimento; o resto pode ficar para depois. O número do título é gerado ao salvar.'}
          </SheetDescription>
        </SheetHeader>

        <Stack asChild gap={0} className="min-h-0 flex-1">
          <form onSubmit={submit} aria-busy={form.processing}>
            <Stack gap={4} className="flex-1 overflow-y-auto p-5 text-[13px]">
              <FinErrosSoltos errors={errors} campos={[...CAMPOS_CRIAR.map(([c]) => c), 'repetido']} />
              {errors.repetido && (
                <div role="alert" className="rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-[12px] text-warning-fg" data-contract="aviso-de-repetido">
                  <p className="m-0">{errors.repetido}</p>
                  <Button type="button" size="xs" variant="outline" className="mt-2" disabled={form.processing} onClick={() => enviar(true)}>
                    Lançar mesmo assim
                  </Button>
                </div>
              )}

              <FinCampo id="cr-desc" label={tipo === 'receber' ? 'Cliente ou descrição' : 'Fornecedor ou descrição'} error={errors.cliente_descricao}>
                {/* Fila P10 (inventário 2026-07-07) — fecha US-FIN-024: ClienteCombobox
                    (autocomplete server-side, existia órfão desde o PR J) substitui o Input
                    cru. Sugestão de valor por histórico preservada via onBlurCapture no
                    wrapper (o blur do input interno do combobox borbulha até aqui). */}
                <div
                  data-contract="combobox-contraparte-no-novo-titulo"
                  onBlurCapture={async () => {
                    const val = form.data.cliente_descricao.trim();
                    if (val.length < 3) { setSugestao(null); return; }
                    try {
                      const r = await fetch(`/financeiro/unificado/sugerir-valor?contraparte=${encodeURIComponent(val)}&tipo=${tipo}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                      });
                      if (! r.ok) return;
                      const data: ValorSugerido = await r.json();
                      if (data.count > 0) setSugestao(data);
                    } catch { /* silent */ }
                  }}
                >
                  <ClienteCombobox
                    id="cr-desc"
                    value={form.data.cliente_descricao}
                    onChange={(text) => form.setData('cliente_descricao', text)}
                    placeholder={tipo === 'receber' ? 'Ex.: João Silva · serviço de março' : 'Ex.: Papelaria XYZ · material de escritório'}
                    autoFocus
                  />
                </div>
              </FinCampo>
              {/* PR I G5 — sugestão de valor baseada em histórico contraparte.
                  QA 2026-12-10: só a EXIBIÇÃO passou a pt-BR (antes saía com ponto decimal e sem milhar);
                  o "usar o último valor" grava o mesmo número de antes. */}
              {sugestao && sugestao.ultimo_valor !== null && (
                <p role="status" className="-mt-2 text-[11px] text-muted-foreground">
                  Já houve {sugestao.count} lançamento{sugestao.count > 1 ? 's' : ''} com esse nome ·
                  último <b>{brl(sugestao.ultimo_valor)}</b> ·
                  média <b>{sugestao.media_valor != null ? brl(sugestao.media_valor) : '—'}</b>
                  <Button
                    type="button"
                    variant="link"
                    size="xs"
                    className="ml-1 h-6 px-1 text-[11px]"
                    onClick={() => form.setData('valor_total', sugestao.ultimo_valor ?? 0)}
                  >
                    Usar o último valor
                  </Button>
                </p>
              )}

              {sugestao?.categoria && form.data.categoria_id === '' && form.data.plano_conta_id === null && (
                <p role="status" className="-mt-2 text-[11px] text-muted-foreground" data-contract="categoria-sugerida">
                  Nos últimos {sugestao.categoria.de} lançamentos, {sugestao.categoria.vezes} foram em{' '}
                  <b>{[categorias.find((c) => c.id === sugestao.categoria?.categoria_id)?.nome, planos.find((p) => p.id === sugestao.categoria?.plano_conta_id)?.nome].filter(Boolean).join(' · ') || 'outra categoria'}</b>.
                  <Button
                    type="button"
                    variant="link"
                    size="xs"
                    className="ml-1 h-6 px-1 text-[11px]"
                    onClick={() => form.setData((d) => ({ ...d, categoria_id: sugestao.categoria?.categoria_id ?? '', plano_conta_id: sugestao.categoria?.plano_conta_id ?? null }))}
                  >
                    Usar esta classificação
                  </Button>
                </p>
              )}

              <Grid cols={2} gap={3}>
                <FinCampo id="cr-valor" label="Valor (R$)" required error={errors.valor_total}>
                  <Input
                    id="cr-valor"
                    type="number"
                    step="0.01"
                    min="0.01"
                    inputMode="decimal"
                    value={form.data.valor_total || ''}
                    onChange={(e) => form.setData('valor_total', parseFloat(e.target.value) || 0)}
                    placeholder="0,00"
                  />
                </FinCampo>

                <FinCampo id="cr-venc" label="Vencimento" required error={errors.vencimento}>
                  <Input
                    id="cr-venc"
                    type="date"
                    value={form.data.vencimento}
                    onChange={(e) => form.setData('vencimento', e.target.value)}
                  />
                </FinCampo>
              </Grid>

              <FinCampo
                id="cr-comp"
                label="Competência"
                error={errors.competencia_mes}
                hint="O mês em que a conta entra no resultado. A conta de luz de março, lançada em abril, é de março."
              >
                <Input
                  id="cr-comp"
                  type="month"
                  value={form.data.competencia_mes}
                  onChange={(e) => form.setData('competencia_mes', e.target.value)}
                />
              </FinCampo>

              <FinCampo id="cr-cat" label="Categoria" error={errors.categoria_id}>
                <Select
                  value={form.data.categoria_id === '' ? '__none__' : String(form.data.categoria_id)}
                  onValueChange={(v) => form.setData('categoria_id', (v === '__none__' ? '' : v) as unknown as number | '')}
                >
                  <SelectTrigger id="cr-cat">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">Sem categoria</SelectItem>
                    {categorias.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FinCampo>

              <FinCampo id="cr-forma" label="Forma de pagamento" error={errors.forma_pagamento}>
                <Select
                  value={form.data.forma_pagamento || '__none__'}
                  onValueChange={(v) => form.setData('forma_pagamento', v === '__none__' ? '' : v)}
                >
                  <SelectTrigger id="cr-forma">
                    <SelectValue placeholder="A definir" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">A definir</SelectItem>
                    {FORMA_PAGAMENTO_OPCOES.map((o) => (
                      <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FinCampo>

              <FinCampo
                id="cr-plano"
                label="Plano de contas"
                error={errors.plano_conta_id}
                hint="Opcional. Sem plano, o título entra como “a classificar” e você classifica depois."
              >
                <PlanoContaCombobox
                  id="cr-plano"
                  planos={planos}
                  kind={kind}
                  value={form.data.plano_conta_id}
                  onChange={(id) => form.setData('plano_conta_id', id)}
                  placeholder={tipo === 'receber' ? 'Receita ou ativo' : 'Despesa, custo ou passivo'}
                />
              </FinCampo>

              <FinCampo id="cr-obs" label="Observações" error={errors.observacoes}>
                <Textarea
                  id="cr-obs"
                  value={form.data.observacoes}
                  onChange={(e) => form.setData('observacoes', e.target.value)}
                  maxLength={2000}
                  rows={3}
                  className="resize-none"
                  placeholder="Anotações internas (opcional)"
                />
              </FinCampo>
            </Stack>

            <Inline gap={2} justify="end" className="border-t border-border px-5 py-3">
              <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                Cancelar
              </Button>
              <Button type="submit" disabled={form.processing}>
                {form.processing && <Loader2 className="animate-spin" aria-hidden />}
                {form.processing ? 'Salvando…' : `Criar ${tipo === 'receber' ? 'conta a receber' : 'conta a pagar'}`}
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default TituloCreateSheet;
