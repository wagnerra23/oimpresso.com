// Documentacao/Busca — busca full-text no acervo (ADR, reference, spec, runbook…).
//
// Migração Blade→Inertia (US-DOC-001, onda 4). Contrato: AR-DOC-020..025 da lista
// memory/requisitos/Documentacao/ANTI-REGRESSAO-documentacao-blade.md. Forma: o "Corpus" de
// prototipo-ui/cowork/Wagner/documentacao-page.jsx (cartões `doc-hit` com o termo destacado).
// Os filtros por tipo e módulo do protótipo filtram uma amostra local; aqui a busca é do servidor
// e esses filtros ficam fora desta onda.
//
// Read-only (Non-Goal do charter): nada aqui grava.
import { Fragment, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { PageHeader } from '@/Components/PageHeader';
import DocRail from './_components/DocRail';
import LenteBar from './_components/LenteBar';
import type { Navegacao } from './_components/tipos';
import '../../../css/cowork-documentacao-bundle.css';

interface Resultado {
  slug: string;
  type: string;
  module: string | null;
  title: string;
  git_path: string | null;
  trecho: string;
}

interface Props {
  termo: string;
  resultados: Resultado[];
  /** Corpus inacessível: estado próprio, HTTP 200 — nunca "nenhum resultado" (AR-DOC-021). */
  indisponivel: boolean;
  nav: Navegacao;
  atual: null;
  escopo: { tipos: string[]; prosa: string };
}

/** Destaca o termo como texto (sem innerHTML): o trecho vem do acervo e não é HTML confiável. */
function Destaque({ texto, termo }: { texto: string; termo: string }) {
  if (termo.length < 2) return <>{texto}</>;
  const partes = texto.split(new RegExp(`(${termo.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi'));
  return (
    <>
      {partes.map((p, i) =>
        p.toLowerCase() === termo.toLowerCase() ? <mark key={i}>{p}</mark> : <Fragment key={i}>{p}</Fragment>,
      )}
    </>
  );
}

export default function Busca({ termo, resultados, indisponivel, nav, atual, escopo }: Props) {
  const caminho = termo ? `/documentacao/buscar?q=${encodeURIComponent(termo)}` : '/documentacao/buscar';

  return (
    <>
      <div className="doc-page">
        <div data-contract="doc-cabecalho">
          <PageHeader
            title="Busca na documentação"
            subtitle={`Cobre ${escopo.prosa}. Sessões e handoffs ficam de fora de propósito.`}
            below={
              <div data-contract="doc-lentebar">
                <LenteBar nav={nav} path={caminho} />
              </div>
            }
          />
        </div>

        <div className="doc-wrap" data-contract="doc-corpo">
          <DocRail nav={nav} atual={atual} termo={termo} escopoProsa={escopo.prosa} buscaDisponivel={!indisponivel} />

          <main className="doc-main">
            {indisponivel ? (
              <div className="doc-body" role="status">
                <p><strong>O índice não está acessível neste ambiente.</strong></p>
                <p>
                  O acervo vive na tabela <code>mcp_memory_documents</code>, sincronizada do git por webhook.
                  Sem ela a busca não tem o que consultar, e mostrar “nenhum resultado” seria mentira.
                </p>
              </div>
            ) : termo === '' ? (
              <div className="doc-body">
                <p>Digite um termo no campo ao lado para buscar em <strong>{escopo.prosa}</strong>.</p>
                <p>
                  Diário de bordo (sessões e handoffs) fica de fora de propósito: são registros datados,
                  não documentação, e misturá-los enterraria o que você procura.
                </p>
              </div>
            ) : resultados.length === 0 ? (
              <div className="doc-body">
                <p>Nada encontrado para <strong>{termo}</strong>.</p>
                <p>Vale tentar um termo mais específico, ou o nome do módulo.</p>
              </div>
            ) : (
              <>
                <div className="doc-meta">
                  <span className="m">{resultados.length} resultado(s) para “{termo}”</span>
                  <span className="m">escopo {escopo.tipos.join(' · ')}</span>
                </div>
                {resultados.map((r) => (
                  <Link key={r.slug} href={`/documentacao/${r.slug}`} className="doc-hit no-underline">
                    <div className="doc-hit-t">
                      <b><Destaque texto={r.title} termo={termo} /></b>
                      <span className="m doc-m-type">{r.type}</span>
                      {r.module ? <em>· {r.module}</em> : null}
                      {r.git_path ? <em>{r.git_path}</em> : null}
                    </div>
                    {r.trecho ? <p><Destaque texto={r.trecho} termo={termo} /></p> : null}
                  </Link>
                ))}
              </>
            )}

            <div className="doc-src">
              A busca usa o índice full-text que já existe no acervo (título + conteúdo), o mesmo que a
              Jana consulta. Nenhum índice novo foi criado para esta página.
            </div>
          </main>
        </div>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Busca.layout = (page: ReactNode) => {
  const { termo } = dadosDaTela<Props>(page);
  return (
    <AppShellV2
      title={termo ? `Busca: ${termo}` : 'Busca'}
      breadcrumbItems={[{ label: 'Documentação', href: '/documentacao' }, { label: 'Busca' }]}
    >
      {page}
    </AppShellV2>
  );
};
