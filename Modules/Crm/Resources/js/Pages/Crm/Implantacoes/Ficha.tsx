// @memcofre
//   tela: /crm/implantacoes/{id}
//   module: Crm
//   stories: US-CRM-109 a US-CRM-111 (ImplantacaoController@show e ações)
//   permissao: crm.implantacao.ver (ver) · crm.implantacao.editar (mexer)
//
// Ficha da implantação (PT-03 Detalhe). Charter: ./Ficha.charter.md · Casos: ./Ficha.casos.md
// A saúde e a ligação com a empresa do cliente só aparecem na empresa que opera o sistema.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, Copy, Lock, Plus, Share2 } from 'lucide-react';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { Grid, Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmMini, CrmPilula, type TomPilula } from '../_components/CrmBlocos';
import { crmJson } from '../_components/crmJson';
import { Campo, CrmCorpo, Escolha } from '../_components/vendas';
import { brl, copiar, dataHora, inteiro, useEnviar, type Opcao } from '../_components/vendasUtil';
import { SITUACAO_DA_IMPLANTACAO as SITUACAO } from './_components/situacao';
import { Registros, type Registro } from './_components/Registros';
import { Aulas, type Trilhas } from '../_components/Aulas';

interface Tarefa { id: number; chave: string; fase: string; titulo: string; de_quem: 'equipe' | 'cliente'; dias: number; depende_de: string | null; prazo: string | null; atrasada: boolean; feita: boolean; feita_em: string | null; feita_por_nome: string | null; responsavel: string | null; liberada: boolean }
interface Saude { nivel: 'bem' | 'atencao' | 'risco' | 'sem_dados'; motivos: string[]; primeiro_uso: string | null; ultimo_uso: string | null; vendas_30: number; vendas_30_antes: number; chamados_abertos: number; pagamento: string; dias_ate_usar: number | null }
interface Props {
  implantacao: {
    id: number; titulo: string; ramo: string; situacao: string; inicio: string; prazo: string | null; prometido: string | null; pausa: { desde: string; de: string; motivo: string } | null; dias_pausada_cliente: number; entrou_em_uso: string | null; aceita_por: string | null;
    concluida_em: string | null; negocio_id: number | null; empresa_id: number | null; primeiros_passos?: boolean; tem_link: boolean; cliente: { id: number; nome: string; telefone: string | null; email: string | null }; responsavel_id: string;
  };
  tarefas: Tarefa[]; registros: Registro[]; horas: { vendidas: number; gastas: number; valor_vendido: number; custo_da_hora: number; custo: number; lucro: number }; rede: Array<{ id: number; titulo: string; situacao: string; rede_de_id: number | null }>;
  trilhas: Trilhas; saude?: Saude | null; equipe: Opcao[]; pode_editar: boolean; operadora: boolean; funcoes: Record<string, boolean>;
}
type Acao = 'pausar' | 'inicio' | 'em_uso' | 'aceitar_fase' | 'encerrar' | 'cancelar' | 'ligar_empresa';

const SAUDE: Record<Saude['nivel'], [string, TomPilula]> = { bem: ['Vai bem', 'ok'], atencao: ['Pede atenção', 'warn'], risco: ['Em risco', 'neg'], sem_dados: ['Sem dados', 'mute'] };

