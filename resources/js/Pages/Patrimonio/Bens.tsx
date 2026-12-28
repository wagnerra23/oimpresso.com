// @patrimonio
//   tela: /asset/assets  (rota `assets.index` — a URL NÃO mudou na migração)
//   modulo: Modules/AssetManagement  (NÃO existe Modules/Patrimonio — ADR 0394)
//   adrs: 0394 (endereço de UI do Patrimônio), 0104 (MWART), 0093 (multi-tenant Tier 0),
//         0180 (sidebar v3 · ghosts), 0253 (primitivos de layout)
//   runbook: memory/requisitos/AssetManagement/RUNBOOK-bens.md
//   charter: ./Bens.charter.md · casos: ./Bens.casos.md
//   fonte visual: prototipo-ui/cowork/Wagner/patrimonio-page.jsx (aba `bens`, :355) — ALVO, não
//                 decisão de produto (`06-ui-bloqueada.md`)
//
// PRIMEIRA tela Inertia do módulo. Ela funda `_shared/` — as outras 6 herdam.
//
// ONDA 1 — o que a tela faz e o que ela deliberadamente adia está no §5 do RUNBOOK e nos
// Non-Goals do charter, com o motivo de cada um. Os três que mais saltam ao comparar com o
// protótipo lado a lado:
//
//   • os sub-recortes "Garantia crítica" (2026-09-29, D-GARANTIAS) e "Em manutenção"
//     (2026-09-30, [W]) filtram e contam no SERVIDOR (`?recorte=`), nunca na página que chegou;
//   • sem o total somado do rodapé — é número de VALOR, e valor exige a REGRA MESTRE
//     (prova por dois caminhos + antes→depois pro [W]). O valor POR LINHA entra, que é o
//     que o Blade já mostrava;
//   • sem seleção em lote — as duas ações em lote do protótipo não têm endpoint hoje.
//
// Nada disso é regressão vs. o Blade na LISTAGEM: tudo que a tela legada mostrava está aqui.
//
// ─── Cadastro: drawer "Adicionar recurso" (2026-09-23) ──────────────────────────────
//
// Cadastrar bem acontece em drawer, sem sair da lista (`_shared/CadastroBemDrawer.tsx`,
// desenho do `BemForm` do protótipo). Abre pelo botão do header, pelo CTA do vazio e por
// `?novo=1` na URL — é assim que o "Adicionar recurso" do Painel chega aqui.
//
// ─── Por que NÃO há alocar (editar e manutenção voltaram em 2026-09-30 — ver AcoesDaLinha) ──
//
// MEDIDO em produção (biz=1, 2026-09-23), não presumido: `AssetController::{create,edit}`,
// `AssetAllocationController::create` e `AssetMaitenanceController::create` só respondem
// dentro de `if (request()->ajax())` — fora dele caem no fim e devolvem **200 com 0 bytes**.
// E as views são FRAGMENTOS de modal jQuery (`<div class="modal-dialog">`), feitas pra
// serem injetadas na lista Blade que não existe mais. Um `<a href>` pra lá abre página em
// branco — afordância falsa, a mesma que a irmã `Alocacoes.tsx` já tinha medido e retirado.
// Trazer esses formulários pra cá é converter em drawer React, e isso é escrita de VALOR e
// QUANTIDADE: REGRA MESTRE Tier 0, outra onda (`[BACKLOG]` do casos).
//
// Excluir FICA, em `AlertDialog` do DS (`_shared/ConfirmarExclusao.tsx`, desde 2026-11-05 —
// antes era `window.confirm` + `router.delete`, que recebia o JSON do `destroy` ajax).
//
// Layout por PRIMITIVOS (ADR 0253) — `Stack`/`Inline`, nunca `<div className="flex gap-4">`
// solto; o `layout-primitives-guard` é catraca e reprova adotante novo.

