// @memcofre tela=/financeiro/conciliacao module=Financeiro status=implementada-mvp
//
// Onda 19 (2026-05-19) #49 — Conciliação OFX MVP.
// Upload arquivo OFX → parser → linhas pendentes → match fuzzy → user aprova.
//
// Persona Eliana [E]: importa OFX do banco → revisa sugestões → aprova ou ignora.
// Hierarquia visual canon: fin-curadoria + os-page-h + fin-stats + tabela.

import AppShellV2 from '@/Layouts/AppShellV2';
import { useForm, router, Deferred, Link } from '@inertiajs/react';
import { type ReactNode, type FormEvent, useState } from 'react';
import { Upload, Check, X, Search, Inbox, RotateCcw } from 'lucide-react';
import { LinhaDoExtratoSheet, type ContaAberta } from './_components/LinhaDoExtratoSheet';
import type { PlanoConta } from '@/Pages/Financeiro/Unificado/_components/PlanoContaCombobox';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/Components/ui/select';

interface Linha {
  uid: string;                  // "ofx:123" | "api:456" — chave estável (2 origens)
  origem: 'ofx' | 'api';        // OFX upload manual | extrato sync API (ADR 0236 Fase 1)
  id: number;
  data_movimento: string;
  descricao: string;
  valor: number;
  tipo: 'credit' | 'debit' | 'fee' | 'transfer' | 'unknown';
  status: 'pendente' | 'sugerido' | 'conciliado' | 'ignorado';
  titulo_id: number | null;
  match_score: number | null;
  source_file: string | null;
  // FIN-4b: resumo do título vinculado (sugerido/conciliado) — coluna "Sistema" do protótipo.
  titulo: TituloResumo | null;
}

interface TituloResumo {
  id: number;
  numero: string | null;
  tipo: string | null;
  descricao: string | null;
  valor_total: number;
  vencimento: string | null;
}

// FIN-4b: prop DEFERIDA — período + entradas/saídas das duas origens, todas as situações.
interface ResumoExtrato {
  periodo_inicio: string | null;
  periodo_fim: string | null;
  entradas: number;
  saidas: number;
  linhas: number;
}

interface Stats {
  pendentes: number;
  sugeridos: number;
  conciliados: number;
  ignorados: number;
}

interface Props {
  linhas: Linha[];
  stats: Stats;
  contas: { id: number; nome: string }[];
  filters: { incluir_resolvidos: boolean; busca?: string; pagina?: number; tem_mais?: boolean };
  resumo?: ResumoExtrato;
  /** US-FIN-099 — funções ligadas na empresa; as listas só chegam quando a gaveta abre. */
  recursos?: Record<string, boolean>;
  abertos?: ContaAberta[];
  planosConta?: PlanoConta[];
}

const brl = (v: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);

// "2026-07-10" → "10/07/2026" (só reordena a string; sem Date, sem fuso).
const dataBR = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');

const KPI_ESPERA = <span className="text-[var(--text-mute)]">…</span>;

// FIN-4a: selos em tokens do tema (o charter proíbe cor crua `bg-COR-NNN`), no formato do
// protótipo (TelaConciliacao): pílula com ponto, `--sunken`=`--bg-2` · `--text-2`=`--text-dim` ·
// `--text-3`=`--text-mute`. O texto do selo segue o status da produção (o E2E lê "pendente").
const STATUS_CLR: Record<Linha['status'], { chip: string; ponto: string }> = {
  pendente:   { chip: 'bg-[var(--bg-2)] text-[var(--text-dim)]',     ponto: 'bg-[var(--text-mute)]' },
  sugerido:   { chip: 'bg-[var(--warn-soft)] text-[var(--warn)]',    ponto: 'bg-[var(--warn)]' },
  conciliado: { chip: 'bg-[var(--pos-soft)] text-[var(--pos)]',      ponto: 'bg-[var(--pos)]' },
  ignorado:   { chip: 'bg-[var(--bg-2)] text-[var(--text-dim)]',     ponto: 'bg-[var(--text-mute)]' },
};

