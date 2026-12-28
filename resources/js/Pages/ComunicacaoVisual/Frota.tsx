/**
 * Pages/ComunicacaoVisual/Frota — os veículos de um cliente, cada placa com data, situação e fotos (US-COMVIS-076).
 *
 * @see Frota.charter.md · Frota.casos.md · Modules/ComunicacaoVisual/Http/Controllers/AtencaoController.php
 */
import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Truck } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { dataDoIso } from './_lib/campo';
import { EscolherUm } from './_components/Formulario';
import { comPrefixo } from './_components/rotulos';

export interface PropsFrota {
  clientes: { id: number; nome: string; veiculos: number }[]; cliente: number | null;
  veiculos: { placa: string; veiculo: string; os_id: number; os: string; situacao: string; entra: string | null; devolve: string | null; saiu: string | null; servicos: number; fotos: { id: number; url: string; legenda: string | null }[] }[];
}
const TOM: Record<string, 'success' | 'info' | 'destructive' | 'neutral'> = { devolvido: 'success', 'na oficina': 'info', marcado: 'info', atrasado: 'destructive' };

export default function Frota({ clientes, cliente, veiculos }: PropsFrota) {
  const prontos = veiculos.filter((v) => v.situacao === 'devolvido').length;
  return (
    <>
      <Head title="Comunicação Visual: frota" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Truck className="h-5 w-5 text-primary" aria-hidden="true" />} title="Frota" subtitle="Cada veículo do cliente com data, situação e fotos." below={<ModuleTabs modulo="Comunicação Visual" active="frota" />} />
      </div>
      <Stack gap={4} className="p-6">
        {clientes.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum veículo registrado. Ele entra pela OS, em Peça ou veículo do cliente.</p> : (
          <EscolherUm id="fr-cliente" rotulo="Cliente" valor={cliente ? String(cliente) : ''} onMudar={(v) => router.get('/comunicacao-visual/frota', { cliente: v }, { preserveState: true })} opcoes={clientes.map((c) => ({ id: c.id, nome: `${c.nome} (${c.veiculos})` }))} />
        )}
        {cliente && (
          <Card data-contract="veiculos">
            <CardHeader><CardTitle>{prontos} de {veiculos.length} devolvidos</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">{veiculos.map((v) => (
                <li key={v.placa} className="py-3" data-placa={v.placa}>
                  <Inline wrap gap={2}><span className="font-mono font-bold">{v.placa}</span><span className="text-sm">{v.veiculo}</span><Link className="text-sm text-primary hover:underline" href={`/comunicacao-visual/ordens/${v.os_id}`}>{comPrefixo(v.os)}</Link>
                    <span className="text-sm text-muted-foreground">{[v.entra && `entrada ${dataDoIso(v.entra)}`, v.saiu ? `saiu ${dataDoIso(v.saiu)}` : v.devolve && `devolver até ${dataDoIso(v.devolve)}`, v.servicos > 1 && `${v.servicos} serviços`].filter(Boolean).join(' · ')}</span>
                    <Badge className="ml-auto" variant={TOM[v.situacao] ?? 'neutral'}>{v.situacao.charAt(0).toUpperCase() + v.situacao.slice(1)}</Badge></Inline>
                  {v.fotos.length > 0 && <Inline wrap gap={2} className="mt-2">{v.fotos.map((f) => <a key={f.id} href={f.url} target="_blank" rel="noreferrer"><img src={f.url} alt={f.legenda ?? `Foto do veículo ${v.placa}`} className="h-16 w-16 rounded object-cover" loading="lazy" /></a>)}</Inline>}
                </li>
              ))}</ul>
            </CardContent>
          </Card>
        )}
      </Stack>
    </>
  );
}

Frota.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Frota' }]}>{page}</AppShellV2>
);
