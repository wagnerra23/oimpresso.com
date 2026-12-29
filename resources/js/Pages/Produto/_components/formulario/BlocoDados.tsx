// Seção "Dados do produto" do formulário de produto (Novo e Editar), na forma do protótipo
// (produto-blade-forms.jsx, FormProduto): três colunas, com o código de barras, os locais do
// negócio, o controle de estoque, a garantia e a descrição junto da identificação.

import { useLayoutEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Textarea } from '@/Components/ui/textarea';
import { SecaoCadastro } from './SecaoCadastro';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Grid, Inline } from '@/Components/layout';
import { CampoLocais } from './BlocoLocais';
import { CampoSubcategoria, CampoSubUnidades } from './BlocoSubcampos';
import { CadastroAuxiliar } from './CadastroAuxiliar';
import { CampoColecao } from './CampoColecao';
import { CampoMidia } from './CampoMidia';
import { PreencherPelaFoto } from './PreencherPelaFoto';
import { SelecaoOpcional } from './SelecaoOpcional';
import type { Folheto } from './envioMidia';
import type { TipoAuxiliar } from './envioCadastroAuxiliar';
import { ehGtin } from '@/Lib/gtin';
import { avisoCodigoBarras, avisoDoEan, eanAoTrocarSku } from './ean';
import { skuEmUso } from './skuDuplicado';
import type { CamposProduto, DefinirCampo, ErrosProduto, ModoFormulario, OpcoesProduto } from './tipos';
import { opcoesDe } from './tipos';
import { SEM_TIPO_DO_ITEM, TIPOS_DO_ITEM } from '../tipo-do-item';

interface Props {
  modo: ModoFormulario;
  data: CamposProduto;
  definir: DefinirCampo;
  errors: ErrosProduto;
  opcoes: OpcoesProduto;
  /** UC-PEDIT-29: o produto do Editar, com a imagem e o folheto gravados. */
  midia?: { produtoId: number; imagem: string | null; folheto: Folheto | null };
  /** Editar: o produto tem saldo em algum local. */
  temSaldo?: boolean;
  /** Produto variável: cada valor da grade tem o próprio EAN, e o campo daqui não aparece. */
  variavel?: boolean;
}

