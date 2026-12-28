// @memcofre
//   tela: /crm/negocios/{id}
//   module: Crm
//   stories: US-CRM-100 · US-CRM-103 a US-CRM-108 (NegocioController@show)
//   permissao: crm.funil.ver (ver) · crm.funil.editar (mexer) · crm.vendas.gerir (aprovar, mensalidade, passar adiante)
//
// Página do negócio (PT-03 Detalhe). Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Abre só com a função "Negócio completo" ligada na empresa; cada cartão extra depende da função dele.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { ArrowLeft } from 'lucide-react';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CrmGaveta, CrmPilula } from '../_components/CrmBlocos';
import { Campo, CrmCorpo, Escolha } from '../_components/vendas';
import { brl, dataHora, useEnviar, type Opcao } from '../_components/vendasUtil';
import { FecharNegocio } from '../Funil/_components/FecharNegocio';
import { TarefasDoNegocio } from './_components/TarefasDoNegocio';
import { DadosDoNegocio, PerguntasDoNegocio, PessoasDoNegocio, type PerguntasDoRamo } from './_components/DadosDoNegocio';
import { ContratoDoNegocio, PropostasDoNegocio } from './_components/PropostaEContrato';
import { AjudaParaVender, HistoriaDoNegocio, RoteiroDaDemonstracao } from './_components/AjudaEHistoria';
import type { Ajuda, Contrato, EtapaDoNegocio, Evento, GanhoPrevisto, NegocioCompleto, Pessoa, Proposta, Roteiro, Tarefa } from './_components/tipos';

interface Props {
  negocio: NegocioCompleto; etapas: EtapaDoNegocio[]; motivos: Record<string, string>; tipos_de_tarefa: Record<string, string>; perguntas: PerguntasDoRamo; ramos: Record<string, string>; equipe: Opcao[];
  pode_editar: boolean; pode_gerir: boolean; funcoes: Record<string, boolean>; historia?: Evento[]; tarefas?: Tarefa[]; pessoas: Pessoa[]; propostas: Proposta[]; contrato: Contrato | null; implantacao_id: number | null; ajuda: Ajuda; roteiro: Roteiro | null; ganho?: GanhoPrevisto | null; veio_de?: string | null; eu: number;
}

