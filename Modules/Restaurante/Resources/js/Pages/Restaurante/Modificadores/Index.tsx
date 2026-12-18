// @memcofre
//   tela: /modules/modifiers
//   module: Restaurante
//   stories: thread restaurante/playbook/02 (Modificadores)
//   permissao: product.view | product.create
//
// Conjuntos de modificadores do negócio. Atrás da flag `useV2RestauranteModificadores` (ModifierSetsController::FLAG_V2);
// desligada, a rota segue na Blade `restaurant.modifier_sets.index`. Cadastrar, editar e excluir acontecem aqui, na
// gaveta `_components/EditorConjunto` (UC-MODIF-05..07), cada ação com a permissão do botão da DataTable. Ligar produtos
// segue na tela clássica (`?classico=1`) até ter a sua gaveta.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/Restaurante/RUNBOOK-modificadores.md
// Âncora de design: governance/design/targets/restaurante--modificadores--index.alvo.json (A1) ← configuracoes-cadastros.jsx
//   Modificadores (rota cfg-modificadores).
//
// Sem preço na lista: a Blade mostra só os nomes, e exibir valor é decisão [W] (regra mestre). O preço aparece só na
// gaveta de edição, como no modal da Blade.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Package, Info, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter,
  AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable from '@/Components/shared/DataTable';
import type { ColumnDef } from '@tanstack/react-table';
import { Inline, Stack } from '@/Components/layout';
import ConfiguracoesSubNav from '@/Pages/Configuracoes/_shared/ConfiguracoesSubNav';
import EditorConjunto from './_components/EditorConjunto';
import { chamarConjunto } from './_components/chamarConjunto';

export interface Conjunto {
  id: number;
  nome: string;
  modificadores: string[];
  produtos: string[];
}
interface Props {
  conjuntos?: Conjunto[];
  pode_gerenciar: boolean;
  pode_criar: boolean;
  pode_editar: boolean;
  pode_excluir: boolean;
}

