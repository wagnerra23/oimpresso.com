/**
 * Pages/ComunicacaoVisual/Atencao — a manhã da comunicação visual (US-COMVIS-055): o que pede atenção, o que a equipe tem
 * hoje e o lembrete da véspera com o texto pronto. Só leitura: nenhum botão daqui manda mensagem.
 *
 * @see Atencao.charter.md · Atencao.casos.md · Modules/ComunicacaoVisual/Http/Controllers/AtencaoController.php
 */
import type { ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { BellRing } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Grid, Inline, Stack } from '@/Components/layout';
import { dia as emDia, hora } from './_components/campo';
import { TextoPronto } from './_components/Formulario';

export interface Aviso { tipo: string; nivel: 'agora' | 'logo'; titulo: string; acao: string; link: string | null; texto: string | null; telefone: string | null }
export interface PropsAtencao {
  dia: string;
  hoje: { tipo: string; id: number; titulo: string; inicio: string; fim: string; cliente: string | null; endereco: string | null; pessoas: string[]; situacao: string; href: string }[];
  avisos: Aviso[];
  lembretes: { tipo: string; id: number; cliente: string | null; telefone: string | null; inicio: string; texto: string }[];
  gastos: { total: number; pessoas: { nome: string; usos: number }[]; campanhas: { id: number; nome: string; usos: number }[] } | null;
}

export default function Atencao({ dia, hoje, avisos, lembretes, gastos }: PropsAtencao) {
  const urgentes = avisos.filter((a) => a.nivel === 'agora').length;
  return (
    <>
      <Head title="Comunicação Visual: atenção do dia" />
      <div data-contract="cabecalho">
        <PageHeader leading={<BellRing className="h-5 w-5 text-primary" aria-hidden="true" />} title="Atenção do dia" subtitle={`${emDia(dia)}: ${hoje.length === 0 ? 'nada marcado na rua' : `${hoje.length} na rua`}, ${urgentes === 0 ? 'nenhum aviso urgente' : urgentes === 1 ? '1 aviso urgente' : `${urgentes} avisos urgentes`}.`} below={<ModuleTabs modulo="Comunicação Visual" active="atencao" />} />
      </div>
      <Grid cols={1} gap={6} className="items-start p-6 xl:grid-cols-[minmax(0,1fr)_420px]">
        <Stack gap={6}>
          <Card data-contract="avisos">
            <CardHeader><CardTitle>Precisa de atenção ({avisos.length})</CardTitle></CardHeader>
            <CardContent>
              {avisos.length === 0 ? <p className="text-sm text-muted-foreground">Nada ameaçado, atrasado ou perto de vencer.</p> : (
                <ul className="divide-y divide-border">{avisos.map((a, i) => (
                  <li key={i} className="py-3"><Stack gap={1}>
                    <Inline wrap gap={2}><Badge variant={a.nivel === 'agora' ? 'destructive' : 'warning'}>{a.nivel === 'agora' ? 'Agora' : 'Em breve'}</Badge><span className="text-sm font-medium">{a.titulo}</span></Inline>
                    <Inline wrap gap={2}><span className="text-sm text-muted-foreground">{a.acao}</span>{a.link && <Link href={a.link} className="text-sm text-primary hover:underline">Abrir</Link>}</Inline>
                    {a.texto && <TextoPronto texto={a.texto} telefone={a.telefone} />}
                  </Stack></li>
                ))}</ul>
              )}
            </CardContent>
          </Card>
          <Card data-contract="hoje">
            <CardHeader><CardTitle>Hoje na rua ({hoje.length})</CardTitle></CardHeader>
            <CardContent>
              {hoje.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma instalação ou visita marcada para hoje.</p> : (
                <ul className="divide-y divide-border">{hoje.map((i) => (
                  <li key={`${i.tipo}${i.id}`}><Link href={i.href} className="block rounded-md px-2 py-3 hover:bg-muted"><Inline wrap gap={2}><span className="font-mono text-sm">{hora(i.inicio)}</span><span className="text-sm font-medium">{i.titulo}</span><span className="text-sm text-muted-foreground">{[i.cliente, i.pessoas.join(', ')].filter(Boolean).join(' · ')}</span></Inline><p className="text-sm text-muted-foreground">{i.endereco}</p></Link></li>
                ))}</ul>
              )}
            </CardContent>
          </Card>
        </Stack>
        <Stack gap={6}>
          <Card data-contract="lembretes">
            <CardHeader><CardTitle>Lembrar para amanhã ({lembretes.length})</CardTitle></CardHeader>
            <CardContent>
              {lembretes.length === 0 ? <p className="text-sm text-muted-foreground">Ninguém para lembrar hoje.</p> : (
                <Stack gap={4}>{lembretes.map((l) => <Stack key={`${l.tipo}${l.id}`} gap={1}><span className="text-sm font-medium">{l.cliente}, {hora(l.inicio)}</span><TextoPronto texto={l.texto} telefone={l.telefone} /></Stack>)}</Stack>
              )}
            </CardContent>
          </Card>
          {gastos && (
            <Card data-contract="gastos">
              <CardHeader><CardTitle>IA usada neste mês ({gastos.total})</CardTitle></CardHeader>
              <CardContent>
                {gastos.total === 0 ? <p className="text-sm text-muted-foreground">Ninguém usou a IA da visita, da arte ou da campanha neste mês.</p> : (
                  <Stack gap={3} className="text-sm">
                    <ul aria-label="Uso por pessoa">{gastos.pessoas.map((p) => <li key={p.nome}>{p.nome}: {p.usos}</li>)}</ul>
                    {gastos.campanhas.length > 0 && <ul aria-label="Uso por campanha">{gastos.campanhas.map((c) => <li key={c.id}><Link className="text-primary hover:underline" href={`/comunicacao-visual/rede/${c.id}`}>{c.nome}</Link>: {c.usos}</li>)}</ul>}
                  </Stack>
                )}
              </CardContent>
            </Card>
          )}
        </Stack>
      </Grid>
    </>
  );
}

Atencao.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Atenção do dia' }]}>{page}</AppShellV2>
);
