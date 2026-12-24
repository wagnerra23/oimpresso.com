// As funções da oficina dentro do detalhe da OS. Cada seção só existe com a função dela ligada na empresa.
import { MoreHorizontal } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { cn } from '@/Lib/utils';
import Secao from '../../ServiceOrders/_components/detalhe/Secao';
import type { DetalheOs } from '../../ServiceOrders/_components/detalhe/tipos';
import type { ServiceOrderItemDto } from '../../ServiceOrders/_components/ServiceOrderItemRow';
import type { Acao } from './AcaoDialog';
import { acoesDaOs, acoesDoItem } from './acoesDaOs';
import { pedir } from './api';
import { dia, diaHora, duracao, reais, sim, type EventoDaOs, type FichaDoItem, type RecursosDaOs } from './tipos';

type Fato = [rotulo: string, valor: ReactNode, alerta?: boolean];
interface Props { os: DetalheOs; d: RecursosDaOs; abrir: (a: Acao) => void }

function Fatos({ fatos }: { fatos: Array<Fato | null | false> }) {
  const conhecidos = fatos.filter((f): f is Fato => Array.isArray(f) && f[1] !== null && f[1] !== undefined && f[1] !== '');
  if (conhecidos.length === 0) return null;
  return (
    <Grid asChild gap={3} className="mb-3 grid-cols-2 sm:grid-cols-3">
      <dl>
        {conhecidos.map(([rotulo, valor, alerta]) => (
          <div key={rotulo} className="min-w-0">
            <dt className="text-xs text-muted-foreground">{rotulo}</dt>
            <dd className={cn('break-words tabular-nums text-foreground', alerta && 'font-medium text-warning-fg')}>{valor}</dd>
          </div>
        ))}
      </dl>
    </Grid>
  );
}

function Botoes({ acoes, abrir }: { acoes: Array<[string, Acao] | null | false>; abrir: (a: Acao) => void }) {
  const lista = acoes.filter((a): a is [string, Acao] => Array.isArray(a));
  if (lista.length === 0) return null;
  return (
    <Inline wrap gap={2}>
      {lista.map(([rotulo, acao]) => <Button key={rotulo} type="button" size="sm" variant="outline" onClick={() => abrir(acao)}>{rotulo}</Button>)}
    </Inline>
  );
}

const CONDICAO = { original: 'original', paralela: 'paralela', recondicionada: 'recondicionada', usada: 'usada' };
const VELHA = { entregue: 'velha entregue ao cliente', dispensada: 'cliente dispensou a velha', casco: 'velha vai como casco', descarte: 'velha para descarte' };

