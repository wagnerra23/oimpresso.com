// Edição em massa de produtos (POST /products/bulk-edit). Charter e casos ao lado (UC-PBULK-01..18).
// Abre pela lista quando a empresa tem a chave `useV2ProdutoCadastro`; `?classico=1` abre a Blade.
// A tela manda só o que a pessoa mexeu; a conta dos preços mora em _components/lista/precosDoLote.ts.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode, FormEvent } from 'react';
import { AlertTriangle, Save, X } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Grid, Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR, parseDecimalPtBR } from '@/Lib/numberPtBR';
import { CampoLocais } from './_components/formulario/BlocoLocais';
import { AVISO_SEM_CUSTO } from './_components/formulario/CamposPreco';
import { SelecaoOpcional } from './_components/formulario/SelecaoOpcional';
import { aliquotaDoImposto, arredondar } from './_components/formulario/precos';
import { opcoesDe } from './_components/formulario/tipos';
import { AcrescentarProduto } from './_components/lista/AcrescentarProduto';
import { enviarFormulario } from './_components/lista/navegacao';
import { mudancasDe, soOQueMexeu } from './_components/lista/mexidosDoLote';
import type { LinhaDoLote } from './_components/lista/mexidosDoLote';
import { mexerNaTabela, mexerNoPreco, precosDaLinha } from './_components/lista/precosDoLote';
import type { CampoDePreco, PrecosMexidos, VariacaoDoLote } from './_components/lista/precosDoLote';

interface ProdutoBulkRow {
  id: number;
  name: string;
  sku: string;
  type: string;
  categoryId: number | null;
  subCategoryId: number | null;
  brandId: number | null;
  tax: number | null;
  productLocations: number[];
  variations: VariacaoDoLote[];
}

interface OptionMap {
  [id: number]: string;
}

export interface ProdutoBulkEditPageProps {
  products: ProdutoBulkRow[];
  categories: OptionMap;
  subCategories: Record<number, OptionMap>;
  brands: OptionMap;
  taxes: OptionMap;
  taxAttributes: Record<number, Record<string, unknown>>;
  priceGroups: OptionMap;
  businessLocations: OptionMap;
  /** O lote voltou sem gravar: o motivo. O que a pessoa digitou continua na tela. */
  recusa?: string | null;
}

const PRECOS: Array<[CampoDePreco, string, string]> = [
  ['default_purchase_price', 'Compra sem imposto', 'Preço de compra sem imposto'],
  ['dpp_inc_tax', 'Compra com imposto', 'Preço de compra com imposto'],
  ['profit_percent', '% de lucro', 'Percentual de lucro'],
  ['default_sell_price', 'Venda sem imposto', 'Preço de venda sem imposto'],
  ['sell_price_inc_tax', 'Venda com imposto', 'Preço de venda com imposto'],
];

/** UC-EST-92: os que ficam para quem não vê o custo. */
const PRECOS_DE_VENDA: CampoDePreco[] = ['default_sell_price', 'sell_price_inc_tax'];

const linhaDe = (p: ProdutoBulkRow): LinhaDoLote => ({
  category_id: p.categoryId,
  sub_category_id: p.subCategoryId,
  brand_id: p.brandId,
  tax: p.tax,
  product_locations: p.productLocations,
  variations: Object.fromEntries(p.variations.map((v): [number, PrecosMexidos] => [v.id, {}])),
});

/** Cadastro que já saiu da lista (marca excluída, por exemplo) aparece como está, em vez de parecer vazio. */
function comOAtual(mapa: OptionMap, atual: number | null): Array<[string, string]> {
  const opcoes = opcoesDe(mapa);
  return atual && !opcoes.some(([id]) => id === String(atual)) ? [[String(atual), 'Cadastro atual, fora da lista'], ...opcoes] : opcoes;
}

/** Preço numa tabela de preço: vazio quando a variação não tem, e vazio não vai no envio. */
function PrecoDaTabela({ id, rotulo, valor, onChange }: { id: string; rotulo: string; valor: number | null; onChange: (v: number | null) => void }) {
  const escrito = valor === null ? '' : formatDecimalPtBR(valor, 2);
  const [texto, setTexto] = useState(escrito);
  return (
    <Input
      id={id}
      inputMode="decimal"
      autoComplete="off"
      className="text-right tabular-nums"
      aria-label={rotulo}
      placeholder="preço normal"
      value={texto}
      onChange={(e) => {
        setTexto(e.target.value);
        const n = parseDecimalPtBR(e.target.value);
        onChange(e.target.value.trim() === '' || Number.isNaN(n) ? null : n);
      }}
      onBlur={() => setTexto(escrito)}
    />
  );
}

