// Uma linha da nota: qual peça é, e quantas de cada tamanho e cor. A soma tem de dar a quantidade da nota.
import { useEffect, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import GradeMatrixInput, { type GradeCell, type GradeCol, type GradeRow } from '@/Pages/Purchase/_components/GradeMatrixInput';
import GradeProductCombobox from '@/Pages/Purchase/_components/GradeProductCombobox';
import PreencherPorPack from '@/Pages/Purchase/_components/PreencherPorPack';
import type { Pack } from '@/Pages/Purchase/_components/packs';
import { precoPeloMarkup } from '../../_shared/markup';
import { custo, falta, lista, MOTIVO, SEM_CATEGORIA, total, type EstadoDaLinha, type LinhaDaNota as Linha, type PecaNova } from './conferencia';

export interface Opcoes {
  categorias: { id: number; nome: string }[];
  grades: { id: string; nome: string; tamanhos: string[] }[];
  packs: Pack[];
  markup: number;
  podeCriar: boolean;
}
interface Props { linha: Linha; estado: EstadoDaLinha; aberta: boolean; loja: number | null; opcoes: Opcoes; abrir: (sim: boolean) => void; mudar: (e: EstadoDaLinha) => void }

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (v: number) => v.toLocaleString('pt-BR');

export function LinhaDaNota({ linha, estado, aberta, loja, opcoes, abrir, mudar }: Props) {
  const pendente = falta(linha, estado);
  const nome = estado.nova ? estado.nova.nome || 'Peça nova' : estado.peca?.nome;
  const caixa = !/^(un|und|unid|pc|pç|pcs|peca|peça|pec)$/i.test(linha.unidade);
  const preco = precoPeloMarkup(custo(linha, estado), opcoes.markup);
  const criar = () => {
    mudar({ ...estado, peca: null, quantidades: {}, nova: { nome: linha.descricao, categoria: SEM_CATEGORIA, preco: opcoes.markup > 0 ? preco : 0, tamanhos: '', cores: '' } });
    abrir(true);
  };

  return (
    <Card data-contract="linha-da-nota">
      <CardContent className="py-3">
        <Stack gap={3} align="stretch">
          <Inline wrap justify="between" gap={3}>
            <Stack gap={0} align="start">
              <Text size="sm" weight="medium">{linha.descricao}</Text>
              <Text size="xs" tone="muted">{linha.codigo} · {num(linha.quantidade)} {linha.unidade} · {brl(linha.valor)} · custo da peça {brl(custo(linha, estado))}</Text>
            </Stack>
            <Inline wrap gap={2}>
              {nome && <Text size="sm">{nome}</Text>}
              {estado.nova && <Badge variant="info">Peça nova</Badge>}
              {estado.peca?.motivo && <Badge variant="neutral">{MOTIVO[estado.peca.motivo]}</Badge>}
              <Badge variant={pendente ? 'warning' : 'success'}>{pendente ?? 'Pronta'}</Badge>
              <Button type="button" size="sm" variant="outline" aria-expanded={aberta} aria-label={`${aberta ? 'Fechar' : 'Conferir'} ${linha.descricao}`} onClick={() => abrir(!aberta)}>{aberta ? 'Fechar' : 'Conferir'}</Button>
            </Inline>
          </Inline>

          {aberta && (
            <Stack gap={3} align="stretch" className="border-t border-border pt-3">
              {caixa && (
                <Inline gap={2} wrap>
                  <Label htmlFor={`un-${linha.item_id}`}>Peças em cada {linha.unidade}</Label>
                  <div className="w-24"><NumericInputPtBR id={`un-${linha.item_id}`} precision={0} value={estado.porUnidade} onChange={(n) => mudar({ ...estado, porUnidade: n })} /></div>
                  <Text size="xs" tone="muted">São {num(total(linha, estado))} peças.</Text>
                </Inline>
              )}
              {!estado.peca && !estado.nova && (
                <Inline gap={2} wrap>
                  <div className="w-full max-w-md"><GradeProductCombobox locationId={null} onPick={(p) => mudar({ ...estado, quantidades: {}, peca: { product_id: p.product_id, nome: p.label, motivo: null, variation_id: null } })} /></div>
                  {opcoes.podeCriar
                    ? <Button type="button" size="sm" variant="outline" onClick={criar}>Cadastrar peça nova</Button>
                    : <Text size="xs" tone="muted">Peça nova: seu usuário não cadastra produto.</Text>}
                </Inline>
              )}
              {estado.peca && !estado.peca.variation_id && <GradeDaPeca key={estado.peca.product_id} linha={linha} estado={estado} loja={loja} packs={opcoes.packs} mudar={mudar} />}
              {estado.nova && <Nova linha={linha} estado={estado} nova={estado.nova} sugerido={preco} opcoes={opcoes} mudar={mudar} />}
              {(estado.peca || estado.nova) && (
                <Inline><Button type="button" size="sm" variant="ghost" onClick={() => mudar({ ...estado, peca: null, nova: null, quantidades: {} })}>Trocar a peça</Button></Inline>
              )}
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

interface Layout { mode: '2d' | 'matrix-1d' | 'single'; product_name: string; rows: GradeRow[]; cols: GradeCol[]; cellVariationMap: Record<string, number> }

/** A grade da peça que já existe, pela mesma rota da Nova compra. Peça sem grade leva a linha inteira. */
function GradeDaPeca({ linha, estado, loja, packs, mudar }: { linha: Linha; estado: EstadoDaLinha; loja: number | null; packs: Pack[]; mudar: Props['mudar'] }) {
  const [grade, setGrade] = useState<Layout | null>(null);
  const [erro, setErro] = useState(false);
  const peca = estado.peca;
  useEffect(() => {
    if (!peca) return;
    let vivo = true;
    fetch(`/purchases/grade-matrix?${new URLSearchParams({ product_id: String(peca.product_id), ...(loja ? { location_id: String(loja) } : {}) })}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin',
    }).then((r) => (r.ok ? (r.json() as Promise<Layout>) : Promise.reject(new Error(String(r.status)))))
      .then((g) => {
        if (!vivo) return;
        const unica = g.mode === 'single' ? g.cellVariationMap.single__qtd : undefined;
        if (unica != null) mudar({ ...estado, peca: { ...peca, nome: g.product_name, variation_id: unica } });
        else setGrade(g);
      }).catch(() => { if (vivo) setErro(true); });
    return () => { vivo = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- uma leitura por peça escolhida (key = product_id)
  }, []);

  if (erro) return <Text size="sm" tone="destructive" role="alert">Não deu para abrir a grade desta peça. Troque a peça e tente de novo.</Text>;
  if (!grade) return <Text size="sm" tone="muted" role="status">Abrindo a grade…</Text>;
  return (
    <Matriz rows={grade.rows} cols={grade.cols} mapa={grade.cellVariationMap} packs={packs} custo={custo(linha, estado)}
      inicial={Object.fromEntries(Object.entries(grade.cellVariationMap).map(([k, v]) => [k, estado.quantidades[v] ?? 0]))}
      mudar={(cells) => mudar({ ...estado, quantidades: Object.fromEntries(cells.map((c) => [c.variationId, c.qty])) })} />
  );
}

function Nova({ linha, estado, nova, sugerido, opcoes, mudar }: { linha: Linha; estado: EstadoDaLinha; nova: PecaNova; sugerido: number; opcoes: Opcoes; mudar: Props['mudar'] }) {
  const id = `nova-${linha.item_id}`;
  const muda = (m: Partial<PecaNova>) => mudar({ ...estado, nova: { ...nova, ...m } });
  const tamanhos = lista(nova.tamanhos);
  const cores = lista(nova.cores);
  // Só cor: as cores viram as linhas da grade, como o cadastro grava ("Preto").
  const linhas = tamanhos.length > 0 ? tamanhos : cores;
  const colunas = tamanhos.length > 0 && cores.length > 0 ? cores : [];
  const nomeDe = (r: string, c?: string) => (c === undefined ? r : `${r}/${c}`);
  const rows = linhas.map((l) => ({ id: l, label: l }));
  const cols = colunas.length > 0 ? colunas.map((c) => ({ id: c, label: c })) : [{ id: 'qtd', label: 'Qtd' }];
  const chaves = rows.flatMap((r) => cols.map((c) => [`${r.id}__${c.id}`, nomeDe(r.id, colunas.length > 0 ? c.id : undefined)] as const));

  return (
    <Stack gap={3} align="stretch">
      <Grid fit="sm" gap={3}>
        <Stack gap={1} align="stretch"><Label htmlFor={`${id}-nome`}>Nome da peça</Label><Input id={`${id}-nome`} maxLength={191} value={nova.nome} onChange={(e) => muda({ nome: e.target.value })} /></Stack>
        <Stack gap={1} align="stretch">
          <Label htmlFor={`${id}-cat`}>Categoria</Label>
          <Select value={nova.categoria} onValueChange={(v) => muda({ categoria: v })}>
            <SelectTrigger id={`${id}-cat`}><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value={SEM_CATEGORIA}>Sem categoria</SelectItem>{opcoes.categorias.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>)}</SelectContent>
          </Select>
        </Stack>
        <Stack gap={1} align="stretch">
          <Label htmlFor={`${id}-preco`}>Preço de venda (R$)</Label>
          <NumericInputPtBR id={`${id}-preco`} value={nova.preco} onChange={(n) => muda({ preco: n })} />
          {opcoes.markup > 0
            ? <Text size="xs" tone="muted">Sugerido: {brl(sugerido)} (custo mais {num(opcoes.markup)}%).</Text>
            : <Text size="xs" tone="muted">Sem preço, a peça nasce fora de venda.</Text>}
        </Stack>
      </Grid>
      <Grid fit="sm" gap={3}>
        <Stack gap={1} align="stretch"><Label htmlFor={`${id}-tam`}>Tamanhos, separados por vírgula</Label><Input id={`${id}-tam`} placeholder="P, M, G" value={nova.tamanhos} onChange={(e) => muda({ tamanhos: e.target.value })} /></Stack>
        <Stack gap={1} align="stretch"><Label htmlFor={`${id}-cor`}>Cores, separadas por vírgula</Label><Input id={`${id}-cor`} placeholder="Preto, Vinho" value={nova.cores} onChange={(e) => muda({ cores: e.target.value })} /></Stack>
        {opcoes.grades.length > 0 && (
          <Stack gap={1} align="stretch">
            <Label htmlFor={`${id}-grade`}>Usar uma grade pronta</Label>
            <Select value="" onValueChange={(v) => muda({ tamanhos: opcoes.grades.find((g) => g.id === v)?.tamanhos.join(', ') ?? '' })}>
              <SelectTrigger id={`${id}-grade`}><SelectValue placeholder="Escolher tamanhos" /></SelectTrigger>
              <SelectContent>{opcoes.grades.map((g) => <SelectItem key={g.id} value={g.id}>{g.nome}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
        )}
      </Grid>
      {chaves.length > 1 && (
        <Matriz key={chaves.map(([k]) => k).join('|')} rows={rows} cols={cols} mapa={Object.fromEntries(chaves.map(([k], i) => [k, i + 1]))} packs={opcoes.packs} custo={custo(linha, estado)}
          inicial={Object.fromEntries(chaves.map(([k, n]) => [k, estado.quantidades[n] ?? 0]))}
          mudar={(cells) => mudar({ ...estado, quantidades: Object.fromEntries(cells.map((c) => [chaves[c.variationId - 1]?.[1] ?? '', c.qty])) })} />
      )}
      <Text size="xs" tone="muted">Nota com uma linha por tamanho: repita o mesmo nome nas linhas e diga o tamanho de cada uma. Vira uma peça só.</Text>
    </Stack>
  );
}

/** A grade da compra, com o pack por cima. A grade lê o inicial só ao montar: preencher pelo pack a remonta. */
function Matriz({ rows, cols, mapa, packs, custo: custoUn, inicial, mudar }: { rows: GradeRow[]; cols: GradeCol[]; mapa: Record<string, number>; packs: Pack[]; custo: number; inicial: Record<string, number>; mudar: (c: GradeCell[]) => void }) {
  const [versao, setVersao] = useState(0);
  const atuais = rows.flatMap((r) => cols.map((c) => ({ rowId: r.id, colId: c.id, variationId: mapa[`${r.id}__${c.id}`] ?? 0, qty: inicial[`${r.id}__${c.id}`] ?? 0 }))).filter((c) => c.qty > 0 && c.variationId > 0);
  return (
    <Stack gap={2} align="stretch">
      <PreencherPorPack packs={packs} rows={rows} cols={cols} cellVariationMap={mapa} atuais={atuais} onPreencher={(s) => { mudar(s.cells); setVersao((v) => v + 1); }} />
      <GradeMatrixInput key={versao} rows={rows} cols={cols} cellVariationMap={mapa} initialQty={inicial} unitCost={custoUn} onChange={mudar} />
    </Stack>
  );
}
