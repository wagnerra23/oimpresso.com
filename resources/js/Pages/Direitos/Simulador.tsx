// @memcofre
//   tela: /meus-direitos/simulador
//   module: Direitos
//   stories: US-DIREITOS-005 (UC-DRS-01..02)
//   permissao: direitos.access + pacotes direitos_module e linhacuidado_module
//
// Simulador da aposentadoria da pessoa com deficiência (LC 142/2013 · ADR 0461). Conta SÓ TEMPO de
// contribuição, a partir dos períodos do CNIS, nos três graus (o grau é definido pela perícia) e no caminho
// por idade. Nunca mostra valor de benefício. A conta é do servidor (SimuladorLc142) e nada é guardado.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

interface Props {
  requisitos: Record<'M' | 'F', Record<'grave' | 'moderada' | 'leve', number>>;
  idade_minima: Record<'M' | 'F', number>;
  aviso: string;
}

interface Periodo { meses: string; deficiencia: boolean }

interface ResultadoGrau { grau: string; requisito_meses: number; apurado_meses: number; convertido_meses: number; falta_meses: number; atingido: boolean }

interface Resultado {
  meses_com_deficiencia: number;
  meses_sem_deficiencia: number;
  graus: ResultadoGrau[];
  idade: { idade_minima: number; idade_informada: number | null; requisito_meses: number; meses_com_deficiencia: number; falta_meses: number; falta_anos_idade: number | null; atingido: boolean | null };
  aviso: string;
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const GRAU: Record<string, string> = { grave: 'Deficiência grave', moderada: 'Deficiência moderada', leve: 'Deficiência leve' };

/** 75 meses → "6 anos e 3 meses". */
function anosMeses(m: number): string {
  const a = Math.floor(m / 12);
  const r = m % 12;
  const pa = a === 1 ? '1 ano' : `${a} anos`;
  const pm = r === 1 ? '1 mês' : `${r} meses`;
  if (a === 0) return pm;
  return r === 0 ? pa : `${pa} e ${pm}`;
}

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

export default function Simulador({ requisitos, idade_minima, aviso }: Props) {
  const [sexo, setSexo] = useState<'M' | 'F'>('F');
  const [idade, setIdade] = useState('');
  const [periodos, setPeriodos] = useState<Periodo[]>([{ meses: '', deficiencia: true }]);
  const [resultado, setResultado] = useState<Resultado | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [calculando, setCalculando] = useState(false);

  const muda = (i: number, p: Partial<Periodo>) => setPeriodos((ps) => ps.map((x, j) => (j === i ? { ...x, ...p } : x)));

  const calcular = async (e: FormEvent) => {
    e.preventDefault();
    setCalculando(true);
    setErro(null);
    try {
      const res = await fetch('/meus-direitos/simulador', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({
          sexo,
          idade: idade === '' ? null : Number(idade),
          periodos: periodos.filter((p) => p.meses !== '').map((p) => ({ meses: Number(p.meses), deficiencia: p.deficiencia })),
        }),
      });
      const json = await res.json();
      if (!res.ok) {
        setResultado(null);
        setErro(typeof json?.message === 'string' ? json.message : 'Confira os dados informados.');
        return;
      }
      setResultado(json as Resultado);
    } catch {
      setErro('Não foi possível calcular agora. Tente de novo.');
    } finally {
      setCalculando(false);
    }
  };

