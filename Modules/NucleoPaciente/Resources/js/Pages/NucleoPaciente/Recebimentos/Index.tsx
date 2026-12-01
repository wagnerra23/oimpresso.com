// @memcofre
//   tela: /nucleo-paciente/recebimentos
//   module: NucleoPaciente
//   stories: US-NP-008 (UC-NPR-01..07)
//   permissao: np.recebimento.decidir · pacote nucleopaciente_module
//
// Caixa de entrada do destino (ADR 0459 D2). Histórico que um paciente mandou de outra clínica chega
// pendente; quem tem a permissão escolhe o paciente daqui e aceita, ou recusa. Nada é casado sozinho.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { fmtRelative } from '@/Lib/datetime-br';

interface Recebimento {
  id: number;
  origem: string;
  tipos: string[];
  itens: number;
  paciente_nome: string;
  paciente_nascimento: string | null;
  recebido_em: string;
}
interface Paciente { id: number; nome: string }
interface Props { recebimentos?: Recebimento[] }

const ROTULO_TIPO: Record<string, string> = {
  Patient: 'dados da pessoa', Encounter: 'atendimentos', Observation: 'registros de dor',
  QuestionnaireResponse: 'questionários', Condition: 'diagnósticos', DocumentReference: 'documentos',
};

function Pacote({ r }: { r: Recebimento }) {
  const [busca, setBusca] = useState('');
  const [achados, setAchados] = useState<Paciente[]>([]);
  const [escolhido, setEscolhido] = useState<Paciente | null>(null);
  const [enviando, setEnviando] = useState(false);

  const buscar = async (termo: string) => {
    setBusca(termo);
    setEscolhido(null);
    if (termo.trim().length < 2) { setAchados([]); return; }
    const res = await fetch(`/nucleo-paciente/recebimentos/pacientes?q=${encodeURIComponent(termo)}`, { headers: { Accept: 'application/json' } });
    if (res.ok) setAchados(((await res.json()) as { pacientes: Paciente[] }).pacientes);
  };
  const aceitar = () => {
    if (!escolhido) return;
    router.post(`/nucleo-paciente/recebimentos/${r.id}/aceitar`, { paciente_id: escolhido.id },
      { preserveScroll: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false) });
  };
  const recusar = () => {
    if (!window.confirm('Recusar este histórico? Nada dele entra no registro da clínica.')) return;
    router.post(`/nucleo-paciente/recebimentos/${r.id}/recusar`, {}, { preserveScroll: true });
  };
  const idBusca = `np-busca-${r.id}`;

  return (
    <li className="grid gap-3 p-4 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-medium">{r.paciente_nome || 'Paciente sem nome'}</span>
        {r.paciente_nascimento && <span className="text-muted-foreground">nasc. {new Date(`${r.paciente_nascimento}T12:00:00`).toLocaleDateString('pt-BR')}</span>}
        <span className="flex-1" />
        <span className="text-xs text-muted-foreground tabular-nums" title={new Date(r.recebido_em).toLocaleString('pt-BR')}>recebido {fmtRelative(r.recebido_em)}</span>
      </div>
      <p className="text-muted-foreground">Enviado por <strong>{r.origem}</strong> · {r.itens} itens</p>
      <div className="flex flex-wrap gap-1">{r.tipos.map((t) => <Badge key={t} variant="outline">{ROTULO_TIPO[t] ?? t}</Badge>)}</div>
      <div className="grid gap-1">
        <Label htmlFor={idBusca}>Paciente desta clínica</Label>
        <Input id={idBusca} value={busca} placeholder="Digite o nome para buscar" onChange={(e) => void buscar(e.target.value)} />
        {achados.length > 0 && !escolhido && (
          <ul className="divide-y rounded-md border">{achados.map((p) => (
            <li key={p.id}><button type="button" className="w-full p-2 text-left hover:bg-muted" onClick={() => { setEscolhido(p); setBusca(p.nome); }}>{p.nome}</button></li>
          ))}</ul>
        )}
      </div>
      <div className="flex flex-wrap gap-2">
        <Button size="sm" disabled={!escolhido || enviando} onClick={aceitar}>Aceitar e incluir no registro</Button>
        <Button size="sm" variant="outline" disabled={enviando} onClick={recusar}>Recusar</Button>
      </div>
    </li>
  );
}

export default function CaixaDeEntrada({ recebimentos }: Props) {
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.pacote;
  return (
    <>
      <PageHeader title="Históricos recebidos" subtitle="O que um paciente mandou de outra clínica. Só entra no registro depois que alguém daqui aceitar." />
      <div className="mx-auto grid w-full max-w-4xl gap-4 p-4">
        {erro && <p role="alert" className="rounded-md border border-destructive p-3 text-sm text-destructive">{erro}</p>}
        <Card><CardContent className="grid gap-3 pt-6">
          <p className="text-sm text-muted-foreground">Confira a pessoa e escolha o paciente desta clínica. O sistema não junta pacientes sozinho.</p>
          <Deferred data="recebimentos" fallback={<Skeleton className="h-24 w-full" />}>
            {(recebimentos ?? []).length === 0
              ? <p className="text-sm text-muted-foreground">Nenhum histórico aguardando.</p>
              : <ul data-testid="np-recebimentos-feed" className="divide-y rounded-md border">{(recebimentos ?? []).map((r) => <Pacote key={r.id} r={r} />)}</ul>}
          </Deferred>
        </CardContent></Card>
      </div>
    </>
  );
}

CaixaDeEntrada.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
