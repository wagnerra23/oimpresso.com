// O formulário de produto das telas Novo (Create.tsx) e Editar (Edit.tsx), na forma do protótipo
// (prototipo-ui/cowork/Wagner/produto-blade-forms.jsx, FormProduto): as quatro seções na ordem
// dele — Dados do produto, Configurações, Fiscal, Impostos e preços. O cabeçalho, o useForm, o envio
// e o rodapé de ações (AcoesDoCadastro) continuam em cada tela.

import '../../../../../css/cowork-produto-bundle.css';
import type { FormEvent } from 'react';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { BlocoDados } from './BlocoDados';
import { BlocoConfiguracoes } from './BlocoConfiguracoes';
import { BlocoArmazenagem } from './BlocoArmazenagem';
import type { EnderecoNoEstoque, EstadoArmazenagem, SaldoPorLocal } from './armazenagem';
import { BlocoFiscal } from './BlocoFiscal';
import type { ModoDoKit } from '../KitNaNotaField';
import { BlocoImpostosPrecos } from './BlocoImpostosPrecos';
import type { Grade } from './grade';
import type { GradeGravada, LinhaGradeEditada } from './gradeEditar';
import type { PrecoSimples } from './precos';
import type { MetodoCustoDoFormulario } from './metodoCusto';
import type { EstadoPolitica } from './politicaPreco';
import type { Folheto } from './envioMidia';
import type {
  CamposProduto,
  DefinirCampo,
  ErrosProduto,
  ModoFormulario,
  NaturezaFiscalProduto,
  OpcoesProduto,
} from './tipos';

/** Os campos que já mostram o próprio erro embaixo. O erro de qualquer outro sai no aviso do topo. */
const COM_ERRO_NO_CAMPO: readonly string[] = [
  'name', 'sku', 'ean', 'unit_id', 'tipo_item', 'kit_na_nota', 'colecao', 'estacao', 'ncm', 'cest', 'origem_mercadoria',
  'peso_liquido', 'largura_cm', 'altura_cm', 'comprimento_cm', 'politica_preco', 'margem_alvo_pct',
] satisfies (keyof ErrosProduto)[];

interface Props {
  /** O id do <form>, que os botões do rodapé referenciam. */
  id: string;
  onSubmit: (e: FormEvent<HTMLFormElement>) => void;
  modo: ModoFormulario;
  data: CamposProduto;
  definir: DefinirCampo;
  errors: ErrosProduto;
  opcoes: OpcoesProduto;
  /** Editar: o rótulo do tipo, que não muda depois de criado. */
  tipoAtual?: string;
  /** Novo: mostra a validade quando a empresa a usa. */
  mostrarValidade?: boolean;
  /** Produto simples: o preço, mostrado no card "Impostos e preços". */
  preco?: { valor: PrecoSimples; mudar: (p: PrecoSimples) => void; aliquota: number; margemMinima?: number | null };
  /** Editar: a natureza fiscal decidida pelo contador (UC-PEDIT-14). */
  naturezaFiscal?: NaturezaFiscalProduto | null;
  /** Método de custo (US-COM-024), mostrado no card "Impostos e preços". */
  metodoCusto?: { dados: MetodoCustoDoFormulario; valor: string; mudar: (v: string) => void };
  /** Locais de armazenagem (CU-PROD-20): só com o estoque controlado; sem isto o bloco não aparece. */
  armazenagem?: { valor: EstadoArmazenagem; mudar: (e: EstadoArmazenagem) => void; endereco: EnderecoNoEstoque; saldos?: SaldoPorLocal };
  /** Política de preço (CU-PROD-21), no card "Impostos e preços". */
  politica?: { valor: EstadoPolitica; mudar: (e: EstadoPolitica) => void };
  /** UC-PEDIT-29: Editar — a imagem e o folheto gravados, trocados na hora. */
  midia?: { produtoId: number; imagem: string | null; folheto: Folheto | null };
  /** UC-PCAD-32: Novo, produto variável — a grade, no card "Impostos e preços". */
  grade?: { valor: Grade; mudar: (g: Grade) => void; aliquota: number; margemPadrao: number; erro?: string };
  /** UC-PEDIT-32: Editar, produto variável — as variações gravadas, no card "Impostos e preços". */
  gradeGravada?: { gravada: GradeGravada; linhas: LinhaGradeEditada[]; mudar: (l: LinhaGradeEditada[]) => void; aliquota: number };
  /** Editar: o produto tem saldo em algum local, o que muda o aviso de "Gerenciar estoque". */
  temSaldo?: boolean;
  /** Editar, composto: os itens e o preço ficam no formulário antigo. */
  composto?: boolean;
  /** Editar, composto: como a empresa manda o kit na nota (UC-PEDIT-44). */
  kitNaNotaDaEmpresa?: ModoDoKit | null;
}

