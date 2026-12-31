// Grade do produto variável na tela Editar (UC-PEDIT-32), dentro de "Impostos e preços". Mesma tabela
// do Novo (BlocoGrade.tsx, forma do protótipo produto-blade-forms.jsx), sobre as variações gravadas:
// cada linha tem o sub-SKU, o EAN e os cinco preços, com a conta do Blade (precos.ts). O valor da variação
// fica só leitura: acrescentar, tirar ou renomear valor segue na tela antiga por enquanto. O envio
// mora em gradeEditar.ts.
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Input } from '@/Components/ui/input';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { CASAS_PRECO, arredondar, mudarCompra, mudarMargem, mudarVenda, somarPercentual } from './precos';
import { AVISO_SEM_CUSTO } from './CamposPreco';
import { avisoDoEan, eanAoTrocarSku, enterNoEan } from './ean';
import type { GradeGravada, LinhaGradeEditada } from './gradeEditar';

interface Props {
  gravada: GradeGravada;
  linhas: LinhaGradeEditada[];
  mudar: (l: LinhaGradeEditada[]) => void;
  aliquota: number;
}

export function BlocoGradeEditar({ gravada, linhas, mudar, aliquota }: Props) {
  const exibir = (n: number) => formatDecimalPtBR(arredondar(n), CASAS_PRECO);
  // UC-EST-92: quem não vê o custo só tem as colunas de venda.
  const semCusto = linhas.some((l) => l.preco.semCusto);
  const trocar = (i: number, l: LinhaGradeEditada) => mudar(linhas.map((x, j) => (j === i ? l : x)));

  return (
    <div className="col-span-full" role="group" aria-label="Grade da variação">
      <h4 className="m-0 mb-3 text-[11px] font-medium uppercase tracking-[.06em] text-muted-foreground">
        Variações{gravada.modelo ? ` · ${gravada.modelo}` : ''}
      </h4>
      <div className="overflow-x-auto">
        {/* `.pb-tbl` do protótipo, a mesma tabela da grade do Novo produto (BlocoGrade). */}
        <table className="pb-tbl" aria-label="Valores da variação">
          <thead>
            <tr>
              <th>Valor</th>
              <th>Sub-SKU</th>
              <th>EAN</th>
              {!semCusto && (
                <>
                  <th className="r">Compra sem imposto</th>
                  <th className="r">Compra com imposto</th>
                  <th className="r">% de lucro</th>
                </>
              )}
              <th className="r">Venda sem imposto</th>
              <th className="r">Venda com imposto</th>
            </tr>
          </thead>
          <tbody>
            {linhas.map((l, i) => {
              const n = i + 1;
              const gravadaDela = gravada.linhas.find((g) => g.variacaoId === l.variacaoId);
              const valor = gravadaDela?.valor ?? '';
              return (
                <tr key={l.variacaoId}>
                  <td className="py-1 pr-2 font-medium">{valor}</td>
                  <td className="py-1 pr-2">
                    <Input
                      aria-label={`Sub-SKU ${n}`}
                      className="font-mono text-[12px]"
                      value={l.subSku}
                      onChange={(e) => trocar(i, { ...l, subSku: e.target.value })}
                      onBlur={(e) => {
                        const antigo = eanAoTrocarSku(gravadaDela?.subSku ?? '', e.target.value, l.ean);
                        if (antigo) trocar(i, { ...l, ean: antigo });
                      }}
                    />
                  </td>
                  <td className="py-1 pr-2">
                    <Input
                      aria-label={`EAN ${n}`}
                      inputMode="numeric"
                      className="min-w-[128px] font-mono text-[12px]"
                      value={l.ean ?? ''}
                      onChange={(e) => trocar(i, { ...l, ean: e.target.value.trim() })}
                      onKeyDown={enterNoEan(n)}
                      aria-invalid={avisoDoEan(l.ean) ? true : undefined}
                    />
                  </td>
                  {!semCusto && (<>
                  <td className="py-1 pr-2">
                    <NumericInputPtBR
                      aria-label={`Compra sem imposto ${n}`}
                      value={l.preco.compra}
                      onChange={(x) => trocar(i, { ...l, preco: mudarCompra(l.preco, x) })}
                      precision={CASAS_PRECO}
                      className="text-right"
                    />
                  </td>
                  <td className="r">{exibir(somarPercentual(l.preco.compra, aliquota))}</td>
                  <td className="py-1 pr-2">
                    <NumericInputPtBR
                      aria-label={`% de lucro ${n}`}
                      value={l.preco.margem}
                      onChange={(x) => trocar(i, { ...l, preco: mudarMargem(l.preco, x) })}
                      precision={CASAS_PRECO}
                      className="text-right"
                    />
                  </td>
                  </>)}
                  <td className="py-1 pr-2">
                    <NumericInputPtBR
                      aria-label={`Venda sem imposto ${n}`}
                      value={l.preco.venda}
                      onChange={(x) => trocar(i, { ...l, preco: mudarVenda(l.preco, x) })}
                      precision={CASAS_PRECO}
                      className="text-right"
                    />
                  </td>
                  <td className="r">{exibir(somarPercentual(l.preco.venda, aliquota))}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      {linhas.map((l, i) => avisoDoEan(l.ean) && <p key={l.variacaoId} className="mt-1 text-[12px] text-warning-fg">EAN {i + 1}: {avisoDoEan(l.ean)}</p>)}
      <p className="mt-2 text-[12px] text-muted-foreground">
        Só as linhas que você mudar são gravadas.{' '}
        {semCusto ? AVISO_SEM_CUSTO : (
          <>
            Para acrescentar, tirar ou renomear um valor, ou trocar a foto de um deles, use a tela antiga (<a href="?classico=1" className="underline">abrir</a>).
          </>
        )}
      </p>
    </div>
  );
}
