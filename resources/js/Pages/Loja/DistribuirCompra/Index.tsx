// @memcofre
//   tela: /loja/distribuir-compra
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: purchase.create · liga por empresa: chave `distribuir_compra` (RegrasDaLoja)
import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack, Text } from '@/Components/layout';
import { Dividir } from './_components/Dividir';
import type { CompraAberta } from './_components/divisao';

export interface DistribuirProps {
  compras: { id: number; ref: string; fornecedor: string; loja: string; data: string; pecas: number; divididas: number }[];
  aberta: CompraAberta | null; lojas: { id: number; nome: string }[];
}
const num = (v: number) => v.toLocaleString('pt-BR');
const dia = (iso: string) => iso.split('-').reverse().join('/');

export default function DistribuirCompra({ compras, aberta, lojas }: DistribuirProps) {
  return (
    <>
      <Head title="Dividir a compra" />
      <PageHeader title="Dividir a compra" subtitle="O que chegou vai para as lojas, por tamanho e cor, com as transferências geradas de uma vez." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {lojas.length < 2 ? <EmptyState icon="store" title="Só há uma loja" description="Para dividir a compra, a empresa precisa de mais de uma loja ativa que você possa usar." />
          : aberta ? <Dividir key={aberta.id} c={aberta} lojas={lojas} />
            : compras.length === 0 ? <EmptyState icon="truck" title="Nenhuma compra recebida" description="As compras recebidas nos últimos 120 dias aparecem aqui." />
              : (
                <ul className="divide-y divide-border rounded-lg border px-3">
                  {compras.map((c) => (
                    <li key={c.id} className="py-3">
                      <Inline wrap justify="between" gap={3}>
                        <Stack gap={0} align="start">
                          <Inline gap={2} wrap><Text size="sm" weight="medium">{c.fornecedor} · {c.ref}</Text>{c.divididas > 0 && <Badge variant={c.divididas >= c.pecas ? 'success' : 'info'}>{c.divididas >= c.pecas ? 'Dividida' : 'Dividida em parte'}</Badge>}</Inline>
                          <Text size="xs" tone="muted">{dia(c.data)} em {c.loja} · {num(c.pecas)} peças{c.divididas > 0 ? `, ${num(c.divididas)} já mandadas` : ''}</Text>
                        </Stack>
                        <Button size="sm" variant="outline" aria-label={`Dividir a compra ${c.ref}`} onClick={() => router.get('/loja/distribuir-compra', { compra: c.id })}>Dividir</Button>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
      </Stack>
    </>
  );
}

DistribuirCompra.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