export function ProdutoFormulario({
  id,
  onSubmit,
  modo,
  data,
  definir,
  errors,
  opcoes,
  tipoAtual,
  mostrarValidade,
  preco,
  naturezaFiscal,
  metodoCusto,
  armazenagem,
  politica,
  midia,
  grade,
  gradeGravada,
  temSaldo,
  composto,
  kitNaNotaDaEmpresa,
}: Props) {
  // UC-PCAD-35 · UC-PEDIT-38: recusa do servidor sem campo próprio na tela (imposto, local, marca…).
  // O erro da grade só tem lugar no Novo, na própria grade.
  const semLugar = Object.entries(errors as Record<string, string | undefined>)
    .filter(([campo, texto]) => texto && !COM_ERRO_NO_CAMPO.includes(campo) && !(campo === 'product_variation' && grade))
    .map(([, texto]) => texto);

  return (
    <form
      id={id}
      onSubmit={onSubmit}
      // Forma do protótipo (produto-blade.css .pb-fld), só dentro deste formulário: rótulo 10,5 px · 700 ·
      // maiúsculas, caixa com canto 6 px e recuo 9 px. O `!` vence as regras .cw-label/.cw-input do
      // DS, que ficam fora de @layer. Rótulo ao lado de caixa de marcar e de opção (.font-normal) fica
      // em letras normais, como no protótipo. Sem .css novo (MANUAL-CSS-JS: arquivo novo exige ADR).
      className="space-y-6 [&_.cw-label:not(.font-normal)]:!text-[10.5px] [&_.cw-label:not(.font-normal)]:!font-[700] [&_.cw-label:not(.font-normal)]:!uppercase [&_.cw-label:not(.font-normal)]:!tracking-[0.06em] [&_.cw-input]:!rounded-[6px] [&_.cw-input]:!px-[9px]"
    >
      {semLugar.length > 0 && (
        <Alert variant="destructive">
          <AlertDescription>
            {[...new Set(semLugar)].map((texto) => (
              <p key={texto}>{texto}</p>
            ))}
          </AlertDescription>
        </Alert>
      )}
      <BlocoDados modo={modo} data={data} definir={definir} errors={errors} opcoes={opcoes} midia={midia} temSaldo={temSaldo} variavel={data.type === 'variable' || gradeGravada !== undefined} />
      <BlocoConfiguracoes
        modo={modo}
        data={data}
        definir={definir}
        errors={errors}
        mostrarValidade={mostrarValidade}
        opcoes={opcoes}
        campos={opcoes.camposDaEmpresa}
        armazenagem={
          armazenagem && opcoes.businessLocations ? (
            <BlocoArmazenagem
              valor={armazenagem.valor}
              mudar={armazenagem.mudar}
              locais={opcoes.businessLocations}
              endereco={armazenagem.endereco}
              saldos={armazenagem.saldos}
            />
          ) : undefined
        }
      />
      <BlocoFiscal data={data} definir={definir} errors={errors} naturezaFiscal={naturezaFiscal} kitNaNotaDaEmpresa={kitNaNotaDaEmpresa} />
      <BlocoImpostosPrecos
        modo={modo}
        data={data}
        definir={definir}
        opcoes={opcoes}
        tipoAtual={tipoAtual}
        preco={preco}
        grade={grade}
        gradeGravada={gradeGravada}
        composto={composto}
        metodoCusto={metodoCusto}
        politica={
          politica
            ? {
                ...politica,
                erros: { politica: errors.politica_preco, margem: errors.margem_alvo_pct },
              }
            : undefined
        }
      />
    </form>
  );
}
