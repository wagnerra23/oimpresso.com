// @memcofre
//   tela: /vestuario/etiquetas
//   stories: US-VEST-020 (Etiqueta TAG térmica + EAN-13 + QR Code)
//   adrs: 0093 multi-tenant · 0104 mwart · 0121 vertical Vestuario
//   spec: memory/requisitos/Vestuario/SPEC.md#US-VEST-020
//   runbook: memory/requisitos/Vestuario/RUNBOOK-etiqueta-tag.md
//   permissao: vestuario.etiqueta.view / vestuario.etiqueta.create

import { useState, type FormEvent, type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Printer, Trash2, FileText, QrCode } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

import BuscaVariacao from './_components/BuscaVariacao';
import { tamanhoECor, type VariacaoEncontrada } from './_components/variacao';
import { precoDaBusca } from '../../Sells/_components/precoDaBusca';

interface EtiquetaConfig {
  width_dots: number;
  height_dots: number;
  dpi: number;
  margin_dots: number;
  qr_enabled: boolean;
  max_etiquetas: number;
}

interface EtiquetaItem {
  id: string; // local UI id
  product_id: number;
  variation_id?: number;
  nome: string;
  tamanho: string;
  cor: string;
  colecao: string;
  preco: number;
  sku: string;
  ean13: string;
}

interface Loja {
  id: number;
  nome: string;
  tabela: number | null;
}

interface Props {
  config: EtiquetaConfig;
  /** Vazia quando nenhuma loja tem tabela própria de preço. */
  lojas?: Loja[];
}

// O preço nasce do cadastro, igual ao que a venda cobra, e a pessoa ainda pode mudar (UC-VET-26, decisão [W] de 2026-12-24).
const mm = (pontos: number, dpi: number) => Math.round((pontos / (dpi || 203)) * 25.4);
function itemDaVariacao(v: VariacaoEncontrada): EtiquetaItem {
  return {
    id: crypto.randomUUID(),
    product_id: v.product_id,
    variation_id: v.variation_id,
    nome: v.name.slice(0, 120),
    ...tamanhoECor(v),
    colecao: '',
    preco: Math.round(precoDaBusca(v) * 100) / 100,
    sku: v.sub_sku ?? '',
    ean13: '',
  };
}

function Campo({ id, rotulo, span, children }: { id: string; rotulo: string; span: string; children: ReactNode }) {
  return (
    <div className={span}>
      <Label htmlFor={id} className="text-xs">{rotulo}</Label>
      {children}
    </div>
  );
}

