// TituloEditSheet — Cowork KB-9.75 Financeiro Onda Edit (2026-05-18)
// Sheet drawer inline pra editar campos seguros do título financeiro.
//
// Campos editáveis (R-FIN-008):
//   - cliente_descricao (texto livre — pode renomear/anotar contraparte)
//   - observacoes (texto livre)
//   - categoria_id (dropdown de Categoria do business)
//   - plano_conta_id (combobox DCASP BR filtrado por kind — Onda 24 US-FIN-021)
//   - vencimento (date)
//   - valor_total (number — SOMENTE se status aberto/parcial; bloqueado se quitado/cancelado)
//
// Imutabilidade (ADR fin-tech/0002): tipo, origem, status, emissao NUNCA editáveis aqui.
// PUT /financeiro/unificado/{id} via Inertia useForm — back() + flash success do controller.

import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { Loader2, Lock } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Grid, Inline, Stack } from '@/Components/layout';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import { PlanoContaCombobox, type PlanoConta } from './PlanoContaCombobox';
import { FORMA_PAGAMENTO_OPCOES, formaPagamentoLabel } from '../_lib/forma-pagamento';
import { FinCampo, FinErrosSoltos } from './FinCampo';
import { comAMarcaGravada } from '../_lib/nomes';
import { focarPrimeiroErro } from '../_lib/focar-erro';

/** Campos com lugar na gaveta, na ordem da tela — o foco vai ao primeiro com erro. */
const CAMPOS_EDITAR: Array<[string, string]> = [
  ['cliente_descricao', 'ed-desc'], ['valor_total', 'ed-valor'], ['vencimento', 'ed-venc'],
  ['categoria_id', 'ed-cat'], ['forma_pagamento', 'ed-forma'], ['conta_bancaria_id', 'ed-conta'],
  ['plano_conta_id', 'ed-plano'], ['observacoes', 'ed-obs'],
];

interface Categoria {
  id: number;
  nome: string;
}

interface ContaOpt {
  id: number;
  nome: string;
}

interface Lancamento {
  id: number;
  kind: 'receivable' | 'payable';
  descricao: string;
  contraparte: string;
  /** O que está no banco, com a marca da venda (`#V-5`): ela volta ao gravar. */
  contraparte_gravada?: string;
  referencias?: Record<string, string> | null;
  numero?: string | null;
  categoria: string;
  categoria_id: number | null;
  plano_conta_id: number | null;
  plano_conta_codigo: string | null;
  plano_conta_nome: string | null;
  vencimento: string;
  valor: number;
  observacao: string | null;
  valor_mutavel: boolean;
  // Decisão [W] 2026-12-14: valor novo pedido pelo financeiro espera o dono confirmar (UC-FUED-VP).
  valor_pendente?: number | null;
  status: string;
  // 2026-06-03 — forma de pagamento. Editável só se não-realizada (sem baixa).
  forma_pagamento: string | null;
  forma_pagamento_realizada: boolean;
  // 2026-06-04 — conta bancária prevista (editável).
  conta_bancaria_id: number | null;
}

interface TituloEditSheetProps {
  open: boolean;
  onClose: () => void;
  lancamento: Lancamento;
  categorias: Categoria[];
  planos: PlanoConta[];
  contas: ContaOpt[];
}

