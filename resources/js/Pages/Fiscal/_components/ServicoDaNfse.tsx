/**
 * O serviço que a empresa presta e o ISS dele, na configuração da NFS-e (UC-FCFG-38). A pessoa escreve o que faz
 * ("banner", "instalação") e escolhe na lista nacional; não precisa saber o código. Sem o serviço ou sem o ISS a nota
 * não sai, e a recusa traz para cá.
 */
import { useEffect, useState } from 'react';

import { Input } from '@/Components/ui/input';

export interface Servico { codigo: string; lc116: string; descricao: string }

interface Props {
  servico: Servico | null;
  iss: string;
  onServico: (s: Servico) => void;
  onIss: (valor: string) => void;
  erroServico?: string;
  erroIss?: string;
}

const rotulo = { display: 'block', fontSize: 11, fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--fx-text-mute)', marginBottom: 6 } as const;
const ajuda = { display: 'block', fontSize: 11, color: 'var(--fx-text-mute)', marginTop: 4 } as const;
const erro = { color: 'var(--bad)', display: 'block', fontSize: 11 } as const;

/** Busca na lista nacional de serviços pelo que a pessoa faz. O mesmo campo na configuração e no produto. */
export function BuscaDeServico({ id, servico, onServico, erro: mensagem }: { id: string; servico: Servico | null; onServico: (s: Servico) => void; erro?: string }) {
  const [texto, setTexto] = useState('');
  const [achados, setAchados] = useState<Servico[] | null>(null);
  const [falhou, setFalhou] = useState(false);

  useEffect(() => {
    if (texto.trim().length < 3) {
      setAchados(null);
      return undefined;
    }
    const ctrl = new AbortController();
    const t = setTimeout(() => {
      fetch(`/nfse/servicos?q=${encodeURIComponent(texto.trim())}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
        .then((j: { servicos: Servico[] }) => { setAchados(j.servicos); setFalhou(false); })
        .catch(() => { if (!ctrl.signal.aborted) setFalhou(true); });
    }, 300);
    return () => { clearTimeout(t); ctrl.abort(); };
  }, [texto]);

  const escolher = (s: Servico) => {
    onServico(s);
    setTexto('');
    setAchados(null);
  };

  return (
    <>
      {servico && <p style={{ fontSize: 13, marginBottom: 6 }}><b>{servico.lc116}</b> · {servico.descricao}</p>}
      <Input id={id} value={texto} onChange={(e) => setTexto(e.target.value)} placeholder={servico ? 'Trocar: escreva o serviço' : 'Escreva o que faz. Ex.: banner, instalação'} autoComplete="off" />
      {achados !== null && achados.length > 0 && (
        <ul aria-label="Serviços encontrados" style={{ border: '1px solid var(--border)', borderRadius: 6, marginTop: 4, maxHeight: 220, overflowY: 'auto' }}>
          {achados.map((s) => (
            <li key={s.codigo}>
              <button type="button" onClick={() => escolher(s)} style={{ display: 'block', width: '100%', minHeight: 44, textAlign: 'left', padding: '8px 10px', fontSize: 12 }}>
                <b>{s.lc116}</b> · {s.descricao}
              </button>
            </li>
          ))}
        </ul>
      )}
      {achados !== null && achados.length === 0 && <small style={ajuda}>Nada com esse nome. Tente outra palavra, como o material ou o verbo.</small>}
      {falhou && <small style={erro}>A lista não abriu. Confira a internet e tente de novo.</small>}
      {mensagem && <small style={erro}>{mensagem}</small>}
    </>
  );
}

export interface OutroServico {
  codigo: string;
  descricao: string;
  /** Em pontos: "3" = 3%. Vazio: a nota desse serviço não sai. */
  aliquota: string | null;
}

/** Cada serviço tem o ISS dele na tabela da cidade: o que não é o padrão pede o próprio (UC-FCFG-40). */
export function IssDosOutrosServicos({ servicos, onIss, erros }: { servicos: OutroServico[]; onIss: (codigo: string, v: string) => void; erros: Record<string, string | undefined> }) {
  if (servicos.length === 0) return null;
  return (
    <fieldset data-contract="fiscal-config-nfse-outros-servicos" style={{ border: 0, padding: 0, margin: '0 0 12px' }}>
      <legend style={rotulo}>ISS dos outros serviços que você vende (%)</legend>
      <small style={{ ...ajuda, display: 'block', marginBottom: 8 }}>Cada serviço pode ter outra alíquota na tabela da prefeitura. Sem ela, a nota desse serviço não sai.</small>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 12 }}>
        {servicos.map((s, i) => {
          const erroDoCampo = erros[`iss_por_servico.${i}.aliquota`] ?? erros[`iss_por_servico.${i}.codigo`];
          return (
            <div key={s.codigo}>
              <label htmlFor={`nfse-iss-${s.codigo}`} style={{ ...ajuda, display: 'block', marginBottom: 4 }}><b>{s.codigo}</b> · {s.descricao}</label>
              <Input id={`nfse-iss-${s.codigo}`} value={s.aliquota ?? ''} onChange={(e) => onIss(s.codigo, e.target.value.replace(',', '.'))} inputMode="decimal" maxLength={5} placeholder="Ex.: 3" />
              {erroDoCampo && <small style={erro}>{erroDoCampo}</small>}
            </div>
          );
        })}
      </div>
    </fieldset>
  );
}

export default function ServicoDaNfse({ servico, iss, onServico, onIss, erroServico, erroIss }: Props) {
  return (
    <div data-contract="fiscal-config-nfse-servico" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 12, marginBottom: 12 }}>
      <div>
        <label htmlFor="nfse-servico" style={rotulo}>Serviço que a empresa presta *</label>
        <BuscaDeServico id="nfse-servico" servico={servico} onServico={onServico} erro={erroServico} />
        <small style={ajuda}>É o serviço padrão da nota. Produto com outro serviço leva o código dele, na Tributação.</small>
      </div>
      <div>
        <label htmlFor="nfse-iss" style={rotulo}>ISS desse serviço na sua cidade (%) *</label>
        <Input id="nfse-iss" value={iss} onChange={(e) => onIss(e.target.value.replace(',', '.'))} inputMode="decimal" maxLength={5} placeholder="Ex.: 5" aria-describedby="nfse-iss-ajuda" />
        <small id="nfse-iss-ajuda" style={ajuda}>De 2% a 5%, conforme a lei da cidade. Está na tabela do ISS da prefeitura, pelo código do serviço.</small>
        {erroIss && <small style={erro}>{erroIss}</small>}
      </div>
    </div>
  );
}
