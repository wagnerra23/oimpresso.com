// As decisões do dia: cartões para decidir (filtro por objetivo, lote), as decididas dos últimos
// 7 dias e as tarefas do gerente. Uma peça só para /forja/motor e para a tela única da Jana
// (RUNBOOK-tela-unica, etapa 2): os dados, a aprovação pelo hash e o desfazer são os mesmos.
//
// `alvo` é o cartão que alguém pediu para abrir (resposta da conversa, ?cartao=ID): a lista tira o
// filtro que o esconde, rola até ele e avisa `onAlvo(null)`.

import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Switch } from '@/Components/ui/switch';
import CartaoProposta from './CartaoProposta';
import { DesfazerNoCartao } from './JanelaDeDesfazer';
import TarefasDoGerente from './TarefasDoGerente';
import {
  ROTULO_OBJETIVO,
  VARIANTE_ESTADO,
  type Cartao,
  type ItemDoLote,
  type MotivoRecusa,
  type Objetivo,
  type TrabalhoDoGerente,
} from './tipos';

const STATUS: Record<string, string> = {
  aprovada: 'Aprovada',
  parqueada: 'Deixada para depois',
  recusada: 'Recusada',
};

// Filtro "Só o que precisa de mim": guardado na URL (?ver=meu|tudo) e no navegador.
const CHAVE_FILTRO = 'forja.motor.so_o_que_precisa';

function filtroInicial(padrao: boolean): boolean {
  if (typeof window === 'undefined') return padrao;
  const daUrl = new URLSearchParams(window.location.search).get('ver');
  if (daUrl === 'meu') return true;
  if (daUrl === 'tudo') return false;
  try {
    const guardado = window.localStorage.getItem(CHAVE_FILTRO);
    if (guardado === '1') return true;
    if (guardado === '0') return false;
  } catch {
    // navegador sem localStorage: fica o padrão
  }
  return padrao;
}

function guardarFiltro(ligado: boolean) {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(CHAVE_FILTRO, ligado ? '1' : '0');
  } catch {
    // sem localStorage: fica só na URL
  }
  const url = new URL(window.location.href);
  url.searchParams.set('ver', ligado ? 'meu' : 'tudo');
  window.history.replaceState(window.history.state, '', url.toString());
}

export type DadosDasDecisoes = {
  objetivos: Objetivo[];
  propostas: Cartao[];
  decididas: Cartao[];
  envioLigado: boolean;
  motivosRecusa: MotivoRecusa[];
  trabalhos?: TrabalhoDoGerente[];
};

