// @memcofre
//   tela: /producao/tarefas
//   module: Producao
//   stories: US-PCP-037 (UC-PCTAR-01 a 08)
//   permissao: producao.access · mudar cada tarefa conforme `pode`, que vem do servidor
//
// Tarefas: o que não é etapa de máquina, com ou sem OS. Âncora visual: a aba Tarefas do protótipo da Produção (UC-PCV-57, 60 e
// 61, PR #13841). Quem vê e quem muda é decidido no servidor; cada mudança grava só o campo dela e devolve a tarefa como ficou.
import '../../../../../../../resources/css/cowork-producao-bundle.css';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import EmptyState from '@/Components/shared/EmptyState';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import type { OsLigada } from '@/Pages/Essentials/_components/OsDaTarefa';
import ErroAoCarregar from '../_components/ErroAoCarregar';
import ProducaoAbas from '../_components/ProducaoAbas';
import { useFalhaDoDeferido } from '../_lib/falhaDoDeferido';
import { json } from '../Quadro/_lib/json';
import FichaDaTarefa, { type AcoesDaFicha } from './_components/FichaDaTarefa';
import LinhaDaTarefa, { type Acoes } from './_components/LinhaDaTarefa';
import NovaTarefa, { type Nova } from './_components/NovaTarefa';
import { acha, feita, ordem, porOs, porPrazo, type Ficha, type Lista, type Pessoa, type Situacao, type Tarefa } from './_components/tipos';

interface Props { hoje: string; eu: number; coordena: boolean; disponivel: boolean; pode: { criar: boolean; atribuir: boolean }; tarefas?: Lista; pessoas?: Pessoa[]; ordens?: OsLigada[] }
type Visao = 'prazo' | 'os';

const URL = '/producao/tarefas';
const QUALQUER = 'qualquer';
const SEM = 'sem';

