// Documentacao/Doc — um documento do acervo (ADR, reference, spec, runbook…) com rail e sumário.
//
// Migração Blade→Inertia (US-DOC-001, onda 3). Contrato: AR-DOC-030..034 e AR-DOC-051 da lista
// memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md. Forma: o miolo de leitura de
// prototipo-ui/cowork/Wagner/documentacao-page.jsx (doc-meta · doc-body · doc-src · doc-pager).
//
// Read-only (Non-Goal do charter): nada aqui grava.
import { Link } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import DocRail from './_components/DocRail';
import LenteBar from './_components/LenteBar';
import DocSumario from './_components/DocSumario';
import type { ItemSumario, Navegacao } from './_components/tipos';
import '../../../css/cowork-documentacao-bundle.css';

/** Molde do documento — só os campos que a tela usa. Nunca o model inteiro (AR-DOC-051). */
interface DocMolde {
  slug: string;
  title: string;
  type: string;
  module: string | null;
  git_path: string;
  git_sha: string | null;
  indexed_at: string | null;
  pii_redactions_count: number;
}

interface Props {
  doc: DocMolde;
  /** HTML convertido e sanitizado NO SERVIDOR, com links relativos resolvidos pela pasta do doc (AR-DOC-033). */
  html: string;
  sumario: ItemSumario[];
  blob: string;
  nav: Navegacao;
  atual: string;
  escopo: { tipos: string[]; prosa: string };
}

export default function Doc({ doc, html, sumario, blob, nav, atual, escopo }: Props) {
  // Anterior/próximo na ORDEM DO RAIL, já filtrada pela lente: o rodapé nunca oferece um destino
  // que o menu ao lado não mostra. Documento fora do rail (sem nav_group) não tem vizinho.
  const pos = nav.linear.findIndex((d) => d.id === atual);
  const anterior = pos > 0 ? nav.linear[pos - 1] : null;
  const proximo = pos >= 0 && pos < nav.linear.length - 1 ? nav.linear[pos + 1] : null;

  return (
    <>
      <div className="doc-page">
        <div data-contract="doc-cabecalho">
          <PageHeader
            title={doc.title}
            subtitle="Servido do acervo sincronizado do git — o arquivo no repositório é a fonte."
            actions={
              <Button asChild variant="outline" size="sm">
                <a href={blob} target="_blank" rel="noopener noreferrer">Ver fonte no git</a>
              </Button>
            }
            below={<div data-contract="doc-lentebar"><LenteBar nav={nav} path={`/documentacao/${doc.slug}`} /></div>}
          />
        </div>

        <div className="doc-wrap" data-contract="doc-corpo">
          <DocRail nav={nav} atual={atual} escopoProsa={escopo.prosa} />

          <main className="doc-main">
            <div className="doc-meta">
              <span className="m doc-m-type">{doc.type}</span>
              {doc.module ? <span className="m">{doc.module}</span> : null}
              <span className="m">{doc.git_path}</span>
              {doc.git_sha ? <span className="m">commit {doc.git_sha}</span> : null}
              {doc.indexed_at ? <span className="m">indexado {doc.indexed_at}</span> : null}
            </div>

            {/* Tabela larga rola sozinha; a coluna de leitura nunca rola de lado. */}
            <div
              className="doc-body prose prose-sm dark:prose-invert max-w-none [&_table]:block [&_table]:overflow-x-auto"
              dangerouslySetInnerHTML={{ __html: html }}
            />

            <div className="doc-src">
              Fonte dona deste texto:{' '}
              <a href={blob} target="_blank" rel="noopener noreferrer">{doc.git_path}</a>
              <span> · </span>
              onde esta página divergir do repositório, o repositório manda
              {doc.pii_redactions_count > 0 ? (
                <span>
                  {' · '}passou pelo redator de PII na indexação ({doc.pii_redactions_count} campo(s) redigido(s))
                </span>
              ) : null}
            </div>

            {anterior || proximo ? (
              <nav className="doc-pager" aria-label="Documento anterior e próximo">
                {anterior ? (
                  <Link as="button" href={`/documentacao/${anterior.id}`}>
                    <em>anterior</em>
                    <span>{anterior.rotulo}</span>
                  </Link>
                ) : <span />}
                {proximo ? (
                  <Link as="button" href={`/documentacao/${proximo.id}`}>
                    <em>próximo</em>
                    <span>{proximo.rotulo}</span>
                  </Link>
                ) : null}
              </nav>
            ) : null}
          </main>

          <DocSumario sumario={sumario}>
            <div className="doc-aside-card">
              <div className="k">tipo</div>
              <div className="v">{doc.type}{doc.module ? ` · ${doc.module}` : ''}</div>
            </div>
            <div className="doc-aside-card">
              <div className="k">git</div>
              <div className="v">{doc.git_path}</div>
            </div>
          </DocSumario>
        </div>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Doc.layout = (page: ReactNode) => {
  const { doc } = dadosDaTela<Props>(page);
  return (
    <AppShellV2 title={doc.title} breadcrumbItems={[{ label: 'Documentação', href: '/documentacao' }, { label: doc.title }]}>
      {page}
    </AppShellV2>
  );
};
