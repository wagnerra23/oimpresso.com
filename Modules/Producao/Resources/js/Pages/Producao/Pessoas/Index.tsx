// @memcofre
//   tela: /producao/pessoas
//   module: Producao
//   stories: US-PCP-036 (UC-PCPES-01 a 06)
//   permissao: producao.access · distribuir e cadastrar horário com producao.etapa.mover
//
// Pessoas: a semana de cada um e "Distribuir a semana". Âncora visual: a aba Pessoas do protótipo da Produção (UC-PCV-55 e
// UC-PCV-59, PR #13829). A conta é do servidor; aqui a prévia guarda só as escolhas do gestor (trocas e retiradas) e pede de novo.
import '../../../../../../../resources/css/cowork-producao-bundle.css';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline } from '@/Components/layout';
import ErroAoCarregar from '../_components/ErroAoCarregar';
import ProducaoAbas from '../_components/ProducaoAbas';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';
import { json } from '../Quadro/_lib/json';
import CadastroPessoa from './_components/CadastroPessoa';
import Previa from './_components/Previa';
import TabelaDaSemana from './_components/TabelaDaSemana';
import { dm, etapas, somaDias, type Linha, type PreviaDados, type Recusada, type Semana } from './_components/tipos';

interface Props { hoje: string; segunda: string; coordena: boolean; semana?: Semana; sem_dia?: number; setores?: string[] }
interface Escolhas { fixos: Record<number, number>; tirados: number[] }
interface Feita { lote: string | null; programadas: number; pessoas: string[]; recusadas: Recusada[] }
interface Msg { titulo: string; texto?: string; lote?: string | null; lista?: Recusada[]; erro?: boolean }

const PROPS = ['semana', 'sem_dia', 'setores'];
const URL = '/producao/pessoas/distribuicao/';
const NADA: Escolhas = { fixos: {}, tirados: [] };