import { Deferred, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Eye, Pencil, Trash2, Wrench } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DataTable, { type EstadoDaLinha } from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Stack, Inline } from '@/Components/layout';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import PatrimonioSubNav from './_shared/PatrimonioSubNav';
import CadastroBemDrawer from './_shared/CadastroBemDrawer';
import DetalheBemDrawer, { type BemDetalhe } from './_shared/DetalheBemDrawer';
import FalhaDeCarga from './_shared/FalhaDeCarga';
import { useFalhaDeferida } from './_shared/falhaDeferida';
import ConfirmarExclusao from './_shared/ConfirmarExclusao';
import { toast } from 'sonner';
import type { BemEdicao } from './_shared/cadastroBem';
import type { ColumnDef } from '@tanstack/react-table';

/* ─── Contrato com o backend ──────────────────────────────────────────────────── */

interface Garantia {
  inicio: string;
  fim: string;
  dias_restantes: number;
}

interface Bem {
  id: number;
  asset_code: string;
  nome: string;
  modelo: string | null;
  categoria: string | null;
  local: string | null;
  quantidade: number;
  /** ⚠️ alocado − revogado. Herda o resíduo Tier 0 do §9 do RUNBOOK (as duas agregações do
   *  `index()` não filtram por `business_id`) — NÃO é número auditado até a thread dona do
   *  gêmeo fechar. Continua na tela porque o Blade já o mostrava: escondê-lo seria regressão
   *  e não consertaria o dado. */
  alocado: number;
  alocavel: boolean;
  valor_unitario: number;
  compra_em: string | null;
  garantia: Garantia | null;
  em_manutencao: number;
  imagem_url: string | null;
}

interface Paginator<T> {
  data: T[];
  total: number;
  current_page: number;
  last_page: number;
  from: number | null;
  to: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface FiltrosAtivos {
  q?: string | null;
  location_id?: string | number | null;
  category_id?: string | number | null;
  purchase_type?: string | null;
  is_allocatable?: string | number | null;
  /** Sub-recorte da lista — whitelist no servidor; `null` = todos. */
  recorte?: 'garantia' | 'manutencao' | null;
  sort?: string | null;
  dir?: string | null;
}

interface Props {
  /** Deferida (contador da aba). Ausente no primeiro paint -- o pill so aparece depois. */
  abas_contadores?: Record<string, number> | null;
  /** Deferida — ausente no primeiro paint, por isso opcional. */
  bens?: Paginator<Bem>;
  /** Deferida — contagem de cada sub-recorte sobre o CONJUNTO, calculada no servidor. */
  recortes_contagem?: { garantia: number; manutencao: number } | null;
  filtros: FiltrosAtivos;
  opcoes: {
    locais: Record<string, string>;
    categorias: Record<string, string>;
    tipos_compra: Record<string, string>;
  };
  /** Bem aberto no drawer de detalhe (`?bem=ID`); `null` = drawer fechado. */
  bem_selecionado?: number | null;
  /** Deferida — detalhe do bem aberto; `null` = não encontrado nesta empresa. */
  bem_detalhe?: BemDetalhe | null;
  /** `business.date_format` — o drawer de cadastro converte a data pra ele antes do POST. */
  formato_data: string;
  permissoes: {
    criar: boolean;
    editar: boolean;
    excluir: boolean;
    manutencao: boolean;
  };
  /** Só em `GET /asset/assets/{id}/edit`: o bem gravado, escopado por business. Abre o drawer em modo editar. */
  edicao?: BemEdicao | null;
  /** Só em `GET /asset/assets/create`: abre o drawer de cadastro. */
  abrir_cadastro?: boolean;
}

/* ─── Formatação ──────────────────────────────────────────────────────────────── */

// Mesmo par que `Manufacturing/Index.tsx` usa — locale da casa, sem lib nova.
function moeda(valor: number): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(valor ?? 0);
}

function quantidade(valor: number): string {
  return new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 }).format(valor ?? 0);
}

/* ─── Células ─────────────────────────────────────────────────────────────────── */