function ModificadoresIndex({ conjuntos, pode_criar, pode_editar, pode_excluir }: Props) {
  const todos = useMemo(() => conjuntos ?? [], [conjuntos]);
  const [q, setQ] = useState('');
  // undefined = gaveta fechada · null = conjunto novo · número = edição.
  const [editando, setEditando] = useState<number | null | undefined>(undefined);
  const [excluir, setExcluir] = useState<Conjunto | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  async function confirmarExclusao(c: Conjunto) {
    setExcluir(null);
    setErro(null);
    const r = await chamarConjunto(`/modules/modifiers/${c.id}`, 'DELETE');
    if (r.geral) setErro(r.geral);
    router.reload({ only: ['conjuntos'] });
  }
  const busca = useRef<HTMLInputElement>(null);

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target as HTMLElement).tagName)) return;
      if (e.key === '/') { e.preventDefault(); busca.current?.focus(); }
    };
    document.addEventListener('keydown', k);
    return () => document.removeEventListener('keydown', k);
  }, []);

  const termo = q.trim().toLowerCase();
  const visiveis = todos.filter((c) => !termo
    || [c.nome, ...c.modificadores, ...c.produtos].join(' ').toLowerCase().includes(termo));

  const colunas: ColumnDef<Conjunto, unknown>[] = [
    // Larguras do protótipo (configuracoes-cadastros.jsx, Modificadores: 190/400/190): declaradas, põem a tabela em
    // `table-layout: fixed` como no design (medido 2026-11-03, design-diff D2). A coluna Ações do protótipo existe desde
    // 2026-12-17 (editar, excluir e ligar produtos, este ainda na clássica).
    { id: 'nome', header: 'Conjunto', meta: { width: 190 }, cell: ({ row: { original: c } }) => <span className="font-medium">{c.nome}</span> },
    { id: 'modificadores', header: 'Modificadores', meta: { width: 400 }, cell: ({ row: { original: c } }) => c.modificadores.join(' · ') || '—' },
    {
      id: 'produtos', header: 'Produtos', meta: { width: 190 },
      cell: ({ row: { original: c } }) => c.produtos.length > 0
        ? c.produtos.join(', ')
        : <span className="text-muted-foreground">nenhum produto ligado</span>,
    },
    ...(pode_editar || pode_excluir ? [{
      id: 'acoes', header: () => <span className="sr-only">Ações</span>,
      cell: ({ row: { original: c } }: { row: { original: Conjunto } }) => (
        <Inline gap={1} className="justify-end">
          {pode_editar && <Button size="sm" variant="ghost" aria-label={`Editar ${c.nome}`} onClick={() => setEditando(c.id)}><Pencil className="size-4" /> Editar</Button>}
          {pode_editar && (
            <Button asChild size="sm" variant="ghost">
              <a href="/modules/modifiers?classico=1" aria-label={`Ligar produtos a ${c.nome} na tela clássica`}><Package className="size-4" /> Produtos</a>
            </Button>
          )}
          {pode_excluir && <Button size="sm" variant="ghost" aria-label={`Excluir ${c.nome}`} onClick={() => setExcluir(c)}><Trash2 className="size-4" /> Excluir</Button>}
        </Inline>
      ),
    } as ColumnDef<Conjunto, unknown>] : []),
  ];

  return (
    <div className="pb-8">
      <div data-contract="page-header">
        <PageHeader title="Modificadores"
          subtitle={conjuntos ? <><strong>{todos.length}</strong> {todos.length === 1 ? 'conjunto' : 'conjuntos'} de modificadores</> : 'acabamentos e extras do item'}
          subnav={<ConfiguracoesSubNav />}
          actions={pode_criar ? <Button onClick={() => setEditando(null)}><Plus className="size-4" /> Novo conjunto</Button> : undefined} />
      </div>

      <Stack gap={4} className="px-6 pt-4">
        <Inline data-contract="toolbar" wrap gap={2}>
          <div className="relative min-w-64 flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input ref={busca} className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)}
              placeholder="Buscar conjunto, modificador ou produto" aria-label="Buscar conjunto, modificador ou produto" />
          </div>
        </Inline>

        {erro && <Alert variant="destructive" role="alert"><AlertDescription>{erro}</AlertDescription></Alert>}

        <Deferred data="conjuntos" fallback={<p className="py-6 text-sm text-muted-foreground">Carregando modificadores…</p>}>
          {todos.length > 0 ? (
            <div data-contract="modificadores-table">
              <DataTable columns={colunas} data={visiveis} caption="Conjuntos de modificadores do negócio" rowKey={(c) => c.id}
                emptyMessage="Nenhum conjunto com esse termo." />
            </div>
          ) : (
            <div data-contract="vazio">
              <EmptyState title="Nenhum conjunto de modificadores" description="Acabamento e serviço extra do item moram aqui — bastão, ilhós, instalação."
                action={pode_criar ? <Button onClick={() => setEditando(null)}><Plus className="size-4" /> Novo conjunto</Button> : undefined} />
            </div>
          )}
        </Deferred>

        <Alert data-contract="nota">
          <Info className="size-4" />
          <AlertTitle>Permissão emprestada do catálogo</AlertTitle>
          <AlertDescription>
            O conjunto é ligado a produtos e, no PDV, aparece como opção do item na venda. Não existe
            permissão própria de modificador: quem vê ou cadastra produto vê esta lista.
          </AlertDescription>
        </Alert>
      </Stack>

      {editando !== undefined && <EditorConjunto conjuntoId={editando} onClose={() => setEditando(undefined)} />}

      <AlertDialog open={excluir !== null} onOpenChange={(o) => { if (!o) setExcluir(null); }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Excluir {excluir?.nome}?</AlertDialogTitle>
            <AlertDialogDescription>
              Vendas antigas mantêm o que foi cobrado; o conjunto deixa de aparecer no PDV.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => excluir && confirmarExclusao(excluir)}>Excluir</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}

ModificadoresIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default ModificadoresIndex;
