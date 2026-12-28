// Chave `markup_na_compra`: a pessoa diz o markup e pede a sugestão; aceitar é outro passo, peça a peça ou todas.
import { useId, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline } from '@/Components/layout';

interface Props { padrao: number; ocupado: boolean; pendentes: number; onSugerir: (c: { markup: number; termina_em_90: boolean }) => void; onAceitarTodos: () => void }

export default function SugerirPeloMarkup({ padrao, ocupado, pendentes, onSugerir, onAceitarTodos }: Props) {
  const id = useId();
  const [markup, setMarkup] = useState(padrao);
  const [em90, setEm90] = useState(true);
  return (
    <Inline wrap gap={3} data-contract="sugerir-pelo-markup">
      <Label htmlFor={id}>Custo mais (%)</Label>
      <div className="w-20"><NumericInputPtBR id={id} precision={0} value={markup} onChange={setMarkup} /></div>
      <Label className="font-normal"><Checkbox checked={em90} onCheckedChange={(v) => setEm90(v === true)} /> Terminar em ,90</Label>
      <Button type="button" size="sm" variant="outline" disabled={ocupado || markup < 1} onClick={() => onSugerir({ markup, termina_em_90: em90 })}>Sugerir preço de venda</Button>
      {pendentes > 1 && <Button type="button" size="sm" disabled={ocupado} onClick={onAceitarTodos}>Aceitar os {pendentes}</Button>}
    </Inline>
  );
}
