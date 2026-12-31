// Wave 2 B4 Produto · F3 FRONTEND — Pages/Produto/Edit.tsx
// MWART (ADR 0104) + screen-pattern reuse Create.tsx (ADR 0149)
// Refs: RUNBOOK-produto-edit.md · Edit.charter.md
// Agent W2-C · 2026-05-15
// 2026-10-16: as seções do formulário mudaram para _components/formulario/, compartilhadas com
// Create.tsx. Esta tela segue dona do cabeçalho, do useForm e do envio.

import AppShellV2 from '@/Layouts/AppShellV2';
import { gravarPorCima } from '@/Lib/mesma-versao';
import { Deferred, Head, Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ReactNode, FormEvent } from 'react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { ProdutoFormulario } from './_components/formulario/ProdutoFormulario';
import { AcoesDoCadastro } from './_components/formulario/AcoesDoCadastro';
import { BlocoProducao } from './_components/formulario/BlocoProducao';
import { EditarSoArmazenagem } from './_components/EditarSoArmazenagem';
import type { ProdutoSoArmazenagem } from './_components/EditarSoArmazenagem';
import type { ProducaoDoProduto } from './_components/formulario/BlocoProducao';
import { quantidadeParaEnvio, soOQueMudou, tipoDeEnvio } from './_components/formulario/envio';
import { camposDaColecao, camposPersonalizadosGravados, definidorDe } from './_components/formulario/tipos';
import { ncmDoCadastro } from './_components/formulario/ncm';
import { cestDoCadastro } from './_components/formulario/cest';
import { camposDoMetodoCusto, valorInicialDoMetodo } from './_components/formulario/metodoCusto';
import type { MetodoCustoDoFormulario } from './_components/formulario/metodoCusto';
import { armazenagemInicial, camposDaArmazenagem, comLocaisDoEstoque } from './_components/formulario/armazenagem';
import type { EnderecoNoEstoque, SaldoPorLocal } from './_components/formulario/armazenagem';
import { camposDaPolitica, politicaInicial } from './_components/formulario/politicaPreco';
import { semArquivos, useAvisoAoSair } from './_components/formulario/rascunho';
import { descricaoParaEnvio, textoDaDescricao } from './_components/formulario/descricao';
import { aliquotaDoImposto, camposDoPrecoEditado, precoRecebido } from './_components/formulario/precos';
import type { PrecoRecebido, PrecoSimples } from './_components/formulario/precos';
import { camposDaGradeEditada, gradeEditadaInicial } from './_components/formulario/gradeEditar';
import type { GradeGravada } from './_components/formulario/gradeEditar';
import type { Folheto } from './_components/formulario/envioMidia';
import { textoDaOrigem, type TipoDeOrigem } from './_components/tipo-do-item';
import type {
  NaturezaFiscalProduto,
  NumeroCampoPersonalizado,
  OptionMap,
  OptionStringMap,
  CampoDaEmpresa,
  ColecaoDaPeca,
  SubUnidade,
} from './_components/formulario/tipos';


