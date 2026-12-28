// @memcofre
//   tela: /loja/qualidade
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: purchase.update · liga por empresa: chave `qualidade_no_recebimento` (RegrasDaLoja; o número é o % da amostra)
import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack, Text } from '@/Components/layout';
import { Conferir } from './_components/Conferir';
import type { LinhaParaOlhar } from './_components/resultado';

interface Compra { id: number; ref: string; fornecedor: string; loja: string; data: string; pecas: number; faltam: number; reprovadas: number }
export interface QualidadeProps { compras: Compra[]; aberta: (Compra & { linhas: LinhaParaOlhar[] }) | null; percentual: number }

const num = (v: number) => v.toLocaleString('pt-BR');
const dia = (iso: string) => iso.split('-').reverse().join('/');

export default function Qualidade({ compras, aberta, percentual }: QualidadeProps) {
  return (
    <>
      <Head title="Qualidade no recebimento" />
      <PageHeader title="Qualidade no recebimento" subtitle="Olhe uma amostra do que chegou. O que vier ruim sai do estoque e vira devolução ao fornecedor." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aberta ? <Conferir key={aberta.id} compra={aberta} percentual={percentual} />
          : compras.length === 0 ? <EmptyState icon="clipboard-check" title="Nenhuma compra para conferir" description="As compras recebidas nos últimos 120 dias aparecem aqui." />
            : (
              <ul className="divide-y divide-border rounded-lg border px-3">
                {compras.map((c) => (
                  <li key={c.id} className="py-3">
                    <Inline wrap justify="between" gap={3}>
                      <Stack gap={0} align="start">
                        <Inline gap={2} wrap><Text size="sm" weight="medium">{c.fornecedor} · {c.ref}</Text><Badge variant={c.faltam > 0 ? 'warning' : 'success'}>{c.faltam > 0 ? 'Falta conferir' : 'Conferida'}</Badge></Inline>
                        <Text size="xs" tone="muted">{dia(c.data)} em {c.loja} · {num(c.pecas)} peças{c.reprovadas > 0 ? `, ${num(c.reprovadas)} reprovadas` : ''}</Text>
                      </Stack>
                      <Button size="sm" variant="outline" aria-label={`${c.faltam > 0 ? 'Conferir' : 'Ver'} a compra ${c.ref}`} onClick={() => router.get('/loja/qualidade', { compra: c.id })}>{c.faltam > 0 ? 'Conferir' : 'Ver'}</Button>
                    </Inline>
                  </li>
                ))}
              </ul>
            )}
      </Stack>
    </>
  );
}

Qualidade.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
