/**
 * Pages/ComunicacaoVisual/Rede — campanhas em rede de lojas (US-COMVIS-073): a lista e a campanha nova.
 *
 * @see Rede.charter.md · Rede.casos.md · Modules/ComunicacaoVisual/Http/Controllers/RedeController.php
 */
import { useState, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Store } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Grid, Inline } from '@/Components/layout';
import { Recusa } from './_components/campo';
import { API, chamar, dataDoIso, useAcao } from './_lib/campo';
import { EscolherUm, Painelzinho, Texto, type Opcao } from './_components/Formulario';

interface Props { campanhas: { id: number; nome: string; prazo: string | null; situacao: string; cliente: string | null; lojas: number }[]; podeMudar: boolean; clientes: Opcao[] }

export default function Rede({ campanhas, podeMudar, clientes }: Props) {
  const [f, setF] = useState({ cliente: '', nome: '', prazo: '' });
  const { ocupado, erro, agir } = useAcao(['campanhas']);
  return (
    <>
      <Head title="Comunicação Visual: rede de lojas" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Store className="h-5 w-5 text-primary" aria-hidden="true" />} title="Rede de lojas" subtitle="Uma campanha, muitas lojas, cada uma com a sua medida." below={<ModuleTabs modulo="Comunicação Visual" active="rede" />} />
      </div>
      <Grid cols={1} gap={6} className={podeMudar ? 'items-start p-6 xl:grid-cols-[minmax(0,1fr)_390px]' : 'items-start p-6'}>
        <Card data-contract="campanhas">
          <CardHeader><CardTitle>Campanhas</CardTitle></CardHeader>
          <CardContent>
            {campanhas.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma campanha ainda. Crie a primeira e cadastre as lojas uma por uma ou pela planilha do cliente.</p> : (
              <ul className="divide-y divide-border">
                {campanhas.map((c) => (
                  <li key={c.id}><Link href={`/comunicacao-visual/rede/${c.id}`} className="block rounded-md px-2 py-3 hover:bg-muted"><Inline wrap gap={2}><span className="font-medium">{c.nome}</span><span className="text-sm text-muted-foreground">{c.cliente}</span><span className="ml-auto text-sm tabular-nums">{c.lojas} lojas{c.prazo ? ` · até ${dataDoIso(c.prazo)}` : ''}</span></Inline></Link></li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
        {podeMudar && (
          <Card data-contract="nova">
            <CardHeader><CardTitle>Nova campanha</CardTitle></CardHeader>
            <CardContent>
              <Painelzinho nome="Nova campanha" enviar="Criar" ocupado={ocupado} pronto={f.cliente !== '' && f.nome.trim() !== ''} onEnviar={() => void agir(async () => { const r = await chamar<{ id: number }>('POST', `${API}/campanhas`, { contato_id: Number(f.cliente), nome: f.nome, prazo: f.prazo || null }); router.visit(`/comunicacao-visual/rede/${r.id}`); })}>
                <EscolherUm id="cp-cliente" rotulo="Cliente da rede" valor={f.cliente} onMudar={(v) => setF({ ...f, cliente: v })} opcoes={clientes} />
                <Texto id="cp-nome" rotulo="Nome da campanha" valor={f.nome} onMudar={(v) => setF({ ...f, nome: v })} maxLength={120} placeholder="Verão 2027" />
                <Texto id="cp-prazo" rotulo="Tudo instalado até" tipo="date" valor={f.prazo} onMudar={(v) => setF({ ...f, prazo: v })} />
                <Recusa erro={erro} />
              </Painelzinho>
            </CardContent>
          </Card>
        )}
      </Grid>
    </>
  );
}

Rede.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Rede de lojas' }]}>{page}</AppShellV2>
);
