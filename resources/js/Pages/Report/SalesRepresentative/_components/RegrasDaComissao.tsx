// Como a empresa conta a comissão. As regras nascem desligadas; ao mudar uma chave, a tela mostra
// quanto a comissão do vendedor escolhido mudaria no período, antes de salvar.
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Inline, Stack } from '@/Components/layout';

export type Regras = { sem_desconto: boolean; divide: boolean; meta_sem_devolucao: boolean; meta_ultimo_dia: boolean };

const TEXTOS: Record<keyof Regras, { rotulo: string; ajuda: string }> = {
  sem_desconto: { rotulo: 'Tirar o desconto geral da venda', ajuda: 'A comissão passa a ser sobre o que sobrou depois do desconto dado no fim da venda.' },
  divide: { rotulo: 'Pagar a comissão dividida para cada pessoa', ajuda: 'Nas vendas com divisão, cada um recebe a parte dele. Desligado, tudo conta para o vendedor da venda.' },
  meta_sem_devolucao: { rotulo: 'Tirar a devolução da meta de venda', ajuda: 'O que o cliente devolveu deixa de contar para a faixa da meta, na folha.' },
  meta_ultimo_dia: { rotulo: 'Contar o último dia inteiro na meta', ajuda: 'A venda feita durante o último dia do mês entra na meta da folha. Desligado, ela fica de fora.' },
};
const CHAVES = Object.keys(TEXTOS) as (keyof Regras)[];

export function RegrasDaComissao({ regras, podeMudar, comissaoAtual, dinheiro, simular }: {
  regras: Regras;
  podeMudar: boolean;
  comissaoAtual: number | null;
  dinheiro: (v: number | null | undefined) => string;
  /** null = nenhum vendedor escolhido, então não há o que comparar. */
  simular: ((ligadas: string) => Promise<number>) | null;
}) {
  const [dados, setDados] = useState<Regras>(regras);
  const [depois, setDepois] = useState<number | null>(null);
  const [salvando, setSalvando] = useState(false);
  const mudou = CHAVES.some((k) => dados[k] !== regras[k]);
  const ligadas = CHAVES.filter((k) => dados[k]).join(',') || 'nenhuma';

  useEffect(() => { setDados(regras); }, [regras]);
  useEffect(() => {
    let vivo = true;
    setDepois(null);
    if (mudou && simular) simular(ligadas).then((v) => vivo && setDepois(v)).catch(() => undefined);
    return () => { vivo = false; };
    // `simular` muda a cada render; o que decide é a escolha e a comissão mostrada.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ligadas, mudou, comissaoAtual]);

  const salvar = () => {
    setSalvando(true);
    router.post('/reports/sales-representative-regras', dados, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => toast.success('Regras da comissão salvas. Valem do próximo cálculo em diante.'),
      onError: () => toast.error('Não foi possível salvar as regras.'),
      onFinish: () => setSalvando(false),
    });
  };

  return (
    <Stack gap={3} className="rounded-lg border bg-card px-4 py-3 print:hidden" data-contract="regras-da-comissao">
      <span className="text-sm font-medium">Como a comissão é contada</span>
      {CHAVES.map((k) => (
        <Inline key={k} align="start" gap={3}>
          <Switch id={`regra-${k}`} checked={dados[k]} disabled={!podeMudar} onCheckedChange={(v) => setDados({ ...dados, [k]: v })} aria-describedby={`regra-${k}-ajuda`} />
          <Stack gap={0}>
            <Label htmlFor={`regra-${k}`} className="cursor-pointer text-sm">{TEXTOS[k].rotulo}</Label>
            <p id={`regra-${k}-ajuda`} className="text-xs text-muted-foreground">{TEXTOS[k].ajuda}</p>
          </Stack>
        </Inline>
      ))}
      {podeMudar && mudou && (
        <Inline gap={3} wrap align="center">
          <p role="status" className="text-sm" data-testid="sr-simulacao">
            {simular === null
              ? 'Escolha um vendedor no filtro para ver a diferença.'
              : depois === null || comissaoAtual === null
                ? 'Calculando a diferença…'
                : <>Neste período: {dinheiro(comissaoAtual)} → <strong>{dinheiro(depois)}</strong></>}
          </p>
          <Button type="button" size="sm" onClick={salvar} disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar regras'}</Button>
          <Button type="button" size="sm" variant="ghost" onClick={() => setDados(regras)} disabled={salvando}>Cancelar</Button>
        </Inline>
      )}
    </Stack>
  );
}
