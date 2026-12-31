// Contagem que fecha o caixa: POST /cash-register/close-register, o mesmo da janela da clássica, com o caixa contado.
// A soma das cédulas e a diferença são só do que se digita aqui, em centavos inteiros; o esperado vem do servidor.
import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR, parseDecimalPtBR } from '@/Lib/numberPtBR';
import { CampoFiltro } from '../../_shared/CampoFiltro';
import { textoDaDiferenca } from './diferenca';

export type Contagem = {
  user_id: number;
  cash_register_id: number;
  /** Valores das cédulas e moedas das Configurações do PDV, como texto ("0.5"). */
  cedulas: string[];
  /** Só na empresa que confere cada forma. */
  formas: { chave: string; rotulo: string }[];
};
type Props = { contagem: Contagem; esperado: number; cartoes: number; cheques: number; dinheiro: (v: number) => string };

const inteiro = (texto: string) => Math.max(0, Number.parseInt(texto, 10) || 0);

export function ContagemDoCaixa({ contagem, esperado, cartoes, cheques, dinheiro }: Props) {
  const [quantas, setQuantas] = useState<Record<string, string>>({});
  const [contado, setContado] = useState('');
  const [comprovantes, setComprovantes] = useState({ cartoes: String(cartoes), cheques: String(cheques) });
  const [outras, setOutras] = useState<Record<string, string>>({});
  const [nota, setNota] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const centavosDe = (valor: string, n: string) => Math.round(Number(valor) * 100) * inteiro(n);
  const contar = (valor: string, n: string) => {
    const novas = { ...quantas, [valor]: n };
    setQuantas(novas);
    const soma = contagem.cedulas.reduce((s, v) => s + centavosDe(v, novas[v] ?? ''), 0);
    setContado(formatDecimalPtBR(soma / 100));
  };

  const valor = parseDecimalPtBR(contado);
  const temContado = contado.trim() !== '' && Number.isFinite(valor);
  const diferenca = temContado ? (Math.round(valor * 100) - Math.round(esperado * 100)) / 100 : null;

  const fechar = (e: FormEvent) => {
    e.preventDefault();
    if (enviando) return;
    if (!temContado) return setErro('Informe quanto há em dinheiro.');
    if (diferenca !== 0 && nota.trim() === '') return setErro('Há diferença: escreva a observação do fechamento.');
    setErro(null);
    setEnviando(true);
    const contadas = Object.fromEntries(Object.entries(quantas).filter(([, n]) => inteiro(n) > 0).map(([v, n]) => [v, inteiro(n)]));
    router.post('/cash-register/close-register', {
      user_id: contagem.user_id,
      cash_register_id: contagem.cash_register_id,
      // pt-BR com 2 casas ("1.234,56"): a forma que o num_uf do servidor lê sem ambiguidade.
      closing_amount: formatDecimalPtBR(Math.round(valor * 100) / 100),
      total_card_slips: inteiro(comprovantes.cartoes),
      total_cheques: inteiro(comprovantes.cheques),
      closing_note: nota,
      ...(Object.keys(contadas).length > 0 ? { denominations: contadas } : {}),
      ...(contagem.formas.length > 0 ? { contado: outras } : {}),
    }, { onFinish: () => setEnviando(false) });
  };

  return (
    <form onSubmit={fechar} data-contract="contagem" aria-label="Contagem do caixa" className="rounded-lg border bg-card p-4 print:hidden">
      <Stack gap={4}>
        {contagem.cedulas.length > 0 ? (
          <Stack gap={2}>
            <h2 className="text-[13px] font-semibold">Conte as cédulas e moedas</h2>
            <Grid cols={2} gap={null} className="gap-x-3 gap-y-2 sm:grid-cols-3 sm:gap-x-6 lg:grid-cols-4">
              {contagem.cedulas.map(v => (
                <Inline key={v} gap={2} align="center">
                  <label htmlFor={`fc-nota-${v}`} className="w-[4.5rem] shrink-0 text-right font-mono text-xs whitespace-nowrap tabular-nums">{dinheiro(Number(v))}</label>
                  {/* Largura no invólucro: `.cw-input { width: 100% }` vence o `w-*` no próprio controle. */}
                  <div className="min-w-0 max-w-28 flex-1"><Input id={`fc-nota-${v}`} type="number" min={0} step={1} inputMode="numeric" value={quantas[v] ?? ''} onChange={e => contar(v, e.target.value)} /></div>
                </Inline>
              ))}
            </Grid>
          </Stack>
        ) : null}

        <Inline wrap gap={null} align="end" className="gap-x-4 gap-y-3">
          <CampoFiltro rotulo="Contado em dinheiro" largura="w-44">
            <Input aria-label="Contado em dinheiro" inputMode="decimal" placeholder="0,00" value={contado} onChange={e => setContado(e.target.value)} />
          </CampoFiltro>
          <CampoFiltro rotulo="Comprovantes de cartão" largura="w-44">
            <Input aria-label="Comprovantes de cartão" type="number" min={0} value={comprovantes.cartoes} onChange={e => setComprovantes(c => ({ ...c, cartoes: e.target.value }))} />
          </CampoFiltro>
          <CampoFiltro rotulo="Cheques" largura="w-32">
            <Input aria-label="Cheques" type="number" min={0} value={comprovantes.cheques} onChange={e => setComprovantes(c => ({ ...c, cheques: e.target.value }))} />
          </CampoFiltro>
          {contagem.formas.map(f => (
            <CampoFiltro key={f.chave} rotulo={`Contado em ${f.rotulo}`} largura="w-44">
              <Input aria-label={`Contado em ${f.rotulo}`} inputMode="decimal" placeholder="0,00" value={outras[f.chave] ?? ''} onChange={e => setOutras(o => ({ ...o, [f.chave]: e.target.value }))} />
            </CampoFiltro>
          ))}
        </Inline>

        <p aria-live="polite" className="text-sm">
          Esperado em dinheiro: <b className="font-mono tabular-nums">{dinheiro(esperado)}</b>
          {diferenca !== null ? <> · Diferença: <b data-testid="fc-diferenca-contada">{textoDaDiferenca(diferenca, dinheiro)}</b></> : null}
        </p>

        <CampoFiltro rotulo={diferenca ? 'Observação (obrigatória: há diferença)' : 'Observação'} largura="w-full max-w-xl">
          <Textarea aria-label="Observação do fechamento" rows={2} value={nota} onChange={e => setNota(e.target.value)} />
        </CampoFiltro>

        {erro ? <p role="alert" className="text-sm font-medium text-destructive">{erro}</p> : null}
        <Inline><Button type="submit" size="sm" disabled={enviando}>{enviando ? 'Fechando…' : 'Fechar o caixa com esta contagem'}</Button></Inline>
        {contagem.cedulas.length === 0 ? (
          <p className="text-xs text-muted-foreground">Para contar por cédula, cadastre as cédulas e moedas em Configurações da empresa, na parte do PDV.</p>
        ) : null}
      </Stack>
    </form>
  );
}
