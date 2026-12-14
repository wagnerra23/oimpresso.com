/**
 * PagarRestanteEm — atalhos de 1 clique para pagar o que falta da venda (UC-S09).
 *
 * Por que existe: no teste de usabilidade por tarefa (T1, Larissa, venda com pagamento misto) o
 * 2º pagamento custava 3 cliques — "Adicionar pagamento", abrir o select de método e escolher o
 * método. O protótipo da tela (`prototipo-ui/cowork/Wagner/vendas-create-page.jsx`, `vc-pay-grid`)
 * escolhe o método com 1 clique num cartão. Aqui cada botão faz o mesmo que "Adicionar pagamento"
 * + escolher o método: acrescenta uma linha com o saldo que falta e o método do botão.
 *
 * Valor: não calcula nada. O valor da linha nova vem do `handleAddPayment` da tela (o mesmo
 * `Math.max(-saldo, 0)` de sempre); este componente só informa QUAL método.
 *
 * Os botões não se chamam "Adicionar pagamento" de propósito: o nome acessível é
 * "Restante em <método>", para não colidir com o botão existente.
 */
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { metodosRapidos } from './metodosRapidos';

interface Props {
  paymentTypes: Record<string, string>;
  /** Texto do saldo que falta, valor já formatado pela tela (`formatBRL`). */
  restanteTexto: string;
  onEscolher: (method: string) => void;
}

export default function PagarRestanteEm({ paymentTypes, restanteTexto, onEscolher }: Props) {
  const metodos = metodosRapidos(paymentTypes);
  if (metodos.length === 0) return null;
  return (
    <Inline gap={2} align="center" wrap role="group" aria-label={`Pagar o restante (${restanteTexto})`}>
      <span className="text-xs text-muted-foreground">Pagar o restante em:</span>
      {metodos.map(([key, label]) => (
        <Button
          key={key}
          type="button"
          variant="outline"
          size="sm"
          aria-label={`Restante em ${label}`}
          onClick={() => onEscolher(key)}
        >
          {label}
        </Button>
      ))}
    </Inline>
  );
}
