// /ia/unica: a Jana numa tela só (RUNBOOK-tela-unica, etapa 2; protótipo jana-unica-page.jsx).
//
// A conversa fica no centro e nunca sai do lugar, e a decisão chega nela, uma por vez. Tarefas,
// Artefatos e Ajustes abrem ao lado (Metas, pela conversa e por Ajustes), com a divisa que arrasta e fica guardada no navegador. Quem decide se cabe ao lado é o espaço da
// própria tela: estreito, o painel cobre a conversa, que continua viva por baixo.
//
// O que é do dono (cartões, tarefas, regras) só chega para o dono, conferido no servidor.

import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { Head, router } from '@inertiajs/react';
import { AlarmClock, AppWindow, Camera, FileText, History, ListChecks, ListPlus, Menu, PanelRightClose, Settings } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import type { BusinessOpt, ConversaResumo, Rotina } from '@/Components/cockpit/shared';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { cn } from '@/Lib/utils';
import { PropostaCard, type MensagemBackend, type Sugestao } from './Chat';
import { JanaAssistantUiChat } from './_components/AssistantUiChat';
import type { Meta } from './_components/metaFormat';
import type { ModuloNaJana } from './_components/unica/AjustesDosModulos';
import type { UsoDaIa } from './_components/unica/PlanoDaJana';
import AbasDoLado from './_components/unica/AbasDoLado';
import ChamadoNaConversa from './_components/unica/ChamadoNaConversa';
import ChamadosNaConversa from './_components/unica/ChamadosNaConversa';
import { TopoDoAssunto, type AssuntoDaJana, type UltimaDoAssunto } from './_components/unica/AssuntosNaLista';
import { abrirAba, ativaDe, comoAba, esconder, fecharAba, guardarAbas, lerAbasGuardadas, reabrir, SEM_ABAS, soRegistros, TIPO_ARTEFATO, TIPO_TITULOS, type AbasDaConversa, type RegistroAberto } from './_components/unica/abas';
import { Artefato, GuardadoNaConversa } from './_components/unica/ArtefatosDaJana';
import { Carregando, MolduraDoLado } from './_components/unica/MolduraDoLado';
import AvisoDeTermino from './_components/unica/AvisoDeTermino';
import DecisaoNaConversa from './_components/unica/DecisaoNaConversa';
import DecisoesDoResponsavel from './_components/unica/DecisoesDoResponsavel';
import type { ParteDoResponsavel } from './_components/unica/parteDoResponsavel';
import FaixaIaFora, { FaixaLimiteDaIa, type IaFora } from './_components/unica/FaixaIaFora';
import FichaAoLado, { TelasLigadas } from './_components/unica/FichaAoLado';
import GraficoNaConversa from './_components/unica/GraficoNaConversa';
import PainelAoLado from './_components/unica/PainelAoLado';
import TitulosAoLado from './_components/unica/TitulosAoLado';
import DesfazerNaConversa, { type OfertaDeDesfazer } from './_components/unica/DesfazerNaConversa';
import ListaDeAssuntos from './_components/unica/ListaDeAssuntos';
import { guardarAberta, lerAbertas, linhasDaLista, SEM_FILTRO, type Filtro, type Linha } from './_components/unica/linhasDaLista';
import { guardarVista, vistas } from './_components/unica/terminadas';
import DivisaDoLado from './_components/unica/DivisaDoLado';
import { useDivisa } from './_components/unica/useDivisa';
import DivisaDaLista from './_components/unica/DivisaDaLista';
import { useChamados } from './_components/unica/useChamados';
import { guardarListaAberta, LARGURA_DOS_TRES, listaAbertaDeInicio, useLarguraDaLista } from './_components/unica/useLarguraDaLista';
import { guardarLado, ladoInicial, LARGURA_LADO_A_LADO, type Lado } from './_components/unica/lado';
import { useRascunhoAoSair } from './_components/unica/rascunhoAoSair';
import { useTrabalhosVivos } from './_components/unica/useTrabalhosVivos';
import type { AcaoDoMais } from './_components/unica/VozEMaisDoCampo';
import { comandoDoCampo } from './_components/unica/comandosDoCampo';
import { lerNota, LINHAS_DA_NOTA } from './_components/unica/fotoDeNota';
import { artefatosNovos, chegou, estadoDaJana, paraODono, soDoAssunto, totalParaDecidir, totalParaHoje, type PartesDoDono } from './_components/unica/partesDoDono';

type Props = Partial<PartesDoDono> & {
  businessNome: string;
  businesses: BusinessOpt[];
  usuarioNome: string;
  usuarioNomeCurto: string;
  usuarioEmail: string;
  usuarioCargo: string;
  usuarioIniciais: string;
  conversas: { fixadas: ConversaResumo[]; rotinas: Rotina[]; recentes: ConversaResumo[] };
  conversa: { id: number; titulo: string; status: string };
  mensagens: MensagemBackend[];
  sugestoesPendentes?: Sugestao[];
  metas?: Meta[];
  podeGerenciarMetas: boolean;
  podeVerCaixa?: boolean;
  podeConectarClaude?: boolean;
  modulos?: ModuloNaJana[];
  /** Ajustes › Plano: respostas da Jana na empresa neste mês (UC-JUNICA-49). */
  usoDaIa?: UsoDaIa;
  /** A IA não está respondendo (motivo e desde quando); null com ela no ar. */
  iaFora?: IaFora | null;
  /** A empresa chegou no limite de IA do mês: a conversa para e a tela diz (UC-IALIM-04). */
  limiteDaIa?: { mensagem: string } | null;
  ehDono: boolean;
  /** Quem o dono escolheu para uma área (ADR 0506, UC-JUNICA-85): só os cartões dela. Chega depois; `null` para quem não responde. */
  responsavel?: ParteDoResponsavel | null;
  /** Botões "abrir ao lado" a partir da resposta da Jana (toda empresa desde 2026-12-17, UC-JUNICA-29). */
  telasAoLadoNaConversa?: boolean;
  /** A Jana monta orçamento pela conversa para esta pessoa (UC-JUNICA-51). */
  orcamentoPelaConversa?: boolean;
  /** "Mandar foto de nota" no "+": só para quem lança conta a pagar (UC-JUNICA-65). */
  fotoDeNota?: boolean;
  /** O assunto da conversa aberta; `null` = Tudo (UC-JUNICA-55). */
  assunto?: { id: number; nome: string; meu: boolean; combinados?: string[]; dica?: string | null; decisoes?: string[] } | null;
  assuntos?: AssuntoDaJana[];
  /** A última conversa do assunto aberto, de um dia anterior (UC-JUNICA-75); vem depois da primeira pintura. */
  ultimaDoAssunto?: UltimaDoAssunto | null;
  /** Assuntos ligado para a empresa (toda empresa desde 2026-12-17, UC-JUNICA-55). */
  assuntosLigados?: boolean;
  /** Artefatos ligado para a empresa (toda empresa desde 2026-12-17, UC-JUNICA-54); só conta para o dono. */
  artefatosLigados?: boolean;
};

