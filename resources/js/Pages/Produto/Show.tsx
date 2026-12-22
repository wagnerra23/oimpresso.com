// Ficha do produto (`/products/{id}`), PT-03 Detalhe.
// MWART (ADR 0104) + pattern reuse blueprint drawer Cowork → Page full (ADR 0149)
// Refs: RUNBOOK-produto-show.md · Show.charter.md · Show.casos.md

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ArrowLeft, Edit, History } from 'lucide-react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { ROTULO_TIPO } from './_components/formulario/tipos';
import { brl, qtdComUnidade } from './_components/lista/formato';

interface ProdutoShowResumo {
  id: number;
  name: string;
  sku: string;
  type: 'single' | 'variable' | 'combo';
  category: string | null;
  subCategory: string | null;
  brand: string | null;
  unit: string | null;
  enableStock: boolean;
  alertQuantity: string | null;
  productDescription: string | null;
  image: string | null;
}

interface RackDetail {
  location_name: string;
  rack: string | null;
  row: string | null;
  position: string | null;
  /** Nulo = produto sem controle de estoque, ou local que o usuário não pode ver. */
  current_stock: number | null;
}

interface VariationDetail {
  id: number;
  name: string;
  sku: string;
  // UC-PSHOW-01 — a chave só chega pra quem pode ver o valor. `AR-PROD-015`: o campo SOME da
  // tela (não fica read-only nem vazio), então `undefined` aqui significa "sem direito".
  defaultPurchasePrice?: number;
  defaultSellPrice?: number;
}

export interface ProdutoShowPageProps {
  product: ProdutoShowResumo;
  rackDetails?: RackDetail[];
  variations?: VariationDetail[];
  permissions: {
    update: boolean;
    delete: boolean;
    // UC-PSHOW-01 — opcionais porque o payload pode vir de uma versão do servidor que ainda não
    // as emite. Todo consumo aplica `?? false` (fail-closed): ausência nunca vira permissão.
    view_purchase_price?: boolean;
    access_default_selling_price?: boolean;
    /** `product.armazenagem` (#10765): só os locais de armazenagem. Ausente = sem permissão. */
    armazenagem?: boolean;
  };
}

const TABS = [
  { key: 'resumo', label: 'Resumo', href: '?aba=resumo' },
  { key: 'variacoes', label: 'Variações', href: '?aba=variacoes' },
  { key: 'estoque', label: 'Estoque', href: '?aba=estoque' },
];

/** A aba mora no endereço (`?aba=`): recarregar ou mandar o link abre a mesma (UC-PSHOW-11). */
function abaDoEndereco(): string {
  if (typeof window === 'undefined') return 'resumo';
  const aba = new URLSearchParams(window.location.search).get('aba');
  return TABS.some((t) => t.key === aba) ? (aba as string) : 'resumo';
}

const CARTAO = 'overflow-x-auto rounded-lg border border-border bg-card';
const TH = 'px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-muted-foreground';
const TD = 'px-4 py-2.5';

