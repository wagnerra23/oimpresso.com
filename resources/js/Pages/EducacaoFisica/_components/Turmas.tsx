// Turmas, lista de espera e QR da aula (US-EF-005 · UC-EFA-08). O servidor decide vaga e espera; o QR é
// uma URL assinada que só existe na janela da aula e vence no fim dela. O paciente abre pelo app do Fisio.
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import QRCode from 'react-qr-code';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { Modalidade } from './tipos';

export interface TurmaGrade { id: number; nome: string; modalidade: string; dia_semana: number; horario: string; vagas: number; ocupadas: number }
export interface MatriculaPaciente { id: number; turma: string; turma_id: number; situacao: 'ativa' | 'espera'; posicao: number | null; faltas_seguidas: number; retomar: boolean }

const DIAS = ['', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];

function QrDaAula({ turma }: { turma: number }) {
  const [qr, setQr] = useState<{ url: string; valido_ate: string } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const gerar = () => {
    fetch(`/educacao-fisica/turmas/${turma}/qr`, { headers: { Accept: 'application/json' } })
      .then(async (r) => (r.ok ? setQr(await r.json()) : setErro('Fora da janela da aula (15 min antes até o fim).')))
      .catch(() => setErro('Não foi possível gerar o QR.'));
  };
  if (qr) return <Stack gap={1}><QRCode value={qr.url} size={140} /><span className="text-xs text-muted-foreground">vale até {qr.valido_ate.slice(11, 16)}</span></Stack>;
  return <Inline gap={2} align="center"><Button size="sm" variant="ghost" onClick={gerar}>QR da aula</Button>{erro && <span className="text-xs text-destructive">{erro}</span>}</Inline>;
}

export function TurmasPaciente({ planoId, turmas, matriculas, modalidades, podeGravar }: { planoId: number; turmas: TurmaGrade[]; matriculas: MatriculaPaciente[]; modalidades: Modalidade[]; podeGravar: boolean }) {
  const [turmaId, setTurmaId] = useState('');
  const nova = useForm({ nome: '', modalidade: modalidades[0]?.modalidade ?? '', dia_semana: '1', horario: '08:00', duracao_min: '50', vagas: '10' });
  const criar = (e: FormEvent) => { e.preventDefault(); nova.post('/educacao-fisica/turmas', { preserveScroll: true, onSuccess: () => nova.reset('nome') }); };
  const matricular = () => router.post(`/educacao-fisica/planos/${planoId}/matriculas`, { turma_id: Number(turmaId) }, { preserveScroll: true });
  const sair = (id: number) => router.post(`/educacao-fisica/planos/${planoId}/matriculas/${id}/sair`, {}, { preserveScroll: true });

  return (
    <Stack gap={3}>
      {matriculas.map((m) => (
        <Inline key={m.id} gap={2} align="center" wrap className="text-sm" data-contract="ef-matricula">
          <strong>{m.turma}</strong>
          {m.situacao === 'ativa' ? <Badge variant="success">matriculado</Badge> : <Badge variant="warning">lista de espera · {m.posicao}º</Badge>}
          {m.retomar && <Badge variant="danger">{m.faltas_seguidas} faltas seguidas: retomar contato</Badge>}
          <QrDaAula turma={m.turma_id} />
          {podeGravar && <Button size="sm" variant="ghost" onClick={() => sair(m.id)}>Tirar da turma</Button>}
        </Inline>
      ))}
      {podeGravar && turmas.length > 0 && (
        <Inline gap={2} align="center" wrap>
          <Select value={turmaId} onValueChange={setTurmaId}>
            <SelectTrigger aria-label="Turma" className="w-80"><SelectValue placeholder="Escolha a turma" /></SelectTrigger>
            <SelectContent>{turmas.map((t) => <SelectItem key={t.id} value={String(t.id)}>{t.nome} · {DIAS[t.dia_semana]} {t.horario} · {t.ocupadas}/{t.vagas}</SelectItem>)}</SelectContent>
          </Select>
          <Button size="sm" variant="outline" disabled={turmaId === ''} onClick={matricular}>Matricular</Button>
        </Inline>
      )}
      {podeGravar && (
        <Inline gap={1} wrap align="center" asChild>
          <form onSubmit={criar} aria-label="Criar turma">
            <Input aria-label="Nome da turma" placeholder="Nova turma" className="w-40" value={nova.data.nome} onChange={(e) => nova.setData('nome', e.target.value)} />
            <Select value={nova.data.modalidade} onValueChange={(v) => nova.setData('modalidade', v)}>
              <SelectTrigger aria-label="Modalidade" className="w-44"><SelectValue /></SelectTrigger>
              <SelectContent>{modalidades.map((m) => <SelectItem key={m.modalidade} value={m.modalidade}>{m.rotulo}</SelectItem>)}</SelectContent>
            </Select>
            <Select value={nova.data.dia_semana} onValueChange={(v) => nova.setData('dia_semana', v)}>
              <SelectTrigger aria-label="Dia da semana" className="w-24"><SelectValue /></SelectTrigger>
              <SelectContent>{DIAS.slice(1).map((d, i) => <SelectItem key={d} value={String(i + 1)}>{d}</SelectItem>)}</SelectContent>
            </Select>
            <Input aria-label="Horário" type="time" className="w-28" value={nova.data.horario} onChange={(e) => nova.setData('horario', e.target.value)} />
            <Input aria-label="Duração (min)" type="number" className="w-20" value={nova.data.duracao_min} onChange={(e) => nova.setData('duracao_min', e.target.value)} />
            <Input aria-label="Vagas" type="number" className="w-20" value={nova.data.vagas} onChange={(e) => nova.setData('vagas', e.target.value)} />
            <Button type="submit" size="sm" variant="ghost" disabled={nova.processing}>Criar turma</Button>
          </form>
        </Inline>
      )}
      {Object.entries(nova.errors).map(([k, m]) => <p key={k} className="text-xs text-destructive">{m}</p>)}
    </Stack>
  );
}
