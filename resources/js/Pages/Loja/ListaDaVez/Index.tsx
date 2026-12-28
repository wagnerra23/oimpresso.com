// Loja/ListaDaVez — Lista da vez (/loja/lista-da-vez). Chave `lista_da_vez` (UC-VLOJ-231 a 234).
// A fila é do servidor (App\Services\Loja\ListaDaVez). O computador do balcão é um só: quem vende mexe na fila de todas.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import TerminarAtendimento, { type Terminado } from './_components/TerminarAtendimento';
import ResultadoDoPeriodo, { type Resultado } from './_components/ResultadoDoPeriodo';

export interface NaFila { user_id: number; nome: string; situacao: 'fila' | 'atendendo' | 'pausa'; desde: string; preferencia: boolean }
export interface VendaDeHoje { id: number; numero: string; hora: string; total: number; vendedora: number | null; /** Quando entrou no sistema. */ lancada?: string }
export interface ListaDaVezProps {
  loja: number; lojas: Record<string, string>; eu: number; fila: NaFila[]; vendas: VendaDeHoje[]; vendedoras: { id: number; nome: string }[];
  motivos: Record<string, string>; periodo: { de: string; ate: string }; resultado: Resultado | null;
}

const hora = (quando: string) => quando.slice(11, 16);