// FIN-4a: faixa de indicadores no formato do protótipo (TelaConciliacao — um cartão só, divisões
// verticais, valor em --fs-8). Os QUATRO contadores continuam os da produção; "Período" e "Total
// no extrato" do protótipo ficam para a FIN-4b (dado novo e soma de valor na tela).
// Rótulo em <small> e valor em <b>, filhos diretos do bloco: é por eles que o E2E
// (ConciliacaoIndexTest, UC-FCC-10) acha o KPI "PENDENTES" e confere contra a tabela.
interface KpiItem {
  rotulo: string;
  valor: ReactNode;
  tom: string;
  dica: string;
}

function KpiFaixa({ itens }: { itens: KpiItem[] }) {
  return (
    <Stack gap={0} className="bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] overflow-hidden sm:flex-row divide-y sm:divide-y-0 sm:divide-x divide-[var(--border)]">
      {itens.map((k) => (
        <Stack key={k.rotulo} gap={0} className="flex-1 px-5 py-4">
          <small className="text-[length:var(--fs-1)] tracking-widest font-medium text-[var(--text-dim)]">
            {k.rotulo}
          </small>
          <b className={`mt-1 text-[length:var(--fs-8)] leading-none font-semibold tracking-tight tabular-nums ${k.tom}`}>
            {k.valor}
          </b>
          <span className="mt-2 text-[length:var(--fs-2)] text-[var(--text-dim)]">{k.dica}</span>
        </Stack>
      ))}
    </Stack>
  );
}

