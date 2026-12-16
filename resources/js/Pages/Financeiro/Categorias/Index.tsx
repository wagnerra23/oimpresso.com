// @memcofre tela=/financeiro/categorias module=Financeiro
//
// `categorias` e `planos_conta` chegam por Inertia::defer: undefined no 1º render, com esqueleto na tabela.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Skeleton } from '@/Components/ui/skeleton';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Pencil, Trash2, Power, PowerOff, Search } from 'lucide-react';
import { toast } from 'sonner';
import { CategoriaSheet } from './components/CategoriaSheet';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { filtrarCategorias, type FiltroTipo } from './_lib/filtro';
import { Inline } from '@/Components/layout';

interface Categoria {
  id: number;
  nome: string;
  cor: string | null;
  plano_conta_id: number | null;
  tipo: 'receita' | 'despesa' | 'ambos';
  ativo: boolean;
}

interface PlanoConta {
  id: number;
  codigo: string;
  nome: string;
  natureza: string;
}

interface Props {
  /** Inertia::defer — undefined até a lista chegar. */
  categorias?: Categoria[];
  /** Inertia::defer — undefined até chegar. */
  planos_conta?: PlanoConta[];
}

// UX 2026-12: tipo com as variantes semânticas do Badge do DS (sai emerald/rose/slate cru).
const TIPO_LABELS: Record<Categoria['tipo'], { label: string; variant: 'success' | 'danger' | 'outline' }> = {
  receita: { label: 'Receita', variant: 'success' },
  despesa: { label: 'Despesa', variant: 'danger' },
  ambos: { label: 'Ambos', variant: 'outline' },
};

const idNome = (id: number) => `categoria-nome-${id}`;
const idEditar = (id: number) => `categoria-editar-${id}`;
const idExcluir = (id: number) => `categoria-excluir-${id}`;

function LinhasEsqueleto() {
  return (
    <tbody aria-hidden="true">
      {Array.from({ length: 6 }).map((_, i) => (
        <tr key={i} className="border-t">
          <td className="px-4 py-3"><Skeleton className="h-5 w-5" /></td>
          <td className="px-4 py-3"><Skeleton className="h-4 w-28 md:w-36" /></td>
          <td className="px-4 py-3 hidden md:table-cell"><Skeleton className="h-5 w-16 rounded-full" /></td>
          <td className="px-4 py-3 hidden md:table-cell"><Skeleton className="h-4 w-40" /></td>
          <td className="px-4 py-3 hidden md:table-cell"><Skeleton className="h-5 w-14 rounded-full" /></td>
          <td className="px-4 py-3"><Skeleton className="ml-auto h-8 w-24" /></td>
        </tr>
      ))}
    </tbody>
  );
}