export default function ImplantacaoFicha({ implantacao: i, tarefas, registros, horas, rede, trilhas, saude, equipe, pode_editar, operadora, funcoes }: Props) {
  const { ocupado, enviar } = useEnviar();
  const [acao, setAcao] = useState<{ qual: Acao; fase?: string } | null>(null);
  const [nova, setNova] = useState(false);
  const [link, setLink] = useState<string | null>(null);
  const viva = i.situacao === 'andamento' || i.situacao === 'pausada';
  const mexe = pode_editar && viva;
  const fases = [...new Set(tarefas.map((t) => t.fase))];
  const feitas = tarefas.filter((t) => t.feita).length;
  const nomeDa = (chave: string | null) => tarefas.find((t) => t.chave === chave)?.titulo;
  const [rotulo, tom] = SITUACAO[i.situacao] ?? [i.situacao, 'mute' as const];
  const agir = (qual: string, x: Record<string, unknown> = {}, pronto?: () => void) => enviar('post', `/crm/implantacoes/${i.id}/acao`, { acao: qual, ...x }, pronto);
  const gerarLink = async () => {
    const r = await crmJson<{ url: string }>(`/crm/implantacoes/${i.id}/link`, 'POST');
    if (r.ok && r.dados) setLink(r.dados.url);
    else toast.error(r.msg ?? 'Não foi possível gerar o link.');
  };

  return (
    <Stack gap={0}>
      <CrmCabecalho aba="Implantação" acoes={<Button asChild variant="outline" size="sm"><Link href="/crm/implantacoes"><ArrowLeft aria-hidden /> Todas</Link></Button>} />
      <CrmCorpo>
      <section className="rounded-lg border bg-card p-4 shadow-sm" data-contract="ficha-topo">
        <Inline justify="between" align="start" gap={4} wrap>
          <div className="min-w-0">
            <Inline gap={2} wrap><h2 className="m-0 text-xl font-semibold leading-tight [text-wrap:balance]">{i.titulo}</h2><CrmPilula tom={tom}>{rotulo}</CrmPilula></Inline>
            <p className="m-0 mt-1 text-sm text-muted-foreground">{[i.cliente.nome, i.ramo, i.cliente.telefone].filter(Boolean).join(' · ')}</p>
            <dl className="m-0 mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm [&_dd]:m-0 [&_dd]:tabular-nums [&_dt]:text-xs [&_dt]:text-muted-foreground">
              <div><dt>Começou em</dt><dd>{dataHora(i.inicio).slice(0, 10)}</dd></div>
              <div><dt>{i.concluida_em ? 'Encerrada em' : 'Termina em'}</dt><dd>{i.concluida_em ? `${i.concluida_em}, aceita por ${i.aceita_por}` : i.prazo ?? 'Sem prazo'}</dd></div>
              {i.dias_pausada_cliente > 0 && <div><dt>Parada pelo cliente</dt><dd>{i.dias_pausada_cliente} dias úteis</dd></div>}
              {i.entrou_em_uso && <div><dt>Em uso desde</dt><dd>{i.entrou_em_uso}</dd></div>}
            </dl>
          </div>
          {pode_editar && (
            <Inline gap={2} wrap data-contract="ficha-acoes">
              {funcoes.link_da_implantacao && viva && <Button variant="outline" size="sm" onClick={gerarLink}><Share2 aria-hidden /> Link do cliente</Button>}
              {i.situacao === 'andamento' && <Button variant="outline" size="sm" onClick={() => setAcao({ qual: 'pausar' })}>Pausar</Button>}
              {i.situacao === 'pausada' && <Button size="sm" disabled={ocupado} onClick={() => agir('retomar')}>Retomar</Button>}
              {viva && <Button variant="outline" size="sm" onClick={() => setAcao({ qual: 'inicio' })}>Mudar o início</Button>}
              {funcoes.primeiros_90_dias && !i.entrou_em_uso && i.situacao !== 'cancelada' && <Button variant="outline" size="sm" onClick={() => setAcao({ qual: 'em_uso' })}>Começou a usar</Button>}
              {viva && <Button size="sm" disabled={tarefas.length === 0 || feitas < tarefas.length} title={feitas < tarefas.length ? 'Faltam tarefas' : undefined} onClick={() => setAcao({ qual: 'encerrar' })}>Encerrar com aceite</Button>}
              {viva && <Button variant="ghost" size="sm" onClick={() => setAcao({ qual: 'cancelar' })}>Cancelar</Button>}
            </Inline>
          )}
        </Inline>
        <div role="progressbar" aria-label="Tarefas feitas" aria-valuemin={0} aria-valuemax={tarefas.length} aria-valuenow={feitas} className="mt-4 h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${tarefas.length ? (feitas * 100) / tarefas.length : 0}%` }} /></div>
        <p className="m-0 mt-1 text-xs text-muted-foreground tabular-nums">{feitas} de {tarefas.length} tarefas feitas</p>
        {i.pausa && <p role="status" className="m-0 mt-3 rounded-md border border-warning/40 bg-warning/10 p-3 text-sm">Pausada desde {i.pausa.desde}, {i.pausa.de === 'cliente' ? 'esperando o cliente' : 'por nossa conta'}: {i.pausa.motivo}. {i.pausa.de === 'cliente' ? 'O prazo anda junto.' : 'O prazo não muda.'}</p>}
      </section>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(300px,1fr)]">
        <Stack gap={4} className="min-w-0">
          <CrmCartao data-contract="ficha-tarefas" titulo="Tarefas" acao={mexe ? <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setNova(true)}><Plus aria-hidden /> Tarefa</Button> : undefined}>
            <Stack gap={5}>
              {fases.map((f) => {
                const da = tarefas.filter((t) => t.fase === f);
                const pronta = da.every((t) => t.feita);
                return (
                  <section key={f} aria-label={f}>
                    <Inline justify="between" gap={2}><h4 className="m-0 text-sm font-semibold">{f} <span className="font-normal text-muted-foreground">{da.filter((t) => t.feita).length}/{da.length}</span></h4>
                      {mexe && pronta && !registros.some((r) => r.tipo === 'aceite' && r.titulo.includes(f)) && <Button variant="ghost" size="sm" className={CRM_BOTAO} onClick={() => setAcao({ qual: 'aceitar_fase', fase: f })}>Registrar aceite</Button>}
                    </Inline>
                    <ul className="m-0 mt-1 list-none divide-y divide-border p-0">
                      {da.map((t) => (
                        <Inline asChild key={t.id} align="start" gap={3} className="py-2"><li>
                          <Checkbox className="mt-0.5" aria-label={t.titulo} checked={t.feita} disabled={!mexe || ocupado || (!t.feita && !t.liberada)} onCheckedChange={(v) => enviar('post', `/crm/implantacoes/${i.id}/tarefas/${t.id}`, { feita: v === true })} />
                          <span className="min-w-0 flex-1 text-sm"><span className={t.feita ? 'text-muted-foreground' : undefined}>{t.titulo}</span>
                            <span className="block text-xs text-muted-foreground">
                              {t.feita ? `Feita em ${t.feita_em}${t.feita_por_nome ? ` por ${t.feita_por_nome}` : ''}` : !t.liberada ? <><Lock className="mr-1 inline size-3" aria-hidden />Depende de: {nomeDa(t.depende_de) ?? t.depende_de}</> : t.prazo ? `Até ${t.prazo}` : ''}
                            </span></span>
                          <Inline gap={1} wrap justify="end">{t.atrasada && <CrmPilula tom="neg">atrasada</CrmPilula>}<CrmPilula tom={t.de_quem === 'cliente' ? 'info' : 'mute'}>{t.de_quem === 'cliente' ? 'cliente' : t.responsavel ?? 'equipe'}</CrmPilula></Inline>
                        </li></Inline>
                      ))}
                    </ul>
                  </section>
                );
              })}
            </Stack>
          </CrmCartao>
          <Registros implantacaoId={i.id} registros={registros} trilhas={trilhas} equipe={equipe} podeEditar={pode_editar} />
          {trilhas.length > 0 && <CrmCartao data-contract="ficha-aulas" titulo="Aulas e perguntas comuns"><Aulas trilhas={trilhas} /></CrmCartao>}
        </Stack>

        <Stack gap={4} className="min-w-0">
          {i.prometido && <CrmCartao data-contract="ficha-prometido" titulo="Prometido na venda"><p className="m-0 whitespace-pre-line text-sm">{i.prometido}</p></CrmCartao>}
          <CrmCartao data-contract="ficha-horas" titulo="Horas">
            <CrmMini linhas={[['Vendidas', `${horas.vendidas.toLocaleString('pt-BR')} h`], ['Gastas', <span key="g" className={horas.vendidas > 0 && horas.gastas > horas.vendidas ? 'text-destructive' : undefined}>{horas.gastas.toLocaleString('pt-BR')} h</span>], ['Vendido', brl(horas.valor_vendido)], ...(horas.custo_da_hora > 0 ? [['Custo das horas', brl(horas.custo)], ['Sobra', brl(horas.lucro)]] : [])]} />
            {horas.custo_da_hora <= 0 && <p className="m-0 mt-3 text-xs text-muted-foreground">Para ver o custo e a sobra, ponha o custo da hora em Ajustes de venda.</p>}
          </CrmCartao>
          {saude !== null && funcoes.primeiros_90_dias && operadora && (
            <DeferredComErro data="saude" titulo="Não foi possível carregar o uso do cliente." fallback={<Skeleton className="h-40 w-full" />}>
              {saude && (
                <CrmCartao data-contract="ficha-saude" titulo="Como o cliente está" acao={<CrmPilula tom={SAUDE[saude.nivel][1]}>{SAUDE[saude.nivel][0]}</CrmPilula>}>
                  {saude.motivos.length > 0 && <ul className="m-0 mb-3 list-disc pl-5 text-sm">{saude.motivos.map((m) => <li key={m}>{m}</li>)}</ul>}
                  {i.empresa_id ? <CrmMini linhas={[['Primeiro uso', saude.primeiro_uso ? dataHora(saude.primeiro_uso) : 'Ainda não'], ['Da venda ao uso', saude.dias_ate_usar === null ? '—' : `${saude.dias_ate_usar} dias`], ['Último uso', saude.ultimo_uso ? dataHora(saude.ultimo_uso) : '—'], ['Lançamentos em 30 dias', `${inteiro(saude.vendas_30)} (antes ${inteiro(saude.vendas_30_antes)})`], ['Chamados abertos', inteiro(saude.chamados_abertos)]]} />
                    : pode_editar && <Button variant="outline" size="sm" onClick={() => setAcao({ qual: 'ligar_empresa' })}>Ligar à empresa do cliente</Button>}
                  {i.empresa_id && pode_editar && (
                    <Inline asChild justify="between" gap={3} className="mt-3 text-sm"><label htmlFor="f-passos"><span>Mostrar os primeiros passos na tela inicial do cliente</span>
                      <Switch id="f-passos" checked={!!i.primeiros_passos} disabled={ocupado} onCheckedChange={(v) => enviar('post', `/crm/implantacoes/${i.id}/acao`, { acao: 'primeiros_passos', mostrar: v })} /></label></Inline>
                  )}
                </CrmCartao>
              )}
            </DeferredComErro>
          )}
          {rede.length > 0 && (
            <CrmCartao data-contract="ficha-rede" titulo="Outras lojas da rede">
              <ul className="m-0 list-none divide-y divide-border p-0 text-sm">{rede.map((r) => <Inline asChild key={r.id} justify="between" gap={2} className="py-2"><li><Link className="text-primary underline-offset-4 hover:underline" href={`/crm/implantacoes/${r.id}`}>{r.titulo}</Link><CrmPilula tom={SITUACAO[r.situacao]?.[1]}>{SITUACAO[r.situacao]?.[0] ?? r.situacao}</CrmPilula></li></Inline>)}</ul>
            </CrmCartao>
          )}
          {i.negocio_id && funcoes.negocio_completo && <Link href={`/crm/negocios/${i.negocio_id}`} className="text-sm text-primary underline-offset-4 hover:underline">Abrir o negócio que deu origem</Link>}
        </Stack>
      </div>

      {acao && <FazerAcao acao={acao.qual} fase={acao.fase} ocupado={ocupado} onFechar={() => setAcao(null)} onConfirmar={(x) => agir(acao.qual, { fase: acao.fase, ...x }, () => setAcao(null))} />}
      {nova && <NovaTarefa id={i.id} fases={fases} tarefas={tarefas} onFechar={() => setNova(false)} />}
      {link && (
        <CrmGaveta titulo="Link do cliente" subtitulo="Mostra o andamento e as tarefas dele. Não mostra horas, valores nem anotações." onFechar={() => setLink(null)} rodape={<Button onClick={() => copiar(link, 'Link copiado.')}><Copy aria-hidden /> Copiar</Button>}>
          <Stack gap={2} className="px-[18px] pb-4"><Input aria-label="Link do cliente" readOnly value={link} onFocus={(e) => e.target.select()} /><p className="m-0 text-xs text-muted-foreground">Quem manda é você. O link anterior deixou de valer.</p></Stack>
        </CrmGaveta>
      )}
      </CrmCorpo>
    </Stack>
  );
}