export default function EtiquetasIndex({ config, lojas = [] }: Props) {
  const [lojaId, setLojaId] = useState(String(lojas[0]?.id ?? ''));
  const loja = lojas.find((l) => String(l.id) === lojaId);
  const [items, setItems] = useState<EtiquetaItem[]>([]);
  const [copies, setCopies] = useState(1);
  const [submitting, setSubmitting] = useState<'zpl' | 'pdf' | null>(null);
  const [error, setError] = useState<string | null>(null);

  function addItem(v: VariacaoEncontrada) {
    setItems((prev) => (prev.some((i) => i.variation_id === v.variation_id) ? prev : [...prev, itemDaVariacao(v)]));
  }

  function removeItem(id: string) {
    setItems((prev) => prev.filter((i) => i.id !== id));
  }

  function updateItem(id: string, field: keyof EtiquetaItem, value: string | number) {
    setItems((prev) => prev.map((i) => (i.id === id ? { ...i, [field]: value } : i)));
  }

  const maxEtiquetas = config.max_etiquetas;
  const copiasValidas = Math.max(1, Math.min(100, copies));
  const totalEtiquetas = items.length * copiasValidas;
  const acimaDoTeto = totalEtiquetas > maxEtiquetas;

  function buildPayload() {
    return {
      items: items.map((i) => ({
        product_id: i.product_id,
        variation_id: i.variation_id || undefined,
        nome: i.nome || undefined,
        tamanho: i.tamanho || undefined,
        cor: i.cor || undefined,
        colecao: i.colecao || undefined,
        preco: i.preco || undefined,
        sku: i.sku || undefined,
        ean13: i.ean13 || undefined,
      })),
      copies: copiasValidas,
    };
  }

  async function submit(format: 'zpl' | 'pdf', e: FormEvent) {
    e.preventDefault();
    if (items.length === 0) {
      setError('Busque um produto antes de gerar as etiquetas.');
      return;
    }
    setSubmitting(format);
    setError(null);

    try {
      const csrfToken =
        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

      const res = await fetch(`/vestuario/etiquetas/lote/${format}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          // Com JSON a validação volta 422 com a mensagem; sem isso volta 302 e o HTML baixava como etiqueta.
          Accept: 'application/json',
        },
        body: JSON.stringify(buildPayload()),
      });

      if (!res.ok) {
        throw new Error(await mensagemDeErro(res));
      }

      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `etiquetas-${new Date().toISOString().slice(0, 10)}.${format}`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch (err) {
      const msg = err instanceof Error ? err.message : String(err);
      setError(msg);
    } finally {
      setSubmitting(null);
    }
  }

  return (
    <>
      <Head title="Etiquetas — Vestuário" />

      {/* Header canon (@/Components/PageHeader, ADR 0189/0190 · ADR 0409): migrado ao tocar a tela
          para pôr as âncoras do contrato de tela. O header antigo não aceitava `subtitle` (só
          `description`), então o subtítulo abaixo estava no código mas não aparecia; com o canon
          ele passa a renderizar. O canon não repassa atributo ao DOM: a âncora fica no <div>. */}
      <div data-contract="cabecalho">
        <PageHeader
          title="Etiquetas TAG vestuário"
          subtitle="ZPL Argox/Zebra + PDF: na impressora de etiquetas ou em folha A4"
        />
      </div>

      <div className="space-y-4 p-4">
        <Card data-contract="config">
          <CardHeader>
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Configuração atual da etiqueta
            </CardTitle>
          </CardHeader>
          <CardContent className="flex flex-wrap gap-3 text-xs">
            <Badge variant="outline">{mm(config.width_dots, config.dpi)} × {mm(config.height_dots, config.dpi)} mm ({config.width_dots} × {config.height_dots} dots)</Badge>
            <Badge variant="outline">impressora de {config.dpi} pontos por polegada</Badge>
            <Badge variant="outline">margem {mm(config.margin_dots, config.dpi)} mm</Badge>
            {config.qr_enabled ? (
              <Badge className="bg-success-soft text-success-fg">
                <QrCode className="mr-1 h-3 w-3" /> QR ativo
              </Badge>
            ) : (
              <Badge variant="secondary">sem QR</Badge>
            )}
          </CardContent>
        </Card>

        <Card data-contract="lote">
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>Lote ({items.length} {items.length === 1 ? 'item' : 'itens'})</CardTitle>
            <div className="flex items-center gap-2">
              <Label htmlFor="copies" className="text-xs">Cópias</Label>
              <Input
                id="copies"
                type="number"
                min={1}
                max={100}
                value={copies}
                onChange={(e) => setCopies(Number(e.target.value) || 1)}
                className="w-20"
              />
            </div>
          </CardHeader>
          <CardContent className="space-y-3">
            {lojas.length > 1 && (
              <div className="max-w-xs">
                <Label htmlFor="loja" className="text-xs">Preço da loja</Label>
                <Select value={lojaId} onValueChange={setLojaId} disabled={items.length > 0}>
                  <SelectTrigger id="loja"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    {lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}
                  </SelectContent>
                </Select>
                {items.length > 0 && <p className="mt-1 text-xs text-muted-foreground">Cada lote é de uma loja. Para trocar, esvazie o lote.</p>}
              </div>
            )}
            <BuscaVariacao onEscolher={addItem} tabela={loja?.tabela ?? null} />

            {items.length === 0 && (
              <p className="text-sm text-muted-foreground">Busque um produto para montar o lote.</p>
            )}

            {items.map((item) => (
              <div
                key={item.id}
                className="grid grid-cols-12 items-end gap-2 rounded-md border bg-muted/30 p-3"
              >
                <Campo id={`nome-${item.id}`} rotulo="Nome" span="col-span-3">
                  <Input id={`nome-${item.id}`} value={item.nome} onChange={(e) => updateItem(item.id, 'nome', e.target.value)} />
                </Campo>
                <Campo id={`tam-${item.id}`} rotulo="Tam" span="col-span-1">
                  <Input id={`tam-${item.id}`} value={item.tamanho} onChange={(e) => updateItem(item.id, 'tamanho', e.target.value)} />
                </Campo>
                <Campo id={`cor-${item.id}`} rotulo="Cor" span="col-span-2">
                  <Input id={`cor-${item.id}`} value={item.cor} onChange={(e) => updateItem(item.id, 'cor', e.target.value)} placeholder="Azul Marinho" />
                </Campo>
                <Campo id={`colecao-${item.id}`} rotulo="Coleção" span="col-span-2">
                  <Input id={`colecao-${item.id}`} value={item.colecao} onChange={(e) => updateItem(item.id, 'colecao', e.target.value)} placeholder="Verão 2026" />
                </Campo>
                <Campo id={`preco-${item.id}`} rotulo="Preço" span="col-span-1">
                  <Input id={`preco-${item.id}`} type="number" step="0.01" value={item.preco} onChange={(e) => updateItem(item.id, 'preco', Number(e.target.value) || 0)} />
                </Campo>
                <Campo id={`sku-${item.id}`} rotulo="SKU" span="col-span-2">
                  <Input id={`sku-${item.id}`} value={item.sku} readOnly title={item.sku} />
                </Campo>
                <div className="col-span-1 flex justify-end">
                  <Button type="button" variant="ghost" size="icon" onClick={() => removeItem(item.id)} aria-label="Remover item">
                    <Trash2 className="h-4 w-4 text-destructive" />
                  </Button>
                </div>
              </div>
            ))}

            {error && (
              <div className="rounded border border-destructive/20 bg-destructive-soft px-3 py-2 text-sm text-destructive-fg">
                {error}
              </div>
            )}

            {acimaDoTeto && (
              <div role="alert" className="rounded border border-warning/20 bg-warning-soft px-3 py-2 text-sm text-warning-fg">
                Este pedido soma {totalEtiquetas} etiquetas e o limite é {maxEtiquetas} por vez. Reduza as cópias ou divida em mais de um lote.
              </div>
            )}

            <div className="flex justify-end gap-2 pt-2 max-sm:flex-col-reverse">
              <Button
                type="button"
                variant="outline"
                onClick={(e) => submit('zpl', e)}
                disabled={submitting !== null || acimaDoTeto}
              >
                {submitting === 'zpl' ? (
                  <>Gerando…</>
                ) : (
                  <>
                    <Printer className="mr-2 h-4 w-4" />
                    Baixar ZPL para a impressora ({totalEtiquetas})
                  </>
                )}
              </Button>
              <Button
                type="button"
                onClick={(e) => submit('pdf', e)}
                disabled={submitting !== null || acimaDoTeto}
              >
                {submitting === 'pdf' ? (
                  <>Gerando PDF…</>
                ) : (
                  <>
                    <FileText className="mr-2 h-4 w-4" />
                    PDF em folha A4 ({totalEtiquetas})
                  </>
                )}
              </Button>
            </div>
          </CardContent>
        </Card>

        <p className="text-xs text-muted-foreground">
          O arquivo da impressora de etiquetas (ZPL) serve para Zebra e Argox. O PDF tem 32 etiquetas por folha A4, para impressora comum.
        </p>
      </div>
    </>
  );
}

async function mensagemDeErro(res: Response): Promise<string> {
  const dados = (await res.json().catch(() => null)) as
    | { message?: string; errors?: Record<string, string[]> }
    | null;
  return (
    Object.values(dados?.errors ?? {})[0]?.[0] ??
    dados?.message ??
    `Não foi possível gerar as etiquetas (erro ${res.status}).`
  );
}

EtiquetasIndex.layout = (page: React.ReactNode) => <AppShellV2>{page}</AppShellV2>;
