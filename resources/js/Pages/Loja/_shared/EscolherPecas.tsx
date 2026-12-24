// Busca a peça, abre a grade (com o pack, se a loja usa) e junta as linhas {peça, quantidade, custo}. A grade e a busca são
// as da Nova compra.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack, Text } from '@/Components/layout';
import GradeMatrixInput, { type GradeCell, type GradeCol, type GradeRow } from '@/Pages/Purchase/_components/GradeMatrixInput';
import GradeProductCombobox, { type PickedProduct } from '@/Pages/Purchase/_components/GradeProductCombobox';
import PreencherPorPack from '@/Pages/Purchase/_components/PreencherPorPack';
import type { Pack } from '@/Pages/Purchase/_components/packs';

export interface PecaEscolhida { variation_id: number; nome: string; quantidade: number; custo: number }
interface Layout { mode: '2d' | 'matrix-1d' | 'single'; product_name: string; rows: GradeRow[]; cols: GradeCol[]; cellVariationMap: Record<string, number>; unit_cost: number }
interface Props { pecas: PecaEscolhida[]; onChange: (p: PecaEscolhida[]) => void; loja: number | null; packs: Pack[] }

/** Soma na linha que já existe: a mesma peça não aparece duas vezes. */
export function juntar(atuais: PecaEscolhida[], novas: PecaEscolhida[]): PecaEscolhida[] {
  const mapa = new Map(atuais.map((p) => [p.variation_id, p]));
  novas.forEach((n) => { const a = mapa.get(n.variation_id); mapa.set(n.variation_id, a ? { ...n, quantidade: a.quantidade + n.quantidade } : n); });
  return [...mapa.values()];
}

export function EscolherPecas({ pecas, onChange, loja, packs }: Props) {
  const [grade, setGrade] = useState<Layout | null>(null);
  const [cells, setCells] = useState<GradeCell[]>([]);
  const [inicial, setInicial] = useState<Record<string, number>>({});
  const [versao, setVersao] = useState(0);
  const [custo, setCusto] = useState(0);
  const [erro, setErro] = useState('');
  const total = cells.reduce((s, c) => s + c.qty, 0);
  const fechar = () => { setGrade(null); setCells([]); setInicial({}); };

  const escolher = (p: PickedProduct) => {
    setErro('');
    fetch(`/purchases/grade-matrix?${new URLSearchParams({ product_id: String(p.product_id), ...(loja ? { location_id: String(loja) } : {}) })}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin',
    }).then((r) => (r.ok ? (r.json() as Promise<Layout>) : Promise.reject(new Error(String(r.status))))).then((g) => {
      const unica = g.mode === 'single' ? g.cellVariationMap.single__qtd : undefined;
      if (unica != null) { onChange(juntar(pecas, [{ variation_id: unica, nome: g.product_name, quantidade: 1, custo: g.unit_cost }])); return; }
      fechar(); setCusto(g.unit_cost); setGrade(g);
    }).catch(() => setErro('Não deu para abrir a grade desta peça. Tente de novo.'));
  };
  const adicionar = () => {
    if (!grade) return;
    const rotulo = (c: GradeCell) => [grade.rows.find((r) => r.id === c.rowId)?.label, grade.mode === '2d' ? grade.cols.find((x) => x.id === c.colId)?.label : null].filter(Boolean).join('/');
    onChange(juntar(pecas, cells.map((c) => ({ variation_id: c.variationId, nome: `${grade.product_name} ${rotulo(c)}`, quantidade: c.qty, custo }))));
    fechar();
  };

  return (
    <Stack gap={3} align="stretch">
      {grade ? (
        <Stack gap={2} align="stretch" className="rounded-md border p-3">
          <Inline wrap gap={3} justify="between">
            <Text size="sm" weight="medium">{grade.product_name}</Text>
            <Inline gap={2}><Label htmlFor="ep-custo">Custo da peça (R$)</Label><div className="w-24"><NumericInputPtBR id="ep-custo" value={custo} onChange={setCusto} /></div></Inline>
          </Inline>
          <PreencherPorPack packs={packs} rows={grade.rows} cols={grade.cols} cellVariationMap={grade.cellVariationMap} atuais={cells} onCusto={setCusto}
            onPreencher={(s) => { setInicial(s.initialQty); setCells(s.cells); setVersao((v) => v + 1); }} />
          <GradeMatrixInput key={versao} rows={grade.rows} cols={grade.cols} cellVariationMap={grade.cellVariationMap} initialQty={inicial} unitCost={custo} onChange={setCells} onCancel={fechar} />
          <Inline gap={2}><Button type="button" size="sm" disabled={total === 0} onClick={adicionar}>Adicionar {total > 0 ? `${total} peças` : ''}</Button><Button type="button" size="sm" variant="ghost" onClick={fechar}>Cancelar</Button></Inline>
        </Stack>
      ) : <GradeProductCombobox locationId={loja} onPick={escolher} />}
      {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
      {pecas.length > 0 && (
        <ul className="divide-y divide-border rounded-md border px-3">
          {pecas.map((p) => {
            const muda = (m: Partial<PecaEscolhida>) => onChange(pecas.map((x) => (x.variation_id === p.variation_id ? { ...x, ...m } : x)));
            return (
              <li key={p.variation_id} className="py-2">
                <Inline wrap gap={2} justify="between">
                  <Text size="sm">{p.nome}</Text>
                  <Inline gap={2}>
                    <div className="w-20"><NumericInputPtBR aria-label={`Quantidade de ${p.nome}`} precision={0} value={p.quantidade} onChange={(n) => muda({ quantidade: n })} /></div>
                    <div className="w-24"><NumericInputPtBR aria-label={`Custo de ${p.nome}`} value={p.custo} onChange={(n) => muda({ custo: n })} /></div>
                    <Button type="button" size="sm" variant="ghost" aria-label={`Tirar ${p.nome}`} onClick={() => onChange(pecas.filter((x) => x.variation_id !== p.variation_id))}>Tirar</Button>
                  </Inline>
                </Inline>
              </li>
            );
          })}
        </ul>
      )}
    </Stack>
  );
}
