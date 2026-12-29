// As funções da oficina dentro do detalhe da OS. Cada seção só existe com a função dela ligada na empresa.
import { Link } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Grid, Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { cn } from '@/Lib/utils';
import Secao from '../../ServiceOrders/_components/detalhe/Secao';
import { itensFechados, type DetalheOs } from '../../ServiceOrders/_components/detalhe/tipos';
import type { ServiceOrderItemDto } from '../../ServiceOrders/_components/ServiceOrderItemRow';
import type { Acao } from './campos';
import { acoesDaOs, acoesDoItem } from './acoesDaOs';
import { pedir } from './api';
import { notasDoItem } from './textos';
import { dia, diaHora, reais, sim, type RecursosDaOs } from './tipos';

type Fato = [rotulo: string, valor: ReactNode, alerta?: boolean];
interface Props { os: DetalheOs; d: RecursosDaOs; abrir: (a: Acao) => void }

/** Por que o gasto com a mão de obra ficou fora do lucro, e o que fazer. */
const SEM_MAO_DE_OBRA = {
  equipe: '',
  custo: '. Informe o custo da hora da equipe em Gestão, Ajustes, Peças',
  tempo: '. Marque o tempo gasto na mão de obra desta OS',
};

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
  if (d.fechada || itensFechados(os)) return null; // a cancelada pela etapa ainda vem com a situação aberta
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
  const teste = d.eventos.filter((e) => e.tipo === 'teste_de_rua').sort((x, y) => y.id - x.id)[0];
  const retornos = d.eventos.filter((e) => e.tipo === 'retorno');
  const conversas = d.eventos.filter((e) => e.tipo === 'conversa').length;
  const contrato = on('frota') && d.aprovacao !== undefined && d.aprovacao !== 'sem_contrato';
  const espera = d.parada ? ([['esperando aprovação', d.parada.aprovacao], ['esperando peça', d.parada.peca], ['na recepção', d.parada.box]] as const).filter(([, h]) => h >= 1) : [];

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
            contrato && ['Aprovação', { dispensada: 'Dentro do limite', pendente: 'Falta o gestor aprovar', aprovada: 'Aprovada', sem_limite: 'Sempre pede aprovação', sem_contrato: '' }[d.aprovacao ?? 'sem_contrato'], d.aprovacao === 'pendente'],
            contrato && ['Pedido do cliente', f.pedido_cliente || 'Não informado'],
            espera.length > 0 && ['Tempo parado', espera.map(([n, h]) => `${n} ${h.toLocaleString('pt-BR', { maximumFractionDigits: 0 })} h`).join(', ')],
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
            ['Teste de rua', teste ? `${Number(teste.dados.rodou).toLocaleString('pt-BR')} km em ${diaHora(teste.created_at)}` : null],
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
          {retornos.length > 0 ? (
            <ul className="mb-3">
              {retornos.map((e) => (
                <li key={e.id} className="py-1 text-foreground">
                  Voltou em {diaHora(e.created_at)}:{' '}
                  <Link href={`/oficina-auto/ordens-servico/${String(e.dados.os)}`} className="font-medium text-primary underline-offset-2 hover:underline">OS #{String(e.dados.os)}</Link>
                  {e.dados.tipo === 'garantia' ? ', na garantia' : ', serviço cobrado'}
                </li>
              ))}
            </ul>
          ) : null}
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

      {l && l.receita > 0 && os.status !== 'cancelada' ? (
        <Secao titulo="Lucro desta OS">
          <Fatos fatos={[
            ['Receita', reais(l.receita)], l.pecas > 0 && [l.casco_recusado ? `Peças, com ${reais(l.casco_recusado)} de casco recusado` : 'Peças', reais(-l.pecas)], l.terceiros > 0 && ['Serviço de fora', reais(-l.terceiros)], l.mao_de_obra > 0 && ['Horas da equipe', reais(-l.mao_de_obra)],
            l.cartao > 0 && ['Taxa do cartão', reais(-l.cartao)], l.comissao > 0 && ['Comissão', reais(-l.comissao)], l.recuperado > 0 && ['Devolvido pelo fornecedor', reais(l.recuperado)],
            // Faltando gasto, isto ainda não é o lucro: sem percentual e sem destaque.
            l.sem_custo.length > 0 || l.falta_na_mao_de_obra ? ['Sobra até aqui', reais(l.lucro)] : ['Lucro', <b key="l" className={cn('text-base font-semibold', l.lucro < 0 && 'text-destructive-fg')}>{reais(l.lucro)}{l.margem_pct === null ? '' : ` (${l.margem_pct.toLocaleString('pt-BR')}%)`}</b>],
          ]} />
          {l.sem_custo.length > 0 ? <p className="text-xs text-warning-fg">Sem custo informado, o lucro real é menor: {[...new Set(l.sem_custo)].join(', ')}.</p> : null}
          {l.falta_na_mao_de_obra ? (
            <p className="text-xs text-warning-fg">
              O gasto com a mão de obra não entrou nesta conta{SEM_MAO_DE_OBRA[l.falta_na_mao_de_obra]}.
            </p>
          ) : null}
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
