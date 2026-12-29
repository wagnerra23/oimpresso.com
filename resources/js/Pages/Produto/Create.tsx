// Wave 2 B4 Produto · F3 FRONTEND — Pages/Produto/Create.tsx
// MWART canônico (ADR 0104) + screen-pattern reuse blueprint produto-cockpit (ADR 0149)
// Refs: RUNBOOK-produto-create.md · Create.charter.md
// Agent W2-C paralelo · 2026-05-15
// 2026-10-16: as seções do formulário mudaram para _components/formulario/, compartilhadas com
// Edit.tsx. Esta tela segue dona do cabeçalho, do useForm e do envio.
// 2026-11-04: as seções e o rodapé de ações seguem a forma do protótipo (produto-blade-forms.jsx).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode, FormEvent } from 'react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { ProdutoFormulario } from './_components/formulario/ProdutoFormulario';
import { AcoesDoCadastro } from './_components/formulario/AcoesDoCadastro';
import { quantidadeParaEnvio, tipoDeEnvio } from './_components/formulario/envio';
import { camposDaColecao, camposPersonalizadosGravados, definidorDe, opcoesDe, tipoSemEditor } from './_components/formulario/tipos';
import type { CampoDaEmpresa, ColecaoDaPeca, NumeroCampoPersonalizado, OptionMap, OptionStringMap, SubUnidade } from './_components/formulario/tipos';
import { aliquotaDoImposto, camposDePreco, precoDaCopia } from './_components/formulario/precos';
import type { PrecoSimples } from './_components/formulario/precos';
import { ncmDoCadastro } from './_components/formulario/ncm';
import { cestDoCadastro } from './_components/formulario/cest';
import { camposDoMetodoCusto, valorInicialDoMetodo } from './_components/formulario/metodoCusto';
import type { MetodoCustoDoFormulario } from './_components/formulario/metodoCusto';
import { armazenagemInicial, camposDaArmazenagem } from './_components/formulario/armazenagem';
import type { EnderecoNoEstoque } from './_components/formulario/armazenagem';
import { camposDaPolitica, politicaInicial } from './_components/formulario/politicaPreco';
import { apagarRascunho, gravarRascunho, lerRascunho, semArquivos, useAvisoAoSair } from './_components/formulario/rascunho';
import { camposDaGrade, erroDaGrade, fotosDaGrade, gradeDaCopia, gradeSemArquivos } from './_components/formulario/grade';
import type { GradeCruzada, GradeDoOriginal, ModeloVariacao } from './_components/formulario/grade';

function localUnico(locais: OptionMap): number[] {
  const ids = opcoesDe(locais).map(([id]) => Number(id));
  return ids.length === 1 ? ids : [];
}

interface ProdutoDuplicate {
  id: number;
  name: string;
  brand_id: number | null;
  unit_id: number | null;
  category_id: number | null;
  sub_category_id: number | null;
  tax: number | null;
  tax_type: 'inclusive' | 'exclusive' | null;
  origem_mercadoria?: number;
  ncm?: string | null;
  cest?: string | null;
  peso_liquido?: number | string | null;
  largura_cm?: number | string | null;
  altura_cm?: number | string | null;
  comprimento_cm?: number | string | null;
  barcode_type: string | null;
  sku: string;
  alert_quantity: number | null;
  weight: number | null;
  product_description: string | null;
  /** UC-PCAD-41: os preços sem imposto do simples duplicado; null nos outros tipos. */
  preco?: PrecoSimples | null;
  type: 'single' | 'variable' | 'combo';
  sub_unit_ids?: number[];
  enable_sr_no?: number;
  /** UC-PCAD-42: o resto do que a cópia do Blade leva. */
  enable_stock?: number;
  not_for_selling?: number;
  secondary_unit_id?: number | null;
  preparation_time_in_minutes?: number | null;
  woocommerce_disable_sync?: number;
  expiry_period?: number | null;
  expiry_period_type?: string | null;
  campos_personalizados?: Partial<Record<NumeroCampoPersonalizado, string | null>>;
  /** UC-PCAD-40: a grade do variável duplicado; null nos outros tipos. */
  grade?: GradeDoOriginal | null;
}

