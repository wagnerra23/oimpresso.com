// @memcofre
//   tela: /associacoes/mensalidades
//   module: Associacoes
//   stories: US-ASSOC-024 (UC-ASSOCM-00..06) · US-ASSOC-032 (UC-ASSOCM-07..08, conta que recebe e vazios)
//   permissao: associacoes.access · gerar e ações em lote exigem associacoes.editar
//
// Mensalidades (ADR 0470 · canvas AssocMensalidades e CelularMensalidades). Cada linha é a associada
// com os títulos de mensalidade dela no Financeiro da associação: nada de livro-caixa à parte. KPIs
// filtram a lista; a BulkBar faz 2ª via, marcar como pago (baixa no Financeiro), exportar e
// suspender. No celular (390px) a grade vira cartões.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useMemo, useState, type ReactNode } from 'react';
import { Bell, Download, Search } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import BulkActionBar from '@/Components/shared/BulkActionBar';
import KpiCard from '@/Components/shared/KpiCard';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { MensalidadeBadge } from './_components/mensalidade';
import { moedaBR, type SituacaoMensalidade } from './_components/mensalidade-formato';
import { AvisoSemContaBancaria, VazioPrimeiraVez, VazioSemResultado } from './_components/VaziosDaGestao';
import { primeiroErro, useConfirmar } from './_components/ConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { ReceberMensalidade } from './_components/ReceberMensalidade';
import type { ProximaMensalidade } from './_components/receber-mensalidade';

interface Linha { id: number; nome: string; situacao: SituacaoMensalidade; meses: number; valor_aberto: number; canal: string; proxima?: ProximaMensalidade | null }
interface Props {
  filtros: { mes: string; situacao: string; q: string };
  meses: string[];
  pode_editar: boolean;
  regra: { associacao_id: number; valor: number | null; dia: number | null; conta_id: number | null; auto: boolean } | null;
  /** Há conta bancária no Financeiro da associação (canvas AssocVazios · "sem conta bancária"). */
  tem_conta: boolean;
  kpis: { previsto: number; previsto_qtd: number; recebido: number; recebido_qtd: number; em_aberto: number; inadimplentes: number; sem_mensalidade: number };
  linhas: Linha[];
}

const MES = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' });
const rotuloMes = (m: string) => {
  const t = MES.format(new Date(`${m}-01T12:00:00`));
  return t.charAt(0).toUpperCase() + t.slice(1);
};

