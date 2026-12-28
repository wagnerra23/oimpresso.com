// Loja/Ia — Ajuda da IA (/loja/ia). Uma aba por função ligada na empresa (UC-VLOJ-455 a 459). A IA só sugere:
// quem grava ou manda é a pessoa, e o servidor confere o limite de IA da empresa em cada pedido.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Card, CardContent } from '@/Components/ui/card';
import SubNav from '@/Components/shared/SubNav';
import { Stack } from '@/Components/layout';
import CompraPelaFoto from './_components/CompraPelaFoto';
import RespostaParaCliente from './_components/RespostaParaCliente';
import TextoDaPeca from './_components/TextoDaPeca';

type Aba = 'texto' | 'compra' | 'resposta';
export interface IaProps { abas: Aba[]; podeSalvarDescricao: boolean; lojas: Record<string, string>; fornecedores: { id: number; nome: string }[] }

const NOMES: Record<Aba, string> = { texto: 'Descrição e legenda', compra: 'Compra pela foto', resposta: 'Resposta para a cliente' };

export default function Ia({ abas, podeSalvarDescricao, lojas, fornecedores }: IaProps) {
  const [aba, setAba] = useState<Aba>(abas[0]!);
  return (
    <>
      <Head title="Ajuda da IA" />
      <PageHeader title="Ajuda da IA" subtitle="A IA adianta o texto e a digitação. Você confere antes de gravar ou mandar." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {abas.length > 1 && <SubNav ariaLabel="Ajuda da IA" value={aba} onChange={(v) => setAba(v as Aba)} items={abas.map((a) => ({ value: a, label: NOMES[a] }))} />}
        <Card>
          <CardContent className="pt-6">
            {aba === 'texto' && <TextoDaPeca podeSalvar={podeSalvarDescricao} />}
            {aba === 'compra' && <CompraPelaFoto lojas={lojas} fornecedores={fornecedores} />}
            {aba === 'resposta' && <RespostaParaCliente />}
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

Ia.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