function SemValor() {
  return <span className="text-muted-foreground">—</span>;
}

/**
 * Selo de garantia — a mesma leitura do Blade (`in_warranty` / `not_in_warranty` + janela e
 * dias restantes). Sem faixa de criticidade: "garantia crítica" é recorte do SERVIDOR
 * (`?recorte=garantia`, D-GARANTIAS) — derivá-la aqui de `dias_restantes` seria uma segunda
 * regra, que diverge da primeira (charter, Anti-hooks).
 */
function SeloGarantia({ garantia }: { garantia: Garantia | null }) {
  if (!garantia) return <Badge variant="neutral" dot>Sem garantia vigente</Badge>;
  return (
    <Stack gap={0}>
      <Badge variant="success" dot>Em garantia</Badge>
      <small className="text-muted-foreground">
        {garantia.inicio} ~ {garantia.fim} · {garantia.dias_restantes} dia
        {garantia.dias_restantes === 1 ? '' : 's'}
      </small>
    </Stack>
  );
}

function BotaoAcao({
  titulo,
  perigo,
  onClick,
  children,
}: {
  titulo: string;
  perigo?: boolean;
  onClick: () => void;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      title={titulo}
      onClick={(e) => {
        e.stopPropagation();
        onClick();
      }}
      className={
        'inline-flex h-7 w-7 items-center justify-center rounded-md border border-transparent hover:border-border ' +
        (perigo ? 'text-destructive hover:bg-destructive/10' : 'text-muted-foreground hover:text-foreground')
      }
    >
      {children}
      <span className="sr-only">{titulo}</span>
    </button>
  );
}

/**
 * Ação por linha — EDITAR, ENVIAR PRA MANUTENÇÃO e EXCLUIR. Alocar e mandar pra manutenção
 * saíram em 2026-09-23: apontavam pra endpoints que só respondem sob `ajax()` e abriam página
 * em branco (ver o docblock do topo). Editar VOLTOU em 2026-09-30 (thread 17): `GET
 * /asset/assets/{id}/edit` agora devolve esta mesma Page com o drawer aberto em modo editar.
 *
 * Enviar pra manutenção VOLTOU em 2026-09-30, depois da thread 19: `GET
 * /asset/asset-maintenance/create?asset_id={id}` devolve a tela de Manutenções com o drawer
 * aberto e o bem já escolhido (o servidor só pré-seleciona bem DA EMPRESA). É botão com
 * `router.get`, não `<a href>` — o UC-BENS-04 segue valendo. Não escreve valor nem quantidade:
 * a manutenção não tem coluna de valor. A permissão é a MESMA que o `create()` de manutenção
 * exige (`permissoes.manutencao` = view_all || view_own), então o botão não promete o que o
 * servidor recusaria. Alocar segue fora (é quantidade — outra onda).
 *
 * Excluir só PEDE a confirmação: quem abre o `AlertDialog` e fala com o `destroy` é a Page
 * (`ConfirmarExclusao`), porque o diálogo precisa sobreviver ao re-render da tabela.
 *
 * `stopPropagation` porque a linha inteira é clicável.
 */
function AcoesDaLinha({ bem, permissoes, onExcluir }: { bem: Bem; permissoes: Props['permissoes']; onExcluir: (bem: Bem) => void }) {
  const excluir = () => onExcluir(bem);

  const editar = () => router.get(`/asset/assets/${bem.id}/edit`, {}, { preserveScroll: true });

  const enviarManutencao = () => router.get('/asset/asset-maintenance/create', { asset_id: bem.id });

  return (
    <Inline gap={1}>
      {permissoes.editar ? (
        <BotaoAcao titulo={`Editar — ${bem.nome}`} onClick={editar}>
          <Pencil size={14} aria-hidden="true" />
        </BotaoAcao>
      ) : null}
      {permissoes.manutencao ? (
        <BotaoAcao titulo={`Enviar pra manutenção — ${bem.nome}`} onClick={enviarManutencao}>
          <Wrench size={14} aria-hidden="true" />
        </BotaoAcao>
      ) : null}
      {permissoes.excluir ? (
        <BotaoAcao titulo={`Excluir — ${bem.nome}`} perigo onClick={excluir}>
          <Trash2 size={14} aria-hidden="true" />
        </BotaoAcao>
      ) : null}
    </Inline>
  );
}

