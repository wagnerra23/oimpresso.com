// Uma lista de escolha que volta a "nenhum" (marca, categoria, garantia, segunda unidade, modelo do
// aparelho), como o "Selecione" em branco do Blade. O Select do Radix não aceita item de valor vazio: no
// Select vale o sentinela, e o formulário guarda ''.
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

const NENHUM = 'nenhum';

export function SelecaoOpcional({
  id,
  rotulo,
  vazio,
  valor,
  opcoes,
  mudar,
}: {
  id: string;
  /** Sem rótulo quando quem chama já põe o seu (a marca tem o "+" ao lado). */
  rotulo?: string;
  vazio: string;
  valor: number | string | null | undefined;
  opcoes: Array<[string, string]>;
  mudar: (v: number | '') => void;
}) {
  const semValor = valor === '' || valor == null;
  const lista = (
    // Sem escolha, o valor fica '' e a caixa mostra o texto de vazio. Com escolha, a lista ganha a linha que limpa.
    <Select value={semValor ? '' : String(valor)} onValueChange={(v) => mudar(v === NENHUM || v === '' ? '' : Number(v))}>
      <SelectTrigger id={id}>
        <SelectValue placeholder={vazio} />
      </SelectTrigger>
      <SelectContent>
        {!semValor && <SelectItem value={NENHUM}>{vazio}</SelectItem>}
        {opcoes.map(([k, v]) => (
          <SelectItem key={k} value={k}>
            {v}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
  if (!rotulo) return lista;
  return (
    <div>
      <Label htmlFor={id}>{rotulo}</Label>
      {lista}
    </div>
  );
}
