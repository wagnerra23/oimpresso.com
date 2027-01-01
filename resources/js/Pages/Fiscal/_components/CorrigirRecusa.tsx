// Nota recusada pela inscrição do cliente: mostra o cadastro da SEFAZ e, com o sim, corrige e reenvia
// (CorrecaoDaRecusa). Função desligada por empresa: o servidor responde 404 e o quadro some.
import { router } from '@inertiajs/react';
import { useState } from 'react';

import AcaoDaRecusa, { type Acao } from '@/Components/NfeBrasil/AcaoDaRecusa';
import { Button } from '@/Components/ui/button';

import { btnProps } from '../_lib/botao-fiscal';

/** Recusas da inscrição estadual do destinatário; a mesma lista de `CorrecaoDaRecusa::CODIGOS`. */
const CODIGOS_DA_INSCRICAO = [210, 232, 233, 234, 805];

interface Previa {
  cliente: string;
  ie: string;
  fonte: string;
  mudancas: Array<{ campo: string; de: string; para: string }>;
}

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function CorrigirRecusa({ emissaoId, cstat }: { emissaoId: number; cstat: number }) {
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  const [acao, setAcao] = useState<Acao | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [feito, setFeito] = useState(false);
  const [desligada, setDesligada] = useState(false);

  if (desligada || !CODIGOS_DA_INSCRICAO.includes(cstat)) return null;

  const pedir = async (corpo?: { ie: string }) => {
    setOcupado(true);
    setAviso(null);
    setAcao(null);
    try {
      const r = await fetch(`/fiscal/acoes/nfe/${emissaoId}/correcao`, corpo
        ? { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(corpo) }
        : { headers: { Accept: 'application/json' } });
      if (r.status === 404) {
        setDesligada(true);
        return;
      }
      const dados = await r.json();
      if (!r.ok) {
        setAviso(dados.message || `O sistema respondeu ${r.status}.`);
        setAcao(dados.acao ?? null);
      } else if (corpo) {
        setFeito(true);
        setAviso(dados.ok ? `Cliente corrigido e nota ${dados.numero} autorizada.` : `Cliente corrigido, mas a SEFAZ recusou de novo: ${dados.motivo}`);
        router.reload();
      } else {
        setPrevia(dados);
      }
    } catch {
      setAviso('Sem resposta do sistema. Confira na lista se a nota saiu antes de tentar de novo.');
    } finally {
      setOcupado(false);
    }
  };

  return (
    <section className="fx-drawer-sec" data-contract="fiscal-corrigir-recusa">
      <h4>Corrigir e enviar de novo</h4>
      {previa && !feito && (
        <>
          <p>{previa.fonte}. Em {previa.cliente} muda:</p>
          <ul>
            {previa.mudancas.map((m) => <li key={m.campo}><b>{m.campo}:</b> {m.de || 'vazio'} → {m.para}</li>)}
          </ul>
          <p className="fx-drawer-hint">O imposto da nota nova é calculado com o cadastro corrigido.</p>
        </>
      )}
      {aviso && <p role="status">{aviso}{acao && <> <AcaoDaRecusa acao={acao} /></>}</p>}
      {!feito && (previa
        ? <Button type="button" {...btnProps('primary')} disabled={ocupado} onClick={() => void pedir({ ie: previa.ie })}>{ocupado ? 'Enviando…' : 'Corrigir o cliente e enviar'}</Button>
        : <Button type="button" {...btnProps('ghost')} disabled={ocupado} onClick={() => void pedir()}>{ocupado ? 'Buscando…' : 'Buscar a inscrição na SEFAZ'}</Button>)}
    </section>
  );
}
