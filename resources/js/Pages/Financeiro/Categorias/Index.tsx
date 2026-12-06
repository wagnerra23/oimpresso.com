// @memcofre tela=/financeiro/categorias module=Financeiro

import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Pencil, Trash2, Power, PowerOff, Search } from 'lucide-react';
import { toast } from 'sonner';
import { CategoriaSheet } from './components/CategoriaSheet';
import FinanceiroSubNav from '@/Pages/Financeiro/_shared/FinanceiroSubNav';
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
  categorias: Categoria[];
  planos_conta: PlanoConta[];
}

// UX 2026-12: tipo com as variantes semânticas do Badge do DS (sai emerald/rose/slate cru).
const TIPO_LABELS: Record<Categoria['tipo'], { label: string; variant: 'success' | 'danger' | 'neutral' }> = {
  receita: { label: 'Receita', variant: 'success' },
  despesa: { label: 'Despesa', variant: 'danger' },
  ambos: { label: 'Ambos', variant: 'neutral' },
};

function Index({ categorias, planos_conta }: Props) {
  const [editing, setEditing] = useState<Categoria | null>(null);
  const [creating, setCreating] = useState(false);
  const [aExcluir, setAExcluir] = useState<Categoria | null>(null);
  const [busca, setBusca] = useState('');
  const [tipo, setTipo] = useState<FiltroTipo>('todos');
  const [ocupadoId, setOcupadoId] = useState<number | null>(null);

  const visiveis = useMemo(() => filtrarCategorias(categorias, busca, tipo), [categorias, busca, tipo]);
  const filtrando = busca.trim() !== '' || tipo !== 'todos';

  const planoLabel = (id: number | null) => {
    if (!id) return '—';
    const p = planos_conta.find((x) => x.id === id);
    return p ? `${p.codigo} ${p.nome}` : '—';
  };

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
      {/* Onda 12.8 (2026-05-19) — header canon paridade Unificado: os-page-h
          + os-btn primary. Aplicado em telas do Financeiro pra consistência
          visual depois do bundle copy canon (PR 1164). */}
      <div className="fin-curadoria vendas-aplus p-6 max-w-5xl mx-auto space-y-6">
        {/* Wave 4 (2026-05-25): migrado pra <PageHeader> canon v3.8 */}
        <PageHeader
          title="Categorias"
          suffix=" · Tags livres"
          subtitle={<>Complementam o plano de contas (que é fixo/contábil) — organizam lançamentos pra relatórios</>}
        >
          <div className="flex-shrink-0 flex items-center gap-1.5 ml-auto">
            <FinanceiroSubNav active="categorias" hidePrimary />
            <PageHeaderPrimary label="Nova categoria" onClick={() => setCreating(true)} />
          </div>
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
                className="w-60 pl-8"
              />
            </div>
            <Segmented
              aria-label="Tipo da categoria"
              value={tipo}
              onValueChange={(v) => setTipo(v as FiltroTipo)}
              options={[
                { value: 'todos', label: 'Todas' },
                { value: 'receita', label: 'Receita' },
                { value: 'despesa', label: 'Despesa' },
              ]}
            />
            <span className="ml-auto text-sm text-muted-foreground" aria-live="polite">
              {filtrando ? `${visiveis.length} de ${categorias.length}` : categorias.length}{' '}
              {categorias.length === 1 ? 'categoria' : 'categorias'}
            </span>
          </Inline>
          <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <caption className="sr-only">Categorias do Financeiro</caption>
            <thead className="bg-muted/50">
              <tr className="text-left">
                <th scope="col" className="px-4 py-2 font-medium w-10"><span className="sr-only">Cor</span></th>
                <th scope="col" className="px-4 py-2 font-medium">Nome</th>
                <th scope="col" className="px-4 py-2 font-medium">Tipo</th>
                <th scope="col" className="px-4 py-2 font-medium">Plano de contas</th>
                <th scope="col" className="px-4 py-2 font-medium">Status</th>
                <th scope="col" className="px-4 py-2 font-medium text-right">Ações</th>
              </tr>
            </thead>
            <tbody>
              {categorias.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">
                    <p className="m-0">Nenhuma categoria cadastrada ainda.</p>
                    <p className="text-xs mt-1 mb-3">Crie tags como "Marketing" ou "Frete" para separar lançamentos nos relatórios.</p>
                    <Button size="sm" onClick={() => setCreating(true)}>Criar a primeira categoria</Button>
                  </td>
                </tr>
              )}
              {categorias.length > 0 && visiveis.length === 0 && (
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
                const tipo = TIPO_LABELS[c.tipo];
                return (
                  <tr key={c.id} className="border-t hover:bg-muted/30">
                    <td className="px-4 py-3">
                      <span
                        className="inline-block w-5 h-5 rounded border"
                        style={{ backgroundColor: c.cor ?? 'transparent' }}
                        title={c.cor ?? 'Sem cor'}
                        role="img"
                        aria-label={c.cor ? `Cor ${c.cor}` : 'Sem cor'}
                      />
                    </td>
                    <td className="px-4 py-3 font-medium">
                      <button
                        type="button"
                        className="text-left hover:underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
                        onClick={() => setEditing(c)}
                      >
                        {c.nome}
                      </button>
                    </td>
                    <td className="px-4 py-3">
                      <Badge variant={tipo.variant}>{tipo.label}</Badge>
                    </td>
                    <td className="px-4 py-3 text-muted-foreground">
                      {planoLabel(c.plano_conta_id)}
                    </td>
                    <td className="px-4 py-3">
                      {c.ativo ? <Badge variant="success">Ativa</Badge> : <Badge variant="neutral">Inativa</Badge>}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Inline justify="end" gap={1}>
                        <Button size="sm" variant="ghost" onClick={() => setEditing(c)} title="Editar" aria-label={`Editar ${c.nome}`}>
                          <Pencil className="h-4 w-4" aria-hidden="true" />
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => toggleAtivo(c)}
                          disabled={ocupadoId === c.id}
                          title={c.ativo ? 'Inativar' : 'Ativar'}
                          aria-label={c.ativo ? `Inativar ${c.nome}` : `Ativar ${c.nome}`}
                        >
                          {c.ativo ? <PowerOff className="h-4 w-4" aria-hidden="true" /> : <Power className="h-4 w-4" aria-hidden="true" />}
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => setAExcluir(c)}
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
          </table>
          </div>
        </div>

        <Card>
          <CardContent className="pt-6 text-sm text-muted-foreground space-y-2">
            <p>
              <strong>Diferença vs plano de contas:</strong> o plano é estrutura contábil fixa
              (ex: 3.1.01 Receita de Vendas). Categorias são tags livres que você cria conforme
              precisar pra relatórios e filtros — pode até vincular opcionalmente a um plano.
            </p>
            <p>
              Categorias inativadas ficam ocultas em selects de novos lançamentos, mas seguem
              vinculadas a registros antigos.
            </p>
          </CardContent>
        </Card>
      </div>

      {(editing || creating) && (
        <CategoriaSheet
          categoria={editing}
          planosConta={planos_conta}
          onClose={() => {
            setEditing(null);
            setCreating(false);
          }}
        />
      )}

      <AlertDialog open={aExcluir !== null} onOpenChange={(o) => { if (!o) setAExcluir(null); }}>
        <AlertDialogContent>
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
    <div className="fin-cowork">{page}</div>
  </AppShellV2>
);
export default Index;
