// @memcofre
//   tela: /loja/minimo-maximo
//   casos: ./Index.casos.md (UC-VLOJ-175 a 178) · charter: ./Index.charter.md
//   permissao: purchase.create · requisição de compra: purchase_requisition.create
//   liga por empresa: chave `minimo_maximo` (RegrasDaLoja)
import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import SubNav from '@/Components/shared/SubNav';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Stack, Text } from '@/Components/layout';
import { CampoFiltro } from '../../Relatorios/_shared/CampoFiltro';
import { TransferenciasSugeridas } from '../_shared/TransferenciasSugeridas';
import type { TransferenciaSugerida } from '../_shared/transferencia';
import { ComprasSugeridas } from './_components/ComprasSugeridas';
import type { CompraSugerida } from './_components/compra';
import { Definir } from './_components/Definir';
import type { ProdutoDaLista } from './_components/Definir';
import type { GradeDoProduto } from './_components/celulas';

type Aba = 'repor' | 'definir';
interface Reposicao { transferencias: TransferenciaSugerida[]; compras: CompraSugerida[] }
interface Props {
  aba: Aba;
  /** `sobra`, `comprar` ou o id da loja que abastece as outras. */
  de: string;
  busca: string;
  agora: string;
  lojas: { id: number; nome: string }[];
  podeRequisitar: boolean;
  produtos: ProdutoDaLista[];
  grade: GradeDoProduto | null;
  reposicao?: Reposicao;
}

const DIAS = 30; // MinimoEMaximo::DIAS

export default function MinimoMaximoIndex({ aba, de, busca, agora, lojas, podeRequisitar, produtos, grade, reposicao }: Props) {
  const navegar = (m: { aba?: Aba; de?: string; busca?: string; produto?: number }) =>
    router.get('/loja/minimo-maximo', { aba, ...(aba === 'repor' ? { de } : { busca }), ...m }, { preserveState: true, preserveScroll: true, replace: true });

  return (
    <>
      <Head title="Mínimo e máximo por loja" />
      <div data-contract="cabecalho">
        <PageHeader title="Mínimo e máximo por loja" subtitle="Quanto cada loja deve ter de cada tamanho e cor, e o que falta repor" />
      </div>
      <Stack gap={4} className="px-6 pt-4 pb-7">
        <SubNav ariaLabel="Mínimo e máximo" value={aba} onChange={(v) => v !== aba && navegar({ aba: v as Aba })}
          items={[{ value: 'repor', label: 'Repor' }, { value: 'definir', label: 'Definir mínimo e máximo' }]} />
        {aba === 'definir' ? (
          <Definir produtos={produtos} grade={grade} lojas={lojas} busca={busca} abrir={navegar} />
        ) : (
          <>
            <CampoFiltro rotulo="Repor de" largura="w-64">
              <Select value={de} onValueChange={(v) => navegar({ de: v })}>
                <SelectTrigger aria-label="Repor de"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value="sobra">Loja com mais sobra</SafeSelectItem>
                  {lojas.map((l) => <SafeSelectItem key={l.id} value={String(l.id)}>{l.nome}</SafeSelectItem>)}
                  <SafeSelectItem value="comprar">Só comprar</SafeSelectItem>
                </SelectContent>
              </Select>
            </CampoFiltro>
            <Text size="sm" tone="muted">
              Regra: quando o saldo mais o que já vem está no mínimo ou abaixo, completa até o máximo. O que não dá para transferir vira compra.
              Sobra é o que passa do máximo da loja, ou, sem máximo, do que ela vendeu em {DIAS} dias.
            </Text>
            <DeferredComErro data="reposicao" fallback={<Skeleton className="h-64 w-full" />}>
              {reposicao && <Repor reposicao={reposicao} agora={agora} podeRequisitar={podeRequisitar} />}
            </DeferredComErro>
          </>
        )}
      </Stack>
    </>
  );
}

function Repor({ reposicao, agora, podeRequisitar }: { reposicao: Reposicao; agora: string; podeRequisitar: boolean }) {
  const recarregar = () => router.reload({ only: ['reposicao'] });
  const vazio = reposicao.transferencias.length === 0 && reposicao.compras.length === 0;
  return (
    <Stack gap={4}>
      {vazio && <Text size="sm">Nada para repor. Loja sem mínimo e máximo definidos não entra aqui.</Text>}
      <TransferenciasSugeridas transferencias={reposicao.transferencias} agora={agora} periodo={DIAS} observacao="Reposição pelo mínimo e máximo" aoGerar={recarregar} />
      <ComprasSugeridas compras={reposicao.compras} podeRequisitar={podeRequisitar} aoGerar={recarregar} />
    </Stack>
  );
}

MinimoMaximoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
