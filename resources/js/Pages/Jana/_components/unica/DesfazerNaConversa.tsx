// "Desfazer" na conversa (UC-JUNICA-38): a pessoa salvou na tela ao lado o que a Jana preencheu e o módulo
// sabe voltar. A linha fica no fim da conversa até o tempo que o servidor deu; quem confere tempo, pessoa,
// permissão e se o registro mudou depois é o servidor, pelo mesmo caminho do desfazer da tela do módulo.
// Forma: a linha "feito" do protótipo (`jana-unica-page.jsx`, `registro()`): texto e o link "Desfazer".

import { useEffect, useState } from 'react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';

/** O que o servidor oferece depois do Salvar (`mudou-ao-lado` → `desfazer`), com o registro de onde veio. */
export type OfertaDeDesfazer = {
  rascunho: number;
  ate: string;
  rotulo: string;
  tipo: string;
  registro: number;
  titulo: string;
};

function csrf(): string {
  return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

export default function DesfazerNaConversa({
  conversaId,
  oferta,
  onDesfeito,
}: {
  conversaId: number;
  oferta: OfertaDeDesfazer | null;
  /** Desfez: o painel relê o registro e a conversa traz a linha do que mudou. */
  onDesfeito: () => void;
}) {
  const [aberta, setAberta] = useState<OfertaDeDesfazer | null>(oferta);
  const [enviando, setEnviando] = useState(false);
  const [resposta, setResposta] = useState<{ ok: boolean; texto: string } | null>(null);

  useEffect(() => {
    setAberta(oferta);
    setResposta(null);
  }, [oferta]);

  // Some quando o tempo acaba; depois disso o servidor também recusa.
  useEffect(() => {
    if (!aberta) return undefined;
    const falta = Date.parse(aberta.ate) - Date.now();
    const t = setTimeout(() => setAberta(null), Math.min(Math.max(0, falta), 2_147_483_647));
    return () => clearTimeout(t);
  }, [aberta]);

  async function desfazer() {
    if (!aberta || enviando) return;
    setEnviando(true);
    try {
      const r = await fetch(`/ia/unica/conversas/${conversaId}/desfazer-ao-lado`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ tipo: aberta.tipo, registro: aberta.registro, rascunho: aberta.rascunho }),
      });
      const corpo = (await r.json().catch(() => ({}))) as { message?: string };
      setResposta({ ok: r.ok, texto: corpo.message ?? (r.ok ? 'Desfeito.' : 'Não deu para desfazer agora.') });
      if (r.ok) onDesfeito();
    } catch {
      setResposta({ ok: false, texto: 'Não deu para desfazer agora.' });
    } finally {
      setEnviando(false);
      setAberta(null);
    }
  }

  if (resposta) {
    return (
      <p
        role={resposta.ok ? 'status' : 'alert'}
        data-contract="desfazer-na-conversa-resposta"
        className={`py-1 pl-[50px] pr-4 text-xs ${resposta.ok ? 'text-muted-foreground' : 'text-destructive'}`}
      >
        {resposta.texto}
      </p>
    );
  }
  if (!aberta) return null;
  return (
    <Inline wrap gap={2} data-contract="desfazer-na-conversa" className="py-1 pl-[50px] pr-4 text-xs text-muted-foreground">
      <span>
        Salvo na tela ao lado: {aberta.titulo}. Dá para voltar atrás até{' '}
        {new Date(aberta.ate).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}.
      </span>
      <Button type="button" size="sm" variant="link" className="h-auto p-0 text-xs" disabled={enviando} onClick={desfazer}>
        {aberta.rotulo}
      </Button>
    </Inline>
  );
}