interface ProdutoEditModel {
  id: number;
  name: string;
  sku: string;
  /** UC-PEDIT-45: o EAN do simples e do composto; o do variável vem em cada linha da grade. */
  ean?: string | null;
  type: 'single' | 'variable' | 'combo';
  brandId: number | null;
  unitId: number | null;
  /** As sub-unidades ligadas (o model faz o cast da coluna JSON para lista). */
  subUnitIds: Array<number | string> | null;
  /** UC-PEDIT-27: IMEI / nº de série. */
  enableSrNo?: boolean;
  categoryId: number | null;
  subCategoryId: number | null;
  tax: number | null;
  taxType: 'inclusive' | 'exclusive';
  /** Origem da mercadoria, tabela A da NF-e (0–8). */
  origemMercadoria?: number;
  /** UC-PEDIT-37: o tipo do item (null = não informado) e como o tipo veio do Delphi (só leitura). */
  tipoItem?: string | null;
  tipoOrigem?: TipoDeOrigem | null;
  /** UC-PEDIT-44: como o kit sai na nota (null = como a empresa) e o que a empresa escolheu (null = não é composto). */
  kitNaNota?: string | null;
  kitNaNotaDaEmpresa?: 'kit' | 'pecas' | null;
  ncm?: string | null;
  cest?: string | null;
  pesoLiquido?: number | string | null;
  larguraCm?: number | string | null;
  alturaCm?: number | string | null;
  comprimentoCm?: number | string | null;
  /** UC-PEDIT-14: natureza fiscal decidida pelo contador; null = sem decisão registrada. */
  naturezaFiscal?: NaturezaFiscalProduto | null;
  barcodeType: string;
  enableStock: boolean;
  /** UC-PEDIT-36 (AR-PROD-004): data e hora da última alteração (dd/mm/aaaa hh:mm), só leitura. */
  ultimaAlteracao?: string | null;
  /** CU-PROD-20: o local padrão de armazenagem (null = sem padrão). */
  localPadraoId?: number | null;
  /** CU-PROD-21: a política de preço gravada (`fixo` · `acompanha` · `margem`) e a margem alvo. */
  politicaPreco?: string | null;
  margemAlvoPct?: number | null;
  alertQuantity: number | string | null;
  /** UC-PEDIT-40: só vão no envio quando a pessoa mexe. */
  notForSelling?: boolean;
  secondaryUnitId?: number | null;
  preparationTime?: number | null;
  woocommerceDisableSync?: boolean;
  repairModelId?: number | null;
  weight: number | null;
  productDescription: string | null;
  productLocations: number[];
  image: string | null;
  /** UC-PEDIT-29: o folheto gravado. */
  folheto?: Folheto | null;
  warrantyId: number | null;
  /** O valor gravado dos 20 campos personalizados (1 → 20). */
  camposPersonalizados: Partial<Record<NumeroCampoPersonalizado, string | null>>;
  expiryPeriod: number | null;
  /** `months` · `days` · null (não aplicável). */
  expiryPeriodType: string | null;
  /** UC-PEDIT-16: preço gravado do produto simples (sem imposto). Variável e composto: null. */
  precoSimples?: (PrecoRecebido & { variacaoId: number }) | null;
  /** UC-PEDIT-32: as variações gravadas do produto variável. Simples e composto: null. */
  gradeVariavel?: GradeGravada | null;
}

export interface ProdutoEditPageProps {
  /** Impressão do cadastro que abriu, para avisar quando outra pessoa mudou no meio. */
  versao?: string;
  product: ProdutoEditModel;
  categories: OptionMap;
  brands: OptionMap;
  units: OptionMap;
  subUnits: OptionMap;
  taxes: OptionMap;
  taxAttributes: Record<number, Record<string, unknown>>;
  barcodeTypes: OptionStringMap;
  subCategories: OptionMap;
  businessLocations: OptionMap;
  rackDetails: Array<Record<string, unknown>> | null;
  productTypes: OptionStringMap;
  warranties: OptionMap;
  permissions: {
    opening_stock: boolean;
    delete: boolean;
  };
  /** UC-PEDIT-35: quantos grupos de preço a empresa tem; com algum, aparece "Salvar e adicionar preços por grupo". */
  sellingPriceGroupCount?: number;
  /** Método de custo (US-COM-024): null quando o módulo Compras não está no pacote. */
  metodoCusto?: MetodoCustoDoFormulario | null;
  /** Margem mínima da empresa em % (UC-FLX-35): null quando a regra está desligada. */
  margemMinima?: number | null;
  /** CU-PROD-22: card "Produção" (deferido). Null sem o módulo Produção, em composição e em serviço. */
  producao?: ProducaoDoProduto | null;
  /** CU-PROD-20: quais partes do endereço no estoque a empresa usa. */
  enderecoNoEstoque?: EnderecoNoEstoque;
  /** CU-PROD-20: o saldo do produto em cada local (coluna "Em estoque", só leitura). */
  saldoPorLocal?: SaldoPorLocal;
  /**
   * UC-PEDIT-23: a pessoa tem `product.armazenagem` sem `product.update`. O servidor manda só o que
   * o bloco de locais precisa, e a tela mostra só ele.
   */
  somenteArmazenagem?: boolean;
  /** UC-PEDIT-24: os campos personalizados com o nome que a empresa deu. */
  camposDaEmpresa?: CampoDaEmpresa[];
  /** UC-PEDIT-25: categoria => {subcategoria => nome}; vazio sem subcategoria na empresa. */
  subcategoriasPorCategoria?: Record<string, Record<string, string>>;
  /** UC-PEDIT-26: unidade => sub-unidades; vazio sem sub-unidades na empresa. */
  subUnidadesPorUnidade?: Record<string, SubUnidade[]>;
  /** UC-PEDIT-40: os campos que dependem da empresa ou de um módulo, nas condições do Blade. */
  segundaUnidade?: boolean;
  lojaVirtual?: boolean;
  modelosDeAparelho?: OptionMap | null;
  enableExpiry?: boolean;
  expiryType?: string;
  /** UC-VLOJ-160: coleção e estação; ausente quando a empresa não usa. */
  colecaoDaPeca?: ColecaoDaPeca;
}

