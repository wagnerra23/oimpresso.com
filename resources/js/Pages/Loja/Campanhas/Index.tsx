// Loja/Campanhas — Clientes para chamar (/loja/campanhas), UC-VLOJ-520 a 526. Chave `campanhas_da_loja`.
// A lista do dia, com o motivo e o texto pronto, e as campanhas por segmento. Quem manda a mensagem é a pessoa.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import MensagemPronta from '../_shared/MensagemPronta';
import { dia, primeiroErro } from '../_shared/texto';
import NovaCampanha, { type OpcoesDoSegmento } from './_components/NovaCampanha';

interface ParaChamar { id: number; nome: string; celular: string; texto: string; motivo?: string; porque?: string; ultima?: string | null; chamada_em?: string | null }
export interface Campanha { id: number; nome: string; texto: string; filtro: Record<string, unknown>; chamadas: number }
export interface CampanhasProps { semResposta: boolean; hoje: { clientes: ParaChamar[]; sem_resposta: number }; campanhas: Campanha[]; opcoes: OpcoesDoSegmento; podeCriar: boolean }

const MOTIVO: Record<string, string> = { aniversario: 'Aniversário', novidade: 'Peça nova', credito: 'Crédito', sumiu: 'Sumiu' };

function Cliente({ c, onChamei }: { c: ParaChamar; onChamei: (c: ParaChamar) => Promise<string> }) {
  const [aberto, setAberto] = useState(false);
  const [erro, setErro] = useState('');
  return (
    <li className="py-3" data-contract="cliente-para-chamar">
      <Stack gap={2} align="stretch">
        <Inline gap={3} justify="between" wrap>
          <Stack gap={0} align="start">
            <Inline gap={2} wrap><span className="font-medium">{c.nome}</span>{c.motivo && <Badge variant="secondary">{MOTIVO[c.motivo] ?? c.motivo}</Badge>}{c.chamada_em && <Badge variant="outline">Chamada em {dia(c.chamada_em)}</Badge>}</Inline>
            <span className="text-xs text-muted-foreground">{c.porque ?? (c.ultima ? `Última compra em ${dia(c.ultima)}` : 'Ainda não comprou')}</span>
          </Stack>
          <Inline gap={2}>
            <Button size="sm" variant="outline" aria-expanded={aberto} aria-label={`Mensagem para ${c.nome}`} onClick={() => setAberto(!aberto)}>Mensagem</Button>
            {!c.chamada_em && <Button size="sm" aria-label={`Já chamei ${c.nome}`} onClick={() => void onChamei(c).then(setErro)}>Já chamei</Button>}
          </Inline>
        </Inline>
        {aberto && <MensagemPronta texto={c.texto} celular={c.celular} />}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      </Stack>
    </li>
  );
}