export function TituloEditSheet({ open, onClose, lancamento, categorias, planos, contas }: TituloEditSheetProps) {
  const form = useForm({
    cliente_descricao: lancamento.contraparte === '—' ? '' : lancamento.contraparte,
    observacoes: lancamento.observacao ?? '',
    categoria_id: lancamento.categoria_id ?? '',
    plano_conta_id: lancamento.plano_conta_id as number | null,
    vencimento: lancamento.vencimento,
    valor_total: lancamento.valor,
    forma_pagamento: lancamento.forma_pagamento ?? '',
    conta_bancaria_id: (lancamento.conta_bancaria_id ?? '') as number | '',
  });

  // Reset form quando trocar de lançamento sem fechar.
  useEffect(() => {
    form.setData({
      cliente_descricao: lancamento.contraparte === '—' ? '' : lancamento.contraparte,
      observacoes: lancamento.observacao ?? '',
      categoria_id: lancamento.categoria_id ?? '',
      plano_conta_id: lancamento.plano_conta_id as number | null,
      vencimento: lancamento.vencimento,
      valor_total: lancamento.valor,
      forma_pagamento: lancamento.forma_pagamento ?? '',
      conta_bancaria_id: (lancamento.conta_bancaria_id ?? '') as number | '',
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lancamento.id]);

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    // Remove valor_total do payload se imutável (back-end também rejeita por defesa).
    const data: Record<string, unknown> = {
      cliente_descricao: comAMarcaGravada(form.data.cliente_descricao, lancamento.contraparte_gravada ?? '', lancamento.referencias) || null,
      observacoes: form.data.observacoes || null,
      categoria_id: form.data.categoria_id === '' ? null : form.data.categoria_id,
      plano_conta_id: form.data.plano_conta_id ?? null,
      vencimento: form.data.vencimento,
    };
    if (lancamento.valor_mutavel) {
      data.valor_total = form.data.valor_total;
    }
    data.conta_bancaria_id = form.data.conta_bancaria_id === '' ? null : form.data.conta_bancaria_id;
    // Forma só editável quando NÃO-realizada (sem baixa). Realizada vem da baixa (read-only).
    if (!lancamento.forma_pagamento_realizada) {
      data.forma_pagamento = form.data.forma_pagamento || null;
    }
    form.put(`/financeiro/unificado/${lancamento.id}`, {
      ...({ data } as any),
      preserveScroll: true,
      onSuccess: () => onClose(),
      onError: (errs) => focarPrimeiroErro(errs as Record<string, string>, CAMPOS_EDITAR),
    });
  };

  const errors = form.errors as Record<string, string | undefined>;
  const travado = !lancamento.valor_mutavel;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-[460px] sm:max-w-[460px] gap-0 p-0">
        {/* QA 2026-12-10: cabeçalho do DS no lugar do `os-drawer-head` (classe escopada em
            `.fin-cowork`, que não alcança o portal da gaveta) — mesmo cabeçalho das outras
            três gavetas de título. */}
        <SheetHeader className="border-b border-border px-5 pt-5 pb-3 pr-12">
          <SheetTitle className="m-0 text-base">Editar lançamento</SheetTitle>
          <SheetDescription className="text-[12px]">
            {lancamento.numero || `Título #${lancamento.id}`} · {travado
              ? 'já baixado: o valor fica travado, o resto pode mudar.'
              : 'tipo, origem e emissão não mudam aqui.'}
          </SheetDescription>
        </SheetHeader>

        <Stack asChild gap={0} className="min-h-0 flex-1">
          <form onSubmit={submit} aria-busy={form.processing}>
            <Stack gap={4} className="flex-1 overflow-y-auto p-5 text-[13px]">
              <FinErrosSoltos errors={errors} campos={CAMPOS_EDITAR.map(([c]) => c)} />

              <FinCampo
                id="ed-desc"
                label="Cliente, fornecedor ou descrição"
                error={errors.cliente_descricao}
                hint={<>Códigos como <code>#V-123</code> (venda), <code>#OS-</code>, <code>#PC-</code> e <code>#BL-</code> viram links na lista.</>}
              >
                <Input
                  id="ed-desc"
                  value={form.data.cliente_descricao}
                  onChange={(e) => form.setData('cliente_descricao', e.target.value)}
                  placeholder="Ex.: Banner lona 4×1 m · #V-7832"
                  maxLength={255}
                />
              </FinCampo>

              {/* QA 2026-12-10: valor e vencimento sobem para logo depois da descrição, na mesma
                  ordem da gaveta de criar (antes ficavam no fim). Só a posição mudou. */}
              <Grid cols={2} gap={3}>
                <FinCampo
                  id="ed-valor"
                  label={travado
                    ? <>Valor <Lock className="size-3 text-warning-fg" aria-hidden /><span className="sr-only">(travado)</span></>
                    : 'Valor (R$)'}
                  error={errors.valor_total}
                  hint={travado
                    ? 'Título baixado ou cancelado guarda o valor original. Para corrigir, cancele e crie outro.'
                    : lancamento.valor_pendente != null
                      ? `Valor novo de ${lancamento.valor_pendente.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })} espera o dono confirmar no celular. Até lá vale o valor atual.`
                      : undefined}
                >
                  <Input
                    id="ed-valor"
                    type="number"
                    step="0.01"
                    min="0.01"
                    inputMode="decimal"
                    value={form.data.valor_total}
                    onChange={(e) => form.setData('valor_total', parseFloat(e.target.value) || 0)}
                    disabled={travado}
                    className={travado ? 'cursor-not-allowed bg-muted' : ''}
                  />
                </FinCampo>

                <FinCampo id="ed-venc" label="Vencimento" error={errors.vencimento}>
                  <Input
                    id="ed-venc"
                    type="date"
                    value={form.data.vencimento}
                    onChange={(e) => form.setData('vencimento', e.target.value)}
                  />
                </FinCampo>
              </Grid>

              <FinCampo id="ed-cat" label="Categoria" error={errors.categoria_id}>
                <Select
                  value={form.data.categoria_id === '' ? '__none__' : String(form.data.categoria_id)}
                  onValueChange={(v) => form.setData('categoria_id', (v === '__none__' ? '' : v) as unknown as number | '')}
                >
                  <SelectTrigger id="ed-cat">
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

              {/* 2026-06-03 — Forma de pagamento. Editável só se não-realizada (sem baixa);
                  quando pago, mostra só leitura a forma que veio da baixa. */}
              <FinCampo
                id="ed-forma"
                label="Forma de pagamento"
                error={errors.forma_pagamento}
                hint={lancamento.forma_pagamento_realizada ? 'Vem da baixa e não muda aqui.' : undefined}
              >
                {lancamento.forma_pagamento_realizada ? (
                  <Input
                    id="ed-forma"
                    value={formaPagamentoLabel(lancamento.forma_pagamento)}
                    readOnly
                    disabled
                    className="cursor-not-allowed bg-muted"
                  />
                ) : (
                  <Select
                    value={form.data.forma_pagamento || '__none__'}
                    onValueChange={(v) => form.setData('forma_pagamento', v === '__none__' ? '' : v)}
                  >
                    <SelectTrigger id="ed-forma">
                      <SelectValue placeholder="A definir" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__none__">A definir</SelectItem>
                      {FORMA_PAGAMENTO_OPCOES.map((o) => (
                        <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              </FinCampo>

              {/* 2026-06-04 — Conta bancária (prevista). Pedido Wagner: trocar conta no Editar. */}
              <FinCampo id="ed-conta" label="Conta bancária" error={errors.conta_bancaria_id}>
                <Select
                  value={form.data.conta_bancaria_id === '' ? '__none__' : String(form.data.conta_bancaria_id)}
                  onValueChange={(v) => form.setData('conta_bancaria_id', (v === '__none__' ? '' : Number(v)) as number | '')}
                >
                  <SelectTrigger id="ed-conta">
                    <SelectValue placeholder="Escolha a conta" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">Nenhuma</SelectItem>
                    {contas.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FinCampo>

              {/* Onda 24 (2026-05-25) US-FIN-021 — Plano de Contas BR DCASP filtrado por kind. */}
              <FinCampo
                id="ed-plano"
                label="Plano de contas"
                error={errors.plano_conta_id}
                hint={lancamento.kind === 'receivable'
                  ? 'Só aparecem contas de receita e ativo, para o título entrar certo no DRE.'
                  : 'Só aparecem contas de despesa, custo e passivo, para o título entrar certo no DRE.'}
              >
                <PlanoContaCombobox
                  id="ed-plano"
                  planos={planos}
                  kind={lancamento.kind}
                  value={form.data.plano_conta_id}
                  onChange={(id) => form.setData('plano_conta_id', id)}
                  placeholder={lancamento.kind === 'receivable' ? 'Receita ou ativo' : 'Despesa, custo ou passivo'}
                />
              </FinCampo>

              <FinCampo id="ed-obs" label="Observações" error={errors.observacoes}>
                <Textarea
                  id="ed-obs"
                  value={form.data.observacoes}
                  onChange={(e) => form.setData('observacoes', e.target.value)}
                  maxLength={2000}
                  rows={4}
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
                {form.processing ? 'Salvando…' : 'Salvar alterações'}
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default TituloEditSheet;
