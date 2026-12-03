// Modo "pago pelo edital" (E1-08 · ADR 0478): a associação coloca o plano de tecnologia no plano de
// trabalho do projeto como rubrica. A tela só escolhe plano e duração; o valor vem do servidor, da
// tabela de preços aprovada × associados ativos — nunca é digitado. Prévia e inclusão fazem a mesma conta.
import { router } from '@inertiajs/react';
import { FileDown, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';
import { moedaBr } from './rotulos';

interface Orcamento { plano: string; rotulo: string; ativos: number; meses: number; mensal: number; total: number; fonte: string }

const PLANOS = [{ value: 'associacao', label: 'Associação' }, { value: 'premium', label: 'Premium' }];
const MESES = [6, 12, 18, 24, 36].map((m) => ({ value: String(m), label: String(m) }));

export default function RubricaTecnologia({ projetoId, podeEditar }: { projetoId: number; podeEditar: boolean }) {
  const [plano, setPlano] = useState('premium');
  const [meses, setMeses] = useState('12');
  const [orc, setOrc] = useState<Orcamento | null>(null);
  const [atual, setAtual] = useState<{ descricao: string; valor: number } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const base = `/captacao/projetos/${projetoId}`;

  useEffect(() => {
    // UC-CAPTG-13: a prévia é de quem edita (o servidor responde 403 aos outros).
    if (!podeEditar) return undefined;
    let vivo = true;
    setErro(null);
    void fetch(`${base}/rubrica-tecnologia?plano=${plano}&meses=${meses}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(async (r) => {
        const j = (await r.json()) as { orcamento?: Orcamento; atual?: { descricao: string; valor: number } | null; errors?: Record<string, string[]> };
        if (!vivo) return;
        setAtual(j.atual ?? null);
        if (r.ok && j.orcamento) setOrc(j.orcamento);
        else { setOrc(null); setErro(Object.values(j.errors ?? {})[0]?.[0] ?? 'Não deu para orçar agora.'); }
      })
      .catch(() => vivo && setErro('Não deu para orçar agora. Confira a internet.'));
    return () => { vivo = false; };
  }, [base, plano, meses, podeEditar]);

  return (
    <Card className="p-4" data-contract="rubrica-tecnologia">
      <Stack gap={3}>
        <Stack gap={1}>
          <Text weight="semibold">Tecnologia paga pelo edital</Text>
          <Text size="sm" tone="muted">Coloque o plano VivaFibro como rubrica de tecnologia do plano de trabalho. O valor sai da tabela aprovada.</Text>
        </Stack>
        {!podeEditar && <Text size="sm" tone="muted">A prévia do valor e a inclusão são de quem edita o projeto.</Text>}
        {podeEditar && <Inline gap={3} wrap align="center">
          <Segmented aria-label="Plano" value={plano} onValueChange={setPlano} options={PLANOS} />
          <Inline gap={2} align="center">
            <Segmented aria-label="Duração em meses" value={meses} onValueChange={setMeses} options={MESES} />
            <Text size="sm" tone="muted">meses</Text>
          </Inline>
        </Inline>}
        {orc && (
          <Stack gap={1} className="rounded-md border border-border bg-muted p-3">
            <Text size="sm">Plano {orc.rotulo} · {orc.meses} meses · {orc.ativos} associados ativos hoje</Text>
            <Text weight="semibold" className="font-mono tabular-nums">{moedaBr(orc.total)} <span className="font-sans text-sm font-normal text-muted-foreground">({moedaBr(orc.mensal)} por mês)</span></Text>
            <Text size="xs" tone="muted">{orc.fonte}</Text>
          </Stack>
        )}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {atual && (
          <Stack gap={1} className="rounded-md border border-success/30 bg-success-soft p-3" data-contract="rubrica-no-plano">
            <Text size="sm" weight="semibold">Já está no plano de trabalho</Text>
            <Text size="sm">{atual.descricao} · <span className="font-mono tabular-nums">{moedaBr(atual.valor)}</span></Text>
            <Text size="xs" tone="muted">Tabela aprovada · valor não digitado. Para orçar outra, tire a atual do plano de trabalho.</Text>
          </Stack>
        )}
        <Inline gap={2} wrap>
          {podeEditar && !atual && (
            <Button disabled={!orc} onClick={() => router.post(`${base}/rubrica-tecnologia`, { plano, meses: Number(meses) }, { preserveScroll: true })}>
              <Plus className="size-4" aria-hidden="true" /> Incluir no plano de trabalho
            </Button>
          )}
          <Button variant="outline" asChild><a href={`${base}/proposta-tecnologia.pdf`}><FileDown className="size-4" aria-hidden="true" /> Proposta em PDF</a></Button>
        </Inline>
      </Stack>
    </Card>
  );
}