const TEXTO: Record<Acao, [string, string, string]> = {
  pausar: ['Pausar a implantação', 'Diga quem parou: se foi o cliente, o prazo anda junto; se fomos nós, não.', 'Pausar'],
  inicio: ['Mudar o início', 'Os prazos são refeitos a partir da nova data.', 'Mudar'],
  em_uso: ['O cliente começou a usar', 'Marca os contatos de 7, 30, 60 e 90 dias para o responsável.', 'Confirmar'],
  aceitar_fase: ['Aceite da fase', 'Quem do cliente disse que esta fase está certa?', 'Registrar aceite'],
  encerrar: ['Encerrar com aceite', 'Quem do cliente disse que está tudo certo?', 'Encerrar'],
  cancelar: ['Cancelar a implantação', 'As tarefas e os registros continuam guardados.', 'Cancelar implantação'],
  ligar_empresa: ['Ligar à empresa do cliente', 'Com a ligação, dá para ver se o cliente está usando o sistema.', 'Ligar'],
};

function FazerAcao({ acao, fase, ocupado, onFechar, onConfirmar }: { acao: Acao; fase?: string; ocupado: boolean; onFechar: () => void; onConfirmar: (x: Record<string, unknown>) => void }) {
  const [titulo, sub, botao] = TEXTO[acao];
  const [x, setX] = useState({ de: 'cliente', motivo: '', data: '', quem: '', empresa_id: '' });
  const pedeMotivo = acao === 'pausar' || acao === 'cancelar';
  const pedeData = acao === 'inicio' || acao === 'em_uso';
  const pedeQuem = acao === 'aceitar_fase' || acao === 'encerrar';
  const falta = (pedeMotivo && !x.motivo.trim()) || (pedeData && !x.data) || (pedeQuem && x.quem.trim().length < 3) || (acao === 'ligar_empresa' && !x.empresa_id);
  const corpo = { ...(pedeMotivo ? { motivo: x.motivo } : {}), ...(acao === 'pausar' ? { de: x.de } : {}), ...(pedeData ? { data: x.data } : {}), ...(pedeQuem ? { quem: x.quem } : {}), ...(acao === 'ligar_empresa' ? { empresa_id: Number(x.empresa_id) } : {}) };
  return (
    <CrmGaveta titulo={fase ? `${titulo}: ${fase}` : titulo} subtitulo={sub} onFechar={onFechar} rodape={<><Button variant="outline" onClick={onFechar}>Voltar</Button><Button variant={acao === 'cancelar' ? 'destructive' : 'default'} disabled={ocupado || falta} onClick={() => onConfirmar(corpo)}>{ocupado ? 'Salvando…' : botao}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        {acao === 'pausar' && <Campo id="a-de" rotulo="Quem parou"><Escolha id="a-de" valor={x.de} opcoes={[{ value: 'cliente', label: 'O cliente' }, { value: 'equipe', label: 'A nossa equipe' }]} aoMudar={(v) => setX({ ...x, de: v })} /></Campo>}
        {pedeMotivo && <Campo id="a-motivo" rotulo="Motivo"><Input id="a-motivo" maxLength={500} value={x.motivo} onChange={(e) => setX({ ...x, motivo: e.target.value })} /></Campo>}
        {pedeData && <Campo id="a-data" rotulo="Data"><Input id="a-data" type="date" value={x.data} onChange={(e) => setX({ ...x, data: e.target.value })} /></Campo>}
        {pedeQuem && <Campo id="a-quem" rotulo="Nome de quem aceitou"><Input id="a-quem" maxLength={120} value={x.quem} onChange={(e) => setX({ ...x, quem: e.target.value })} /></Campo>}
        {acao === 'ligar_empresa' && <Campo id="a-empresa" rotulo="Número da empresa no sistema"><Input id="a-empresa" type="number" min={1} value={x.empresa_id} onChange={(e) => setX({ ...x, empresa_id: e.target.value })} /></Campo>}
      </Stack>
    </CrmGaveta>
  );
}

function NovaTarefa({ id, fases, tarefas, onFechar }: { id: number; fases: string[]; tarefas: Tarefa[]; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [f, setF] = useState({ titulo: '', fase: fases.at(-1) ?? 'Extra', de_quem: 'equipe', dias: 1, depende_de: '' });
  return (
    <CrmGaveta titulo="Acrescentar tarefa" onFechar={onFechar} rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !f.titulo.trim()} onClick={() => enviar('post', `/crm/implantacoes/${id}/tarefas`, { ...f, depende_de: f.depende_de || null }, onFechar)}>{ocupado ? 'Salvando…' : 'Acrescentar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Campo id="nt-titulo" rotulo="O que fazer" erro={erros.titulo}><Input id="nt-titulo" maxLength={191} value={f.titulo} onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
        <Grid cols={2} gap={3}>
          <Campo id="nt-fase" rotulo="Fase"><Escolha id="nt-fase" valor={f.fase} opcoes={fases.map((x) => ({ value: x, label: x }))} aoMudar={(v) => setF({ ...f, fase: v })} /></Campo>
          <Campo id="nt-quem" rotulo="De quem é"><Escolha id="nt-quem" valor={f.de_quem} opcoes={[{ value: 'equipe', label: 'Da equipe' }, { value: 'cliente', label: 'Do cliente' }]} aoMudar={(v) => setF({ ...f, de_quem: v })} /></Campo>
          <Campo id="nt-dias" rotulo="Dias úteis" erro={erros.dias}><Input id="nt-dias" type="number" min={1} max={120} value={f.dias} onChange={(e) => setF({ ...f, dias: Number(e.target.value) })} /></Campo>
        </Grid>
        <Campo id="nt-depende" rotulo="Só depois de"><Escolha id="nt-depende" valor={f.depende_de} vazio="Nada" opcoes={tarefas.map((t) => ({ value: t.chave, label: t.titulo }))} aoMudar={(v) => setF({ ...f, depende_de: v })} /></Campo>
      </Stack>
    </CrmGaveta>
  );
}

ImplantacaoFicha.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