export function Conteudo({ p, s }: { p: Props; s: Semana }) {
  const [escolhas, setEscolhas] = useState<Escolhas>(NADA);
  const [previa, setPrevia] = useState<PreviaDados | null>(null);
  const [ocupada, setOcupada] = useState(false);
  const [msg, setMsg] = useState<Msg | null>(null);
  const [editando, setEditando] = useState<Linha | null>(null);
  const emVoo = useRef(false); // o estado só muda no próximo desenho: o segundo clique chega antes

  const pedir = async <T,>(acao: () => Promise<T>): Promise<T | null> => {
    if (emVoo.current) return null;
    emVoo.current = true;
    setOcupada(true);
    try {
      return await acao();
    } catch (e) {
      setMsg({ titulo: 'Não deu certo', texto: (e as Error).message, erro: true });
      return null;
    } finally {
      emVoo.current = false;
      setOcupada(false);
    }
  };
  const calcular = async (e: Escolhas) => {
    const r = await pedir(() => json<PreviaDados>('POST', URL + 'previa', { fixos: Object.entries(e.fixos).map(([id, u]) => ({ id: Number(id), user_id: u })), tirados: e.tirados }));
    if (r) { setEscolhas(e); setPrevia(r); }
  };
  const confirmar = async () => {
    if (!previa) return;
    const r = await pedir(() => json<Feita>('POST', URL + 'confirmar', { etapas: previa.plano.map((x) => ({ id: x.id, user_id: x.user_id, inicio: x.inicio })) }));
    if (!r) return;
    setPrevia(null);
    setMsg({ titulo: r.programadas ? (r.programadas === 1 ? '1 etapa programada' : `${etapas(r.programadas)} programadas`) : 'Nenhuma etapa foi programada',
      texto: r.pessoas.length ? `${r.pessoas.join(', ')} ${r.pessoas.length > 1 ? 'receberam' : 'recebeu'} o aviso no app.` : undefined,
      lote: r.lote, lista: r.recusadas, erro: r.programadas === 0 });
    router.reload({ only: ['semana', 'sem_dia'] });
  };
  const desfazer = async (lote: string) => {
    const r = await pedir(() => json<{ desfeitas: number; mantidas: Recusada[] }>('POST', URL + 'desfazer', { lote }));
    if (!r) return;
    setMsg({ titulo: r.desfeitas ? `Distribuição desfeita: ${etapas(r.desfeitas)} de volta` : 'Nada para desfazer', lista: r.mantidas });
    router.reload({ only: ['semana', 'sem_dia'] });
  };
  const irPara = (dia: string) => router.get('/producao/pessoas', { semana: dia }, { only: ['segunda', 'semana'], preserveState: true, preserveScroll: true });

  return (
    <div className="pcv-body">
      {msg && (
        <Alert variant={msg.erro ? 'destructive' : 'default'} role="status" data-contract="producao-pessoas-aviso">
          <AlertTitle>{msg.titulo}</AlertTitle>
          <AlertDescription>
            {msg.texto && <p>{msg.texto}</p>}
            {!!msg.lista?.length && <div><p>Ficaram como estavam:</p><ul>{msg.lista.map((x) => <li key={x.id}><b>{x.etapa}</b>{x.numero ? ` · ${x.numero}` : ''}: {x.motivo}.</li>)}</ul></div>}
            <Inline gap={2} wrap>
              {msg.lote && <Button size="sm" variant="outline" className="min-h-11 md:min-h-9" disabled={ocupada} onClick={() => void desfazer(msg.lote as string)}>Desfazer</Button>}
              <Button size="sm" variant="ghost" className="min-h-11 md:min-h-9" onClick={() => setMsg(null)}>Fechar</Button>
            </Inline>
          </AlertDescription>
        </Alert>)}
      {previa && <Previa d={previa} hoje={p.hoje} ocupada={ocupada}
        aoTrocar={(id, u) => void calcular({ ...escolhas, fixos: { ...escolhas.fixos, [id]: u } })}
        aoTirar={(id) => void calcular({ ...escolhas, tirados: [...escolhas.tirados, id] })}
        aoVoltar={(id) => { const { [id]: _fora, ...fixos } = escolhas.fixos; void calcular({ fixos, tirados: escolhas.tirados.filter((x) => x !== id) }); }}
        aoFechar={() => setPrevia(null)} aoConfirmar={() => void confirmar()} />}
      <Inline gap={2} wrap>
        <Button size="sm" variant="outline" className="min-h-11 md:min-h-9" onClick={() => irPara(somaDias(p.segunda, -7))}>Semana anterior</Button>
        <Button size="sm" variant="outline" className="min-h-11 md:min-h-9" onClick={() => irPara(p.hoje)}>Hoje</Button>
        <Button size="sm" variant="outline" className="min-h-11 md:min-h-9" onClick={() => irPara(somaDias(p.segunda, 7))}>Próxima semana</Button>
        <h2 className="text-base font-semibold" aria-live="polite">{dm(p.segunda)} a {dm(somaDias(p.segunda, 6))}</h2>
        {p.coordena && !previa && <span className="ml-auto">{(p.sem_dia ?? 0) > 0
          ? <Button className="min-h-11 md:min-h-9" disabled={ocupada} onClick={() => { setMsg(null); void calcular(NADA); }}>{ocupada ? 'Calculando…' : 'Distribuir a semana'}</Button>
          : <span className="pcv-help">Todas as etapas têm dia.</span>}</span>}
      </Inline>
      <TabelaDaSemana s={s} hoje={p.hoje} plano={previa?.plano ?? []} editar={p.coordena ? setEditando : undefined} />
      {editando && <CadastroPessoa p={editando} setores={p.setores ?? []} aoFechar={() => setEditando(null)} />}
    </div>
  );
}

export default function PessoasIndex(props: Props) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido(PROPS, props.semana === undefined);
  return (
    <div className="pcv-root" data-screen-label="Produção · Pessoas">
      <div className="pcv-ph"><PageHeader title="Produção" suffix=" · Pessoas" below={<ProducaoAbas ativa="/producao/pessoas" />} /></div>
      <Deferred data={PROPS} fallback={falhou
        ? <ErroAoCarregar titulo="Não foi possível carregar a semana" tentarDeNovo={tentarDeNovo} />
        : <div className="pcv-body"><Skeleton className="h-64 w-full" /></div>}>
        <Conteudo p={props} s={props.semana ?? { dias: [], pessoas: [] }} />
      </Deferred>
    </div>
  );
}

PessoasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
