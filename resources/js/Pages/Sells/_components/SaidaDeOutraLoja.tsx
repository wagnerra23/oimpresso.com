/** Na linha da venda: a peça que não está nesta loja sai de outra (chave `peca_de_outra_loja`, UC-VLOJ-408). */
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline } from '@/Components/layout';

export type ModoDaSaida = 'retirada' | 'entrega';
interface LojaCom { id: number; nome: string; livre: number }
interface Props {
  peca: string; variacao: number | null; loja: number | null; quantidade: number; escolhida: number | null; modo: ModoDaSaida;
  onEscolher: (id: number | null) => void; onModo: (m: ModoDaSaida) => void;
}

const AQUI = 'aqui';

export default function SaidaDeOutraLoja({ peca, variacao, loja, quantidade, escolhida, modo, onEscolher, onModo }: Props) {
  const [lojas, setLojas] = useState<LojaCom[] | null>(null);
  const [erro, setErro] = useState(false);
  if (!variacao || !loja) return null;

  function procurar() {
    setErro(false);
    fetch(`/loja/separacao/lojas/${variacao}?menos=${loja}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? (r.json() as Promise<{ lojas: LojaCom[] }>) : Promise.reject(new Error(String(r.status)))))
      .then((j) => setLojas(j.lojas))
      .catch(() => setErro(true));
  }

  if (lojas === null) {
    return (
      <Inline gap={2} wrap className="mt-1">
        <Button type="button" variant="link" size="sm" className="h-7 px-0 text-xs" onClick={procurar} aria-label={`Ver ${peca} em outra loja`}>Tem em outra loja?</Button>
        {erro && <span role="alert" className="text-xs text-destructive">Não deu para consultar. Tente de novo.</span>}
      </Inline>
    );
  }
  if (lojas.length === 0) return <p className="mt-1 text-xs text-muted-foreground">Nenhuma outra loja tem esta peça livre.</p>;
  const tem = lojas.find((l) => l.id === escolhida);

  return (
    <Inline gap={2} wrap className="mt-1">
      <Select value={escolhida ? String(escolhida) : AQUI} onValueChange={(v) => onEscolher(v === AQUI ? null : Number(v))}>
        <SelectTrigger size="sm" className="h-7 text-xs" aria-label={`De onde sai ${peca}`}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value={AQUI}>Sai desta loja</SelectItem>
          {lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>Sai de {l.nome} (tem {l.livre.toLocaleString('pt-BR')})</SelectItem>)}
        </SelectContent>
      </Select>
      {tem && (
        <Select value={modo} onValueChange={(v) => onModo(v as ModoDaSaida)}>
          <SelectTrigger size="sm" className="h-7 text-xs" aria-label="Como a cliente recebe"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="retirada">Cliente retira lá</SelectItem>
            <SelectItem value="entrega">A loja entrega</SelectItem>
          </SelectContent>
        </Select>
      )}
      {tem && quantidade > tem.livre && <span role="alert" className="text-xs text-destructive">{tem.nome} só tem {tem.livre.toLocaleString('pt-BR')}.</span>}
    </Inline>
  );
}
