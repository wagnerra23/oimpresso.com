// @memcofre tela=/oficina-auto/gestao module=OficinaAuto
// Gestão da oficina: o que pede atenção hoje, peças, equipe, frota, números, serviços prontos e ajustes.
// Só existe na empresa que ligou alguma função (RecursosDaOficina), e só mostra as partes ligadas.
// Contrato em Gestao.charter.md + Gestao.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-gestao.md
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Box, Stack } from '@/Components/layout';
import { PageHeader, PageHeaderPrimary } from '@/Components/PageHeader';
import { useNomeNoMenu } from '@/Components/cockpit/menu-por-ramo/menu';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import SubNav from '@/Components/shared/SubNav';
import { AjustesDaOficina, Equipe, Frota, Hoje, Numeros, Pecas, type Contexto } from './_components/gestao/partes';
import Automacao from './_components/automacao/Automacao';
import ServicosProntos from './_components/gestao/ServicosProntos';
import AcaoDialog from './_components/recursos/AcaoDialog';
import type { Acao } from './_components/recursos/campos';
import type { Recurso } from './_components/recursos/tipos';

interface Props {
  recursos: Recurso[];
  gerente: boolean;
  ve_valores: boolean;
  /** Vê todas as unidades: pode comparar umas com as outras. */
  ve_unidades: boolean;
  /** AAAA-MM-DD, do servidor */
  hoje: string;
}

export default function GestaoDaOficina({ recursos, gerente, ve_valores, ve_unidades, hoje }: Props) {
  const on = (r: Recurso) => recursos.includes(r);
  const [acao, setAcao] = useState<Acao | null>(null);
  const [vez, setVez] = useState(0);
  const c: Contexto = { on, gerente, veValores: ve_valores, veUnidades: ve_unidades, hoje, abrir: setAcao, vez };

  const partes: Array<{ value: string; label: string; quando: boolean; conteudo: () => ReactNode }> = [
    { value: 'hoje', label: 'Hoje', quando: (['equipe', 'pecas', 'entrega', 'frota'] as const).some(on), conteudo: () => <Hoje c={c} /> },
    { value: 'automacao', label: on('automacao') ? 'Automação' : 'Perguntar', quando: on('automacao') || on('ia'), conteudo: () => <Automacao c={c} /> },
    { value: 'pecas', label: on('pecas') ? 'Peças' : 'Descarte', quando: on('pecas') || on('entrega'), conteudo: () => <Pecas c={c} /> },
    { value: 'equipe', label: 'Equipe', quando: on('equipe'), conteudo: () => <Equipe c={c} /> },
    { value: 'frota', label: 'Frota', quando: on('frota'), conteudo: () => <Frota c={c} /> },
    { value: 'servicos', label: 'Serviços prontos', quando: on('orcamento'), conteudo: () => <ServicosProntos podeMexer={ve_valores} /> },
    { value: 'numeros', label: 'Números', quando: on('garantia') || (ve_valores && (on('orcamento') || on('equipe') || (on('unidades') && ve_unidades))), conteudo: () => <Numeros c={c} /> },
    { value: 'ajustes', label: 'Ajustes', quando: gerente, conteudo: () => <AjustesDaOficina c={c} /> },
  ].filter((p) => p.quando);
  const [aba, setAba] = useState(() => {
    const pedida = typeof window === 'undefined' ? '' : window.location.hash.slice(1);
    return partes.some((p) => p.value === pedida) ? pedida : (partes[0]?.value ?? '');
  });
  const trocar = (v: string) => { setAba(v); window.history.replaceState(window.history.state, '', `#${v}`); };

  return (
    <>
      <Head title="Gestão · Oficina Auto" />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader
          title={useNomeNoMenu('Oficina Auto')}
          actions={<PageHeaderPrimary label="Nova OS" href="/oficina-auto/ordens-servico/create" />}
          below={<ModuleTabs modulo="Oficina Auto" />}
        />
        <Box className="min-h-0 flex-1 overflow-y-auto px-6 pb-6 pt-4 max-md:px-4">
          {partes.length === 0 ? <p className="text-sm text-muted-foreground">As funções ligadas aparecem dentro de cada OS. Não há lista para mostrar aqui.</p> : (
            <>
              <SubNav variant="segmented" ariaLabel="Partes da gestão" value={aba} onChange={trocar} items={partes.map(({ value, label }) => ({ value, label, testId: `gestao-${value}` }))} />
              <Box className="mt-6 max-w-6xl">{partes.find((p) => p.value === aba)?.conteudo()}</Box>
            </>
          )}
        </Box>
      </Stack>
      <AcaoDialog acao={acao} onFechar={() => setAcao(null)} onFeito={() => setVez((n) => n + 1)} />
    </>
  );
}

GestaoDaOficina.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
