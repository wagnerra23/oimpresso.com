// Wave 2 B4 Produto · F3 FRONTEND — Pages/Produto/SellingPrices.tsx
// MWART (ADR 0104) · Constituição UI v2 (ADR UI-0013) · Refs: RUNBOOK-produto-selling-prices.md · SellingPrices.charter.md
// Agent W2-C · 2026-05-15 · upgrade DS 2026-05-31
// 2026-11-30 [M]: forma do protótipo do Felipe (prototipo-ui/cowork/Felipe/produto-blade-forms.jsx,
// função Precos): cabeçalho do módulo Produtos como a lista, cartão "Preços por grupo de venda", ajuda
// em cima, SKU embaixo do nome da variação, valor em cima do tipo e o rodapé de ações do Novo produto.
// A gravação (group_prices) não mudou: é a mesma matriz, o mesmo POST.

import AppShellV2 from '@/Layouts/AppShellV2';
import '../../../css/cowork-produto-bundle.css';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { ReactNode, FormEvent, KeyboardEvent } from 'react';
import { ArrowLeft, Banknote, FileSpreadsheet, Package, Plus } from 'lucide-react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { AcoesDoCadastro } from '@/Pages/Produto/_components/formulario/AcoesDoCadastro';
import { tipoDeEnvio } from '@/Pages/Produto/_components/formulario/envio';
import type { TipoDeEnvio } from '@/Pages/Produto/_components/formulario/envio';

interface VariationLite {
  id: number;
  name: string;
  subSku: string;
  defaultSellPrice: number;
}

interface PriceGroup {
  id: number;
  name: string;
  description: string | null;
}

type PriceType = 'fixed' | 'percentage';

interface VariationPriceCell {
  price: number;
  price_type: PriceType;
}

type VariationPricesMap = Record<number, Record<number, VariationPriceCell>>;

export interface ProdutoSellingPricesPageProps {
  product: {
    id: number;
    name: string;
    sku: string;
    type: 'single' | 'variable' | 'combo';
    /** O produto controla estoque: sem isso o "Salvar e adicionar estoque inicial" fica desligado, como no Blade. */
    enableStock?: boolean;
  };
  variations: VariationLite[];
  priceGroups: PriceGroup[];
  variationPrices: VariationPricesMap;
  permissions: {
    save: boolean;
  };
  /** Linha de contexto do cabeçalho do módulo, como na lista de produtos. */
  contexto?: {
    empresa?: string;
    papel?: string | null;
  };
}

const FORM_ID = 'selling-prices-form';

