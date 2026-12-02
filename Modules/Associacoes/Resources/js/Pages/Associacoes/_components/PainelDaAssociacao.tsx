// PainelDaAssociacao — o Painel da associação (ADR 0470 · canvas AssocFicha), renderizado pelo
// `Associacoes/Painel` quando o alcance é o da associação (cada associação é uma empresa).
// Esquerda: dados, diretoria e a regra da mensalidade. Direita: 4 KPIs, prontidão para as
// oportunidades, documentos com validade e atalhos (assembleias e projetos).
// As âncoras `data-contract` cabecalho · kpis · prontidao seguem o contrato da tela.
import { Deferred, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import AssociacaoHeader from './AssociacaoHeader';
import { moedaBR } from './mensalidade-formato';
import { TIPOS_DOCUMENTO, dataBR } from './tipos';

export interface FichaPainel {
  id: number; nome: string; sigla: string | null; cnpj: string | null; cidade: string; uf: string | null; fundada_em: string | null; situacao: string;
  diretoria: { cargo: string; nome: string }[];
  regra: { valor: number | null; dia: number | null };
  kpis: { ativas: number; recebido_mes: number; previsto_mes: number; em_aberto: number; inadimplentes: number; proxima_assembleia: { data: string; tipo: string } | null };
  documentos: { id: number; tipo: string; descricao: string | null; validade: string | null; vencido: boolean; url: string }[];
  atalhos: { assembleias: { nome: string; situacao: string; href: string }[]; projetos: { nome: string; situacao: string; href: string }[] };
}
interface Oportunidade { chave: string; titulo: string; pode: boolean; falta: string[] }
interface ProntidaoLinha { associacao_id: number; oportunidades: Oportunidade[] }

const SITUACAO_ATALHO: Record<string, { texto: string; tom: 'info' | 'success' | 'warning' | 'neutral' }> = {
  convocada: { texto: 'Convocada', tom: 'info' }, realizada: { texto: 'Ata ok', tom: 'success' }, sem_ata: { texto: 'Sem ata', tom: 'warning' }, cancelada: { texto: 'Cancelada', tom: 'neutral' },
  ideia: { texto: 'Ideia', tom: 'neutral' }, elaboracao: { texto: 'Em elaboração', tom: 'info' }, inscrito: { texto: 'Inscrito', tom: 'success' }, aprovado: { texto: 'Aprovado', tom: 'success' },
  captando: { texto: 'Captando', tom: 'info' }, execucao: { texto: 'Em execução', tom: 'warning' }, prestacao_contas: { texto: 'Prestação de contas', tom: 'warning' },
};

function RegraMensalidade({ ficha, podeEditar }: { ficha: FichaPainel; podeEditar: boolean }) {
  const form = useForm({ mensalidade_valor: ficha.regra.valor, mensalidade_dia: ficha.regra.dia ? String(ficha.regra.dia) : '' });
  const salvar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ mensalidade_valor: d.mensalidade_valor && d.mensalidade_valor > 0 ? d.mensalidade_valor : null, mensalidade_dia: d.mensalidade_dia ? Number(d.mensalidade_dia) : null }));
    form.post(`/associacoes/${ficha.id}/mensalidade-regra`, { preserveScroll: true });
  };
  return (
    <Card className="border-primary/30 p-4" data-contract="mensalidade">
      <form onSubmit={salvar}>
        <Stack gap={3}>
          <Stack gap={0}>
            <Text weight="semibold">Mensalidade das associadas</Text>
            <Text size="xs" tone="muted">Valor e vencimento de todas as associadas</Text>
          </Stack>
          <Grid cols={2} gap={3}>
            <Stack gap={1}>
              <Label htmlFor="painel-mens-valor">Valor</Label>
              <NumericInputPtBR id="painel-mens-valor" value={form.data.mensalidade_valor ?? 0} disabled={!podeEditar} onChange={(n) => form.setData('mensalidade_valor', n > 0 ? n : null)} />
              {form.errors.mensalidade_valor && <Text size="xs" tone="destructive">{form.errors.mensalidade_valor}</Text>}
            </Stack>
            <Stack gap={1}>
              <Label>Vencimento</Label>
              <Select value={form.data.mensalidade_dia} onValueChange={(v) => form.setData('mensalidade_dia', v)} disabled={!podeEditar}>
                <SelectTrigger aria-label="Dia do vencimento"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{Array.from({ length: 28 }, (_, i) => String(i + 1)).map((d) => <SafeSelectItem key={d} value={d}>Todo dia {d}</SafeSelectItem>)}</SelectContent>
              </Select>
              {form.errors.mensalidade_dia && <Text size="xs" tone="destructive">{form.errors.mensalidade_dia}</Text>}
            </Stack>
          </Grid>
          <Inline justify="between" gap={2} className="border-t border-border pt-3">
            <Text size="xs" tone="muted">Entra no <strong>Financeiro</strong> da associação</Text>
            {podeEditar && <Button type="submit" size="sm" disabled={form.processing || !form.isDirty}>Salvar</Button>}
          </Inline>
        </Stack>
      </form>
    </Card>
  );
}

