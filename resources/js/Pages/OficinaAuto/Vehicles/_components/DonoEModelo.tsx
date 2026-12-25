// Dono, marca e modelo do veículo, iguais no cadastro e na edição (UC-OVC-05).
import { Grid } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import CampoCliente, { type ClienteOpcao } from '../../ServiceOrders/_components/CampoCliente';

type Campo = 'contact_id' | 'brand' | 'model';

interface Props {
  clientes: ClienteOpcao[];
  valores: Record<Campo, string>;
  erros: Partial<Record<Campo, string>>;
  onMudar: (campo: Campo, valor: string) => void;
}

export default function DonoEModelo({ clientes, valores, erros, onMudar }: Props) {
  return (
    <Grid gap={4} className="sm:grid-cols-3">
      <CampoCliente noCadastro clientes={clientes} valor={valores.contact_id} erro={erros.contact_id} dica="Sem dono, a OS pede o cliente na hora." onEscolher={(v) => onMudar('contact_id', v)} />
      {([['brand', 'Marca', 60, 'Chevrolet'], ['model', 'Modelo', 80, 'Onix 1.0']] as const).map(([campo, rotulo, maximo, exemplo]) => (
        <div key={campo}>
          <Label htmlFor={campo}>{rotulo}</Label>
          <Input id={campo} value={valores[campo]} maxLength={maximo} placeholder={`Ex.: ${exemplo}`} aria-invalid={!!erros[campo]} onChange={(e) => onMudar(campo, e.target.value)} />
          {erros[campo] ? <p className="mt-1 text-sm text-destructive">{erros[campo]}</p> : null}
        </div>
      ))}
    </Grid>
  );
}