function Index({ categorias, planos_conta }: Props) {
  const [editing, setEditing] = useState<Categoria | null>(null);
  const [creating, setCreating] = useState(false);
  const [aExcluir, setAExcluir] = useState<Categoria | null>(null);
  const [busca, setBusca] = useState('');
  const [tipo, setTipo] = useState<FiltroTipo>('todos');
  const [ocupadoId, setOcupadoId] = useState<number | null>(null);
  // Elemento que recebe o foco quando o painel/diálogo fecha (o botão que o abriu); null = o Radix decide.
  const [retorno, setRetorno] = useState<string | null>(null);

  const lista = useMemo(() => categorias ?? [], [categorias]);
  const visiveis = useMemo(() => filtrarCategorias(lista, busca, tipo), [lista, busca, tipo]);
  const filtrando = busca.trim() !== '' || tipo !== 'todos';

  const planoLabel = (id: number | null) => {
    if (!id) return 'Sem vínculo';
    const p = (planos_conta ?? []).find((x) => x.id === id);
    return p ? `${p.codigo} ${p.nome}` : 'Plano inativo';
  };

  const editar = (c: Categoria, origem: string) => { setRetorno(origem); setEditing(c); };
  const novaCategoria = (origem = 'categorias-nova') => { setRetorno(origem); setCreating(true); };

  const contagem = categorias === undefined
    ? 'Carregando categorias…'
    : `${filtrando ? `${visiveis.length} de ${lista.length}` : lista.length} ${lista.length === 1 ? 'categoria' : 'categorias'}`;

  const toggleAtivo = (c: Categoria) => {
    setOcupadoId(c.id);
    router.post(`/financeiro/categorias/${c.id}/toggle`, {}, {
      preserveScroll: true,
      onSuccess: () => toast.success(c.ativo ? `"${c.nome}" inativada — some dos novos lançamentos, segue nos antigos.` : `"${c.nome}" ativada.`),
      onError: () => toast.error(`Não foi possível ${c.ativo ? 'inativar' : 'ativar'} "${c.nome}". Tente de novo.`),
      onFinish: () => setOcupadoId(null),
    });
  };

  // AlertDialog do DS no lugar do confirm() nativo (gap Error-recovery do scorecard).
  const excluir = (c: Categoria) => {
    setOcupadoId(c.id);
    router.delete(`/financeiro/categorias/${c.id}`, {
      preserveScroll: true,
      onSuccess: () => toast.success(`"${c.nome}" excluída. Os lançamentos antigos continuam com ela.`),
      onError: () => toast.error(`Não foi possível excluir "${c.nome}". Se ela estiver em uso, prefira inativar.`),
      onFinish: () => setOcupadoId(null),
    });
  };

  return (
    <>
      {/* QA 2026-12-10: sai da ilha legacy fin-curadoria/vendas-aplus/fin-cowork (mesmo passo que
          Contas bancárias deu em 2026-07-20) — layout e cor pelos tokens do tema global. */}
      <div className="p-6 max-w-5xl mx-auto space-y-4">
        <PageHeader
          title="Categorias"
          suffix=" · Tags livres"
          subtitle={
            <>
              Etiquetas dos lançamentos de contas a pagar e a receber, para separar nos relatórios. Não são as{' '}
              <a href="/expense-categories" className="underline underline-offset-2">categorias de despesa</a>,
              que servem só para a tela Despesas.
            </>
          }
          below={<FinanceiroAbas active="categorias" />}
        >
          <Inline id="categorias-nova" className="flex-shrink-0 ml-auto">
            <PageHeaderPrimary label="Nova categoria" onClick={() => novaCategoria()} />
          </Inline>
        </PageHeader>

        <div className="rounded-md border bg-card">
          <Inline wrap gap={3} className="px-3 py-2.5 border-b">
            <div className="relative">
              <label htmlFor="categorias-busca" className="sr-only">Buscar categoria pelo nome</label>
              <Search className="h-4 w-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" aria-hidden="true" />
              <Input
                id="categorias-busca"
                type="search"
                value={busca}
                onChange={(e) => setBusca(e.target.value)}
                placeholder="Buscar categoria"
                className="w-60 cw-input-icon-left"
              />
            </div>
            <Segmented
              aria-label="Tipo da categoria"
              value={tipo}
              onValueChange={(v) => { if (v) setTipo(v as FiltroTipo); }}
              options={[
                { value: 'todos', label: 'Todas' },
                { value: 'receita', label: 'Receita' },
                { value: 'despesa', label: 'Despesa' },
              ]}
            />
            <span className="ml-auto text-sm text-muted-foreground" aria-live="polite">{contagem}</span>
          </Inline>
          {/* relative: o texto sr-only (absoluto) fica preso aqui e não alarga a página a 375px (medido). */}
          <div className="relative overflow-x-auto">
          <table className="w-full text-sm" aria-busy={categorias === undefined || undefined}>
            <caption className="sr-only">Categorias do Financeiro: cor, nome, tipo, plano de contas e situação</caption>
            <thead className="bg-muted/50">
              <tr className="text-left text-xs text-muted-foreground">
                <th scope="col" className="px-4 py-2 font-medium w-10"><span className="sr-only">Cor</span></th>
                <th scope="col" className="px-4 py-2 font-medium">Nome</th>
                <th scope="col" className="px-4 py-2 font-medium hidden md:table-cell">Tipo</th>
                <th scope="col" className="px-4 py-2 font-medium hidden md:table-cell">Plano de contas</th>
                <th scope="col" className="px-4 py-2 font-medium hidden md:table-cell">Situação</th>
                <th scope="col" className="px-4 py-2 font-medium text-right"><span className="sr-only">Ações</span></th>
              </tr>
            </thead>
            <Deferred data="categorias" fallback={<LinhasEsqueleto />}>
            <tbody>
              {categorias?.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">
                    <p className="m-0">Nenhuma categoria cadastrada ainda.</p>
                    <p className="text-xs mt-1 mb-3">Crie etiquetas como "Marketing" ou "Frete" para separar lançamentos nos relatórios.</p>
                    <Button id="categorias-primeira" size="sm" onClick={() => novaCategoria('categorias-primeira')}>Criar a primeira categoria</Button>
                  </td>
                </tr>
              )}
              {lista.length > 0 && visiveis.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                    <p className="m-0 mb-3">Nenhuma categoria com esse filtro.</p>
                    <Button size="sm" variant="outline" onClick={() => { setBusca(''); setTipo('todos'); }}>
                      Limpar filtros
                    </Button>
                  </td>
                </tr>
              )}
              {visiveis.map((c) => {
                const t = TIPO_LABELS[c.tipo];
                return (
                  <tr key={c.id} className="border-t hover:bg-muted/30">
                    <td className="px-4 py-3">
                      <span
                        className="inline-block w-5 h-5 rounded border align-middle"
                        style={{ backgroundColor: c.cor ?? 'transparent' }}
                        title={c.cor ?? 'Sem cor'}
                        role="img"
                        aria-label={c.cor ? `Cor ${c.cor}` : 'Sem cor'}
                      />
                    </td>
                    <td className="px-4 py-3 font-medium">
                      <button
                        type="button"
                        id={idNome(c.id)}
                        className="min-h-6 text-left hover:underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
                        onClick={() => editar(c, idNome(c.id))}
                      >
                        {c.nome}
                      </button>
                      {/* Abaixo de 768px tipo, plano e situação saem das colunas (ações ficam à vista) e vêm para cá. */}
                      <div className="md:hidden text-xs font-normal text-muted-foreground">{planoLabel(c.plano_conta_id)}</div>
                      <Inline wrap gap={1} className="md:hidden mt-1 font-normal">
                        <Badge variant={t.variant}>{t.label}</Badge>
                        {c.ativo ? <Badge variant="success" dot>Ativa</Badge> : <Badge variant="outline" dot>Inativa</Badge>}
                      </Inline>
                    </td>
                    <td className="px-4 py-3 hidden md:table-cell">
                      <Badge variant={t.variant}>{t.label}</Badge>
                    </td>
                    <td className={`px-4 py-3 hidden md:table-cell ${c.plano_conta_id ? '' : 'text-muted-foreground'}`}>
                      {planoLabel(c.plano_conta_id)}
                    </td>
                    <td className="px-4 py-3 hidden md:table-cell">
                      {c.ativo ? <Badge variant="success" dot>Ativa</Badge> : <Badge variant="outline" dot>Inativa</Badge>}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Inline justify="end" gap={1}>
                        <Button size="icon" variant="ghost" id={idEditar(c.id)} onClick={() => editar(c, idEditar(c.id))} title="Editar" aria-label={`Editar ${c.nome}`}>
                          <Pencil className="h-4 w-4" aria-hidden="true" />
                        </Button>
                        <Button
                          size="icon"
                          variant="ghost"
                          onClick={() => toggleAtivo(c)}
                          disabled={ocupadoId === c.id}
                          title={c.ativo ? 'Inativar' : 'Ativar'}
                          aria-label={c.ativo ? `Inativar ${c.nome}` : `Ativar ${c.nome}`}
                        >
                          {c.ativo ? <PowerOff className="h-4 w-4" aria-hidden="true" /> : <Power className="h-4 w-4" aria-hidden="true" />}
                        </Button>
                        <Button
                          size="icon"
                          variant="ghost"
                          id={idExcluir(c.id)}
                          onClick={() => { setRetorno(idExcluir(c.id)); setAExcluir(c); }}
                          disabled={ocupadoId === c.id}
                          title="Excluir"
                          aria-label={`Excluir ${c.nome}`}
                          className="text-destructive hover:text-destructive"
                        >
                          <Trash2 className="h-4 w-4" aria-hidden="true" />
                        </Button>
                      </Inline>
                    </td>
                  </tr>
                );
              })}
            </tbody>
            </Deferred>
          </table>
          </div>
          <p className="text-xs text-muted-foreground px-4 py-2.5 border-t m-0">
            O plano de contas é a estrutura contábil fixa (ex.: 3.1.01 Receita de Vendas); a categoria é uma etiqueta
            livre e pode apontar para um plano. Categoria inativa some da escolha nos lançamentos novos e continua nos antigos.
          </p>
        </div>
      </div>

      {(editing || creating) && (
        <CategoriaSheet
          categoria={editing}
          planosConta={planos_conta ?? []}
          retornoFoco={retorno}
          onClose={() => {
            setEditing(null);
            setCreating(false);
          }}
        />
      )}

      <AlertDialog open={aExcluir !== null} onOpenChange={(o) => { if (!o) setAExcluir(null); }}>
        <AlertDialogContent onCloseAutoFocus={(e) => {
          // Cancelado, o foco volta ao botão Excluir; se a linha já saiu da lista, vai para a busca.
          const alvo = (retorno && document.getElementById(retorno)) || document.getElementById('categorias-busca');
          if (alvo) { e.preventDefault(); alvo.focus(); }
        }}>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir a categoria "{aExcluir?.nome}"?</AlertDialogTitle>
            <AlertDialogDescription>
              Ela some da lista e dos novos lançamentos; os lançamentos antigos continuam com ela.
              Se só quer parar de usar, prefira inativar — dá para voltar atrás depois.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => { if (aExcluir) excluir(aExcluir); setAExcluir(null); }}>
              Excluir categoria
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

Index.layout = (page: React.ReactNode) => (
  <AppShellV2 title="Categorias · Financeiro" breadcrumbItems={[{ label: 'Financeiro' }, { label: 'Categorias' }]}>
    {page}
  </AppShellV2>
);
export default Index;
