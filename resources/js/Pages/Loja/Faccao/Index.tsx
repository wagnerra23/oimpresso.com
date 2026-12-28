// Loja/Faccao — Confecção e facção (/loja/faccao). Chave `faccao` (UC-VLOJ-572 a 576).
// Ordem com a grade inteira, tecido que fica com a facção, retorno em partes e a mão de obra a pagar.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { dia, qtd } from '../_shared/texto';
import NovaOrdem from './_components/NovaOrdem';
import OrdemAberta from './_components/OrdemAberta';
import type { Fichas, OrdemDetalhe } from './_components/ordem';

interface Ordem { id: number; peca: string; faccao: string; situacao: string; prazo: string | null; atrasada: boolean; pedidas: number; voltou: number; perdidas: number }
export interface FaccaoProps { ordens: Ordem[]; aberta: OrdemDetalhe | null; lojas: Record<string, string>; situacoes: Record<string, string>; faccoes: { id: number; nome: string }[]; fichas?: Fichas }

export default function Faccao({ ordens, aberta, lojas, situacoes, faccoes, fichas = { noPlano: true, url: null } }: FaccaoProps) {
  const [nova, setNova] = useState(false);
  const ver = (id?: number) => router.get('/loja/faccao', id ? { ver: id } : {}, { preserveScroll: true, preserveState: true });
  const dela = aberta && ordens.find((o) => o.id === aberta.id);

  return (
    <>
      <Head title="Confecção e facção" />
      <PageHeader title="Confecção e facção" subtitle="O que está sendo costurado, com quem, e quanto já voltou." actions={<Button onClick={() => setNova(true)}>Nova ordem</Button>} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {!fichas.noPlano && (
          <Alert><AlertDescription>
            A ficha técnica, que diz quanto tecido vai em cada peça, fica no módulo Fabricação, que não está no plano da empresa. Sem ela, você pede a costura,
            recebe as peças e paga a mão de obra por aqui, e o tecido não sai do estoque.
          </AlertDescription></Alert>
        )}
        <Card><CardContent className="py-2">
          {ordens.length === 0 ? <EmptyState icon="scissors" title="Nenhuma ordem ainda" description="Crie a ordem com todos os tamanhos e mande o tecido para a facção." /> : (
            <ul className="divide-y divide-border">
              {ordens.map((o) => (
                <li key={o.id}>
                  <button type="button" className="w-full py-3 text-left hover:bg-muted" onClick={() => ver(o.id)}>
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <Inline gap={2} wrap><strong>{o.peca}</strong><Badge variant={o.atrasada ? 'warning' : 'neutral'}>{o.atrasada ? 'Atrasada' : situacoes[o.situacao]}</Badge></Inline>
                        <span className="text-xs text-muted-foreground">Ordem {o.id}, {o.faccao}{o.prazo ? `, volta até ${dia(o.prazo)}` : ''}</span>
                      </Stack>
                      <span className="text-sm">{qtd(o.voltou)} de {qtd(o.pedidas)} voltaram{o.perdidas > 0 ? `, ${qtd(o.perdidas)} perdidas` : ''}</span>
                    </Inline>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </CardContent></Card>
      </Stack>
      {nova && <NovaOrdem lojas={lojas} faccoes={faccoes} fichas={fichas} onFechar={() => setNova(false)} onFeita={(id) => { setNova(false); ver(id); }} />}
      {aberta && <OrdemAberta key={`${aberta.id}-${aberta.situacao}-${aberta.retornos.length}`} ordem={aberta} titulo={dela ? dela.peca : `Ordem ${aberta.id}`} faccao={dela ? dela.faccao : ''} situacoes={situacoes} onFechar={() => ver()} onMudou={() => router.reload()} />}
    </>
  );
}

Faccao.layout = (page: ReactNode) => <AppShellV2 title="Confecção e facção" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Confecção e facção' }]}>{page}</AppShellV2>;
