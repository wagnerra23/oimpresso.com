// FinBaixaSheet — 2026-06-03 — diálogo de baixa (Receber/Pagar).
//
// Antes: o botão "Recebi"/"Paguei" fazia POST vazio → baixa instantânea com a
// 1ª conta, valor cheio e meio fixo "transferência" (sem escolha). Pedido Wagner:
// ao receber/pagar, ESCOLHER valor (parcial), conta de destino, forma de
// pagamento e plano de contas.
//
// POST /financeiro/unificado/{id}/baixar (mesmo endpoint, agora aceita os campos;
// body vazio = comportamento legacy preservado).

import { perguntaDaData } from '@/Lib/data-distante';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, type FormEvent } from 'react';
import { ArrowDownCircle, ArrowUpCircle, Check, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Grid, Inline, Stack } from '@/Components/layout';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';
import { PlanoContaCombobox, type PlanoConta } from './PlanoContaCombobox';
import { FORMA_PAGAMENTO_OPCOES } from '../_lib/forma-pagamento';
import { FinCampo, FinErrosSoltos } from './FinCampo';
import { CampoMoeda } from './CampoMoeda';
import { somar } from '../_lib/moeda';
import { focarPrimeiroErro } from '../_lib/focar-erro';
import { hojeLocal } from '@/Lib/datetime-br';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { calcularAcrescimo, centavos, type RegraDeAcrescimo } from '../_lib/acrescimo';

/** Campos com lugar na gaveta, na ordem da tela — o foco vai ao primeiro com erro. */
const CAMPOS_BAIXA: Array<[string, string]> = [
  ['valor_baixa', 'bx-valor'], ['conta_bancaria_id', 'bx-conta'], ['meio_pagamento', 'bx-forma'],
  ['plano_conta_id', 'bx-plano'], ['data_baixa', 'bx-data'],
  ['juros', 'bx-juros'], ['multa', 'bx-multa'], ['desconto', 'bx-desconto'],
];

interface BaixaLancamento {
  id: number;
  kind: 'receivable' | 'payable';
  contraparte: string;
  valor: number;
  valor_aberto: number;
  plano_conta_id: number | null;
  /** Forma PREVISTA do título (pré-seleciona a baixa — fila P6, inventário 2026-07-07). */
  forma_pagamento?: string | null;
  vencimento?: string | null;
  /** Até que dia multa e juros já foram pagos (baixa em partes). */
  acrescimo_pago_ate?: string | null;
}

interface ContaOpt {
  id: number;
  nome: string;
}

interface FinBaixaSheetProps {
  open: boolean;
  onClose: () => void;
  lancamento: BaixaLancamento;
  contas: ContaOpt[];
  planos: PlanoConta[];
  /** US-FIN-099: mostra juros, multa e desconto (função ligada na empresa). */
  acrescimos?: boolean;
  /** Multa e juros da loja (chave `juros_no_crediario`); null/ausente = desligada, gaveta de sempre. */
  acrescimo?: RegraDeAcrescimo | null;
}

function brl(n: number): string {
  return n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', minimumFractionDigits: 2 });
}

