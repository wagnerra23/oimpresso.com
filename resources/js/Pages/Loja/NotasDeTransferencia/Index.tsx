// Loja/NotasDeTransferencia — Notas de transferência entre CNPJs (/loja/notas-de-transferencia), UC-VLOJ-660 a 667.
// Chave `transferencia_com_nota`. Só rascunho: quem transmite é a pessoa, no Fiscal.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { Dia } from '../_shared/Filtros';
import NotaDaOperacao from '../_shared/NotaDaOperacao';
import { podePreparar as daParaPreparar, type Nota } from '../_shared/nota';
import { dia, primeiroErro } from '../_shared/texto';

export interface Transferencia { id: number; ref: string; data: string; chegou: boolean; origem: string; cnpj_origem: string; destino: string; cnpj_destino: string; nota: Nota | null }
export interface NotasDeTransferenciaProps { filtros: { de: string; ate: string }; transferencias: Transferencia[]; podePreparar: boolean; verCusto: boolean; abrirFiscal: boolean; semCnpj?: boolean }

export default function NotasDeTransferencia({ filtros, transferencias, podePreparar, verCusto, abrirFiscal, semCnpj = false }: NotasDeTransferenciaProps) {
  const [erro, setErro] = useState('');
  const [ocupada, setOcupada] = useState<number | null>(null);
  const navegar = (m: Partial<typeof filtros>) => router.get('/loja/notas-de-transferencia', { ...filtros, ...m }, { preserveScroll: true, preserveState: true });

  async function preparar(id: number) {
    setOcupada(id); setErro('');
    const r = await enviarJson(`/loja/notas-de-transferencia/${id}`, {});
    setOcupada(null);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    router.reload({ only: ['transferencias'] });
  }

  return (
    <>
      <Head title="Notas de transferência" />
      <PageHeader title="Notas de transferência" subtitle="Peças que foram de uma loja para outra de CNPJ diferente. A nota fica em rascunho até você transmitir no Fiscal."
        actions={abrirFiscal ? <Button asChild variant="outline"><Link href="/fiscal/rascunhos">Notas a transmitir</Link></Button> : undefined} />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Inline gap={3} align="end" wrap><Dia rotulo="De" valor={filtros.de} max={filtros.ate} mudar={(de) => navegar({ de })} /><Dia rotulo="Até" valor={filtros.ate} mudar={(ate) => navegar({ ate })} /></Inline>
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {transferencias.length === 0
          ? <EmptyState icon="truck" title="Nenhuma transferência entre CNPJs" description={semCnpj ? 'Nenhuma loja tem CNPJ no cadastro. Preencha o CNPJ de cada loja para o sistema saber quando a nota é preciso.' : 'Entre lojas do mesmo CNPJ não há nota. O CNPJ de cada loja fica no cadastro dela.'} />
          : (
            <ul className="divide-y divide-border rounded-lg border">
              {transferencias.map((t) => (
                <li key={t.id} className="p-4">
                  <Inline gap={3} justify="between" align="start" wrap>
                    <Stack gap={2} align="start" className="min-w-0 flex-1">
                      <Stack gap={0} align="start">
                        <Inline gap={2} align="center" wrap><span className="font-medium">{t.ref}</span><Badge variant={t.chegou ? 'success' : 'neutral'}>{t.chegou ? 'Chegou' : 'A caminho'}</Badge></Inline>
                        <span className="text-xs text-muted-foreground">{dia(t.data)}, de {t.origem} ({t.cnpj_origem}) para {t.destino} ({t.cnpj_destino})</span>
                      </Stack>
                      <NotaDaOperacao nota={t.nota} verValor={verCusto} />
                    </Stack>
                    {podePreparar && daParaPreparar(t.nota) && (
                      <Button size="sm" variant="outline" disabled={ocupada !== null} aria-label={`Preparar a nota de ${t.ref}`} onClick={() => void preparar(t.id)}>{ocupada === t.id ? 'Preparando…' : 'Preparar nota'}</Button>
                    )}
                  </Inline>
                </li>
              ))}
            </ul>
          )}
      </Stack>
    </>
  );
}

NotasDeTransferencia.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
