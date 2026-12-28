// "Minhas consultas" do paciente (protótipo prototipo-ui/cowork/Wagner/prototipos/fisio/PacienteConsultas.dc.html;
// forma premium na US-FISIO-074).
//
// Próximas (com Confirmo, Cheguei, Remarcar, Cancelar dentro do prazo), lista de espera, histórico e a
// nota privada da última sessão. A aba "Pacote" do protótipo e o recibo entram com o Financeiro (lote 4).
import { BellRing } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Segmented } from '@/Components/ui/segmented';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/utils';
import { relogioDaEmpresa } from '@/Lib/datetime-br';
import { MOTIVO_SEM_AGENDA, erroDe, pedir, podeChegar, quando, type AgendaPortal, type ConsultaPortal } from './agendaPortal';

const ROTULO: Record<ConsultaPortal['status'], [string, 'success' | 'warning' | 'info' | 'danger' | 'neutral']> = {
  agendado: ['Aguardando confirmação', 'warning'],
  confirmado: ['Confirmada', 'success'],
  chegou: ['Você chegou', 'info'],
  em_atendimento: ['Em atendimento', 'info'],
  realizado: ['Compareceu', 'neutral'],
  faltou: ['Faltou sem avisar', 'danger'],
  cancelado: ['Cancelada', 'neutral'],
};

/** Bloco da data do protótipo: dia da semana curto + dia do mês em mono. */
function DataBloco({ iso }: { iso: string }) {
  const d = relogioDaEmpresa(iso);
  return (
    <span className="flex w-[50px] shrink-0 flex-col rounded-lg bg-primary/10 py-1 text-center text-primary" aria-hidden="true">
      <span className="text-xs">{d.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '')}</span>
      <b className="font-mono text-lg tabular-nums">{String(d.getDate()).padStart(2, '0')}</b>
    </span>
  );
}

