// Loja/PrecoPorQuantidade — faixas do preço por quantidade (/loja/preco-por-quantidade), UC-VLOJ-503. Chave `pedido_por_grade`.
// Valem no pedido digitado pela grade da Nova venda, contando as peças do mesmo modelo.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { brl, primeiroErro, qtd } from '../_shared/texto';

interface Faixa { minimo: number; pct: number }

export default function PrecoPorQuantidade({ faixas }: { faixas: Faixa[] }) {
  const [lista, setLista] = useState(faixas);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const muda = (i: number, m: Partial<Faixa>) => { setAviso(null); setLista(lista.map((f, j) => (j === i ? { ...f, ...m } : f))); };
  const nova = () => { const u = lista.at(-1); setLista([...lista, u ? { minimo: u.minimo * 2, pct: Math.min(90, u.pct + 5) } : { minimo: 12, pct: 10 }]); };
  async function salvar() {
    setOcupado(true); setAviso(null);
    const r = await enviarJson('/loja/preco-por-quantidade', { faixas: lista });
    setOcupado(false);
    setAviso(r.ok ? { erro: false, texto: 'Faixas gravadas. Valem nas próximas vendas.' } : { erro: true, texto: primeiroErro(r.erros) });
    if (r.ok) router.reload({ only: ['faixas'] });
  }

  return (
    <>
      <Head title="Preço por quantidade" />
      <PageHeader title="Preço por quantidade" subtitle="Quanto o preço cai no pedido digitado pela grade da Nova venda, conforme as peças do mesmo modelo, somando cores e tamanhos." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card>
          <CardContent className="py-4">
            <Stack gap={3} align="stretch">
              {lista.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma faixa. O pedido pela grade usa o preço da tabela da venda.</p>}
              {lista.map((f, i) => (
                <Inline key={i} gap={2} wrap className="text-sm" data-contract="faixa-de-preco">
                  <span>A partir de</span>
                  <NumericInputPtBR aria-label={`Peças da faixa ${i + 1}`} className="w-24!" precision={0} value={f.minimo} onChange={(n) => muda(i, { minimo: n })} />
                  <span>peças,</span>
                  <NumericInputPtBR aria-label={`Desconto da faixa ${i + 1}, em %`} className="w-24!" precision={2} value={f.pct} onChange={(n) => muda(i, { pct: n })} />
                  <span>% a menos</span>
                  <span className="text-muted-foreground">(peça de {brl(100)} sai por {brl(Math.round((100 - f.pct) * 100) / 100)})</span>
                  <Button size="sm" variant="ghost" aria-label={`Tirar a faixa de ${qtd(f.minimo)} peças`} onClick={() => { setAviso(null); setLista(lista.filter((_, j) => j !== i)); }}>Tirar</Button>
                </Inline>
              ))}
              <Inline gap={2}>
                <Button variant="outline" size="sm" disabled={lista.length >= 10} onClick={nova}>Nova faixa</Button>
                <Button size="sm" disabled={ocupado} onClick={() => void salvar()}>Gravar</Button>
              </Inline>
              {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-sm ${aviso.erro ? 'text-destructive' : ''}`}>{aviso.texto}</p>}
            </Stack>
          </CardContent>
        </Card>
        <p className="text-sm text-muted-foreground">Parte da tabela da venda (a do cliente de atacado, se ele tiver). Peça em promoção fica com o preço que for menor: os dois descontos não se somam.</p>
      </Stack>
    </>
  );
}

PrecoPorQuantidade.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
