// /ia/unica: a Jana numa tela só (RUNBOOK-tela-unica, etapa 2; protótipo jana-tela-unica.html).
//
// A conversa fica no centro e nunca sai do lugar, e a decisão chega nela, uma por vez. Tarefas e
// Ajustes abrem ao lado (Metas, pela conversa e por Ajustes), com a divisa que arrasta e fica guardada no navegador. Quem decide se cabe ao lado é o espaço da
// própria tela: estreito, o painel cobre a conversa, que continua viva por baixo.
//
// O que é do dono (cartões, tarefas, regras) só chega para o dono, conferido no servidor.

import { Head, router } from '@inertiajs/react';
import { History, ListChecks, Menu, Settings } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { useDefaultLayout } from 'react-resizable-panels';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { ResizableHandle, ResizablePanel, ResizablePanelGroup } from '@/Components/ui/resizable';
import type { BusinessOpt, ConversaResumo, Rotina } from '@/Components/cockpit/shared';
import AppShellV2 from '@/Layouts/AppShellV2';
import type { RegistroLigado } from '../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';
import { ConvSidePanel, PropostaCard, type MensagemBackend, type Sugestao } from './Chat';
import { JanaAssistantUiChat } from './_components/AssistantUiChat';
import { JanaConversaHeader } from './_components/JanaConversaHeader';
import type { Meta } from './_components/metaFormat';
import type { ModuloNaJana } from './_components/unica/AjustesDosModulos';
import AvisoDeTermino from './_components/unica/AvisoDeTermino';
import DecisaoNaConversa from './_components/unica/DecisaoNaConversa';
import FaixaIaFora, { type IaFora } from './_components/unica/FaixaIaFora';
import FichaAoLado, { AbasAoLado, TelasLigadas } from './_components/unica/FichaAoLado';
import PainelAoLado from './_components/unica/PainelAoLado';
import { GUARDA, guardarLado, ladoInicial, LARGURA_LADO_A_LADO, type Lado } from './_components/unica/lado';
import { useTrabalhosVivos } from './_components/unica/useTrabalhosVivos';
import { chegou, estadoDaJana, totalParaDecidir, type PartesDoDono } from './_components/unica/partesDoDono';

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
  modulos?: ModuloNaJana[];
  /** A IA não está respondendo (motivo e desde quando); null com ela no ar. */
  iaFora?: IaFora | null;
  ehDono: boolean;
  /** Botões "abrir ao lado" a partir da resposta da Jana (chave `useJanaTelasAoLadoNaConversa`). */
  telasAoLadoNaConversa?: boolean;
};

/** Registros abertos ao lado ao mesmo tempo, em abas (protótipo, PR #12470). */
const MAX_ABAS = 3;
const chaveDe = (r: RegistroLigado) => `${r.tipo}-${r.id}`;

const BOTOES: { lado: Lado; rotulo: string; Icone: typeof Settings }[] = [
  { lado: 'tarefas', rotulo: 'Tarefas', Icone: ListChecks },
  { lado: 'ajustes', rotulo: 'Ajustes', Icone: Settings },
];

const DIVISA = 'oimpresso.jana.divisa';

function useCabeAoLado() {
  const ref = useRef<HTMLDivElement>(null);
  const [cabe, setCabe] = useState(true);
  // Mede antes da primeira pintura: no celular a barra não pode nascer larga e depois encolher.
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el || typeof ResizeObserver === 'undefined') return;
    setCabe(el.clientWidth >= LARGURA_LADO_A_LADO);
    const ro = new ResizeObserver(([e]) => e && setCabe(e.contentRect.width >= LARGURA_LADO_A_LADO));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  return { ref, cabe };
}

