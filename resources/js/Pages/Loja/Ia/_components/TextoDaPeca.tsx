// IA-P01: descrição da peça e legenda do post, para revisar. Só a descrição aprovada é gravada.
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

export default function TextoDaPeca({ podeSalvar }: { podeSalvar: boolean }) {
  const { parada } = useLimiteDaIa();
  const [peca, setPeca] = useState<PecaAchada | null>(null);
  const [texto, setTexto] = useState<{ descricao: string; legenda: string; com_foto: boolean } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);

  async function escrever() {
    if (!peca) return;
    setOcupado(true);
    const r = await enviarJson<{ descricao: string; legenda: string; com_foto: boolean }>('/loja/ia/texto', { product_id: peca.product_id });
    setOcupado(false);
    if (r.ok) { setTexto(r.dados); setAviso(null); } else setAviso({ erro: true, texto: primeiroErro(r.erros) });
  }
  async function salvar() {
    if (!peca || !texto) return;
    setOcupado(true);
    const r = await enviarJson('/loja/ia/texto/salvar', { product_id: peca.product_id, descricao: texto.descricao });
    setOcupado(false);
    setAviso(r.ok ? { erro: false, texto: `Descrição gravada em ${peca.peca}.` } : { erro: true, texto: primeiroErro(r.erros) });
  }
  return (
    <Stack gap={3} align="stretch">
      <BuscaDePeca url="/loja/ia/pecas" rotulo="Peça" escolhida={peca?.peca ?? null} onEscolher={(p) => { setPeca(p); setTexto(null); setAviso(null); }} />
      <Inline gap={2} wrap>
        <Button disabled={!peca || ocupado || parada} onClick={() => void escrever()}>{ocupado ? 'Escrevendo…' : texto ? 'Escrever de novo' : 'Escrever descrição e legenda'}</Button>
      </Inline>
      <AvisoDaIa />
      {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={aviso.erro ? 'text-sm text-destructive' : 'text-sm'}>{aviso.texto}</p>}
      {texto && (
        <>
          {!texto.com_foto && <p className="text-sm">A peça não tem foto no cadastro: o texto saiu só dos dados dela.</p>}
          <Stack gap={1} align="stretch">
            <Label htmlFor="ia-descricao">Descrição da peça</Label>
            <Textarea id="ia-descricao" rows={5} maxLength={3000} value={texto.descricao} onChange={(e) => setTexto({ ...texto, descricao: e.target.value })} />
          </Stack>
          {podeSalvar && <Inline gap={2}><Button variant="outline" disabled={ocupado || texto.descricao.trim() === ''} onClick={() => void salvar()}>Gravar na peça</Button><span className="text-xs text-muted-foreground">Troca a descrição que está no cadastro.</span></Inline>}
          <Stack gap={1} align="stretch">
            <Label htmlFor="ia-legenda">Legenda do post</Label>
            <Textarea id="ia-legenda" rows={5} maxLength={2200} value={texto.legenda} onChange={(e) => setTexto({ ...texto, legenda: e.target.value })} />
          </Stack>
          <MensagemPronta texto={texto.legenda} />
        </>
      )}
    </Stack>
  );
}