export function Conteudo({ p, d }: { p: Props; d: Lista }) {
  const [visao, setVisao] = useState<Visao>('prazo');
  const [busca, setBusca] = useState('');
  const [quem, setQuem] = useState(QUALQUER);
  const [nova, setNova] = useState(false);
  const [erroNova, setErroNova] = useState<string | null>(null);
  const [verFeitas, setVerFeitas] = useState(false);
  const [aberta, setAberta] = useState<number | null>(null);
  const [ficha, setFicha] = useState<Ficha | null>(null);
  // O que o servidor devolveu depois de cada mudança, até a lista nova chegar. `null` = deixou de ver a tarefa.
  const [trocadas, setTrocadas] = useState<Record<number, Tarefa | null>>({});
  const [ocupadas, setOcupadas] = useState<ReadonlySet<number>>(new Set());
  const emVoo = useRef(new Set<number>()); // o estado só muda no próximo desenho: o segundo clique chega antes
  const antes = useRef<Record<number, Situacao>>({});
  const abertaAgora = useRef<number | null>(null);
  const pessoas = p.pessoas ?? [];

  useEffect(() => { if (emVoo.current.size === 0) setTrocadas({}); }, [d]);
  const itens = useMemo(() => {
    const novas = Object.values(trocadas).filter((t): t is Tarefa => t !== null && !d.itens.some((x) => x.id === t.id));
    return [...d.itens.flatMap((t) => { const n = trocadas[t.id]; return n === undefined ? [t] : n === null ? [] : [n]; }), ...novas];
  }, [d, trocadas]);

  /** 0 é a tarefa que ainda não existe. Uma mudança por tarefa de cada vez. */
  const gravar = async (id: number, pedido: () => Promise<{ tarefa: Ficha | null }>, aoFalhar?: (m: string) => void): Promise<Ficha | null | false> => {
    if (emVoo.current.has(id)) return false;
    emVoo.current.add(id);
    setOcupadas(new Set(emVoo.current));
    try {
      const { tarefa } = await pedido();
      setTrocadas((x) => ({ ...x, [tarefa?.id ?? id]: tarefa }));
      if (abertaAgora.current === id) { if (tarefa) setFicha(tarefa); else fechar(); }
      return tarefa;
    } catch (e) {
      const m = (e as Error).message;
      if (aoFalhar) aoFalhar(m); else toast.error(m);
      return false;
    } finally {
      emVoo.current.delete(id);
      setOcupadas(new Set(emVoo.current));
      router.reload({ only: ['tarefas'] });
    }
  };
  const abrir = async (id: number) => {
    abertaAgora.current = id;
    setAberta(id);
    setFicha(null);
    try {
      const { tarefa } = await json<{ tarefa: Ficha }>('GET', `${URL}/${id}`);
      if (abertaAgora.current === id) setFicha(tarefa);
    } catch (e) {
      if (abertaAgora.current !== id) return;
      fechar();
      toast.error((e as Error).message);
    }
  };
  function fechar() { abertaAgora.current = null; setAberta(null); setFicha(null); }

  const situar = async (t: Tarefa, para: Situacao, motivo?: string, desfazer = false): Promise<boolean> => {
    const r = await gravar(t.id, () => json('PUT', `${URL}/${t.id}/situacao`, { situacao: para, ...(motivo ? { motivo } : {}), ...(desfazer ? { desfazer } : {}) }));
    if (r === false) return false;
    if (para === 'completed') {
      antes.current[t.id] = t.situacao;
      toast.success(`Tarefa concluída: ${t.titulo}`, { duration: 8000, action: { label: 'Desfazer', onClick: () => void situar(t, t.situacao, undefined, true) } });
    }
    return true;
  };
  const mudarPessoas = (t: Tarefa, entram: number[], saem: number[]) => void gravar(t.id, () => json('PUT', `${URL}/${t.id}/pessoas`, { entram, saem }));
  const prazo = (t: Tarefa, dia: string) => void gravar(t.id, () => json('PUT', `${URL}/${t.id}/prazo`, { prazo: dia }));
  const assumir = async (t: Tarefa) => { if (await gravar(t.id, () => json('POST', `${URL}/${t.id}/assumir`, {}))) toast.success(`Agora é com você: ${t.titulo}`); };
  const acoes: Acoes = {
    abrir: (id) => void abrir(id), prazo, assumir: (t) => void assumir(t),
    marcar: (t) => void (feita(t) ? situar(t, antes.current[t.id] ?? 'new', undefined, true) : situar(t, 'completed')),
    passar: (t, para) => mudarPessoas(t, para === null ? [] : [para], t.pessoas[0] ? [t.pessoas[0].id] : []),
  };
  const naFicha: AcoesDaFicha = {
    prazo, assumir: (t) => void assumir(t), pessoas: mudarPessoas,
    // Sair de "Concluída" pela tarefa aberta é escolha da pessoa; parar continua pedindo o motivo.
    situar: (t, para, motivo) => situar(t, para, motivo),
    comentar: async (t, texto, chave) => (await gravar(t.id, () => json('POST', `${URL}/${t.id}/comentarios`, { texto, chave }))) !== false,
    prioridade: (t, prioridade) => void gravar(t.id, () => json('PUT', `${URL}/${t.id}/prioridade`, { prioridade })),
  };
  const criar = async (n: Nova) => {
    setErroNova(null);
    const r = await gravar(0, () => json('POST', URL, n), setErroNova);
    if (r === false) return;
    setNova(false);
    setBusca('');
    setQuem(QUALQUER);
    toast.success('Tarefa criada.');
  };

  const gente = useMemo(() => [...new Map(itens.flatMap((t) => t.pessoas).map((x) => [x.id, x])).values()].sort((a, b) => a.nome.localeCompare(b.nome)), [itens]);
  const lista = itens.filter((t) => acha(t, busca) && (quem === QUALQUER || (quem === SEM ? t.pessoas.length === 0 : t.pessoas.some((x) => String(x.id) === quem)))).sort(ordem);
  // Quem não coordena vê as sem dono à parte: são de quem assumir, não dele.
  const orfas = p.coordena ? [] : lista.filter((t) => !feita(t) && t.pessoas.length === 0);
  const abertas = lista.filter((t) => !feita(t) && !orfas.includes(t));
  const prontas = lista.filter(feita);
  const grupos = visao === 'os' ? porOs(abertas, d.por_os) : porPrazo(abertas, p.hoje);
  const naTela = itens.find((t) => t.id === aberta) ?? ficha;
  const linha = (t: Tarefa, comOs: boolean) => <LinhaDaTarefa key={t.id} t={t} hoje={p.hoje} eu={p.eu} pessoas={pessoas} comOs={comOs} ocupada={ocupadas.has(t.id)} acoes={acoes} />;
  const bloco = (chave: string, cabeca: ReactNode, filhos: Tarefa[], comOs: boolean) => (
    <section key={chave} aria-label={chave}><h2 className="mb-2 flex flex-wrap items-center gap-2 text-sm font-semibold">{cabeca}</h2>
      {filhos.length > 0 && <ul className="divide-y divide-border rounded-lg border border-border bg-card">{filhos.map((t) => linha(t, comOs))}</ul>}</section>);
  const conta = (n: ReactNode) => <span className="font-normal text-muted-foreground">{n}</span>;
  const filtrada = busca.trim() !== '' || quem !== QUALQUER;

  return (
    <div className="pcv-body" data-contract="producao-tarefas">
      <Inline gap={2} wrap>
        <Segmented aria-label="Organizar as tarefas" value={visao} onValueChange={(v) => setVisao(v as Visao)} options={[{ value: 'prazo', label: 'Por prazo' }, { value: 'os', label: 'Por OS' }]} className="[&_button]:min-h-11 md:[&_button]:min-h-8" />
        <div className="w-full md:w-64"><Input type="search" aria-label="Buscar tarefa, OS ou cliente" placeholder="Buscar tarefa, OS ou cliente" value={busca} onChange={(e) => setBusca(e.target.value)} className="min-h-11 md:min-h-9" /></div>
        {p.coordena && <div className="w-full md:w-56"><Select value={quem} onValueChange={setQuem}>
          <SelectTrigger className="min-h-11 md:min-h-9" aria-label="Responsável"><SelectValue /></SelectTrigger>
          <SelectContent><SelectItem value={QUALQUER}>Qualquer responsável</SelectItem><SelectItem value={SEM}>Sem responsável</SelectItem>{gente.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
        </Select></div>}
        {p.pode.criar && !nova && <Button className="min-h-11 md:ml-auto md:min-h-9" onClick={() => { setErroNova(null); setNova(true); }}>Nova tarefa</Button>}
      </Inline>
      {nova && <NovaTarefa hoje={p.hoje} atribui={p.pode.atribuir} pessoas={pessoas} ordens={p.ordens ?? []} ocupada={ocupadas.has(0)} erro={erroNova}
        responsavel={gente.find((x) => String(x.id) === quem) ?? null} aoCriar={(n) => void criar(n)} aoFechar={() => setNova(false)} />}
      {orfas.length > 0 && bloco('Sem responsável', <>Sem responsável {conta(orfas.length)}</>, orfas, true)}
      {grupos.length === 0 && orfas.length === 0 && (filtrada
        ? <EmptyState variant="search" icon="search-x" title={busca.trim() ? `Nada com "${busca.trim()}"` : 'Nenhuma tarefa em aberto com esse responsável'} description="Busque pelo nome da tarefa, pelo número da OS ou pelo cliente." />
        : <EmptyState icon="list-checks" title="Nenhuma tarefa em aberto" description={!p.coordena ? 'Você não tem tarefa para fazer agora.' : p.pode.criar ? 'Crie uma tarefa solta ou ligada a uma OS.' : 'Quando alguém criar uma tarefa, ela aparece aqui.'} />)}
      {grupos.map((g) => bloco(g.chave, <>{g.os ? <a href={g.os.href} className="inline-flex min-h-11 items-center break-words text-primary hover:underline md:min-h-6"><span className="min-w-0"><span className="mono whitespace-nowrap">{g.os.numero}</span>{g.os.cliente && ` · ${g.os.cliente}`}</span></a>
        : <span className={cn(g.atrasado && 'text-destructive-fg')}>{g.titulo}</span>} {conta(g.nota)}</>, g.itens, visao !== 'os'))}
      {d.teto !== null && <p className="pcv-help" role="note">Mostrando as {d.teto} que vencem antes. Há mais tarefas em aberto, e a busca olha só estas.</p>}
      {prontas.length > 0 && bloco('Concluídas', <><Button variant="link" size="sm" className="min-h-11 px-0 md:min-h-8" aria-expanded={verFeitas} onClick={() => setVerFeitas(!verFeitas)}>{verFeitas ? 'Esconder' : 'Mostrar'} concluídas nos últimos dias</Button> {conta(prontas.length)}
        {verFeitas && d.teto_feitas !== null && conta(`· só as ${d.teto_feitas} mais recentes`)}</>, verFeitas ? prontas : [], true)}
      {naTela && aberta !== null && <FichaDaTarefa key={aberta} t={naTela} ficha={ficha} hoje={p.hoje} eu={p.eu} pessoas={pessoas} ocupada={ocupadas.has(aberta)} acoes={naFicha} aoFechar={fechar} />}
    </div>
  );
}

export default function TarefasIndex(props: Props) {
  const { falhou, tentarDeNovo } = useFalhaDoDeferido('tarefas', props.disponivel && props.tarefas === undefined);
  return (
    <div className="pcv-root" data-screen-label="Produção · Tarefas">
      <div className="pcv-ph"><PageHeader title="Produção" suffix=" · Tarefas" below={<ProducaoAbas ativa="/producao/tarefas" />} /></div>
      {!props.disponivel
        ? <div className="pcv-body"><EmptyState icon="list-checks" title="As tarefas não estão no seu plano" description="A aba usa as tarefas do módulo Essenciais, que não faz parte do pacote desta empresa. Fale com quem administra a conta." /></div>
        : <Deferred data="tarefas" fallback={falhou
          ? <ErroAoCarregar titulo="Não foi possível carregar as tarefas" tentarDeNovo={tentarDeNovo} />
          : <div className="pcv-body"><Skeleton className="h-64 w-full" /></div>}>
          <Conteudo p={props} d={props.tarefas ?? { itens: [], por_os: {}, teto: null, teto_feitas: null }} />
        </Deferred>}
    </div>
  );
}

TarefasIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