const hora = (iso: string) => relogioDaEmpresa(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

export function TelaConsultas({ token, onAgendar }: {
  token: string;
  /** Mantido por compatibilidade: a aba vive na barra inferior e não tem "voltar" próprio. */
  onVoltar?: () => void;
  onAgendar: (remarcar?: ConsultaPortal) => void;
}) {
  const [dados, setDados] = useState<AgendaPortal | null>(null);
  const [aba, setAba] = useState<'prox' | 'hist'>('prox');
  const [aviso, setAviso] = useState<string | null>(null);
  const base = `/fisio/p/${token}/agenda`;
  const carregar = async () => {
    const r = await pedir('GET', base);
    if (r.status === 200) setDados(r.json as unknown as AgendaPortal);
  };
  useEffect(() => { void carregar(); }, [token]); // eslint-disable-line react-hooks/exhaustive-deps

  async function agir(id: number, acao: string, corpo?: unknown) {
    const r = await pedir('POST', `${base}/${id}/${acao}`, corpo);
    setAviso(r.status === 200 ? null : erroDe(r.json) ?? 'Não deu certo. Tente de novo.');
    await carregar();
  }

  const cabecalho = (
    <header className="flex flex-col gap-3">
      <h1 className="text-[26px] font-semibold leading-tight">Minhas consultas</h1>
      <Segmented value={aba} onValueChange={(v) => v && setAba(v as 'prox' | 'hist')}
        options={[{ value: 'prox', label: 'Próximas' }, { value: 'hist', label: 'Histórico' }]} aria-label="Consultas" className="w-full [&>*]:min-h-11 [&>*]:flex-1" />
    </header>
  );

  if (!dados) {
    return (
      <div className="flex flex-col gap-3" data-contract="fisio-portal-consultas" aria-busy="true">
        {cabecalho}
        <span className="sr-only" role="status">Carregando suas consultas…</span>
        <Skeleton className="h-28 rounded-lg" />
        <Skeleton className="h-20 rounded-lg" />
        <Skeleton className="h-20 rounded-lg" />
      </div>
    );
  }
  const avaliar = dados.historico.find((c) => c.status === 'realizado' && c.nota === null);
  const [primeira, ...demais] = dados.proximas;

  const acoes = (c: ConsultaPortal, escuro = false) => {
    const chegar = dados.checkin && !c.teleconsulta && podeChegar(c);
    const confirmar = c.status === 'agendado';
    const remarcar = c.pode_mexer && dados.impedimento === null;
    const cancelar = c.pode_mexer;
    if (!chegar && !confirmar && !remarcar && !cancelar) return null;
    return (
      <div className="flex flex-wrap gap-2">
        {chegar && <Button className="h-12 flex-1 rounded-lg" variant={escuro ? 'secondary' : 'default'} onClick={() => agir(c.id, 'cheguei')}>Cheguei</Button>}
        {confirmar && <Button variant={escuro ? 'secondary' : 'outline'} className="h-11 flex-1 rounded-lg" onClick={() => agir(c.id, 'confirmar')}>Confirmo</Button>}
        {remarcar && <Button variant={escuro ? 'secondary' : 'outline'} className="h-11 flex-1 rounded-lg" onClick={() => onAgendar(c)}>Remarcar</Button>}
        {cancelar && (
          <Button variant={escuro ? 'secondary' : 'outline'} className={cn('h-11 flex-1 rounded-lg', !escuro && 'text-destructive')} onClick={() => agir(c.id, 'cancelar')}>Cancelar</Button>
        )}
      </div>
    );
  };
  const prazo = (c: ConsultaPortal, escuro = false) => !c.pode_mexer && ['agendado', 'confirmado'].includes(c.status) && (
    <p className={cn('text-xs', escuro ? 'text-background/75' : 'text-muted-foreground')}>
      Faltam menos de {dados.prazo_horas} h: para mudar, fale com a clínica.
    </p>
  );

  return (
    <div className="flex flex-col gap-3" data-contract="fisio-portal-consultas">
      {cabecalho}
      {aviso && <p role="alert" className="text-sm text-destructive">{aviso}</p>}

      {aba === 'prox' && (
        <>
          {!primeira && (
            <div className="flex flex-col gap-1 rounded-lg border border-dashed border-border p-4">
              <span className="font-semibold">Nenhuma consulta marcada</span>
              <span className="text-sm text-muted-foreground">Quando você ou a clínica marcar, ela aparece aqui.</span>
            </div>
          )}
          {primeira && (
            <section data-consulta={primeira.id} aria-label="Próxima consulta" className="flex flex-col gap-2.5 rounded-lg bg-foreground p-3.5 text-background">
              <span className="text-[13px] text-background/80">
                <span className="tabular-nums">{quando(primeira.inicio)}</span>{primeira.profissional ? ` · ${primeira.profissional}` : ''}{primeira.teleconsulta ? ' · a distância' : ''}
              </span>
              <div className="flex items-center justify-between gap-2">
                <b className="text-[17px] font-semibold">{primeira.tipo ?? 'Consulta'}</b>
                <Badge variant={ROTULO[primeira.status][1]}>{ROTULO[primeira.status][0]}</Badge>
              </div>
              {acoes(primeira, true)}
              {prazo(primeira, true)}
            </section>
          )}
          {demais.map((c) => (
            <section key={c.id} data-consulta={c.id} aria-label={`Consulta de ${quando(c.inicio)}`} className="flex flex-col gap-2.5 rounded-lg border border-border bg-card p-3.5">
              <div className="flex items-center gap-3">
                <DataBloco iso={c.inicio} />
                <span className="flex min-w-0 flex-1 flex-col">
                  <b className="font-semibold">{c.tipo ?? 'Consulta'} · <span className="tabular-nums">{hora(c.inicio)}</span></b>
                  <span className="text-[13px] text-muted-foreground">{c.profissional}{c.teleconsulta ? ' · a distância' : ''}</span>
                  <Badge variant={ROTULO[c.status][1]} className="mt-1 self-start">{ROTULO[c.status][0]}</Badge>
                </span>
              </div>
              {acoes(c)}
              {prazo(c)}
            </section>
          ))}
          {dados.espera && (
            <div className="flex items-center gap-2.5 rounded-lg border border-dashed border-primary/40 px-3.5 py-2">
              <BellRing className="size-5 shrink-0 text-primary" aria-hidden="true" />
              <span className="flex-1 text-[13px]">Na espera: {dados.espera.preferencia}</span>
              <Button variant="ghost" className="h-11 text-[13px] text-muted-foreground underline" onClick={async () => { await pedir('DELETE', `${base}/espera`); await carregar(); }}>Sair</Button>
            </div>
          )}
          {dados.impedimento === null
            ? <Button size="lg" className="mt-1 h-13 rounded-lg text-base" onClick={() => onAgendar()}>Agendar nova</Button>
            : <p className="rounded-lg bg-muted px-3.5 py-3 text-sm text-muted-foreground">{MOTIVO_SEM_AGENDA[dados.impedimento]}</p>}
        </>
      )}

      {aba === 'hist' && (
        <>
          {avaliar && (
            <section aria-label="Nota da última sessão" className="flex flex-col gap-2.5 rounded-lg bg-primary/10 p-3.5">
              <b className="text-[15px] font-semibold">Como foi a sessão de {quando(avaliar.inicio)}?</b>
              <div className="flex gap-1.5">
                {[1, 2, 3, 4, 5].map((n) => (
                  <Button key={n} variant="outline" className="h-11 flex-1 rounded-lg bg-card font-mono font-semibold tabular-nums" aria-label={`Nota ${n}`} onClick={() => agir(avaliar.id, 'nota', { nota: n })}>{n}</Button>
                ))}
              </div>
              <span className="text-xs text-primary">Só a clínica vê. Não vira avaliação pública.</span>
            </section>
          )}
          {dados.historico.length === 0 && (
            <div className="flex flex-col gap-1 rounded-lg border border-dashed border-border p-4">
              <span className="font-semibold">Ainda não há consultas anteriores</span>
              <span className="text-sm text-muted-foreground">As sessões que você fizer ficam registradas aqui.</span>
            </div>
          )}
          {dados.historico.map((c) => (
            <div key={c.id} className="flex min-h-14 items-center gap-3 rounded-lg border border-border bg-card px-3.5 py-3">
              <span className="flex min-w-0 flex-1 flex-col">
                <b className="text-[15px] font-semibold tabular-nums">{quando(c.inicio)}</b>
                <span className="text-[13px] text-muted-foreground">{c.tipo ?? 'Consulta'}{c.profissional ? ` · ${c.profissional}` : ''}</span>
              </span>
              <Badge variant={ROTULO[c.status][1]}>{ROTULO[c.status][0]}</Badge>
            </div>
          ))}
        </>
      )}
    </div>
  );
}
