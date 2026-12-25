// Manufacturing/Insumos — impacto reverso do insumo, em `/manufacturing/insumos`.
//
// FONTE DE DESIGN: `prototipo-ui/cowork/Wagner/manufacturing-insumos.jsx::MfgInsumosView` — mesmo
// bundle das ondas anteriores; nenhuma classe CSS nova.
// F1 PLAN: memory/requisitos/Manufacturing/RUNBOOK-insumos.md.
//
// US-MANU-005 (SPEC.md). A simulação é leitura. A única escrita é o método de custo do insumo
// (US-COM-024 · UC-FLX-38), um PUT no módulo Compras, dono da tabela.
//
// A SIMULAÇÃO É DO SERVIDOR, não do cliente: mexer no slider dispara um partial reload, e o
// backend devolve o preço simulado do insumo (`preco_simulado`, UC-INS-06) e o custo e a margem
// de cada receita, recalculados com a MESMA fórmula de custo do resto do módulo. O cliente só
// formata. Isso é o §9 do handoff ("a autoridade é o servidor") e evita uma segunda conta na tela.

import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import AppShellV2 from '@/Layouts/AppShellV2';
import DataTable from '@/Components/shared/DataTable';
import StatusBadge from '@/Components/shared/StatusBadge';
import { Search } from 'lucide-react';
import { faixaMargem, fmt, num } from './_lib/formato';
import FabricacaoAbas from './_components/FabricacaoAbas';
import Gaveta, { BOTAO_SECUNDARIO, SecaoGaveta } from './_components/Gaveta';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import '../../../css/cowork-manufacturing-bundle.css';

interface LinhaInsumo {
  variation_id: number;
  nome: string;
  sku: string;
  custo: number;
  unidade: string;
  estoque: number;
  n_receitas: number;
  maior_peso: number;
}

interface LinhaUso {
  recipe_id: number;
  nome: string;
  sku: string;
  qtd: number;
  unidade_base: string;
  peso: number;
  unit_atual: number;
  unit_novo: number;
  margem_nova: number;
}

/** Método de custo do insumo (US-COM-024). `null` quando o módulo Compras não está ligado. */
interface MetodoCusto {
  atual: 'medio' | 'ultimo' | null;
  empresa: 'medio' | 'ultimo' | 'por_insumo';
  editavel: boolean;
}

interface Props {
  insumos: LinhaInsumo[];
  selecionado: number | null;
  usos: LinhaUso[];
  variacao_pct: number;
  /** UC-INS-06: preço do insumo com a variação aplicada. Nulo sem `view_purchase_price` (UC-INS-07). */
  preco_simulado: number | null;
  metodo_custo: MetodoCusto | null;
  permissions: { prod: boolean };
  producao: { total: number; rascunhos: number };
  recipes_count: number;
}

const ROUTE = '/manufacturing/insumos';
/** Props que a gaveta recarrega ao abrir/fechar um insumo. */
const PROPS_GAVETA = ['usos', 'selecionado', 'variacao_pct', 'preco_simulado', 'metodo_custo'];

const OPCOES_METODO = [
  { value: 'medio', label: 'Médio' },
  { value: 'ultimo', label: 'Último' },
];

/** Faixa da margem → tom, a mesma de Receitas (R-10: ≥55 sucesso · ≥45 atenção · abaixo perigo). */
const TOM_MARGEM = { ok: 'success', warn: 'warning', bad: 'danger' } as const;
/** Faixa do "maior peso" → tom do `StatusBadge` (≥50 perigo · ≥25 atenção · abaixo sucesso), como no protótipo. */
const tomPeso = (peso: number) => (peso >= 50 ? 'danger' : peso >= 25 ? 'warning' : 'success');

/**
 * Colunas do `manufacturing-insumos.jsx`. Sem ordenação: o protótipo não declara `sortable`
 * em nenhuma, e a tabela não tem rota de ordenar (sem `endpoint`).
 */
const COLUNAS: ColumnDef<LinhaInsumo, unknown>[] = [
  { id: 'n', accessorFn: (i) => i.nome, header: 'Insumo' },
  { id: 'sku', accessorFn: (i) => i.sku, header: 'Código', meta: { mono: true } },
  {
    id: 'c',
    header: 'Custo',
    meta: { align: 'right', mono: true },
    cell: ({ row: { original: i } }) => `${fmt(i.custo)} / ${i.unidade}`,
  },
  {
    id: 'est',
    header: 'Estoque',
    meta: { align: 'right', mono: true },
    cell: ({ row: { original: i } }) => `${num(i.estoque, 0)} ${i.unidade}`,
  },
  {
    id: 'rec',
    header: 'Receitas',
    meta: { align: 'right', mono: true },
    cell: ({ row: { original: i } }) => i.n_receitas || '—',
  },
  {
    id: 'peso',
    header: 'Maior peso',
    meta: { align: 'right' },
    // O estado "sem receita" não ocorre com a derivação atual da lista — o caminho fica aqui de
    // propósito (RUNBOOK-insumos.md §2), como no protótipo.
    cell: ({ row: { original: i } }) =>
      i.n_receitas ? (
        <StatusBadge
          kind="peso"
          value={tomPeso(i.maior_peso)}
          label={`${num(i.maior_peso, 0)}% do custo`}
          tone={tomPeso(i.maior_peso)}
        />
      ) : (
        'sem receita'
      ),
  },
];