export default function ListaDaVez(p: ListaDaVezProps) {
  const esperando = p.fila.filter((v) => v.situacao === 'fila');
  const atendendo = p.fila.filter((v) => v.situacao === 'atendendo');
  const pausadas = p.fila.filter((v) => v.situacao === 'pausa');
  const fora = p.vendedoras.filter((v) => !p.fila.some((f) => f.user_id === v.id));
  const [entra, setEntra] = useState('');
  const quemEntra = fora.some((v) => String(v.id) === entra) ? entra : String((fora.find((v) => v.id === p.eu) ?? fora[0])?.id ?? '');
  const [terminando, setTerminando] = useState<NaFila | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);

  // Outra vendedora pode ter mexido em outro aparelho: ao voltar para a aba, lê a fila de novo.
  useEffect(() => {
    const ler = () => router.reload({ only: ['fila', 'vendas'] });
    window.addEventListener('focus', ler);
    return () => window.removeEventListener('focus', ler);
  }, []);

  async function mover(acao: string, userId: number, mais: Record<string, unknown> = {}): Promise<boolean> {
    if (ocupado) return false;
    setOcupado(true);
    const r = await enviarJson(`/loja/lista-da-vez/${acao}`, { loja: p.loja, user_id: userId, ...mais });
    setOcupado(false);
    setErro(r.ok ? '' : Object.values(r.erros)[0] ?? '');
    router.reload({ only: ['fila', 'vendas', 'resultado'] }); // recusada também relê: quase sempre a fila já mudou em outro aparelho
    return r.ok;
  }
  async function terminar(como: Terminado) {
    if (terminando && await mover('terminar', terminando.user_id, { ...como })) setTerminando(null);
  }
  const abrir = (mais: Record<string, string | number>) => router.get('/loja/lista-da-vez', { loja: p.loja, ...p.periodo, ...mais }, { preserveScroll: true });

  const linha = (v: NaFila, etiqueta: ReactNode, detalhe: string, botoes: ReactNode) => (
    <li key={v.user_id} className="py-3">
      <Inline gap={3} justify="between" wrap>
        <Stack gap={0} align="start">
          <Inline gap={2} wrap><span className="font-medium">{v.nome}</span>{etiqueta}</Inline>
          <span className="text-xs text-muted-foreground">{detalhe}</span>
        </Stack>
        <Inline gap={2} wrap>{botoes}</Inline>
      </Inline>
    </li>
  );
  const botao = (acao: string, v: NaFila, texto: string, variant: 'default' | 'outline' | 'ghost', mais?: Record<string, unknown>) => (
    <Button size="sm" variant={variant} disabled={ocupado} aria-label={`${texto}: ${v.nome}`} onClick={() => void mover(acao, v.user_id, mais)}>{texto}</Button>
  );

  return (
    <>
      <Head title="Lista da vez" />
      <PageHeader
        title="Lista da vez" subtitle="A primeira da fila atende. Quem termina vai para o fim."
        actions={Object.keys(p.lojas).length > 1 ? (
          <Select value={String(p.loja)} onValueChange={(v) => abrir({ loja: Number(v) })}>
            <SelectTrigger aria-label="Loja" className="w-48"><SelectValue /></SelectTrigger>
            <SelectContent>{Object.entries(p.lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}</SelectContent>
          </Select>
        ) : undefined}
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {erro && !terminando && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        <Card>
          <CardHeader>
            <Inline gap={3} justify="between" wrap>
              <CardTitle className="text-base">Agora</CardTitle>
              {fora.length > 0 && p.loja > 0 && (
                <Inline gap={2} wrap>
                  <Select value={quemEntra} onValueChange={setEntra}>
                    <SelectTrigger aria-label="Quem entra na fila" className="w-48"><SelectValue /></SelectTrigger>
                    <SelectContent>{fora.map((v) => <SelectItem key={v.id} value={String(v.id)}>{v.nome}</SelectItem>)}</SelectContent>
                  </Select>
                  <Button disabled={ocupado} onClick={() => void mover('entrar', Number(quemEntra))}>Entrar na fila</Button>
                </Inline>
              )}
            </Inline>
          </CardHeader>
          <CardContent>
            {p.fila.length === 0
              ? <EmptyState icon="users" title="A fila de hoje está vazia" description="Quem chegar para trabalhar entra na fila. Todo dia ela começa do zero." />
              : (
                <ul className="divide-y divide-border">
                  {atendendo.map((v) => linha(v, <Badge variant="info">Atendendo</Badge>, `Desde ${hora(v.desde)}${v.preferencia ? ', a cliente pediu por ela' : ''}`,
                    <Button size="sm" disabled={ocupado} aria-label={`Terminar: ${v.nome}`} onClick={() => { setErro(''); setTerminando(v); }}>Terminar</Button>))}
                  {esperando.map((v, i) => linha(v, i === 0 ? <Badge variant="success">É a vez dela</Badge> : <Badge variant="neutral">{i + 1}ª da fila</Badge>, 'Esperando',
                    <>
                      {i === 0 ? botao('atender', v, 'Atender', 'default') : botao('atender', v, 'A cliente pediu', 'outline', { preferencia: true })}
                      {botao('pausar', v, 'Pausar', 'outline')}
                      {botao('sair', v, 'Sair', 'ghost')}
                    </>))}
                  {pausadas.map((v) => linha(v, <Badge variant="warning">Em pausa</Badge>, `Desde ${hora(v.desde)}. Volta para o fim da fila.`,
                    <>{botao('entrar', v, 'Voltar', 'outline')}{botao('sair', v, 'Sair', 'ghost')}</>))}
                </ul>
              )}
          </CardContent>
        </Card>

        {p.resultado && (
          <>
            <Inline gap={3} wrap>
              <Stack gap={1} align="start"><Label htmlFor="vez-de">De</Label>
                <Input id="vez-de" type="date" value={p.periodo.de} max={p.periodo.ate} onChange={(e) => { if (e.target.value) abrir({ de: e.target.value }); }} /></Stack>
              <Stack gap={1} align="start"><Label htmlFor="vez-ate">Até</Label>
                <Input id="vez-ate" type="date" value={p.periodo.ate} min={p.periodo.de} onChange={(e) => { if (e.target.value) abrir({ ate: e.target.value }); }} /></Stack>
            </Inline>
            <ResultadoDoPeriodo r={p.resultado} />
          </>
        )}
      </Stack>
      <TerminarAtendimento quem={terminando} vendas={p.vendas} motivos={p.motivos} erro={erro} ocupado={ocupado} fechar={() => { setErro(''); setTerminando(null); }} terminar={(c) => void terminar(c)} />
    </>
  );
}

ListaDaVez.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