export default function DecisoesDoDia({
  objetivos,
  propostas,
  decididas,
  envioLigado,
  motivosRecusa,
  trabalhos,
  alvo,
  onAlvo,
}: DadosDasDecisoes & { alvo: number | null; onAlvo: (id: number | null) => void }) {
  const [filtro, setFiltro] = useState<string>('todos');

  const totalPropostas = useMemo(() => objetivos.reduce((soma, o) => soma + o.total, 0), [objetivos]);
  const visiveis = useMemo(
    () => (filtro === 'todos' ? propostas : propostas.filter((c) => c.objetivo === filtro)),
    [filtro, propostas],
  );
  const rotuloFiltro = filtro === 'todos' ? null : (ROTULO_OBJETIVO[filtro] ?? filtro);

  // Lote: os cartões escolhidos, cada um com o hash do que o dono viu (e o texto, se editou).
  const [lote, setLote] = useState<Record<number, ItemDoLote>>({});
  const [aprovandoLote, setAprovandoLote] = useState(false);
  const selecionar = useCallback((id: number, item: ItemDoLote | null) => {
    setLote((atual) => {
      const novo = { ...atual };
      if (item) novo[id] = item;
      else delete novo[id];
      return novo;
    });
  }, []);
  const escolhidos = Object.values(lote).filter((i) => propostas.some((c) => c.id === i.tarefa));
  const aprovarLote = () => {
    setAprovandoLote(true);
    router.post(
      '/forja/motor/lote',
      { itens: escolhidos },
      { preserveScroll: true, onSuccess: () => setLote({}), onFinish: () => setAprovandoLote(false) },
    );
  };
  const erroLote = (usePage().props as { errors?: Record<string, string> }).errors?.lote ?? null;

  // "Só o que precisa de mim": esconde o que o motor acompanha sozinho. Ligado por padrão
  // quando há algo pendente; a escolha do dono fica na URL e no navegador.
  const tarefasDoGerente = trabalhos ?? [];
  const pendentes =
    propostas.length > 0 ||
    decididas.some((c) => c.estado?.precisa_de_voce) ||
    tarefasDoGerente.some((t) => t.estado === 'precisa_de_voce');
  const [soQuePrecisa, setSoQuePrecisa] = useState<boolean>(() => filtroInicial(pendentes));
  const mudarSoQuePrecisa = (ligado: boolean) => {
    setSoQuePrecisa(ligado);
    guardarFiltro(ligado);
  };
  const decididasVisiveis = useMemo(
    () => (soQuePrecisa ? decididas.filter((c) => c.estado?.precisa_de_voce) : decididas),
    [soQuePrecisa, decididas],
  );
  const acompanhadas = decididas.length - decididasVisiveis.length;

  // Botão "Abrir o cartão": rola até ele (aprovar é lá, vendo a mensagem exata). Se um filtro
  // esconde o cartão, o filtro sai; se a tela ainda não tem o cartão, recarrega a lista uma vez.
  const [destaque, setDestaque] = useState<number | null>(null);
  const recarregou = useRef(false);
  useEffect(() => {
    if (alvo == null) return;
    const naProposta = propostas.some((c) => c.id === alvo);
    const naDecidida = decididas.some((c) => c.id === alvo);
    if (naProposta && !visiveis.some((c) => c.id === alvo)) {
      setFiltro('todos');
      return;
    }
    if (naDecidida && !decididasVisiveis.some((c) => c.id === alvo)) {
      setSoQuePrecisa(false);
      return;
    }
    if (!naProposta && !naDecidida) {
      if (!recarregou.current) {
        recarregou.current = true;
        router.reload({ only: ['propostas', 'decididas', 'objetivos', 'sugestoes'] });
      } else {
        recarregou.current = false;
        onAlvo(null);
      }
      return;
    }
    document
      .querySelector(`[data-testid="motor-proposta-${alvo}"], [data-testid="motor-decidida-${alvo}"]`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    recarregou.current = false;
    setDestaque(alvo);
    onAlvo(null);
  }, [alvo, propostas, decididas, visiveis, decididasVisiveis, onAlvo]);
  // Link de fora (ferramenta MCP do dono, WhatsApp): /forja/motor?cartao=ID abre já no cartão.
  useEffect(() => {
    const id = Number(new URLSearchParams(window.location.search).get('cartao'));
    if (Number.isInteger(id) && id > 0) onAlvo(id);
  }, [onAlvo]);
  useEffect(() => {
    if (destaque == null) return;
    const id = window.setTimeout(() => setDestaque(null), 2500);
    return () => window.clearTimeout(id);
  }, [destaque]);

  return (
    <>
      <section data-contract="propostas" className="mt-8 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold">Para decidir ({totalPropostas})</h2>
          <div data-contract="filtro-precisa-de-mim" className="flex items-center gap-2 text-sm">
            <Switch id="filtro-precisa-de-mim" checked={soQuePrecisa} onCheckedChange={(v) => mudarSoQuePrecisa(v === true)} />
            <label htmlFor="filtro-precisa-de-mim">Só o que precisa de mim</label>
          </div>
        </div>
        <div data-contract="filtro-objetivo" role="group" aria-label="Filtrar por objetivo" className="flex flex-wrap gap-2">
          <Button
            size="sm"
            variant={filtro === 'todos' ? 'default' : 'outline'}
            aria-pressed={filtro === 'todos'}
            onClick={() => setFiltro('todos')}
          >
            Todos ({totalPropostas})
          </Button>
          {objetivos.map((o) => (
            <Button
              key={o.chave}
              size="sm"
              variant={filtro === o.chave ? 'default' : 'outline'}
              aria-pressed={filtro === o.chave}
              disabled={o.total === 0 && filtro !== o.chave}
              onClick={() => setFiltro(o.chave)}
            >
              {o.rotulo} ({o.total})
            </Button>
          ))}
        </div>
        {visiveis.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {rotuloFiltro
              ? `Nada de ${rotuloFiltro.toLowerCase()} para decidir agora.`
              : 'Nada para decidir agora. O motor roda todo dia às 5h30.'}
          </p>
        ) : (
          visiveis.map((c) => (
            <CartaoProposta
              key={c.id}
              c={c}
              destacado={destaque === c.id}
              envioLigado={envioLigado}
              motivos={motivosRecusa ?? []}
              selecionado={!!lote[c.id]}
              onSelecionar={selecionar}
            />
          ))
        )}
        {escolhidos.length > 0 && (
          <div data-contract="lote" className="sticky bottom-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-background p-3 shadow-sm">
            <span className="text-sm">
              {escolhidos.length === 1 ? '1 mensagem escolhida' : `${escolhidos.length} mensagens escolhidas`}, cada uma do
              jeito que está no cartão.
            </span>
            <div className="flex gap-2">
              <Button size="sm" variant="ghost" onClick={() => setLote({})}>
                Limpar
              </Button>
              <Button size="sm" disabled={aprovandoLote} onClick={aprovarLote}>
                {escolhidos.length === 1 ? 'Aprovar a 1' : `Aprovar as ${escolhidos.length}`}
              </Button>
            </div>
          </div>
        )}
        {erroLote && (
          <p role="alert" className="whitespace-pre-line text-xs text-destructive">
            {erroLote}
          </p>
        )}
      </section>

      {decididas.length > 0 && (
        <section data-contract="decididas" className="mt-8">
          <h2 className="text-sm font-semibold">
            {soQuePrecisa ? 'Decididas que ainda precisam de você' : 'Decididas nos últimos 7 dias'}
          </h2>
          {decididasVisiveis.length === 0 && (
            <p className="mt-2 text-sm text-muted-foreground">Nenhuma decidida precisa de você agora.</p>
          )}
          <ul className="mt-2 divide-y divide-border text-sm">
            {decididasVisiveis.map((c) => (
              <li
                key={c.id}
                data-testid={`motor-decidida-${c.id}`}
                className={`space-y-1 py-2 ${destaque === c.id ? 'rounded-md ring-2 ring-primary' : ''}`}
              >
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span>{c.titulo}</span>
                  {c.estado ? (
                    <Badge variant={VARIANTE_ESTADO[c.estado.chave] ?? 'neutral'}>{c.estado.rotulo}</Badge>
                  ) : (
                    <span className="text-xs text-muted-foreground">{STATUS[c.status] ?? c.status}</span>
                  )}
                </div>
                {(c.estado?.detalhe || c.motivo) && (
                  <p className="text-xs text-muted-foreground">{c.estado?.detalhe ?? c.motivo}</p>
                )}
                {c.estado?.proximo && <p className="text-xs">Próximo passo: {c.estado.proximo}</p>}
                {c.desfazer_ate && <DesfazerNoCartao tarefa={c.id} ate={c.desfazer_ate} />}
                {c.mensagem?.texto && (
                  <details className="text-xs text-muted-foreground">
                    <summary className="cursor-pointer">
                      Mensagem{c.mensagem.editada ? ' (texto seu)' : ''} para {c.mensagem.destinatario?.nome}
                    </summary>
                    <p className="mt-1 whitespace-pre-line">{c.mensagem.texto}</p>
                  </details>
                )}
              </li>
            ))}
          </ul>
          {soQuePrecisa && acompanhadas > 0 && (
            <p data-contract="decididas-acompanhadas" className="mt-2 text-xs text-muted-foreground">
              {acompanhadas === 1
                ? '1 decidida o motor acompanha sozinho.'
                : `${acompanhadas} decididas o motor acompanha sozinho.`}{' '}
              <button type="button" className="underline" onClick={() => mudarSoQuePrecisa(false)}>
                Mostrar tudo
              </button>
            </p>
          )}
        </section>
      )}

      <TarefasDoGerente
        trabalhos={tarefasDoGerente}
        onVerCartao={(id) => {
          recarregou.current = false;
          onAlvo(id);
        }}
      />
    </>
  );
}