/* ─── Colunas ─────────────────────────────────────────────────────────────────── */

// GEOMETRIA declarada (`meta.width`): uma largura declarada põe a tabela em
// `table-layout: fixed`, e é assim que a rolagem horizontal do wrapper passa a funcionar em
// vez de espremer coluna. TODAS as colunas declaram largura, e o piso da tabela é a SOMA delas
// (default do `DataTable`) — a rolagem horizontal do wrapper faz o resto.
//
// `nome` tem 250px, a largura que o protótipo declara para "Bem" (`patrimonio-page.jsx:288`).
// Até 2026-09-30 ela ficava sem largura para ser a coluna fluida, com `minTableWidth={1280}`;
// só que as outras 11 já somavam 1376px, então sob layout fixo sobrava ZERO pra ela — medido em
// produção: `th` de "Bem" com 0px e o texto transbordando sobre "Categoria" ("Bategoria").
// Travado por `tests/js/patrimonio-bens-colunas.test.tsx`.
function colunas(permissoes: Props['permissoes'], onExcluir: (bem: Bem) => void): ColumnDef<Bem, unknown>[] {
  return [
    {
      id: 'acoes',
      header: 'Ações',
      // A ação vem primeiro, como no protótipo (`:284`): a tabela é mais larga que a janela
      // e o botão primário não pode nascer fora do viewport.
      cell: ({ row }) => <AcoesDaLinha bem={row.original} permissoes={permissoes} onExcluir={onExcluir} />,
      meta: { width: 148 },
    },
    {
      id: 'asset_code',
      header: 'Código',
      accessorFn: (b) => b.asset_code,
      cell: ({ row }) => row.original.asset_code,
      meta: { width: 116, mono: true },
    },
    {
      id: 'imagem',
      header: 'Imagem',
      cell: ({ row }) =>
        row.original.imagem_url ? (
          <a
            href={row.original.imagem_url}
            target="_blank"
            rel="noopener noreferrer"
            title={`Ver imagem de ${row.original.nome}`}
            onClick={(e) => e.stopPropagation()}
            className="inline-flex items-center justify-center text-muted-foreground hover:text-foreground"
          >
            <Eye size={15} aria-hidden="true" />
            <span className="sr-only">Ver imagem de {row.original.nome}</span>
          </a>
        ) : (
          <SemValor />
        ),
      meta: { width: 78, align: 'center' },
    },
    {
      id: 'nome',
      header: 'Bem',
      accessorFn: (b) => b.nome,
      meta: { width: 250 },
      cell: ({ row }) => {
        const b = row.original;
        return (
          <Stack gap={0}>
            {/* `break-words` e não `truncate`: sob `table-layout: fixed` a célula não cresce,
                e o nome é a informação principal da linha — escondê-lo em reticências troca
                um problema de layout por um de leitura. */}
            <span className="font-medium break-words">{b.nome}</span>
            {b.modelo ? <small className="text-muted-foreground">{b.modelo}</small> : null}
          </Stack>
        );
      },
    },
    {
      id: 'categoria',
      header: 'Categoria',
      accessorFn: (b) => b.categoria,
      cell: ({ row }) => row.original.categoria ?? <SemValor />,
      meta: { width: 140 },
    },
    {
      id: 'local',
      header: 'Local',
      accessorFn: (b) => b.local,
      cell: ({ row }) => row.original.local ?? <SemValor />,
      meta: { width: 136 },
    },
    {
      id: 'quantidade',
      header: 'Qtd',
      accessorFn: (b) => b.quantidade,
      cell: ({ row }) => quantidade(row.original.quantidade),
      meta: { width: 84, align: 'right', mono: true },
    },
    {
      id: 'alocado',
      header: 'Alocado',
      cell: ({ row }) => {
        const b = row.original;
        if (!b.alocavel) return <SemValor />;
        return (
          <span className={b.alocado ? 'font-semibold' : 'text-muted-foreground'}>
            {quantidade(b.alocado)}
          </span>
        );
      },
      meta: { width: 92, align: 'right', mono: true },
    },
    {
      id: 'valor_unitario',
      header: 'Valor unitário',
      accessorFn: (b) => b.valor_unitario,
      // Valor POR LINHA, como o Blade fazia. O total somado é outra onda — §5 do RUNBOOK.
      cell: ({ row }) => moeda(row.original.valor_unitario),
      meta: { width: 132, align: 'right', mono: true },
    },
    {
      id: 'garantia',
      header: 'Garantia',
      cell: ({ row }) => <SeloGarantia garantia={row.original.garantia} />,
      meta: { width: 190 },
    },
    {
      id: 'compra_em',
      header: 'Compra',
      accessorFn: (b) => b.compra_em,
      cell: ({ row }) => row.original.compra_em ?? <SemValor />,
      meta: { width: 110, mono: true },
    },
    {
      id: 'situacao',
      header: 'Situação',
      cell: ({ row }) => {
        const n = row.original.em_manutencao;
        return n > 0 ? (
          <Badge variant="warning" dot>{n === 1 ? '1 em manutenção' : `${n} em manutenção`}</Badge>
        ) : (
          <Badge variant="success" dot>Operando</Badge>
        );
      },
      meta: { width: 150 },
    },
  ];
}