const fmtBRL = (n: number): string =>
  n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function ProdutoSellingPrices(props: ProdutoSellingPricesPageProps) {
  const { product, variations, priceGroups } = props;
  const variavel = product.type === 'variable';

  // Estado inicial: matrix priceGroup × variation
  const initialPrices: VariationPricesMap = {};
  for (const pg of priceGroups) {
    const row: Record<number, VariationPriceCell> = {};
    for (const v of variations) {
      const existing = props.variationPrices[v.id]?.[pg.id];
      row[v.id] = existing ?? { price: 0, price_type: 'fixed' };
    }
    initialPrices[pg.id] = row;
  }

  const { data, setData, post, transform, processing, errors, isDirty } = useForm<{
    product_id: number;
    group_prices: VariationPricesMap;
  }>({
    product_id: product.id,
    group_prices: initialPrices,
  });

  // Erros do servidor chegam por chave dotada (ex.: "group_prices.3.12.price").
  // O contrato TS de useForm tipa errors só com chaves do form, então lemos por
  // string via cast controlado (Inertia injeta as chaves de validação em runtime).
  const cellErrors = errors as unknown as Record<string, string>;

  const updateCell = (
    pgId: number,
    vId: number,
    field: keyof VariationPriceCell,
    value: number | PriceType,
  ) => {
    const groupRow = data.group_prices[pgId] ?? {};
    const prevCell = groupRow[vId] ?? { price: 0, price_type: 'fixed' as PriceType };
    const nextGroupPrices: VariationPricesMap = {
      ...data.group_prices,
      [pgId]: {
        ...groupRow,
        [vId]: { ...prevCell, [field]: value },
      },
    };
    setData('group_prices', nextGroupPrices);
  };

  const navigateCell = (
    e: KeyboardEvent<HTMLInputElement>,
    rowIdx: number,
    colIdx: number,
  ) => {
    const lastRow = variations.length - 1;
    const lastCol = priceGroups.length - 1;
    let nextRow = rowIdx;
    let nextCol = colIdx;
    switch (e.key) {
      case 'ArrowDown':
      case 'Enter':
        nextRow = Math.min(rowIdx + 1, lastRow);
        break;
      case 'ArrowUp':
        nextRow = Math.max(rowIdx - 1, 0);
        break;
      case 'ArrowRight':
        if (e.currentTarget.selectionStart !== e.currentTarget.value.length) return;
        if (colIdx < lastCol) nextCol = colIdx + 1;
        else if (rowIdx < lastRow) {
          nextRow = rowIdx + 1;
          nextCol = 0;
        }
        break;
      case 'ArrowLeft':
        if (e.currentTarget.selectionStart !== 0) return;
        if (colIdx > 0) nextCol = colIdx - 1;
        else if (rowIdx > 0) {
          nextRow = rowIdx - 1;
          nextCol = lastCol;
        }
        break;
      default:
        return;
    }
    if (nextRow === rowIdx && nextCol === colIdx) return;
    e.preventDefault();
    const next = document.querySelector<HTMLInputElement>(
      `input[data-row="${nextRow}"][data-col="${nextCol}"]`,
    );
    next?.focus();
    next?.select();
  };

  // O botão que enviou decide o destino depois de salvar (UC-PTAB-05): o mesmo `submit_type` dos
  // botões do add-selling-prices.blade.php, que o saveSellingPrices() já trata. Sem submit_type o
  // servidor volta para a lista, como o "Salvar" do Blade. Sem alteração não envia (como antes):
  // enviar a matriz intacta gravaria a linha de preço 0 em cada célula (dívida US-PROD-027).
  const doSave = (tipo?: TipoDeEnvio) => {
    if (processing || !isDirty) return;
    transform((d) => (tipo ? { ...d, submit_type: tipo } : d));
    post('/products/save-selling-prices', {
      preserveScroll: true,
      onSuccess: () => toast.success('Tabelas de preço salvas'),
      onError: () => toast.error('Verifique os preços destacados'),
    });
  };

  const handleSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    doSave(tipoDeEnvio(e));
  };

  // Atalho Cmd/Ctrl+S salva (sem submit_type: volta para a lista, como o Salvar)
  useEffect(() => {
    const onKeyDown = (e: globalThis.KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        if (props.permissions.save) doSave();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isDirty, processing, props.permissions.save, data]);

  const contextoLinha = [
    props.contexto?.empresa,
    `${priceGroups.length} ${priceGroups.length === 1 ? 'grupo de preço' : 'grupos de preço'}`,
    props.contexto?.papel ? `papel: ${props.contexto.papel}` : null,
  ]
    .filter(Boolean)
    .join(' · ');

  return (
    <>
      <Head title={`Preços por grupo · ${product.name}`} />

      <div className="pb-root" data-screen-label="Produto · Preços por grupo de venda">
        <PageHeader
          leading={<Package size={18} aria-hidden />}
          title="Produtos"
          suffix=" · Preços por grupo de venda"
          subtitle={<span className="font-mono text-[11px] tracking-[.02em]">{contextoLinha}</span>}
          actions={
            <Inline wrap align="center" gap={2}>
              <Button variant="outline" size="sm" asChild>
                <Link href="/products">
                  <ArrowLeft size={13} aria-hidden /> Voltar à lista
                </Link>
              </Button>
              <Button variant="outline" size="sm" asChild>
                <a href="/products/download-excel">
                  <FileSpreadsheet size={13} aria-hidden /> Baixar Excel
                </a>
              </Button>
              {props.permissions.save && (
                <Button size="sm" asChild>
                  <Link href="/products/create">
                    <Plus size={13} aria-hidden /> Novo produto
                  </Link>
                </Button>
              )}
            </Inline>
          }
        />

        <div className="pb-body">
          {priceGroups.length === 0 ? (
            <section className="pb-widget">
              <div className="pb-widget-b">
                <p className="pb-help">
                  Nenhum grupo de preço cadastrado. Cadastre primeiro em Inventário › Grupos de preço.
                </p>
              </div>
            </section>
          ) : variations.length === 0 ? (
            <section className="pb-widget">
              <div className="pb-widget-b">
                <p className="pb-help">Produto sem variações cadastradas. Cadastre variações antes.</p>
              </div>
            </section>
          ) : (
            <form id={FORM_ID} onSubmit={handleSubmit}>
              <section className="pb-widget" data-contract="produto-precos">
                <h3>
                  <Banknote size={13} aria-hidden /> Preços por grupo de venda{' '}
                  <span className="n">
                    {product.name} ({product.sku})
                  </span>
                </h3>
                <div className="pb-widget-b">
                  <p className="pb-help" style={{ marginBottom: 10 }}>
                    Valor <b>fixo</b> em reais ou <b>percentual</b> sobre o preço de venda padrão. Vazio
                    ou zero = o grupo usa o preço padrão.
                  </p>
                  <table className="pb-tbl pb-precos">
                    <thead>
                      <tr>
                        {variavel && <th>Variação</th>}
                        <th className="r">Preço de venda padrão (com imposto)</th>
                        {priceGroups.map((pg) => (
                          <th key={pg.id} className="r" title={pg.description ?? undefined}>
                            {pg.name}
                          </th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {variations.map((v, rowIdx) => (
                        <tr key={v.id}>
                          {variavel && (
                            <td>
                              {v.name}
                              <small>{v.subSku}</small>
                            </td>
                          )}
                          <td className="r">{fmtBRL(v.defaultSellPrice)}</td>
                          {priceGroups.map((pg, colIdx) => {
                            const cell = data.group_prices[pg.id]?.[v.id] ?? {
                              price: 0,
                              price_type: 'fixed' as PriceType,
                            };
                            const cellError =
                              cellErrors[`group_prices.${pg.id}.${v.id}.price`] ??
                              cellErrors[`group_prices.${pg.id}.${v.id}.price_type`];
                            return (
                              <td key={pg.id}>
                                <Stack gap={1}>
                                  <Input
                                    type="number"
                                    step="0.01"
                                    inputMode="decimal"
                                    data-row={rowIdx}
                                    data-col={colIdx}
                                    value={cell.price}
                                    onChange={(e) =>
                                      updateCell(pg.id, v.id, 'price', Number(e.target.value))
                                    }
                                    onKeyDown={(e) => navigateCell(e, rowIdx, colIdx)}
                                    aria-invalid={cellError ? true : undefined}
                                    className={`cell num${cellError ? ' border-destructive' : ''}`}
                                    aria-label={`Preço ${pg.name} para variação ${v.name}`}
                                  />
                                  <Select
                                    value={cell.price_type}
                                    onValueChange={(val) =>
                                      updateCell(pg.id, v.id, 'price_type', val as PriceType)
                                    }
                                  >
                                    {/* 26px e 12px como o select.cell do protótipo. Em `style` e não em classe:
                                        o SelectTrigger aplica .cw-input (cowork-fields.css, fora de @layer, 30px ·
                                        12.5px), que vence qualquer utilitária do Tailwind. Medido em produção em
                                        2026-11-30: com h-[26px]/text-[12px] o seletor saía 30px · 12.5px. */}
                                    <SelectTrigger
                                      className="w-full min-w-[124px]"
                                      style={{ height: 26, fontSize: 12, paddingLeft: 6, paddingRight: 6 }}
                                      aria-label={`Tipo do preço ${pg.name} para variação ${v.name}`}
                                    >
                                      <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                      <SelectItem value="fixed">Fixo</SelectItem>
                                      <SelectItem value="percentage">Percentual</SelectItem>
                                    </SelectContent>
                                  </Select>
                                  {cellError && (
                                    <p className="text-[11px] text-destructive">{cellError}</p>
                                  )}
                                </Stack>
                              </td>
                            );
                          })}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>
              {props.permissions.save && (
                <AcoesDoCadastro
                  form={FORM_ID}
                  modo="novo"
                  cancelarHref="/products"
                  desabilitado={processing || !isDirty}
                  podeEstoqueInicial
                  controlaEstoque={product.enableStock !== false}
                />
              )}
            </form>
          )}
        </div>
      </div>
    </>
  );
}

ProdutoSellingPrices.layout = (page: ReactNode) => (
  <AppShellV2
    title="Preços por grupo"
    breadcrumbItems={[
      { label: 'Inventário', href: '/products' },
      { label: 'Produtos', href: '/products' },
      { label: 'Preços por grupo' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default ProdutoSellingPrices;
