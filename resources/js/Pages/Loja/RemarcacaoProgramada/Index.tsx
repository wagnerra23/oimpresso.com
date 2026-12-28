// Loja/RemarcacaoProgramada — Remarcação programada (/loja/remarcacao-programada), UC-VLOJ-470 a 473. Chave `remarcacao_programada`.
// A loja define as faixas, a tela sugere, a pessoa escolhe e aprova. Preço e lote são do servidor (Modules/Vestuario › Remarcacao).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import Tabela from '../_shared/Tabela';
import { brl, dia as diaBr, primeiroErro, qtd } from '../_shared/texto';

interface Faixa { dias: number; giro_ate: number; desconto: number }
export interface Sugerida { product_id: number; peca: string; dias: number; vendido: number; saldo: number; giro: number; desconto: number; preco_agora: number; preco_novo: number; ja_agendada: boolean }
interface Agendada { id: number; nome: string; dia: string; status: 'aprovada' | 'aplicada' | 'cancelada' | 'recusada'; pecas: number; puladas: number; motivo: string | null; quem: string }
export interface RemarcacaoProgramadaProps { faixas: Faixa[]; agenda: Agendada[]; hoje: string; sugestoes?: Sugerida[] }

const SITUACAO = { aprovada: 'Agendada', aplicada: 'Feita', cancelada: 'Cancelada', recusada: 'Não rodou' } as const;

function Faixas({ faixas }: { faixas: Faixa[] }) {
  const [lista, setLista] = useState<Faixa[]>(faixas);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);
  const mudar = (i: number, m: Partial<Faixa>) => setLista(lista.map((f, j) => (j === i ? { ...f, ...m } : f)));
  async function salvar() {
    const r = await enviarJson('/loja/remarcacao-programada/faixas', { faixas: lista });
    setAviso(r.ok ? { erro: false, texto: 'Faixas gravadas.' } : { erro: true, texto: primeiroErro(r.erros) });
    if (r.ok) router.reload({ only: ['faixas', 'sugestoes'] });
  }
  const campo = (i: number, rotulo: string, chave: keyof Faixa, sufixo: string, largura = 'w-20') => (
    <Inline gap={1}><NumericInputPtBR aria-label={`${rotulo} da faixa ${i + 1}`} className={largura} precision={0} value={lista[i]![chave]} onChange={(v) => mudar(i, { [chave]: v })} /><span className="text-sm">{sufixo}</span></Inline>
  );
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Suas faixas</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3} align="stretch">
          {lista.length === 0 && <p className="text-sm text-muted-foreground">Sem faixa, nada é sugerido. Diga há quantos dias a peça está na loja, quanto vendeu do que tinha e o desconto que você daria.</p>}
          {lista.map((_, i) => (
            <Inline key={i} gap={3} wrap data-contract="faixa">
              <span className="text-sm">Há</span>{campo(i, 'Dias', 'dias', 'dias ou mais e vendeu até')}{campo(i, 'Giro', 'giro_ate', '%: desconto de')}{campo(i, 'Desconto', 'desconto', '%')}
              <Button type="button" size="sm" variant="ghost" aria-label={`Tirar a faixa ${i + 1}`} onClick={() => setLista(lista.filter((_, j) => j !== i))}>Tirar</Button>
            </Inline>
          ))}
          <Inline gap={2} wrap>
            <Button type="button" variant="outline" size="sm" onClick={() => setLista([...lista, { dias: 0, giro_ate: 0, desconto: 0 }])}>Nova faixa</Button>
            <Button type="button" size="sm" onClick={() => void salvar()}>Gravar faixas</Button>
          </Inline>
          {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={aviso.erro ? 'text-sm text-destructive' : 'text-sm'}>{aviso.texto}</p>}
        </Stack>
      </CardContent>
    </Card>
  );
}

