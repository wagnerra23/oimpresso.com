// Documentacao/Index — a capa de /documentacao: o Guia do Sistema renderizado, com rail e sumário.
//
// Migração Blade→Inertia (US-DOC-001). O contrato é a lista de paridade
// memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md (AR-DOC-001..014); a forma
// vem do protótipo prototipo-ui/cowork/Wagner/documentacao-page.jsx.
//
// Read-only de propósito (Non-Goal do charter): nada aqui grava, e por isso não há FsmActionPanel.
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import DocRail from './_components/DocRail';
import LenteBar from './_components/LenteBar';
import DocSumario from './_components/DocSumario';
import type { ItemSumario, Navegacao } from './_components/tipos';
import '../../../css/cowork-documentacao-bundle.css';

interface Props {
  /** HTML já convertido e sanitizado NO SERVIDOR — o cliente não roda parser de markdown (AR-DOC-003). */
  html: string;
  sumario: ItemSumario[];
  fonte: string;
  blob: string;
  atualizadoEm: string | null;
  buscaDisponivel: boolean;
  nav: Navegacao;
  atual: string | null;
  escopo: { tipos: string[]; prosa: string };
  podeVerCasosPorTela?: boolean;
}

export default function Index({ html, sumario, fonte, blob, atualizadoEm, buscaDisponivel, nav, atual, escopo, podeVerCasosPorTela }: Props) {
  return (
    <>
      <div className="doc-page">
        <div data-contract="doc-cabecalho">
          <PageHeader
            title="Documentação do sistema"
            subtitle="A página é o documento renderizado a cada acesso — não uma cópia dele."
            actions={
              <Inline gap={2}>
                <Button asChild variant="outline" size="sm">
                  <a href="/documentacao/casos-de-uso">Casos de uso</a>
                </Button>
                {podeVerCasosPorTela ? (
                  <Button asChild variant="outline" size="sm">
                    <a href="/documentacao/casos-por-tela">Casos de uso por tela</a>
                  </Button>
                ) : null}
                <Button asChild variant="outline" size="sm">
                  <a href={blob} target="_blank" rel="noopener noreferrer">Ver fonte no git</a>
                </Button>
              </Inline>
            }
            below={<div data-contract="doc-lentebar"><LenteBar nav={nav} path="/documentacao" /></div>}
          />
        </div>

        <div className="doc-wrap" data-contract="doc-corpo">
          <DocRail nav={nav} atual={atual} escopoProsa={escopo.prosa} buscaDisponivel={buscaDisponivel} />

          <main className="doc-main">
            <div className="doc-meta">
              <span className="m">{fonte}</span>
              {atualizadoEm ? <span className="m">atualizado {atualizadoEm}</span> : null}
              <span className="m">renderizado a cada acesso</span>
              {buscaDisponivel ? null : <span className="m">busca: índice indisponível neste ambiente</span>}
            </div>

            {/* Tabela larga rola sozinha; a coluna de leitura nunca rola de lado. */}
            <div
              className="doc-body prose prose-sm dark:prose-invert max-w-none [&_table]:block [&_table]:overflow-x-auto"
              dangerouslySetInnerHTML={{ __html: html }}
            />

            <div className="doc-src">
              Fonte dona deste texto:{' '}
              <a href={blob} target="_blank" rel="noopener noreferrer">{fonte}</a>
              <span> · </span>
              {buscaDisponivel
                ? `para o resto do acervo, use a busca — ela cobre ${escopo.prosa}`
                : 'alterou a fonte por PR? a página muda no próximo acesso'}
            </div>
          </main>

          <DocSumario sumario={sumario}>
            <div className="doc-aside-card">
              <div className="k">fonte</div>
              <div className="v">{fonte}</div>
            </div>
          </DocSumario>
        </div>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Index.layout = (page: ReactNode) => (
  <AppShellV2 title="Documentação" breadcrumbItems={[{ label: 'Documentação' }]}>{page}</AppShellV2>
);
