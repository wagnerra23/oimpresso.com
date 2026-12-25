// Lista de escolha com a opção vazia ("Ninguém", "Voltar para a fila"), que o Select do DS não aceita como valor.
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

const NADA = '_';

export function Escolher({ valor, onMudar, opcoes, vazio, rotulo, className }: {
  valor: string | number | null; onMudar: (valor: string) => void; opcoes: { id: string | number; nome: string }[]; vazio: string; rotulo: string; className?: string;
}) {
  return (
    <div className={className}>
      <Select value={valor === null || valor === '' ? NADA : String(valor)} onValueChange={v => onMudar(v === NADA ? '' : v)}>
        <SelectTrigger className="w-full" aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value={NADA}>{vazio}</SelectItem>
          {opcoes.map(o => <SelectItem key={o.id} value={String(o.id)}>{o.nome}</SelectItem>)}
        </SelectContent>
      </Select>
    </div>
  );
}
