// "Quem recebeu meus dados" + revogar (ADR 0459 D6 · US-NP-009, UC-FEH-06..09). Parte da tela
// EnvioHistorico. Revogar vale só para os próximos envios: o que a clínica já aceitou fica com ela.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { enviar } from './portal';

export interface EnvioRecebido {
  enviado_em: string;
  tipos: string[];
  situacao: string;
}

export interface Autorizacao {
  id: number;
  destino: string;
  finalidade: string;
  tipos: string[];
  periodo_inicio: string | null;
  periodo_fim: string | null;
  validade: string;
  valido_ate: string | null;
  autorizado_em: string;
  revogado_em: string | null;
  envios: EnvioRecebido[];
}

const NOME_SITUACAO: Record<string, string> = {
  pendente: 'Aguardando a clínica aceitar',
  aceito: 'Aceito pela clínica',
  recusado: 'Recusado pela clínica',
  cancelado: 'Cancelado por você',
};

const data = (iso: string) => new Date(iso).toLocaleDateString('pt-BR');
const dia = (ymd: string) => ymd.split('-').reverse().join('/');

function periodo(a: Autorizacao): string {
  if (a.periodo_inicio && a.periodo_fim) return `de ${dia(a.periodo_inicio)} a ${dia(a.periodo_fim)}`;
  if (a.periodo_inicio) return `desde ${dia(a.periodo_inicio)}`;
  if (a.periodo_fim) return `até ${dia(a.periodo_fim)}`;
  return 'todo o período';
}

interface Props {
  token: string;
  autorizacoes: Autorizacao[];
  nomeTipo: Record<string, string>;
}

export function QuemRecebeu({ token, autorizacoes, nomeTipo }: Props) {
  const [lista, setLista] = useState(autorizacoes);
  const [aviso, setAviso] = useState<string | null>(null);
  const [revogando, setRevogando] = useState<number | null>(null);
  const tipos = (t: string[]) => t.map((x) => nomeTipo[x] ?? (x === 'Patient' ? 'Identificação' : x)).join(', ');

  async function revogar(id: number) {
    setRevogando(id);
    const r = await enviar('POST', `/fisio/p/${token}/envio/${id}/revogar`);
    setRevogando(null);
    if (r.status !== 200) {
      setAviso('Não foi possível revogar agora. Tente de novo.');
      return;
    }
    const agora = new Date().toISOString();
    setLista((atual) => atual.map((a) => (a.id !== id ? a : {
      ...a,
      revogado_em: a.revogado_em ?? agora,
      envios: a.envios.map((e) => (e.situacao === 'pendente' ? { ...e, situacao: 'cancelado' } : e)),
    })));
    setAviso('Autorização revogada. Nada mais será enviado; o que a clínica já aceitou continua com ela.');
  }

  return (
    <section aria-labelledby="np-quem-recebeu" data-contract="fisio-envio-quem-recebeu" className="flex flex-col gap-3">
      <h2 id="np-quem-recebeu" className="text-base font-semibold">Quem recebeu meus dados</h2>
      <p data-contract="fisio-envio-revogar-aviso" className="rounded-lg border bg-muted p-3 text-sm">
        Revogar vale só para os próximos envios: cancela o que a clínica ainda não aceitou. O que ela já aceitou fica guardado com ela.
      </p>
      {aviso && <p role="status" className="text-sm">{aviso}</p>}
      {lista.length === 0 ? (
        <p className="text-sm text-muted-foreground">Você ainda não autorizou nenhum envio.</p>
      ) : (
        <ul className="flex flex-col gap-3">
          {lista.map((a) => (
            <li key={a.id} className="flex flex-col gap-2 rounded-lg border bg-card p-3 text-sm">
              <p className="font-medium">{a.destino}</p>
              <p>{tipos(a.tipos)} · {periodo(a)} · autorizado em {data(a.autorizado_em)}</p>
              {a.envios.length === 0 ? (
                <p className="text-muted-foreground">Nada enviado ainda.</p>
              ) : (
                <ul className="flex flex-col gap-1">
                  {a.envios.map((e) => (
                    <li key={e.enviado_em}>Enviado em {data(e.enviado_em)}: {NOME_SITUACAO[e.situacao] ?? 'Situação indisponível'}</li>
                  ))}
                </ul>
              )}
              {a.revogado_em ? (
                <p className="text-muted-foreground">Revogada em {data(a.revogado_em)}</p>
              ) : (
                <Button type="button" variant="outline" className="min-h-11 self-start" disabled={revogando === a.id}
                  onClick={() => { void revogar(a.id); }}>
                  Revogar esta autorização
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
