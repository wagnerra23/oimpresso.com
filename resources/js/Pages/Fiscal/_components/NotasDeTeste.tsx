// Roteiro de notas na homologação da SEFAZ (RoteiroDeTeste). Só aparece com a função ligada na empresa.
import { FlaskConical } from 'lucide-react';
import { useRef, useState } from 'react';

import { Button } from '@/Components/ui/button';
import { Stack } from '@/Components/layout';

export interface PassoDeTeste {
  chave: string;
  texto: string;
  resultado: { ok: boolean; resposta: string; nota: string | null; em: string } | null;
}
export interface RoteiroFiscal {
  serie: string;
  passos: PassoDeTeste[];
}

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

async function rodarPasso(chave: string): Promise<NonNullable<PassoDeTeste['resultado']>> {
  try {
    const r = await fetch(`/fiscal/acoes/teste/${chave}`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (r.ok) return await r.json();
    return { ok: false, resposta: `O sistema respondeu ${r.status}.`, nota: null, em: '' };
  } catch {
    return { ok: false, resposta: 'Sem resposta do sistema. Confira a internet e rode de novo.', nota: null, em: '' };
  }
}

export default function NotasDeTeste({ roteiro }: { roteiro: RoteiroFiscal }) {
  const [passos, setPassos] = useState(roteiro.passos);
  const [rodando, setRodando] = useState<string | null>(null);
  const parar = useRef(false);

  const rodar = async () => {
    parar.current = false;
    for (const p of roteiro.passos) {
      if (parar.current) break;
      setRodando(p.chave);
      const resultado = await rodarPasso(p.chave);
      setPassos((atual) => atual.map((x) => (x.chave === p.chave ? { ...x, resultado } : x)));
      if (p.chave === 'servico' && !resultado.ok) break; // sem a SEFAZ, os outros só repetiriam o erro
    }
    setRodando(null);
  };

  return (
    <section className="fx-cert-card" style={{ marginBottom: 14 }} data-contract="fiscal-notas-de-teste">
      <h3>
        <FlaskConical size={14} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />
        Notas de teste na SEFAZ
      </h3>
      <p className="lead">
        Vão só para o ambiente de teste da SEFAZ e da NFS-e nacional, sem valor fiscal, na série {roteiro.serie}. Não mexem na numeração, no estoque nem no
        financeiro, e nada é enviado a cliente.
      </p>
      <Stack asChild gap={2}><ul aria-live="polite">
        {passos.map((p) => (
          <li key={p.chave} className="text-sm">
            <b>{p.texto}</b>
            {': '}
            {rodando === p.chave
              ? 'enviando…'
              : p.resultado
                ? `${p.resultado.ok ? 'deu certo' : 'falhou'}. ${[p.resultado.nota, p.resultado.resposta].filter(Boolean).join(' · ')}`
                : 'ainda não rodou'}
          </li>
        ))}
      </ul></Stack>
      <div style={{ marginTop: 12 }}>
        {rodando
          ? <Button type="button" variant="outline" onClick={() => { parar.current = true; }}>Parar depois deste</Button>
          : <Button type="button" variant="cowork-primary" onClick={() => void rodar()}>Rodar o roteiro</Button>}
      </div>
    </section>
  );
}
