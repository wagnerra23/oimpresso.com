// TransporteAcoes — o que dá para fazer com um MDF-e ou CT-e da lista (US-FISCAL-029).
// Transmitir, encerrar, trocar o condutor e cancelar passam por uma confirmação que diz o que vai acontecer. Quem decide
// se pode é o servidor; aqui só some o botão que a situação do documento não aceita.
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

import { btnProps } from '../_lib/botao-fiscal';

type Acao = 'transmitir' | 'encerrar' | 'condutor' | 'cancelar';
export interface DocumentoDoTransporte { id: number; tipo: 'mdfe' | 'cte'; nome: string; status: string; arquivo: boolean; cidadeFim?: string | null; ufFim?: string }

const ROTULO: Record<Acao, string> = { transmitir: 'Transmitir', encerrar: 'Encerrar', condutor: 'Trocar motorista', cancelar: 'Cancelar' };

function permitidas(d: DocumentoDoTransporte): Acao[] {
  if (d.status === 'rascunho' || d.status === 'rejeitado') return ['transmitir'];
  if (d.status !== 'autorizado') return [];
  return d.tipo === 'mdfe' ? ['encerrar', 'condutor', 'cancelar'] : ['cancelar'];
}

function explica(a: Acao, d: DocumentoDoTransporte, producao: boolean): string {
  if (a === 'transmitir') return producao ? `O ${d.nome} vai para a SEFAZ com validade fiscal.` : `O ${d.nome} vai para o ambiente de teste da SEFAZ. Não tem validade fiscal e não acompanha carga.`;
  if (a === 'encerrar') return 'Encerre quando a entrega terminar. Com um MDF-e aberto, a SEFAZ recusa o próximo da mesma placa.';
  if (a === 'condutor') return 'O novo motorista é acrescentado ao MDF-e que já está na estrada.';
  return d.tipo === 'mdfe' ? 'Vale até 24 horas depois da autorização, e só se o transporte não começou.' : 'Vale até 168 horas depois da autorização, e só se o transporte não começou.';
}

function Confirmar({ acao, doc, producao, onClose }: { acao: Acao; doc: DocumentoDoTransporte; producao: boolean; onClose: () => void }) {
  const f = useForm({ justificativa: '', uf: doc.ufFim ?? '', municipio: doc.cidadeFim ?? '', nome: '', cpf: '' });
  const enviar = () => f.post(`/fiscal/transporte/${doc.tipo}/${doc.id}/${acao}`, { preserveScroll: true, onSuccess: onClose });
  const campo = (id: 'justificativa' | 'uf' | 'municipio' | 'nome' | 'cpf', rotulo: string, max: number) => (
    <Stack gap={1}>
      <label htmlFor={`ta-${id}`} className="text-[length:var(--fs-2)] text-[var(--fx-text-dim)]">{rotulo}</label>
      <Input id={`ta-${id}`} maxLength={max} value={f.data[id]} onChange={(e) => f.setData(id, id === 'uf' ? e.target.value.toUpperCase() : e.target.value)} />
      {f.errors[id] && <small role="alert" className="text-[var(--color-destructive)]">{f.errors[id]}</small>}
    </Stack>
  );
  const falta = (acao === 'cancelar' && f.data.justificativa.trim().length < 15) || (acao === 'condutor' && (!f.data.nome.trim() || f.data.cpf.replace(/\D/g, '').length !== 11));

  return (
    <Dialog open onOpenChange={(aberto) => { if (!aberto) onClose(); }}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{ROTULO[acao]} · {doc.nome}</DialogTitle>
          <DialogDescription>{explica(acao, doc, producao)}</DialogDescription>
        </DialogHeader>
        <Stack gap={3}>
          {acao === 'cancelar' && campo('justificativa', 'Motivo, com pelo menos 15 letras', 255)}
          {acao === 'encerrar' && <>{campo('municipio', 'Município onde terminou', 100)}{campo('uf', 'UF', 2)}</>}
          {acao === 'condutor' && <>{campo('nome', 'Nome do motorista', 60)}{campo('cpf', 'CPF', 14)}</>}
        </Stack>
        <DialogFooter>
          <Button type="button" {...btnProps('ghost')} onClick={onClose}>Voltar</Button>
          <Button type="button" {...btnProps('primary')} disabled={f.processing || falta} onClick={enviar}>{f.processing ? 'Falando com a SEFAZ…' : ROTULO[acao]}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

export default function TransporteAcoes({ doc, podeAgir, producao }: { doc: DocumentoDoTransporte; podeAgir: boolean; producao: boolean }) {
  const [acao, setAcao] = useState<Acao | null>(null);
  const base = `/fiscal/transporte/${doc.tipo}/${doc.id}`;

  return (
    <Inline gap={2}>
      {podeAgir && permitidas(doc).map((a) => <Button key={a} type="button" {...btnProps()} onClick={() => setAcao(a)}>{ROTULO[a]}</Button>)}
      {doc.arquivo && doc.status !== 'rascunho' && (
        <>
          <a href={`${base}/pdf`} target="_blank" rel="noreferrer">{doc.tipo === 'mdfe' ? 'DAMDFE' : 'DACTE'}</a>
          <a href={`${base}/xml`}>XML</a>
        </>
      )}
      {acao && <Confirmar acao={acao} doc={doc} producao={producao} onClose={() => setAcao(null)} />}
    </Inline>
  );
}