/** O que o `update()` preserva quando não vem: só vai no envio se a pessoa mexeu (UC-PEDIT-40). */
const SO_SE_MUDAR = [
  'enable_stock', 'not_for_selling', 'secondary_unit_id', 'preparation_time_in_minutes', 'woocommerce_disable_sync', 'repair_model_id',
] as const;

function ProdutoEdit(props: ProdutoEditPageProps) {
  if (props.somenteArmazenagem) {
    return (
      <EditarSoArmazenagem
        product={props.product as unknown as ProdutoSoArmazenagem}
        rackDetails={props.rackDetails}
        businessLocations={props.businessLocations}
        enderecoNoEstoque={props.enderecoNoEstoque}
        saldoPorLocal={props.saldoPorLocal}
      />
    );
  }
  return <EditarCompleto {...props} />;
}

function EditarCompleto(props: ProdutoEditPageProps) {
  const p = props.product;
  // UC-PEDIT-11: o NCM gravado, só dígitos. Só vai no envio se a pessoa mexeu nele: um NCM antigo
  // fora do formato não pode impedir a edição de outro campo.
  const ncmGravado = ncmDoCadastro(p.ncm);
  const tipoItemGravado = p.tipoItem ?? '';
  const kitNaNotaGravado = p.kitNaNota ?? '';
  // UC-PEDIT-12: o CEST segue a mesma regra do NCM.
  const cestGravado = cestDoCadastro(p.cest);
  const eanGravado = p.ean ?? '';
  // UC-PEDIT-33: a descrição gravada pela tela antiga vem com HTML (editor rico). A caixa mostra o
  // texto; sem mexer, o envio devolve a gravada igual.
  const descricaoInicial = textoDaDescricao(p.productDescription);
  // UC-PEDIT-16: o preço do produto simples. Só vai no envio se a pessoa mexeu: devolver o gravado
  // arredondado a 2 casas reescreveria custo/venda de 4 casas sem ninguém pedir (REGRA MESTRE de valor).
  const precoGravado = p.precoSimples ? { variacaoId: p.precoSimples.variacaoId, ...precoRecebido(p.precoSimples) } : null;
  const impostoGravado = p.tax ?? '';
  const [preco, setPreco] = useState<PrecoSimples | null>(() =>
    p.precoSimples ? precoRecebido(p.precoSimples) : null,
  );
  // UC-PEDIT-32: a grade do variável. Só as linhas mexidas vão no envio (a mesma regra do preço acima).
  const gradeGravada = p.gradeVariavel ?? null;
  const [gradeLinhas, setGradeLinhas] = useState(() => (gradeGravada ? gradeEditadaInicial(gradeGravada) : null));
  const [metodoCusto, setMetodoCusto] = useState(() => valorInicialDoMetodo(props.metodoCusto));
  // CU-PROD-20: os locais de armazenagem gravados e o padrão. Só com o estoque controlado.
  // UC-PEDIT-34: mais os locais com saldo e sem endereço, para o bloco mostrar onde o produto está.
  const [armazenagem, setArmazenagem] = useState(() =>
    comLocaisDoEstoque(
      armazenagemInicial(props.rackDetails as never, { salvo: true, padrao: p.localPadraoId ?? null }),
      props.saldoPorLocal ?? {},
    ),
  );
  // CU-PROD-21: a política de preço gravada. Só vai no envio quando muda.
  const [politicaGravada] = useState(() => politicaInicial({ politica: p.politicaPreco, margemAlvoPct: p.margemAlvoPct }));
  const [politica, setPolitica] = useState(politicaGravada);
  const [opcionaisGravados] = useState(() => ({
    enable_stock: p.enableStock ? 1 : 0,
    not_for_selling: p.notForSelling ? 1 : 0,
    secondary_unit_id: (p.secondaryUnitId ?? '') as number | string,
    preparation_time_in_minutes: (p.preparationTime ?? '') as number | string,
    woocommerce_disable_sync: p.woocommerceDisableSync ? 1 : 0,
    repair_model_id: (p.repairModelId ?? '') as number | string,
  }));
  const endereco: EnderecoNoEstoque = props.enderecoNoEstoque ?? { prateleira: false, fileira: false, posicao: false };
  const { data, setData, put, transform, processing, errors } = useForm({
    name: p.name,
    sku: p.sku,
    ean: eanGravado,
    brand_id: p.brandId ?? '',
    unit_id: p.unitId ?? '',
    category_id: p.categoryId ?? '',
    sub_category_id: p.subCategoryId ?? '',
    // UC-PEDIT-26: as sub-unidades gravadas voltam no envio. Sem elas o update() gravava nulo
    // (`sub_unit_ids` ausente → null) e salvar pelo Editar React desligava as sub-unidades.
    sub_unit_ids: (p.subUnitIds ?? []).map(Number),
    // UC-PEDIT-27: o IMEI / nº de série gravado.
    enable_sr_no: p.enableSrNo ? 1 : 0,
    tax: p.tax ?? '',
    tax_type: p.taxType,
    origem_mercadoria: p.origemMercadoria ?? 0,
    tipo_item: tipoItemGravado,
    ...(p.kitNaNotaDaEmpresa ? { kit_na_nota: kitNaNotaGravado } : {}),
    ncm: ncmGravado,
    cest: cestGravado,
    barcode_type: p.barcodeType,
    alert_quantity: p.alertQuantity ?? '',
    weight: p.weight ?? '',
    // UC-PEDIT-13: peso líquido e dimensões gravados; vazio no envio volta a nulo.
    peso_liquido: p.pesoLiquido ?? '',
    largura_cm: p.larguraCm ?? '',
    altura_cm: p.alturaCm ?? '',
    comprimento_cm: p.comprimentoCm ?? '',
    product_description: descricaoInicial,
    product_locations: p.productLocations,
    warranty_id: p.warrantyId ?? '',
    // UC-PEDIT-10: o update() apaga o campo personalizado que não vem no envio e, com a empresa
    // usando validade, zera a validade que não vem. A tela devolve o valor gravado de todos.
    ...camposPersonalizadosGravados(p.camposPersonalizados),
    expiry_period: p.expiryPeriod != null ? String(p.expiryPeriod) : '',
    expiry_period_type: p.expiryPeriodType ?? '',
    ...opcionaisGravados,
    // UC-VLOJ-160: só existem com a chave `colecao` da empresa ligada.
    ...camposDaColecao(props.colecaoDaPeca),
  });

  // UC-PEDIT-30: aviso ao sair com alterações não salvas (o Editar não guarda rascunho).
  const retrato = JSON.stringify({ form: semArquivos(data as unknown as Record<string, unknown>), preco, gradeLinhas, politica, armazenagem, metodoCusto });
  const retratoInicial = useRef<string | null>(null);
  if (retratoInicial.current === null) retratoInicial.current = retrato;
  const aviso = useAvisoAoSair(retrato !== retratoInicial.current);

  const handleSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    // O botão do rodapé diz a tela seguinte (submit_type, o mesmo do Blade); sem ele, volta à lista.
    const envio = tipoDeEnvio(e);
    const preparar = (porCima: boolean) => transform((d) => {
      const { ncm, cest, tipo_item, kit_na_nota, ean, ...todos } = d;
      const resto = Object.fromEntries(Object.entries(todos).filter(([campo]) => !(SO_SE_MUDAR as readonly string[]).includes(campo)));
      const mudados = soOQueMudou(d, opcionaisGravados, SO_SE_MUDAR);
      return {
        ...resto,
        ...mudados,
        // O gancho do módulo Reparos só grava o modelo do aparelho com esta chave, como no Blade.
        ...('repair_model_id' in mudados ? { has_module_data: 1 } : {}),
        alert_quantity: quantidadeParaEnvio(d.alert_quantity),
        product_description: descricaoParaEnvio(p.productDescription, descricaoInicial, String(d.product_description ?? '')),
        ...(envio ? { submit_type: envio } : {}),
        ...(ncm !== ncmGravado ? { ncm } : {}),
        ...(cest !== cestGravado ? { cest } : {}),
        // UC-PEDIT-45: só vai quando a pessoa mexeu no EAN.
        ...(ean !== eanGravado ? { ean } : {}),
        // UC-PEDIT-37: só vai quando a pessoa mudou o tipo do item.
        ...(tipo_item !== tipoItemGravado ? { tipo_item } : {}),
        // UC-PEDIT-44: idem.
        ...(kit_na_nota !== undefined && kit_na_nota !== kitNaNotaGravado ? { kit_na_nota } : {}),
        ...camposDoPrecoEditado(precoGravado, preco, aliquotaDoImposto(d.tax, props.taxAttributes), String(d.tax) !== String(impostoGravado)),
        ...camposDaGradeEditada(gradeGravada, gradeLinhas, aliquotaDoImposto(d.tax, props.taxAttributes), String(d.tax) !== String(impostoGravado)),
        ...camposDoMetodoCusto(props.metodoCusto, metodoCusto),
        ...(p.enableStock && d.enable_stock === 1 ? camposDaArmazenagem(armazenagem) : {}),
        ...camposDaPolitica(politica, politicaGravada),
        ...(props.versao ? { _versao: props.versao } : {}),
        ...(porCima ? { _por_cima: 1 } : {}),
      };
    });
    const gravar = () => { aviso.liberar(); put(`/products/${p.id}`, { onError: (erros) => { aviso.travar(); if (gravarPorCima(erros)) { preparar(true); gravar(); } } }); };
    preparar(false);
    gravar();
  };

  return (
    <>
      <Head title={`Editar · ${p.name}`} />

      {/* Sem fundo próprio: a tela fica por cima do fundo do shell (.cockpit, var(--bg)), que já segue
          o tema. Até 2026-11-05 ela fixava bg-stone-50 e, no tema escuro, a página ficava clara com os
          cartões escuros. */}
      <div className="min-h-screen text-foreground">
        <header className="sticky top-0 z-30 bg-page-cream/85 backdrop-blur border-b border-border">
          <div className="px-6 pt-4 pb-3 flex items-center justify-between">
            <div className="min-w-0">
              <div className="flex items-center gap-1.5 text-[12px] text-muted-foreground">
                <Link href="/products" className="hover:underline">
                  Produtos
                </Link>
                <span className="text-muted-foreground">›</span>
                <span className="text-foreground font-medium">Editar</span>
              </div>
              <h1 className="mt-1 text-[24px] font-semibold tracking-tight truncate">
                Editar · {p.name}
              </h1>
              <div className="mt-1 flex flex-wrap items-baseline gap-x-2 text-[12px] text-muted-foreground">
                <span className="font-mono">{p.sku}</span>
                {/* UC-PEDIT-36 (AR-PROD-004, paridade Delphi): só leitura, vem do updated_at. */}
                {p.ultimaAlteracao ? (
                  <span data-testid="produto-ultima-alteracao">
                    {p.sku ? '· ' : ''}Última alteração {p.ultimaAlteracao}
                  </span>
                ) : null}
                {/* UC-PEDIT-37: só leitura, só quando o produto veio do Delphi. */}
                {textoDaOrigem(p.tipoOrigem) ? (
                  <span data-testid="produto-tipo-origem">· Veio do Delphi como {textoDaOrigem(p.tipoOrigem)}</span>
                ) : null}
              </div>
            </div>
            <Button variant="outline" asChild className="shrink-0">
              <Link href="/products">
                <ArrowLeft className="w-4 h-4 mr-1.5" />
                Voltar à lista
              </Link>
            </Button>
          </div>
        </header>

        <div className="pb-16 px-6 mt-4">
          <ProdutoFormulario
            id="produto-edit-form"
            onSubmit={handleSubmit}
            modo="editar"
            data={data}
            definir={definidorDe(setData)}
            errors={errors}
            opcoes={props}
            tipoAtual={props.productTypes[p.type] ?? p.type}
            naturezaFiscal={p.naturezaFiscal ?? null}
            mostrarValidade={props.enableExpiry && props.expiryType !== 'add_expiry' && data.enable_stock === 1}
            temSaldo={Object.values(props.saldoPorLocal ?? {}).some((s) => Math.abs(Number(s)) > 0.00001)}
            composto={p.type === 'combo'}
            kitNaNotaDaEmpresa={p.kitNaNotaDaEmpresa ?? null}
            preco={preco ? { valor: preco, mudar: setPreco, aliquota: aliquotaDoImposto(data.tax, props.taxAttributes), margemMinima: props.margemMinima ?? null } : undefined}
            gradeGravada={
              gradeGravada && gradeLinhas
                ? { gravada: gradeGravada, linhas: gradeLinhas, mudar: setGradeLinhas, aliquota: aliquotaDoImposto(data.tax, props.taxAttributes) }
                : undefined
            }
            metodoCusto={
              props.metodoCusto ? { dados: props.metodoCusto, valor: metodoCusto, mudar: setMetodoCusto } : undefined
            }
            armazenagem={
              p.enableStock && data.enable_stock === 1 ? { valor: armazenagem, mudar: setArmazenagem, endereco, saldos: props.saldoPorLocal ?? {} } : undefined
            }
            politica={{ valor: politica, mudar: setPolitica }}
            midia={{ produtoId: p.id, imagem: p.image, folheto: p.folheto ?? null }}
          />
          {/* CU-PROD-22: só leitura, fora do <form>. A prop é deferida: o card aparece quando ela chega,
              sem esqueleto (é o último antes do rodapé). Null sem o módulo Produção, em composição e
              em serviço. */}
          <Deferred data="producao" fallback={null}>
            <ProducaoDoEditar producao={props.producao} />
          </Deferred>
          {/* UC-PEDIT-35: os dois "Salvar e adicionar …" nas mesmas condições do edit.blade.php. */}
          <AcoesDoCadastro
            form="produto-edit-form"
            modo="editar"
            cancelarHref={`/products/${p.id}`}
            desabilitado={processing}
            comGruposDePreco={(props.sellingPriceGroupCount ?? 0) > 0}
            podeEstoqueInicial={props.permissions.opening_stock}
            controlaEstoque={data.enable_stock === 1}
          />
        </div>
      </div>
    </>
  );
}

function ProducaoDoEditar({ producao }: { producao?: ProducaoDoProduto | null }) {
  return producao ? (
    <div className="mt-6">
      <BlocoProducao producao={producao} />
    </div>
  ) : null;
}

ProdutoEdit.layout = (page: ReactNode) => (
  <AppShellV2
    title="Editar produto"
    breadcrumbItems={[
      { label: 'Inventário', href: '/products' },
      { label: 'Produtos', href: '/products' },
      { label: 'Editar' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default ProdutoEdit;
