// Catálogo pronto de gráfica (UC-CVCAT-04): a pessoa confere os preços sugeridos numa lista só, desmarca o que
// não vende e grava tudo de uma vez. O servidor decide o que falta (CatalogoPronto.php) e cria os produtos.
// Os preços são ponto de partida: nada é gravado antes de "Criar catálogo".
import { useState, type FormEvent } from 'react';

import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';

export interface MaterialSugerido {
  /** Preenchido quando o material já existe na empresa e só falta o produto. */
  id: number | null;
  nome: string;
  categoria: string;
  preco: number;
  minimo_m2: number | null;
  perda_pct: number | null;
  largura_bobina_m: number | null;
  preco_solda_m: number | null;
}

export interface Sugestao {
  temProdutoLigado: boolean;
  podeCriarProduto: boolean;
  materiais: MaterialSugerido[];
  acabamentos: { nome: string; tipo: string; preco: number }[];
}

type Item = { nome: string; preco: number };
export type Confirmado = { materiais: Item[]; acabamentos: Item[] };

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const n = (v: number, casas: number) => v.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });

/** As regras do material que vão junto com o preço, em uma linha. */
function regrasDoMaterial(m: MaterialSugerido): string {
  return [
    m.id !== null && 'já cadastrado, falta o produto',
    m.minimo_m2 && `mínimo ${n(m.minimo_m2, 3)} m² por peça`,
    m.perda_pct && `perda ${m.perda_pct.toLocaleString('pt-BR')}%`,
    m.largura_bobina_m && `bobina ${n(m.largura_bobina_m, 2)} m`,
    m.preco_solda_m && `emenda ${BRL.format(m.preco_solda_m)}/m`,
  ].filter(Boolean).join(' · ');
}

function Linha({ id, nome, detalhe, por, preco, marcado, aoMarcar, aoMudar }: {
  id: string; nome: string; detalhe: string; por: string; preco: number; marcado: boolean; aoMarcar: (v: boolean) => void; aoMudar: (v: number) => void;
}) {
  return (
    <Inline gap={3} align="center" className="border-b border-border py-2">
      <Checkbox id={id} checked={marcado} onCheckedChange={(v) => aoMarcar(v === true)} />
      <label htmlFor={id} className="min-w-0 flex-1 text-sm">
        {nome}
        <span className="block text-xs text-muted-foreground">{detalhe}</span>
      </label>
      <div className="w-28 shrink-0">
        <NumericInputPtBR aria-label={`Preço de ${nome} (R$)`} value={preco} onChange={aoMudar} disabled={!marcado} className="text-right font-mono" />
      </div>
      <span className="w-14 shrink-0 text-xs text-muted-foreground">{por}</span>
    </Inline>
  );
}

const POR: Record<string, string> = { m_linear: 'por metro', unitario: 'por un', m2: 'por m²', fixo: 'por peça' };

export function CatalogoPronto({ sugestao, cobranca, aoCriar }: { sugestao: Sugestao; cobranca: Record<string, string>; aoCriar: (c: Confirmado) => Promise<void> }) {
  const [precos, setPrecos] = useState<Record<string, number>>({});
  const [fora, setFora] = useState<Record<string, boolean>>({});
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const comum = (chave: string, sugerido: number) => ({
    id: chave,
    preco: precos[chave] ?? sugerido,
    marcado: !fora[chave],
    aoMarcar: (v: boolean) => setFora((s) => ({ ...s, [chave]: !v })),
    aoMudar: (v: number) => setPrecos((s) => ({ ...s, [chave]: v })),
  });
  const confirmar = (tipo: string, lista: Item[]) =>
    lista.filter((i) => !fora[`${tipo}-${i.nome}`]).map((i) => ({ nome: i.nome, preco: precos[`${tipo}-${i.nome}`] ?? i.preco }));
  const escolhido: Confirmado = { materiais: confirmar('mat', sugestao.materiais), acabamentos: confirmar('acb', sugestao.acabamentos) };
  const total = escolhido.materiais.length + escolhido.acabamentos.length;

  async function criar(e: FormEvent) {
    e.preventDefault();
    const semPreco = [...escolhido.materiais, ...escolhido.acabamentos].find((i) => !(i.preco > 0));
    if (semPreco) {
      setErro(`Informe o preço de ${semPreco.nome} ou desmarque o item.`);
      return;
    }
    setSalvando(true);
    setErro(null);
    try {
      await aoCriar(escolhido);
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Não consegui criar o catálogo agora.');
      setSalvando(false);
    }
  }

  return (
    <Stack asChild gap={4} className="h-full">
      <form onSubmit={criar}>
        <SheetHeader>
          <SheetTitle>Catálogo pronto</SheetTitle>
          <SheetDescription>
            Os preços são só um ponto de partida: troque pelos seus e desmarque o que não vende. Cada material sai com um produto em m², sem
            controle de estoque e com o NCM em branco para o contador.
          </SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="flex-1 overflow-y-auto px-4">
          {!sugestao.podeCriarProduto && (
            <p role="status" className="text-sm text-warning-fg">
              Seu acesso não cria produto. Os materiais são criados, mas alguém do cadastro de produtos precisa ligá-los.
            </p>
          )}
          {sugestao.materiais.length > 0 && (
            <div>
              <h3 className="text-sm font-semibold">Materiais</h3>
              {sugestao.materiais.map((m) => (
                <Linha key={m.nome} {...comum(`mat-${m.nome}`, m.preco)} nome={m.nome} detalhe={regrasDoMaterial(m)} por="por m²" />
              ))}
            </div>
          )}
          {sugestao.acabamentos.length > 0 && (
            <div>
              <h3 className="text-sm font-semibold">Acabamentos</h3>
              {sugestao.acabamentos.map((a) => (
                <Linha key={a.nome} {...comum(`acb-${a.nome}`, a.preco)} nome={a.nome} detalhe={cobranca[a.tipo] ?? a.tipo} por={POR[a.tipo] ?? ''} />
              ))}
            </div>
          )}
        </Stack>
        <SheetFooter>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <Button type="submit" disabled={salvando || total === 0}>{salvando ? 'Criando…' : `Criar catálogo (${total} ${total === 1 ? 'item' : 'itens'})`}</Button>
        </SheetFooter>
      </form>
    </Stack>
  );
}
