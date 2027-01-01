// O botão que resolve o que impediu a nota (UC-VSHOW-45). Vem do servidor (`OndeResolver`): `url` abre a tela onde se
// corrige; `avisar` abre um chamado com o que o sistema disse, sem a pessoa escrever nem ligar (Voz do Cliente).
import { useState } from 'react';

export interface Acao {
  label: string;
  url: string | null;
  avisar?: string;
}

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function AcaoDaRecusa({ acao, className }: { acao?: Acao | null; className?: string }) {
  const [resposta, setResposta] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  if (!acao) return null;
  if (acao.url) {
    return <a href={acao.url} className={className ?? 'font-semibold underline'} data-acao="bloqueio-emissao">{acao.label}</a>;
  }
  if (!acao.avisar) return null;
  if (resposta) {
    return <span role="status">{resposta} <a href="/voz-do-cliente/meus" className="font-semibold underline">Ver meus chamados</a></span>;
  }

  const avisar = async () => {
    setEnviando(true);
    try {
      const r = await fetch('/voz-do-cliente/sinal', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ texto: acao.avisar, tipo: 'problema', severidade: 4, modulo: 'Fiscal', url_vista: window.location.pathname }),
      });
      const corpo = await r.json().catch(() => null);
      setResposta(r.ok && corpo?.msg ? corpo.msg : 'O aviso não foi enviado. Tente de novo em instantes.');
      if (!r.ok) setTimeout(() => setResposta(null), 4000);
    } catch {
      setResposta('Sem conexão. O aviso não foi enviado.');
      setTimeout(() => setResposta(null), 4000);
    } finally {
      setEnviando(false);
    }
  };

  return (
    <button type="button" className={className ?? 'font-semibold underline'} onClick={() => void avisar()} disabled={enviando} data-acao="avisar-equipe">
      {enviando ? 'Avisando…' : acao.label}
    </button>
  );
}
