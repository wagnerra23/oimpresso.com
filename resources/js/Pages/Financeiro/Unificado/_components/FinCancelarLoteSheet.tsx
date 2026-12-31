// Cancelar em lote (US-FIN-031) com a trava de pagamento (decisão [W] 2026-12-10, UC-FCAN-01..06).
//
// Título com pagamento registrado (baixa ativa) não se cancela — fica de fora do lote.
// Sem isso o dinheiro que entrou ficava num título cancelado e os totais de recebido/pago
// divergiam entre telas. A tela só mostra o que vai acontecer; quem decide e grava é o
// servidor (`UnificadoController::bulk` action=cancelar), que pula os mesmos títulos.
//
// REGRA MESTRE valor: a confirmação apresenta N e o total ANTES de aplicar.

import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline } from '@/Components/layout';

import {
  MSG_CANCELAR_COM_PAGAMENTO,
  separarParaCancelar,
  type LancamentoParaCancelar,
} from '../_lib/cancelar-lote';

const plural = (n: number, um: string, varios: string) => (n === 1 ? um : varios);

export function FinCancelarLoteSheet<T extends LancamentoParaCancelar>({
  open,
  onClose,
  selecionados,
  onConfirmar,
  brl,
}: {
  open: boolean;
  onClose: () => void;
  selecionados: T[];
  onConfirmar: () => void;
  brl: (v: number) => string;
}) {
  const { elegiveis, comPagamento, liquidados, total } = separarParaCancelar(selecionados);
  const soma = (kind: string) => elegiveis.filter((l) => l.kind === kind).reduce((s, l) => s + (l.valor_aberto ?? l.valor ?? 0), 0);
  // Entrada e saída não se somam: o total só vale quando tudo é do mesmo lado.
  const dosDoisLados = elegiveis.some((l) => l.kind === 'receivable') && elegiveis.some((l) => l.kind === 'payable');
  const bloqueadoPorPagamento = elegiveis.length === 0 && comPagamento.length > 0;
  const explicacao = bloqueadoPorPagamento
    ? comPagamento.length === 1
      ? MSG_CANCELAR_COM_PAGAMENTO
      : `Os ${comPagamento.length} títulos já têm pagamento registrado e não podem ser cancelados.`
    : undefined;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="fin-cowork w-[440px] sm:max-w-[440px]">
        <SheetHeader>
          <SheetTitle>Cancelar títulos em lote</SheetTitle>
        </SheetHeader>
        <div className="px-1 py-4 space-y-4">
          <div className="text-sm text-foreground">
            Você está cancelando <b>{elegiveis.length}</b> título{elegiveis.length === 1 ? '' : 's'}{' '}
            {dosDoisLados ? <>com <b>{brl(soma('receivable'))}</b> a receber e <b>{brl(soma('payable'))}</b> a pagar</> : <>totalizando <b>{brl(total)}</b></>}.
          </div>
          {comPagamento.length > 0 && (
            <div className="text-[12px] text-foreground" data-testid="fin-cancelar-com-pagamento">
              {comPagamento.length} selecionado{plural(comPagamento.length, '', 's')} com pagamento registrado — não{' '}
              {plural(comPagamento.length, 'será cancelado e fica', 'serão cancelados e ficam')} de fora.
            </div>
          )}
          {liquidados.length > 0 && (
            <div className="text-[12px] text-muted-foreground">
              {liquidados.length} selecionado{plural(liquidados.length, '', 's')} já liquidado{plural(liquidados.length, '', 's')} — fica{plural(liquidados.length, '', 'm')} de fora.
            </div>
          )}
          <div className="text-[12px] text-muted-foreground">
            O título cancelado não é apagado: sai da lista e dos totais e continua visível no filtro Arquivados.
          </div>
          <Inline gap={2} className="pt-2 border-t border-border">
            <Button
              size="sm"
              variant="destructive"
              disabled={elegiveis.length === 0}
              title={explicacao}
              aria-describedby={explicacao ? 'fin-cancelar-bloqueio' : undefined}
              onClick={onConfirmar}
            >
              Cancelar {elegiveis.length} título{elegiveis.length === 1 ? '' : 's'}
            </Button>
            <Button size="sm" variant="outline" onClick={onClose}>
              Voltar
            </Button>
          </Inline>
          {explicacao && (
            <div id="fin-cancelar-bloqueio" role="note" className="text-[12px] text-destructive">
              {explicacao}
            </div>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