/* ─── Filtros ─────────────────────────────────────────────────────────────────── */

/** Tira nulo/vazio pra não empurrar `?location_id=` vazio na URL. */
function limpar(filtros: FiltrosAtivos): Record<string, string> {
  const saida: Record<string, string> = {};
  for (const [chave, valor] of Object.entries(filtros)) {
    if (valor !== null && valor !== undefined && valor !== '') saida[chave] = String(valor);
  }
  return saida;
}

/**
 * Sentinela do "todas" — o Radix `Select` NAO aceita `<SelectItem value="">`: string vazia e
 * o valor que ele usa internamente para "nada selecionado", e passa-la explicitamente quebra
 * o componente (§5 2026-06-29). Mesmo motivo do `ALL` que `Auditoria/Index.tsx` ja usa.
 */
const TODAS = '__todas__';

function SelectFiltro({
  rotulo,
  valor,
  opcoes,
  onChange,
}: {
  rotulo: string;
  valor: string | number | null | undefined;
  opcoes: Record<string, string>;
  onChange: (valor: string) => void;
}) {
  const campoId = 'filtro-' + rotulo.toLowerCase().replace(/[^a-z]+/g, '-');

  return (
    <Inline gap={1} align="center">
      {/* O `<label>` deixa de ENVOLVER o controle porque o Radix renderiza um botao mais um
          portal; o vinculo passa a ser explicito por `id`/`htmlFor`, que e o que o leitor de
          tela de fato le. */}
      <label htmlFor={campoId} className="text-sm text-muted-foreground">
        {rotulo}
      </label>
      <Select
        value={valor != null && valor !== '' ? String(valor) : TODAS}
        onValueChange={(v) => onChange(v === TODAS ? '' : v)}
      >
        <SelectTrigger id={campoId} className="w-40">
          <SelectValue placeholder="todas" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={TODAS}>todas</SelectItem>
          {Object.entries(opcoes)
            // Chave vazia fora: alem de colidir com o "todas" acima, `value=""` num
            // `SelectItem` e exatamente o que o Radix recusa (ver TODAS, acima).
            .filter(([chave]) => chave !== '' && chave != null)
            .map(([chave, texto]) => (
              <SelectItem key={chave} value={String(chave)}>
                {texto}
              </SelectItem>
            ))}
        </SelectContent>
      </Select>
    </Inline>
  );
}

