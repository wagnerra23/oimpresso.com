// Campos que a clínica pôs no texto do modelo (US-FISIO-088): `{{Rótulo}}` texto, `{{Rótulo|data}}`
// data, `{{Rótulo|A;B}}` escolha. Quem emite preenche aqui; o servidor confere e põe o valor no
// texto (ModelosDeDocumento::preencherCampos). Usado na ficha e na recepção.
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';

export interface CampoModelo { rotulo: string; tipo: 'texto' | 'data' | 'escolha'; opcoes: string[] }

export default function CamposDoModelo({ campos, valores, setValores, erros, prefixo }: {
  campos: CampoModelo[]; valores: string[]; setValores: (v: string[]) => void; erros: Record<string, string>; prefixo: string;
}) {
  if (!campos.length) return null;
  const mudar = (n: number, v: string) => setValores(campos.map((_, i) => (i === n ? v : (valores[i] ?? ''))));
  return (
    <div className="grid gap-3 sm:grid-cols-2" data-contract="fisio-doc-clinica-campos">
      {campos.map((c, n) => {
        const id = `${prefixo}-campo-${n}`;
        return (
          <div key={c.rotulo} className="flex flex-col gap-1.5">
            <Label htmlFor={id}>{c.rotulo}</Label>
            {c.tipo === 'escolha' ? (
              <Select value={valores[n] ?? ''} onValueChange={(v) => mudar(n, v)}>
                <SelectTrigger id={id}><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>
                  {c.opcoes.filter(Boolean).map((o) => <SafeSelectItem key={o} value={o}>{o}</SafeSelectItem>)}
                </SelectContent>
              </Select>
            ) : (
              <Input id={id} type={c.tipo === 'data' ? 'date' : 'text'} maxLength={200} value={valores[n] ?? ''} onChange={(e) => mudar(n, e.target.value)} />
            )}
            {erros[`campos.${n}`] && <p className="text-xs text-destructive">{erros[`campos.${n}`]}</p>}
          </div>
        );
      })}
    </div>
  );
}