function Sugestoes({ sugestoes, hoje }: { sugestoes?: Sugerida[]; hoje: string }) {
  const [marcadas, setMarcadas] = useState<number[]>([]);
  const [nome, setNome] = useState('');
  const [dia, setDia] = useState(hoje);
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);
  if (!sugestoes) return null;
  const livres = sugestoes.filter((s) => !s.ja_agendada);
  const escolhidas = livres.filter((s) => marcadas.includes(s.product_id));
  async function aprovar() {
    setOcupado(true);
    const r = await enviarJson('/loja/remarcacao-programada', { nome, dia, pecas: escolhidas.map((s) => ({ product_id: s.product_id, desconto: s.desconto })) });
    setOcupado(false);
    if (r.ok) {
      setAviso({ erro: false, texto: dia === hoje ? 'Preços mudados. Falta trocar as etiquetas, na Remarcação.' : `Agendado para ${diaBr(dia)}.` });
      setMarcadas([]);
      router.reload({ only: ['agenda', 'sugestoes'] });
    } else setAviso({ erro: true, texto: primeiroErro(r.erros) });
  }
  if (sugestoes.length === 0) return <EmptyState icon="check" title="Nada para remarcar" description="Nenhuma peça com saldo está dentro das suas faixas." />;
  return (
    <Stack gap={3} align="stretch">
      <Tabela legenda="Peças sugeridas para remarcar" linhas={sugestoes} chave={(s) => s.product_id} colunas={[
        { titulo: 'Incluir', ver: (s) => (s.ja_agendada ? <Badge variant="secondary">Agendada</Badge> : <Checkbox aria-label={`Incluir ${s.peca}`} checked={marcadas.includes(s.product_id)} onCheckedChange={(v) => setMarcadas(v === true ? [...marcadas, s.product_id] : marcadas.filter((x) => x !== s.product_id))} />) },
        { titulo: 'Peça', ver: (s) => s.peca }, { titulo: 'Dias na loja', numero: true, ver: (s) => s.dias }, { titulo: 'Vendeu', numero: true, ver: (s) => `${qtd(s.giro)}%` }, { titulo: 'Saldo', numero: true, ver: (s) => qtd(s.saldo) },
        { titulo: 'Preço', numero: true, ver: (s) => brl(s.preco_agora) }, { titulo: 'Desconto', numero: true, ver: (s) => `${qtd(s.desconto)}%` }, { titulo: 'Novo preço', numero: true, ver: (s) => <strong>{brl(s.preco_novo)}</strong> },
      ]} />
      <p className="text-xs text-muted-foreground">O desconto é sobre o preço cheio, o de antes da primeira remarcação. Peça com tamanhos de preços diferentes mostra o menor.</p>
      <Inline gap={3} align="end" wrap>
        <Button type="button" variant="outline" size="sm" onClick={() => setMarcadas(marcadas.length === livres.length ? [] : livres.map((s) => s.product_id))}>{marcadas.length === livres.length && livres.length > 0 ? 'Desmarcar todas' : 'Marcar todas'}</Button>
        <Stack gap={1} align="start"><Label htmlFor="rp-nome">Nome</Label><Input id="rp-nome" className="w-56!" maxLength={80} placeholder="Ex.: Liquida verão" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
        <Stack gap={1} align="start"><Label htmlFor="rp-dia">Muda no dia</Label><Input id="rp-dia" type="date" className="w-40!" min={hoje} value={dia} onChange={(e) => setDia(e.target.value)} /></Stack>
        <Button disabled={ocupado || escolhidas.length === 0 || nome.trim() === '' || dia < hoje} onClick={() => void aprovar()}>{dia === hoje ? 'Aprovar e mudar agora' : 'Aprovar e agendar'} ({escolhidas.length})</Button>
      </Inline>
      {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={aviso.erro ? 'text-sm text-destructive' : 'text-sm'}>{aviso.texto}</p>}
    </Stack>
  );
}

export default function RemarcacaoProgramada({ faixas, agenda, hoje, sugestoes }: RemarcacaoProgramadaProps) {
  const [erro, setErro] = useState('');
  async function cancelar(id: number) {
    const r = await enviarJson(`/loja/remarcacao-programada/${id}/cancelar`, {});
    if (r.ok) { setErro(''); router.reload({ only: ['agenda', 'sugestoes'] }); } else setErro(primeiroErro(r.erros));
  }
  return (
    <>
      <Head title="Remarcação programada" />
      <PageHeader title="Remarcação programada" subtitle="O sistema aponta a peça parada. O preço só muda na lista e no dia que você aprovar." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Faixas faixas={faixas} />
        <Card>
          <CardHeader><CardTitle className="text-base">Sugestão de hoje</CardTitle></CardHeader>
          <CardContent><DeferredComErro data="sugestoes" fallback={<Skeleton className="h-40 w-full" />}><Sugestoes sugestoes={sugestoes} hoje={hoje} /></DeferredComErro></CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Agenda</CardTitle></CardHeader>
          <CardContent>
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
            {agenda.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma remarcação aprovada ainda.</p> : (
              <ul className="divide-y divide-border">
                {agenda.map((a) => (
                  <li key={a.id} className="py-3">
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <Inline gap={2}><span className="font-medium">{a.nome}</span><Badge variant={a.status === 'recusada' ? 'destructive' : 'secondary'}>{SITUACAO[a.status]}</Badge></Inline>
                        <span className="text-sm text-muted-foreground">{diaBr(a.dia)} · {a.pecas} {a.pecas === 1 ? 'tamanho' : 'tamanhos'} · aprovada por {a.quem}{a.puladas > 0 && a.status === 'aplicada' ? ` · ${a.puladas} sem mudar, porque o preço mudou depois da aprovação` : ''}</span>
                        {a.motivo && <span className="text-sm">{a.motivo}</span>}
                      </Stack>
                      {a.status === 'aprovada' && <Button size="sm" variant="outline" aria-label={`Cancelar ${a.nome}`} onClick={() => void cancelar(a.id)}>Cancelar</Button>}
                      {a.status === 'aplicada' && <a className="text-sm underline" href="/vestuario/remarcacao">Etiquetas e reverter</a>}
                    </Inline>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

RemarcacaoProgramada.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