function ProdutoShow(props: ProdutoShowPageProps) {
  const { product, permissions } = props;
  const [aba, setAba] = useState(abaDoEndereco);
  const podeVerCusto = permissions.view_purchase_price ?? false;
  const podeVerPreco = permissions.access_default_selling_price ?? false;

  const trocarAba = (key: string) => {
    setAba(key);
    const url = new URL(window.location.href);
    url.searchParams.set('aba', key);
    window.history.replaceState(window.history.state, '', url);
  };

  return (
    <>
      <Head title={`${product.name} · Produto`} />
      <PageHeader
        title={product.name}
        subtitle={[product.sku, product.category, product.unit].filter(Boolean).join(' · ')}
        actions={
          <Inline gap={2} wrap>
            <Button variant="outline" size="sm" asChild>
              <Link href="/products">
                <ArrowLeft className="mr-1.5 h-4 w-4" />
                Voltar
              </Link>
            </Button>
            <Button variant="outline" size="sm" asChild>
              <Link href={`/products/stock-history/${product.id}`}>
                <History className="mr-1.5 h-4 w-4" />
                Histórico de estoque
              </Link>
            </Button>
            {permissions.update && (
              <Button size="sm" asChild>
                <Link href={`/products/${product.id}/edit`}>
                  <Edit className="mr-1.5 h-4 w-4" />
                  Editar
                </Link>
              </Button>
            )}
            {/* #10765: quem só pode mexer nos locais abre o Editar enxuto, que só tem os locais. */}
            {!permissions.update && (permissions.armazenagem ?? false) && product.enableStock && (
              <Button size="sm" asChild>
                <Link href={`/products/${product.id}/edit`}>
                  <Edit className="mr-1.5 h-4 w-4" />
                  Locais de armazenagem
                </Link>
              </Button>
            )}
          </Inline>
        }
        below={
          <div className="px-6">
            <PageHeaderTabs ghosts={TABS} activeGhostKey={aba} onGhostChange={trocarAba} group="cadastro" />
          </div>
        }
      />

      <Stack gap={4} className="max-w-6xl px-6 pb-16 pt-4">
        <Deferred data={['variations', 'rackDetails']} fallback={<Skeleton className="h-24 w-full" />}>
          <Numeros
            product={product}
            locais={props.rackDetails ?? []}
            variacoes={props.variations ?? []}
            podeVerCusto={podeVerCusto}
            podeVerPreco={podeVerPreco}
          />
        </Deferred>
        {aba === 'resumo' && <ResumoTab product={product} />}
        {aba === 'variacoes' && (
          <Deferred data="variations" fallback={<Skeleton className="h-40 w-full" />}>
            <VariacoesTab
              variations={props.variations ?? []}
              podeVerCusto={podeVerCusto}
              podeVerPreco={podeVerPreco}
            />
          </Deferred>
        )}
        {aba === 'estoque' && (
          <Deferred data="rackDetails" fallback={<Skeleton className="h-40 w-full" />}>
            <EstoqueTab locais={props.rackDetails ?? []} unidade={product.unit} />
          </Deferred>
        )}
      </Stack>
    </>
  );
}

