// O franqueado pede a mercadoria: escolhe o modelo, digita a grade de tamanho e cor e manda. O preço é o do contrato dele.
import { useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack } from '@/Components/layout';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { enviarJson } from '@/Lib/enviarJson';
import GradeMatrixInput, { type GradeCell, type GradeCol, type GradeRow } from '@/Pages/Purchase/_components/GradeMatrixInput';
import BuscaDePeca from '../../_shared/BuscaDePeca';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import { juntar, type PecaEscolhida } from '../../_shared/pecasEscolhidas';
import { brl, primeiroErro, qtd } from '../../_shared/texto';
import type { Franqueado } from './franquia';

interface Grade { product_id: number; nome: string; mode: '2d' | 'matrix-1d' | 'single'; rows: GradeRow[]; cols: GradeCol[]; cellVariationMap: Record<string, number>; precos: Record<string, number> }

export default function PedidoNovoDaFranquia({ franqueados, onFechar, onFeito }: { franqueados: Franqueado[]; onFechar: () => void; onFeito: (id: number) => void }) {
  const [quem, setQuem] = useState<string | null>(franqueados.length === 1 ? String(franqueados[0]!.id) : null);
  const f = franqueados.find((x) => String(x.id) === quem) ?? null;
  const destinos = f ? [...f.lojas, ...(f.de_fora ? [{ id: 0, nome: 'Loja de fora do sistema' }] : [])] : [];
  const [destino, setDestino] = useState<string | null>(null);
  const escolhido = destino ?? (destinos.length === 1 ? String(destinos[0]!.id) : null);
  const [grade, setGrade] = useState<Grade | null>(null);
  const [celulas, setCelulas] = useState<GradeCell[]>([]);
  const [pecas, setPecas] = useState<PecaEscolhida[]>([]); // `custo` aqui é o preço dele
  const [obs, setObs] = useState('');
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const chave = useRef(novaChaveDeEnvio());
  const total = pecas.reduce((s, p) => s + Math.round(p.quantidade * p.custo * 100), 0) / 100;

  const abrir = (produto: number) => {
    setErro('');
    fetch(`/loja/franquias/${quem}/grade/${produto}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => (r.ok ? (r.json() as Promise<Grade>) : Promise.reject(new Error()))).then((g) => {
        const unica = g.mode === 'single' ? g.cellVariationMap.single__qtd : undefined;
        if (unica != null) { setPecas((p) => juntar(p, [{ variation_id: unica, nome: g.nome, quantidade: 1, custo: g.precos[unica] ?? 0 }])); return; }
        setCelulas([]); setGrade(g);
      }).catch(() => setErro('Não deu para abrir esta peça. Ela pode não controlar estoque.'));
  };
  const incluir = () => {
    if (!grade) return;
    const nome = (c: GradeCell) => [grade.rows.find((r) => r.id === c.rowId)?.label, grade.mode === '2d' ? grade.cols.find((x) => x.id === c.colId)?.label : null].filter(Boolean).join('/');
    setPecas(juntar(pecas, celulas.filter((c) => c.qty > 0).map((c) => ({ variation_id: c.variationId, nome: `${grade.nome} ${nome(c)}`, quantidade: c.qty, custo: grade.precos[c.variationId] ?? 0 }))));
    setGrade(null); setCelulas([]);
  };
  async function mandar() {
    setOcupado(true);
    const r = await enviarJson<{ id: number }>('/loja/franquias/pedidos', { franqueado_id: Number(quem), destino_id: escolhido === '0' ? null : Number(escolhido), observacao: obs || null, chave: chave.current, itens: pecas.map((p) => ({ variation_id: p.variation_id, quantidade: p.quantidade })) });
    setOcupado(false);
    if (r.ok) onFeito(r.dados.id); else setErro(primeiroErro(r.erros));
  }

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader><SheetTitle>Pedir mercadoria</SheetTitle><SheetDescription>A rede confere, separa e manda. O total pode mudar se faltar peça.</SheetDescription></SheetHeader>
        <Stack gap={4} align="stretch" className="px-4 pb-6">
          <Inline gap={3} wrap>
            {franqueados.length > 1 && <EscolhaDoFiltro rotulo="Franqueado" valor={quem} opcoes={franqueados.map((x) => ({ id: x.id, nome: x.nome }))} mudar={(v) => { setQuem(v); setDestino(null); setPecas([]); setGrade(null); }} />}
            {destinos.length > 1 && <EscolhaDoFiltro rotulo="Para a loja" valor={destino} opcoes={destinos} mudar={setDestino} />}
          </Inline>
          {quem && !grade && <BuscaDePeca url="/loja/franquias/pecas" rotulo="Peça" escolhida={null} onEscolher={(p) => p && abrir(p.product_id)} />}
          {grade && (
            <Stack gap={2} align="stretch" className="rounded-md border border-border p-3">
              <strong className="text-sm">{grade.nome}, {brl(Math.min(...Object.values(grade.precos)))} a peça</strong>
              <GradeMatrixInput rows={grade.rows} cols={grade.cols} cellVariationMap={grade.cellVariationMap} onChange={setCelulas} onCancel={() => setGrade(null)} />
              <Inline gap={2}><Button size="sm" disabled={!celulas.some((c) => c.qty > 0)} onClick={incluir}>Incluir no pedido</Button><Button size="sm" variant="ghost" onClick={() => setGrade(null)}>Cancelar</Button></Inline>
            </Stack>
          )}
          {pecas.length > 0 && (
            <ul className="divide-y divide-border rounded-md border border-border px-3">
              {pecas.map((p) => (
                <li key={p.variation_id} className="py-2"><Inline gap={2} justify="between" wrap><span className="text-sm">{p.nome}, {brl(p.custo)}</span><Inline gap={2}>
                  <NumericInputPtBR aria-label={`Quantidade de ${p.nome}`} className="w-20!" precision={0} value={p.quantidade} onChange={(q) => setPecas(pecas.map((x) => (x.variation_id === p.variation_id ? { ...x, quantidade: q } : x)))} />
                  <Button size="sm" variant="ghost" aria-label={`Tirar ${p.nome}`} onClick={() => setPecas(pecas.filter((x) => x.variation_id !== p.variation_id))}>Tirar</Button>
                </Inline></Inline></li>
              ))}
            </ul>
          )}
          <Stack gap={1} align="stretch"><Label htmlFor="fr-obs">Observação</Label><Input id="fr-obs" maxLength={500} value={obs} onChange={(e) => setObs(e.target.value)} /></Stack>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <Inline gap={3} justify="between" wrap><span className="text-sm">{qtd(pecas.reduce((s, p) => s + p.quantidade, 0))} peças, <strong>{brl(total)}</strong></span><Button disabled={ocupado || pecas.length === 0 || !quem || escolhido === null} onClick={() => void mandar()}>Mandar o pedido</Button></Inline>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