export default function TelaUnica(daTela: Props) {
  const trabalhos = useTrabalhosVivos(daTela.trabalhos);
  const props = { ...daTela, trabalhos };
  const { conversa, conversas, ehDono, mensagens, sugestoesPendentes = [] } = props;
  const [lado, setLado] = useState<Lado | null>(() => ladoInicial(ehDono));
  // Registros (título, OS, cliente...) abertos por cima do painel, em até três abas; não ficam guardados.
  const [abas, setAbas] = useState<RegistroLigado[]>([]);
  const [ativa, setAtiva] = useState<string | null>(null);
  const ficha = abas.find((r) => chaveDe(r) === ativa) ?? null;
  const [historico, setHistorico] = useState(false);
  const { ref, cabe } = useCabeAoLado();
  // Com e sem painel são dois arranjos: cada um guarda a sua medida.
  const divisa = useDefaultLayout({
    id: DIVISA,
    panelIds: cabe && (lado || ficha) ? ['conversa', 'lado'] : ['conversa'],
    storage: GUARDA,
  });
  const esperando = totalParaDecidir(props);
  const estado = estadoDaJana(props);

  const fecharFichas = () => {
    setAbas([]);
    setAtiva(null);
  };
  const abrir = (novo: Lado | null) => {
    fecharFichas();
    setLado(novo);
    guardarLado(novo);
  };
  // Abrir de novo leva à aba que já existe; a quarta fecha a mais antiga.
  const abrirFicha = (r: RegistroLigado) => {
    const chave = chaveDe(r);
    setAbas((antes) => (antes.some((a) => chaveDe(a) === chave) ? antes.map((a) => (chaveDe(a) === chave ? r : a)) : [...antes, r].slice(-MAX_ABAS)));
    setAtiva(chave);
  };
  // O X fecha a aba e mostra a vizinha.
  const fecharAba = (r: RegistroLigado) => {
    const chave = chaveDe(r);
    const n = abas.findIndex((a) => chaveDe(a) === chave);
    const resto = abas.filter((a) => chaveDe(a) !== chave);
    setAbas(resto);
    if (chave === ativa) {
      const vizinha = resto[Math.min(n, resto.length - 1)];
      setAtiva(vizinha ? chaveDe(vizinha) : null);
    }
  };
  const escolherConversa = (id: string) =>
    router.get('/ia/unica', { conversa: id }, {
      preserveScroll: true,
      preserveState: true,
      only: ['conversa', 'mensagens', 'sugestoesPendentes'],
    });

  const painel = ficha ? (
    <FichaAoLado
      key={chaveDe(ficha)}
      registro={ficha}
      abas={abas.length > 1 ? <AbasAoLado abas={abas} ativa={chaveDe(ficha)} onEscolher={(r) => setAtiva(chaveDe(r))} onFechar={fecharAba} /> : undefined}
      onVoltar={lado ? fecharFichas : undefined}
      onFechar={() => abrir(null)}
    />
  ) : lado && (
    <PainelAoLado
      lado={lado}
      ehDono={ehDono}
      dono={props}
      metas={props.metas}
      podeGerenciarMetas={props.podeGerenciarMetas}
      podeVerCaixa={props.podeVerCaixa}
      modulos={props.modulos}
      onAbrir={abrir}
      onAbrirFicha={abrirFicha}
      onFechar={() => abrir(null)}
    />
  );
  const botoes = BOTOES.filter((b) => ehDono || b.lado !== 'tarefas');
  const nome = (l: Lado, rotulo: string) => (l === 'tarefas' && esperando > 0 ? `${rotulo}, ${esperando} para decidir` : rotulo);

  return (
    <AppShellV2
      title="Jana"
      business={{ nome: props.businessNome, opcoes: props.businesses }}
      user={{
        nome: props.usuarioNome,
        nomeCurto: props.usuarioNomeCurto,
        email: props.usuarioEmail,
        cargo: props.usuarioCargo,
        iniciais: props.usuarioIniciais,
      }}
      conversas={conversas}
      activeConvId={String(conversa.id)}
      onSelectConv={escolherConversa}
    >
      <Head title="Jana" />
      <Stack ref={ref} gap={0} className="relative min-h-0 flex-1 overflow-hidden">
        <Inline asChild gap={2} className="shrink-0 border-b border-border px-3 py-1.5">
          <header data-contract="unica-topo">
            {cabe && (
              <Button
                variant="ghost"
                size="sm"
                aria-label="Conversas"
                title="Conversas"
                aria-expanded={historico}
                onClick={() => setHistorico((v) => !v)}
              >
                <History className="h-4 w-4" aria-hidden />
              </Button>
            )}
            <h1 className="text-sm font-semibold">Jana</h1>
            {/* Estreito, só a pausa: a frase inteira empurrava Ajustes para fora da tela. */}
            {estado && (cabe || !estado.ligado) && (
              <Badge variant={estado.ligado ? 'neutral' : 'warning'} data-contract="unica-estado">
                {estado.texto}
              </Badge>
            )}
            {cabe ? (
              <Inline gap={1} className="ml-auto" role="group" aria-label="Abrir ao lado">
                {botoes.map(({ lado: l, rotulo, Icone }) => {
                  const ativo = !ficha && (lado === l || (l === 'ajustes' && lado === 'metas'));
                  return (
                    <Button
                      key={l}
                      variant={ativo ? 'secondary' : 'ghost'}
                      size="sm"
                      aria-expanded={ativo}
                      aria-controls="jana-lado"
                      aria-label={nome(l, rotulo)}
                      onClick={() => abrir(ativo ? null : l)}
                    >
                      <Icone className="h-4 w-4" aria-hidden />
                      <span>{rotulo}</span>
                      {l === 'tarefas' && esperando > 0 && <Badge variant="warning">{esperando}</Badge>}
                    </Button>
                  );
                })}
              </Inline>
            ) : (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="ghost" size="sm" className="ml-auto min-h-11 min-w-11" aria-label={ehDono ? nome('tarefas', 'Abrir') : 'Abrir'}>
                    <Menu className="h-5 w-5" aria-hidden />
                    {ehDono && esperando > 0 && <Badge variant="warning">{esperando}</Badge>}
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  {botoes.map(({ lado: l, rotulo, Icone }) => (
                    <DropdownMenuItem key={l} className="min-h-11" onSelect={() => abrir(l)}>
                      <Icone className="h-4 w-4" aria-hidden /> {rotulo}
                    </DropdownMenuItem>
                  ))}
                  <DropdownMenuItem className="min-h-11" onSelect={() => setHistorico(true)}>
                    <History className="h-4 w-4" aria-hidden /> Conversas
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            )}
          </header>
        </Inline>
        {props.iaFora && (
          <div className="shrink-0 px-3 pt-2">
            <FaixaIaFora iaFora={props.iaFora} />
          </div>
        )}

        <div className="relative min-h-0 flex-1">
          <ResizablePanelGroup id={DIVISA} defaultLayout={divisa.defaultLayout} onLayoutChanged={divisa.onLayoutChanged}>
            <ResizablePanel id="conversa" minSize="35%">
              <Stack gap={0} className="h-full min-h-0">
                {cabe && <JanaConversaHeader titulo={conversa.titulo} status={conversa.status} />}
                <JanaAssistantUiChat
                  conversaId={conversa.id}
                  mensagensIniciais={mensagens}
                  compacto
                  registrosDaResposta={
                    props.telasAoLadoNaConversa
                      ? (ligadas) => (
                          <Stack gap={1} className="px-4 pb-3" data-contract="unica-registros-da-resposta">
                            <p className="text-xs text-muted-foreground">Abrir ao lado</p>
                            <TelasLigadas ligadas={ligadas} onAbrir={abrirFicha} />
                          </Stack>
                        )
                      : undefined
                  }
                  fimDaConversa={(enviadas, pedidos) =>
                    ehDono && chegou(props) ? (
                      <>
                        <DecisaoNaConversa dono={props} enviadas={enviadas} pedidos={pedidos} onVerMetas={() => abrir('metas')} onAbrirFicha={abrirFicha} />
                        <AvisoDeTermino trabalhos={props.trabalhos ?? []} />
                      </>
                    ) : null
                  }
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
            </ResizablePanel>
            {cabe && painel && (
              <>
                <ResizableHandle withHandle aria-label="Ajustar a divisa entre a conversa e o painel" />
                <ResizablePanel id="lado" defaultSize="45%" minSize="28%">
                  {painel}
                </ResizablePanel>
              </>
            )}
          </ResizablePanelGroup>
          {!cabe && painel && <div className="absolute inset-0 z-10">{painel}</div>}
          {historico && (
            <Inline gap={0} align="stretch" data-contract="unica-historico" className="absolute inset-y-0 left-0 z-20 w-[min(300px,86%)] bg-background shadow-lg [&>aside]:w-full">
              <ConvSidePanel
                fixadas={conversas.fixadas}
                recentes={conversas.recentes}
                activeConvId={String(conversa.id)}
                onSelectConv={escolherConversa}
                aberto
                estreito
                onToggle={() => setHistorico(false)}
                hrefNova="/ia/conversas/nova?volta=unica"
                urlBusca="/ia/unica/conversas/busca"
              />
            </Inline>
          )}
        </div>
      </Stack>
    </AppShellV2>
  );
}
