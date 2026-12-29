// Como o kit sai na nota (`products.kit_na_nota`): só o kit, as peças ou como a empresa escolheu
// na Configuração do Fiscal. UC-PEDIT-44 · R-NFE-052.
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

/** O valor do seletor para "como a empresa": o Select não aceita item com valor vazio. */
const COMO_A_EMPRESA = 'empresa';

const NOMES = { kit: 'Só o kit', pecas: 'As peças do kit' } as const;

export type ModoDoKit = keyof typeof NOMES;

interface Props {
  /** '' = como a empresa escolheu. */
  value: string;
  onChange: (v: string) => void;
  daEmpresa: ModoDoKit;
  error?: string;
}

export function KitNaNotaField({ value, onChange, daEmpresa, error }: Props) {
  return (
    <div className="col-span-2">
      <Label htmlFor="kit_na_nota">Kit na nota</Label>
      <Select value={value === '' ? COMO_A_EMPRESA : value} onValueChange={(v) => onChange(v === COMO_A_EMPRESA ? '' : v)}>
        <SelectTrigger id="kit_na_nota" aria-invalid={error ? true : undefined}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={COMO_A_EMPRESA}>Como a empresa ({NOMES[daEmpresa].toLowerCase()})</SelectItem>
          <SelectItem value="kit">{NOMES.kit}</SelectItem>
          <SelectItem value="pecas">{NOMES.pecas}</SelectItem>
        </SelectContent>
      </Select>
      <p className="mt-1 text-[12px] text-muted-foreground">
        Nas peças, o preço do kit é repartido entre elas, e cada uma sai com o próprio NCM e imposto.
      </p>
      {error && <p className="mt-1 text-[12px] text-destructive">{error}</p>}
    </div>
  );
}