function ProdutoBulkEdit(props: ProdutoBulkEditPageProps) {
  const [showConfirm, setShowConfirm] = useState(false);
  const [produtos, setProdutos] = useState(props.products);
  const aviso = useRef<HTMLDivElement>(null);

  const { data, setData, transform, post, processing } = useForm<{ so_mexidos: boolean; products: Record<number, LinhaDoLote> }>({
    so_mexidos: true,
    products: Object.fromEntries(props.products.map((p) => [p.id, linhaDe(p)])),
  });

  const semCusto = produtos.some((p) => p.variations.some((v) => v.defaultPurchasePrice === null));
  const recusa = props.recusa ?? null;
  useEffect(() => {
    if (!recusa) return;
    setShowConfirm(false);
    aviso.current?.scrollIntoView?.({ block: 'center' });
  }, [recusa]);

  const mudarLinha = (id: number, novo: Partial<LinhaDoLote>) => {
    const linha = data.products[id];
    if (!linha) return;
    setShowConfirm(false);
    setData('products', { ...data.products, [id]: { ...linha, ...novo } });
  };

  const mudarPrecos = (p: ProdutoBulkRow, v: VariacaoDoLote, mexidos: PrecosMexidos) => {
    const linha = data.products[p.id];
    if (linha && mexidos !== linha.variations[v.id]) mudarLinha(p.id, { variations: { ...linha.variations, [v.id]: mexidos } });
  };

  const acrescentar = (p: ProdutoBulkRow) => {
    setProdutos((lista) => [...lista, p]);
    setData('products', { ...data.products, [p.id]: linhaDe(p) });
  };

  const handleSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!showConfirm) {
      setShowConfirm(true);
      return;
    }
    // UC-PBULK-18: só o que mudou vai no envio; `lote` diz ao servidor quais produtos estavam abertos.
    transform((d) => ({ so_mexidos: true, lote: produtos.map((p) => p.id).join(','), products: soOQueMexeu(produtos, d.products) }));
    // Estado preservado: se o servidor recusar o lote, a tela volta com o motivo e com o que foi digitado.
    post('/products/bulk-update', { preserveState: true, preserveScroll: true });
  };

  const productCount = produtos.length;
  const mexidos = produtos.map((p) => mudancasDe(p, data.products[p.id] ?? linhaDe(p)));
  const totalMudancas = mexidos.reduce((a, b) => a + b, 0);
  const produtosMexidos = mexidos.filter((n) => n > 0).length;
  const tabelas = opcoesDe(props.priceGroups);

  return (
    <>
      <Head title={`Edição em massa · ${productCount} produtos`} />
      <PageHeader
        title="Edição em massa"
        subtitle={`${productCount} ${productCount === 1 ? 'produto' : 'produtos'} · ${totalMudancas === 0 ? 'nada mexido ainda' : `${totalMudancas} ${totalMudancas === 1 ? 'mudança' : 'mudanças'} em ${produtosMexidos} ${produtosMexidos === 1 ? 'produto' : 'produtos'}`}`}
        actions={
          <>
            <Button variant="outline" asChild>
              <Link href="/products">
                <X className="mr-1.5 size-4" aria-hidden />
                Cancelar
              </Link>
            </Button>
            <Button form="bulk-edit-form" type="submit" disabled={processing || totalMudancas === 0} variant={showConfirm ? 'destructive' : 'default'}>
              <Save className="mr-1.5 size-4" aria-hidden />
              {processing ? 'Salvando…' : showConfirm ? `Confirmar ${totalMudancas} ${totalMudancas === 1 ? 'mudança' : 'mudanças'}` : 'Salvar mudanças'}
            </Button>
          </>
        }
      />

      <Stack gap={4} className="p-4 pb-16 sm:p-6">
        <div ref={aviso}>
          {recusa ? (
            <Alert variant="destructive" role="alert" data-contract="recusa">
              <AlertDescription>{recusa} O que você digitou continua aqui.</AlertDescription>
            </Alert>
          ) : (
            <Inline gap={3} align="start" className="rounded-lg border border-warning/40 bg-warning/10 p-4 text-sm">
              <AlertTriangle className="mt-0.5 size-5 shrink-0 text-warning-fg" aria-hidden />
              <p className="min-w-0">
                {showConfirm
                  ? `Confira: ${totalMudancas} ${totalMudancas === 1 ? 'mudança' : 'mudanças'} em ${produtosMexidos} ${produtosMexidos === 1 ? 'produto' : 'produtos'}. Para gravar, aperte Confirmar. `
                  : ''}
                Estas alterações afetam vários produtos de uma vez e não têm desfazer. Só o que você mexer é gravado; o resto fica como está.
              </p>
            </Inline>
          )}
        </div>

        <Inline gap={2} wrap>
          <AcrescentarProduto<ProdutoBulkRow> jaNaLista={produtos.map((p) => p.id)} onAcrescentar={acrescentar} />
          {semCusto ? <p className="text-[12px] text-muted-foreground">{AVISO_SEM_CUSTO}</p> : (
            <Button type="button" variant="ghost" onClick={() => enviarFormulario('/products/bulk-edit?classico=1', { selected_products: produtos.map((p) => p.id).join(',') })}>
              Abrir na tela antiga
            </Button>
          )}
        </Inline>

        <form id="bulk-edit-form" onSubmit={handleSubmit} className="space-y-4">
          {produtos.map((p, i) => {
            const row = data.products[p.id] ?? linhaDe(p);
            const subs = row.category_id ? (props.subCategories[row.category_id] ?? {}) : {};
            const aliquota = aliquotaDoImposto(row.tax ?? '', props.taxAttributes);
            const impostoMudou = (row.tax ?? null) !== (p.tax ?? null);
            const mudancas = mexidos[i] ?? 0;
            return (
              <section
                key={p.id}
                aria-label={p.name}
                data-state={mudancas > 0 ? 'mexido' : undefined}
                className={`rounded-lg border bg-card p-4 ${mudancas > 0 ? 'border-primary/50' : 'border-border'}`}
              >
                <Inline gap={2} wrap className="mb-3">
                  <h2 className="min-w-0 break-words text-sm font-semibold">{p.name}</h2>
                  <span className="font-mono text-xs text-muted-foreground">{p.sku}</span>
                  {p.type === 'combo' && <Badge variant="secondary">Kit</Badge>}
                  {mudancas > 0 && <Badge className="ml-auto">{mudancas} {mudancas === 1 ? 'mudança' : 'mudanças'}</Badge>}
                </Inline>
                <Grid fit="sm" gap={3}>
                  <SelecaoOpcional id={`cat-${p.id}`} rotulo="Categoria" vazio="Sem categoria" valor={row.category_id} opcoes={comOAtual(props.categories, p.categoryId)}
                    // A subcategoria é da categoria: trocou uma, a outra sai (voltou à de antes, volta junto).
                    mudar={(v) => mudarLinha(p.id, { category_id: v || null, sub_category_id: (v || null) === p.categoryId ? p.subCategoryId : null })} />
                  <SelecaoOpcional id={`sub-${p.id}`} rotulo="Subcategoria" vazio="Sem subcategoria" valor={row.sub_category_id}
                    opcoes={row.category_id === p.categoryId ? comOAtual(subs, p.subCategoryId) : opcoesDe(subs)} mudar={(v) => mudarLinha(p.id, { sub_category_id: v || null })} />
                  <SelecaoOpcional id={`marca-${p.id}`} rotulo="Marca" vazio="Sem marca" valor={row.brand_id} opcoes={comOAtual(props.brands, p.brandId)}
                    mudar={(v) => mudarLinha(p.id, { brand_id: v || null })} />
                  <SelecaoOpcional id={`imposto-${p.id}`} rotulo="Imposto" vazio="Sem imposto" valor={row.tax} opcoes={comOAtual(props.taxes, p.tax)}
                    mudar={(v) => mudarLinha(p.id, { tax: v || null })} />
                </Grid>
                <div className="mt-3">
                  <CampoLocais data={row} definir={(_campo, v) => mudarLinha(p.id, { product_locations: v })} locais={props.businessLocations} />
                </div>
                {p.variations.map((v) => {
                  const m = row.variations[v.id] ?? {};
                  const precos = precosDaLinha(v, m, aliquota, impostoMudou);
                  return (
                    <div key={v.id} role="group" aria-label={`Preços de ${p.type === 'variable' ? v.name : p.name}`} className="mt-3 border-t border-border pt-3">
                      {p.type === 'variable' && (
                        <p className="mb-2 text-xs font-medium">{v.name} <span className="font-mono text-muted-foreground">{v.subSku}</span></p>
                      )}
                      <Grid fit="xs" gap={3} className="items-end">
                        {(semCusto ? PRECOS.filter(([campo]) => PRECOS_DE_VENDA.includes(campo)) : PRECOS).map(([campo, curto, longo]) => (
                          <Stack key={campo} gap={1}>
                            <label htmlFor={`${campo}-${v.id}`} className="text-xs text-muted-foreground">{curto}</label>
                            <NumericInputPtBR id={`${campo}-${v.id}`} aria-label={`${longo} ${v.name}`} value={precos[campo]} className="text-right tabular-nums"
                              onChange={(n) => mudarPrecos(p, v, mexerNoPreco(v, m, campo, arredondar(n), aliquota, impostoMudou))} />
                          </Stack>
                        ))}
                        {tabelas.map(([id, nome]) => {
                          const gravado = v.groupPrices[id];
                          return (
                            <Stack key={id} gap={1}>
                              <label htmlFor={`tab-${id}-${v.id}`} className="truncate text-xs text-muted-foreground" title={nome}>{nome}{gravado?.tipo === 'percentage' ? ' (%)' : ''}</label>
                              <PrecoDaTabela id={`tab-${id}-${v.id}`} rotulo={`Tabela ${nome} ${v.name}`} valor={m.group_prices?.[id] ?? (gravado ? arredondar(gravado.valor) : null)}
                                onChange={(n) => mudarPrecos(p, v, mexerNaTabela(v, m, id, n === null ? null : arredondar(n)))} />
                            </Stack>
                          );
                        })}
                      </Grid>
                    </div>
                  );
                })}
              </section>
            );
          })}
        </form>
      </Stack>
    </>
  );
}

ProdutoBulkEdit.layout = (page: ReactNode) => (
  <AppShellV2
    title="Edição em massa"
    breadcrumbItems={[{ label: 'Inventário', href: '/products' }, { label: 'Produtos', href: '/products' }, { label: 'Edição em massa' }]}
  >
    {page}
  </AppShellV2>
);

export default ProdutoBulkEdit;
