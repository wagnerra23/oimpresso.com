// @memcofre
//   tela: /superadmin/packages
//   module: Superadmin
//   stories: SA-O4c (Blade/AdminLTE → Inertia)
//   permissao: superadmin
//
// Grade comercial da plataforma. Responde: "o que estamos vendendo?".
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Wagner/superadmin-page.jsx → ViewPacotes() (L1176)
// RUNBOOK: memory/requisitos/Superadmin/RUNBOOK-pacotes.md
//
// LISTA e não cards ([W] 2026-12-22): a grade de cards supunha meia dúzia de pacotes, e a produção
// tem 87, dos quais 81 são contratos de um cliente só. A lista separa os dois, junta os contratos
// iguais numa linha e deixa os módulos para o detalhe e para a comparação. Nenhum pacote some:
// os 87 seguem alcançáveis, sem paginar.
//
// A regra que esta tela não pode errar: `0` em qualquer limite significa SEM TETO, não "zero
// permitido" (é o COMMENT da coluna no UltimatePOS). O backend manda NÚMERO e quem escreve
// "ilimitado" é a tela (`_components/pacote.ts`).
//
// Criar e editar pacote (thread Superadmin 03) é drawer da grade, ESTADO da tela:
// `?pacote=novo` ou `?pacote=<id>`. Ele escreve `price` — a regra mestre de valor está no
// `PacoteForm` (envio com ponto e 2 casas) e no controller (`num_uf` nos dois caminhos).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Search } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import { PageHeader } from '@/Components/PageHeader';
import SuperadminTabs from '../_components/SuperadminTabs';
import EmptyState from '@/Components/shared/EmptyState';
import { plural } from '../_components/assinatura';
import { casa, ehContrato, type Pacote } from './_components/pacote';
import { Comparar, Detalhe, Lista } from './_components/Visoes';
import { PacoteForm, PacoteFormEsqueleto, PacoteNaoEncontrado, type FormPacote } from './_components/PacoteForm';

interface Props {
  pacotes?: Pacote[];
  /** `'novo'`, o id do pacote em edição, ou null com o drawer fechado. */
  editando?: 'novo' | number | null;
  formPacote?: FormPacote | null;
}

const ROTA = '/superadmin/packages';

const FILTROS = [
  { value: 'todos', label: 'Todos' },
  { value: 'pacotes', label: 'Pacotes' },
  { value: 'contratos', label: 'Contratos' },
];

const VISTAS = [
  { value: 'lista', label: 'Lista' },
  { value: 'comparar', label: 'Comparar módulos' },
];

function PacotesIndex({ pacotes, editando, formPacote }: Props) {
  const abrir = (alvo: 'novo' | number) =>
    router.get(ROTA, { pacote: alvo }, { only: ['editando', 'formPacote'], preserveState: true, preserveScroll: true, replace: true });
  const fechar = () =>
    router.get(ROTA, {}, { only: ['editando', 'formPacote'], preserveState: true, preserveScroll: true, replace: true });

  // Os atalhos leem a versão mais recente de abrir/fechar sem re-registrar o listener.
  const acoes = useRef({ abrir, fechar });
  acoes.current = { abrir, fechar };

  // `n` abre "Novo pacote" — o atalho do protótipo.
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      const alvo = (e.target as HTMLElement)?.tagName;
      if (alvo === 'INPUT' || alvo === 'TEXTAREA' || alvo === 'SELECT' || e.metaKey || e.ctrlKey || document.querySelector('[role="dialog"]')) return;
      if (e.key === 'n') {
        e.preventDefault();
        acoes.current.abrir('novo');
      }
    };
    document.addEventListener('keydown', h);
    return () => document.removeEventListener('keydown', h);
  }, []);

  // `esc` fecha o drawer. Um Select aberto dentro dele fecha primeiro (o Radix marca o evento).
  useEffect(() => {
    if (editando === null || editando === undefined) return;
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !e.defaultPrevented) acoes.current.fechar();
    };
    document.addEventListener('keydown', h);
    return () => document.removeEventListener('keydown', h);
  }, [editando]);

  return (
    <div className="pb-8">
      <PageHeader below={<SuperadminTabs />}
        title="Pacotes de assinatura"
        subtitle="A grade comercial da plataforma"
        actions={
          <Button size="sm" className="h-8 text-xs" onClick={() => abrir('novo')} data-contract="superadmin.pacotes.novo-botao">
            Novo pacote <kbd className="ml-1 rounded border px-1 text-[10px] opacity-70">n</kbd>
          </Button>
        }
      />

      <div className="px-6 pt-4" data-contract="superadmin.pacotes.grid">
        <Deferred data="pacotes" fallback={<GridEsqueleto />}>
          <Grade pacotes={pacotes} onEditar={(id) => abrir(id)} />
        </Deferred>
      </div>

      {editando !== null && editando !== undefined ? (
        <Deferred data="formPacote" fallback={<PacoteFormEsqueleto onFechar={fechar} />}>
          {formPacote ? (
            <PacoteForm key={String(editando)} dados={formPacote} onFechar={fechar} />
          ) : (
            <PacoteNaoEncontrado onFechar={fechar} />
          )}
        </Deferred>
      ) : null}
    </div>
  );
}