/** O que vale saber do item, em poucas palavras. O que pede atenção vem primeiro e com outra cor. */
export function notasDoItem(item: ServiceOrderItemDto, f: FichaDoItem, d: RecursosDaOs, hoje = new Date()): { alerta: string[]; normal: string[] } {
  const alerta: string[] = [];
  const normal: string[] = [];
  const iso = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
  const falta = d.faltas?.find((x) => x.item === item.id && f.origem !== 'encomenda');
  const t = d.tempos?.find((x) => x.item === item.id);
  const rodando = d.andamento.filter((x) => x.item === item.id).map((x) => d.nomes.pessoas[x.user_id]).filter(Boolean);
  if (sim(f.seguranca)) normal.push('segurança');
  if (falta) alerta.push(`faltam ${falta.faltou.toLocaleString('pt-BR')} no estoque`);
  if (f.origem === 'cliente') normal.push('peça do cliente');
  if (f.condicao) normal.push(CONDICAO[f.condicao]);
  if (!f.recebido_em && (f.origem === 'encomenda' || (item.tipo === 'servico_terceiro' && f.previsto_para))) {
    const atrasada = !!f.previsto_para && f.previsto_para.slice(0, 10) < iso;
    (atrasada ? alerta : normal).push(f.previsto_para ? `${atrasada ? 'era para' : 'chega em'} ${dia(f.previsto_para).slice(0, 5)}` : 'encomendada, sem data');
  }
  if (f.recebido_em) normal.push(`chegou em ${dia(f.recebido_em).slice(0, 5)}`);
  if (Number(f.reservado_qtd) > 0) normal.push('separada');
  if (f.defeito_em) alerta.push('veio com defeito');
  if (Number(f.casco_valor) > 0 && !f.casco_devolvido_em) alerta.push('casco por devolver');
  if (rodando.length > 0) normal.push(`em andamento: ${rodando.join(', ')}`);
  else if (f.mecanico_id) normal.push(d.nomes.pessoas[f.mecanico_id] ?? '');
  if (t) (t.estourou ? alerta : normal).push(t.feito > 0 ? `${duracao(t.feito)} de ${duracao(t.previsto)}` : `previsto ${duracao(t.previsto)}`);
  if (f.garantia_dias || f.garantia_km) normal.push(`garantia de ${[f.garantia_dias ? `${f.garantia_dias} dias` : '', f.garantia_km ? `${f.garantia_km.toLocaleString('pt-BR')} km` : ''].filter(Boolean).join(' ou ')}`);
  if (f.cobrado_em) normal.push('já cobrado');
  if (f.peca_velha) normal.push(VELHA[f.peca_velha]);
  if (f.posicao) normal.push(f.posicao);
  if (f.numero_serie) normal.push(`série ${f.numero_serie}`);
  return { alerta, normal: normal.filter(Boolean) };
}

export function NotasDoItem({ item, d }: { item: ServiceOrderItemDto; d: RecursosDaOs }) {
  const f = d.itens.find((i) => i.id === item.id)?.ficha;
  if (!f) return null;
  const { alerta, normal } = notasDoItem(item, f, d);
  if (alerta.length + normal.length === 0) return null;
  return (
    <p className="mt-0.5 text-xs text-muted-foreground" data-testid={`item-notas-${item.id}`}>
      {alerta.length > 0 ? <span className="font-medium text-warning-fg">{alerta.join(' · ')}</span> : null}
      {alerta.length > 0 && normal.length > 0 ? ' · ' : null}
      {normal.join(' · ')}
    </p>
  );
}

