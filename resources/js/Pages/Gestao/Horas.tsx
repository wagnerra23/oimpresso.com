// Gestao/Horas — quanto tempo cada pessoa gastou em cada cliente. Cada um lança e apaga as próprias.
import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { apagar, diaMesAno, horas } from './_components/formatos';
import { Bloco, CorpoDaGestao, FormularioDaGestao, RecusaDaGestao, TabelaDaGestao } from './_components/gestao';

interface Linha { user_id: number; pessoa: string; contact_id: number | null; cliente: string; minutos: number }
interface Minha { id: number; data: string; minutos: number; descricao: string | null; cliente: string | null }
interface Props { de: string; ate: string; eu: number; linhas: Linha[]; minhas: Minha[]; errors?: Record<string, string> }

export default function Horas({ de, ate, linhas, minhas, errors }: Props) {
  const [periodo, setPeriodo] = useState({ de, ate });

  return (
    <>
      <div data-contract="cabecalho">
        <PageHeader title="Horas por cliente" subtitle="O tempo de cada pessoa em cada cliente" below={<ModuleTabs modulo="Gestão" />} />
      </div>
      <CorpoDaGestao>
        <RecusaDaGestao errors={errors} />
        <Inline gap={3} align="end" wrap data-contract="filtros">
          <Stack gap={1}><Label htmlFor="h-de">De</Label><Input id="h-de" type="date" value={periodo.de} onChange={(e) => setPeriodo({ ...periodo, de: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor="h-ate">Até</Label><Input id="h-ate" type="date" value={periodo.ate} onChange={(e) => setPeriodo({ ...periodo, ate: e.target.value })} /></Stack>
          <Button type="button" size="sm" onClick={() => router.get('/gestao/horas', periodo, { preserveScroll: true })}>Ver</Button>
          <FormularioDaGestao botao="Lançar horas" titulo="Minhas horas de trabalho" url="/gestao/lucro-por-cliente/horas" campos={[
            { nome: 'contact_id', rotulo: 'Cliente', tipo: 'busca', fonte: 'cliente' }, { nome: 'data', rotulo: 'Dia', tipo: 'data' }, { nome: 'minutos', rotulo: 'Minutos', tipo: 'numero' }, { nome: 'descricao', rotulo: 'O que foi feito', opcional: true }]} />
        </Inline>

        <Bloco titulo="Por pessoa e cliente" ancora="por-pessoa">
          <TabelaDaGestao linhas={linhas} chave={(l) => `${l.user_id}-${l.contact_id ?? 0}`} vazio="Nenhuma hora lançada no período." rodape={['Total', '', horas(linhas.reduce((t, l) => t + l.minutos, 0))]} colunas={[
            { titulo: 'Pessoa', valor: (l) => l.pessoa }, { titulo: 'Cliente', valor: (l) => l.cliente }, { titulo: 'Horas', direita: true, valor: (l) => horas(l.minutos) }]} />
        </Bloco>

        <Bloco titulo="Meus lançamentos" ancora="minhas">
          <TabelaDaGestao linhas={minhas} chave={(m) => m.id} vazio="Você não lançou horas no período." colunas={[
            { titulo: 'Dia', valor: (m) => diaMesAno(m.data) }, { titulo: 'Cliente', valor: (m) => m.cliente ?? 'Sem cliente' }, { titulo: 'O que foi feito', valor: (m) => m.descricao ?? '—' }, { titulo: 'Horas', direita: true, valor: (m) => horas(m.minutos) },
            { titulo: '', direita: true, valor: (m) => <Button type="button" size="sm" variant="ghost" aria-label={`Apagar o lançamento de ${diaMesAno(m.data)}`} onClick={() => apagar(`/gestao/horas/${m.id}`)}>Apagar</Button> }]} />
        </Bloco>
      </CorpoDaGestao>
    </>
  );
}

Horas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
