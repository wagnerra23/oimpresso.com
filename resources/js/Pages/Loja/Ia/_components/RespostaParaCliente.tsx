// IA-P04: resposta sugerida para a cliente que pergunta tamanho ou se tem. Quem manda é a pessoa.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
import { enviarJson } from '@/Lib/enviarJson';
import AvisoDaIa from '../../_shared/AvisoDaIa';
import BuscaDePeca, { type PecaAchada } from '../../_shared/BuscaDePeca';
import MensagemPronta from '../../_shared/MensagemPronta';
import { primeiroErro } from '../../_shared/texto';

export default function RespostaParaCliente() {
  const { parada } = useLimiteDaIa();
  const [peca, setPeca] = useState<PecaAchada | null>(null);
  const [pergunta, setPergunta] = useState('');
  const [resposta, setResposta] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');

  async function sugerir() {
    if (!peca) return;
    setOcupado(true);
    const r = await enviarJson<{ resposta: string }>('/loja/ia/resposta', { product_id: peca.product_id, pergunta });
    setOcupado(false);
    if (r.ok) { setResposta(r.dados.resposta); setErro(''); } else setErro(primeiroErro(r.erros));
  }
  return (
    <Stack gap={3} align="stretch">
      <BuscaDePeca url="/loja/ia/pecas" rotulo="Peça de que ela pergunta" escolhida={peca?.peca ?? null} onEscolher={(p) => { setPeca(p); setResposta(null); }} />
      <Stack gap={1} align="stretch">
        <Label htmlFor="ia-pergunta">Pergunta da cliente</Label>
        <Textarea id="ia-pergunta" rows={3} maxLength={1000} placeholder="Cole aqui o que ela escreveu" value={pergunta} onChange={(e) => setPergunta(e.target.value)} />
      </Stack>
      <Inline gap={2} wrap>
        <Button disabled={!peca || pergunta.trim() === '' || ocupado || parada} onClick={() => void sugerir()}>{ocupado ? 'Pensando…' : 'Sugerir resposta'}</Button>
      </Inline>
      <AvisoDaIa />
      {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
      {resposta !== null && (
        <>
          <Stack gap={1} align="stretch">
            <Label htmlFor="ia-resposta">Resposta sugerida</Label>
            <Textarea id="ia-resposta" rows={4} maxLength={2000} value={resposta} onChange={(e) => setResposta(e.target.value)} />
          </Stack>
          <MensagemPronta texto={resposta} />
        </>
      )}
    </Stack>
  );
}