export default function NegocioIndex(p: Props) {
  const { negocio: n, etapas, funcoes } = p;
  const { ocupado, enviar } = useEnviar();
  const [fechar, setFechar] = useState<EtapaDoNegocio | null>(null);
  const [reabrir, setReabrir] = useState(false);
  const atual = etapas.find((e) => e.id === n.etapa);
  const terminado = !!atual?.terminal;
  const mover = (e: EtapaDoNegocio, extra: Record<string, unknown> = {}) => enviar('post', `/crm/negocios/${n.id}/etapa`, { etapa: e.id, ...extra }, () => setFechar(null));

  return (
    <Stack gap={0}>
      <CrmCabecalho aba="Negócio" acoes={<Button asChild variant="outline" size="sm"><Link href={n.funil_id ? `/crm/funil?funil=${n.funil_id}` : '/crm/funil'}><ArrowLeft aria-hidden /> Voltar ao funil</Link></Button>} />
      <CrmCorpo>
      <section className="rounded-lg border bg-card p-4 shadow-sm" data-contract="negocio-topo">
        <Inline justify="between" align="start" gap={4} wrap>
          <div className="min-w-0">
            <h2 className="m-0 text-xl font-semibold leading-tight [text-wrap:balance]">{n.titulo}</h2>
            <p className="m-0 mt-1 text-sm text-muted-foreground">{n.contato?.nome ?? 'Sem cliente'}</p>
          </div>
          <dl className="m-0 grid grid-cols-[auto_auto] gap-x-6 sm:text-right">
            <div><dt className="text-xs text-muted-foreground">Fecha em</dt><dd className="m-0 text-base leading-8 tabular-nums">{n.fechamento_previsto ? dataHora(n.fechamento_previsto).slice(0, 10) : 'Sem data'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">{n.valor_confirmado ? 'Valor confirmado' : 'Valor estimado'}</dt><dd className="m-0 font-mono text-2xl leading-tight tabular-nums">{brl(n.valor)}</dd></div>
          </dl>
        </Inline>
        <Inline gap={2} wrap className="mt-4" role="group" aria-label="Etapa do negócio" data-contract="negocio-etapas">
          {etapas.map((e) => (
            <Button key={e.id} size="sm" variant={e.id === n.etapa ? 'default' : 'outline'} aria-current={e.id === n.etapa ? 'step' : undefined}
              disabled={!p.pode_editar || ocupado || terminado || e.id === n.etapa} className={e.id === n.etapa ? 'disabled:opacity-100' : undefined}
              onClick={() => (e.terminal ? setFechar(e) : mover(e))}>{e.rotulo}</Button>
          ))}
          {terminado && p.pode_editar && <Button size="sm" variant="ghost" onClick={() => setReabrir(true)}>Foi engano, reabrir</Button>}
        </Inline>
        {(n.motivo_perda || p.implantacao_id) && (
          <Inline gap={3} wrap className="mt-3 text-sm">
            {n.motivo_perda && <CrmPilula tom="neg">Perdido: {n.motivo_perda.toLowerCase()}</CrmPilula>}
            {p.implantacao_id && <Link href={`/crm/implantacoes/${p.implantacao_id}`} className="text-primary underline-offset-4 hover:underline">Abrir a implantação</Link>}
          </Inline>
        )}
      </section>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(300px,1fr)]">
        <Stack gap={4} className="min-w-0">
          <DeferredComErro data="tarefas" titulo="Não foi possível carregar as tarefas." fallback={<Skeleton className="h-32 w-full" />}>
            <TarefasDoNegocio negocioId={n.id} tarefas={p.tarefas ?? []} tipos={p.tipos_de_tarefa} equipe={p.equipe} responsavelId={n.responsavel_id} podeEditar={p.pode_editar} />
          </DeferredComErro>
          {funcoes.proposta_com_itens && <PropostasDoNegocio negocioId={n.id} propostas={p.propostas} podeEditar={p.pode_editar} podeGerir={p.pode_gerir} aberto={!terminado} eu={p.eu} />}
          {p.contrato && <ContratoDoNegocio negocioId={n.id} c={p.contrato} podeEditar={p.pode_editar} podeGerir={p.pode_gerir} comMensalidade={!!funcoes.mensalidade_do_contrato} />}
          <DeferredComErro data="historia" titulo="Não foi possível carregar a história." fallback={<Skeleton className="h-48 w-full" />}>
            <HistoriaDoNegocio negocioId={n.id} historia={p.historia ?? []} etapas={etapas} podeEditar={p.pode_editar} />
          </DeferredComErro>
        </Stack>
        <Stack gap={4} className="min-w-0">
          <DadosDoNegocio n={n} equipe={p.equipe} podeEditar={p.pode_editar} />
          <AjudaParaVender key={`${n.etapa}-${n.versao}`} negocioId={n.id} ajuda={p.ajuda} aberto={!terminado} comIa={!!funcoes.ajuda_da_ia} podeEditar={p.pode_editar} />
          {p.roteiro && (p.tarefas ?? []).some((t) => t.demonstracao && !t.feita_em) && <RoteiroDaDemonstracao r={p.roteiro} />}
          <PerguntasDoNegocio n={n} ramos={p.ramos} perguntas={p.perguntas} podeEditar={p.pode_editar} />
          <PessoasDoNegocio negocioId={n.id} versao={n.versao} pessoas={p.pessoas} podeEditar={p.pode_editar} />
        </Stack>
      </div>

      {fechar && (
        <FecharNegocio titulo={n.titulo} ganho={fechar.id === 'ganho'} rotulo={fechar.rotulo} motivos={p.motivos} pedePrometido={!!funcoes.fechamento} previsto={p.ganho} ocupado={ocupado}
          onFechar={() => setFechar(null)} onConfirmar={(d) => mover(fechar, { motivo: d.motivo, texto: d.razao, prometido: d.prometido })} />
      )}
      {reabrir && <Reabrir negocioId={n.id} etapas={etapas.filter((e) => !e.terminal)} veioDe={p.veio_de} onFechar={() => setReabrir(false)} />}
      </CrmCorpo>
    </Stack>
  );
}

function Reabrir({ negocioId, etapas, veioDe, onFechar }: { negocioId: number; etapas: EtapaDoNegocio[]; veioDe?: string | null; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [etapa, setEtapa] = useState((etapas.find((e) => e.id === veioDe) ?? etapas.at(-1))?.id ?? '');
  const [motivo, setMotivo] = useState('');
  return (
    <CrmGaveta titulo="Reabrir negócio" subtitulo="Fica na história quem reabriu e por quê." onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !motivo.trim() || !etapa} onClick={() => enviar('post', `/crm/negocios/${negocioId}/reabrir`, { etapa, motivo }, onFechar)}>{ocupado ? 'Reabrindo…' : 'Reabrir'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="r-etapa" rotulo="Volta para a etapa"><Escolha id="r-etapa" valor={etapa} opcoes={etapas.map((e) => ({ value: e.id, label: e.rotulo }))} aoMudar={setEtapa} /></Campo>
        <Campo id="r-motivo" rotulo="Por que reabrir?"><Input id="r-motivo" maxLength={500} value={motivo} onChange={(e) => setMotivo(e.target.value)} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}

NegocioIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