function FinanceiroConciliacao({ linhas, stats, contas, filters, resumo, recursos, abertos, planosConta }: Props) {
  const [gaveta, setGaveta] = useState<{ linha: Linha; modo: 'contas' | 'lancar' } | null>(null);
  const { busca: buscaDoServidor = '', pagina = 1, tem_mais: temMais = false } = filters;
  const [busca, setBusca] = useState(buscaDoServidor);

  const uploadForm = useForm<{ arquivo: File | null; conta_bancaria_id: string }>({
    arquivo: null,
    conta_bancaria_id: '',
  });

  const submitUpload = (e: FormEvent) => {
    e.preventDefault();
    if (!uploadForm.data.arquivo) return;
    uploadForm.post('/financeiro/conciliacao/upload', {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        uploadForm.reset();
        const input = document.getElementById('ofx-file') as HTMLInputElement | null;
        if (input) input.value = '';
      },
    });
  };

  const confirmarMatch = (lineId: number, tituloId: number, origem: Linha['origem']) => {
    router.post(`/financeiro/conciliacao/${lineId}/match`, { titulo_id: tituloId, origem }, {
      preserveScroll: true,
    });
  };

  const ignorar = (lineId: number, origem: Linha['origem']) => {
    router.post(`/financeiro/conciliacao/${lineId}/ignorar`, { origem }, { preserveScroll: true });
  };

  // Reabrir (undo): volta linha conciliada/ignorada pra pendente.
  const reabrir = (lineId: number, origem: Linha['origem']) => {
    router.post(`/financeiro/conciliacao/${lineId}/reabrir`, { origem }, { preserveScroll: true });
  };

  // Toggle "ver conciliados/ignorados" — recarrega o index com/sem o query param.
  // GET só dos dados de `linhas`+`filters` (preserva scroll/estado de form).
  const toggleResolvidos = () => {
    ir({ incluir_resolvidos: !filters.incluir_resolvidos, pagina: 1 });
  };

  // US-FIN-102: a busca e as páginas são do servidor; a digitação ainda filtra na hora o que já está na tela.
  const ir = (muda: { incluir_resolvidos?: boolean; busca?: string; pagina?: number }) => {
    const f = { incluir_resolvidos: filters.incluir_resolvidos, busca: buscaDoServidor, pagina, ...muda };
    router.get(
      '/financeiro/conciliacao',
      { ...(f.incluir_resolvidos ? { incluir_resolvidos: 1 } : {}), ...(f.busca ? { busca: f.busca } : {}), ...(f.pagina > 1 ? { pagina: f.pagina } : {}) },
      { preserveScroll: true, preserveState: true, only: ['linhas', 'filters'] },
    );
  };

  const filtradas = linhas.filter((l) =>
    !busca || l.descricao.toLowerCase().includes(busca.toLowerCase())
  );

  return (
    <div className="fin-curadoria vendas-aplus">
      {/* Onda 19 — header canon */}
      {/* Wave 4 (2026-05-25): migrado pra <PageHeader> canon v3.8 */}
      {/* FIN-4a: título "Financeiro · Conciliação" = protótipo e padrão DRE/Fluxo/Impostos; a
          origem ("OFX bancário") passa para o subtítulo. Primário "Novo título" só navega para
          /financeiro/unificado/novo — a tela não cria título (Automation Anti-hook do charter). */}
      <PageHeader
        title="Financeiro"
        suffix=" · Conciliação"
        subtitle={<>OFX bancário · importe o extrato, revise as sugestões de match com títulos abertos e aprove manualmente</>}
        below={<FinanceiroAbas active="conciliacao" />}
      >
        <div className="flex-shrink-0 flex items-center gap-1.5 ml-auto">
          <PageHeaderPrimary
            label="Novo título"
            onClick={() => router.visit('/financeiro/unificado/novo')}
          />
        </div>
      </PageHeader>

      {/* FIN-4b: "Período" abre e "Total no extrato" fecha a faixa, como no protótipo. Os dois
          vêm da prop deferida `resumo` (mesmo universo dos contadores); os 4 contadores seguem
          os da produção — `SUGERIDOS` fica, embora o protótipo o mostre como dica. */}
      <KpiFaixa
        itens={[
          {
            rotulo: 'PERÍODO',
            valor: (
              <Deferred data="resumo" fallback={KPI_ESPERA}>
                <span className="text-[length:var(--fs-5)]">
                  {resumo?.periodo_inicio ? `${dataBR(resumo.periodo_inicio)} → ${dataBR(resumo.periodo_fim)}` : 'sem extrato'}
                </span>
              </Deferred>
            ),
            tom: 'text-[var(--text)]',
            dica: 'datas do extrato importado',
          },
          { rotulo: 'PENDENTES', valor: stats.pendentes, tom: 'text-[var(--warn)]', dica: 'linhas sem match automático' },
          { rotulo: 'SUGERIDOS', valor: stats.sugeridos, tom: 'text-[var(--text)]', dica: 'match fuzzy proposto' },
          { rotulo: 'CONCILIADOS', valor: stats.conciliados, tom: 'text-[var(--pos)]', dica: 'aprovados pelo usuário' },
          { rotulo: 'IGNORADOS', valor: stats.ignorados, tom: 'text-[var(--text-dim)]', dica: 'marcados pra fora do fluxo' },
          {
            rotulo: 'TOTAL NO EXTRATO',
            valor: (
              <Deferred data="resumo" fallback={KPI_ESPERA}>
                <span className="block text-[length:var(--fs-5)] leading-tight">
                  <span className="block text-[var(--pos)]">+ {brl(resumo?.entradas ?? 0)}</span>
                  <span className="block text-[var(--neg)]">{brl(resumo?.saidas ?? 0)}</span>
                </span>
              </Deferred>
            ),
            tom: '',
            dica: 'entradas e saídas, todas as situações',
          },
        ]}
      />

      {/* Upload form */}
      <div className="mt-4 p-4 bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)]">
        <h3 className="text-[length:var(--fs-4)] font-semibold mb-3 flex items-center gap-2">
          <Upload size={14} />
          Importar extrato OFX
        </h3>
        <form onSubmit={submitUpload} className="flex flex-wrap items-end gap-3">
          <div className="flex-1 min-w-[280px]">
            <label htmlFor="ofx-file" className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] font-medium block mb-1">
              Arquivo OFX
            </label>
            <input
              id="ofx-file"
              type="file"
              accept=".ofx,.qfx,text/plain"
              onChange={(e) => uploadForm.setData('arquivo', e.target.files?.[0] ?? null)}
              className="text-[13px]"
            />
            {uploadForm.errors.arquivo && (
              <p className="text-[11px] text-destructive mt-1">{uploadForm.errors.arquivo}</p>
            )}
          </div>
          {contas.length > 0 && (
            <div className="min-w-[200px]">
              <label htmlFor="conta_id" className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] font-medium block mb-1">
                Conta bancária (opcional)
              </label>
              <Select
                value={uploadForm.data.conta_bancaria_id || '__none__'}
                onValueChange={(v) => uploadForm.setData('conta_bancaria_id', v === '__none__' ? '' : v)}
              >
                <SelectTrigger id="conta_id" className="w-full" aria-label="Conta bancária">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="__none__">Detectar do arquivo</SelectItem>
                  {contas.map((c) => (
                    <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          )}
          <button
            type="submit"
            className="os-btn primary"
            disabled={!uploadForm.data.arquivo || uploadForm.processing}
          >
            <Upload size={13} />
            {uploadForm.processing ? 'Processando…' : 'Importar OFX'}
          </button>
        </form>
        <p className="text-[length:var(--fs-2)] text-[var(--text-dim)] mt-2">
          Suporte OFX simples (parser detecta &lt;STMTTRN&gt; blocks). Pra CNAB / Open Banking API, próxima Onda.
        </p>
      </div>

      {/* Filtro busca + toggle "ver conciliados/ignorados" */}
      {(linhas.length > 0 || buscaDoServidor !== '') && (
        <div className="mt-4 flex flex-wrap items-center gap-3">
          <div className="fin-search-wrap" style={{ maxWidth: 400, flex: 1 }}>
            <Search size={13} aria-hidden="true" />
            <input
              placeholder="Buscar por descrição…"
              aria-label="Buscar por descrição"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter') ir({ busca: busca.trim(), pagina: 1 }); }}
            />
          </div>
          <label htmlFor="conc-incluir-resolvidos" className="flex items-center gap-1.5 text-[length:var(--fs-3)] text-[var(--text-dim)] cursor-pointer select-none">
            <Checkbox
              id="conc-incluir-resolvidos"
              checked={filters.incluir_resolvidos}
              onCheckedChange={() => toggleResolvidos()}
            />
            Ver conciliados/ignorados
          </label>
          {(pagina > 1 || temMais) && (
            <Inline asChild className="ml-auto text-[length:var(--fs-3)] text-[var(--text-dim)]">
              <nav aria-label="Páginas do extrato">
                <Button size="sm" variant="outline" disabled={pagina === 1} onClick={() => ir({ pagina: pagina - 1 })}>Mais novas</Button>
                <span>Página {pagina}</span>
                <Button size="sm" variant="outline" disabled={!temMais} onClick={() => ir({ pagina: pagina + 1 })}>Mais antigas</Button>
              </nav>
            </Inline>
          )}
        </div>
      )}

      {/* Tabela linhas */}
      <div className="mt-3 bg-[var(--surface)] border border-[var(--border)] rounded-[11px] shadow-[var(--sh-1)] overflow-hidden">
        <table className="w-full text-[13px]">
          <thead>
            {/* FIN-4b: as duas metades do protótipo (Extrato × Sistema) como grupos de colunas.
                Continua <table>: o E2E UC-FCC-10 lê as linhas por `tbody tr` e as colunas por índice
                (1 origem · 3 valor · 5 status) — o índice 4, antes "Tipo", virou "Título". */}
            <tr className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] border-b border-[var(--border)]">
              <th colSpan={4} className="px-3 py-2.5 text-left font-medium">
                Extrato bancário
                <span className="ml-2 normal-case tracking-normal text-[length:var(--fs-2)] text-[var(--text-mute)]">· {filtradas.length} de {linhas.length} · banco + OFX</span>
              </th>
              <th colSpan={3} className="px-3 py-2.5 text-left font-medium border-l border-[var(--border)]">
                Sistema oimpresso
                <span className="ml-2 normal-case tracking-normal text-[length:var(--fs-2)] text-[var(--text-mute)]">· match sugerido (0,7·valor + 0,3·data)</span>
              </th>
            </tr>
            <tr className="text-[length:var(--fs-1)] uppercase tracking-widest text-[var(--text-dim)] border-b border-[var(--border)] bg-[var(--bg-2)]">
              <th className="px-3 py-2 text-left font-medium w-[100px]">Data</th>
              <th className="px-3 py-2 text-center font-medium w-[80px]">Origem</th>
              <th className="px-3 py-2 text-left font-medium">Descrição</th>
              <th className="px-3 py-2 text-right font-medium w-[120px]">Valor</th>
              <th className="px-3 py-2 text-left font-medium border-l border-[var(--border)]">Título</th>
              <th className="px-3 py-2 text-center font-medium w-[110px]">Status</th>
              <th className="px-3 py-2 text-right font-medium w-[140px]">Ações</th>
            </tr>
          </thead>
          <tbody>
            {filtradas.length === 0 && (
              <tr>
                <td colSpan={7} className="py-12 text-center text-[var(--text-dim)]">
                  {linhas.length === 0
                    ? 'Nenhuma linha importada. Faça upload de um arquivo OFX acima pra começar.'
                    : 'Nenhuma linha encontrada com filtros atuais.'}
                </td>
              </tr>
            )}
            {filtradas.map((l) => (
              <tr key={l.uid} className="border-b border-[var(--border-2)] hover:bg-[var(--bg-2)]">
                <td className="px-3 py-2 font-mono text-[length:var(--fs-3)] text-[var(--text-dim)]">{l.data_movimento.slice(0, 10)}</td>
                <td className="px-3 py-2 text-center">
                  <span
                    className={`inline-block px-1.5 py-0.5 rounded text-[10px] font-medium border ${
                      l.origem === 'api'
                        ? 'bg-accent text-accent-foreground border-transparent'
                        : 'bg-transparent text-muted-foreground border-border'
                    }`}
                    title={l.origem === 'api' ? 'Sincronizado via API do banco' : 'Importado de arquivo OFX'}
                  >
                    {l.origem === 'api' ? 'Banco' : 'OFX'}
                  </span>
                </td>
                <td className="px-3 py-2">
                  <div className="truncate max-w-[320px] font-medium text-[var(--text)]">{l.descricao}</div>
                  <div className="text-[length:var(--fs-1)] text-[var(--text-mute)]">
                    {l.tipo}
                    {l.source_file ? ` · ${l.source_file}` : ''}
                  </div>
                </td>
                <td className="px-3 py-2 text-right font-mono tabular-nums">
                  <span className={l.valor < 0 ? 'fin-num-neg' : 'fin-num-pos'}>{brl(l.valor)}</span>
                </td>
                <td className="px-3 py-2 border-l border-[var(--border)]">
                  {l.titulo ? (
                    <>
                      <div className="truncate max-w-[260px] font-medium text-[var(--text)]">
                        {l.titulo.descricao ?? `Título #${l.titulo.id}`}
                      </div>
                      <div className="text-[length:var(--fs-1)] text-[var(--text-mute)] font-mono tabular-nums">
                        {l.titulo.numero ?? `#${l.titulo.id}`} · venc {dataBR(l.titulo.vencimento)} · {brl(l.titulo.valor_total)}
                      </div>
                    </>
                  ) : l.status === 'ignorado' ? (
                    <span className="text-[length:var(--fs-2)] text-[var(--text-dim)]">Fora da fila — não entra nos pendentes.</span>
                  ) : l.status === 'pendente' ? (
                    // FIN-4b: o "Criar" do protótipo só NAVEGA — a tela não cria título (Automation
                    // Anti-hook do charter). Link, não botão: é navegação, e a linha pendente segue
                    // com um único botão ("Ignorar"), que é o que o E2E confere.
                    <span className="text-[length:var(--fs-2)] text-[var(--text-dim)] italic">
                      Sem título correspondente —{' '}
                      <Link href="/financeiro/unificado/novo" className="not-italic font-medium text-[var(--accent)] hover:underline">
                        criar título
                      </Link>
                    </span>
                  ) : (
                    <span className="text-[var(--text-mute)]">—</span>
                  )}
                </td>
                <td className="px-3 py-2 text-center">
                  <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[length:var(--fs-2)] font-medium whitespace-nowrap ${STATUS_CLR[l.status].chip}`}>
                    <span className={`w-1.5 h-1.5 rounded-full ${STATUS_CLR[l.status].ponto}`} aria-hidden="true" />
                    {l.status}
                  </span>
                  {l.match_score && (
                    <div className="text-[length:var(--fs-1)] text-[var(--text-mute)] mt-0.5">match {(l.match_score * 100).toFixed(0)}%</div>
                  )}
                </td>
                <td className="px-3 py-2 text-right">
                  {l.status === 'sugerido' && l.titulo_id && (
                    <button
                      type="button"
                      className="os-btn ghost fin-btn-trilha"
                      style={{ padding: '4px 8px', fontSize: 11 }}
                      onClick={() => confirmarMatch(l.id, l.titulo_id!, l.origem)}
                      title="Confirmar match"
                    >
                      <Check size={11} /> Confirmar
                    </button>
                  )}
                  {(l.status === 'pendente' || l.status === 'sugerido') && ([['conciliar_baixando', 'contas', 'Escolher contas'], ['lancar_do_extrato', 'lancar', 'Lançar']] as const)
                    .filter(([funcao]) => recursos?.[funcao])
                    .map(([funcao, modo, texto]) => (
                      <Button key={funcao} type="button" variant="ghost" size="xs" onClick={() => setGaveta({ linha: l, modo })}>
                        {texto}
                      </Button>
                    ))}
                  {(l.status === 'pendente' || l.status === 'sugerido') && (
                    <button
                      type="button"
                      className="os-btn ghost text-[var(--neg)]"
                      style={{ padding: '4px 8px', fontSize: 11 }}
                      onClick={() => ignorar(l.id, l.origem)}
                      title="Ignorar linha"
                    >
                      <X size={11} /> Ignorar
                    </button>
                  )}
                  {(l.status === 'conciliado' || l.status === 'ignorado') && (
                    <button
                      type="button"
                      className="os-btn ghost"
                      style={{ padding: '4px 8px', fontSize: 11 }}
                      onClick={() => reabrir(l.id, l.origem)}
                      title="Reabrir — volta para pendente"
                    >
                      <RotateCcw size={11} /> Reabrir
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {gaveta && <LinhaDoExtratoSheet linha={gaveta.linha} modo={gaveta.modo} abertos={abertos} planos={planosConta} onClose={() => setGaveta(null)} />}

      {/* Footer canon */}
      <div className="fin-footer-tips">
        <span className="fin-footer-summary">
          <b>{filtradas.length}</b> linhas listadas
          <span className="fin-footer-sep">·</span>
          <b>{stats.pendentes}</b> pendentes
          <span className="fin-footer-sep">·</span>
          <b className="fin-num-pos">{stats.sugeridos}</b> sugeridos
          <span className="fin-footer-sep">·</span>
          <b className="fin-num-pos">{stats.conciliados}</b> conciliados
        </span>
        <span className="spacer" />
        <span className="inline-flex items-center gap-1"><Inbox className="h-3.5 w-3.5" /> Parser OFX simples · próxima Onda: CNAB + Open Banking API</span>
      </div>
    </div>
  );
}

FinanceiroConciliacao.layout = (page: ReactNode) => (
  <AppShellV2
    title="Conciliação OFX — Financeiro"
    breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Conciliação' }]}
  >
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);

export default FinanceiroConciliacao;
