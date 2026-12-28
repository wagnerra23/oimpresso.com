// Progressão sugerida pela regra de dor (US-FISIO-082; ADR 0461) — aba Programa da ficha.
// O servidor calcula a sugestão (RegraProgressao): dor das últimas 24 h 2 pontos ou mais acima da
// média dos 7 dias anteriores → reduzir a carga; dor estável por 2 semanas → cerca de +10% de
// duração. Nada muda sozinho: o fisioterapeuta aprova ou recusa, e a decisão fica registrada.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { relogioDaEmpresa } from '@/Lib/datetime-br';

export type RegraProgressao = 'reduzir_carga' | 'aumentar_duracao';
export interface SugestaoProgressao { regra: RegraProgressao; versao: string; texto: string; evidencia: { ate: string } & Record<string, unknown> }
export interface DecisaoProgressao {
  id: number;
  regra: RegraProgressao;
  decisao: 'aprovada' | 'recusada';
  nota: string | null;
  evidencia_ate: string | null;
  decidido_em: string | null;
  decidido_por: string;
}
export interface Progressao { sugestao: SugestaoProgressao | null; decisoes: DecisaoProgressao[] }

const ROTULO_REGRA: Record<RegraProgressao, string> = {
  reduzir_carga: 'Reduzir a carga',
  aumentar_duracao: 'Aumentar a duração (~10%)',
};

const quando = (iso: string | null) => (iso ? relogioDaEmpresa(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');

export default function ProgressaoSugerida({ pacienteId, progressao, podeDecidir }: { pacienteId: number; progressao: Progressao; podeDecidir: boolean }) {
  const [nota, setNota] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const s = progressao.sugestao;

  const decidir = (decisao: 'aprovada' | 'recusada') => {
    if (!s) return;
    router.post(`/fisio/pacientes/${pacienteId}/progressao`, { regra: s.regra, decisao, nota }, {
      preserveScroll: true,
      onStart: () => { setEnviando(true); setErro(null); },
      onFinish: () => setEnviando(false),
      onError: (e) => setErro(Object.values(e as Record<string, string>)[0] ?? 'Não foi possível registrar.'),
      onSuccess: () => setNota(''),
    });
  };

  return (
    <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" data-contract="fisio-progressao">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Progressão pela dor</h2>
        <span className="text-xs text-muted-foreground">sugestão; a decisão é sua</span>
      </div>
      {s ? (
        <div className="flex flex-col gap-2" data-contract={`fisio-progressao-${s.regra}`}>
          <div className="flex flex-wrap items-center gap-2">
            <Badge variant={s.regra === 'reduzir_carga' ? 'destructive' : 'secondary'}>{ROTULO_REGRA[s.regra]}</Badge>
            <span className="text-xs text-muted-foreground">check-ins até {new Date(`${s.evidencia.ate}T12:00:00`).toLocaleDateString('pt-BR')}</span>
          </div>
          <p className="text-sm">{s.texto}</p>
          {podeDecidir && (
            <>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="progressao-nota">Observação (opcional)</Label>
                <Textarea id="progressao-nota" rows={2} maxLength={500} value={nota} onChange={(e) => setNota(e.target.value)} />
              </div>
              {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
              <div className="flex flex-wrap gap-2">
                <Button size="sm" disabled={enviando} onClick={() => decidir('aprovada')}>Aprovar</Button>
                <Button size="sm" variant="outline" disabled={enviando} onClick={() => decidir('recusada')}>Recusar</Button>
              </div>
              <p className="text-xs text-muted-foreground">Aprovar registra a decisão; ajuste as doses no programa abaixo.</p>
            </>
          )}
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">Nenhuma sugestão agora. Ela aparece quando a dor das últimas 24 h sobe 2 pontos ou mais, ou fica estável por 2 semanas.</p>
      )}
      {progressao.decisoes.length > 0 && (
        <ol className="flex flex-col gap-1 text-xs" aria-label="Decisões registradas">
          {progressao.decisoes.map((d) => (
            <li key={d.id} className="text-muted-foreground">
              {quando(d.decidido_em)} · {ROTULO_REGRA[d.regra]} · <span className="font-medium text-foreground">{d.decisao === 'aprovada' ? 'aprovada' : 'recusada'}</span> por {d.decidido_por || 'Usuário'}{d.nota ? ` — ${d.nota}` : ''}
            </li>
          ))}
        </ol>
      )}
    </section>
  );
}