/** Faixa do §4.4 — o servidor reclampa; aqui é só o que o controle oferece. */
const PCT_MIN = -30;
const PCT_MAX = 60;
const PCT_STEP = 5;

export default function Insumos({
  insumos,
  selecionado,
  usos,
  variacao_pct,
  preco_simulado,
  metodo_custo,
  permissions,
  producao,
  recipes_count,
}: Props) {
  const [busca, setBusca] = useState('');
  const [gravandoMetodo, setGravandoMetodo] = useState(false);

  const filtrados = insumos.filter((i) =>
    `${i.nome} ${i.sku}`.toLowerCase().includes(busca.trim().toLowerCase()),
  );

  const abrir = (variationId: number, pct = variacao_pct) => {
    router.get(
      ROUTE,
      { insumo: variationId, variacao_pct: pct },
      { preserveState: true, preserveScroll: true, only: PROPS_GAVETA },
    );
  };

  const fechar = () => {
    router.get(
      ROUTE,
      {},
      { preserveState: true, preserveScroll: true, only: PROPS_GAVETA },
    );
  };

  // R-14 do módulo: a gaveta fecha com Esc, com o × e com clique fora. Quem faz isso é o `Sheet`
  // de `Gaveta.tsx` (o listener de Esc que morava aqui somado ao do Sheet dava DUAS visitas).

  const sel = selecionado ? (insumos.find((i) => i.variation_id === selecionado) ?? null) : null;

  // O servidor valida o método e o dono do insumo; a tela só envia e recarrega o que mudou.
  const gravarMetodo = (variationId: number, metodo: string) => {
    router.put(
      `/compras/insumos/${variationId}/metodo-custo`,
      { metodo },
      {
        preserveState: true,
        preserveScroll: true,
        only: ['metodo_custo'],
        onStart: () => setGravandoMetodo(true),
        onFinish: () => setGravandoMetodo(false),
      },
    );
  };

  return (
    <div className="mfg-root" data-screen-label="Fabricação · Insumos">
      <div className="os-page-h" data-contract="cabecalho">
        <div className="os-page-h-l">
          <h1><TituloDoMenu title="Fabricação" /></h1>
          <p>Insumos · quem sobe de custo quando o preço de compra muda</p>
        </div>
      </div>

      <FabricacaoAbas ativa="insumos" receitas={recipes_count} producao={producao} podeProduzir={permissions.prod} />

      <div className="mfg-bar" data-contract="busca">
        {/* A MESMA busca da aba Receitas (`.mfg-s`: lupa, 34px, canto 8, texto 13) — o protótipo usa o
            mesmo `SearchInput` nas duas abas. Aqui era um `Input` simples de 30px, sem lupa, e a
            diferença aparecia ao trocar de aba ([M] 2026-10-06). */}
        <div className="mfg-s">
          <Search size={15} className="ic" aria-hidden />
          <input
            placeholder="Buscar insumo por nome ou SKU…"
            value={busca}
            onChange={(e) => setBusca(e.target.value)}
            aria-label="Buscar insumo"
          />
        </div>
        <span className="mfg-crumb-meta">
          clique num insumo para ver quem sobe de custo quando o preço muda
        </span>
      </div>

      <div className="mfg-tablewrap" data-contract="lista">
        {/* A grade é o `shared/DataTable` na anatomia `grid` — o par React do `DataGrid` do DS,
            como no protótipo (`manufacturing-insumos.jsx`, `pagination={false}`). Quando nenhum
            insumo sobra, o protótipo NÃO desenha a grade: mostra só o vazio. Aqui também. */}
        {filtrados.length > 0 ? (
          <DataTable<LinhaInsumo>
            columns={COLUNAS}
            data={filtrados}
            caption="Insumos"
            density="grid"
            showSearch={false}
            rowKey={(i) => i.variation_id}
            // O protótipo dá foco e cursor a TODA linha; o clique só abre a que tem receita.
            // A derivação da lista só traz insumo COM receita (RUNBOOK-insumos.md §2).
            onRowClick={(i) => i.n_receitas && abrir(i.variation_id)}
          />
        ) : (
          <div className="mfg-empty">
            <b>Nenhum insumo encontrado</b>
            <span>
              {insumos.length === 0
                ? 'Nenhuma receita deste negócio declara ingredientes ainda.'
                : 'Ajuste a busca para ver mais resultados.'}
            </span>
          </div>
        )}
      </div>

      {/* Moldura de `Gaveta.tsx` (a do protótipo: Drawer + DrawerSection do DS), a mesma das
          gavetas de Receitas e Ordens. O nome da receita afetada abre a receita na aba Receitas, como
          no protótipo (UC-INS-08): `?receita=ID`, que a aba resolve no servidor (UC-RECIPE-27). */}
      <Gaveta
        aberta={!!sel}
        onClose={fechar}
        titulo={sel?.nome ?? ''}
        subtitulo={
          sel
            ? `${sel.sku} · ${fmt(sel.custo)} / ${sel.unidade} · estoque ${num(sel.estoque, 0)} ${sel.unidade}` +
              ` · usado em ${usos.length} receita${usos.length === 1 ? '' : 's'}`
            : ''
        }
        rodape={
          <Button variant="outline" className={BOTAO_SECUNDARIO} onClick={fechar}>
            Fechar
          </Button>
        }
      >
        {sel ? (
          <>
            <SecaoGaveta titulo="Simular variação de preço">
              <div className="mfg-sim">
                <input
                  type="range"
                  min={PCT_MIN}
                  max={PCT_MAX}
                  step={PCT_STEP}
                  value={variacao_pct}
                  onChange={(e) => abrir(sel.variation_id, Number(e.target.value))}
                  aria-label="Variação simulada do preço do insumo"
                />
                <b className={variacao_pct > 0 ? 'up' : variacao_pct < 0 ? 'down' : ''}>
                  {variacao_pct > 0 ? '+' : ''}
                  {variacao_pct}%
                </b>
                <span>
                  {fmt(sel.custo)} → {fmt(preco_simulado)} / {sel.unidade}
                </span>
              </div>
            </SecaoGaveta>

            {metodo_custo ? (
              <SecaoGaveta titulo="Método de custo">
                <Segmented
                  value={metodo_custo.atual ?? ''}
                  onValueChange={(m) => gravarMetodo(sel.variation_id, m)}
                  options={OPCOES_METODO}
                  disabled={!metodo_custo.editavel || gravandoMetodo}
                  aria-label="Método de custo do insumo"
                  data-contract="metodo-custo"
                />
                <p className="mfg-note">
                  Vale quando a empresa escolheu "por insumo" em Fluxos → Compra.
                  {metodo_custo.atual === null ? ' Este insumo ainda não tem método definido.' : ''}
                </p>
              </SecaoGaveta>
            ) : null}

            <SecaoGaveta titulo="Receitas afetadas">
              <div className="mfg-grp">
                <div className="mfg-ing mfg-ing5 mfg-ing-h">
                  <span className="n">Receita</span>
                  <span className="m">Consumo</span>
                  <span className="m">Custo / un</span>
                  <span className="m">
                    Com {variacao_pct > 0 ? '+' : ''}
                    {variacao_pct}%
                  </span>
                  <span className="m">Margem</span>
                </div>
                {usos.map((u) => (
                  <div className="mfg-ing mfg-ing5" key={u.recipe_id}>
                    <span className="n">
                      <Link className="mfg-link" href={`/manufacturing/recipe?receita=${u.recipe_id}`}>
                        {u.nome}
                      </Link>
                      <small>
                        {u.sku} · {num(u.peso, 0)}% do custo
                      </small>
                    </span>
                    <span className="m">
                      {num(u.qtd, u.qtd < 1 ? 3 : 2)} {u.unidade_base}
                    </span>
                    <span className="m">{fmt(u.unit_atual)}</span>
                    <span className="m tot">{fmt(u.unit_novo)}</span>
                    <span className="m">
                      {/* O `StatusBadge` do protótipo, no mesmo mapeamento da coluna Margem de Receitas. */}
                      <StatusBadge
                        kind="margem"
                        value={faixaMargem(u.margem_nova)}
                        label={`${num(u.margem_nova, 0)}%`}
                        tone={TOM_MARGEM[faixaMargem(u.margem_nova)]}
                      />
                    </span>
                  </div>
                ))}
              </div>

              <p className="mfg-note">
                A conta usa o consumo da receita já convertido para a unidade base. Uma nota
                lançada em{' '}
                <a className="mfg-link" href="/purchases">
                  Compras
                </a>{' '}
                aplica a variação de verdade.
              </p>
            </SecaoGaveta>
          </>
        ) : null}
      </Gaveta>
    </div>
  );
}

Insumos.layout = (page: ReactNode) => (
  <AppShellV2
    title="Insumos · Fabricação"
    breadcrumbItems={[{ label: 'Fabricação' }, { label: 'Insumos' }]}
  >
    {page}
  </AppShellV2>
);
