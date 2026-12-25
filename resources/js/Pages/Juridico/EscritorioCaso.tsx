// @memcofre
//   tela: /juridico/escritorio/casos/{id}
//   module: Juridico
//   stories: US-JURIDICO-013, US-JURIDICO-014 (UC-ESCAS-00..03)
//   permissao: pacote juridico_escritorio + juridico.access · só caso do escritório da empresa da sessão
//
// O caso do escritório (PT-03 Detalhe · AdvPerícia, ADR 0468). Uma aba por onda do lote J2 (LOTE-J2.md): cada
// onda troca só o componente da sua aba. Sem dado, a aba diz o que falta, sem inventar número.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import { Button } from '@/Components/ui/button';
import { fmtDataBr } from '@/Lib/datetime-br';
import { SecaoCnis, SecaoDocumentos, SecaoPrazos } from './_components/AcoesDoCaso';
import { LinhaDoTempo, Provas, type ItemDaLinha, type ProvaListada } from './_components/ProvasDoCaso';
import { Lacunas, Matriz, type CompletudeDoBeneficio, type LinhaDaMatriz, type OpcaoForca, type ProvaDoCaso, type SugestaoPendente } from './_components/MatrizDoCaso';
import type { CalculoDeLacunas } from './_components/LacunasDoCaso';
import { ExportarCaso, SecaoEncerramento, type OpcaoResultado } from './_components/EncerramentoDoCaso';
import type { DocumentoJuridico, ModeloJuridico, Opcao, ParteDoDossie, PrazoJuridico, SimulacaoLc142, TipoDePrazo } from './_components/tipos';

interface Caso {
  id: number;
  cliente: string;
  beneficio: string;
  situacao: string;
  encerrado: boolean;
  previdenciario?: boolean;
}

interface Aba {
  chave: string;
  rotulo: string;
}

interface Painel {
  provas: number;
  provas_pendentes: number;
  eventos: number;
  quesitos: number;
  quesitos_fortes: number;
  completude: number | null;
  lacunas: number | null;
  proximo_prazo: { vence_em: string; descricao: string | null } | null;
}

interface Props {
  aviso: string;
  caso: Caso;
  abas: Aba[];
  aba: string;
  resultados: OpcaoResultado[];
  painel?: Painel;
  // CNIS, procuração e contrato e prazos do J1 — só vêm na aba Visão geral.
  cnis?: ParteDoDossie;
  simulacao?: SimulacaoLc142 | null;
  destinos?: Opcao[];
  modelos?: ModeloJuridico[];
  poderes_padrao?: string;
  documentos?: DocumentoJuridico[];
  tipos_prazo?: TipoDePrazo[];
  prazos?: PrazoJuridico[];
  // Matriz prova × quesito — só nas abas Matriz e Lacunas.
  matriz?: LinhaDaMatriz[];
  provas?: ProvaDoCaso[];
  forcas?: OpcaoForca[];
  sugestoes?: SugestaoPendente[];
  ia_sugestao?: boolean;
  completude_por_beneficio?: CompletudeDoBeneficio[];
  lacunas_do_caso?: CalculoDeLacunas;
  // Provas (aba Provas) e linha do tempo (aba Linha do tempo).
  provas_do_caso?: ProvaListada[];
  tipos_prova?: Opcao[];
  linha_do_tempo?: ItemDaLinha[];
  ocr_ligado?: boolean;
}

/** O que cada aba mostra quando a onda dela ainda não trouxe dado. */
const VAZIO: Record<string, { titulo: string; descricao: string }> = {
  visao: { titulo: 'Caso aberto', descricao: 'O resumo aparece aqui quando as provas e a matriz forem preenchidas.' },
  provas: { titulo: 'Nenhuma prova ainda', descricao: 'Receba o histórico do cliente pelo app ou envie os documentos do caso.' },
  matriz: { titulo: 'Matriz sem provas', descricao: 'Ligue cada prova aos quesitos da perícia para ver o que está provado.' },
  lacunas: { titulo: 'Sem lacunas calculadas', descricao: 'As lacunas aparecem depois que a matriz tiver provas ligadas.' },
  tempo: { titulo: 'Linha do tempo vazia', descricao: 'Os eventos clínicos e funcionais entram com as provas.' },
  dossie: { titulo: 'Nenhum dossiê gerado', descricao: 'O dossiê em PDF é gerado depois da revisão do advogado.' },
};