/** Atalho de cada botão do lado (UC-JUNICA-27); quem não tem atalho fica sem. */
const ATALHO: Partial<Record<Lado, string>> = { tarefas: 'Alt+Shift+T', ajustes: 'Alt+Shift+A' };

const BOTOES: { lado: Lado; rotulo: string; Icone: typeof Settings }[] = [
  { lado: 'tarefas', rotulo: 'Tarefas', Icone: ListChecks },
  { lado: 'artefatos', rotulo: 'Artefatos', Icone: FileText },
  { lado: 'ajustes', rotulo: 'Ajustes', Icone: Settings },
];

const LARGURA_BARRA_APERTADA = 1100;

function useCabeAoLado() {
  const ref = useRef<HTMLDivElement>(null);
  const [cabe, setCabe] = useState(true);
  const [espaco, setEspaco] = useState(0);
  // Até 1.100 px (protótipo `@container jana (max-width:1100px)`), com abas na barra, o estado vira só
  // a bolinha e as abas ganham espaço: a 1.280 com o menu aberto a barra não cabia ([W] 2026-12-18).
  const [aperta, setAperta] = useState(false);
  // Mede antes da primeira pintura: no celular a barra não pode nascer larga e depois encolher.
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el || typeof ResizeObserver === 'undefined') return;
    const medir = (w: number) => {
      setEspaco(w);
      setCabe(w >= LARGURA_LADO_A_LADO);
      setAperta(w <= LARGURA_BARRA_APERTADA);
    };
    medir(el.clientWidth);
    const ro = new ResizeObserver(([e]) => e && medir(e.contentRect.width));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  return { ref, cabe, aperta, espaco };
}