/**
 * Os QUATRO filtros que o backend já servia, e só eles. Cada mudança navega — o estado de
 * filtro mora na URL, não em `useState`: link compartilhável e botão voltar honesto.
 */
function BarraDeFiltros({ filtros, opcoes }: { filtros: FiltrosAtivos; opcoes: Props['opcoes'] }) {
  const navegar = (campo: keyof FiltrosAtivos, valor: string) => {
    router.get(
      '/asset/assets',
      // `page: undefined` de propósito: trocar o filtro tem de voltar pra página 1, senão o
      // usuário cai numa página que o novo recorte pode nem ter.
      { ...limpar(filtros), [campo]: valor || undefined, page: undefined },
      { preserveScroll: true, preserveState: true, replace: true },
    );
  };

  return (
    <Inline gap={3} align="center" wrap>
      <SelectFiltro
        rotulo="Categoria"
        valor={filtros.category_id}
        opcoes={opcoes.categorias}
        onChange={(v) => navegar('category_id', v)}
      />
      <SelectFiltro
        rotulo="Local"
        valor={filtros.location_id}
        opcoes={opcoes.locais}
        onChange={(v) => navegar('location_id', v)}
      />
      <SelectFiltro
        rotulo="Tipo de compra"
        valor={filtros.purchase_type}
        opcoes={opcoes.tipos_compra}
        onChange={(v) => navegar('purchase_type', v)}
      />
      <Inline gap={1} align="center">
        <Checkbox
          id="filtro-alocaveis"
          checked={Boolean(filtros.is_allocatable)}
          onCheckedChange={(marcado) => navegar('is_allocatable', marcado ? '1' : '')}
        />
        <label htmlFor="filtro-alocaveis" className="text-sm text-muted-foreground">
          Somente alocáveis
        </label>
      </Inline>
    </Inline>
  );
}

/**
 * Sub-recortes da lista (`CliTabs` "Recorte do patrimônio" do protótipo, `:353`): Todos ·
 * Garantia crítica · Em manutenção. "Alocáveis" já é o checkbox da barra de filtros. A
 * contagem vem de `recortes_contagem` — contar aqui olharia só as 25 linhas da página.
 */
function RecortesDaLista({ filtros, contagem }: { filtros: FiltrosAtivos; contagem?: Props['recortes_contagem'] }) {
  const ativo = filtros.recorte ?? 'todos';
  const href = (recorte: string) => {
    const params = new URLSearchParams({ ...limpar(filtros), ...(recorte === 'todos' ? {} : { recorte }) });
    if (recorte === 'todos') params.delete('recorte');
    params.delete('page');
    const qs = params.toString();
    return '/asset/assets' + (qs ? '?' + qs : '');
  };

  return (
    <PageHeaderTabs
      activeGhostKey={ativo}
      ghosts={[
        { key: 'todos', label: 'Todos', href: href('todos') },
        { key: 'garantia', label: 'Garantia crítica', href: href('garantia'), badge: contagem?.garantia },
        { key: 'manutencao', label: 'Em manutenção', href: href('manutencao'), badge: contagem?.manutencao },
      ]}
      onGhostChange={(chave) =>
        router.get(
          '/asset/assets',
          // Volta pra página 1: o recorte novo pode nem ter a página em que o usuário estava.
          { ...limpar(filtros), recorte: chave === 'todos' ? undefined : chave, page: undefined },
          { preserveScroll: true, preserveState: true, replace: true },
        )
      }
    />
  );
}

/* ─── Tela ────────────────────────────────────────────────────────────────────── */

function EsqueletoTabela() {
  return (
    <Stack gap={2}>
      <Skeleton className="h-9 w-full" />
      {Array.from({ length: 8 }).map((_, i) => (
        <Skeleton key={i} className="h-11 w-full" />
      ))}
    </Stack>
  );
}

