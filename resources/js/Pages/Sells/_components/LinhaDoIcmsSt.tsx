import { Inline } from '@/Components/layout';

/** Linha do ICMS-ST no resumo da venda (UC-VST-07). Sem ST e sem erro, nada aparece. */
export function LinhaDoIcmsSt({ valor, erro, formatar }: { valor: number; erro: boolean; formatar: (n: number) => string }) {
  if (erro) {
    return (
      <p role="alert" className="text-warning-fg">
        Não deu para calcular o ICMS-ST. Se esta venda tiver, ela não grava e o sistema diz o valor.
      </p>
    );
  }
  if (valor <= 0) return null;
  return (
    <Inline gap={0} justify="between" className="text-muted-foreground" data-testid="linha-icms-st">
      <span>ICMS-ST</span>
      <span className="tabular-nums">+ {formatar(valor)}</span>
    </Inline>
  );
}
