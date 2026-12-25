// Coleção e estação da peça (UC-VLOJ-160), em "Dados do produto" do Novo e do Editar. Só aparece quando o
// servidor manda `colecaoDaPeca`, ou seja, com a chave `colecao` da empresa ligada.
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { CamposProduto, ColecaoDaPeca, DefinirCampo, ErrosProduto } from './tipos';

const SEM_ESTACAO = 'sem_estacao';

interface Props {
  data: CamposProduto;
  definir: DefinirCampo;
  errors: ErrosProduto;
  opcoes: ColecaoDaPeca;
}

export function CampoColecao({ data, definir, errors, opcoes }: Props) {
  return (
    <>
      <div>
        <Label htmlFor="colecao">Coleção</Label>
        <Input
          id="colecao"
          list="colecoes_usadas"
          maxLength={60}
          value={data.colecao ?? ''}
          onChange={(e) => definir('colecao', e.target.value)}
          aria-invalid={errors.colecao ? true : undefined}
          placeholder="Ex.: Verão 27"
          autoComplete="off"
        />
        <datalist id="colecoes_usadas">
          {opcoes.colecoes.map((c) => (
            <option key={c} value={c} />
          ))}
        </datalist>
        {errors.colecao && <p className="mt-1 text-[12px] text-destructive">{errors.colecao}</p>}
      </div>
      <div>
        <Label htmlFor="estacao">Estação</Label>
        <Select value={data.estacao || SEM_ESTACAO} onValueChange={(v) => definir('estacao', v === SEM_ESTACAO ? '' : v)}>
          <SelectTrigger id="estacao" aria-invalid={errors.estacao ? true : undefined}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={SEM_ESTACAO}>Sem estação</SelectItem>
            {opcoes.estacoes.map((e) => (
              <SelectItem key={e.valor} value={e.valor}>
                {e.nome}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {errors.estacao && <p className="mt-1 text-[12px] text-destructive">{errors.estacao}</p>}
      </div>
    </>
  );
}