export interface ProdutoCreatePageProps {
  categories: OptionMap;
  brands: OptionMap;
  units: OptionMap;
  taxes: OptionMap;
  taxAttributes: Record<number, Record<string, unknown>>;
  barcodeTypes: OptionStringMap;
  barcodeDefault: string;
  defaultProfitPercent: number;
  businessLocations: OptionMap;
  duplicateProduct: ProdutoDuplicate | null;
  subCategories: OptionMap;
  rackDetails: Array<Record<string, unknown>> | null;
  sellingPriceGroupCount: number;
  productTypes: OptionStringMap;
  warranties: OptionMap;
  commonSettings: Record<string, unknown>;
  enableExpiry: boolean;
  /** `add_expiry` (validade lançada na compra) ou `add_manufacturing` (calculada pela fabricação). */
  expiryType?: string;
  enableLot: boolean;
  enableRacks: boolean;
  /** CU-PROD-20: quais partes do endereço no estoque a empresa usa. */
  enderecoNoEstoque?: EnderecoNoEstoque;
  /** Método de custo (US-COM-024): null quando o módulo Compras não está no pacote. */
  metodoCusto?: MetodoCustoDoFormulario | null;
  /** Margem mínima da empresa em % (UC-FLX-35): null quando a regra está desligada. */
  margemMinima?: number | null;
  /** `product.opening_stock`: mostra "Salvar e adicionar estoque inicial", como o Blade. */
  podeEstoqueInicial?: boolean;
  /** UC-PCAD-24: os campos personalizados com o nome que a empresa deu. */
  camposDaEmpresa?: CampoDaEmpresa[];
  /** UC-PCAD-25: categoria => {subcategoria => nome}; vazio sem subcategoria na empresa. */
  subcategoriasPorCategoria?: Record<string, Record<string, string>>;
  /** UC-PCAD-26: unidade => sub-unidades; vazio sem sub-unidades na empresa. */
  subUnidadesPorUnidade?: Record<string, SubUnidade[]>;
  /** UC-PCAD-32: modelos de variação da empresa, com os valores. */
  modelosVariacao?: ModeloVariacao[];
  /** UC-PCAD-42: os campos que dependem da empresa ou de um módulo, nas condições do Blade. */
  segundaUnidade?: boolean;
  imagemObrigatoria?: boolean;
  lojaVirtual?: boolean;
  modelosDeAparelho?: OptionMap | null;
  /** A unidade que a empresa escolheu como padrão. */
  unidadePadrao?: number | null;
  /** UC-VLOJ-160: coleção e estação; ausente quando a empresa não usa. */
  colecaoDaPeca?: ColecaoDaPeca;
  /** UC-VLOJ-170: gerador de grade cor × tamanho; ausente quando a empresa não usa. */
  gradeCruzada?: GradeCruzada;
  /** UC-VLOJ-457: a IA sugere nome, categoria e descrição pela foto; ausente quando a empresa não usa. */
  pecaPelaFoto?: boolean;
  /** UC-PCAD-30: a chave do rascunho no navegador, por empresa e usuário (o servidor manda). */
  rascunho?: string;
}