ProdutoShow.layout = (page: ReactNode) => (
  <AppShellV2
    title="Produto"
    breadcrumbItems={[
      { label: 'Inventário', href: '/products' },
      { label: 'Produtos', href: '/products' },
      { label: 'Detalhe' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default ProdutoShow;

/* ─── Subcomponentes ─────────────────────────────────────────────────── */

/** "R$ 10,00", ou "R$ 10,00 a R$ 15,00" quando as variações têm preços diferentes. */
function faixa(valores: number[]): string {
  if (valores.length === 0) return '—';
  const [menor, maior] = [Math.min(...valores), Math.max(...valores)];
  return menor === maior ? brl(menor) : `${brl(menor)} a ${brl(maior)}`;
}

/** Soma dos saldos que o usuário pode ver; nulo quando não há saldo nenhum a somar. */
function saldoTotal(locais: RackDetail[]): number | null {
  const saldos = locais.flatMap((l) => (l.current_stock === null ? [] : [l.current_stock]));
  return saldos.length === 0 ? null : Math.round(saldos.reduce((a, b) => a + b, 0) * 10000) / 10000;
}

/** Estoque e preços no topo, em qualquer aba. Sem permissão, o cartão do preço não existe (UC-PSHOW-01). */
function Numeros({
  product,
  locais,
  variacoes,
  podeVerCusto,
  podeVerPreco,
}: {
  product: ProdutoShowResumo;
  locais: RackDetail[];
  variacoes: VariationDetail[];
  podeVerCusto: boolean;
  podeVerPreco: boolean;
}) {
  const unidade = product.unit ?? '';
  const saldo = saldoTotal(locais) ?? 0;
  const alerta = product.alertQuantity === null ? null : Number(product.alertQuantity);
  const abaixo = alerta !== null && saldo <= alerta;

  return (
    <Grid fit="sm" gap={3}>
      {product.enableStock ? (
        <KpiCard
          label="Estoque"
          value={qtdComUnidade(saldo, unidade)}
          tone={abaixo ? 'warning' : 'default'}
          description={
            alerta === null
              ? 'Sem estoque mínimo definido'
              : `${abaixo ? 'No mínimo ou abaixo: avisa em' : 'Avisa ao chegar em'} ${qtdComUnidade(alerta, unidade)}`
          }
        />
      ) : (
        <KpiCard label="Estoque" value="—" description="Este produto não controla estoque" />
      )}
      {podeVerPreco && (
        <KpiCard
          label="Preço de venda"
          value={faixa(variacoes.map((v) => v.defaultSellPrice ?? 0))}
          description="Com imposto"
        />
      )}
      {podeVerCusto && (
        <KpiCard
          label="Preço de compra"
          value={faixa(variacoes.map((v) => v.defaultPurchasePrice ?? 0))}
          description="Sem imposto"
        />
      )}
    </Grid>
  );
}

function ResumoTab({ product }: { product: ProdutoShowResumo }) {
  const campos: [string, string][] = [
    ['Nome', product.name],
    ['SKU', product.sku || '—'],
    ['Tipo', ROTULO_TIPO[product.type] ?? product.type],
    ['Unidade', product.unit ?? '—'],
    ['Categoria', product.category ?? '—'],
    ['Subcategoria', product.subCategory ?? '—'],
    ['Marca', product.brand ?? '—'],
    ['Controla estoque?', product.enableStock ? 'Sim' : 'Não'],
  ];

  return (
    <>
      <section className="rounded-lg border border-border bg-card p-6">
        <h2 className="mb-4 text-sm font-semibold text-foreground">Identificação</h2>
        <Inline gap={6} align="start" wrap>
          {product.image && (
            <img src={product.image} alt={`Foto de ${product.name}`} className="h-32 w-32 rounded-md border border-border object-cover" />
          )}
          <dl className="grid min-w-0 flex-1 grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            {campos.map(([rotulo, valor]) => (
              <div key={rotulo} className="min-w-0">
                <dt className="text-xs text-muted-foreground">{rotulo}</dt>
                <dd className="mt-0.5 break-words text-foreground">{valor}</dd>
              </div>
            ))}
          </dl>
        </Inline>
      </section>
      {product.productDescription && (
        <section className="rounded-lg border border-border bg-card p-6">
          <h2 className="mb-3 text-sm font-semibold text-foreground">Descrição</h2>
          <p className="whitespace-pre-wrap text-sm text-foreground">{product.productDescription}</p>
        </section>
      )}
    </>
  );
}

function VariacoesTab({
  variations,
  podeVerCusto,
  podeVerPreco,
}: {
  variations: VariationDetail[];
  podeVerCusto: boolean;
  podeVerPreco: boolean;
}) {
  if (variations.length === 0) {
    return (
      <div className={CARTAO}>
        <EmptyState icon="layers" title="Produto sem variações cadastradas" />
      </div>
    );
  }
  return (
    <div className={CARTAO}>
      <table className="w-full text-sm">
        <thead className="border-b border-border bg-muted/50">
          <tr>
            <th className={TH}>Variação</th>
            <th className={TH}>SKU</th>
            {/* UC-PSHOW-01 — a COLUNA some, não a célula: cabeçalho sobre células vazias
                afirmaria que existe um valor escondido ali (AR-PROD-015 = ausência).
                UC-PSHOW-05 — as duas bases são diferentes, e o cabeçalho diz qual é cada uma. */}
            {podeVerCusto && <th className={`${TH} text-right`}>Compra (sem imposto)</th>}
            {podeVerPreco && <th className={`${TH} text-right`}>Venda (com imposto)</th>}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {variations.map((v) => (
            <tr key={v.id}>
              <td className={`${TD} font-medium text-foreground`}>{v.name}</td>
              <td className={`${TD} font-mono text-xs text-muted-foreground`}>{v.sku}</td>
              {podeVerCusto && (
                <td className={`${TD} text-right tabular-nums`}>{brl(v.defaultPurchasePrice ?? 0)}</td>
              )}
              {podeVerPreco && (
                <td className={`${TD} text-right font-semibold tabular-nums`}>{brl(v.defaultSellPrice ?? 0)}</td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function EstoqueTab({ locais, unidade }: { locais: RackDetail[]; unidade: string | null }) {
  if (locais.length === 0) {
    return (
      <div className={CARTAO}>
        <EmptyState
          icon="warehouse"
          title="Nenhum saldo nem endereço cadastrado"
          description="O saldo aparece aqui depois da primeira entrada, e o endereço, ao preencher os locais de armazenagem no Editar."
        />
      </div>
    );
  }
  return (
    <div className={CARTAO}>
      <table className="w-full text-sm">
        <thead className="border-b border-border bg-muted/50">
          <tr>
            <th className={TH}>Local</th>
            <th className={TH}>Prateleira / Fileira / Posição</th>
            <th className={`${TH} text-right`}>Estoque atual</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {locais.map((l) => (
            <tr key={l.location_name}>
              <td className={`${TD} text-foreground`}>{l.location_name}</td>
              <td className={`${TD} font-mono text-xs text-muted-foreground`}>
                {[l.rack, l.row, l.position].filter(Boolean).join(' / ') || '—'}
              </td>
              <td className={`${TD} text-right tabular-nums`}>
                {l.current_stock === null ? '—' : qtdComUnidade(l.current_stock, unidade ?? '')}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
