// Digitar o pedido na grade tamanho × cor, dentro da Nova venda (chave `pedido_por_grade`). Reabrir a peça traz o que já está
// na venda, e confirmar troca as linhas dela. Regra e conta em ./pedidoPorGrade.ts.
import { useState } from 'react';
import { Grid3x3 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import GradeMatrixInput, { type GradeCell } from '@/Pages/Purchase/_components/GradeMatrixInput';
import BuscaDePeca from '@/Pages/Loja/_shared/BuscaDePeca';
import { brl, qtd } from '@/Pages/Loja/_shared/texto';
import { buscarGrade, pctDaFaixa, precoDaFaixa, type Faixa, type GradeDaVenda, type LinhaDaVenda } from './pedidoPorGrade';

export interface NovaLinha { product_id: number; variation_id: number; name: string; variation: string | null; sku: string; quantity: number; unit_price: number; preco_tabela: number; da_grade: { cheio: number; promocao: number | null; pct: number } }
interface Props { faixas: Faixa[]; loja: number | null; tabela: number | null; cliente: number; linhas: LinhaDaVenda[]; /** Falso no orçamento: não baixa estoque, então a falta só avisa. */ finalizada?: boolean; onConfirmar: (produto: number, linhas: NovaLinha[]) => void }

export default function PedidoPorGrade({ faixas, loja, tabela, cliente, linhas, finalizada = true, onConfirmar }: Props) {
  const [aberto, setAberto] = useState(false);
  const [grade, setGrade] = useState<GradeDaVenda | null>(null);
  const [cells, setCells] = useState<GradeCell[]>([]);
  const [inicial, setInicial] = useState<Record<string, number>>({});
  const [erro, setErro] = useState('');

  const fechar = () => { setAberto(false); setGrade(null); setCells([]); setErro(''); };
  const escolher = async (produto: number) => {
    if (!loja) { setErro('Escolha a loja da venda antes.'); return; }
    const g = await buscarGrade(produto, loja, tabela, cliente);
    if (!g) { setErro('Não deu para abrir a grade desta peça. Tente de novo.'); return; }
    // Peça de um tamanho só: uma casa, na mesma grade.
    const pronta = g.mode === 'single' ? { ...g, rows: [{ id: 'single', label: 'Peças' }], cols: [{ id: 'qtd', label: 'Qtd' }] } : g;
    const quanto = (v: number) => linhas.filter((l) => l.variation_id === v).reduce((s, l) => s + Number(l.quantity), 0);
    const inicio: Record<string, number> = {};
    const jaNaVenda: GradeCell[] = [];
    pronta.rows.forEach((r) => pronta.cols.forEach((c) => {
      const v = pronta.cellVariationMap[`${r.id}__${c.id}`];
      const n = v == null ? 0 : quanto(v);
      if (v != null && n > 0) { inicio[`${r.id}__${c.id}`] = n; jaNaVenda.push({ rowId: r.id, colId: c.id, variationId: v, qty: n }); }
    }));
    setErro(''); setInicial(inicio); setCells(jaNaVenda); setGrade(pronta);
  };

  const pecas = cells.reduce((s, c) => s + c.qty, 0);
  const pct = pctDaFaixa(faixas, pecas);
  const proxima = faixas.find((f) => f.minimo > pecas);
  const peca = (c: GradeCell) => grade!.pecas[String(c.variationId)]!;
  const total = grade ? cells.reduce((s, c) => s + Math.round(precoDaFaixa(peca(c), pct) * 100) * c.qty, 0) / 100 : 0;
  const falta = grade && grade.controla_estoque !== false ? cells.filter((c) => c.qty > peca(c).saldo) : [];
  const saldos = grade && grade.controla_estoque !== false ? Object.fromEntries(Object.entries(grade.pecas).map(([v, p]) => [v, p.saldo])) : undefined;
  // O servidor recusaria a venda finalizada: o botão apaga antes (UC-VLOJ-723).
  const semSaldo = falta.length > 0 && finalizada && grade?.trava_no_saldo === true;
  const confirmar = () => {
    if (!grade) return;
    onConfirmar(grade.product_id, cells.map((c) => {
      const p = peca(c);
      const preco = precoDaFaixa(p, pct);
      return { product_id: grade.product_id, variation_id: c.variationId, name: grade.nome, variation: p.nome, sku: p.sku, quantity: c.qty, unit_price: preco, preco_tabela: preco, da_grade: { cheio: p.cheio, promocao: p.promocao, pct } };
    }));
    fechar();
  };

  return (
    <>
      <Button type="button" variant="outline" size="sm" onClick={() => setAberto(true)}><Grid3x3 className="mr-1 h-4 w-4" aria-hidden="true" /> Digitar pela grade</Button>
      <Sheet open={aberto} onOpenChange={(a) => { if (!a) fechar(); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader>
            <SheetTitle>{grade ? grade.nome : 'Digitar pela grade'}</SheetTitle>
            <SheetDescription>{faixas.length === 0 ? 'Quantidades por tamanho e cor. Nenhum preço por quantidade cadastrado.' : `Preço por quantidade do modelo: ${faixas.map((f) => `${f.minimo} peças, ${qtd(f.pct)}% a menos`).join('; ')}.`}</SheetDescription>
          </SheetHeader>
          <Stack gap={3} align="stretch" className="px-4">
            {!grade && <BuscaDePeca url="/loja/pedido-por-grade/pecas" rotulo="Peça do pedido" escolhida={null} onEscolher={(p) => { if (p) void escolher(p.product_id); }} />}
            {grade && (
              <>
                <GradeMatrixInput rows={grade.rows} cols={grade.cols} cellVariationMap={grade.cellVariationMap} initialQty={inicial} saldos={saldos} onChange={setCells} onCancel={fechar} />
                <Stack gap={1} align="stretch" className="text-sm" data-testid="conta-da-grade">
                  <p>{qtd(pecas)} {pecas === 1 ? 'peça' : 'peças'}{pct > 0 ? `, ${qtd(pct)}% a menos` : ''}: <strong className="tabular-nums">{brl(total)}</strong></p>
                  {proxima && pecas > 0 && <p className="text-muted-foreground">Com mais {qtd(proxima.minimo - pecas)}, o modelo sai com {qtd(proxima.pct)}% a menos.</p>}
                  {falta.length > 0 && <p className="text-destructive">Sem saldo nesta loja: {falta.map((c) => `${peca(c).nome ?? grade.nome} (tem ${qtd(Math.max(0, peca(c).saldo))})`).join(', ')}.</p>}
                </Stack>
              </>
            )}
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
          <SheetFooter>
            <Inline gap={2}>
              {grade && <Button type="button" disabled={pecas === 0 || semSaldo} onClick={confirmar}>Pôr {pecas > 0 ? qtd(pecas) : ''} na venda</Button>}
              <Button type="button" variant="outline" onClick={fechar}>Voltar</Button>
            </Inline>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}
