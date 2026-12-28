/**
 * Medida, quantidade e dinheiro digitados em português (UC-CVNUM-02): "1,5" e "1.5" são um e meio em qualquer navegador.
 * O `type="number"` seguia o idioma do navegador e lia "1,5" como 15. Ao sair, o campo mostra o
 * número que valeu; passar pelo campo sem mudar nada não conta como mudança.
 */
import { useState, type ComponentProps } from 'react';

import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';

type Props = Omit<ComponentProps<typeof NumericInputPtBR>, 'precision'> & {
  /** dinheiro = 2 casas; medida = até 3, só as que o número tem; inteiro = nenhuma. */
  formato?: 'dinheiro' | 'medida' | 'inteiro';
};

const casas = { dinheiro: () => 2, inteiro: () => 0, medida: (n: number) => (String(Math.round(n * 1000) / 1000).split('.')[1] ?? '').length };

export function CampoNumerico({ formato = 'dinheiro', value, onChange, onBlur, ...props }: Props) {
  const [saidas, setSaidas] = useState(0);
  return (
    <NumericInputPtBR key={saidas} value={value} precision={casas[formato](value)} inputMode={formato === 'inteiro' ? 'numeric' : 'decimal'}
      onChange={(n) => { if (n !== value) onChange(n); }} onBlur={(e) => { onBlur?.(e); setSaidas((n) => n + 1); }} {...props} />
  );
}