/** Visão geral: só o que já existe. Sem prova nenhuma, a ação de começar em vez de zeros. */
function VisaoGeral({ caso, painel }: { caso: Caso; painel: Painel }) {
  const aba = (chave: string) => `/juridico/escritorio/casos/${caso.id}?aba=${chave}`;

  if (painel.provas === 0 && painel.eventos === 0) {
    return (
      <EmptyState
        title="Caso aberto, sem provas ainda"
        description="Receba o histórico do cliente pelo app ou envie os documentos do caso para montar a matriz."
        action={
          <Inline wrap justify="center" gap={2}>
            <Button asChild>
              <Link href={aba('provas')}>Ir para Provas</Link>
            </Button>
            <Button variant="outline" asChild>
              <Link href={`/juridico/escritorio/casos/${caso.id}/importar`}>Importar pacote</Link>
            </Button>
          </Inline>
        }
      />
    );
  }

  return (
    <KpiGrid cols={4}>
      <KpiCard
        label="Completude do dossiê"
        value={painel.completude === null ? '—' : `${painel.completude}%`}
        description={
          painel.completude === null
            ? 'Sem quesitos cadastrados para este benefício'
            : `${painel.quesitos_fortes} de ${painel.quesitos} quesitos com prova forte`
        }
      />
      <KpiCard
        label="Lacunas"
        value={painel.lacunas ?? '—'}
        tone={painel.lacunas ? 'warning' : 'default'}
        description="Quesitos ainda sem prova forte"
      />
      <KpiCard
        label="Provas"
        value={painel.provas}
        description={painel.provas_pendentes ? `${painel.provas_pendentes} aguardando conferência` : 'Todas conferidas'}
      />
      <KpiCard
        label="Próximo prazo"
        value={painel.proximo_prazo ? fmtDataBr(painel.proximo_prazo.vence_em) : '—'}
        description={painel.proximo_prazo?.descricao ?? 'Nenhum prazo aberto'}
      />
    </KpiGrid>
  );
}

export default function JuridicoEscritorioCaso(props: Props) {
  const { aviso, caso, abas, aba, painel } = props;
  const atual = abas.find((a) => a.chave === aba) ?? abas[0];

  return (
    <div data-screen-label="Caso do escritório">
      <div data-contract="cabecalho">
        <PageHeader
          title={caso.cliente}
          subtitle={caso.beneficio}
          actions={
            <Inline gap={2} align="center">
              <Badge variant="secondary">{caso.situacao}</Badge>
              <Button variant="outline" asChild>
                <Link href={`/juridico/escritorio/casos/${caso.id}/gestao`}>Processo, prazos e honorários</Link>
              </Button>
              <ExportarCaso casoId={caso.id} />
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <p className="text-xs text-muted-foreground">{aviso}</p>
        <div data-contract="abas">
          <PageHeaderTabs
            ghosts={abas.map((a) => ({ key: a.chave, label: a.rotulo, href: `/juridico/escritorio/casos/${caso.id}?aba=${a.chave}` }))}
            activeGhostKey={atual?.chave}
            maxVisible={abas.length}
          />
        </div>
        <div data-contract="detalhe">
          {atual?.chave === 'visao' ? (
            <Stack gap={4}>
              <Deferred data="painel" fallback={<p className="text-sm text-muted-foreground">Carregando o resumo do caso…</p>}>
                {painel ? <VisaoGeral caso={caso} painel={painel} /> : <></>}
              </Deferred>
              <SecaoPrazos casoId={caso.id} prazos={props.prazos ?? []} tipos={props.tipos_prazo ?? []} />
              {(caso.previdenciario !== false || (props.cnis?.itens?.length ?? 0) > 0) && <SecaoCnis
                casoId={caso.id}
                paginaUrl={`/juridico/escritorio/casos/${caso.id}`}
                parte={props.cnis}
                pode
                destinos={props.destinos ?? []}
                simulacao={props.simulacao ?? null}
              />}
              <SecaoDocumentos casoId={caso.id} documentos={props.documentos ?? []} modelos={props.modelos ?? []} poderesPadrao={props.poderes_padrao ?? ''} />
              <SecaoEncerramento casoId={caso.id} encerrado={caso.encerrado} resultados={props.resultados ?? []} />
            </Stack>
          ) : atual?.chave === 'provas' && props.provas_do_caso ? (
            <Stack gap={3}>
              <Inline justify="end">
                <Button variant="outline" size="sm" asChild>
                  <Link href={`/juridico/escritorio/casos/${caso.id}/importar`}>Importar pacote</Link>
                </Button>
              </Inline>
              <Provas casoId={caso.id} provas={props.provas_do_caso} tipos={props.tipos_prova ?? []} />
            </Stack>
          ) : atual?.chave === 'tempo' && props.linha_do_tempo ? (
            <LinhaDoTempo itens={props.linha_do_tempo} casoId={caso.id} />
          ) : atual?.chave === 'matriz' && props.matriz ? (
            <Matriz
              casoId={caso.id}
              matriz={props.matriz}
              provas={props.provas ?? []}
              forcas={props.forcas ?? []}
              sugestoes={props.sugestoes ?? []}
              iaLigada={props.ia_sugestao ?? false}
              completudePorBeneficio={props.completude_por_beneficio}
            />
          ) : atual?.chave === 'lacunas' && props.matriz ? (
            <Lacunas casoId={caso.id} matriz={props.matriz} calculo={props.lacunas_do_caso} />
          ) : atual?.chave === 'dossie' ? (
            <EmptyState
              title="Dossiê da perícia"
              description="Prévia, revisão obrigatória e PDF com índice de provas. Só entram provas conferidas."
              action={
                <Button asChild>
                  <Link href={`/juridico/escritorio/casos/${caso.id}/dossie`}>Gerar dossiê</Link>
                </Button>
              }
            />
          ) : (
            atual && <EmptyState title={VAZIO[atual.chave]?.titulo ?? atual.rotulo} description={VAZIO[atual.chave]?.descricao} />
          )}
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorioCaso.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
