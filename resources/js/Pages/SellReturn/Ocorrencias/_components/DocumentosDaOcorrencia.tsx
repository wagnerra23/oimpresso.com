// Onda 4 · o que a combinação de resoluções gera (protótipo Devolução V3.2, `composicao`/`docCard`):
// três cartões — NF-e de devolução, OS de retrabalho e Nota de Crédito — e a frase da ordem de
// emissão. Só mostra; quem decide e emite é o servidor (DevolucaoVendaController@concluir).

import type { ReactNode } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Selo } from '../../_components/secao';

export interface LinhaDoDocumento {
  rotulo: string;
  valor: string;
}

function CartaoDocumento({ titulo, sub, linhas, rodape, vazio, selo }: { titulo: string; sub: string; linhas: LinhaDoDocumento[]; rodape: ReactNode; vazio: string; selo: string }) {
  const gera = linhas.length > 0;
  return (
    <div className="min-w-0 rounded-md border border-[var(--border)] p-3" data-contract="documento" data-gera={gera ? 'sim' : 'nao'}>
      <Inline justify="between" gap={2}>
        <strong className="text-[13px]">{titulo}</strong>
        <Selo tom={gera ? 'info' : 'primary'}>{gera ? selo : 'não gera'}</Selo>
      </Inline>
      <span className="block text-xs text-muted-foreground">{sub}</span>
      {gera ? (
        <>
          <ul className="mt-2 space-y-0.5 text-xs">
            {linhas.map((l, i) => (
              <Inline asChild key={`${l.rotulo}-${i}`} justify="between" align="start" gap={2}>
                <li>
                  <span className="min-w-0 break-words">{l.rotulo}</span>
                  <b className="whitespace-nowrap font-mono">{l.valor}</b>
                </li>
              </Inline>
            ))}
          </ul>
          <Stack gap={1} className="mt-2 border-t border-[var(--border-2)] pt-2 text-xs text-muted-foreground">{rodape}</Stack>
        </>
      ) : (
        <p className="mt-2 text-xs text-muted-foreground">{vazio}</p>
      )}
    </div>
  );
}

export function DocumentosDaOcorrencia({
  devolver,
  refazer,
  abater,
  totalDevolucao,
  paraOnde,
  totalAbatimento,
  refacao,
  notaDaVenda,
  abatimentoSoFinanceiro,
  sequencia,
}: {
  devolver: LinhaDoDocumento[];
  refazer: LinhaDoDocumento[];
  abater: LinhaDoDocumento[];
  totalDevolucao: string;
  paraOnde: string;
  totalAbatimento: string;
  refacao: { tipo: string; motivo: string; vendaNova: string | null };
  notaDaVenda: string | null;
  abatimentoSoFinanceiro: boolean;
  sequencia: string | null;
}) {
  const ref = notaDaVenda ? ` · referencia a NF-e ${notaDaVenda}` : '';
  return (
    <Stack gap={2} data-contract="documentos">
      <Grid gap={2} className="md:grid-cols-3">
        <CartaoDocumento
          titulo="NF-e de devolução"
          sub={`Devolve a mercadoria e o imposto${ref}`}
          selo={`${devolver.length} ${devolver.length === 1 ? 'item' : 'itens'}`}
          linhas={devolver}
          rodape={<span>Total {totalDevolucao} · {paraOnde}</span>}
          vazio="Nenhum item volta."
        />
        <CartaoDocumento
          titulo="OS de retrabalho"
          sub={refazer.length === 0 ? 'Só quando uma peça volta para conserto' : `${refacao.tipo === 'cobravel' ? 'Cobrável, gera venda nova' : refacao.tipo === 'garantia' ? 'Garantia, sem cobrança' : 'Escolha garantia ou cobrável'}${refacao.motivo ? ` · ${refacao.motivo}` : ''}`}
          selo={`${refazer.length} ${refazer.length === 1 ? 'item' : 'itens'}`}
          linhas={refazer}
          rodape={
            <>
              <span>Sem nota e sem estoque agora</span>
              <span>{refacao.tipo === 'cobravel' ? `Venda nova em rascunho${refacao.vendaNova ? ` de ${refacao.vendaNova}` : ''}` : 'Custo vai para perda de qualidade'}</span>
            </>
          }
          vazio="Nenhum item é refeito."
        />
        <CartaoDocumento
          titulo={abatimentoSoFinanceiro ? 'Abatimento' : 'Nota de Crédito'}
          sub={abatimentoSoFinanceiro ? 'Venda sem NF-e: só no financeiro, sem documento fiscal' : `Só o valor, a mercadoria fica${ref}`}
          selo={`${abater.length} ${abater.length === 1 ? 'item' : 'itens'}`}
          linhas={abater}
          rodape={
            <>
              <span>Total {totalAbatimento}</span>
              <span>Estoque não muda</span>
            </>
          }
          vazio="Nenhum item tem abatimento."
        />
      </Grid>
      {sequencia && (
        <p className="text-xs text-muted-foreground" data-contract="documentos-ordem">
          {sequencia}
        </p>
      )}
    </Stack>
  );
}
