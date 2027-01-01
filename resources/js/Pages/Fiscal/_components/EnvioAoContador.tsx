/**
 * A empresa manda a lista de impostos ao contador dela, copia o link e acompanha (UC-NFTR-106 a 109). Aparece onde o
 * contador é cadastrado (Fiscal › Configuração) e na Tributação. O aceite é só do contador: aqui não há botão de aprovar.
 */
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

interface Envio {
  id: number;
  nome: string;
  email: string;
  situacao: 'enviado' | 'aberto' | 'aprovado' | 'ajuste' | 'corrigido' | 'vencido' | 'bloqueado';
  enviado_em: string | null;
  aberto_em: string | null;
  vence_em: string;
  itens: number;
  aprovados: number;
  ajustes: string[];
  url: string | null;
}
interface Contador { nome: string; email: string; crc: string | null }

const TEXTO: Record<Envio['situacao'], { rotulo: string; tom: string; diz: (e: Envio) => string }> = {
  enviado: { rotulo: 'Enviado', tom: 'var(--warn, var(--warning))', diz: (e) => `Foi para ${e.email}. Ele ainda não abriu. Vale até ${e.vence_em}.` },
  aberto: { rotulo: 'Aberto', tom: 'var(--warn, var(--warning))', diz: (e) => `Ele abriu em ${e.aberto_em}. Aprovou ${e.aprovados} de ${e.itens}. Vale até ${e.vence_em}.` },
  aprovado: { rotulo: 'Aprovado', tom: 'var(--ok, var(--success))', diz: (e) => `O contador aprovou ${e.itens === 1 ? 'o item' : `os ${e.itens} itens`}. Não falta nada.` },
  ajuste: { rotulo: 'Ajuste pedido', tom: 'var(--bad, var(--destructive))', diz: () => 'O pedido já chegou à nossa equipe, que corrige e responde em Meus chamados. Você não precisa fazer nada agora.' },
  corrigido: { rotulo: 'Corrigido', tom: 'var(--warn, var(--warning))', diz: () => 'O que o contador pediu foi corrigido. Mande a lista de novo para ele aprovar.' },
  vencido: { rotulo: 'Vencido', tom: 'var(--bad, var(--destructive))', diz: (e) => `O link venceu em ${e.vence_em} sem a resposta completa. Mande de novo.` },
  bloqueado: { rotulo: 'Bloqueado', tom: 'var(--bad, var(--destructive))', diz: () => 'O código foi digitado errado cinco vezes. Mande de novo: vai um link novo.' },
};

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function EnvioAoContador({ contador: inicial }: { contador?: Contador | null }) {
  const [envios, setEnvios] = useState<Envio[] | null>(null);
  const [nome, setNome] = useState(inicial?.nome ?? '');
  const [email, setEmail] = useState(inicial?.email ?? '');
  const [crc, setCrc] = useState(inicial?.crc ?? null);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [semAcesso, setSemAcesso] = useState(false);

  const carregar = useCallback(() => {
    fetch('/nfe-brasil/tributacao/revisoes/envios', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then((r) => {
        if (r.status === 403) setSemAcesso(true);
        return r.ok ? r.json() : Promise.reject(new Error(String(r.status)));
      })
      .then((j: { contador: Contador | null; envios: Envio[] }) => {
        setEnvios(j.envios);
        setNome((n) => n || j.contador?.nome || '');
        setEmail((v) => v || j.contador?.email || '');
        setCrc((v) => v ?? j.contador?.crc ?? null);
      })
      .catch(() => setEnvios((e) => e ?? []));
  }, []);
  useEffect(carregar, [carregar]);
  useEffect(() => {
    if (inicial) {
      setNome(inicial.nome);
      setEmail(inicial.email);
      setCrc(inicial.crc);
    }
  }, [inicial]);

  if (semAcesso) return null;

  const enviar = async () => {
    setEnviando(true);
    setErro(null);
    try {
      const r = await fetch('/nfe-brasil/tributacao/revisoes/link', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify({ nome: nome.trim(), email: email.trim(), crc }),
      });
      const j = await r.json().catch(() => null);
      if (!r.ok) {
        const primeiro = j?.errors ? (Object.values(j.errors)[0] as string[])[0] : null;
        setErro(primeiro ?? 'A lista não foi enviada. Tente de novo em instantes.');
        return;
      }
      setEnvios(j.envios);
      toast.success(`Lista enviada para ${email.trim()}.`);
    } catch {
      setErro('Sem conexão. A lista não foi enviada.');
    } finally {
      setEnviando(false);
    }
  };

  const copiar = async (url: string) => {
    try {
      await navigator.clipboard.writeText(url);
      toast.success('Link copiado. Quem abrir ainda precisa do código que vai para o e-mail do contador.');
    } catch {
      window.prompt('Copie o link:', url);
    }
  };

  const ultimo = envios?.[0];
  const pronto = nome.trim() !== '' && /^\S+@\S+\.\S+$/.test(email.trim());
  const esperando = ultimo && ['enviado', 'aberto'].includes(ultimo.situacao);

  return (
    <div data-contract="envio-ao-contador" style={{ display: 'grid', gap: 10, maxWidth: 560 }}>
      <p style={{ fontSize: 13 }}>
        Mande a lista de impostos para o seu contador conferir. Ele abre pelo e-mail, sem precisar de senha do sistema, e aprova ou pede ajuste.
        As notas saem normalmente enquanto ele não responde.
      </p>

      {ultimo && (
        <div role="status" style={{ border: '1px solid var(--border)', borderRadius: 8, padding: 12, fontSize: 13 }}>
          <b style={{ color: TEXTO[ultimo.situacao].tom }}>{TEXTO[ultimo.situacao].rotulo}</b>
          <span style={{ opacity: 0.7 }}> · {ultimo.nome}, {ultimo.enviado_em}</span>
          <p style={{ marginTop: 4 }}>{TEXTO[ultimo.situacao].diz(ultimo)}</p>
          {ultimo.ajustes.map((a) => <p key={a} style={{ marginTop: 4 }}>Ele escreveu: “{a}”</p>)}
          {ultimo.situacao === 'ajuste' && <a href="/voz-do-cliente/meus" className="underline">Ver meus chamados</a>}
        </div>
      )}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 8 }}>
        <Input aria-label="Nome de quem recebe" placeholder="Nome do contador" value={nome} onChange={(e) => setNome(e.target.value)} />
        <Input aria-label="E-mail de quem recebe" type="email" placeholder="E-mail do contador" value={email} onChange={(e) => setEmail(e.target.value)} />
      </div>
      {erro && <small role="alert" style={{ color: 'var(--bad, var(--destructive))' }}>{erro}</small>}
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
        <Button type="button" variant={esperando ? 'outline' : 'default'} onClick={() => void enviar()} disabled={enviando || !pronto || envios === null}>
          {enviando ? 'Enviando…' : ultimo && !['aprovado', 'ajuste'].includes(ultimo.situacao) ? 'Enviar de novo' : 'Enviar para o contador aprovar'}
        </Button>
        {ultimo?.url && <Button type="button" variant="outline" onClick={() => void copiar(ultimo.url!)}>Copiar link</Button>}
      </div>
      {!pronto && <small style={{ opacity: 0.7 }}>Preencha o nome e o e-mail do seu contador.</small>}

      {(envios?.length ?? 0) > 1 && (
        <details style={{ fontSize: 12 }}>
          <summary>Envios anteriores</summary>
          <ul style={{ marginTop: 6, display: 'grid', gap: 4 }}>
            {envios!.slice(1).map((e) => <li key={e.id}>{e.enviado_em} · {e.email} · {TEXTO[e.situacao].rotulo}</li>)}
          </ul>
        </details>
      )}
    </div>
  );
}
