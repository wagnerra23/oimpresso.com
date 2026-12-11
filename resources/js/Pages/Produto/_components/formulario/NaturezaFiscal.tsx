// Natureza fiscal do produto no Editar (UC-PEDIT-14 · CU-PROD-19).
//
// Quem decide se o produto é mercadoria (ICMS, nota de mercadoria) ou serviço (ISS, nota de
// serviço) é o contador, na tela de Tributação. O cadastro só mostra a decisão e leva até lá.
// Sem decisão, o produto é mercadoria (é o que a emissão faz) e a tela diz que é o padrão.
import type { NaturezaFiscalProduto } from './tipos';

type Natureza = 'servico' | 'mercadoria' | 'pendente';

const TEXTOS: Record<Natureza, { titulo: string; detalhe: string }> = {
  servico: {
    titulo: 'Serviço',
    detalhe: 'A nota deste produto é de serviço e não leva NCM.',
  },
  mercadoria: {
    titulo: 'Mercadoria',
    detalhe: 'A nota deste produto é de mercadoria e precisa do NCM.',
  },
  pendente: {
    titulo: 'A decidir pelo contador',
    detalhe: 'O contador ainda não decidiu se este produto é mercadoria ou serviço.',
  },
};

export function NaturezaFiscal({ natureza }: { natureza: NaturezaFiscalProduto }) {
  // Valor fora das três naturezas conhecidas é mostrado como "a decidir".
  const chave: Natureza =
    natureza.natureza === 'servico' || natureza.natureza === 'mercadoria' ? natureza.natureza : 'pendente';
  // UC-PEDIT-14 (decisão [W] 2026-11-25): sem decisão do contador vale o padrão, mercadoria.
  const texto =
    natureza.padrao && chave === 'mercadoria'
      ? {
          titulo: 'Mercadoria · padrão',
          detalhe: 'O contador ainda não decidiu. Até ele decidir, a nota deste produto é de mercadoria e precisa do NCM.',
        }
      : TEXTOS[chave];

  return (
    // Quadro `.pb-natureza` do protótipo (produto-blade-forms.jsx, bloco Fiscal): faixa `--bg-2`, rótulo em caixa alta.
    <div className="col-span-2 pb-natureza" data-testid="natureza-fiscal">
      <span className="pb-natureza-l">Natureza fiscal</span>
      <b>
        {texto.titulo}
        {natureza.natureza === 'servico' && natureza.codigoServico && (
          <span className="font-normal text-muted-foreground"> · item {natureza.codigoServico} da LC 116</span>
        )}
      </b>
      <p className="m-0 text-[12px] text-[var(--text-dim)]">
        {texto.detalhe} Quem decide é o contador, na Tributação.
        {natureza.link && (
          <>
            {' '}
            <a href={natureza.link} className="underline">
              Ver na Tributação
            </a>
          </>
        )}
      </p>
    </div>
  );
}