  return (
    <div data-screen-label="Simulador LC 142">
      <div data-contract="cabecalho">
        <PageHeader
          title="Simulador da aposentadoria da pessoa com deficiência"
          subtitle="LC 142/2013 · conta de tempo de contribuição, não de valor"
          actions={<Button asChild variant="ghost"><Link href="/meus-direitos"><ArrowLeft className="size-4" aria-hidden /> Dossiês</Link></Button>}
        />
      </div>
      <Stack gap={4} className="p-4">
        <p role="note" className="rounded-md border border-border bg-muted p-3 text-sm text-muted-foreground">
          Mostra os três graus porque quem define o grau é a avaliação do INSS. O valor do benefício não é calculado aqui. {aviso}
        </p>
        <Grid min="lg" gap={4}>
          <form onSubmit={calcular} className={CARTAO} data-contract="entrada">
            <Stack gap={4}>
              <Grid fit="sm" gap={4}>
                <Stack gap={1}>
                  <Label htmlFor="sim-sexo">Sexo (a LC 142 tem tempos diferentes)</Label>
                  <Select value={sexo} onValueChange={(v) => setSexo(v as 'M' | 'F')}>
                    <SelectTrigger id="sim-sexo"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="F">Mulher</SelectItem>
                      <SelectItem value="M">Homem</SelectItem>
                    </SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="sim-idade">Idade (opcional, para o caminho por idade)</Label>
                  <Input id="sim-idade" type="number" min={0} max={120} inputMode="numeric" value={idade} onChange={(e) => setIdade(e.target.value)} />
                </Stack>
              </Grid>
              <Stack gap={2}>
                <h2 className={ROTULO}>Períodos do CNIS</h2>
                <p className="text-xs text-muted-foreground">Um período por vínculo ou faixa, em meses. Marque se, naquele período, a deficiência já existia.</p>
                {periodos.map((p, i) => (
                  <Inline key={i} gap={2} align="center">
                    <Input aria-label={`Meses do período ${i + 1}`} type="number" min={0} max={600} inputMode="numeric" placeholder="Meses" className="w-28" value={p.meses} onChange={(e) => muda(i, { meses: e.target.value })} />
                    <Checkbox id={`sim-def-${i}`} checked={p.deficiencia} onCheckedChange={(v) => muda(i, { deficiencia: v === true })} />
                    <Label htmlFor={`sim-def-${i}`} className="text-sm">com deficiência</Label>
                    <Button type="button" size="icon" variant="ghost" aria-label={`Remover período ${i + 1}`} onClick={() => setPeriodos((ps) => ps.filter((_, j) => j !== i))} disabled={periodos.length === 1}>
                      <Trash2 className="size-4" aria-hidden />
                    </Button>
                  </Inline>
                ))}
                <Button type="button" variant="outline" size="sm" className="self-start" onClick={() => setPeriodos((ps) => [...ps, { meses: '', deficiencia: false }])}>
                  <Plus className="size-4" aria-hidden /> Período
                </Button>
              </Stack>
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
              <Inline justify="end"><Button type="submit" disabled={calculando}>Calcular tempo</Button></Inline>
              <p className="text-xs text-muted-foreground">
                Requisitos: mulher {requisitos.F.grave}, {requisitos.F.moderada} e {requisitos.F.leve} anos; homem {requisitos.M.grave}, {requisitos.M.moderada} e {requisitos.M.leve} anos
                (grave, moderada, leve). Por idade: {idade_minima.F} anos mulher e {idade_minima.M} homem, com 15 anos de contribuição com deficiência.
              </p>
            </Stack>
          </form>
          <section className={CARTAO} aria-live="polite" data-contract="resultado">
            <h2 className={ROTULO}>Resultado</h2>
            {resultado === null ? (
              <p className="mt-2 text-sm text-muted-foreground">Informe os períodos e calcule.</p>
            ) : (
              <Stack gap={3} className="mt-2">
                <p className="text-sm">Com deficiência: <span className="font-mono tabular-nums">{anosMeses(resultado.meses_com_deficiencia)}</span> · sem deficiência: <span className="font-mono tabular-nums">{anosMeses(resultado.meses_sem_deficiencia)}</span></p>
                <ul className="divide-y divide-border">
                  {resultado.graus.map((g) => (
                    <li key={g.grau} className="py-2 text-sm">
                      <Inline gap={2} align="center" justify="between">
                        <span className="font-medium">{GRAU[g.grau] ?? g.grau}</span>
                        <Badge variant={g.atingido ? 'success' : 'warning'}>{g.atingido ? 'Tempo atingido' : `Faltam ${anosMeses(g.falta_meses)}`}</Badge>
                      </Inline>
                      <span className="text-xs text-muted-foreground">
                        Exige {anosMeses(g.requisito_meses)} · apurado {anosMeses(g.apurado_meses)}{g.convertido_meses > 0 ? ` (dos quais ${anosMeses(g.convertido_meses)} convertidos do período sem deficiência)` : ''}
                      </span>
                    </li>
                  ))}
                  <li className="py-2 text-sm">
                    <Inline gap={2} align="center" justify="between">
                      <span className="font-medium">Por idade ({resultado.idade.idade_minima} anos)</span>
                      <Badge variant={resultado.idade.atingido ? 'success' : resultado.idade.atingido === null ? 'neutral' : 'warning'}>
                        {resultado.idade.atingido ? 'Requisitos atingidos' : resultado.idade.atingido === null ? 'Informe a idade' : 'Ainda não'}
                      </Badge>
                    </Inline>
                    <span className="text-xs text-muted-foreground">
                      Contribuição com deficiência: faltam {anosMeses(resultado.idade.falta_meses)}
                      {resultado.idade.falta_anos_idade !== null ? ` · idade: faltam ${resultado.idade.falta_anos_idade} anos` : ''}. Período sem deficiência não conta aqui.
                    </span>
                  </li>
                </ul>
                <p className="text-xs text-muted-foreground">{resultado.aviso}</p>
              </Stack>
            )}
          </section>
        </Grid>
      </Stack>
    </div>
  );
}

Simulador.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
