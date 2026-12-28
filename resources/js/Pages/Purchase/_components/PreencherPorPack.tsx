// Escolhe o pack, a cor e quantas caixas vieram; a grade recebe as peças. Nada entra na compra até a pessoa salvar.
import { useId, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { FieldError } from '@/Components/ui/field-state';
import { Inline } from '@/Components/layout';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { GradeCell, GradeCol, GradeRow } from './GradeMatrixInput';
import type { SugestaoNaGrade } from './curvaDeCompra';
import { abrirPack, custoPorPeca, type Pack } from './packs';

interface Props {
  packs: Pack[];
  rows: GradeRow[];
  cols: GradeCol[];
  cellVariationMap: Record<string, number>;
  /** O que já está na grade: outra caixa, de outra cor, soma. */
  atuais: GradeCell[];
  onPreencher: (s: SugestaoNaGrade) => void;
  /** Sem ele, o preço da caixa não aparece (na nota, o custo já vem dela). */
  onCusto?: (custoPorPeca: number) => void;
}

export default function PreencherPorPack({ packs, rows, cols, cellVariationMap, atuais, onPreencher, onCusto }: Props) {
  const id = useId();
  const [packId, setPackId] = useState(String(packs[0]?.id ?? ''));
  const [cor, setCor] = useState(String(cols[0]?.id ?? ''));
  const [caixas, setCaixas] = useState('1');
  const [preco, setPreco] = useState(0);
  const [erro, setErro] = useState<string | null>(null);
  const pack = packs.find((p) => String(p.id) === packId);
  const colId = cols.find((c) => String(c.id) === cor)?.id;
  const n = Number(caixas);
  const valido = !!pack && colId != null && Number.isInteger(n) && n >= 1 && n <= 999;

  const preencher = () => {
    if (!valido) return;
    const r = abrirPack(pack, n, colId, rows, cols, cellVariationMap, atuais);
    setErro(r.ok ? null : r.erro);
    if (!r.ok) return;
    onPreencher(r.sugestao);
    if (onCusto && preco > 0) onCusto(custoPorPeca(preco, pack));
  };

  if (packs.length === 0) return null;
  return (
    <Inline wrap data-contract="preencher-por-pack">
      <Label className="text-[11px] text-muted-foreground" htmlFor={`${id}-pack`}>Pack</Label>
      <Select value={packId} onValueChange={setPackId}>
        <SelectTrigger id={`${id}-pack`} className="w-44"><SelectValue /></SelectTrigger>
        <SelectContent>{packs.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.nome} ({p.pecas} peças)</SelectItem>)}</SelectContent>
      </Select>
      {cols.length > 1 && (
        <Select value={cor} onValueChange={setCor}>
          <SelectTrigger aria-label="Cor do pack" className="w-32"><SelectValue /></SelectTrigger>
          <SelectContent>{cols.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.label}</SelectItem>)}</SelectContent>
        </Select>
      )}
      <Label className="text-[11px] text-muted-foreground" htmlFor={`${id}-caixas`}>Caixas</Label>
      <div className="w-16"><Input id={`${id}-caixas`} type="number" min={1} max={999} value={caixas} onChange={(e) => setCaixas(e.target.value)} /></div>
      {onCusto && <Label className="text-[11px] text-muted-foreground" htmlFor={`${id}-preco`}>Preço da caixa (R$)</Label>}
      {onCusto && <div className="w-24"><NumericInputPtBR id={`${id}-preco`} value={preco} onChange={setPreco} /></div>}
      <Button type="button" size="sm" variant="outline" disabled={!valido} onClick={preencher}>Abrir em peças</Button>
      <FieldError>{erro}</FieldError>
    </Inline>
  );
}