export function FinBaixaSheet({ open, onClose, lancamento, contas, planos, acrescimos = false, acrescimo = null }: FinBaixaSheetProps) {
  const receber = lancamento.kind === 'receivable';
  const aberto = lancamento.valor_aberto > 0 ? lancamento.valor_aberto : lancamento.valor;
  // Fila P6 (inventário 2026-07-07): forma prevista do título pré-seleciona o select
  // (protótipo financeiro-ops.jsx:69-75) — só se for uma opção válida do domínio.
  const formaPrevista = FORMA_PAGAMENTO_OPCOES.some((o) => o.value === lancamento.forma_pagamento)
    ? (lancamento.forma_pagamento as string)
    : '';

  // Multa e juros na data escolhida, em centavos. Sem a chave ligada (ou a pagar) é sempre zero.
  const regra = receber ? acrescimo : null;
  const digitados = acrescimos && regra === null; // com a regra da loja, a conta é a dela
  const acrescimoEm = (data: string) => regra
    ? calcularAcrescimo(centavos(aberto), lancamento.vencimento ?? '', data, regra, lancamento.acrescimo_pago_ate)
    : { dias: 0, multa: 0, juros: 0 };
  const devidoEm = (data: string, dispensa: boolean) => {
    const a = acrescimoEm(data);
    return dispensa ? aberto : (centavos(aberto) + a.multa + a.juros) / 100;
  };

  const form = useForm({
    dispensar_acrescimo: false,
    valor_baixa: devidoEm(hojeLocal(), false),
    conta_bancaria_id: (contas[0]?.id ?? '') as number | '',
    meio_pagamento: formaPrevista,
    plano_conta_id: lancamento.plano_conta_id as number | null,
    data_baixa: hojeLocal(),
    juros: 0,
    multa: 0,
    desconto: 0,
  });

  // Uma chave por abertura da gaveta: reenviar o mesmo recebimento não grava duas vezes (UC-FUNI-23).
  const chave = useRef(novaChaveDeEnvio());

  // Reset ao trocar de lançamento.
  useEffect(() => {
    chave.current = novaChaveDeEnvio();
    form.setData({
      dispensar_acrescimo: false,
      valor_baixa: devidoEm(hojeLocal(), false),
      conta_bancaria_id: (contas[0]?.id ?? '') as number | '',
      meio_pagamento: formaPrevista,
      plano_conta_id: lancamento.plano_conta_id as number | null,
      data_baixa: hojeLocal(),
      juros: 0,
      multa: 0,
      desconto: 0,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lancamento.id, open]);

  const daData = acrescimoEm(form.data.data_baixa);
  const temAcrescimo = daData.multa + daData.juros > 0;
  const devido = devidoEm(form.data.data_baixa, form.data.dispensar_acrescimo);
  // O campo lê centavos: "45" vira R$ 0,45. Avisa quando os dígitos lidos como reais seriam a conta inteira, ou quando ficou abaixo de 1 real.
  const digitos = centavos(form.data.valor_baixa);
  const faltouCentavos = digitos > 0 && centavos(devido) > digitos && (digitos * 100 === centavos(devido) || (digitos < 100 && centavos(devido) >= 200));
  const passou = digitos > centavos(devido);
  const parcial = form.data.valor_baixa > 0 && form.data.valor_baixa < devido - 0.001;
  // Mudou a data ou a dispensa: o valor acompanha, menos quando a pessoa já digitou outro.
  const comNovoDevido = (data: string, dispensa: boolean) => form.setData({
    ...form.data,
    data_baixa: data,
    dispensar_acrescimo: dispensa,
    valor_baixa: centavos(form.data.valor_baixa) === centavos(devido) ? devidoEm(data, dispensa) : form.data.valor_baixa,
  });

  // UC-FUNI-51 — data de outro ano é perguntada antes de gravar.
  const { pedir: perguntar, dialogo: perguntaAberta } = useConfirmarAcao();
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const pergunta = perguntaDaData(receber ? 'do recebimento' : 'do pagamento', form.data.data_baixa, gravar);
    if (pergunta) perguntar(pergunta);
    else gravar();
  };
  const gravar = () => {
    const data: Record<string, unknown> = {
      valor_baixa: form.data.valor_baixa,
      conta_bancaria_id: form.data.conta_bancaria_id === '' ? null : form.data.conta_bancaria_id,
      meio_pagamento: form.data.meio_pagamento || null,
      plano_conta_id: form.data.plano_conta_id ?? null,
      data_baixa: form.data.data_baixa,
    };
    form.transform(({ juros, multa, desconto, dispensar_acrescimo, ...d }) => ({
      ...d,
      ...(digitados ? { juros, multa, desconto } : {}),
      ...(regra && dispensar_acrescimo ? { dispensar_acrescimo: 1 } : {}),
      idempotency_key: chave.current,
    }));
    form.post(`/financeiro/unificado/${lancamento.id}/baixar`, {
      ...({ data } as Record<string, unknown>),
      preserveScroll: true,
      onSuccess: () => onClose(),
      onError: (errs) => focarPrimeiroErro(errs as Record<string, string>, CAMPOS_BAIXA),
    });
  };

  const titulo = receber ? 'Receber lançamento' : 'Pagar lançamento';
  const Icon = receber ? ArrowDownCircle : ArrowUpCircle;
  const errors = form.errors as Record<string, string | undefined>;
  const semConta = contas.length === 0;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="w-full sm:max-w-[460px] gap-0 p-0" data-contract="dialogo-de-baixa">
        {/* QA 2026-12-10: cabeçalho do DS no lugar do `os-drawer-head` (escopado em `.fin-cowork`,
            não alcança o portal). O título segue sendo o <h2> "Receber/Pagar lançamento" —
            `Lib/usabilidade/tarefas.ts` lê esse texto para medir a tarefa receber_titulo. */}
        <SheetHeader className="border-b border-border px-5 pt-5 pb-3 pr-12">
          <SheetTitle className="m-0 inline-flex items-center gap-2 text-base">
            <Icon size={16} aria-hidden className={receber ? 'text-success-fg' : 'text-destructive-fg'} />
            {titulo}
          </SheetTitle>
          <SheetDescription className="text-[12px]">
            {lancamento.contraparte} · em aberto {brl(aberto)}
          </SheetDescription>
        </SheetHeader>

        <Stack asChild gap={0} className="min-h-0 flex-1">
          <form onSubmit={submit} aria-busy={form.processing}>
            <Stack gap={4} className="flex-1 overflow-y-auto p-5 text-[13px]">
              <FinErrosSoltos errors={errors} campos={CAMPOS_BAIXA.map(([c]) => c)} />

              <FinCampo id="bx-valor" label={`Valor ${receber ? 'recebido' : 'pago'}`} required error={errors.valor_baixa}>
                {/* Input formatado como moeda BRL: a pessoa digita dígitos e eles viram moeda.
                    QA 2026-12-10: intocado (cálculo e máscara são REGRA MESTRE de valor). */}
                <Input
                  id="bx-valor"
                  type="text"
                  inputMode="decimal"
                  value={brl(form.data.valor_baixa)}
                  onChange={(e) => {
                    const digits = e.target.value.replace(/\D/g, '');
                    const cents = digits === '' ? 0 : parseInt(digits, 10);
                    form.setData('valor_baixa', cents / 100);
                  }}
                />
              </FinCampo>
              <Inline gap={2} wrap className="-mt-3 text-[11px]">
                <Button
                  type="button"
                  variant="link"
                  size="xs"
                  className="h-6 px-0 text-[11px] text-muted-foreground"
                  onClick={() => form.setData('valor_baixa', devido)}
                >
                  {temAcrescimo && !form.data.dispensar_acrescimo ? 'Usar o valor devido' : 'Usar o valor em aberto'} ({brl(devido)})
                </Button>
                {parcial && (
                  <span role="status" className="text-warning-fg">
                    Baixa parcial · continuam em aberto {brl(Math.max(0, devido - form.data.valor_baixa))}
                  </span>
                )}
              </Inline>
              {faltouCentavos && (
                <p role="status" className="-mt-2 m-0 text-[12px] text-warning-fg">
                  Aqui os dois últimos números são os centavos. Para {brl(digitos)}, digite {digitos}00.
                </p>
              )}
              {passou && (
                <p role="status" className="-mt-2 m-0 text-[12px] text-warning-fg">
                  {/* Com multa e juros da loja, o servidor recusa o que passa; sem ela, lança só o aberto. */}
                  {regra
                    ? <>Passa do que falta receber. Acima de {brl(devido)} o sistema não grava.</>
                    : <>Passa do que está em aberto. Só {brl(devido)} serão lançados.</>}
                </p>
              )}
              {digitados && (
                <Stack gap={1} data-contract="acrescimos-da-baixa">
                  <Grid cols={3} gap={2}>
                    <CampoMoeda id="bx-juros" label="Juros" valor={form.data.juros} onChange={(v) => form.setData('juros', v)} error={errors.juros} />
                    <CampoMoeda id="bx-multa" label="Multa" valor={form.data.multa} onChange={(v) => form.setData('multa', v)} error={errors.multa} />
                    <CampoMoeda id="bx-desconto" label="Desconto" valor={form.data.desconto} onChange={(v) => form.setData('desconto', v)} error={errors.desconto} />
                  </Grid>
                  <p role="status" className="m-0 text-[11px] text-muted-foreground">
                    {receber ? 'Entra' : 'Sai'} na conta: <b>{brl(somar(Math.min(form.data.valor_baixa, devido), form.data.juros, form.data.multa, -form.data.desconto))}</b>
                  </p>
                </Stack>
              )}
              {temAcrescimo && (
                <Stack gap={2} className="rounded-md border border-border p-3 text-[12px]" data-contract="acrescimo-por-atraso">
                  <p>
                    Vencida há {daData.dias} {daData.dias === 1 ? 'dia' : 'dias'}: {brl(aberto)} + multa {brl(daData.multa / 100)} + juros{' '}
                    {brl(daData.juros / 100)} = <strong>{brl(devidoEm(form.data.data_baixa, false))}</strong>
                  </p>
                  {parcial && !form.data.dispensar_acrescimo && (
                    <p className="text-muted-foreground">O valor paga primeiro a multa e os juros, e depois a parcela.</p>
                  )}
                  {regra?.pode_dispensar && (
                    <Inline gap={2} align="center">
                      <Checkbox
                        id="bx-dispensar"
                        checked={form.data.dispensar_acrescimo}
                        onCheckedChange={(c) => comNovoDevido(form.data.data_baixa, c === true)}
                      />
                      <Label htmlFor="bx-dispensar">Dispensar multa e juros</Label>
                    </Inline>
                  )}
                </Stack>
              )}

              <FinCampo
                id="bx-conta"
                label={receber ? 'Conta que recebeu' : 'Conta que pagou'}
                required
                error={errors.conta_bancaria_id}
              >
                <Select
                  value={form.data.conta_bancaria_id === '' ? '' : String(form.data.conta_bancaria_id)}
                  onValueChange={(v) => form.setData('conta_bancaria_id', (v === '' ? '' : Number(v)) as number | '')}
                  disabled={semConta}
                >
                  <SelectTrigger id="bx-conta">
                    <SelectValue placeholder="Selecione a conta" />
                  </SelectTrigger>
                  <SelectContent>
                    {contas.map((c) => (
                      <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FinCampo>
              {semConta && (
                <p role="alert" className="-mt-2 text-[11px] text-destructive-fg">
                  Nenhuma conta bancária cadastrada.{' '}
                  <Link href="/financeiro/contas-bancarias" className="font-medium underline underline-offset-2">
                    Cadastrar conta bancária
                  </Link>
                </p>
              )}

              <FinCampo id="bx-forma" label="Forma de pagamento" error={errors.meio_pagamento}>
                <Select
                  value={form.data.meio_pagamento || '__none__'}
                  onValueChange={(v) => form.setData('meio_pagamento', v === '__none__' ? '' : v)}
                >
                  <SelectTrigger id="bx-forma">
                    <SelectValue placeholder="Escolha a forma" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__none__">Não informar</SelectItem>
                    {FORMA_PAGAMENTO_OPCOES.map((o) => (
                      <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FinCampo>

              <FinCampo id="bx-plano" label="Plano de contas" error={errors.plano_conta_id}>
                <PlanoContaCombobox
                  id="bx-plano"
                  planos={planos}
                  kind={lancamento.kind}
                  value={form.data.plano_conta_id}
                  onChange={(idp) => form.setData('plano_conta_id', idp)}
                  placeholder={receber ? 'Receita ou ativo' : 'Despesa, custo ou passivo'}
                />
              </FinCampo>

              <FinCampo id="bx-data" label={receber ? 'Data do recebimento' : 'Data do pagamento'} required error={errors.data_baixa}>
                <Input
                  id="bx-data"
                  type="date"
                  value={form.data.data_baixa}
                  onChange={(e) => comNovoDevido(e.target.value, form.data.dispensar_acrescimo)}
                />
              </FinCampo>
            </Stack>

            <Inline gap={2} justify="end" className="border-t border-border px-5 py-3">
              <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                Cancelar
              </Button>
              <Button type="submit" disabled={form.processing || semConta}>
                {form.processing
                  ? <Loader2 className="animate-spin" aria-hidden />
                  : <Check aria-hidden />}
                {form.processing ? 'Salvando…' : (receber ? 'Confirmar recebimento' : 'Confirmar pagamento')}
              </Button>
            </Inline>
          </form>
        </Stack>
        {perguntaAberta}
      </SheetContent>
    </Sheet>
  );
}

export default FinBaixaSheet;
