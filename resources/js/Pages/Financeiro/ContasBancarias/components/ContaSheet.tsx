// Nova conta / Editar conta — cadastro da conta do núcleo (`accounts`) na tela única de contas (decisão [W]
// 2026-10-27, opção A). Grava pelos endpoints do ContaBancariaController (UC-CTB-06..09):
//   POST /financeiro/contas-bancarias            → criar (com saldo de abertura opcional)
//   PUT  /financeiro/contas-bancarias/{id}/cadastro → editar (nunca toca no saldo)
//
// VALOR (regra mestre): o saldo de abertura sai com 2 casas e vírgula decimal ("1234,56"), nunca float cru;
// o servidor converte pelo mesmo `num_uf` do cadastro Blade. A tela não soma nem formata saldo.
// O que se envia e como o servidor valida NÃO mudou no lote de QA 2026-12-10 — só rótulo, erro e estado.

import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { toast } from 'sonner';
import { Plus, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Components/ui/sheet';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline, Stack } from '@/Components/layout';
import { totalParaEnvio } from '@/Pages/Financeiro/Despesas/_lib/total-envio';
import { devolverFoco } from '../_lib/bancos';

export interface TipoConta {
  id: number;
  nome: string;
  subtipos: { id: number; nome: string }[];
}

export interface ContaCadastro {
  id: number;
  name: string;
  account_number: string | null;
  account_type_id: number | null;
  note: string | null;
  account_details: { label?: string | null; value?: string | null }[];
}

const SEM_TIPO = '__sem_tipo';

/** Ordem dos campos na tela: ao voltar erro do servidor, o foco vai ao primeiro com erro. */
const ORDEM_CAMPOS: [string, string][] = [
  ['name', 'cb-nome'],
  ['account_type_id', 'cb-tipo'],
  ['account_number', 'cb-numero'],
  ['opening_balance', 'cb-saldo'],
  ['account_details', 'cb-detalhe-0-rotulo'],
  ['note', 'cb-obs'],
];

/** aria-invalid + aria-describedby do campo, apontando para o FieldError (role=alert) logo abaixo. */
const a11yErro = (id: string, erro?: string) =>
  erro ? { 'aria-invalid': true as const, 'aria-describedby': `${id}-erro` } : {};

export function ContaSheet({ conta, tipos, retornoFoco, retornoReserva, onClose }: {
  /** null = Nova conta. */
  conta: ContaCadastro | null;
  tipos: TipoConta[];
  /** id do botão que abriu o painel — recebe o foco ao fechar. */
  retornoFoco?: string | null;
  /** id usado se o de cima já não existir (ex.: o vazio "Cadastrar a primeira conta" sumiu com a conta criada). */
  retornoReserva?: string;
  onClose: () => void;
}) {
  const nova = conta === null;
  const form = useForm({
    name: conta?.name ?? '',
    account_type_id: conta?.account_type_id ? String(conta.account_type_id) : '',
    account_number: conta?.account_number ?? '',
    saldo: 0,
    account_details: (conta?.account_details?.length ? conta.account_details : [{ label: '', value: '' }])
      .map((d) => ({ label: d.label ?? '', value: d.value ?? '' })),
    note: conta?.note ?? '',
  });

  const erros = form.errors as Record<string, string | undefined>;
  // O servidor valida `opening_balance` (nome do campo enviado), não `saldo` (estado local da tela).
  const erroSaldo = erros.opening_balance;
  // Erros de `account_details.N.label|value` viram uma mensagem só, embaixo da lista de detalhes.
  const erroDetalhes = Object.entries(erros).find(([k, v]) => k.startsWith('account_details') && v)?.[1];

  const detalhe = (i: number, campo: 'label' | 'value', v: string) =>
    form.setData('account_details', form.data.account_details.map((d, j) => (j === i ? { ...d, [campo]: v } : d)));

  function focarPrimeiroErro(e: Record<string, string>) {
    const chaves = Object.keys(e);
    const alvo = ORDEM_CAMPOS.find(([campo]) => chaves.some((k) => k === campo || k.startsWith(`${campo}.`)));
    if (alvo) document.getElementById(alvo[1])?.focus();
  }

  function salvar(e: FormEvent) {
    e.preventDefault();
    form.transform((d) => ({
      name: d.name,
      account_type_id: d.account_type_id || null,
      account_number: d.account_number || null,
      note: d.note || null,
      account_details: d.account_details,
      ...(nova && d.saldo ? { opening_balance: totalParaEnvio(d.saldo) } : {}),
    }));
    const opcoes = {
      preserveScroll: true,
      onSuccess: () => { toast.success(nova ? `Conta "${form.data.name}" criada.` : `Conta "${form.data.name}" atualizada.`); onClose(); },
      onError: (e: Record<string, string>) => {
        // account_details.0.label e .1.value são uma área só da tela: conta por campo, não por chave.
        const n = new Set(Object.keys(e).map((k) => k.split('.')[0])).size;
        toast.error(n === 1 ? 'A conta não foi salva: confira o campo marcado.' : `A conta não foi salva: confira os ${n} campos marcados.`);
        focarPrimeiroErro(e);
      },
    };
    if (nova) form.post('/financeiro/contas-bancarias', opcoes);
    else form.put(`/financeiro/contas-bancarias/${conta.id}/cadastro`, opcoes);
  }

  return (
    <Sheet open onOpenChange={(o) => { if (!o) onClose(); }}>
      <SheetContent side="right" className="w-full sm:max-w-[480px] gap-0 p-0" onCloseAutoFocus={devolverFoco(retornoFoco, retornoReserva)}>
        <Stack asChild gap={0} className="h-full min-h-0">
          <form onSubmit={salvar} noValidate aria-busy={form.processing || undefined}>
          <header className="px-5 py-4 pr-12 border-b">
            <SheetTitle>{nova ? 'Nova conta' : `Editar conta ${conta.name}`}</SheetTitle>
            <SheetDescription>
              {nova ? 'Cadastro da conta. Os dados de boleto ficam em "Configurar boleto", no menu da linha.' : 'Muda o cadastro; o saldo não é alterado.'}
            </SheetDescription>
          </header>

          <Stack gap={4} className="flex-1 min-h-0 overflow-auto px-5 py-4">
            <Stack gap={1}>
              <Label htmlFor="cb-nome">Nome<RequiredMark /></Label>
              <Input id="cb-nome" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)}
                required aria-required="true" maxLength={191} autoComplete="off" placeholder="Ex.: Itaú PJ, Caixa da loja"
                {...a11yErro('cb-nome', erros.name)} />
              <FieldError id="cb-nome-erro">{erros.name}</FieldError>
            </Stack>

            <Stack gap={1}>
              <Label htmlFor="cb-tipo">Tipo de conta</Label>
              <Select value={form.data.account_type_id || SEM_TIPO} onValueChange={(v) => form.setData('account_type_id', v === SEM_TIPO ? '' : v)}>
                <SelectTrigger id="cb-tipo" {...a11yErro('cb-tipo', erros.account_type_id)}><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={SEM_TIPO}>Sem tipo</SelectItem>
                  {tipos.flatMap((t) => [
                    <SelectItem key={t.id} value={String(t.id)}>{t.nome}</SelectItem>,
                    ...t.subtipos.map((s) => <SelectItem key={s.id} value={String(s.id)}>{`${t.nome} · ${s.nome}`}</SelectItem>),
                  ])}
                </SelectContent>
              </Select>
              <FieldError id="cb-tipo-erro">{erros.account_type_id}</FieldError>
            </Stack>

            <Stack gap={1}>
              <Label htmlFor="cb-numero">Número da conta</Label>
              <Input id="cb-numero" className="font-mono" value={form.data.account_number} onChange={(e) => form.setData('account_number', e.target.value)}
                maxLength={191} autoComplete="off" {...a11yErro('cb-numero', erros.account_number)} />
              <FieldError id="cb-numero-erro">{erros.account_number}</FieldError>
            </Stack>

            {nova && (
              <Stack gap={1}>
                <Label htmlFor="cb-saldo">Saldo de abertura</Label>
                <NumericInputPtBR id="cb-saldo" value={form.data.saldo} onChange={(v) => form.setData('saldo', v)}
                  aria-describedby={erroSaldo ? 'cb-saldo-ajuda cb-saldo-erro' : 'cb-saldo-ajuda'}
                  aria-invalid={erroSaldo ? true : undefined} />
                <p id="cb-saldo-ajuda" className="text-xs text-muted-foreground">Só na criação. Entra como crédito "saldo de abertura" na data de hoje.</p>
                <FieldError id="cb-saldo-erro">{erroSaldo}</FieldError>
              </Stack>
            )}

            <Stack asChild gap={2}>
              <fieldset aria-describedby={erroDetalhes ? 'cb-detalhes-ajuda cb-detalhes-erro' : 'cb-detalhes-ajuda'}>
              <legend className="text-sm font-medium mb-1">Detalhes da conta</legend>
              <p id="cb-detalhes-ajuda" className="text-xs text-muted-foreground -mt-1">Pares livres, como agência, gerente ou chave Pix. Linha em branco não é salva.</p>
              {form.data.account_details.map((d, i) => (
                <Inline key={i} gap={2}>
                  <Input id={`cb-detalhe-${i}-rotulo`} className="min-w-0 flex-1" aria-label={`Nome do detalhe ${i + 1}`} placeholder="Ex.: Agência" value={d.label} onChange={(e) => detalhe(i, 'label', e.target.value)} />
                  <Input className="min-w-0 flex-1" aria-label={`Valor do detalhe ${i + 1}`} placeholder="Ex.: 0001" value={d.value} onChange={(e) => detalhe(i, 'value', e.target.value)} />
                  <Button type="button" variant="ghost" size="icon" aria-label={`Remover o detalhe ${i + 1}${d.label ? ` (${d.label})` : ''}`}
                    onClick={() => form.setData('account_details', form.data.account_details.filter((_, j) => j !== i))}>
                    <X className="h-4 w-4" aria-hidden="true" />
                  </Button>
                </Inline>
              ))}
              <FieldError id="cb-detalhes-erro">{erroDetalhes}</FieldError>
              <Button type="button" variant="outline" size="sm" className="self-start"
                onClick={() => form.setData('account_details', [...form.data.account_details, { label: '', value: '' }])}>
                <Plus className="h-4 w-4" aria-hidden="true" /> Adicionar detalhe
              </Button>
              </fieldset>
            </Stack>

            <Stack gap={1}>
              <Label htmlFor="cb-obs">Observação</Label>
              <Textarea id="cb-obs" rows={3} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} maxLength={1000}
                {...a11yErro('cb-obs', erros.note)} />
              <FieldError id="cb-obs-erro">{erros.note}</FieldError>
            </Stack>
          </Stack>

          <Inline asChild gap={2} justify="end" className="px-5 py-3 border-t">
            <footer>
            <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>Cancelar</Button>
            <Button type="submit" disabled={form.processing}>{form.processing ? 'Salvando…' : 'Salvar conta'}</Button>
            </footer>
          </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