function Badgevalidade({ d }: { d: FichaPainel['documentos'][number] }) {
  if (!d.validade) return <Badge variant="success">Ok</Badge>;
  if (d.vencido) return <Badge variant="danger">Vencido</Badge>;
  const dias = Math.round((new Date(`${d.validade}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / 86400000);
  return dias <= 30 ? <Badge variant="warning">Vence em {dias} {dias === 1 ? 'dia' : 'dias'}</Badge> : <Badge variant="success">Ok</Badge>;
}
export default function PainelDaAssociacao({ ficha, podeEditar, prontidao }: { ficha?: FichaPainel | null; podeEditar: boolean; prontidao?: ProntidaoLinha[]; documentosProntidao?: Record<string, string> }) {
  const k = ficha?.kpis;
  const proxima = k?.proxima_assembleia ? new Date(k.proxima_assembleia.data) : null;
  const oportunidades = prontidao?.find((p) => p.associacao_id === ficha?.id)?.oportunidades ?? prontidao?.[0]?.oportunidades ?? [];

  return (
    <div data-screen-label="Associação · Painel">

      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="painel"
          title={ficha?.nome ?? 'Painel da associação'}
          subtitle={ficha ? `${ficha.cidade}${ficha.uf ? ` · ${ficha.uf}` : ''} · ${k?.ativas ?? 0} associadas ativas · ${k?.inadimplentes ?? 0} inadimplentes` : 'Números da sua associação'}
          badges={{ mensalidades: k?.inadimplentes ?? null }}
          actions={ficha ? (
            <Inline gap={2}>
              <Button variant="ghost" asChild><Link href="/associacoes/dossie">Dossiê</Link></Button>
              <Button asChild><Link href="/associacoes/documentos">Enviar documento</Link></Button>
            </Inline>
          ) : undefined}
        />
      </div>
      <Deferred data="ficha" fallback={<Skeleton className="m-4 h-64" />}>
        {!ficha ? (
          <Card className="m-4 p-6"><Text size="sm" tone="muted">A ficha da associação ainda não existe nesta empresa.</Text></Card>
        ) : (
          <Grid cols={3} gap={4} className="p-4">
            <Stack gap={4} className="col-span-3 lg:col-span-1">
              <Card className="p-4" data-contract="dados">
                <Stack gap={3}>
                  <Text weight="semibold">Dados</Text>
                  <Grid cols={2} gap={3}>
                    <Stack gap={0}><Text size="xs" tone="muted">CNPJ</Text><Text size="sm" numeric="tabular">{ficha.cnpj ?? '—'}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Fundada em</Text><Text size="sm">{ficha.fundada_em ? dataBR(ficha.fundada_em) : '—'}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Cidade</Text><Text size="sm">{ficha.cidade}{ficha.uf ? ` · ${ficha.uf}` : ''}</Text></Stack>
                    <Stack gap={0}><Text size="xs" tone="muted">Situação</Text><Text size="sm">{ficha.situacao === 'ativa' ? 'Ativa' : ficha.situacao}</Text></Stack>
                  </Grid>
                </Stack>
              </Card>
              <Card className="p-4" data-contract="diretoria">
                <Stack gap={2}>
                  <Inline justify="between">
                    <Stack gap={0}><Text weight="semibold">Diretoria</Text><Text size="xs" tone="muted">Mandato atual · da última ata de eleição</Text></Stack>
                    <Button variant="ghost" size="sm" asChild><Link href="/associacoes/documentos">Atualizar pela ata</Link></Button>
                  </Inline>
                  {ficha.diretoria.length === 0 ? <Text size="sm" tone="muted">Os nomes entram pela ata, em Documentos e diretoria.</Text> : (
                    <Stack gap={0} divider>
                      {ficha.diretoria.map((m) => (
                        <Stack key={`${m.cargo}-${m.nome}`} gap={0} className="py-2"><Text size="sm" weight="medium">{m.nome}</Text><Text size="xs" tone="muted">{m.cargo}</Text></Stack>
                      ))}
                    </Stack>
                  )}
                </Stack>
              </Card>
              <RegraMensalidade ficha={ficha} podeEditar={podeEditar} />
            </Stack>
            <Stack gap={4} className="col-span-3 lg:col-span-2">
              <Grid cols={2} gap={3} data-contract="kpis">
                <KpiCard label="Associadas ativas" value={k?.ativas ?? 0} icon="users" />
                <KpiCard label="Recebido no mês" value={moedaBR(k?.recebido_mes ?? 0)} icon="wallet" tone="success" description={`de ${moedaBR(k?.previsto_mes ?? 0)} previstos`} />
                <KpiCard label="Em aberto" value={moedaBR(k?.em_aberto ?? 0)} icon="alert-circle" tone={(k?.em_aberto ?? 0) > 0 ? 'danger' : 'default'} description={`${k?.inadimplentes ?? 0} associadas`} onClick={() => window.location.assign('/associacoes/mensalidades?situacao=inadimplentes')} />
                <KpiCard label="Próxima assembleia" value={proxima ? proxima.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) : '—'} icon="calendar" description={proxima ? `${k?.proxima_assembleia?.tipo === 'extraordinaria' ? 'AGE' : 'AGO'} · convocada` : 'nenhuma convocada'} />
              </Grid>
              <Card className="p-0" data-contract="prontidao">
                <Stack gap={0} className="border-b border-border p-4">
                  <Text weight="semibold">Prontidão para as oportunidades</Text>
                  <Text size="xs" tone="muted">O que esta associação já pode pedir · os mesmos documentos alimentam as exigências dos projetos</Text>
                </Stack>
                <Deferred data="prontidao" fallback={<Skeleton className="m-4 h-24" />}>
                  {oportunidades.length === 0 ? <Text size="sm" tone="muted" className="p-4">Sem oportunidades no catálogo.</Text> : (
                    <Stack gap={0} divider>
                      {oportunidades.map((o) => (
                        <Inline key={o.chave} gap={3} wrap className="px-4 py-2">
                          <Text size="sm" weight="medium" className="w-64">{o.titulo}</Text>
                          {o.pode ? <Badge variant="success">Pronta</Badge> : <Badge variant="warning">Faltam {o.falta.length}</Badge>}
                          <Text size="xs" tone="muted" truncate className="min-w-0 flex-1">{o.pode ? 'Tudo pronto' : `Falta: ${o.falta.join(', ')}`}</Text>
                        </Inline>
                      ))}
                    </Stack>
                  )}
                </Deferred>
              </Card>
              <Grid cols={2} gap={4}>
                <Card className="p-0" data-contract="documentos">
                  <Stack gap={0} className="border-b border-border p-4"><Text weight="semibold">Documentos</Text><Text size="xs" tone="muted">Com validade</Text></Stack>
                  {ficha.documentos.length === 0 ? <Text size="sm" tone="muted" className="p-4">Nenhum documento enviado.</Text> : (
                    <Stack gap={0} divider>
                      {ficha.documentos.slice(0, 6).map((d) => (
                        <Inline key={d.id} gap={2} className="px-4 py-2">
                          <Text size="sm" className="min-w-0 flex-1">{d.descricao || TIPOS_DOCUMENTO[d.tipo] || d.tipo}</Text>
                          <Text size="xs" tone="muted" numeric="tabular">{d.validade ? dataBR(d.validade) : 'sem validade'}</Text>
                          <Badgevalidade d={d} />
                        </Inline>
                      ))}
                    </Stack>
                  )}
                </Card>
                <Card className="p-0" data-contract="atalhos">
                  <Stack gap={0} className="border-b border-border p-4"><Text weight="semibold">Assembleias e projetos</Text><Text size="xs" tone="muted">Atalhos desta associação</Text></Stack>
                  {[...ficha.atalhos.assembleias, ...ficha.atalhos.projetos].length === 0 ? <Text size="sm" tone="muted" className="p-4">Nenhuma assembleia nem projeto ainda.</Text> : (
                    <Stack gap={0} divider>
                      {[...ficha.atalhos.assembleias, ...ficha.atalhos.projetos].map((a) => (
                        <Link key={a.href} href={a.href} className="block px-4 py-2 hover:bg-muted/50">
                          <Inline gap={2} justify="between">
                            <Text size="sm">{a.nome}</Text>
                            <Badge variant={SITUACAO_ATALHO[a.situacao]?.tom ?? 'neutral'}>{SITUACAO_ATALHO[a.situacao]?.texto ?? a.situacao}</Badge>
                          </Inline>
                        </Link>
                      ))}
                    </Stack>
                  )}
                </Card>
              </Grid>
            </Stack>
          </Grid>
        )}
      </Deferred>
    </div>
  );
}