export default function TelaUnica(daTela: Props) {
  const trabalhos = useTrabalhosVivos(daTela.trabalhos);
  const props = { ...daTela, trabalhos };
  const { conversa, conversas, ehDono, mensagens, sugestoesPendentes = [] } = props;
  const semResposta = Boolean(props.iaFora || props.limiteDaIa);
  const comArtefatos = ehDono && !!props.artefatosLigados;
  // Artefatos diz "a Jana está mudando este arquivo" pela lista que veio do servidor, e a pergunta de
  // tempos em tempos só traz as tarefas. Quando um pedido de mudança sai de "trabalhando" (parou ou
  // ficou pronto), relê só Artefatos: o campo destrava e a versão nova aparece (UC-JUNICA-61).
  const chaveMudancas = (trabalhos ?? [])
    .filter((t) => t.tipo === 'mudar_artefato' && (t.estado === 'trabalhando' || t.estado === 'precisa_de_voce'))
    .map((t) => t.id)
    .join(',');
  const mudancasAntes = useRef(chaveMudancas);
  useEffect(() => {
    const antes = mudancasAntes.current ? mudancasAntes.current.split(',') : [];
    const agora = chaveMudancas ? chaveMudancas.split(',') : [];
    mudancasAntes.current = chaveMudancas;
    if (comArtefatos && antes.some((id) => !agora.includes(id))) router.reload({ only: ['artefatos'] });
  }, [chaveMudancas, comArtefatos]);
  // As decisões que esta conversa mostra: todas em Tudo, só as do assunto num assunto (UC-JUNICA-59).
  // O que está com a equipe sai da conversa do dono, até voltar ou ele pegar em Tarefas (UC-JUNICA-86).
  const [pegadas, setPegadas] = useState<ReadonlySet<number>>(() => new Set());
  const doDono = ehDono && chegou(props) ? paraODono(props, pegadas) : null;
  // "Decidir eu mesmo" grava no servidor: a tarefa sai da pessoa da área (lista, aviso e decidir).
  // Aqui ela já vem para o dono na hora; se o servidor recusar, volta para a equipe.
  const pegar = (id: number) => {
    setPegadas((s) => new Set(s).add(id));
    router.post(`/forja/motor/${id}/pegar`, {}, {
      preserveScroll: true,
      preserveState: true,
      onError: () =>
        setPegadas((s) => {
          const sem = new Set(s);
          sem.delete(id);
          return sem;
        }),
    });
  };
  // Canal Chamados (ADR 0507): só o superadmin o tem; as decisões vêm da tela de Chamados, não do motor.
  const noCanalChamados = props.assunto?.nome === 'Chamados' && !props.assunto.meu;
  const [chamadosEsperando, setChamadosEsperando] = useState<number | null>(null);
  const donoAqui = doDono ? (props.assunto ? soDoAssunto(doDono, props.assunto.decisoes ?? []) : doDono) : null;
  const [lado, setLado] = useState<Lado | null>(() => ladoInicial(ehDono, comArtefatos));
  // Os registros abertos ao lado, em abas, guardados por conversa (UC-JUNICA-23); não vão ao servidor.
  // Ficam também no navegador: a visita inteira desmonta a página, e elas voltam escondidas (UC-JUNICA-67).
  const [abasPor, setAbasPor] = useState<Record<number, AbasDaConversa>>(lerAbasGuardadas);
  useEffect(() => guardarAbas(abasPor), [abasPor]);
  const minhas = abasPor[conversa.id] ?? SEM_ABAS;
  const ficha = ativaDe(minhas);
  // UC-JUNICA-34: rascunho da Jana sem salvar num registro aberto ao lado pergunta antes de sair da conversa.
  useRascunhoAoSair(soRegistros(minhas.abas), conversa.id, Boolean(props.telasAoLadoNaConversa));
  const mudarAbas = (f: (e: AbasDaConversa) => AbasDaConversa) =>
    setAbasPor((m) => ({ ...m, [conversa.id]: f(m[conversa.id] ?? SEM_ABAS) }));
  // Teclado (UC-JUNICA-24): abrir leva o foco ao painel; fechar devolve a quem abriu.
  const [focoVez, setFocoVez] = useState(0);
  // "Peça uma tarefa" (UC-JUNICA-44): tarefa nasce pela conversa; o painel só entrega o texto a ela.
  const [pedidoDeFora, setPedidoDeFora] = useState<{ vez: number; texto: string } | null>(null);
  const pedirNaConversa = (texto: string) => setPedidoDeFora((p) => ({ vez: (p?.vez ?? 0) + 1, texto }));
  // "Pedir uma tarefa" no "+" do campo (UC-JUNICA-52): abre Tarefas com o foco no campo de pedir. Zera em qualquer outra abertura.
  const [focarPedido, setFocarPedido] = useState(0);
  const pedidosDoMais = useRef(0);
  const voltaFoco = useRef<HTMLElement | null>(null);
  const [historico, setHistorico] = useState(listaAbertaDeInicio);
  // UC-JUNICA-38: o Salvar feito na tela ao lado tem volta; a conversa oferece "Desfazer" (só nesta conversa).
  const [desfazerPor, setDesfazerPor] = useState<Record<number, OfertaDeDesfazer | null>>({});
  const [releitura, setReleitura] = useState(0);
  // A última resposta que guardou um arquivo em Artefatos (UC-JUNICA-66), só na conversa em que foi feita.
  const [guardado, setGuardado] = useState<{ conversa: number; id: number } | null>(null);
  const guardadoAqui = guardado?.conversa === conversa.id ? (props.artefatos?.find((a) => a.id === guardado.id) ?? null) : null;
  const desfazerAqui = desfazerPor[conversa.id] ?? null;
  const { ref, cabe, aperta, espaco } = useCabeAoLado();
  // A lista fica ao lado da conversa; passa por cima só quando, com o painel, não cabem os três (UC-JUNICA-93).
  const comPainel = Boolean(lado || ficha);
  const porCima = !cabe || (comPainel && espaco < LARGURA_DOS_TRES);
  const larguraDaLista = useLarguraDaLista(espaco, comPainel);
  // A largura do painel sai do que ele mostra (lista, registro ou tela ligada), como no protótipo.
  const corpoRef = useRef<HTMLDivElement>(null);
  const ladoRef = useRef<HTMLDivElement>(null);
  const divisa = useDivisa(corpoRef, ladoRef, ficha ? 'registro' : 'lista', cabe && comPainel);
  // O número conta as tarefas em aberto; a bolinha aparece quando alguma delas é para hoje ([W] 2026-12-30).
  const esperando = totalParaDecidir(props);
  const paraHoje = totalParaHoje(props);
  const bolinha = <span data-contract="unica-para-hoje" aria-hidden className="size-2 shrink-0 rounded-full bg-primary" />;

  const lembrarDeOnde = () => {
    if (!lado && !ficha && document.activeElement instanceof HTMLElement) voltaFoco.current = document.activeElement;
  };
  const abrir = (novo: Lado | null) => {
    if (novo) lembrarDeOnde();
    if (novo && !cabe) setHistorico(false);
    mudarAbas(esconder);
    setLado(novo);
    guardarLado(novo);
    if (novo) setFocoVez((v) => v + 1);
    setFocarPedido(0);
  };
  // Foto de nota (UC-JUNICA-65): a Jana lê e a conta a pagar abre preenchida ao lado; nada é gravado até o Salvar.
  const fotoDaNota = useRef<HTMLInputElement | null>(null);
  const [linhaDaNota, setLinhaDaNota] = useState<string | null>(null);
  const mandarNota = async (foto: File | undefined) => {
    if (!foto) return;
    setLinhaDaNota(LINHAS_DA_NOTA.lendo);
    const r = await lerNota(foto);
    setLinhaDaNota(r.linha);
    if (r.abrir) setFicha(r.abrir);
  };
  // O "+" do campo só com o que a Jana atende aqui (UC-JUNICA-51): orçamento com a ferramenta dele, lembrete pelo motor (só o dono).
  const mais: AcaoDoMais[] = [
    ...(props.fotoDeNota ? [{ rotulo: 'Mandar foto de nota', detalhe: 'Ela lê e prepara o lançamento', Icone: Camera, fazer: () => fotoDaNota.current?.click() }] : []),
    ...(props.orcamentoPelaConversa ? [{ rotulo: 'Fazer um orçamento', detalhe: 'Banner, adesivo, cartão', texto: 'Faça um orçamento de ', Icone: FileText }] : []),
    ...(ehDono ? [{ rotulo: 'Criar um lembrete', detalhe: 'Uma vez ou todo mês', texto: 'Me lembre de ', Icone: AlarmClock }] : []),
    // Quem vê o campo de pedir em Tarefas: o dono, com a IA respondendo (UC-JUNICA-52).
    ...(ehDono && !semResposta
      ? [{ rotulo: 'Pedir uma tarefa', detalhe: 'Levantar, comparar, preparar', Icone: ListPlus, fazer: () => { abrir('tarefas'); setFocarPedido(++pedidosDoMais.current); } }]
      : []),
  ];
  const setFicha = (r: RegistroAberto) => {
    lembrarDeOnde();
    mudarAbas((e) => abrirAba(e, r));
    setFocoVez((v) => v + 1);
  };
  // O aviso "Terminei" abre o arquivo em Artefatos (UC-JUNICA-68). O arquivo acabou de nascer e a lista
  // pode ser de antes: até a lista voltar, a aba mostra "carregando", não "não achei".
  const [buscandoArquivo, setBuscandoArquivo] = useState<number | null>(null);
  const abrirArtefato = (id: number, titulo: string) => {
    setFicha({ tipo: TIPO_ARTEFATO, id, rotulo: titulo, valor: null, destaque: null });
    setBuscandoArquivo(id);
    const recarregar = () => router.reload({ only: ['artefatos'], onFinish: () => setBuscandoArquivo(null) });
    // A mesma marca de aberto da lista; o servidor confere a empresa (404 fora dela).
    router.post(`/forja/motor/artefatos/${id}/aberto`, {}, { preserveScroll: true, preserveState: true, onFinish: recarregar });
  };
  const aberto = Boolean(lado || ficha);
  const estavaAberto = useRef(aberto);
  useEffect(() => {
    if (estavaAberto.current && !aberto) {
      const alvo = voltaFoco.current?.isConnected ? voltaFoco.current : document.querySelector<HTMLElement>('[aria-controls="jana-lado"]');
      alvo?.focus({ preventScroll: true });
      voltaFoco.current = null;
    }
    estavaAberto.current = aberto;
  }, [aberto]);

  // A lista só fecha no botão ou em Alt+Shift+C ([W] 2026-12-30: "só fecha se clicar no botão de novo"), e fechar
  // devolve o foco a quem abriu. No estreito ela cobre a conversa: aí Esc e escolher uma linha também fecham.
  const historicoRef = useRef<HTMLDivElement>(null);
  const voltaHistorico = useRef<HTMLElement | null>(null);
  const abrirHistorico = (abre: boolean) => {
    if (abre && document.activeElement instanceof HTMLElement) voltaHistorico.current = document.activeElement;
    // No estreito só um cobre a conversa: a lista toma o lugar do painel.
    if (abre && !cabe && aberto) {
      mudarAbas(esconder);
      setLado(null);
    }
    if (cabe) guardarListaAberta(abre);
    setHistorico(abre);
  };
  const montada = useRef(false);
  useEffect(() => {
    // A lista que já nasce aberta não tira o foco de onde a pessoa está.
    if (!montada.current) {
      montada.current = true;
      return;
    }
    if (!historico) {
      const alvo = voltaHistorico.current;
      voltaHistorico.current = null;
      if (alvo?.isConnected) alvo.focus({ preventScroll: true });
      return;
    }
    const el = historicoRef.current;
    if (!el) return;
    const quadro = requestAnimationFrame(() =>
      (el.querySelector<HTMLElement>('input') ?? el.querySelector<HTMLElement>('[href], button:not([disabled])'))?.focus({ preventScroll: true }),
    );
    return () => cancelAnimationFrame(quadro);
  }, [historico]);
  useEffect(() => {
    const el = historicoRef.current;
    if (!el || !historico || cabe) return;
    const tecla = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || e.defaultPrevented) return;
      e.stopPropagation();
      setHistorico(false);
    };
    el.addEventListener('keydown', tecla);
    return () => el.removeEventListener('keydown', tecla);
  }, [historico, cabe]);

  // Atalhos (UC-JUNICA-27): Alt+Shift+T abre Tarefas, Alt+Shift+A abre Ajustes, Alt+Shift+C abre
  // as conversas. Com modificador, para não roubar letra de quem digita (WCAG 2.1.4).
  const atalhos = useRef<(codigo: string) => boolean>(() => false);
  atalhos.current = (codigo) => {
    if (codigo === 'KeyC') {
      abrirHistorico(!historico);
      return true;
    }
    const alvo: Lado | null = codigo === 'KeyT' ? 'tarefas' : codigo === 'KeyA' ? 'ajustes' : null;
    if (!alvo || (alvo === 'tarefas' && !ehDono)) return false;
    abrir(lado === alvo && !ficha ? null : alvo);
    return true;
  };
  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      if (!e.altKey || !e.shiftKey || e.ctrlKey || e.metaKey) return;
      if (atalhos.current(e.code)) e.preventDefault();
    };
    document.addEventListener('keydown', tecla);
    return () => document.removeEventListener('keydown', tecla);
  }, []);
  const escolherConversa = (id: string) =>
    router.get('/ia/unica', { conversa: id }, {
      preserveScroll: true,
      preserveState: true,
      only: ['conversa', 'mensagens', 'sugestoesPendentes', 'assunto', 'ultimaDoAssunto'],
    });

  const verTudo = () =>
    router.get('/ia/unica', {}, {
      preserveScroll: true,
      preserveState: true,
      only: ['conversa', 'mensagens', 'sugestoesPendentes', 'assunto', 'ultimaDoAssunto'],
    });

  // A lista de assuntos (UC-JUNICA-89). O que já foi aberto fica neste navegador.
  const [abertas, setAbertas] = useState<ReadonlySet<string>>(lerAbertas);
  const [jaVistas, setJaVistas] = useState(vistas);
  const [filtro, setFiltro] = useState<Filtro>(SEM_FILTRO);
  const [escolhida, setEscolhida] = useState<{ id: number; vez: number } | null>(null);
  // Os chamados na lista (UC-JUNICA-94). O canal só existe para o dono da plataforma.
  const canal = props.assuntosLigados ? props.assuntos?.find((a) => !a.meu && a.nome === 'Chamados') : undefined;
  const chamados = useChamados({ listaAberta: historico, decide: !!canal, mudou: chamadosEsperando });
  const esperamNoCanal = canal ? chamados.aDecidir.length : 0;
  const novidadeEspera = !!canal && chamados.novidade;
  const estado = estadoDaJana(props, esperamNoCanal + (novidadeEspera ? 1 : 0));
  const [chamadoAberto, setChamadoAberto] = useState<number | null>(null);
  const chamadoAqui = props.assunto ? undefined : chamados.meus.find((c) => c.id === chamadoAberto);
  const linhas = linhasDaLista({
    dono: ehDono && chegou(props) ? props : null,
    pegadas,
    doResponsavel: ehDono || !props.responsavel ? [] : [...props.responsavel.propostas, ...(props.responsavel.decididas ?? [])],
    chamados: chamados.meus,
    chamadosADecidir: canal ? chamados.aDecidir : [],
    assuntos: props.assuntosLigados ? (props.assuntos ?? []) : [],
    recentes: conversas.recentes,
    abertas,
    vistas: jaVistas,
  });
  const abrirLinha = ({ chave, alvo }: Linha) => {
    setChamadoAberto(alvo.tipo === 'chamado' || alvo.tipo === 'canal' ? alvo.id : null);
    if (alvo.tipo === 'conversa') escolherConversa(alvo.id);
    else if (alvo.tipo === 'chamado') {
      chamados.ler(alvo.id);
      if (props.assunto) verTudo();
    } else if (alvo.tipo === 'canal') {
      setAbertas(guardarAberta(chave));
      if (canal && !noCanalChamados) escolherConversa(String(canal.conversa_id));
    } else {
      setAbertas(guardarAberta(chave));
      if (alvo.tipo === 'decisao') {
        setEscolhida((e) => ({ id: alvo.id, vez: (e?.vez ?? 0) + 1 }));
        // O dono vê a decisão no assunto dela (UC-JUNICA-59); quem responde por área, só em Tudo.
        const destino = ehDono ? alvo.conversa : null;
        if (destino !== null && destino !== conversa.id) escolherConversa(String(destino));
        if (destino === null && props.assunto) verTudo();
      } else {
        const trabalho = alvo.tipo === 'trabalho' ? alvo.trabalho : null;
        if (trabalho) setJaVistas(guardarVista(trabalho));
        if (trabalho?.artefato_id && comArtefatos) abrirArtefato(trabalho.artefato_id, trabalho.titulo);
        else abrir('tarefas');
      }
    }
    if (!cabe) abrirHistorico(false);
  };

  // Estreito, com duas ou mais abas, elas ocupam a linha do título do painel.
  const abasEstreitas =
    !cabe && minhas.abas.length > 1 ? (
      <AbasDoLado
        abas={minhas.abas}
        ativa={minhas.ativa}
        estreito
        onEscolher={(k) => {
          mudarAbas((e) => ({ ...e, ativa: k }));
          setFocoVez((v) => v + 1);
        }}
        onFechar={(k) => {
          mudarAbas((e) => fecharAba(e, k));
          setFocoVez((v) => v + 1);
        }}
      />
    ) : undefined;
  // O arquivo de Artefatos numa aba (UC-JUNICA-62): o mesmo que abria dentro da lista.
  const arquivo = ficha?.tipo === TIPO_ARTEFATO ? (props.artefatos?.find((a) => a.id === ficha.id) ?? null) : undefined;

  const painel = ficha && arquivo !== undefined ? (
    <MolduraDoLado titulo={ficha.rotulo} onFechar={() => abrir(null)} abas={abasEstreitas} semCabecalho={cabe} porCima={!cabe} focoVez={focoVez}>
      {arquivo ? (
        <Artefato key={arquivo.id} a={arquivo} onVoltar={() => abrir('artefatos')} />
      ) : props.artefatos && buscandoArquivo !== ficha.id ? (
        <p role="status" className="text-sm">
          Não achei mais este arquivo.
        </p>
      ) : (
        <Carregando />
      )}
    </MolduraDoLado>
  ) : ficha?.tipo === TIPO_TITULOS ? (
    <TitulosAoLado
      registro={ficha}
      focoVez={focoVez}
      releitura={releitura}
      onAbrir={setFicha}
      onVoltar={lado ? () => mudarAbas(esconder) : undefined}
      onFechar={() => abrir(null)}
      semCabecalho={cabe}
      porCima={!cabe}
      abas={abasEstreitas}
    />
  ) : ficha ? (
    <FichaAoLado
      registro={ficha}
      focoVez={focoVez}
      comTela={props.telasAoLadoNaConversa}
      conversaId={conversa.id}
      onDesfazivel={(o) => setDesfazerPor((m) => ({ ...m, [conversa.id]: o }))}
      releitura={releitura}
      onVoltar={lado ? () => mudarAbas(esconder) : undefined}
      onFechar={() => abrir(null)}
      semCabecalho={cabe}
      porCima={!cabe}
      abas={abasEstreitas}
    />
  ) : lado && (
    <PainelAoLado
      lado={lado}
      ehDono={ehDono}
      dono={props}
      metas={props.metas}
      podeGerenciarMetas={props.podeGerenciarMetas}
      podeVerCaixa={props.podeVerCaixa}
      podeConectarClaude={props.podeConectarClaude}
      modulos={props.modulos}
      usoDaIa={props.usoDaIa}
      onAbrir={abrir}
      onAbrirFicha={setFicha}
      onFechar={() => abrir(null)}
      onPedirTarefa={semResposta ? undefined : pedirNaConversa}
      focarPedido={focarPedido}
      focoVez={focoVez}
      porCima={!cabe}
      pegadas={pegadas}
      onPegar={pegar}
    />
  );
  // Tarefas e Artefatos são só do dono nesta etapa (UC-JUNICA-54).
  const botoes = BOTOES.filter((b) => (b.lado === 'artefatos' ? comArtefatos : ehDono || b.lado !== 'tarefas'));
  const novos = artefatosNovos(props);
  const contagem = (l: Lado) => (l === 'tarefas' ? esperando : l === 'artefatos' ? novos : 0);
  const nome = (l: Lado, rotulo: string) => {
    if (l === 'tarefas' && esperando > 0) return `${rotulo}, ${esperando} em aberto${paraHoje > 0 ? `, ${paraHoje} para hoje` : ''}`;
    if (l === 'artefatos' && novos > 0) return `${rotulo}, ${novos === 1 ? '1 novo' : `${novos} novos`}`;
    return rotulo;
  };

  return (
    <>
      <Head title="Jana" />
      <Stack ref={ref} gap={0} className="relative min-h-0 flex-1 overflow-hidden">
        {/* Medidas do protótipo (barra de 46 px, ícones de 18 px, nome da conversa na própria barra). */}
        <Inline asChild gap={2} className={cn('shrink-0 [&_svg]:stroke-[1.8]', cabe ? 'min-h-11.5 gap-2.5 pl-4 pr-2.5' : 'min-h-14 border-b border-border py-0.5 pl-3 pr-1.5')}>
          <header data-contract="unica-topo">
            {cabe && (
              // "Nova conversa" mora dentro do histórico, no + do cabeçalho dele (UC-JUNICA-69).
              <Inline gap={0} className="-ml-2 gap-0.5">
                <Button
                  variant="ghost"
                  size="icon"
                  className={cn('text-muted-foreground', historico && 'bg-primary/10 text-primary')}
                  aria-label="Conversas"
                  aria-keyshortcuts="Alt+Shift+C"
                  title="Conversas (Alt+Shift+C)"
                  aria-expanded={historico}
                  onClick={() => abrirHistorico(!historico)}
                >
                  <History className="size-4.5" aria-hidden />
                </Button>
              </Inline>
            )}
            <Inline asChild gap={0} justify="center" aria-hidden className="size-6.5 shrink-0 rounded-lg bg-primary text-sm font-semibold text-primary-foreground">
              <span>J</span>
            </Inline>
            <h1 className="text-[length:var(--fs-5)] font-semibold"><TituloDoMenu title="Jana" /></h1>
            {cabe && (
              <span className="min-w-0 max-w-[34ch] truncate font-medium text-muted-foreground before:mr-2 before:opacity-60 before:content-['/']">
                {conversa.titulo}
                {conversa.status === 'arquivada' && <span className="ml-2 text-[length:var(--fs-3)]">(arquivada)</span>}
              </span>
            )}
            {/* Estreito, só a pausa: a frase inteira empurrava Ajustes para fora da tela. */}
            {estado && (cabe || !estado.ligado) && (
              <Inline asChild gap={0} data-contract="unica-estado" className="shrink-0 gap-1.75 whitespace-nowrap text-[length:var(--fs-3)] text-muted-foreground">
                <span title={estado.texto}>
                  <span aria-hidden className={cn('size-1.75 rounded-full', estado.ligado ? 'bg-success' : 'bg-muted-foreground')} />
                  <span className={cn(aperta && minhas.abas.length > 0 && 'sr-only')}>{estado.texto}</span>
                </span>
              </Inline>
            )}
            {cabe ? (
              <Inline gap={1} className="ml-auto shrink-0" role="group" aria-label="Abrir ao lado">
                {botoes.map(({ lado: l, rotulo, Icone }) => {
                  const ativo = !ficha && (lado === l || (l === 'ajustes' && lado === 'metas'));
                  // Com abas abertas, só o ícone; sem abas, o nome também ([W] 2026-12-15: "se tiver espaço deixe os nomes").
                  const soIcone = minhas.abas.length > 0;
                  return (
                    <Button
                      key={l}
                      variant="ghost"
                      size={soIcone ? 'icon' : 'sm'}
                      className={cn(
                        'relative rounded-[8px] font-medium text-muted-foreground',
                        !soIcone && 'h-9 gap-1.75 px-2.75 text-[length:var(--fs-4)]',
                        ativo && 'bg-primary/10 text-primary hover:bg-primary/15 hover:text-primary',
                      )}
                      aria-expanded={ativo}
                      aria-controls="jana-lado"
                      aria-label={nome(l, rotulo)}
                      aria-keyshortcuts={ATALHO[l]}
                      title={ATALHO[l] ? `${rotulo} (${ATALHO[l]})` : rotulo}
                      onClick={() => abrir(ativo ? null : l)}
                    >
                      <Icone className="size-4.5" aria-hidden />
                      {!soIcone && <span>{rotulo}</span>}
                      {contagem(l) > 0 && (
                        <Badge
                          aria-hidden
                          className={cn(
                            'rounded-full text-[length:var(--fs-3)]',
                            soIcone ? 'absolute -right-1 top-0 h-4 min-w-4 px-1 leading-none' : 'h-4.75 min-w-4.75 px-1.25',
                          )}
                        >
                          {contagem(l)}
                        </Badge>
                      )}
                      {l === 'tarefas' && paraHoje > 0 && bolinha}
                    </Button>
                  );
                })}
              </Inline>
            ) : (
              <Inline gap={0} className="ml-auto shrink-0">
                {/* Celular (UC-JUNICA-40): a tela escondida para voltar à conversa continua aberta; este botão volta a ela. */}
                {!aberto && minhas.abas.length > 0 && (
                  <Button
                    variant="ghost"
                    size="sm"
                    className="min-h-11 min-w-11 gap-1.5 text-muted-foreground"
                    aria-label={`Voltar à tela. Abertas: ${minhas.abas.length}`}
                    aria-controls="jana-lado"
                    data-contract="voltar-a-tela"
                    onClick={() => {
                      lembrarDeOnde();
                      mudarAbas(reabrir);
                      setFocoVez((v) => v + 1);
                    }}
                  >
                    <AppWindow className="size-4.5" aria-hidden />
                    <span>Tela</span>
                  </Button>
                )}
                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="sm" className="min-h-11 min-w-11" aria-label={ehDono ? nome('tarefas', 'Abrir') : 'Abrir'}>
                      <Menu className="h-5 w-5" aria-hidden />
                      {ehDono && esperando > 0 && <Badge variant="warning">{esperando}</Badge>}
                      {ehDono && paraHoje > 0 && bolinha}
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    {botoes.map(({ lado: l, rotulo, Icone }) => (
                      <DropdownMenuItem key={l} className="min-h-11" onSelect={() => abrir(l)}>
                        <Icone className="h-4 w-4" aria-hidden /> {rotulo}
                      </DropdownMenuItem>
                    ))}
                    <DropdownMenuItem className="min-h-11" onSelect={() => abrirHistorico(!historico)}>
                      <History className="h-4 w-4" aria-hidden /> Conversas
                    </DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              </Inline>
            )}
            {/* As abas dos registros no fim da barra ([W] 2026-12-15: "venda, produção ou compra vão
                precisar de cada milímetro"): o painel do registro fica sem linha de título. */}
            {cabe && minhas.abas.length > 0 && (
              <AbasDoLado
                abas={minhas.abas}
                ativa={minhas.ativa}
                estreito={false}
                apertada={aperta}
                onEsc={() => abrir(null)}
                onEscolher={(k) => {
                  // [W] 2026-12-18 (nota 85): tocar na aba à vista não esconde o painel, leva a ele.
                  if (k === minhas.ativa && ficha) {
                    document.getElementById('jana-lado-conteudo')?.focus();
                    return;
                  }
                  lembrarDeOnde();
                  mudarAbas((e) => ({ ...e, ativa: k }));
                  setFocoVez((v) => v + 1);
                }}
                onFechar={(k) => {
                  mudarAbas((e) => fecharAba(e, k));
                  setFocoVez((v) => v + 1);
                }}
              />
            )}
            {/* Esconder é este botão, sempre à vista com um registro aberto (protótipo `.top .esconde`). */}
            {cabe && ficha && (
              <Button
                variant="ghost"
                size="icon"
                className="ml-0.5 shrink-0 rounded-[8px] text-muted-foreground"
                aria-label="Esconder o painel"
                title="Esconder o painel (Esc)"
                data-contract="unica-esconder"
                onClick={() => mudarAbas(esconder)}
              >
                <PanelRightClose className="size-4.5" aria-hidden />
              </Button>
            )}
          </header>
        </Inline>
        {props.iaFora && (
          <div className="shrink-0 px-3 pt-2">
            <FaixaIaFora iaFora={props.iaFora} />
          </div>
        )}
        {!props.iaFora && props.limiteDaIa && (
          <div className="shrink-0 px-3 pt-2">
            <FaixaLimiteDaIa mensagem={props.limiteDaIa.mensagem} />
          </div>
        )}

        <div className="relative min-h-0 flex-1">
          <Inline gap={0} align="stretch" wrap={false} className="h-full min-h-0">
            {historico && (
              <div
                ref={historicoRef}
                id="jana-lista"
                data-contract="unica-historico"
                data-por-cima={porCima || undefined}
                style={porCima ? undefined : { width: larguraDaLista.largura }}
                className={cn('h-full flex-none bg-card', porCima && 'absolute inset-y-0 left-0 z-20', porCima && (cabe ? 'w-80 shadow-lg' : 'w-full'))}
              >
                <ListaDeAssuntos
                  linhas={linhas}
                  conversaAtual={conversa.id}
                  onAbrir={abrirLinha}
                  comAssuntos={Boolean(props.assuntosLigados)}
                  filtro={filtro}
                  onFiltro={setFiltro}
                  // A conferência é tarefa da Jana, que nasce pela conversa, como "Peça uma tarefa" (UC-JUNICA-44): só o dono pede.
                  onConferir={
                    ehDono && !semResposta
                      ? (texto) => {
                          if (!cabe) abrirHistorico(false);
                          pedirNaConversa(`Confira para mim e traga os dados: ${texto}`);
                        }
                      : undefined
                  }
                />
              </div>
            )}
            {historico && !porCima && <DivisaDaLista lista={historicoRef} largura={larguraDaLista.largura} onMudar={larguraDaLista.mudar} />}
            <Inline ref={corpoRef} gap={0} align="stretch" wrap={false} className="h-full min-h-0 min-w-0 flex-1" data-contract="unica-corpo">
              <div className="h-full min-w-0 flex-1">
                {/* O que cobre a conversa inteira a tira do Tab e do leitor de tela: no estreito, a lista e o painel. */}
                <Stack gap={0} inert={!cabe && (historico || aberto)} className="h-full min-h-0">
                  {props.fotoDeNota && (
                    <input
                      ref={fotoDaNota}
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      capture="environment"
                      className="sr-only"
                      tabIndex={-1}
                      aria-label="Foto da nota"
                      data-jana-foto-nota
                      onChange={(e) => { void mandarNota(e.target.files?.[0]); e.target.value = ''; }}
                    />
                  )}
                  {props.assunto && <TopoDoAssunto assunto={props.assunto} esperam={noCanalChamados ? chamadosEsperando : donoAqui ? donoAqui.propostas.length : null} ultima={props.ultimaDoAssunto} />}
                  <JanaAssistantUiChat
                    conversaId={conversa.id}
                    semResposta={semResposta}
                    pedidoDeFora={pedidoDeFora}
                    mensagensIniciais={mensagens}
                    compacto
                    dica={props.assunto ? (props.assunto.dica ?? null) : undefined}
                    mais={mais}
                    voz
                    linhaDoCampo={linhaDaNota}
                    comandos={
                      ehDono && chegou(props)
                        ? (texto) => {
                            const c = comandoDoCampo(texto, props.emPausa);
                            if (!c) return null;
                            // A mesma rota do botão Pausar de Ajustes (UC-JUNICA-50).
                            if (c.pausar !== undefined) router.post('/forja/motor/pausa', { pausado: c.pausar }, { preserveScroll: true });
                            return c.resposta;
                          }
                        : undefined
                    }
                    registrosDaResposta={
                      props.telasAoLadoNaConversa
                        ? (ligadas) => (
                            <Stack gap={1} className="px-4 pb-3" data-contract="unica-registros-da-resposta">
                              <p className="text-xs text-muted-foreground">Abrir ao lado</p>
                              <TelasLigadas ligadas={ligadas} onAbrir={setFicha} />
                            </Stack>
                          )
                        : undefined
                    }
                    aoTerminarResposta={({ artefato }) => {
                      if (props.assunto) router.reload({ only: ['assunto'] });
                      // O que ela montou a pedido já está em Artefatos (UC-JUNICA-66): relê a lista e mostra aqui.
                      if (artefato !== null && comArtefatos) {
                        setGuardado({ conversa: conversa.id, id: artefato });
                        router.reload({ only: ['artefatos'] });
                      }
                    }}
                    graficosDaResposta={(graficos) => <GraficoNaConversa graficos={graficos} />}
                    aoAbrirAssunto={props.assuntosLigados && !props.assunto ? (a) => escolherConversa(String(a.conversa_id)) : undefined}
                    abrirSozinho={props.telasAoLadoNaConversa ? ({ abrir: _pedido, ...r }) => setFicha({ ...r, naTela: true }) : undefined}
                    fimDaConversa={(enviadas, pedidos) => (
                      <>
                        {/* Em Tudo, todas as decisões; num assunto, só as dele (UC-JUNICA-59), sem a abertura do dia. */}
                        {donoAqui && (
                          <>
                            <DecisaoNaConversa dono={donoAqui} enviadas={enviadas} pedidos={pedidos} onVerMetas={() => abrir('metas')} onAbrirFicha={setFicha} comAbertura={!props.assunto} escolhida={escolhida} chamados={canal ? { quantos: esperamNoCanal, novidade: novidadeEspera, abrir: () => escolherConversa(String(canal.conversa_id)) } : undefined} />
                            {!props.assunto && <AvisoDeTermino trabalhos={props.trabalhos ?? []} onAbrirArtefato={comArtefatos ? abrirArtefato : undefined} />}
                          </>
                        )}
                        {noCanalChamados && <ChamadosNaConversa onQuantas={setChamadosEsperando} escolhido={chamadoAberto} />}
                        {!ehDono && !props.assunto && props.responsavel && (
                          <DecisoesDoResponsavel dados={props.responsavel} enviadas={enviadas} onAbrirFicha={setFicha} escolhida={escolhida} />
                        )}
                        {chamadoAqui && <ChamadoNaConversa c={chamadoAqui} />}
                        {guardadoAqui && <GuardadoNaConversa a={guardadoAqui} onAbrir={(a) => setFicha(comoAba(a))} />}
                        <DesfazerNaConversa
                          conversaId={conversa.id}
                          oferta={desfazerAqui}
                          onDesfeito={() => {
                            setReleitura((v) => v + 1);
                            router.reload({ only: ['mensagens'] });
                          }}
                        />
                      </>
                    )}
                    belowThread={
                      sugestoesPendentes.length > 0 ? (
                        <Stack gap={2} className="max-h-64 overflow-y-auto px-4 pb-3">
                          {sugestoesPendentes.map((s) => (
                            <PropostaCard key={s.id} sugestao={s} />
                          ))}
                        </Stack>
                      ) : null
                    }
                  />
                </Stack>
              </div>
              {cabe && painel && (
                <>
                  <DivisaDoLado separador={divisa} controla="jana-lado" />
                  <div
                    ref={ladoRef}
                    style={divisa.largura ? { width: divisa.largura } : undefined}
                    className={cn('h-full min-w-0 flex-none overflow-hidden border-l border-border bg-card', !divisa.largura && 'w-[clamp(300px,32%,500px)]')}
                    data-contract="unica-lado-largura"
                  >
                    {painel}
                  </div>
                </>
              )}
            </Inline>
          </Inline>
          {!cabe && painel && <div className="absolute inset-0 z-10">{painel}</div>}
        </div>
      </Stack>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
TelaUnica.layout = (page: ReactNode) => {
  const p = dadosDaTela<Props>(page);
  return (
    <AppShellV2
      title="Jana"
      business={{ nome: p.businessNome, opcoes: p.businesses }}
      user={{
        nome: p.usuarioNome,
        nomeCurto: p.usuarioNomeCurto,
        email: p.usuarioEmail,
        cargo: p.usuarioCargo,
        iniciais: p.usuarioIniciais,
      }}
      activeConvId={String(p.conversa.id)}
    >
      {page}
    </AppShellV2>
  );
};