export function BlocoDados({ modo, data, definir, errors, opcoes, midia, temSaldo, variavel }: Props) {
  const novo = modo === 'novo';
  const avisoEtiqueta = avisoCodigoBarras(data.sku, data.barcode_type);
  const avisoEan = avisoDoEan(data.ean);
  // UC-PCAD-25/26 · UC-PEDIT-25/26: o servidor manda as listas vazias quando a empresa não usa.
  const temSubcategoria = Object.keys(opcoes.subcategoriasPorCategoria ?? {}).length > 0;
  const temSubUnidades = Object.keys(opcoes.subUnidadesPorUnidade ?? {}).length > 0;
  // UC-PCAD-28 · UC-PEDIT-28: "Bipar" põe o cursor no campo ao lado, onde o leitor de código de barras
  // digita. O SKU e o EAN têm cada um o seu: há loja que bipa o próprio SKU, impresso na etiqueta dela.
  const skuRef = useRef<HTMLInputElement>(null);
  const eanRef = useRef<HTMLInputElement>(null);
  const skuAoAbrir = useRef(data.sku);
  const [leitorPronto, setLeitorPronto] = useState<'sku' | 'ean' | null>(null);
  const bipar = (campo: 'sku' | 'ean') => {
    const alvo = campo === 'sku' ? skuRef.current : eanRef.current;
    alvo?.focus();
    alvo?.select();
    setLeitorPronto(campo);
  };
  // UC-PCAD-34: ao sair do SKU, a mesma conferência do Blade (`/products/check_product_sku`). É só
  // aviso; quem recusa é o servidor no salvar.
  const [skuRepetido, setSkuRepetido] = useState<string | null>(null);
  const conferirSku = async (sku: string) => {
    const texto = sku.trim();
    if (texto === '') return;
    if ((await skuEmUso(texto, midia?.produtoId)) === true) setSkuRepetido(texto);
  };
  // UC-PCAD-28 · UC-PEDIT-28: "+" de unidade e de marca. O diálogo monta dentro do .cockpit para
  // herdar o tema (§5 2026-10-19).
  const [auxiliar, setAuxiliar] = useState<TipoAuxiliar | null>(null);
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null);
  useLayoutEffect(() => setCockpit(document.querySelector<HTMLElement>('.cockpit')), []);
  const criado = (tipo: TipoAuxiliar, id: number) => {
    setAuxiliar(null);
    // Recarrega só a lista que ganhou o item; o resto do formulário fica como está.
    router.reload({ only: [tipo === 'unidade' ? 'units' : 'brands'] });
    if (tipo === 'unidade') {
      definir('unit_id', id);
      if (temSubUnidades) definir('sub_unit_ids', []);
    } else {
      definir('brand_id', id);
    }
  };

  return (
    <SecaoCadastro titulo="Dados do produto">
        <Grid cols={3} gap={4}>
        <div>
          <Label htmlFor="name">{novo ? 'Nome do produto *' : 'Nome *'}</Label>
          <Input
            id="name"
            value={data.name}
            onChange={(e) => definir('name', e.target.value)}
            required
            placeholder="Nome do produto"
          />
          {errors.name && <p className="text-[12px] text-destructive mt-1">{errors.name}</p>}
        </div>
        <div>
          <Label htmlFor="sku">SKU</Label>
          <Inline gap={2}>
            <Input
              id="sku"
              ref={skuRef}
              value={data.sku}
              onChange={(e) => {
                definir('sku', e.target.value);
                setSkuRepetido(null);
              }}
              onBlur={(e) => {
                setLeitorPronto(null);
                void conferirSku(e.target.value);
                const antigo = variavel ? null : eanAoTrocarSku(skuAoAbrir.current, e.target.value, data.ean);
                if (antigo) definir('ean', antigo);
              }}
              // Bipando, o Enter do leitor não salva o produto pela metade. Digitando, segue como era.
              onKeyDown={(e) => {
                if (e.key === 'Enter' && leitorPronto === 'sku') e.preventDefault();
              }}
              aria-invalid={errors.sku || skuRepetido ? true : undefined}
              placeholder={leitorPronto === 'sku' ? 'Leitor pronto: bipe o produto' : 'Gerado automaticamente'}
              className="font-mono"
            />
            <Button
              type="button"
              variant="outline"
              size="sm"
              aria-label="Bipar o SKU"
              aria-pressed={leitorPronto === 'sku'}
              title="Ler código de barras (o leitor digita no campo)"
              onClick={() => bipar('sku')}
            >
              Bipar
            </Button>
          </Inline>
          {errors.sku ? (
            <p className="text-[12px] text-destructive mt-1">{errors.sku}</p>
          ) : (
            skuRepetido && <p className="text-[12px] text-destructive mt-1">O SKU {skuRepetido} já existe em outro produto.</p>
          )}
          {leitorPronto === 'sku' && (
            <p role="status" className="sr-only">
              Leitor pronto: bipe o produto e o código cai no SKU.
            </p>
          )}
        </div>
        {!variavel && (
          <div>
            <Label htmlFor="ean">EAN (código de barras)</Label>
            <Inline gap={2}>
              <Input
                id="ean"
                ref={eanRef}
                inputMode="numeric"
                value={data.ean ?? ''}
                onChange={(e) => definir('ean', e.target.value.trim())}
                onBlur={() => setLeitorPronto(null)}
                // O leitor manda Enter depois do código, e o Enter salvaria o produto pela metade.
                onKeyDown={(e) => {
                  if (e.key === 'Enter') e.preventDefault();
                }}
                aria-invalid={errors.ean || avisoEan ? true : undefined}
                placeholder={leitorPronto === 'ean' ? 'Leitor pronto: bipe o produto' : 'O código que vem de fábrica'}
                className="font-mono"
              />
              <Button
                type="button"
                variant="outline"
                size="sm"
                aria-label="Bipar o EAN"
                aria-pressed={leitorPronto === 'ean'}
                title="Ler código de barras (o leitor digita no campo)"
                onClick={() => bipar('ean')}
              >
                Bipar
              </Button>
            </Inline>
            {errors.ean ? (
              <p className="text-[12px] text-destructive mt-1">{errors.ean}</p>
            ) : avisoEan ? (
              <p className="text-[12px] text-warning-fg mt-1">{avisoEan}</p>
            ) : (
              !data.ean && ehGtin(data.sku) && <p className="text-[12px] text-muted-foreground mt-1">Em branco, vale o SKU, que já é um EAN.</p>
            )}
            {/* O aviso não ocupa lugar na tela: some no blur do campo, que acontece no mousedown do
                próximo clique, e uma linha que sumisse ali faria a tela subir antes do mouseup (o 1º
                clique depois de bipar se perdia, medido 2026-11-16). Posição absoluta cobria o título
                das sub-unidades e, a 768px, o rótulo Marca. Na tela o aviso fica no próprio campo
                (placeholder); aqui, só para leitor de tela. */}
            {leitorPronto === 'ean' && (
              <p role="status" className="sr-only">
                Leitor pronto: bipe o produto e o código cai no EAN.
              </p>
            )}
          </div>
        )}
        <div>
          <Label htmlFor="barcode_type">Tipo de código de barras *</Label>
          <Select value={data.barcode_type ?? ''} onValueChange={(v) => definir('barcode_type', v)}>
            <SelectTrigger id="barcode_type">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {opcoesDe(opcoes.barcodeTypes).map(([k, v]) => (
                <SelectItem key={k} value={k}>
                  {v}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          {avisoEtiqueta && (
            <p data-testid="ean-aviso" className="text-[12px] text-warning-fg mt-1">
              {avisoEtiqueta}
            </p>
          )}
        </div>
        <div>
          <Label htmlFor="unit_id">{novo ? 'Unidade *' : 'Unidade'}</Label>
          <Inline gap={2}>
            <Select
              value={String(data.unit_id ?? '')}
              onValueChange={(v) => {
                definir('unit_id', Number(v));
                // As sub-unidades são da unidade: trocar a unidade desmarca as da anterior.
                if (temSubUnidades && Number(v) !== Number(data.unit_id)) definir('sub_unit_ids', []);
              }}
            >
              <SelectTrigger id="unit_id">
                <SelectValue placeholder="Selecione" />
              </SelectTrigger>
              <SelectContent>
                {opcoesDe(opcoes.units).map(([k, v]) => (
                  <SelectItem key={k} value={k}>
                    {v}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Button
              type="button"
              variant="outline"
              size="sm"
              aria-label="Cadastrar unidade"
              title={opcoes.podeCriarUnidade ? 'Cadastrar unidade' : 'Sem permissão para cadastrar unidade'}
              disabled={!opcoes.podeCriarUnidade}
              onClick={() => setAuxiliar('unidade')}
            >
              <Plus className="h-4 w-4" />
            </Button>
          </Inline>
          {errors.unit_id && <p className="text-[12px] text-destructive mt-1">{errors.unit_id}</p>}
        </div>
        {temSubUnidades && (
          <CampoSubUnidades data={data} definir={definir} porUnidade={opcoes.subUnidadesPorUnidade ?? {}} />
        )}
        {/* UC-PCAD-42 · UC-PEDIT-40: a segunda unidade, quando a empresa a usa. */}
        {opcoes.segundaUnidade && (
          <SelecaoOpcional
            id="secondary_unit_id"
            rotulo="Segunda unidade"
            vazio="Nenhuma"
            valor={data.secondary_unit_id}
            opcoes={opcoesDe(opcoes.units)}
            mudar={(v) => definir('secondary_unit_id', v)}
          />
        )}
        <div>
          <Label htmlFor="brand_id">Marca</Label>
          <Inline gap={2}>
            <SelecaoOpcional id="brand_id" vazio="Sem marca" valor={data.brand_id} opcoes={opcoesDe(opcoes.brands)} mudar={(v) => definir('brand_id', v)} />
            <Button
              type="button"
              variant="outline"
              size="sm"
              aria-label="Cadastrar marca"
              title={opcoes.podeCriarMarca ? 'Cadastrar marca' : 'Sem permissão para cadastrar marca'}
              disabled={!opcoes.podeCriarMarca}
              onClick={() => setAuxiliar('marca')}
            >
              <Plus className="h-4 w-4" />
            </Button>
          </Inline>
        </div>
        <SelecaoOpcional
          id="category_id"
          rotulo="Categoria"
          vazio="Sem categoria"
          valor={data.category_id}
          opcoes={opcoesDe(opcoes.categories)}
          mudar={(v) => {
            definir('category_id', v);
            // A subcategoria é da categoria: trocar a categoria limpa a subcategoria.
            if (temSubcategoria && Number(v) !== Number(data.category_id)) definir('sub_category_id', '');
          }}
        />
        {/* UC-PEDIT-37: o tipo do item, só no formulário que traz o campo (o Editar). */}
        {data.tipo_item !== undefined && (
          <div>
            <Label htmlFor="tipo_item">Tipo do item</Label>
            <Select
              value={data.tipo_item === '' ? SEM_TIPO_DO_ITEM : data.tipo_item}
              onValueChange={(v) => definir('tipo_item', v === SEM_TIPO_DO_ITEM ? '' : v)}
            >
              <SelectTrigger id="tipo_item" aria-invalid={errors.tipo_item ? true : undefined}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={SEM_TIPO_DO_ITEM}>Não informado</SelectItem>
                {TIPOS_DO_ITEM.map(([v, nome]) => (
                  <SelectItem key={v} value={v}>
                    {nome}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.tipo_item && <p className="mt-1 text-[12px] text-destructive">{errors.tipo_item}</p>}
          </div>
        )}
        {temSubcategoria && (
          <CampoSubcategoria data={data} definir={definir} porCategoria={opcoes.subcategoriasPorCategoria ?? {}} />
        )}
        {opcoes.colecaoDaPeca && <CampoColecao data={data} definir={definir} errors={errors} opcoes={opcoes.colecaoDaPeca} />}
        {/* UC-PEDIT-34: no Editar também (o update() já sincroniza product_locations). */}
        {opcoes.businessLocations && (
          <CampoLocais data={data} definir={definir} locais={opcoes.businessLocations} />
        )}
        {data.enable_stock !== undefined && (
          <Inline gap={2} className="self-end pb-2">
          <Checkbox
            id="enable_stock"
            checked={data.enable_stock === 1}
            onCheckedChange={(v) => definir('enable_stock', v === true ? 1 : 0)}
          />
          <div>
            <Label htmlFor="enable_stock" className="text-[13px] font-normal">Gerenciar estoque</Label>
            <p className="text-[11px] text-muted-foreground">
              {!temSaldo || data.enable_stock === 1
                ? 'Serviços ficam sem estoque.'
                : 'Este produto tem saldo. Desligado, a venda deixa de baixar dele.'}
            </p>
          </div>
        </Inline>
        )}
        <div>
          <Label htmlFor="alert_quantity">Estoque mínimo</Label>
          <Input
            id="alert_quantity"
            type="number"
            step="any"
            value={String(data.alert_quantity ?? '')}
            onChange={(e) => definir('alert_quantity', e.target.value)}
            className="tabular-nums"
          />
        </div>
        {opcoes.warranties && Object.keys(opcoes.warranties).length > 0 && (
          <SelecaoOpcional
            id="warranty_id"
            rotulo="Garantia"
            vazio="Sem garantia"
            valor={data.warranty_id}
            opcoes={opcoesDe(opcoes.warranties)}
            mudar={(v) => definir('warranty_id', v)}
          />
        )}
        <div className="col-span-2">
          <Label htmlFor="product_description">Descrição do produto</Label>
          <Textarea
            id="product_description"
            rows={3}
            value={data.product_description ?? ''}
            onChange={(e) => definir('product_description', e.target.value)}
            placeholder="O que é, como é produzido, o que está incluso."
          />
        </div>
        <CampoMidia
          modo={novo ? 'novo' : 'editar'}
          data={data}
          definir={definir}
          produtoId={midia?.produtoId}
          imagemGravada={midia?.imagem}
          folhetoGravado={midia?.folheto}
        />
        {novo && opcoes.pecaPelaFoto && <PreencherPelaFoto data={data} definir={definir} />}
        </Grid>
        <CadastroAuxiliar tipo={auxiliar} aoFechar={() => setAuxiliar(null)} aoCriar={criado} container={cockpit} />
    </SecaoCadastro>
  );
}
