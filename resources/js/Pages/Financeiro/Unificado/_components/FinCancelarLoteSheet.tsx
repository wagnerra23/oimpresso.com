// Cancelar em lote (US-FIN-031) com a trava de pagamento (decisão [W] 2026-12-10, UC-FCAN-01..06).
//
// Título com pagamento registrado (baixa ativa) não se cancela: estorna o pagamento antes.
// Sem isso o dinheiro que entrou ficava num título cancelado e os totais de recebido/pago
// divergiam entre telas. A tela só mostra o que vai acontecer; quem decide e grava é o
// servidor (`UnificadoController::bulk` action=cancelar), que pula os mesmos títulos.
//
// REGRA MESTRE valor: a confirmação apresenta N e o total ANTES de aplicar.

import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline } from '@/Components/layout';

export const MSG_CANCELAR_COM_PAGAMENTO = 'Este título tem pagamento registrado. Estorne o pagamento antes de cancelar.';

export interface LancamentoParaCancelar {
  id: number;
  status: string;
  valor: number;
  valor_aberto: number | null;
  tem_baixa_ativa?: boolean;
}

export interface SeparacaoCancelamento<T extends LancamentoParaCancelar> {
  elegiveis: T[];
  comPagamento: T[];
  liquidados: T[];
  total: number;
}

/** Mesma separação do servidor: liquidado é pulado; com pagamento ativo também. */
export function separarParaCancelar<T extends LancamentoParaCancelar>(selecionados: T[]): SeparacaoCancelamento<T> {
  const liquidados = selecionados.filter((l) => l.status === 'recebido' || l.status === 'pago');
  const resto = selecionados.filter((l) => l.status !== 'recebido' && l.status !== 'pago');
  const comPagamento = resto.filter((l) => l.tem_baixa_ativa === true);
  const elegiveis = resto.filter((l) => l.tem_baixa_ativa !== true);
  const total = elegiveis.reduce((s, l) => s + (l.valor_aberto ?? l.valor ?? 0), 0);

  return { elegiveis, comPagamento, liquidados, total };
}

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
  const bloqueadoPorPagamento = elegiveis.length === 0 && comPagamento.length > 0;
  const explicacao = bloqueadoPorPagamento
    ? comPagamento.length === 1
      ? MSG_CANCELAR_COM_PAGAMENTO
      : `Os ${comPagamento.length} títulos têm pagamento registrado. Estorne os pagamentos antes de cancelar.`
    : undefined;

  return (
    <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
      <SheetContent side="right" className="fin-cowork w-[440px] sm:max-w-[440px]">
        <SheetHeader>
          <SheetTitle>Cancelar títulos em lote</SheetTitle>
        </SheetHeader>
        <div className="px-1 py-4 space-y-4">
          <div className="text-sm text-foreground">
            Você está cancelando <b>{elegiveis.length}</b> título{elegiveis.length === 1 ? '' : 's'} totalizando <b>{brl(total)}</b>.
          </div>
          {comPagamento.length > 0 && (
            <div className="text-[12px] text-foreground" data-testid="fin-cancelar-com-pagamento">
              {comPagamento.length} selecionado{plural(comPagamento.length, '', 's')} com pagamento registrado — não{' '}
              {plural(comPagamento.length, 'será cancelado', 'serão cancelados')}. Estorne o pagamento antes de cancelar.
            </div>
          )}
          {liquidados.length > 0 && (
            <div className="text-[12px] text-muted-foreground">
              {liquidados.length} selecionado{plural(liquidados.length, '', 's')} já liquidado{plural(liquidados.length, '', 's')} — será{plural(liquidados.length, '', 'ão')} pulado{plural(liquidados.length, '', 's')} (estorno é outro fluxo).
            </div>
          )}
          <div className="text-[12px] text-muted-foreground">
            O cancelamento é registrado como status (append-only) — o título sai da lista e dos KPIs, e fica visível no filtro Arquivados.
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