export function MenuDoItem({ osId, item, d, abrir }: { osId: number; item: ServiceOrderItemDto; d: RecursosDaOs; abrir: (a: Acao) => void }) {
  const f = d.itens.find((i) => i.id === item.id)?.ficha;
  const acoes = f ? acoesDoItem(osId, item, f, d) : [];
  if (acoes.length === 0) return null;
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button type="button" size="icon" variant="ghost" className="size-7 text-muted-foreground" aria-label={`Mais ações de ${item.descricao}`}>
          <MoreHorizontal className="size-4" aria-hidden />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        {/* Espera o menu fechar: dois donos do foco ao mesmo tempo travam a tela. */}
        {acoes.map(({ rotulo, acao }) => <DropdownMenuItem key={rotulo} onSelect={() => setTimeout(() => abrir(acao), 0)}>{rotulo}</DropdownMenuItem>)}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

/** Botões da seção Peças e mão de obra. */
export function AcoesDasPecas({ os, d, abrir }: Props) {
  const [buscando, setBuscando] = useState(false);
  if (d.fechada) return null;
  const a = acoesDaOs(os, d);
  const pecas = d.recursos.includes('pecas') && (os.items ?? []).some((i) => i.tipo === 'peca' && i.product_id !== null);
  const abrirServicos = async () => {
    setBuscando(true);
    try {
      const { servicos } = await pedir<{ servicos: Array<{ id: number; nome: string; total: number | null }> }>('servicos');
      if (servicos.length === 0) toast.info('Nenhum serviço pronto cadastrado. Cadastre em Gestão, Serviços prontos.');
      else abrir(a.servicoPronto(servicos));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Não foi possível buscar os serviços.');
    } finally {
      setBuscando(false);
    }
  };
  if (!pecas && !d.recursos.includes('orcamento')) return null;
  return (
    <Inline wrap gap={2} className="mt-3">
      {d.recursos.includes('orcamento') ? <Button type="button" size="sm" variant="outline" disabled={buscando} onClick={() => void abrirServicos()}>Serviço pronto</Button> : null}
      {pecas ? <Button type="button" size="sm" variant="outline" onClick={() => abrir(a.separar)}>Separar peças</Button> : null}
      {pecas ? <Button type="button" size="sm" variant="outline" onClick={() => abrir(a.cotar)}>Pedir preço</Button> : null}
    </Inline>
  );
}

/** Aba Serviço, depois das peças. */
export function SecoesDoServico({ os, d, abrir }: Props) {
  const a = acoesDaOs(os, d);
  const on = (r: RecursosDaOs['recursos'][number]) => d.recursos.includes(r);
  const f = d.ficha;
  const pronta = os.status === 'concluida';
  const encerrada = os.status === 'entregue' || os.status === 'cancelada';
  const conversas = d.eventos.filter((e) => e.tipo === 'conversa').length;
  const contrato = on('frota') && d.aprovacao !== undefined && d.aprovacao !== 'sem_contrato';
  const espera = d.parada ? ([['aprovação', d.parada.aprovacao], ['peça', d.parada.peca], ['box', d.parada.box]] as const).filter(([, h]) => h >= 1) : [];

  const copiarLink = async () => {
    try {
      const { url } = await pedir<{ url: string }>(`ordens-servico/${os.id}/link`);
      await navigator.clipboard.writeText(url);
      toast.success('Link copiado. Vale por 60 dias e não mostra valores.');
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Não foi possível copiar o link.');
    }
  };

  return (
    <>
      {on('orcamento') && !d.fechada && (d.recusados ?? []).length > 0 ? (
        <Secao titulo="Recusado em outra visita">
          <ul className="divide-y divide-border/60">
            {(d.recusados ?? []).map((r) => (
              <Inline asChild key={r.id} justify="between" gap={3} className="py-2">
                <li>
                  <span className="min-w-0">
                    <span className="block text-foreground">{r.descricao}</span>
                    <span className="block text-xs text-muted-foreground">
                      {[sim(r.seguranca) ? 'Item de segurança' : null, `em ${dia(r.created_at)}`, d.ve_valores ? reais(r.valor_total) : null].filter(Boolean).join(' · ')}
                    </span>
                  </span>
                  <Button type="button" size="sm" variant="outline" onClick={() => abrir(a.relancar(r))}>Pôr no orçamento</Button>
                </li>
              </Inline>
            ))}
          </ul>
        </Secao>
      ) : null}

      {contrato || (d.planos ?? []).length > 0 ? (
        <Secao titulo="Frota e manutenção">
          <Fatos fatos={[
            contrato && ['Aprovação', { dispensada: 'Dentro do limite', pendente: 'Falta o gestor aprovar', aprovada: 'Aprovada', sem_limite: 'Sem limite', sem_contrato: '' }[d.aprovacao ?? 'sem_contrato'], d.aprovacao === 'pendente'],
            contrato && ['Pedido do cliente', f.pedido_cliente || 'Não informado'],
            espera.length > 0 && ['Parado por', espera.map(([n, h]) => `${n}: ${h.toLocaleString('pt-BR', { maximumFractionDigits: 0 })} h`).join(', ')],
            d.contestada === true && ['Contestação', 'Em aberto, fora da fatura', true],
          ]} />
          {(d.planos ?? []).length > 0 ? (
            <ul className="mb-3 divide-y divide-border/60">
              {(d.planos ?? []).map((p) => (
                <Inline asChild key={p.id} justify="between" gap={3} className="py-2">
                  <li>
                    <span className="min-w-0">
                      <span className="block text-foreground">{p.descricao}</span>
                      <span className="block text-xs text-muted-foreground">
                        A cada {[p.a_cada_km ? `${p.a_cada_km.toLocaleString('pt-BR')} km` : '', p.a_cada_dias ? `${p.a_cada_dias} dias` : '', p.a_cada_horas ? `${p.a_cada_horas} horas` : ''].filter(Boolean).join(' ou ')}
                      </span>
                    </span>
                    {!encerrada ? <Button type="button" size="sm" variant="outline" onClick={() => abrir(a.planoFeito(p))}>Feito nesta OS</Button> : null}
                  </li>
                </Inline>
              ))}
            </ul>
          ) : null}
          <Botoes abrir={abrir} acoes={[contrato && !d.fechada && ['Informar pedido', a.pedido], contrato && d.fechada && !d.contestada && ['Cliente contestou', a.contestar], d.contestada === true && ['Resolver contestação', a.resolver]]} />
        </Secao>
      ) : null}

      {on('entrega') ? (
        <Secao titulo="Entrega">
          <Fatos fatos={[
            ['Deixado por', f.deixado_por], ['Retirado por', f.retirado_por], ['Retirada autorizada por', f.retirada_autorizada_por], ['Objetos no carro', f.objetos_deixados],
            ['Qualidade', f.qualidade_em ? `Conferida por ${d.nomes.pessoas[f.qualidade_por ?? 0] ?? 'alguém'} em ${diaHora(f.qualidade_em)}` : null],
            ['Cliente avisado', f.pronto_avisado_em ? diaHora(f.pronto_avisado_em) : null],
            d.ve_valores && typeof d.falta_receber === 'number' && d.falta_receber > 0 && ['Falta receber', reais(d.falta_receber), true],
          ]} />
          <Botoes abrir={abrir} acoes={[
            ['Quem deixa e retira', a.entrega],
            !encerrada && ['Conferir qualidade', a.qualidade],
            !encerrada && ['Teste de rua', a.testeDeRua],
            pronta && !f.pronto_avisado_em && ['Avisar que está pronto', a.avisarPronto],
            pronta && d.gerente && (d.falta_receber ?? 0) > 0 && ['Liberar sem receber', a.liberar],
            d.fechada && ['Registrar reclamação', a.ocorrencia],
          ]} />
        </Secao>
      ) : null}

      {on('garantia') && d.fechada && os.status !== 'cancelada' ? (
        <Secao titulo="Garantia">
          {(d.garantias ?? []).length > 0 ? (
            <ul className="mb-3 divide-y divide-border/60">
              {(d.garantias ?? []).map((g) => (
                <Inline asChild key={g.item} justify="between" gap={3} className="py-1.5">
                  <li>
                    <span className="min-w-0 text-foreground">{g.descricao}</span>
                    <span className={cn('shrink-0 text-xs tabular-nums', g.vigente ? 'text-success-fg' : 'text-muted-foreground')}>
                      {g.vigente ? 'até' : 'venceu em'} {g.ate}{g.ate_km ? ` ou ${g.ate_km.toLocaleString('pt-BR')} km` : ''}
                    </span>
                  </li>
                </Inline>
              ))}
            </ul>
          ) : <p className="mb-3 text-muted-foreground">Nenhum item com garantia.</p>}
          <Botoes abrir={abrir} acoes={[['O carro voltou', a.retorno]]} />
        </Secao>
      ) : null}

      {on('equipe') || on('unidades') || on('acompanhamento') || on('frota') ? (
        <Secao titulo="Atendimento">
          <Fatos fatos={[
            on('equipe') && ['Consultor', d.nomes.pessoas[f.consultor_id ?? 0] ?? 'Ninguém pegou ainda'],
            on('unidades') && ['Unidade', d.nomes.unidade ?? 'Sem unidade'],
            f.socorro_local ? ['Socorro', [f.socorro_local, f.socorro_km ? `${Number(f.socorro_km).toLocaleString('pt-BR')} km` : ''].filter(Boolean).join(', ')] : null,
            f.horimetro ? ['Horímetro', `${Number(f.horimetro).toLocaleString('pt-BR')} h`] : null,
            conversas > 0 && ['Conversas ligadas', String(conversas)],
          ]} />
          <Inline wrap gap={2}>
            <Botoes abrir={abrir} acoes={[
              on('equipe') && !encerrada && ['Escolher consultor', a.consultor],
              on('unidades') && !d.fechada && ['Trocar unidade', a.unidade],
              on('frota') && !encerrada && ['Socorro e horímetro', a.socorro],
              on('acompanhamento') && ['Ligar conversa', a.conversa],
            ]} />
            {on('acompanhamento') ? <Button type="button" size="sm" variant="outline" onClick={() => void copiarLink()}>Copiar link do cliente</Button> : null}
          </Inline>
        </Secao>
      ) : null}
    </>
  );
}

/** Aba Aprovação e cobrança, antes do que já existia. */
export function SecoesDaCobranca({ os, d, abrir }: Props) {
  const a = acoesDaOs(os, d);
  const on = (r: RecursosDaOs['recursos'][number]) => d.recursos.includes(r);
  const f = d.ficha;
  const temItens = (os.items ?? []).length > 0;
  const aprovada = os.approval?.state === 'approved';
  const l = d.lucro;
  return (
    <>
      {on('orcamento') && !d.fechada ? (
        <Secao titulo="Orçamento">
          <Fatos fatos={[d.ve_valores && Number(f.desconto_valor) > 0 && ['Desconto', reais(f.desconto_valor)], Number(f.desconto_valor) > 0 && ['Motivo', f.desconto_motivo]]} />
          {temItens ? (
            <Botoes abrir={abrir} acoes={[!aprovada && ['Registrar o sim do cliente', a.aprovar], d.ve_valores && ['Dar desconto', a.desconto], ['Material de consumo', a.consumo]]} />
          ) : <p className="text-muted-foreground">Lance as peças e a mão de obra para montar o orçamento.</p>}
        </Secao>
      ) : null}

      {on('cobranca') && os.status !== 'cancelada' ? (
        <Secao titulo="Seguradora e etapas">
          <Fatos fatos={[['Seguradora', d.nomes.contatos[f.seguradora_id ?? 0] ?? 'Sem seguradora'], d.ve_valores && Number(f.franquia) > 0 && ['Franquia do cliente', reais(f.franquia)]]} />
          <Botoes abrir={abrir} acoes={[
            !d.fechada && ['Seguradora e franquia', a.seguradora],
            !d.fechada && !f.seguradora_id && temItens && ['Cobrar uma etapa', a.etapa],
            d.fechada && !!f.seguradora_id && ['Cobrar complemento', a.complemento],
            d.fechada && !!f.seguradora_id && d.gerente && ['Pagou a menos', a.glosa],
          ]} />
        </Secao>
      ) : null}

      {l && l.receita > 0 ? (
        <Secao titulo="Lucro desta OS">
          <Fatos fatos={[
            ['Receita', reais(l.receita)], l.pecas > 0 && ['Peças', reais(-l.pecas)], l.terceiros > 0 && ['Serviço de fora', reais(-l.terceiros)], l.mao_de_obra > 0 && ['Horas da equipe', reais(-l.mao_de_obra)],
            l.cartao > 0 && ['Taxa do cartão', reais(-l.cartao)], l.comissao > 0 && ['Comissão', reais(-l.comissao)], l.recuperado > 0 && ['Devolvido pelo fornecedor', reais(l.recuperado)],
            ['Lucro', <b key="l" className={cn('text-base font-semibold', l.lucro < 0 && 'text-destructive-fg')}>{reais(l.lucro)}{l.margem_pct === null ? '' : ` (${l.margem_pct.toLocaleString('pt-BR')}%)`}</b>],
          ]} />
          {l.sem_custo.length > 0 ? <p className="text-xs text-warning-fg">Sem custo informado, o lucro real é menor: {l.sem_custo.join(', ')}.</p> : null}
        </Secao>
      ) : null}

      {on('controle') && (!d.fechada || (d.gerente && os.status === 'concluida')) ? (
        <Secao titulo={d.fechada ? 'Reabrir' : 'Encerrar antes do fim'}>
          <p className="mb-3 text-muted-foreground">{d.fechada ? 'Desfaz a cobrança e devolve as peças ao estoque.' : 'Quando o cliente desiste no meio: cobra só o que foi feito.'}</p>
          <Botoes abrir={abrir} acoes={[d.fechada ? ['Reabrir OS', a.reabrir] : ['Encerrar sem terminar', a.encerrar]]} />
        </Secao>
      ) : null}
    </>
  );
}

const MEIO: Record<string, string> = { balcao: 'no balcão', telefone: 'por telefone', mensagem: 'por mensagem', email: 'por e-mail' };

/** Cada registro das funções em palavras de quem atende. Tipo desconhecido não some: aparece pelo nome. */
export function eventoEmPalavras(e: EventoDaOs, veValores: boolean): { titulo: string; detalhe?: string } {
  const t = (k: string) => (typeof e.dados[k] === 'string' || typeof e.dados[k] === 'number' ? String(e.dados[k]) : '');
  const v = (k: string) => (veValores && e.dados[k] !== null && e.dados[k] !== undefined ? reais(Number(e.dados[k])) : '');
  const junta = (...x: string[]) => x.filter(Boolean).join(' · ') || undefined;
  switch (e.tipo) {
    case 'aprovacao': return { titulo: `${t('nome')} aprovou ${MEIO[t('meio')] ?? ''}`.trim(), detalhe: junta(v('total')) };
    case 'aprovacao_dispensada': return { titulo: 'Aprovação dispensada pelo contrato', detalhe: junta(v('total')) };
    case 'desconto': return { titulo: 'Desconto', detalhe: junta(v('valor'), t('motivo')) };
    case 'reaberta': return { titulo: 'OS reaberta', detalhe: junta(t('motivo')) };
    case 'encerrada': return { titulo: 'Encerrada sem terminar', detalhe: junta(t('motivo')) };
    case 'entrega_liberada': return { titulo: 'Entrega liberada sem receber', detalhe: junta(t('motivo'), v('falta') && `faltava ${v('falta')}`) };
    case 'qualidade': return { titulo: e.dados.aprovada ? 'Qualidade conferida' : 'Qualidade: precisa refazer', detalhe: junta(t('obs')) };
    case 'teste_de_rua': return { titulo: `Teste de rua de ${t('rodou')} km`, detalhe: junta(t('obs')) };
    case 'ocorrencia': return { titulo: t('tipo') === 'objeto' ? 'Reclamação: objeto sumiu' : 'Reclamação: dano no veículo', detalhe: junta(t('descricao'), t('objetos_na_entrada') && `na entrada: ${t('objetos_na_entrada')}`) };
    case 'retorno': return { titulo: `Voltou: OS ${t('os')}, ${t('tipo') === 'garantia' ? 'na garantia' : 'serviço cobrado'}`, detalhe: junta(t('motivo')) };
    case 'peca_com_defeito': return { titulo: 'Peça com defeito', detalhe: junta(t('motivo'), Number(e.dados.recuperado) > 0 ? v('recuperado') && `devolvido ${v('recuperado')}` : '') };
    case 'glosa': return { titulo: 'A seguradora pagou a menos', detalhe: junta(v('valor'), t('quem_paga') === 'cliente' ? 'cobrado do cliente' : 'a oficina assumiu', t('motivo')) };
    case 'contestacao': return { titulo: `${t('quem')} contestou a OS`, detalhe: junta(t('motivo')) };
    case 'contestacao_resolvida': return { titulo: 'Contestação resolvida', detalhe: junta(t('resposta')) };
    case 'relato': return { titulo: `Relatado por ${t('quem')}`, detalhe: junta(t('texto')) };
    case 'conversa': return { titulo: 'Conversa do WhatsApp ligada à OS' };
    default: return { titulo: e.tipo.replace(/_/g, ' ') };
  }
}