/* O <Deferred> segura o filho até a prop chegar; ele NÃO injeta — cada bloco recebe o valor. */

function GridEsqueleto() {
  return (
    <div className="flex flex-col gap-4">
      <Skeleton className="h-9 w-full" />
      <Skeleton className="h-80 w-full" />
      <Skeleton className="h-60 w-full" />
    </div>
  );
}

function Vazio({ titulo, descricao }: { titulo: string; descricao: string }) {
  return (
    <Card>
      <CardContent className="p-0">
        <EmptyState title={titulo} description={descricao} />
      </CardContent>
    </Card>
  );
}

function Grade({ pacotes, onEditar }: { pacotes?: Pacote[]; onEditar: (id: number) => void }) {
  const [busca, setBusca] = useState('');
  const [filtro, setFiltro] = useState('todos');
  const [vista, setVista] = useState('lista');
  const [detalhe, setDetalhe] = useState<number | null>(null);

  const lista = pacotes ?? [];
  if (lista.length === 0) {
    return (
      <Vazio
        titulo="Nenhum pacote cadastrado"
        descricao="Um pacote define preço, limites e módulos liberados. Enquanto não houver nenhum, nenhum negócio consegue assinar."
      />
    );
  }

  const totalContratos = lista.filter(ehContrato).length;
  const achados = lista.filter((p) => casa(p, busca));
  const soPacotes = filtro === 'contratos' ? [] : achados.filter((p) => !ehContrato(p));
  const contratos = filtro === 'pacotes' ? [] : achados.filter(ehContrato);

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3">
        <div className="relative min-w-[240px] flex-1">
          <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            type="search"
            aria-label="Buscar pacote"
            placeholder="Buscar pacote, cliente ou módulo"
            value={busca}
            onChange={(e) => setBusca(e.target.value)}
            className="h-9 w-full"
            style={{ paddingLeft: 36 }}
          />
        </div>
        <Segmented aria-label="Mostrar" value={filtro} onValueChange={setFiltro} options={FILTROS} />
        <Segmented aria-label="Vista" value={vista} onValueChange={setVista} options={VISTAS} />
      </div>
      <p className="text-xs text-muted-foreground" role="status">
        {busca.trim() !== '' && `${soPacotes.length + contratos.length} de `}
        {plural(lista.length - totalContratos, 'pacote', 'pacotes')} e {plural(totalContratos, 'contrato de cliente', 'contratos de cliente')}
      </p>

      {soPacotes.length + contratos.length === 0 ? (
        <Vazio titulo="Nada encontrado" descricao="Nenhum pacote com essa busca e esse filtro. Limpe a busca ou escolha Todos." />
      ) : vista === 'lista' ? (
        <Lista pacotes={soPacotes} contratos={contratos} buscando={busca.trim() !== ''} onAbrir={setDetalhe} />
      ) : (
        <Comparar pacotes={soPacotes} contratos={contratos} />
      )}

      <Detalhe
        p={lista.find((p) => p.id === detalhe) ?? null}
        onFechar={() => setDetalhe(null)}
        onEditar={(id) => {
          setDetalhe(null);
          onEditar(id);
        }}
      />
    </div>
  );
}

PacotesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default PacotesIndex;