export default function Campanhas({ semResposta, hoje, campanhas, opcoes, podeCriar }: CampanhasProps) {
  const [aberta, setAberta] = useState<{ campanha: { id: number; nome: string }; clientes: ParaChamar[]; cortou: boolean } | null>(null);
  const [erro, setErro] = useState('');

  const chamei = async (c: ParaChamar, campanha?: number) => {
    const r = await enviarJson('/loja/campanhas/chamei', { cliente: c.id, ...(campanha ? { campanha } : { motivo: c.motivo }) });
    if (!r.ok) return primeiroErro(r.erros);
    router.reload({ only: ['hoje', 'campanhas'] });
    return '';
  };
  const abrir = async (id: number) => {
    setErro('');
    try {
      const r = await fetch(`/loja/campanhas/${id}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (!r.ok) throw new Error(String(r.status));
      setAberta((await r.json()) as typeof aberta);
    } catch {
      setErro('Não deu para abrir a lista. Tente de novo.');
    }
  };
  const naCampanha = async (c: ParaChamar) => {
    const e = await chamei(c, aberta!.campanha.id);
    if (!e) setAberta((a) => (a ? { ...a, clientes: a.clientes.map((x) => (x.id === c.id ? { ...x, chamada_em: new Date().toISOString() } : x)) } : a));
    return e;
  };

  return (
    <>
      <Head title="Clientes para chamar" />
      <PageHeader title="Clientes para chamar" subtitle="Quem chamar hoje, por quê, e a mensagem pronta. Nada é enviado sozinho: você manda uma a uma e marca." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card>
          <CardHeader><CardTitle className="text-base">Hoje</CardTitle></CardHeader>
          <CardContent>
            {hoje.clientes.length === 0
              ? <EmptyState icon="message-circle" title="Ninguém para chamar hoje" description="Aparecem aqui as que fazem aniversário, têm crédito, sumiram ou vestem o tamanho de uma peça que chegou." />
              : <ul className="divide-y divide-border">{hoje.clientes.map((c) => <Cliente key={c.id} c={c} onChamei={chamei} />)}</ul>}
            {hoje.sem_resposta > 0 && (
              <Inline gap={2} wrap className="pt-3 text-sm">
                <span>{hoje.sem_resposta === 1 ? '1 cliente ficou de fora porque ainda não disse' : `${hoje.sem_resposta} clientes ficaram de fora porque ainda não disseram`} se aceita mensagem.</span>
                <Button size="sm" variant="outline" onClick={() => router.get('/loja/campanhas', { sem_resposta: 1 }, { preserveScroll: true })}>Mostrar também</Button>
              </Inline>
            )}
            {semResposta && <p className="pt-3 text-sm text-muted-foreground">A lista inclui quem ainda não respondeu se aceita mensagem. Pergunte na primeira conversa e registre na ficha.</p>}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Campanhas</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={3} align="stretch">
              {campanhas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma campanha. Escolha quem quer chamar, escreva a mensagem e a lista sai pronta.</p>}
              {campanhas.length > 0 && (
                <ul className="divide-y divide-border">
                  {campanhas.map((c) => (
                    <li key={c.id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start"><span className="font-medium">{c.nome}</span><span className="text-xs text-muted-foreground">{c.chamadas === 0 ? 'Ninguém chamada ainda' : `${c.chamadas} já ${c.chamadas === 1 ? 'chamada' : 'chamadas'}`}</span></Stack>
                        <Inline gap={2}>
                          <Button size="sm" variant="outline" aria-label={`Ver a lista de ${c.nome}`} onClick={() => void abrir(c.id)}>Ver a lista</Button>
                          {podeCriar && <Button size="sm" variant="ghost" aria-label={`Excluir ${c.nome}`} onClick={() => void enviarJson(`/loja/campanhas/${c.id}/excluir`, {}).then((r) => (r.ok ? router.reload({ only: ['campanhas'] }) : setErro(primeiroErro(r.erros))))}>Excluir</Button>}
                        </Inline>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
              {podeCriar && <NovaCampanha opcoes={opcoes} onCriada={(id) => { router.reload({ only: ['campanhas'] }); void abrir(id); }} />}
            </Stack>
          </CardContent>
        </Card>
      </Stack>

      <Sheet open={aberta !== null} onOpenChange={(a) => { if (!a) setAberta(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-xl">
          <SheetHeader>
            <SheetTitle>{aberta?.campanha.nome}</SheetTitle>
            <SheetDescription>{aberta ? `${aberta.clientes.filter((c) => !c.chamada_em).length} para chamar${aberta.cortou ? ', mostrando as primeiras 200' : ''}.` : ''}</SheetDescription>
          </SheetHeader>
          {aberta && (
            <div className="px-4 pb-4">
              {aberta.clientes.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma cliente neste grupo agora.</p>
                : <ul className="divide-y divide-border">{aberta.clientes.map((c) => <Cliente key={c.id} c={c} onChamei={naCampanha} />)}</ul>}
            </div>
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

Campanhas.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