/** `?novo=1` abre o cadastro — é o destino do "Adicionar recurso" do Painel. */
function pedidoDeCadastroNaUrl(): boolean {
  if (typeof window === 'undefined') return false;
  return new URLSearchParams(window.location.search).get('novo') === '1';
}

export default function Bens({ abas_contadores, bens, recortes_contagem, bem_selecionado, bem_detalhe, filtros, opcoes, formato_data, permissoes, edicao = null, abrir_cadastro = false }: Props) {
  const [cadastroAberto, setCadastroAberto] = useState(() => permissoes.criar && (abrir_cadastro || pedidoDeCadastroNaUrl()));
  const [excluindo, setExcluindo] = useState<Bem | null>(null);

  // Excluído: a linha sai por partial reload das três props que contam bem — a tabela, os
  // recortes e o contador da aba. Nome do bem no texto: confirmação genérica ("Tem certeza?")
  // não deixa o usuário perceber que clicou na linha errada.
  const aoExcluir = () => {
    const nome = excluindo?.nome;
    setExcluindo(null);
    toast.success(`Bem "${nome}" excluído.`);
    router.reload({ only: ['bens', 'recortes_contagem', 'abas_contadores'] });
  };

  // Drawer de DETALHE (leitura, `_saida-16b.md`): a linha abre `?bem=ID` por partial reload
  // — só `bem_detalhe` vem da rede, a tabela fica. Mesmo desenho de `Compras/Index`.
  const detalhe = (bem: number | undefined) =>
    router.get(
      '/asset/assets',
      { ...limpar(filtros), page: bens && bens.current_page > 1 ? bens.current_page : undefined, bem },
      { only: ['bem_detalhe', 'bem_selecionado'], preserveState: true, preserveScroll: true, replace: true },
    );

  // O drawer de edição vive na URL `/asset/assets/{id}/edit` — fechar volta pra lista.
  const fecharEdicao = () => router.get('/asset/assets', {}, { preserveScroll: true });

  const fecharCadastro = () => {
    setCadastroAberto(false);
    // Veio por `/asset/assets/create`: fechar volta pra URL da lista.
    if (abrir_cadastro) {
      router.get('/asset/assets', {}, { preserveScroll: true });
      return;
    }
    // Tira o `novo=1` da URL: recarregar a página não deve reabrir o cadastro.
    if (pedidoDeCadastroNaUrl()) {
      const url = new URL(window.location.href);
      url.searchParams.delete('novo');
      window.history.replaceState(window.history.state, '', url.toString());
    }
  };

  // A lista é deferida: se a carga falha, o esqueleto viraria espera eterna. Ver `_shared/falhaDeferida.ts`.
  const falhaBens = useFalhaDeferida(['bens']);

  // Distingue "não há bem nenhum" de "não há bem PARA ESTE RECORTE" — são dois vazios
  // diferentes, e oferecer "cadastre o primeiro bem" a quem só filtrou demais é ruído.
  const temFiltroAtivo = Boolean(
    filtros.q ||
      filtros.location_id ||
      filtros.category_id ||
      filtros.purchase_type ||
      filtros.is_allocatable ||
      filtros.recorte,
  );

  return (
    <>
      <Stack gap={4}>
        {/* As âncoras `data-contract` são a ponte Cowork-CSS ↔ Tailwind do gate
            `contrato-de-tela.mjs` (ADR 0286) — mesmo padrão do Painel (`Index.tsx:168`).
            Quem as consome: `governance/design/contracts/patrimonio-bens.contract.json`. */}
        <div data-contract="cabecalho">
          <PageHeader
            title="Bens"
            subtitle="O patrimônio da empresa: o que a casa tem, onde está e com quem"
            actions={
              permissoes.criar ? (
                <Button size="sm" onClick={() => setCadastroAberto(true)}>Adicionar recurso</Button>
              ) : undefined
            }
          />
        </div>

        {/* `hidePrimary`: o menu do módulo não declara mais primary (o "Novo ativo" abria o
            fragmento de modal cru — `DataController`, 2026-09-23); fica por defesa. */}
        <div data-contract="subnav">
          <PatrimonioSubNav active="assets" hidePrimary badges={abas_contadores ?? undefined} />
        </div>

        <div data-contract="recortes">
          <Deferred data="recortes_contagem" fallback={<RecortesDaLista filtros={filtros} />}>
            <RecortesDaLista filtros={filtros} contagem={recortes_contagem} />
          </Deferred>
        </div>

        <div data-contract="filtros">
          <BarraDeFiltros filtros={filtros} opcoes={opcoes} />
        </div>

        <div data-contract="tabela">
          {falhaBens.falhou ? (
            <FalhaDeCarga titulo="Não consegui carregar os bens" falha={falhaBens} />
          ) : (
          <Deferred data="bens" fallback={<EsqueletoTabela />}>
            {bens && bens.data.length === 0 && !temFiltroAtivo ? (
              <EmptyState
                icon="boxes"
                title="Nenhum bem cadastrado ainda"
                description="O patrimônio começa pelo que já está na casa. Cadastre um bem e ele passa a aparecer aqui com valor, garantia e alocação."
                action={
                  permissoes.criar ? (
                    <Button onClick={() => setCadastroAberto(true)}>Adicionar o primeiro recurso</Button>
                  ) : undefined
                }
              />
            ) : bens ? (
              <DataTable<Bem>
                columns={colunas(permissoes, setExcluindo)}
                data={bens.data}
                pagination={bens}
                endpoint="/asset/assets"
                caption="Bens do patrimônio"
                filters={limpar(filtros)}
                initialSearch={filtros.q ?? ''}
                searchPlaceholder="Buscar bem, código, modelo, série..."
                emptyMessage="Nenhum bem para esses filtros — tente limpar a busca ou trocar o recorte."
                rowKey={(b) => b.id}
                rowState={(b): EstadoDaLinha | undefined => (b.em_manutencao > 0 ? 'urgent' : undefined)}
                onRowClick={(b) => detalhe(b.id)}
              />
            ) : null}
          </Deferred>
          )}
        </div>
      </Stack>
      <DetalheBemDrawer
        aberto={bem_selecionado != null}
        // Ao trocar de bem, o detalhe do anterior não pode aparecer sob o título do novo.
        detalhe={bem_detalhe && bem_detalhe.id === bem_selecionado ? bem_detalhe : bem_detalhe === null ? null : undefined}
        tiposCompra={opcoes.tipos_compra}
        onClose={() => detalhe(undefined)}
        // Mesma permissão e mesmo destino da chave da linha (UC-BENS-12).
        onEnviarManutencao={
          permissoes.manutencao
            ? (id) => router.get('/asset/asset-maintenance/create', { asset_id: id })
            : undefined
        }
      />
      {permissoes.editar && edicao ? (
        <CadastroBemDrawer
          aberto
          edicao={edicao}
          onClose={fecharEdicao}
          locais={opcoes.locais}
          categorias={opcoes.categorias}
          tiposCompra={opcoes.tipos_compra}
          formatoData={formato_data}
        />
      ) : null}
      {permissoes.criar && !edicao ? (
        <CadastroBemDrawer
          aberto={cadastroAberto}
          onClose={fecharCadastro}
          locais={opcoes.locais}
          categorias={opcoes.categorias}
          tiposCompra={opcoes.tipos_compra}
          formatoData={formato_data}
        />
      ) : null}
      <ConfirmarExclusao
        alvo={
          excluindo
            ? {
                titulo: `Excluir ${excluindo.asset_code}?`,
                descricao: `${excluindo.nome}. A exclusão tira o bem da lista e leva as garantias dele junto; a trilha de auditoria continua registrada. Não dá pra desfazer.`,
                url: `/asset/assets/${excluindo.id}`,
              }
            : null
        }
        onFechar={() => setExcluindo(null)}
        onExcluido={aoExcluir}
      />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Bens.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
