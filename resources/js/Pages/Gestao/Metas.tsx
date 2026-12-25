// Gestao/Metas — metas do mês com quanto falta, o ritmo e as metas abaixo de cada uma.
import type { ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { apagar, brl, deQuem, diaMesAno, mesPorExtenso, numeroBr, porcento, quantos } from './_components/formatos';
import { Bloco, CorpoDaGestao, FormularioDaGestao, KpiCardDaGestao, KpiGridDaGestao, RecusaDaGestao, TabelaDaGestao, TrocaMes, type Campo, type Opcao } from './_components/gestao';

interface Meta {
  id: number; pai_id: number | null; titulo: string; indicador: string; escopo: string; escopo_id: number | null; alvo: number; prazo: string | null; responsavel_id: number | null;
  realizado: number; falta: number; pct: number; batida: boolean; previsao: number | null; no_ritmo: boolean; por_dia: number; encerrada: boolean; de: string; responsavel: string | null;
  soma_abaixo: { quantas: number; alvo: number; realizado: number } | null;
}
interface Props {
  mes: string; metas: Meta[]; historico: { mes: string; metas: number; batidas: number }[]; indicadores: Record<string, string>;
  pode: { definir: boolean; tudo: boolean; eu: number }; opcoes: { pessoas: Opcao[]; setores: Opcao[]; lojas: Opcao[] } | null; errors?: Record<string, string>;
}

const valor = (m: Meta, v: number) => (m.indicador === 'venda' ? brl(v) : numeroBr(v, Number.isInteger(v) ? 0 : 1));

export default function Metas({ mes, metas, historico, indicadores, pode, opcoes, errors }: Props) {
  const campos: Campo[] = opcoes ? [
    { nome: 'titulo', rotulo: 'Nome da meta' },
    { nome: 'indicador', rotulo: 'O que mede', tipo: 'opcao', inicial: 'venda', opcoes: Object.entries(indicadores).map(([id, nome]) => ({ id, nome })) },
    { nome: 'escopo', rotulo: 'De quem é', tipo: 'opcao', inicial: pode.tudo ? 'empresa' : 'pessoa', opcoes: [...(pode.tudo ? [{ id: 'empresa', nome: 'Empresa' }, { id: 'loja', nome: 'Loja' }] : []), { id: 'setor', nome: 'Setor' }, { id: 'pessoa', nome: 'Pessoa' }] },
    { nome: 'loja', rotulo: 'Loja', tipo: 'opcao', opcoes: opcoes.lojas, quando: (v) => v.escopo === 'loja' },
    { nome: 'setor', rotulo: 'Setor', tipo: 'opcao', opcoes: opcoes.setores, quando: (v) => v.escopo === 'setor' },
    { nome: 'pessoa', rotulo: 'Pessoa', tipo: 'opcao', opcoes: opcoes.pessoas, quando: (v) => v.escopo === 'pessoa' },
    { nome: 'alvo', rotulo: 'Alvo do mês', tipo: 'numero' },
    { nome: 'responsavel_id', rotulo: 'Responsável', tipo: 'opcao', opcoes: opcoes.pessoas, opcional: true },
    { nome: 'prazo', rotulo: 'Prazo', tipo: 'data', opcional: true },
    { nome: 'pai_id', rotulo: 'Faz parte de', tipo: 'opcao', opcoes: metas.filter((m) => m.escopo !== 'pessoa').map((m) => ({ id: m.id, nome: `${m.titulo} (${m.de})` })), opcional: true },
  ] : [];
  const arruma = (v: Record<string, unknown>) => ({ ...v, escopo_id: v[String(v.escopo)] });
  const emDia = metas.filter((m) => m.no_ritmo).length;

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Metas" subtitle="Quanto falta e se o ritmo do mês alcança" below={<ModuleTabs modulo="Gestão" />} actions={<TrocaMes mes={mes} url="/gestao/metas" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <div data-contract="kpis">
          <KpiGridDaGestao cols={3}>
            <KpiCardDaGestao label="Metas do mês" value={metas.length} />
            <KpiCardDaGestao label="Batidas" value={metas.filter((m) => m.batida).length} />
            <KpiCardDaGestao label="Fora do ritmo" value={metas.length - emDia} description={metas.length > emDia ? 'Precisam de mais por dia' : 'Todas no ritmo'} />
          </KpiGridDaGestao>
        </div>
        <Bloco titulo="Metas" ancora="metas" acao={pode.definir && <FormularioDaGestao botao="Nova meta" titulo={`Meta de ${mesPorExtenso(mes)}`} campos={campos} url="/gestao/metas" extra={{ mes }} arruma={arruma} variante="default" />}>
          {metas.length === 0 && <p className="py-3 text-sm text-muted-foreground">Nenhuma meta neste mês.</p>}
          <Stack asChild gap={0} className="divide-y">
            <ul>
              {metas.map((m) => (
                <Stack asChild key={m.id} gap={1} className="py-3">
                  <li>
                    <Inline justify="between" align="center" gap={3} wrap>
                      <span className="text-sm"><strong>{m.titulo}</strong>{deQuem(m.titulo, m.de) && ` · ${m.de}`}{m.responsavel && m.responsavel !== m.de && ` · responsável: ${m.responsavel}`}{m.prazo && ` · até ${diaMesAno(m.prazo)}`}</span>
                      <Inline gap={2} align="center">
                        <Badge variant={m.batida || m.no_ritmo ? 'secondary' : 'destructive'}>{m.batida ? 'Batida' : m.encerrada ? 'Não batida' : m.no_ritmo ? 'No ritmo' : 'Fora do ritmo'}</Badge>
                        {m.indicador === 'manual' && !m.encerrada && (m.responsavel_id === pode.eu || pode.tudo) && (
                          <FormularioDaGestao botao="Andamento" titulo={m.titulo} url={`/gestao/metas/${m.id}/andamento`} campos={[{ nome: 'valor', rotulo: 'Em quanto está', tipo: 'numero' }, { nome: 'nota', rotulo: 'Nota', opcional: true }]} />
                        )}
                        {pode.definir && !m.encerrada && <Button type="button" size="sm" variant="ghost" onClick={() => apagar(`/gestao/metas/${m.id}`)}>Apagar</Button>}
                      </Inline>
                    </Inline>
                    <div role="progressbar" aria-label={m.titulo} aria-valuenow={Math.min(100, Math.round(m.pct))} aria-valuemin={0} aria-valuemax={100} className="h-2 overflow-hidden rounded-full bg-muted">
                      <div className={m.no_ritmo ? 'h-full bg-primary' : 'h-full bg-destructive'} style={{ width: `${Math.min(100, m.pct)}%` }} />
                    </div>
                    <p className="text-xs text-muted-foreground tabular-nums">
                      {valor(m, m.realizado)} de {valor(m, m.alvo)} ({porcento(m.pct)})
                      {m.falta > 0 && !m.encerrada && ` · faltam ${valor(m, m.falta)}`}
                      {m.por_dia > 0 && m.indicador !== 'manual' && ` · ${valor(m, m.por_dia)} por dia`}
                      {m.previsao !== null && !m.encerrada && ` · neste ritmo, fecha em ${valor(m, m.previsao)}`}
                      {m.soma_abaixo && ` · ${quantos(m.soma_abaixo.quantas, 'meta abaixo soma', 'metas abaixo somam')} ${valor(m, m.soma_abaixo.realizado)} de ${valor(m, m.soma_abaixo.alvo)}`}
                    </p>
                  </li>
                </Stack>
              ))}
            </ul>
          </Stack>
        </Bloco>
        <Bloco titulo="Meses anteriores" ancora="historico">
          <TabelaDaGestao linhas={historico} chave={(h) => h.mes} vazio="Ainda não há mês terminado com meta." colunas={[{ titulo: 'Mês', valor: (h) => mesPorExtenso(h.mes) }, { titulo: 'Metas', direita: true, valor: (h) => h.metas }, { titulo: 'Batidas', direita: true, valor: (h) => h.batidas }]} />
        </Bloco>
      </CorpoDaGestao>
    </>
  );
}

Metas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