export default function Mensalidades({ filtros, meses, pode_editar, regra, tem_conta, kpis, linhas }: Props) {
  const [selecionadas, setSelecionadas] = useState<number[]>([]);
  const [busca, setBusca] = useState(filtros.q);
  const filtrar = (f: Partial<Props['filtros']>) => {
    const dados = { ...filtros, ...f };
    router.get('/associacoes/mensalidades', Object.fromEntries(Object.entries(dados).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  const todas = useMemo(() => linhas.map((l) => l.id), [linhas]);
  const tudo = selecionadas.length > 0 && selecionadas.length === todas.length;
  const alternar = (id: number, sim: boolean) => setSelecionadas((s) => (sim ? [...s, id] : s.filter((x) => x !== id)));
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const [erroAcao, setErroAcao] = useState<string | null>(null);
  const [recebendo, setRecebendo] = useState(false);
  const enviarLote = (acao: 'segunda_via' | 'suspender' | 'retomar') => {
    setErroAcao(null);
    router.post('/associacoes/mensalidades/lote', { acao, associadas: selecionadas }, {
      preserveScroll: true,
      onSuccess: () => setSelecionadas([]),
      onError: (e) => setErroAcao(primeiroErro(e)),
    });
  };
  const lote = (acao: 'segunda_via' | 'suspender' | 'retomar') => {
    if (acao !== 'suspender') return enviarLote(acao);
    const n = selecionadas.length;
    pedirConfirmacao({
      titulo: n === 1 ? 'Suspender a mensalidade de 1 associado?' : `Suspender a mensalidade de ${n} associados?`,
      descricao: 'A Cobrança Recorrente para de gerar as próximas mensalidades. Os títulos já gerados continuam no Financeiro.',
      rotulo: 'Suspender mensalidade',
      destrutiva: true,
      aoConfirmar: () => enviarLote('suspender'),
    });
  };
  const gerarMes = () => {
    setErroAcao(null);
    router.post('/associacoes/mensalidades/gerar', {}, { preserveScroll: true, onError: (e) => setErroAcao(primeiroErro(e)) });
  };
  const exportarUrl = `/associacoes/mensalidades/exportar?mes=${filtros.mes}${selecionadas.length ? `&ids=${selecionadas.join(',')}` : ''}`;
  // O próprio KpiCard é o botão de filtro (foco, aria-pressed e seleção do DS).
  const kpi = (chave: string) => ({ selected: filtros.situacao === chave, onClick: () => filtrar({ situacao: filtros.situacao === chave ? '' : chave }) });

  return (
    <div data-screen-label="Associação · Mensalidades">

      <div data-contract="cabecalho">
        <AssociacaoHeader
          active="mensalidades"
          title="Mensalidades"
          subtitle={`${rotuloMes(filtros.mes)} · ${moedaBR(kpis.recebido)} recebidos · ${kpis.inadimplentes} inadimplentes`}
          badges={{ mensalidades: kpis.inadimplentes }}
          actions={
            <Inline gap={2} wrap>
              <Button variant="ghost" asChild><Link href="/associacoes/mensalidades/lembretes"><Bell className="size-4" aria-hidden="true" /> Lembretes automáticos</Link></Button>
              {pode_editar && <Button onClick={gerarMes}>Gerar mensalidades do mês</Button>}
            </Inline>
          }
        />
      </div>
      {dialogoConfirmacao}
      {recebendo && <ReceberMensalidade quem={linhas.filter((l) => selecionadas.includes(l.id))} fechar={() => setRecebendo(false)} aoReceber={() => setSelecionadas([])} />}
      <Stack gap={4} className="p-4">
        <ErroDaAcao mensagem={erroAcao} onFechar={() => setErroAcao(null)} />
        <Grid fit="sm" gap={3} data-contract="kpis">
          <KpiCard {...kpi('')} label={`Previsto em ${rotuloMes(filtros.mes).split(' ')[0]?.toLowerCase()}`} value={moedaBR(kpis.previsto)} description={kpis.previsto_qtd === 1 ? '1 mensalidade' : `${kpis.previsto_qtd} mensalidades`} />
          <KpiCard {...kpi('em_dia')} label="Recebido" value={moedaBR(kpis.recebido)} description={kpis.recebido_qtd === 1 ? '1 paga' : `${kpis.recebido_qtd} pagas`} tone="success" />
          <KpiCard {...kpi('inadimplentes')} label="Em aberto" value={moedaBR(kpis.em_aberto)} description={kpis.inadimplentes === 1 ? '1 associado' : `${kpis.inadimplentes} associados`} tone="danger" />
          <KpiCard {...kpi('sem_mensalidade')} label="Sem mensalidade" value={String(kpis.sem_mensalidade)} description="gerar cobrança" tone="warning" />
        </Grid>
        <Inline gap={3} wrap align="end" data-contract="filtros">
          <Stack gap={1} className="w-full sm:w-80">
            <label htmlFor="assoc-mens-busca" className="text-sm font-medium">Buscar associado</label>
            <div className="relative">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input id="assoc-mens-busca" className="cw-input-icon-left" value={busca} onChange={(e) => setBusca(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && filtrar({ q: busca.trim() })} onBlur={() => busca !== filtros.q && filtrar({ q: busca.trim() })} />
            </div>
          </Stack>
          <Stack gap={1} className="w-full sm:w-56">
            <span className="text-sm font-medium">Mês</span>
            <Select value={filtros.mes} onValueChange={(v) => filtrar({ mes: v })}>
              <SelectTrigger aria-label="Mês da cobrança"><SelectValue /></SelectTrigger>
              <SelectContent>{meses.map((m) => <SafeSelectItem key={m} value={m}>{rotuloMes(m)}</SafeSelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Button variant="ghost" asChild><a href={exportarUrl}><Download className="size-4" aria-hidden="true" /> Exportar</a></Button>
        </Inline>

        {regra && regra.valor === null && (
          <Card className="p-4" data-contract="sem-regra"><Text size="sm" tone="muted">A associação ainda não tem valor de mensalidade. Defina valor, vencimento e a conta que recebe no <Link href="/associacoes" className="text-primary underline-offset-4 hover:underline">Painel</Link>.</Text></Card>
        )}
        {!tem_conta && <AvisoSemContaBancaria podeEditar={pode_editar} />}

        {linhas.length === 0 ? (
          filtros.situacao || filtros.q ? (
            <VazioSemResultado
              titulo={filtros.q ? `Nenhum associado com “${filtros.q}”` : 'Nenhum associado nesta situação'}
              descricao={filtros.q ? 'Confira a grafia ou busque por outro nome.' : 'Tire o filtro para ver todos os associados do mês.'}
              rotulo={filtros.q ? 'Limpar busca' : 'Ver todas'}
              onLimpar={() => { setBusca(''); filtrar({ q: '', situacao: '' }); }}
            />
          ) : (
            <VazioPrimeiraVez
              icone="users"
              titulo="Nenhum associado ativo"
              descricao="A mensalidade é de cada associado. Cadastre os associados primeiro; depois gere as mensalidades do mês."
              acao={<Button asChild><Link href="/associacoes/associadas">Ir para Associados</Link></Button>}
            />
          )
        ) : (
          <>
            <Card className="hidden p-0 md:block" data-contract="lista">
              <table className="w-full text-sm">
                <caption className="sr-only">Mensalidades dos associados</caption>
                <thead className="border-b border-border text-left text-xs text-muted-foreground">
                  <tr>
                    <th scope="col" className="w-10 p-3">{pode_editar && <Checkbox aria-label="Selecionar todas" checked={tudo} onCheckedChange={(v) => setSelecionadas(v === true ? todas : [])} />}</th>
                    <th scope="col" className="p-3">Associado</th>
                    <th scope="col" className="p-3">Mensalidade</th>
                    <th scope="col" className="p-3 text-right">Valor em aberto</th>
                    <th scope="col" className="p-3">Canal</th>
                  </tr>
                </thead>
                <tbody>
                  {linhas.map((l) => (
                    <tr key={l.id} className={l.meses > 1 ? 'border-b border-border bg-destructive/5' : 'border-b border-border'}>
                      <td className="p-3">{pode_editar && <Checkbox aria-label={`Selecionar ${l.nome}`} checked={selecionadas.includes(l.id)} onCheckedChange={(v) => alternar(l.id, v === true)} />}</td>
                      <td className="p-3"><Link href={`/associacoes/associadas/${l.id}/dossie?aba=mensalidade`} className="font-medium underline-offset-4 hover:underline">{l.nome}</Link></td>
                      <td className="p-3"><MensalidadeBadge m={l} /></td>
                      <td className="p-3 text-right tabular-nums">{moedaBR(l.valor_aberto)}</td>
                      <td className="p-3">{l.canal}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Card>
            <Stack gap={2} className="md:hidden" data-contract="lista-celular">
              {linhas.map((l) => (
                <Card key={l.id} className="p-3">
                  <Inline justify="between" align="start" gap={3}>
                    <Inline gap={2} align="start">
                      {pode_editar && <Checkbox aria-label={`Selecionar ${l.nome}`} checked={selecionadas.includes(l.id)} onCheckedChange={(v) => alternar(l.id, v === true)} />}
                      <Stack gap={1}>
                        <Link href={`/associacoes/associadas/${l.id}/dossie?aba=mensalidade`} className="font-medium">{l.nome}</Link>
                        <MensalidadeBadge m={l} />
                      </Stack>
                    </Inline>
                    <Stack gap={0} align="end">
                      <Text size="sm" weight="semibold" numeric="tabular">{moedaBR(l.valor_aberto)}</Text>
                      <Text size="xs" tone="muted">{l.canal}</Text>
                    </Stack>
                  </Inline>
                </Card>
              ))}
            </Stack>
          </>
        )}
        <Text size="sm" tone="muted">Cada linha soma os títulos de mensalidade do Financeiro da associação. Marcar como pago baixa no Financeiro o que venceu e a deste mês; suspender pausa a assinatura na Cobrança Recorrente.</Text>
      </Stack>
      {pode_editar && selecionadas.length > 0 && (
        <BulkActionBar selectedCount={selecionadas.length} onClear={() => setSelecionadas([])} label={selecionadas.length === 1 ? 'associado selecionado' : 'associados selecionados'}>
          <Button size="sm" variant="ghost" onClick={() => lote('segunda_via')}>Enviar 2ª via</Button>
          <Button size="sm" variant="ghost" onClick={() => setRecebendo(true)}>Marcar como pago</Button>
          <Button size="sm" variant="ghost" asChild><a href={exportarUrl}>Exportar</a></Button>
          <Button size="sm" variant="destructive" onClick={() => lote('suspender')}>Suspender</Button>
          <Button size="sm" variant="ghost" onClick={() => lote('retomar')}>Retomar suspensa</Button>
        </BulkActionBar>
      )}
    </div>
  );
}

Mensalidades.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Mensalidades')}>{page}</AppShellV2>;