function ProdutoCreate(props: ProdutoCreatePageProps) {
  const dup = props.duplicateProduct;
  // UC-PCAD-12 — a validade como no Blade (product/create.blade.php): período em meses por padrão;
  // com a validade lançada na compra (`add_expiry`) o campo fica escondido e vai como 12 meses.
  const validadeNaCompra = props.enableExpiry && props.expiryType === 'add_expiry';

  // Preço do produto simples (precos.ts). Só os valores sem imposto; os "com imposto" saem da
  // alíquota do imposto escolhido, no envio e na tela.
  // UC-PCAD-41: a cópia de um simples começa com os preços do original.
  const [preco, setPreco] = useState(() => precoDaCopia(dup?.preco, Number(props.defaultProfitPercent)));
  const [metodoCusto, setMetodoCusto] = useState(() => valorInicialDoMetodo(props.metodoCusto));
  // UC-PCAD-32: grade do produto variável (grade.ts). O erro local some quando a grade muda.
  // UC-PCAD-40: a cópia de um variável começa com a grade do original.
  const [grade, setGrade] = useState(() => gradeDaCopia(dup?.grade, Number(props.defaultProfitPercent)));
  const [erroGrade, setErroGrade] = useState<string | null>(null);
  const mudarGrade = (g: typeof grade) => {
    setGrade(g);
    setErroGrade(null);
  };

  const { data, setData, post, transform, processing, errors, setError } = useForm({
    name: dup?.name ?? '',
    // UC-PCAD-38: a cópia começa com o SKU em branco, como no Blade, e o servidor gera outro. Com o
    // SKU do original o salvar era recusado por SKU repetido (UC-PCAD-34).
    sku: '',
    // UC-PCAD-44: o EAN também não vem na cópia: é o do outro produto.
    ean: '',
    type: (dup?.type ?? 'single') as 'single' | 'variable' | 'combo',
    unit_id: dup?.unit_id ?? (props.unidadePadrao && props.units[props.unidadePadrao] ? props.unidadePadrao : ''),
    brand_id: dup?.brand_id ?? '',
    category_id: dup?.category_id ?? '',
    sub_category_id: dup?.sub_category_id ?? '',
    tax: dup?.tax ?? '',
    tax_type: (dup?.tax_type ?? 'exclusive') as 'inclusive' | 'exclusive',
    origem_mercadoria: dup?.origem_mercadoria ?? 0,
    // UC-PCAD-13: o NCM só com dígitos; o '0' que o banco grava para "sem NCM" vira vazio.
    ncm: ncmDoCadastro(dup?.ncm),
    // UC-PCAD-15: o CEST só com dígitos.
    cest: cestDoCadastro(dup?.cest),
    barcode_type: dup?.barcode_type ?? props.barcodeDefault,
    enable_stock: dup?.enable_stock ?? 1,
    not_for_selling: dup?.not_for_selling ?? 0,
    alert_quantity: dup?.alert_quantity ?? '',
    weight: dup?.weight ?? '',
    // UC-PCAD-16: peso líquido e dimensões, opcionais.
    peso_liquido: dup?.peso_liquido ?? '',
    largura_cm: dup?.largura_cm ?? '',
    altura_cm: dup?.altura_cm ?? '',
    comprimento_cm: dup?.comprimento_cm ?? '',
    product_description: dup?.product_description ?? '',
    sub_unit_ids: (dup?.sub_unit_ids ?? []) as number[],
    // Um local só: já vem marcado, como no Blade (`$default_location`). Mais de um: quem cadastra escolhe.
    product_locations: localUnico(props.businessLocations),
    warranty_id: '' as number | '',
    expiry_period: dup?.expiry_period != null ? String(dup.expiry_period) : validadeNaCompra ? '12' : '',
    expiry_period_type: dup?.expiry_period_type || 'months',
    secondary_unit_id: (dup?.secondary_unit_id ?? '') as number | string,
    preparation_time_in_minutes: (dup?.preparation_time_in_minutes ?? '') as number | string,
    woocommerce_disable_sync: dup?.woocommerce_disable_sync ?? 0,
    repair_model_id: '' as number | string,
    enable_sr_no: dup?.enable_sr_no ? 1 : 0,
    // UC-PCAD-29: imagem e folheto escolhidos. Com arquivo, o envio vira multipart sozinho.
    image: null as File | null,
    product_brochure: null as File | null,
    // UC-PCAD-24: os 20 campos personalizados; a tela mostra os que a empresa nomeou.
    ...camposPersonalizadosGravados(dup?.campos_personalizados),
    // UC-VLOJ-160: só existem com a chave `colecao` da empresa ligada.
    ...camposDaColecao(props.colecaoDaPeca),
  });

  // CU-PROD-20: locais de armazenagem. Começa no local único (ou no primeiro), que é o padrão;
  // duplicar traz os locais e o endereço do produto original.
  const [armazenagem, setArmazenagem] = useState(() =>
    armazenagemInicial(props.rackDetails as never, {
      salvo: false,
      localInicial: Number(opcoesDe(props.businessLocations)[0]?.[0] ?? 0) || null,
    }),
  );
  // CU-PROD-21: produto novo começa com Preço fixo (US-PROD-030, padrão do protótipo).
  const [politica, setPolitica] = useState(() => politicaInicial());
  const endereco: EnderecoNoEstoque = props.enderecoNoEstoque ?? { prateleira: props.enableRacks, fileira: false, posicao: false };

  // UC-PCAD-30: rascunho automático e aviso ao sair. O retrato junta tudo que a pessoa preenche;
  // diferente do retrato inicial, a tela tem alterações não salvas.
  const chaveRascunho = dup ? undefined : props.rascunho;
  const enviando = useRef(false);
  const retrato = JSON.stringify({
    form: semArquivos(data as unknown as Record<string, unknown>),
    preco,
    politica,
    armazenagem,
    metodoCusto,
    grade: gradeSemArquivos(grade),
    arquivos: [data.image?.name ?? null, data.product_brochure?.name ?? null, fotosDaGrade(grade)],
  });
  const inicial = useRef<{ retrato: string; form: Record<string, unknown>; preco: typeof preco; politica: typeof politica; armazenagem: typeof armazenagem; metodoCusto: typeof metodoCusto; grade: typeof grade } | null>(null);
  if (inicial.current === null) inicial.current = { retrato, form: { ...data }, preco, politica, armazenagem, metodoCusto, grade };
  const sujo = retrato !== inicial.current.retrato;
  const aviso = useAvisoAoSair(sujo);
  const [salvoAs, setSalvoAs] = useState<string | null>(null);
  const [recuperado, setRecuperado] = useState<string | null>(null);
  const restaurar = (r: { form: Record<string, unknown>; preco?: unknown; politica?: unknown; armazenagem?: unknown; metodoCusto?: unknown; grade?: unknown }) => {
    for (const [k, v] of Object.entries(r.form)) setData(k as never, v as never);
    if (r.preco !== undefined) setPreco(r.preco as typeof preco);
    if (r.politica !== undefined) setPolitica(r.politica as typeof politica);
    if (r.armazenagem !== undefined) setArmazenagem(r.armazenagem as typeof armazenagem);
    if (r.metodoCusto !== undefined) setMetodoCusto(r.metodoCusto as typeof metodoCusto);
    if (r.grade !== undefined) setGrade(r.grade as typeof grade);
  };
  useEffect(() => {
    const r = lerRascunho(chaveRascunho);
    if (!r) return;
    restaurar(r);
    setRecuperado(String(r.form.name ?? '').trim() || 'produto sem nome');
    // Só na abertura da tela.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  useEffect(() => {
    if (!sujo) return;
    const t = window.setTimeout(() => {
      if (enviando.current) return;
      const hora = gravarRascunho(chaveRascunho, { form: semArquivos(data as unknown as Record<string, unknown>), preco, politica, armazenagem, metodoCusto, grade: gradeSemArquivos(grade) });
      if (hora) setSalvoAs(hora);
    }, 800);
    return () => window.clearTimeout(t);
    // O retrato já resume tudo que muda.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [retrato]);
  const descartarRascunho = () => {
    apagarRascunho(chaveRascunho);
    if (inicial.current) restaurar(inicial.current);
    setRecuperado(null);
    setSalvoAs(null);
  };

  const handleSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    // Composto sairia sem itens (tipos.ts tipoSemEditor): não salva.
    if (tipoSemEditor(data.type)) return;
    // UC-PCAD-32: variável sem modelo ou sem valor não vai ao servidor.
    const faltaNaGrade = data.type === 'variable' ? erroDaGrade(grade) : null;
    if (faltaNaGrade) {
      setErroGrade(faltaNaGrade);
      return;
    }
    // UC-PCAD-42: a empresa que exige imagem no cadastro, como o `required` do Blade.
    if (props.imagemObrigatoria && !data.image) {
      setError('image', 'Escolha a imagem do produto. A empresa exige imagem no cadastro.');
      return;
    }
    // O botão do rodapé diz a tela seguinte (submit_type, o mesmo do Blade); sem ele, volta à lista.
    const envio = tipoDeEnvio(e);
    // O simples manda os cinco campos de preço; o variável manda a grade, com os cinco de cada valor.
    transform((d) => {
      const aliquota = aliquotaDoImposto(d.tax, props.taxAttributes);
      const modelo = (props.modelosVariacao ?? []).find((m) => m.id === grade.modeloId);
      const comPreco =
        d.type === 'single'
          ? { ...d, ...camposDePreco(preco, aliquota) }
          : d.type === 'variable'
            ? { ...d, ...camposDaGrade(grade, modelo, aliquota) }
            : d;
      const comMetodo = {
        ...comPreco,
        ...camposDoMetodoCusto(props.metodoCusto, metodoCusto),
        ...(d.enable_stock === 1 ? camposDaArmazenagem(armazenagem) : {}),
        ...camposDaPolitica(politica),
        alert_quantity: quantidadeParaEnvio(d.alert_quantity),
        // O gancho do módulo Reparos só grava o modelo do aparelho com esta chave, como no Blade.
        ...(d.repair_model_id ? { has_module_data: 1 } : {}),
      };
      return envio ? { ...comMetodo, submit_type: envio } : comMetodo;
    });
    aviso.liberar();
    // O rascunho sai antes do envio: "Salvar e adicionar estoque inicial" vai para outra tela sem avisar que gravou, e a peça
    // já cadastrada voltava como rascunho. Se o servidor recusar, ele volta.
    enviando.current = true;
    const guardado = lerRascunho(chaveRascunho);
    apagarRascunho(chaveRascunho);
    // Caiu a internet, a sessão ou o servidor: também não gravou, e o digitado volta a ficar guardado.
    const naoGravou = () => {
      enviando.current = false;
      if (guardado) gravarRascunho(chaveRascunho, guardado);
      aviso.travar();
    };
    post('/products', {
      onError: naoGravou,
      onCancel: naoGravou,
      onNetworkError: naoGravou,
      onHttpException: naoGravou,
      onSuccess: (page) => {
        if (page?.component?.startsWith('Site/Login')) naoGravou();
      },
    });
  };

  return (
    <>
      <Head title="Novo produto · Catálogo" />

      {/* Sem fundo próprio: a tela fica por cima do fundo do shell (.cockpit, var(--bg)), que já segue
          o tema. Até 2026-11-05 ela fixava bg-stone-50 e, no tema escuro, a página ficava clara com os
          cartões escuros. */}
      <div className="min-h-screen text-foreground">
        <header className="sticky top-0 z-30 bg-page-cream/85 backdrop-blur border-b border-border">
          <div className="px-6 pt-4 pb-3 flex items-center justify-between">
            <div>
              <div className="flex items-center gap-1.5 text-[12px] text-muted-foreground">
                <span>Inventário</span>
                <span className="text-muted-foreground">›</span>
                <Link href="/products" className="hover:underline">
                  Produtos
                </Link>
                <span className="text-muted-foreground">›</span>
                <span className="text-foreground font-medium">Novo</span>
              </div>
              <h1 className="mt-1 text-[24px] font-semibold tracking-tight">Novo produto</h1>
            </div>
            <Button variant="outline" asChild>
              <Link href="/products">
                <ArrowLeft className="w-4 h-4 mr-1.5" />
                Voltar à lista
              </Link>
            </Button>
          </div>
        </header>

        <div className="pb-16 px-6 mt-4">
          {recuperado && (
            <div role="status" className="mb-3 rounded-md border border-border bg-muted px-3 py-2 text-[13px]">
              Rascunho recuperado: você parou em “{recuperado}”.{' '}
              <button type="button" className="underline" onClick={descartarRascunho}>
                Descartar rascunho
              </button>
            </div>
          )}
          {salvoAs && <p className="mb-2 text-[12px] text-muted-foreground">Rascunho salvo automaticamente às {salvoAs}</p>}
          <ProdutoFormulario
            id="produto-create-form"
            onSubmit={handleSubmit}
            modo="novo"
            data={data}
            definir={definidorDe(setData)}
            errors={errors}
            opcoes={props}
            mostrarValidade={props.enableExpiry && !validadeNaCompra}
            preco={
              data.type === 'single'
                ? { valor: preco, mudar: setPreco, aliquota: aliquotaDoImposto(data.tax, props.taxAttributes), margemMinima: props.margemMinima ?? null }
                : undefined
            }
            metodoCusto={
              props.metodoCusto ? { dados: props.metodoCusto, valor: metodoCusto, mudar: setMetodoCusto } : undefined
            }
            armazenagem={data.enable_stock === 1 ? { valor: armazenagem, mudar: setArmazenagem, endereco } : undefined}
            grade={
              data.type === 'variable'
                ? {
                    valor: grade,
                    mudar: mudarGrade,
                    aliquota: aliquotaDoImposto(data.tax, props.taxAttributes),
                    margemPadrao: Number(props.defaultProfitPercent),
                    erro: erroGrade ?? (errors as Record<string, string | undefined>).product_variation,
                  }
                : undefined
            }
            politica={{ valor: politica, mudar: setPolitica }}
          />
          <AcoesDoCadastro
            form="produto-create-form"
            modo="novo"
            cancelarHref="/products"
            desabilitado={processing || tipoSemEditor(data.type)}
            comGruposDePreco={props.sellingPriceGroupCount > 0}
            podeEstoqueInicial={props.podeEstoqueInicial}
            controlaEstoque={data.enable_stock === 1}
          />
        </div>
      </div>
    </>
  );
}

ProdutoCreate.layout = (page: ReactNode) => (
  <AppShellV2
    title="Novo produto"
    breadcrumbItems={[
      { label: 'Inventário', href: '/products' },
      { label: 'Produtos', href: '/products' },
      { label: 'Novo' },
    ]}
  >
    {page}
  </AppShellV2>
);

export default ProdutoCreate;
